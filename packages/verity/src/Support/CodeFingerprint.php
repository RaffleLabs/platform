<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Which draw code is running: the SHA-256 of every engine and draw-path source file of this package, as
 * the server reads it now, and one fingerprint per group. The same lists and the same arithmetic as
 * tools/manifest/manifest.mjs, whose output is committed as SOURCE-MANIFEST.txt, so anyone can compare
 * the fingerprint a client site reports (every draw.completed and draw.redrawn event, every verity:check
 * record, Verity::fingerprint()) with the reviewed source at a tag:
 *
 *   group fingerprint = SHA-256 of the group's lines "{sha256}  {path}\n", sorted by path
 *
 * which is `sha256sum` output over the files, hashed again. Paths are relative to the package root;
 * file bytes are hashed as stored (the repository does no line-ending conversion: .gitattributes).
 *
 * This is the server's own statement of what it runs, recorded on the audit chain. It proves nothing
 * against a deliberately falsified deploy (a modified server can report the honest numbers): see
 * docs/verity/THREAT-MODEL.md, "Deploying modified code".
 */
final class CodeFingerprint
{
    /** The engine: pure PHP, every file in the folder. */
    public const ENGINE_DIR = 'src/Engine';

    /** Everything else in the package that decides who is entered, freezes, draws, reveals or publishes. */
    public const DRAW_PATH = [
        'config/verity.php',
        'database/migrations/2026_01_01_000100_create_verity_tables.php',
        'database/migrations/2026_11_12_000100_add_draw_method_to_verity_competitions.php',
        'database/migrations/2026_11_23_000100_create_verity_instant_additions.php',
        'database/migrations/2026_11_26_000100_create_verity_hunts.php',
        'src/Casts/SealedSeed.php',
        'src/Console/AnchorCommand.php',
        'src/Console/ExtendCommand.php',
        'src/Console/ProcessDueCommand.php',
        'src/Console/SealSeedsCommand.php',
        'src/Console/VerifyChainCommand.php',
        'src/Models/AuditEvent.php',
        'src/Models/Competition.php',
        'src/Models/Entry.php',
        'src/Models/EntryGroup.php',
        'src/Models/Hunt.php',
        'src/Models/HuntPick.php',
        'src/Models/InstantAddition.php',
        'src/Models/Redraw.php',
        'src/Models/Winner.php',
        'src/Services/AuditLog.php',
        'src/Services/Beacon.php',
        'src/Services/BeaconNotReady.php',
        'src/Services/Carryovers.php',
        'src/Services/CloseWitnesses.php',
        'src/Services/DrawService.php',
        'src/Services/EntryAllocator.php',
        'src/Services/Hunts.php',
        'src/Services/InstantAdditions.php',
        'src/Services/InstantWins.php',
        'src/Services/Publisher.php',
        'src/Services/Redraws.php',
        'src/Support/ChainRollback.php',
        'src/Support/CodeFingerprint.php',
        'src/Support/DrawReverify.php',
        'src/Support/HuntMap.php',
        'src/Support/InstantAdditionTable.php',
        'src/Support/IntegrityGuards.php',
        'src/Support/Invariants.php',
        'src/Support/OwnerHash.php',
        'src/Support/PublicAudit.php',
        'src/Support/Verification.php',
        'src/Http/VerificationController.php',
        'src/VerityEngine.php',
        'src/VerityServiceProvider.php',
    ];

    public const MANIFEST = 'SOURCE-MANIFEST.txt';

    /** @return array<string, string> path => sha256 (a missing file is "missing") */
    public static function files(string $group): array
    {
        $paths = $group === 'engine' ? self::enginePaths() : self::DRAW_PATH;
        $out = [];
        foreach ($paths as $p) {
            $full = self::root().'/'.$p;
            $out[$p] = is_file($full) ? (string) hash_file('sha256', $full) : 'missing';
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * The group fingerprint over path => sha256 lines (the manifest's arithmetic).
     *
     * @param  array<string, string>  $files
     */
    public static function of(array $files): string
    {
        ksort($files, SORT_STRING);
        $lines = '';
        foreach ($files as $path => $sha) {
            $lines .= "{$sha}  {$path}\n";
        }

        return hash('sha256', $lines);
    }

    /**
     * Both fingerprints, cached until any listed file changes (its size or modification time), so a deploy
     * is reported at once and a request doesn't re-read every file.
     *
     * @return array{engine_sha256:string, draw_path_sha256:string}
     */
    public static function current(): array
    {
        $stat = '';
        foreach ([...self::enginePaths(), ...self::DRAW_PATH] as $p) {
            $full = self::root().'/'.$p;
            $stat .= $p.'|'.(is_file($full) ? filesize($full).'|'.filemtime($full) : '-')."\n";
        }
        $compute = fn () => [
            'engine_sha256' => self::of(self::files('engine')),
            'draw_path_sha256' => self::of(self::files('draw-path')),
        ];
        try {
            return Cache::remember('verity.code-fingerprint:'.sha1($stat), now()->addDay(), $compute);
        } catch (\Throwable) {
            return $compute(); // no cache available: compute it
        }
    }

    /** The version this package says it is (VERSION), e.g. verity-v3.0. */
    public static function version(): string
    {
        $f = self::root().'/VERSION';

        return is_file($f) ? trim((string) file_get_contents($f)) : 'unknown';
    }

    /**
     * Files whose hash differs from the committed SOURCE-MANIFEST.txt, or null when the manifest isn't
     * there. Empty = this install runs exactly the reviewed engine and draw path.
     *
     * @return array<int, string>|null
     */
    public static function manifestMismatches(): ?array
    {
        $manifest = self::root().'/'.self::MANIFEST;
        if (! is_file($manifest)) {
            return null;
        }
        $listed = [];
        foreach (file($manifest, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^([0-9a-f]{64})  (\S+)$/', $line, $m)) {
                $listed[$m[2]] = $m[1];
            }
        }
        $bad = [];
        foreach (self::files('engine') + self::files('draw-path') as $path => $sha) {
            if (($listed[$path] ?? null) !== $sha) {
                $bad[] = $path;
            }
        }

        return $bad;
    }

    /** @return array<int, string> */
    private static function enginePaths(): array
    {
        $paths = [];
        foreach (glob(self::root().'/'.self::ENGINE_DIR.'/*.php') ?: [] as $f) {
            $paths[] = self::ENGINE_DIR.'/'.basename($f);
        }
        sort($paths, SORT_STRING);

        return $paths;
    }

    /** The package root (vendor/rafflelabs/verity in a host app). */
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
