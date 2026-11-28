<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Every spec version a draw can have been made under, and the engine for each. A
 * competition records its spec when it's published (competitions.spec; null = VERITY-1,
 * everything published before VERITY-2 existed) and is verified with that spec forever.
 * VERITY-1's code (DrawEngine, InstantWinAllocator, EntrySnapshot::hash, Picker) and
 * VERITY-2's (VerityTwo, HmacDrbg, Sampler) are frozen; VERITY-3 (VerityThree) is current.
 */
final class Specs
{
    /** What new competitions are published under. */
    public const CURRENT = VerityThree::SPEC;

    public const ALL = [Verity::SPEC, VerityTwo::SPEC, VerityThree::SPEC];

    /** Specs whose outputs are fixed for good (docs/verity/test-vectors.json covers exactly these). */
    public const FROZEN = [Verity::SPEC, VerityTwo::SPEC];

    /** Whether entries under this spec carry their origin (carried entries, spec §13.3) and a ticket label may have several (§13.1). */
    public static function hasOrigins(?string $spec): bool
    {
        return self::of($spec) === VerityThree::SPEC;
    }

    public static function of(?string $spec): string
    {
        $spec ??= Verity::SPEC;
        if (! in_array($spec, self::ALL, true)) {
            throw new VerityException("Unknown spec {$spec}.");
        }

        return $spec;
    }

    public static function run(?string $spec, string $competitionRef, #[\SensitiveParameter] string $serverSeed, array $entries, string $beaconRandomness, int $winnerCount = 1): array
    {
        return match (self::of($spec)) {
            VerityThree::SPEC => VerityThree::run($competitionRef, $serverSeed, $entries, $beaconRandomness, $winnerCount),
            VerityTwo::SPEC => VerityTwo::run($competitionRef, $serverSeed, $entries, $beaconRandomness, $winnerCount),
            default => DrawEngine::run($competitionRef, $serverSeed, $entries, $beaconRandomness, $winnerCount),
        };
    }

    public static function entriesHash(?string $spec, string $competitionRef, array $entries): string
    {
        return match (self::of($spec)) {
            VerityThree::SPEC => VerityThree::entriesHash($competitionRef, $entries),
            VerityTwo::SPEC => VerityTwo::entriesHash($competitionRef, $entries),
            default => EntrySnapshot::hash($competitionRef, $entries),
        };
    }

    public static function allocate(?string $spec, string $competitionRef, #[\SensitiveParameter] string $serverSeed, int $maxTickets, array $prizes): array
    {
        return match (self::of($spec)) {
            VerityThree::SPEC => VerityThree::allocate($competitionRef, $serverSeed, $maxTickets, $prizes),
            VerityTwo::SPEC => VerityTwo::allocate($competitionRef, $serverSeed, $maxTickets, $prizes),
            default => InstantWinAllocator::allocate($competitionRef, $serverSeed, $maxTickets, $prizes),
        };
    }

    /** $maxTickets is part of the VERITY-2 and VERITY-3 hashes (VERITY-1's doesn't cover it). */
    public static function tableHash(?string $spec, string $competitionRef, array $table, int $maxTickets): string
    {
        return match (self::of($spec)) {
            VerityThree::SPEC => VerityThree::tableHash($competitionRef, $table, $maxTickets),
            VerityTwo::SPEC => VerityTwo::tableHash($competitionRef, $table, $maxTickets),
            default => InstantWinAllocator::tableHash($competitionRef, $table),
        };
    }
}
