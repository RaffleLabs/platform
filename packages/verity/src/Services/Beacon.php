<?php

namespace RaffleLabs\Verity\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;

/**
 * Public randomness for main draws.
 *
 * The drand round a draw uses is fixed when the competition is published: the
 * first round at least `close_delay_seconds` after its closing time. Entries
 * are frozen and hashed before that round exists, so nobody (including us)
 * can know the result while entries can still change, and we can't pick a
 * different round later. If closing runs too late for the planned round, we
 * commit to a fresh round in the future instead and flag the draw publicly.
 *
 * Every round we use is checked against the quicknet public key (BLS
 * signature, src/Engine/Drand.php), so a relay can't feed us a value it made up.
 * Local demo randomness and the drand fallback are refused in production.
 */
class Beacon
{
    /** Verified drand rounds, shared by every operator on one platform (a round is the same for everyone). */
    public const ROUND_CACHE = 'verity.drand.round:';

    public function usesDrand(): bool
    {
        return config('verity.beacon') === 'drand';
    }

    /** The live site never uses randomness generated on our own server. */
    public static function assertAllowed(): void
    {
        if (app()->isProduction() && config('verity.beacon') !== 'drand') {
            throw new VerityException('The local demo beacon can\'t be used in production. Set VERITY_BEACON=drand.');
        }
    }

    public static function fallbackAllowed(): bool
    {
        return (bool) config('verity.beacon_fallback_to_local') && ! app()->isProduction();
    }

    /** The round a draw closing at $closesAt will use (null when not using drand). */
    public function plannedRound(CarbonInterface $closesAt): ?int
    {
        if (! $this->usesDrand()) {
            return null;
        }

        return Drand::roundAt($closesAt->getTimestamp() + max(0, (int) config('verity.drand.close_delay_seconds')));
    }

    /** The earliest round we may still commit to now: always in the future. */
    public function earliestRound(): int
    {
        return Drand::roundAt(now()->getTimestamp() + max(3, (int) config('verity.drand.commit_ahead_seconds')));
    }

    /**
     * Called while closing (entries just frozen). $latest is drand's own latest round, read just
     * before the close (latestPublished()): a clock check that doesn't depend on this server's
     * clock. A server clock running behind real time would otherwise commit to a planned round that
     * the rest of the world can already see (REV-1).
     *
     * @param  array{round:int, at:int|float}|null  $latest
     * @return array{source:string, round:?int, planned:?int, late:bool, randomness:?string, latest:?int}
     */
    public function commitAtClose(Competition $competition, ?array $latest = null): array
    {
        self::assertAllowed();
        if (! $this->usesDrand()) {
            // Demo only: generated once, now, and stored, so a retried draw can't re-roll.
            return ['source' => 'local-demo', 'round' => null, 'planned' => null, 'late' => false, 'randomness' => bin2hex(random_bytes(32)), 'latest' => null];
        }
        $planned = $competition->beacon_planned_round ?? $this->plannedRound($competition->closes_at);
        $earliest = $this->earliestRound();
        if ($latest) {
            // Round latest+1 wasn't out when it was read; allow for the time since (monotonic clock).
            $since = max(0, (hrtime(true) - $latest['at']) / 1e9);
            $ahead = max(3, (int) config('verity.drand.commit_ahead_seconds'));
            $earliest = max($earliest, (int) $latest['round'] + 1 + (int) ceil(($ahead + $since) / Drand::PERIOD));
        }
        $late = $planned < $earliest;

        return ['source' => 'drand-quicknet', 'round' => $late ? $earliest : $planned, 'planned' => $planned, 'late' => $late, 'randomness' => null, 'latest' => $latest ? (int) $latest['round'] : null];
    }

    /**
     * "Close & draw now" (spec §16.1): the first round safely after this close, not the planned one. The
     * same margins as a late close (commit_ahead_seconds past now, and past drand's own latest round), so
     * the round still can't have been public when the entries froze.
     *
     * @param  array{round:int, at:int|float}|null  $latest
     * @return array{source:string, round:?int, planned:?int, late:bool, randomness:?string, latest:?int}
     */
    public function commitNow(Competition $competition, ?array $latest = null): array
    {
        self::assertAllowed();
        if (! $this->usesDrand()) {
            return ['source' => 'local-demo', 'round' => null, 'planned' => null, 'late' => false, 'randomness' => bin2hex(random_bytes(32)), 'latest' => null];
        }
        $earliest = $this->earliestRound();
        if ($latest) {
            $since = max(0, (hrtime(true) - $latest['at']) / 1e9);
            $ahead = max(3, (int) config('verity.drand.commit_ahead_seconds'));
            $earliest = max($earliest, (int) $latest['round'] + 1 + (int) ceil(($ahead + $since) / Drand::PERIOD));
        }

        return ['source' => 'drand-quicknet', 'round' => $earliest, 'planned' => $competition->beacon_planned_round, 'late' => false, 'randomness' => null, 'latest' => $latest ? (int) $latest['round'] : null];
    }

