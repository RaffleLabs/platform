<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Models\AuditEvent;

/**
 * Peppered hashes written into every order.paid audit event:
 *
 *   owner_hash = SHA-256(pepper + "|" + owner_ref)
 *   label_hash = SHA-256(pepper + "|label|" + label)      (entries with a ticket label only)
 *
 * The public audit feed then says "these entries belong to owner X" (and "carry label Y") without
 * revealing who X is, and moving entries to another owner or label later no longer matches the
 * chain (verity:verify-chain, verity:invariants). The pepper (VERITY_OWNER_PEPPER) must never
 * change, or old hashes stop matching. Neither hash is part of the draw.
 */
final class OwnerHash
{
    public static function pepper(): string
    {
        return (string) (config('verity.owner_pepper') ?: hash_hmac('sha256', 'verity-owner-pepper', (string) config('app.key')));
    }

    public static function of(string $ownerRef): string
    {
        return hash('sha256', self::pepper().'|'.$ownerRef);
    }

    public static function label(?string $label): ?string
    {
        return $label === null || $label === '' ? null : hash('sha256', self::pepper().'|label|'.$label);
    }

    /**
     * Entry groups whose owner no longer matches the owner_hash recorded when they were entered.
     *
     * @return array<int, string> group references
     */
    public static function ownerMismatches(): array
    {
        $expected = [];
        AuditEvent::query()->where('type', 'order.paid')->orderBy('seq')->each(function (AuditEvent $e) use (&$expected) {
            if (isset($e->payload['owner_hash'], $e->payload['order'])) {
                $expected[(string) $e->payload['order']] = (string) $e->payload['owner_hash'];
            }
        }, 1000);
        $bad = [];
        foreach (array_chunk(array_keys($expected), 1000) as $refs) {
            $owners = DB::table('verity_entry_groups')->whereIn('reference', $refs)->pluck('owner_ref', 'reference');
            foreach ($refs as $ref) {
                if (! $owners->has($ref) || self::of((string) $owners[$ref]) !== $expected[$ref]) {
                    $bad[] = $ref;
                }
            }
        }

        return $bad;
    }

    /**
     * Entry groups with an entry no longer carrying the label recorded when it was entered.
     *
     * @return array<int, string> group references
     */
    public static function labelMismatches(): array
    {
        $expected = [];
        AuditEvent::query()->where('type', 'order.paid')->orderBy('seq')->each(function (AuditEvent $e) use (&$expected) {
            if (isset($e->payload['label_hash'], $e->payload['order'])) {
                $expected[(string) $e->payload['order']] = (string) $e->payload['label_hash'];
            }
        }, 1000);
        $bad = [];
        foreach (array_chunk(array_keys($expected), 1000) as $refs) {
            $labels = DB::table('verity_entries')->join('verity_entry_groups as g', 'g.id', '=', 'verity_entries.entry_group_id')
                ->whereIn('g.reference', $refs)->select('g.reference', 'verity_entries.label')->get()->groupBy('reference');
            foreach ($refs as $ref) {
                foreach ($labels[$ref] ?? [] as $row) {
                    if (self::label($row->label) !== $expected[$ref]) {
                        $bad[] = $ref;
                        break;
                    }
                }
            }
        }

        return $bad;
    }
}
