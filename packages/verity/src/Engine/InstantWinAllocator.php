<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Decides which ticket numbers carry instant-win prizes, before sales open.
 *
 * key = HMAC-SHA256(server_seed, "VERITY-1|instant|{competition_ref}")
 * Slots are filled in order (prize list order, then copy number). For slot s:
 *   for attempt a = 0, 1, ...:  candidate = 1 + sample(key, "slot|{s}|{a}", max_tickets)
 *   take the first candidate not already used.
 *
 * Because the table is a function of the server seed, the seed commitment
 * published at launch locks the table in.
 */
final class InstantWinAllocator
{
    /**
     * @param  array<int, array{prize:string, quantity:int}>  $prizes  prize key + how many copies
     * @return array<int, array{ticket:int, prize:string, slot:int}> sorted by ticket
     */
    public static function allocate(string $competitionRef, #[\SensitiveParameter] string $serverSeed, int $maxTickets, array $prizes): array
    {
        Verity::assertSeed($serverSeed);
        $total = array_sum(array_map(fn ($p) => (int) $p['quantity'], $prizes));
        if ($total > $maxTickets) {
            throw new VerityException('More instant-win prizes than tickets.');
        }

        $key = Verity::hmac($serverSeed, Verity::SPEC.'|instant|'.$competitionRef);
        $used = [];
        $out = [];
        $slot = 0;
        foreach ($prizes as $prize) {
            for ($q = 0; $q < (int) $prize['quantity']; $q++) {
                $slot++;
                for ($a = 0; ; $a++) {
                    $s = Picker::sample($key, 'slot|'.$slot.'|'.$a, $maxTickets);
                    $ticket = $s['value'] + 1;
                    if (! isset($used[$ticket])) {
                        $used[$ticket] = true;
                        $out[] = ['ticket' => $ticket, 'prize' => (string) $prize['prize'], 'slot' => $slot];
                        break;
                    }
                }
            }
        }
        usort($out, fn ($x, $y) => $x['ticket'] <=> $y['ticket']);

        return $out;
    }

    /** Hash of the table, shown publicly alongside the seed commitment. */
    public static function tableHash(string $competitionRef, array $table): string
    {
        $lines = array_map(fn ($r) => $r['ticket'].'|'.$r['prize'], $table);

        return Verity::sha256(Verity::SPEC.'|instant-table|'.$competitionRef."\n".implode("\n", $lines));
    }
}