    /**
     * The round an R2 redraw scheduled at $at commits to (docs/verity/SPEC.md §5.6.1): the
     * close's margins, from the forfeit's own time. $latest as for commitAtClose().
     *
     * @param  array{round:int, at:int|float}|null  $latest
     *                                                       The margins and how long ago $latest was read (whole milliseconds, rounded up) are returned so
     *                                                       they can be published: anyone can then recompute the round exactly.
     * @return array{source:string, round:?int, planned:?int, late:bool, randomness:?string, latest:?int, since_ms:?int, close_delay:int, ahead:int}
     */
    public function commitForRedraw(int $at, ?array $latest = null): array
    {
        self::assertAllowed();
        $delay = max(0, (int) config('verity.drand.close_delay_seconds'));
        $ahead = max(3, (int) config('verity.drand.commit_ahead_seconds'));
        if (! $this->usesDrand()) {
            // Demo only: made now and kept hidden until the redraw runs, as a demo close does.
            return ['source' => 'local-demo', 'round' => null, 'planned' => null, 'late' => false, 'randomness' => bin2hex(random_bytes(32)), 'latest' => null, 'since_ms' => null, 'close_delay' => $delay, 'ahead' => $ahead];
        }
        $since = $latest ? (int) ceil(max(0, hrtime(true) - $latest['at']) / 1e6) : null;
        $r = RedrawR2::round($at, $delay, $ahead, $latest ? (int) $latest['round'] : null, $since === null ? 0 : $since / 1000);

        return ['source' => 'drand-quicknet', 'round' => $r['round'], 'planned' => $r['planned'], 'late' => $r['late'], 'randomness' => null,
            'latest' => $latest ? (int) $latest['round'] : null, 'since_ms' => $since, 'close_delay' => $delay, 'ahead' => $ahead];
    }

