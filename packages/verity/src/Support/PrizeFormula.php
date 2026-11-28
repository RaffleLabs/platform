<?php

namespace RaffleLabs\Verity\Support;

use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\EndPrize;
use RaffleLabs\Verity\Services\DrawService;

/**
 * Growing end prizes (spec §20, VERITY-PRIZE-1): "£500 plus 10% of ticket sales, up to £5,000".
 *
 * The formula is fixed at publish, on competition.published, and the value is worked out once, at the close,
 * from numbers anyone can check in the record: the frozen entry count and the ticket price.
 *
 *     value = min(cap_pence, base_pence + floor(entries_count × ticket_price_pence × per_entry_bp / 10000))
 *
 * Every entry counts at the ticket price, free and postal ones included, so the value can be checked from the
 * public entry list (which doesn't say how an entry was paid for). It is never less than the base. The close
 * records it as competition.closed `prize_values`; winners are paid that value. Who wins doesn't change.
 */
final class PrizeFormula
{
    public const SPEC = 'VERITY-PRIZE-1';

    /** The largest base or cap accepted: £100m, so entries × price × bp stays well inside 64-bit integers. */
    public const MAX_PENCE = 10_000_000_000;

    /**
     * @param  array<string, mixed>  $formula
     * @return array{base_pence: int, per_entry_bp: int, cap_pence: int|null}
     */
    public static function normalise(array $formula): array
    {
        $int = fn (string $k) => isset($formula[$k]) && (is_int($formula[$k]) || (is_string($formula[$k]) && preg_match('/^-?\d{1,12}$/', $formula[$k]))) ? (int) $formula[$k] : null;
        $unknown = array_diff(array_keys($formula), ['base_pence', 'per_entry_bp', 'cap_pence']);
        if ($unknown) {
            throw new VerityException('A prize formula has base_pence, per_entry_bp and cap_pence only.');
        }
        $base = $int('base_pence');
        $bp = $int('per_entry_bp');
        $cap = array_key_exists('cap_pence', $formula) && $formula['cap_pence'] !== null ? $int('cap_pence') : null;
        if ($base === null || $base < 0 || $base > self::MAX_PENCE) {
            throw new VerityException('A prize formula needs base_pence: a whole number of pence, 0 or more.');
        }
        if ($bp === null || $bp < 1 || $bp > 10_000) {
            throw new VerityException('A prize formula needs per_entry_bp: the share of each ticket\'s price added, in basis points from 1 to 10000 (100%).');
        }
        if (array_key_exists('cap_pence', $formula) && $formula['cap_pence'] !== null && ($cap === null || $cap < $base || $cap > self::MAX_PENCE)) {
            throw new VerityException('A prize formula\'s cap_pence must be a whole number of pence, no less than base_pence.');
        }

        return ['base_pence' => $base, 'per_entry_bp' => $bp, 'cap_pence' => $cap];
    }

    /** @param  array{base_pence: int, per_entry_bp: int, cap_pence: int|null}  $formula */
    public static function value(array $formula, int $entries, int $ticketPricePence): int
    {
        $value = $formula['base_pence'] + intdiv(max(0, $entries) * max(0, $ticketPricePence) * $formula['per_entry_bp'], 10_000);

        return $formula['cap_pence'] === null ? $value : min($formula['cap_pence'], $value);
    }

    /**
     * The values fixed at the close, by position, for the prizes that have a formula.
     *
     * @return list<array{position: int, value_pence: int}>
     */
    public static function valuesAtClose(Competition $competition, int $entries): array
    {
        return array_values($competition->endPrizes()->whereNotNull('formula')->orderBy('position')->get()
            ->map(fn (EndPrize $p) => ['position' => (int) $p->position, 'value_pence' => self::value(self::normalise((array) $p->formula), $entries, (int) $competition->ticket_price_pence)])
            ->all());
    }

    /** What the prize is worth: its fixed value, or for a formula once closed, the value the close recorded. */
    public static function current(Competition $competition, ?EndPrize $prize): int
    {
        if ($prize === null) {
            return 0;
        }
        if ($prize->formula && $competition->entries_hash) {
            foreach ((array) (DrawService::closeRecord($competition)?->payload['prize_values'] ?? []) as $v) {
                if ((int) ($v['position'] ?? 0) === (int) $prize->position) {
                    return (int) $v['value_pence'];
                }
            }
        }

        return (int) $prize->value_pence;
    }
}
