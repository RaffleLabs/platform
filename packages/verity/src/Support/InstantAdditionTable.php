<?php

namespace RaffleLabs\Verity\Support;

use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\VerityException;

/**
 * VERITY-ADD-1 (spec §17): which ticket numbers carry instant prizes added to a live competition.
 *
 * Inputs, all public once the competition is drawn:
 *   E  the excluded numbers: every ticket issued and every winning number already in the competition, at the commit
 *   W  the window: numbers issued between the commit and the seal (none of them in E)
 *   R  the randomness of the committed drand round (32 bytes, BLS-verified), unknown at the commit
 *   the prize list in slot order (key, quantity)
 *
 *   candidates = 1 … max_tickets without E, ascending;  N = |candidates|;  k = Σ quantities
 *   HMAC_DRBG(entropy = R, nonce = SHA-256("VERITY-ADD-1|nonce|" ref "|" n), personalisation = "VERITY-ADD-1|" ref "|" n)
 *   order = Sampler::firstK(drbg, N, min(N, k + |W|))  (a forward Fisher–Yates: a longer run keeps the same start)
 *   picks = the candidates at those positions, in order, leaving out any in W; the first k are the slots' tickets.
 *
 * Pure: the same inputs always give the same table. Built only from the reviewed engine's HmacDrbg and Sampler
 * (src/Engine is unchanged). The host-facing service is Services\InstantAdditions.
 */
final class InstantAdditionTable
{
    public const SPEC = 'VERITY-ADD-1';

    /**
     * @param  list<int>  $excluded
     * @param  list<int>  $window
     * @param  array<int, array{key:string, quantity:int}>  $prizes
     * @return list<array{ticket:int, prize:string, slot:int}> in slot order
     */
    public static function table(string $randomnessHex, string $ref, int $number, int $maxTickets, array $excluded, array $window, array $prizes): array
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $randomnessHex)) {
            throw new VerityException('The beacon randomness must be 64 lowercase hex characters.');
        }
        $slots = [];
        foreach ($prizes as $p) {
            for ($q = 0; $q < (int) $p['quantity']; $q++) {
                $slots[] = (string) $p['key'];
            }
        }
        $k = count($slots);
        $candidates = self::candidates($maxTickets, $excluded);
        $inWindow = array_fill_keys($window, true);
        foreach ($window as $w) {
            if (in_array($w, $excluded, true)) {
                throw new VerityException('A window number is also an excluded number.');
            }
        }
        $n = count($candidates);
        if ($k < 1 || $k + count(array_filter($candidates, fn ($c) => isset($inWindow[$c]))) > $n) {
            throw new VerityException('Not enough unsold ticket numbers for these prizes.');
        }
        $drbg = new HmacDrbg((string) hex2bin($randomnessHex), hash('sha256', self::SPEC.'|nonce|'.$ref.'|'.$number, true), self::SPEC.'|'.$ref.'|'.$number);
        $out = [];
        foreach (Sampler::firstK($drbg, $n, min($n, $k + count($window))) as $pick) {
            $ticket = $candidates[$pick['value']];
            if (isset($inWindow[$ticket])) {
                continue;
            }
            $out[] = ['ticket' => $ticket, 'prize' => $slots[count($out)], 'slot' => count($out) + 1];
            if (count($out) === $k) {
                break;
            }
        }

        return $out;
    }

    /** @param list<int> $excluded @return list<int> 1 … max without the excluded numbers, ascending */
    public static function candidates(int $maxTickets, array $excluded): array
    {
        $taken = array_fill_keys($excluded, true);
        $out = [];
        for ($t = 1; $t <= $maxTickets; $t++) {
            if (! isset($taken[$t])) {
                $out[] = $t;
            }
        }

        return $out;
    }

    /** SHA-256 of the numbers, ascending, as decimal lines joined by "\n" (an empty list hashes ""). @param list<int> $numbers */
    public static function listHash(array $numbers): string
    {
        sort($numbers);

        return hash('sha256', implode("\n", $numbers));
    }

    /**
     * The addition's table hash: rows sorted by ticket as "{ticket}|{prize}", joined by "\n".
     *
     * @param  list<array{ticket:int, prize:string}>  $table
     */
    public static function tableHash(string $ref, int $number, int $maxTickets, array $table): string
    {
        usort($table, fn ($a, $b) => $a['ticket'] <=> $b['ticket']);

        return hash('sha256', self::SPEC.'|addition-table|'.$ref.'|'.$number.'|'.$maxTickets."\n".implode("\n", array_map(fn ($r) => $r['ticket'].'|'.$r['prize'], $table)));
    }
}
