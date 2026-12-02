<?php

namespace App\Marketing;

/**
 * The sums behind the free tools at /tools/. resources/js/marketing.ts does the same sums in the browser as people
 * type; this renders the first result on the server, so the page works without JavaScript and search engines see
 * a real example. Money is integer pence.
 */
final class Calculators
{
    /**
     * Ticket price and break-even for one competition.
     *
     * @return array{income: int, costs: int, profit: int, break_even: ?int, break_even_share: ?float, at: array<int, int>}
     */
    public static function ticket(int $prize, int $price, int $tickets, int $perOrder = 0, float $cardPercent = 0.0, int $ticketsPerOrder = 1, int $marketing = 0): array
    {
        $ticketsPerOrder = max(1, $ticketsPerOrder);
        $profitAt = function (int $sold) use ($prize, $price, $perOrder, $cardPercent, $ticketsPerOrder, $marketing): int {
            $income = $sold * $price;

            return (int) round($income - $income * $cardPercent / 100 - (int) ceil($sold / $ticketsPerOrder) * $perOrder - $prize - $marketing);
        };
        $income = $tickets * $price;
        $margin = $price * (1 - $cardPercent / 100) - $perOrder / $ticketsPerOrder;
        $breakEven = $margin > 0 ? (int) ceil(($prize + $marketing) / $margin) : null;
        if ($breakEven !== null) {
            while ($breakEven > 0 && $profitAt($breakEven - 1) >= 0) {
                $breakEven--;
            }
            while ($profitAt($breakEven) < 0) {
                $breakEven++;
            }
        }

        return [
            'income' => $income,
            'costs' => $income - $profitAt($tickets),
            'profit' => $profitAt($tickets),
            'break_even' => $breakEven !== null && $breakEven <= $tickets ? $breakEven : null,
            'break_even_share' => $breakEven !== null && $breakEven <= $tickets && $tickets > 0 ? $breakEven / $tickets : null,
            'at' => [50 => $profitAt((int) floor($tickets * 0.5)), 75 => $profitAt((int) floor($tickets * 0.75)), 100 => $profitAt($tickets)],
        ];
    }

    /**
     * Chances for a player holding `$mine` tickets.
     *
     * @return array{main: float, instant: float}
     */
    public static function odds(int $tickets, int $sold, int $mine, int $mainPrizes = 1, int $instantPrizes = 0): array
    {
        $sold = max(1, min($sold, $tickets));
        $mine = max(0, min($mine, $sold));

        return [
            'main' => self::atLeastOne($sold, min($mainPrizes, $sold), $mine),
            'instant' => self::atLeastOne($tickets, min($instantPrizes, $tickets), $mine),
        ];
    }

    /** Chance that at least one of `$drawn` winners (picked without replacement from `$pool`) is among `$mine`. */
    private static function atLeastOne(int $pool, int $drawn, int $mine): float
    {
        if ($drawn <= 0 || $mine <= 0) {
            return 0.0;
        }
        $none = 1.0;
        for ($i = 0; $i < $mine; $i++) {
            $none *= ($pool - $drawn - $i) / ($pool - $i);
            if ($none <= 0) {
                return 1.0;
            }
        }

        return 1 - $none;
    }

    /** 0.0005 → "1 in 2,000". */
    public static function oneIn(float $chance): string
    {
        return $chance <= 0 ? 'No chance' : ($chance >= 1 ? 'Certain' : '1 in '.number_format(1 / $chance, 1 / $chance >= 100 ? 0 : 1));
    }
}
