<?php

namespace App\Demos;

use App\Models\DemoBooking;
use App\Models\PlatformSetting;
use App\Support\LocalTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * When people can book a live demo, and the booking itself. Availability is set in the admin (Demo bookings) and
 * stored in platform_settings under demo_booking. Every time here is worked out in UK time and stored as UTC.
 */
class DemoCalendar
{
    public const KEY = 'demo_booking';

    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    public const QUESTION_TYPES = ['text' => 'Short answer', 'textarea' => 'Paragraph', 'select' => 'Choose one'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $weekday = [['09:00', '17:00']];

        return [
            'enabled' => true,
            'title' => 'RaffleLabs live demo',
            'host' => 'Liam',
            'duration' => 30,
            'increment' => 30,
            'buffer' => 0,
            'notice_hours' => 12,
            'days_ahead' => 30,
            'max_per_day' => null,
            'location' => 'Video call (Google Meet). The link is in your confirmation email.',
            'meeting_url' => null,
            'hours' => ['mon' => $weekday, 'tue' => $weekday, 'wed' => $weekday, 'thu' => $weekday, 'fri' => $weekday, 'sat' => [], 'sun' => []],
            'blocked' => [],
            'questions' => [
                ['id' => 'stage', 'label' => 'Where are you at?', 'type' => 'select', 'required' => true, 'options' => ['Starting a new competition business', 'Moving from another platform', 'Already running and want to grow', 'Just exploring']],
                ['id' => 'platform', 'label' => 'Which platform are you on now?', 'type' => 'select', 'required' => false, 'options' => ['None yet', 'RaffleX', 'CompEngine', 'WordPress', 'Nera Marketing', 'Zap', 'Something else']],
                ['id' => 'orders', 'label' => 'Roughly how many orders do you take a month?', 'type' => 'select', 'required' => false, 'options' => ['Not live yet', 'Under 1,000', '1,000 to 5,000', '5,000 to 20,000', 'More than 20,000']],
                ['id' => 'website', 'label' => 'Your website, if you have one', 'type' => 'text', 'required' => false, 'options' => []],
                ['id' => 'cover', 'label' => 'Anything you’d like us to cover?', 'type' => 'textarea', 'required' => false, 'options' => []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return array_replace(self::defaults(), (array) PlatformSetting::get(self::KEY, []));
    }

    /** @param array<string, mixed> $settings */
    public function save(array $settings): void
    {
        PlatformSetting::put(self::KEY, array_intersect_key($settings, self::defaults()));
    }

    /**
     * Bookable start times on a UK date ("2026-12-14"), as UTC.
     *
     * @return list<Carbon>
     */
    public function slotsOn(string $date, ?Collection $bookings = null): array
    {
        $s = $this->settings();
        $tz = LocalTime::zone();
        try {
            $day = Carbon::createFromFormat('!Y-m-d', $date, $tz);
        } catch (\Throwable) {
            return [];
        }
        if (! $s['enabled'] || $day === false || in_array($date, $s['blocked'], true)) {
            return [];
        }
        $today = now($tz)->startOfDay();
        if ($day->lt($today) || $day->gt($today->copy()->addDays((int) $s['days_ahead']))) {
            return [];
        }

        $earliest = now()->addHours((int) $s['notice_hours']);
        $duration = (int) $s['duration'];
        $buffer = (int) $s['buffer'];
        $bookings ??= $this->bookingsBetween($day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc());
        $taken = $bookings->filter(fn ($b) => $b->starts_at->copy()->setTimezone($tz)->toDateString() === $date);
        if ($s['max_per_day'] && $taken->count() >= (int) $s['max_per_day']) {
            return [];
        }

        $slots = [];
        foreach ($s['hours'][strtolower($day->format('D'))] ?? [] as [$from, $to]) {
            $start = Carbon::parse("{$date} {$from}", $tz);
            $end = Carbon::parse("{$date} {$to}", $tz);
            for ($t = $start->copy(); $t->copy()->addMinutes($duration)->lte($end); $t->addMinutes((int) $s['increment'])) {
                $utc = $t->copy()->utc();
                $finish = $utc->copy()->addMinutes($duration);
                $clash = $taken->contains(fn ($b) => $utc->lt($b->ends_at->copy()->addMinutes($buffer)) && $finish->gt($b->starts_at->copy()->subMinutes($buffer)));
                if ($utc->gte($earliest) && ! $clash) {
                    $slots[] = $utc;
                }
            }
        }

        return $slots;
    }

    /**
     * How many times are free on each UK date of a month ("2026-12").
     *
     * @return array<string, int>
     */
    public function month(string $month): array
    {
        $tz = LocalTime::zone();
        $first = Carbon::createFromFormat('!Y-m', $month, $tz);
        $bookings = $this->bookingsBetween($first->copy()->utc(), $first->copy()->endOfMonth()->utc());
        $days = [];
        for ($d = $first->copy(); $d->month === $first->month; $d->addDay()) {
            $days[$d->toDateString()] = count($this->slotsOn($d->toDateString(), $bookings));
        }

        return $days;
    }

    /** The first month with a free time, so the calendar opens somewhere useful. */
    public function firstMonth(): string
    {
        $tz = LocalTime::zone();
        $month = now($tz)->startOfMonth();
        foreach ([0, 1] as $i) {
            $m = $month->copy()->addMonths($i)->format('Y-m');
            if (array_sum($this->month($m)) > 0) {
                return $m;
            }
        }

        return $month->format('Y-m');
    }

    /** The months a visitor can page through: this one to the last bookable day. */
    public function monthRange(): array
    {
        $tz = LocalTime::zone();

        return [now($tz)->format('Y-m'), now($tz)->addDays((int) $this->settings()['days_ahead'])->format('Y-m')];
    }

    public function isFree(Carbon $start): bool
    {
        $date = $start->copy()->setTimezone(LocalTime::zone())->toDateString();

        return collect($this->slotsOn($date))->contains(fn (Carbon $s) => $s->eq($start));
    }

    /**
     * Books a time if it's still free (two people can't take the same time, even at the same moment).
     *
     * @param  array{first_name: string, last_name?: ?string, email: string, phone?: ?string, company?: ?string, answers: list<array{0: string, 1: string}>}  $details
     *
     * @throws SlotTaken
     */
    public function book(Carbon $start, array $details, ?string $ip = null): DemoBooking
    {
        return Cache::lock('demo-booking', 10)->block(5, function () use ($start, $details, $ip) {
            if (! $this->isFree($start)) {
                throw new SlotTaken;
            }
            try {
                return DB::connection(config('platform.central_connection'))->transaction(function () use ($start, $details, $ip) {
                    $booking = new DemoBooking([
                        'first_name' => $details['first_name'],
                        'last_name' => $details['last_name'] ?? null,
                        'email' => $details['email'],
                        'phone' => $details['phone'] ?? null,
                        'company' => $details['company'] ?? null,
                        'starts_at' => $start,
                        'ends_at' => $start->copy()->addMinutes((int) $this->settings()['duration']),
                        'answers' => $details['answers'],
                        'ip_address' => $ip,
                    ]);
                    $booking->forceFill(['status' => 'confirmed', 'slot' => $start->format('Y-m-d H:i'), 'token' => Str::random(48)])->save();

                    return $booking;
                });
            } catch (UniqueConstraintViolationException) {
                throw new SlotTaken;
            }
        });
    }

    private function bookingsBetween(Carbon $from, Carbon $to): Collection
    {
        $buffer = (int) $this->settings()['buffer'];

        return DemoBooking::confirmed()
            ->where('starts_at', '<', $to->copy()->addMinutes($buffer + 1440))
            ->where('ends_at', '>', $from->copy()->subMinutes($buffer + 1440))
            ->get(['starts_at', 'ends_at']);
    }
}
