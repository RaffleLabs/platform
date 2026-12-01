<?php

namespace App\Http\Controllers;

use App\Demos\CalendarInvite;
use App\Demos\DemoCalendar;
use App\Demos\SlotTaken;
use App\Mail\DemoBooked;
use App\Mail\DemoCancelled;
use App\Models\DemoBooking;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * rafflelabs.co.uk/book-a-demo/: pick a day, pick a time, answer a few questions, booked. Each step is a plain page
 * (?month=, ?date=, ?time=) so it works without JavaScript; marketing.ts swaps the steps in place when it can.
 */
class DemoBookingController extends Controller
{
    public function __construct(private DemoCalendar $calendar) {}

    public function show(Request $request): View
    {
        $settings = $this->calendar->settings();
        $tz = LocalTime::zone();
        [$minMonth, $maxMonth] = $this->calendar->monthRange();

        $date = $this->validDate($request->query('date'));
        $month = $this->validMonth($request->query('month'), $minMonth, $maxMonth) ?? ($date ? substr($date, 0, 7) : $this->calendar->firstMonth());
        $slots = $date ? $this->calendar->slotsOn($date) : [];
        $time = is_string($request->query('time')) ? $request->query('time') : null;
        $chosen = $time ? collect($slots)->first(fn (Carbon $s) => $s->copy()->setTimezone($tz)->format('H:i') === $time) : null;

        $counts = $this->calendar->month($month);
        $first = Carbon::createFromFormat('!Y-m', $month, $tz);
        $grid = [];
        for ($d = $first->copy()->startOfWeek(); $d->lte($first->copy()->endOfMonth()->endOfWeek()); $d->addDay()) {
            $grid[] = ['date' => $d->toDateString(), 'day' => $d->day, 'in' => $d->month === $first->month, 'free' => $counts[$d->toDateString()] ?? 0, 'today' => $d->isToday()];
        }

        return view('marketing.book-a-demo', [
            'path' => '/book-a-demo/',
            'settings' => $settings,
            'step' => $chosen ? 'details' : 'calendar',
            'month' => $first,
            'prev' => $month > $minMonth ? $first->copy()->subMonth()->format('Y-m') : null,
            'next' => $month < $maxMonth ? $first->copy()->addMonth()->format('Y-m') : null,
            'grid' => array_chunk($grid, 7),
            'date' => $date ? Carbon::createFromFormat('!Y-m-d', $date, $tz) : null,
            'slots' => array_map(fn (Carbon $s) => ['value' => $s->copy()->setTimezone($tz)->format('H:i'), 'label' => $s->copy()->setTimezone($tz)->format('g:ia')], $slots),
            'chosen' => $chosen?->copy()->setTimezone($tz),
            'anyFree' => array_sum($counts) > 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('nickname'))) {
            return redirect('/book-a-demo/'); // a bot filled the hidden field
        }
        $settings = $this->calendar->settings();
        $rules = [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:120'],
        ];
        $names = [];
        foreach ($settings['questions'] as $q) {
            $key = 'answers.'.$q['id'];
            $rules[$key] = array_filter([
                $q['required'] ? 'required' : 'nullable', 'string', $q['type'] === 'textarea' ? 'max:3000' : 'max:255',
                $q['type'] === 'select' ? Rule::in($q['options']) : null,
            ]);
            $names[$key] = lcfirst(rtrim($q['label'], '?'));
        }
        $data = $request->validate($rules, ['answers.*.required' => 'Please answer this question.'], $names);

        $start = Carbon::parse($data['date'].' '.$data['time'], LocalTime::zone())->utc();
        $answers = array_map(fn ($q) => [$q['label'], trim((string) ($data['answers'][$q['id']] ?? ''))], $settings['questions']);

        try {
            $booking = $this->calendar->book($start, ['answers' => $answers] + $data, $request->ip());
        } catch (SlotTaken $e) {
            return redirect('/book-a-demo/?date='.$data['date'].'#book')->withErrors(['time' => $e->getMessage()]);
        }

        $this->send(fn () => Mail::to($booking->email, $booking->name())->send(new DemoBooked($booking)), $booking);
        $this->send(fn () => Mail::to(config('platform.enquiries_to'))->send(new DemoBooked($booking, forTeam: true)), $booking);

        return redirect('/book-a-demo/booked/'.$booking->token.'/');
    }

    public function booked(string $token): View
    {
        $booking = DemoBooking::where('token', $token)->firstOrFail();
        $settings = $this->calendar->settings();

        return view('marketing.demo-booked', [
            'booking' => $booking, 'settings' => $settings, 'path' => '/book-a-demo/booked/'.$token.'/',
            'google' => CalendarInvite::googleLink($booking, $settings),
            'canCancel' => ! $booking->isCancelled() && $booking->starts_at->isFuture(),
        ]);
    }

    public function invite(string $token): Response
    {
        $booking = DemoBooking::where('token', $token)->firstOrFail();

        return response(CalendarInvite::for($booking, $this->calendar->settings(), $booking->isCancelled()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="rafflelabs-demo.ics"',
        ]);
    }

    public function cancel(string $token): RedirectResponse
    {
        $booking = DemoBooking::where('token', $token)->firstOrFail();
        if (! $booking->isCancelled() && $booking->starts_at->isFuture()) {
            $booking->cancel('customer');
            $this->send(fn () => Mail::to(config('platform.enquiries_to'))->send(new DemoCancelled($booking, forTeam: true)), $booking);
        }

        return redirect('/book-a-demo/booked/'.$token.'/')->with('demo_cancelled', true);
    }

    /** Email never stops a booking: a failure is logged and the booking stands. */
    private function send(callable $send, DemoBooking $booking): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            Log::error('Demo booking email not sent', ['booking' => $booking->id, 'error' => $e->getMessage()]);
        }
    }

    private function validDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
    }

    private function validMonth(mixed $value, string $min, string $max): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) && $value >= $min && $value <= $max ? $value : null;
    }
}
