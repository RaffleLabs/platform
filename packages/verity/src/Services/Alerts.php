<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Events\AlertRaised;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * Operator alerts for the checks that guard a draw (chain, anchor, close witness, redraws, stuck
 * draws, late closes). One email when something starts failing, a daily reminder while it does, an all clear when
 * it passes, to VERITY_ALERT_EMAILS; every change is also logged at critical and dispatched as
 * AlertRaised for the host to route (Slack, a pager…). State is kept in the cache.
 */
final class Alerts
{
    private const REMIND_AFTER_HOURS = 24;

    /**
     * @param  array<string, string>  $failing  label => detail; empty = all clear
     * @return string|null what changed: new | cleared | all_clear | reminder, or null
     */
    public static function track(string $alert, array $failing, string $title, string $clearTitle): ?string
    {
        $key = Tenancy::cacheKey('verity.alert:'.$alert);
        $open = Cache::get($key);
        $open = is_array($open) ? $open : ['labels' => [], 'sent_at' => 0];
        $labels = array_map('strval', array_keys($failing));
        sort($labels);
        $new = array_values(array_diff($labels, $open['labels']));
        $cleared = array_values(array_diff($open['labels'], $labels));
        $due = $labels !== [] && (now()->getTimestamp() - (int) $open['sent_at']) >= self::REMIND_AFTER_HOURS * 3600;
        $kind = match (true) {
            $new !== [] => 'new',
            $cleared !== [] && $labels === [] => 'all_clear',
            $cleared !== [] => 'cleared',
            $due => 'reminder',
            default => null,
        };
        if ($labels) {
            Log::critical("Verity alert: {$title}", ['alert' => $alert, 'failing' => $labels]);
        }
        if ($kind === null) {
            return null;
        }
        $subject = $kind === 'all_clear' ? $clearTitle : $title;
        $body = $labels
            ? implode("\n", array_map(fn ($l) => "- {$l}".($failing[$l] !== '' && $failing[$l] !== $l ? " — {$failing[$l]}" : ''), $labels))
            : "Fixed:\n".implode("\n", array_map(fn ($l) => "- {$l}", $cleared));
        event(new AlertRaised($alert, $kind, $subject, $failing));
        self::mail($subject, $body);
        $labels ? Cache::forever($key, ['labels' => $labels, 'sent_at' => now()->getTimestamp()]) : Cache::forget($key);

        return $kind;
    }

    /**
     * A one-off alert about something that happened (not a state that can clear), such as a late close:
     * logged at critical, dispatched as AlertRaised (kind "event") and emailed every time.
     *
     * @param  array<string, string>  $detail  label => detail
     */
    public static function notify(string $alert, string $subject, array $detail): void
    {
        Log::critical("Verity alert: {$subject}", ['alert' => $alert] + $detail);
        event(new AlertRaised($alert, 'event', $subject, $detail));
        self::mail($subject, implode("\n", array_map(fn ($l, $d) => "- {$l}".($d !== '' ? " — {$d}" : ''), array_keys($detail), $detail)));
    }

    private static function mail(string $subject, string $body): void
    {
        $to = (array) config('verity.alert_recipients');
        if ($to) {
            try {
                Mail::to($to)->send(new PlainNotice("Verity: {$subject}", $body));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
