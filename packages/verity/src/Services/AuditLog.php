<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\AuditChain;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;

/**
 * The hash-chained audit log (spec §6). The only way an event is written.
 */
final class AuditLog
{
    /**
     * Append an event to the hash chain. Payload values must be strings, ints, bools, null or
     * lists/maps of those (no floats: money in pence) so the hash is reproducible.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(string $type, array $payload, ?Competition $competition = null): AuditEvent
    {
        return DB::transaction(function () use ($type, $payload, $competition) {
            // One append at a time, queued on a fixed lock row: then the locking read of the last
            // event below has no competitor, and returns the latest committed one.
            if (! DB::table('verity_locks')->where('name', 'audit')->lockForUpdate()->first()) {
                DB::table('verity_locks')->insertOrIgnore(['name' => 'audit']);
                DB::table('verity_locks')->where('name', 'audit')->lockForUpdate()->first();
            }
            $last = AuditEvent::query()->orderByDesc('seq')->lockForUpdate()->first();
            $seq = $last ? (int) $last->seq + 1 : 1;
            $prev = $last ? $last->hash : AuditChain::GENESIS;
            $at = now()->utc()->format('Y-m-d\TH:i:s\Z');

            return AuditEvent::create([
                'seq' => $seq,
                'competition_id' => $competition?->id,
                'type' => $type,
                'payload' => $payload,
                'occurred_at' => $at,
                'prev_hash' => $prev,
                'hash' => AuditChain::hash($prev, $seq, $type, $payload, $at),
            ]);
        });
    }

    /**
     * The whole chain re-hashed with AuditChain::verify's rules, a chunk at a time so a long chain
     * isn't loaded into memory at once. From the start, or carrying on after an event already checked
     * ($afterSeq, whose hash is $head). head is the last good event's hash.
     *
     * @return array{valid:bool, checked:int, broken_at:int|null, reason:string|null, head:string}
     */
    public static function verifyChain(int $chunk = 2000, int $afterSeq = 0, string $head = AuditChain::GENESIS): array
    {
        $prev = $afterSeq > 0 ? $head : AuditChain::GENESIS;
        $expected = $afterSeq + 1;
        foreach (AuditEvent::query()->where('seq', '>', $afterSeq)->lazyById($chunk, 'seq') as $e) {
            $reason = match (true) {
                (int) $e->seq !== $expected => 'Sequence gap (a record is missing).',
                $e->prev_hash !== $prev => 'Previous-hash link does not match.',
                ! hash_equals(AuditChain::hash($e->prev_hash, (int) $e->seq, $e->type, (array) $e->payload, $e->occurred_at), $e->hash) => 'Record contents were altered.',
                default => null,
            };
            if ($reason) {
                return ['valid' => false, 'checked' => $expected - 1, 'broken_at' => (int) $e->seq, 'reason' => $reason, 'head' => $prev];
            }
            $prev = $e->hash;
            $expected++;
        }

        return ['valid' => true, 'checked' => $expected - 1, 'broken_at' => null, 'reason' => null, 'head' => $prev];
    }
}
