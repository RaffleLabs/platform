<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Collection;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;

/**
 * Audit events as shown outside the database (Verity::auditEvents(), the optional /verity/audit route).
 * The chain itself is untouched; one thing in the payloads is kept back until it's public:
 *
 *  - an instant-win table hash, until its competition is drawn. The hash isn't salted, so for a small
 *    table (a few prizes among a few thousand tickets) trying every arrangement against it finds the
 *    winning numbers (LEAK-1). The seed commitment already fixes the table, and the hash is shown with
 *    the seed and the table once drawn.
 *
 * A withheld field is set to null and named in "withheld"; the event's hash is the stored one, so the
 * event re-checks once the field is published.
 */
final class PublicAudit
{
    /**
     * @param  Collection<int, AuditEvent>  $events
     * @return array<int, array{seq:int, type:string, payload:array<string, mixed>, occurred_at:string, prev_hash:string, hash:string}>
     */
    public static function events(Collection $events): array
    {
        $competitions = Competition::query()->whereIn('id', $events->pluck('competition_id')->filter()->unique())->get()->keyBy('id');

        return $events->map(fn (AuditEvent $e) => [
            'seq' => (int) $e->seq,
            'type' => $e->type,
            'payload' => self::payload($e, $competitions[$e->competition_id] ?? null),
            'occurred_at' => $e->occurred_at,
            'prev_hash' => $e->prev_hash,
            'hash' => $e->hash,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    public static function payload(AuditEvent $e, ?Competition $c): array
    {
        $payload = (array) $e->payload;
        $withheld = [];
        // Fails closed: an event with a table hash but no competition keeps it back too.
        if (($payload['instant_table_hash'] ?? null) !== null && $c?->status !== 'drawn') {
            $withheld[] = 'instant_table_hash';
        }
        foreach ($withheld as $key) {
            $payload[$key] = null;
        }

        return $withheld ? $payload + ['withheld' => $withheld] : $payload;
    }
}
