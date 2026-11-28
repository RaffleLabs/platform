<?php

namespace RaffleLabs\Verity\Support;

use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;

/**
 * Prize Choice for end draws (spec §21, VERITY-CHOICE-1). The end prizes are a pool: prizes with the same name are
 * one option, its quantity the number of them. Entrants rank the options when they buy (each order's ranking is on
 * its order.paid). The draw picks the winners exactly as before (§5); then, in draw order, each winner gets the
 * first option in their ranking that has one left, or, with no ranking or none left in it, the first option in
 * published order that has one left. Anyone can redo it from the record.
 */
final class PrizeChoice
{
    public const SPEC = 'VERITY-CHOICE-1';

    /**
     * The options, in order of first appearance among the end prizes (position order).
     *
     * @param  list<array{name: string, value_pence: int}>  $prizes  in position order
     * @return list<array{option: int, name: string, value_pence: int, quantity: int}>
     */
    public static function options(array $prizes): array
    {
        /** @var array<string, int> $index name => position in $names */
        $index = [];
        $names = [];
        $values = [];
        $counts = [];
        foreach ($prizes as $p) {
            $name = (string) $p['name'];
            $value = (int) $p['value_pence'];
            if (! isset($index[$name])) {
                $index[$name] = count($names);
                $names[] = $name;
                $values[] = $value;
                $counts[] = 0;
            } elseif ($values[$index[$name]] !== $value) {
                throw new VerityException("Prize Choice: every \"{$name}\" must have the same value (it's one option).");
            }
            $counts[$index[$name]]++;
        }
        $out = [];
        foreach ($names as $i => $name) {
            $out[] = ['option' => $i + 1, 'name' => $name, 'value_pence' => $values[$i], 'quantity' => $counts[$i]];
        }

        return $out;
    }

    /** @return list<array{option: int, name: string, value_pence: int, quantity: int}> */
    public static function optionsOf(Competition $competition): array
    {
        return self::options(array_values($competition->endPrizes()->orderBy('position')->get()
            ->map(fn ($p) => ['name' => (string) $p->name, 'value_pence' => (int) $p->value_pence])->all()));
    }

    /**
     * A ranking as given by the host: option numbers, best first, each once. Not every option needs ranking.
     *
     * @return list<int>
     */
    public static function normaliseRanking(mixed $ranking, int $options): array
    {
        if (! is_array($ranking) || ! array_is_list($ranking) || count($ranking) > $options) {
            throw new VerityException("A prize ranking is a list of option numbers from 1 to {$options}, best first.");
        }
        $out = [];
        foreach ($ranking as $r) {
            $n = is_int($r) ? $r : (is_string($r) && ctype_digit($r) ? (int) $r : 0);
            if ($n < 1 || $n > $options) {
                throw new VerityException("A prize ranking is a list of option numbers from 1 to {$options}, best first.");
            }
            if (in_array($n, $out, true)) {
                throw new VerityException("Option {$n} is ranked twice.");
            }
            $out[] = $n;
        }

        return $out;
    }

    /**
     * The option each winner gets, in draw order.
     *
     * @param  list<array{quantity: int}>  $options
     * @param  list<list<int>>  $rankings  one per winner, in draw order ([] = none given)
     * @return list<int>
     */
    public static function allocate(array $options, array $rankings): array
    {
        $left = array_map(fn ($o) => (int) $o['quantity'], $options);
        $out = [];
        foreach ($rankings as $ranking) {
            $pick = null;
            foreach ($ranking as $o) {
                if (($left[$o - 1] ?? 0) > 0) {
                    $pick = $o;
                    break;
                }
            }
            if ($pick === null) {
                foreach ($left as $i => $n) {
                    if ($n > 0) {
                        $pick = $i + 1;
                        break;
                    }
                }
            }
            if ($pick === null) {
                throw new VerityException('More winners than prizes in the pool.');
            }
            $left[$pick - 1]--;
            $out[] = $pick;
        }

        return $out;
    }
}
