<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** UK time at the edges: forms and pages use Europe/London, the database and Verity use UTC. */
final class LocalTime
{
    public static function zone(): string
    {
        return config('platform.timezone', 'Europe/London');
    }

    /** A value from a datetime-local input ("2026-12-24T20:00", UK time) as UTC. */
    public static function fromInput(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::zone())->utc();
    }

    /** For a datetime-local input. */
    public static function toInput(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone(self::zone())->format('Y-m-d\TH:i');
    }

    /** ISO 8601 with the UK offset, for the browser to display. */
    public static function iso(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone(self::zone())->toIso8601String();
    }

    /** "Sat 24 Dec, 8:00pm" in UK time. */
    public static function human(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone(self::zone())->format('D j M, g:ia');
    }
}
