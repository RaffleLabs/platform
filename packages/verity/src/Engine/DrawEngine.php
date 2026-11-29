<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Main draw. Pure function of its inputs, so anyone holding the revealed seed,
 * the published entry list and the beacon value gets the same winners.
 */
final class DrawEngine
{
    /**
     * @param  array<int, array{ticket:int, owner:string}>  $entries
     * @return array{
     *     spec:string, competition_ref:string, commitment:string, entries_hash:string,
     *     entry_count:int, beacon:string, draw_seed:string,
     *     winners: array<int, array{position:int, ticket:int, owner:string, index:int, counter:int}>
     * }
     */
    public static function run(string $competitionRef, #[\SensitiveParameter] string $serverSeed, array $entries, string $beaconRandomness, int $winnerCount = 1): array
    {
        Verity::assertSeed($serverSeed);
        if (! preg_match('/^[0-9a-f]{16,128}$/', $beaconRandomness)) {
            throw new VerityException('Beacon randomness must be lowercase hex.');
        }

        $pool = EntrySnapshot::normalise($entries);
        if (count($pool) === 0) {
            throw new VerityException('No entries to draw from.');
        }
        if ($winnerCount < 1 || $winnerCount > count($pool)) {
            throw new VerityException('Invalid number of winners.');
        }

        $entriesHash = EntrySnapshot::hash($competitionRef, $pool);
        $drawSeed = Verity::hmac($serverSeed, Verity::SPEC.'|draw|'.$competitionRef.'|'.$entriesHash.'|'.$beaconRandomness);

        $winners = [];
        for ($p = 1; $p <= $winnerCount; $p++) {
            $s = Picker::sample($drawSeed, 'pick|'.$p, count($pool));
            $chosen = $pool[$s['value']];
            $winners[] = [
                'position' => $p,
                'ticket' => $chosen['ticket'],
                'owner' => $chosen['owner'],
                'index' => $s['value'],
                'counter' => $s['counter'],
            ];
            array_splice($pool, $s['value'], 1); // without replacement
        }

        return [
            'spec' => Verity::SPEC,
            'competition_ref' => $competitionRef,
            'commitment' => Verity::commitment($serverSeed),
            'entries_hash' => $entriesHash,
            'entry_count' => count($entries),
            'beacon' => $beaconRandomness,
            'draw_seed' => $drawSeed,
            'winners' => $winners,
        ];
    }
}
