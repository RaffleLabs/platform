<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Append-only, hash-chained event log. Editing or deleting any past record
 * breaks every hash after it.
 *
 * hash = SHA-256( prev_hash + "|" + seq + "|" + type + "|" + canonical_json(payload) + "|" + occurred_at )
 * The first record uses prev_hash = 64 zeros.
 */
final class AuditChain
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function hash(string $prevHash, int $seq, string $type, array $payload, string $occurredAt): string
    {
        return Verity::sha256($prevHash.'|'.$seq.'|'.$type.'|'.Verity::canonicalJson($payload).'|'.$occurredAt);
    }

    /**
     * @param  array<int, array{seq:int, type:string, payload:array, occurred_at:string, prev_hash:string, hash:string}>  $records  in seq order
     * @return array{valid:bool, checked:int, broken_at:int|null, reason:string|null}
     */
    public static function verify(array $records): array
    {
        $prev = self::GENESIS;
        $expectedSeq = 1;
        foreach ($records as $i => $r) {
            if ((int) $r['seq'] !== $expectedSeq) {
                return ['valid' => false, 'checked' => $i, 'broken_at' => (int) $r['seq'], 'reason' => 'Sequence gap (a record is missing).'];
            }
            if ($r['prev_hash'] !== $prev) {
                return ['valid' => false, 'checked' => $i, 'broken_at' => (int) $r['seq'], 'reason' => 'Previous-hash link does not match.'];
            }
            $calc = self::hash($r['prev_hash'], (int) $r['seq'], $r['type'], $r['payload'], $r['occurred_at']);
            if (! hash_equals($calc, $r['hash'])) {
                return ['valid' => false, 'checked' => $i, 'broken_at' => (int) $r['seq'], 'reason' => 'Record contents were altered.'];
            }
            $prev = $r['hash'];
            $expectedSeq++;
        }

        return ['valid' => true, 'checked' => count($records), 'broken_at' => null, 'reason' => null];
    }
}
