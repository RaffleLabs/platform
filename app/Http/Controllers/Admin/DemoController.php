<?php

namespace App\Http\Controllers\Admin;

use App\Demos\DemoCalendar;
use App\Http\Controllers\Controller;
use App\Mail\DemoCancelled;
use App\Models\DemoBooking;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

/** Super-admin → Demo bookings: who's booked, when we're available, and the questions people answer. */
class DemoController extends Controller
{
    public function __construct(private DemoCalendar $calendar) {}

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), ['upcoming', 'past', 'cancelled'], true) ? $request->query('show') : 'upcoming';
        $query = match ($show) {
            'upcoming' => DemoBooking::confirmed()->where('ends_at', '>=', now())->orderBy('starts_at'),
            'past' => DemoBooking::confirmed()->where('ends_at', '<', now())->orderByDesc('starts_at'),
            'cancelled' => DemoBooking::where('status', 'cancelled')->orderByDesc('cancelled_at'),
        };
        $tz = LocalTime::zone();

        return Inertia::render('admin/demos', [
            'show' => $show,
            'counts' => [
                'upcoming' => DemoBooking::confirmed()->where('ends_at', '>=', now())->count(),
                'today' => DemoBooking::confirmed()->whereBetween('starts_at', [now($tz)->startOfDay()->utc(), now($tz)->endOfDay()->utc()])->count(),
            ],
            'bookings' => $query->paginate(20)->withQueryString()->through(fn (DemoBooking $b) => [
                'id' => $b->id,
                'name' => $b->name(),
                'email' => $b->email,
                'phone' => $b->phone,
                'company' => $b->company,
                'date' => $b->starts_at->copy()->setTimezone($tz)->format('l j F Y'),
                'time' => $b->starts_at->copy()->setTimezone($tz)->format('g:ia').' to '.$b->ends_at->copy()->setTimezone($tz)->format('g:ia'),
                'answers' => collect($b->answers ?? [])->filter(fn ($a) => ($a[1] ?? '') !== '')->values()->all(),
                'notes' => $b->notes,
                'status' => $b->status,
                'cancelled_by' => $b->cancelled_by,
                'booked' => LocalTime::human($b->created_at),
                'can_cancel' => $b->status === 'confirmed' && $b->starts_at->isFuture(),
            ]),
            'settings' => $this->calendar->settings(),
            'days' => DemoCalendar::DAYS,
            'questionTypes' => DemoCalendar::QUESTION_TYPES,
            'bookingUrl' => 'https://'.config('platform.marketing_host').'/book-a-demo/',
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $days = array_keys(DemoCalendar::DAYS);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'title' => ['required', 'string', 'max:80'],
            'host' => ['required', 'string', 'max:40'],
            'duration' => ['required', 'integer', Rule::in([15, 20, 30, 45, 60, 90])],
            'increment' => ['required', 'integer', Rule::in([15, 20, 30, 60])],
            'buffer' => ['required', 'integer', 'min:0', 'max:120'],
            'notice_hours' => ['required', 'integer', 'min:0', 'max:336'],
            'days_ahead' => ['required', 'integer', 'min:1', 'max:180'],
            'max_per_day' => ['nullable', 'integer', 'min:1', 'max:50'],
            'location' => ['required', 'string', 'max:200'],
            'meeting_url' => ['nullable', 'url:https', 'max:255'],
            'hours' => ['required', 'array:'.implode(',', $days)],
            'hours.*' => ['array', 'max:6'],
            'hours.*.*' => ['array', 'size:2'],
            'hours.*.*.*' => ['required', 'date_format:H:i'],
            'blocked' => ['present', 'array', 'max:200'],
            'blocked.*' => ['date_format:Y-m-d'],
            'questions' => ['present', 'array', 'max:10'],
            'questions.*.id' => ['nullable', 'string', 'max:40', 'alpha_dash'],
            'questions.*.label' => ['required', 'string', 'max:160'],
            'questions.*.type' => ['required', Rule::in(array_keys(DemoCalendar::QUESTION_TYPES))],
            'questions.*.required' => ['required', 'boolean'],
            'questions.*.options' => ['present', 'array', 'max:20'],
            'questions.*.options.*' => ['required', 'string', 'max:120'],
        ], [
            'hours.*.*.*.date_format' => 'Use a time like 09:00.',
            'questions.*.label.required' => 'Every question needs some wording.',
        ]);

        // Checks that need more than one field: ranges run forwards, and choose-one questions have choices.
        validator($data)->after(function (Validator $v) use ($data) {
            foreach ($data['hours'] as $day => $ranges) {
                foreach ($ranges as $i => [$from, $to]) {
                    if ($from >= $to) {
                        $v->errors()->add("hours.{$day}.{$i}", DemoCalendar::DAYS[$day].': the end time must be after the start.');
                    }
                }
            }
            foreach ($data['questions'] as $i => $q) {
                if ($q['type'] === 'select' && count(array_filter($q['options'])) < 2) {
                    $v->errors()->add("questions.{$i}.options", 'Give at least two choices.');
                }
            }
        })->validate();

        $ids = [];
        $data['questions'] = array_map(function ($q) use (&$ids) {
            $id = $q['id'] ?: Str::slug(Str::limit($q['label'], 30, ''), '_') ?: 'q';
            while (in_array($id, $ids, true)) {
                $id .= '_2';
            }
            $ids[] = $id;

            return ['id' => $id, 'label' => $q['label'], 'type' => $q['type'], 'required' => (bool) $q['required'], 'options' => $q['type'] === 'select' ? array_values(array_filter($q['options'])) : []];
        }, $data['questions']);
        $data['hours'] = array_map(fn ($ranges) => array_values(collect($ranges)->sortBy(0)->all()), $data['hours'] + array_fill_keys($days, []));
        $data['blocked'] = array_values(array_unique($data['blocked']));
        sort($data['blocked']);
        $data['meeting_url'] = $data['meeting_url'] ?: null;

        $this->calendar->save($data);

        return back()->with('success', 'Booking settings saved.');
    }

    public function update(Request $request, DemoBooking $booking): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000'], 'cancel' => ['sometimes', 'accepted']]);

        if ($request->boolean('cancel')) {
            abort_unless($booking->status === 'confirmed' && $booking->starts_at->isFuture(), 422, 'This booking can’t be cancelled.');
            $booking->cancel('admin');
            try {
                Mail::to($booking->email, $booking->name())->send(new DemoCancelled($booking));
            } catch (\Throwable $e) {
                Log::error('Demo cancellation email not sent', ['booking' => $booking->id, 'error' => $e->getMessage()]);
            }

            return back()->with('success', 'Booking cancelled. We’ve emailed '.$booking->first_name.'.');
        }

        $booking->update(['notes' => $data['notes'] ?? null]);

        return back()->with('success', 'Notes saved.');
    }
}