    /**
     * The latest round the drand network has published, read from the relays (each answer's BLS
     * signature checked when ext-gmp is there), with the monotonic time it was read. Null when the
     * check is off (VERITY_DRAND_CLOCK_CHECK=false: tests that move the clock) or no relay answered in time: the close then relies on
     * the server's clock alone, as before.
     *
     * @return array{round:int, at:int}|null
     */
    public function latestPublished(): ?array
    {
        // The check can be turned off for tests that move the clock, never in production.
        if (! $this->usesDrand() || (! config('verity.drand.clock_check_at_close') && ! app()->isProduction())) {
            return null;
        }
        $check = Drand::available();
        foreach (array_slice(config('verity.drand.relays'), 0, 2) as $base) {
            try {
                $res = Http::timeout(3)->acceptJson()->get(rtrim($base, '/').'/'.Drand::CHAIN_HASH.'/public/latest')->throw()->json();
                $at = hrtime(true);
                $round = (int) ($res['round'] ?? 0);
                if ($round < 1) {
                    continue;
                }
                if ($check) {
                    if (! Drand::verifyRound($round, (string) ($res['randomness'] ?? ''), (string) ($res['signature'] ?? ''))['valid']) {
                        continue; // a relay can't push the round on (or hold it back) with a made-up answer
                    }
                } elseif ($round > Drand::roundAt(now()->getTimestamp() + 86400)) {
                    continue; // unverified and more than a day ahead of our clock: not believed
                }

                return ['round' => $round, 'at' => $at];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return null;
    }

    public function roundTime(int $round): int
    {
        return Drand::roundTime($round);
    }

    /**
     * The committed randomness for a closed competition.
     *
     * @return array{source:string, round:?int, randomness:string, signature:?string}
     *
     * @throws BeaconNotReady when the committed round has not been published yet
     */
    public function fetch(Competition $competition): array
    {
        $round = $competition->beacon_round ? (int) $competition->beacon_round : null;
        if ($competition->beacon_source === 'drand-quicknet' && $round) {
            $wait = Drand::roundTime($round) - now()->getTimestamp();
            if ($wait > 0) {
                throw new BeaconNotReady($wait);
            }
            try {
                return $this->fetchVerified($round);
            } catch (VerityException $e) {
                if (! self::fallbackAllowed()) {
                    throw $e;
                }
                report($e);

                // Demo fallback: the committed round stays on record, the source says it wasn't used.
                return ['source' => 'local-demo', 'round' => $round, 'randomness' => bin2hex(random_bytes(32)), 'signature' => null];
            }
        }
        if ($competition->beacon_source === 'local-demo') {
            self::assertAllowed();

            return ['source' => 'local-demo', 'round' => null, 'randomness' => $competition->beacon_randomness ?? bin2hex(random_bytes(32)), 'signature' => null];
        }

        throw new VerityException('No beacon round was committed for this draw.');
    }

    /**
     * Fetch a round from the relays. With ext-gmp, one relay returning a round whose
     * signature verifies is proof. Without it, `relays_must_agree` relays must return
     * the same signature and randomness must be SHA-256(signature).
     *
     * @return array{source:string, round:int, randomness:string, signature:string}
     */
    public function fetchVerified(int $round): array
    {
        $checkSignature = $this->canVerifySignatures();
        if (! $checkSignature && app()->isProduction()) {
            // Rule 12: a live draw uses a BLS-verified round. Relays agreeing is a check for local copies
            // without gmp, not a fallback for the live site: the draw waits (and alerts) until gmp is back.
            throw new VerityException('PHP\'s gmp extension is missing: drand signatures can\'t be checked, so the live site won\'t draw. Install php-gmp.');
        }
        // A round already fetched (by any operator on a shared platform) is re-checked, never trusted: only its
        // BLS signature makes it usable, exactly as if a relay had served it.
        $cacheKey = self::ROUND_CACHE.$round;
        $cached = $checkSignature ? Cache::get($cacheKey) : null;
        if (is_array($cached) && Drand::verifyRound($round, (string) ($cached['randomness'] ?? ''), (string) ($cached['signature'] ?? ''))['valid']) {
            return ['source' => 'drand-quicknet', 'round' => $round, 'randomness' => (string) $cached['randomness'], 'signature' => (string) $cached['signature']];
        }
        $needed = max(2, (int) config('verity.drand.relays_must_agree'));
        $agree = [];
        $errors = [];
        foreach (config('verity.drand.relays') as $base) {
            try {
                $res = Http::timeout(8)->acceptJson()
                    ->get(rtrim($base, '/').'/'.Drand::CHAIN_HASH."/public/{$round}")->throw()->json();
                $randomness = (string) ($res['randomness'] ?? '');
                $signature = (string) ($res['signature'] ?? '');
                if ((int) ($res['round'] ?? 0) !== $round) {
                    throw new VerityException('wrong round');
                }
                $found = ['source' => 'drand-quicknet', 'round' => $round, 'randomness' => $randomness, 'signature' => $signature];
                if ($checkSignature) {
                    $v = Drand::verifyRound($round, $randomness, $signature);
                    if (! $v['valid']) {
                        throw new VerityException((string) $v['reason']);
                    }
                    Cache::put($cacheKey, ['randomness' => $randomness, 'signature' => $signature], now()->addDay());

                    return $found;
                }
                if (! preg_match('/^[0-9a-f]{96}$/', $signature) || ! hash_equals(hash('sha256', (string) hex2bin($signature)), $randomness)) {
                    throw new VerityException('randomness is not the hash of the signature');
                }
                $agree[$signature] = ($agree[$signature] ?? 0) + 1;
                if (count($agree) > 1) {
                    throw new VerityException('relays disagree about this round');
                }
                if ($agree[$signature] >= $needed) {
                    return $found;
                }
            } catch (\Throwable $e) {
                $errors[] = (parse_url($base, PHP_URL_HOST) ?: $base).': '.$e->getMessage();
                if (str_contains($e->getMessage(), 'disagree')) {
                    break;
                }
            }
        }

        throw new VerityException("Couldn't get a verified drand round {$round} (".implode('; ', $errors).').');
    }

    /** Whether this server can check a round's BLS signature itself (ext-gmp). */
    protected function canVerifySignatures(): bool
    {
        return Drand::available();
    }
}
