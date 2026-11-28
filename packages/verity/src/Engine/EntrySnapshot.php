<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Freezes the entry list at close. Each entry is a ticket number plus an
 * owner tag (a short hash of the order reference, so buyers can find their
 * entries without names or emails being published).
 *
 * Canonical form, one line per entry, sorted by ticket number ascending:
 *     "{ticket}|{owner_tag}"
 * entries_hash = SHA-256( "VERITY-1|entries|{competition_ref}\n" + lines joined by "\n" )
 */
final class EntrySnapshot
{
    public static function ownerTag(string $orderReference): string
    {
        return substr(Verity::sha256('owner|'.$orderReference), 0, 12);
    }

    /**
     * @param  array<int, array{ticket:int, owner:string}>  $entries
     * @return array<int, array{ticket:int, owner:string}>
     */
    public static function normalise(array $entries): array
    {
        $seen = [];
        foreach ($entries as $e) {
            $t = (int) $e['ticket'];
            if (isset($seen[$t])) {
                throw new VerityException("Duplicate ticket number {$t} in entry list.");
            }
            // Keep the canonical form unambiguous: positive ticket numbers, hex owner tags
            // (a "|" or newline in an owner could make two different lists hash the same).
            if ($t < 1 || ! preg_match('/^[0-9a-f]{1,64}$/', (string) $e['owner'])) {
                throw new VerityException("Malformed entry for ticket {$t}.");
            }
            $seen[$t] = ['ticket' => $t, 'owner' => (string) $e['owner']];
        }
        ksort($seen, SORT_NUMERIC);

        return array_values($seen);
    }

    public static function hash(string $competitionRef, array $entries): string
    {
        $lines = array_map(fn ($e) => $e['ticket'].'|'.$e['owner'], self::normalise($entries));

        return Verity::sha256(Verity::SPEC.'|entries|'.$competitionRef."\n".implode("\n", $lines));
    }
}
