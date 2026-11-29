<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Casts\SealedSeed;
use RaffleLabs\Verity\Console\ProcessDueCommand;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * The settings a fair, verifiable draw depends on (verity:check). Each row: key, label, ok, level
 * (FAIL or warn), note. In production any failing FAIL row makes verity:check exit 1; run it in the
 * deploy pipeline and hourly. The result is recorded on the audit chain with the code fingerprint, so
 * the chain itself says which engine the site ran.
 */
final class SecurityChecks
{
    /** @return array<int, array{key:string, label:string, ok:bool, level:string, note:string}> */
    public static function run(): array
    {
        $prod = app()->isProduction();
        $rows = [];
        $add = function (string $key, string $label, bool $ok, string $level, string $note = '') use (&$rows) {
            $rows[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'level' => $level, 'note' => $ok ? '' : $note];
        };

        $add('beacon', 'Draws use the drand beacon (VERITY_BEACON=drand)', config('verity.beacon') === 'drand', 'FAIL',
            'Local randomness isn\'t verifiable and is refused in production.');
        $add('gmp', 'ext-gmp is loaded, so drand BLS signatures are checked here', Drand::available(), 'FAIL',
            'Without it the live site won\'t draw. Install php-gmp.');
        $add('fallback', 'No local-randomness fallback (VERITY_BEACON_FALLBACK off)', ! config('verity.beacon_fallback_to_local'), 'FAIL',
            'Turn it off: a live draw must wait for drand.');
        $add('clock', 'drand clock check at close is on (VERITY_DRAND_CLOCK_CHECK)', (bool) config('verity.drand.clock_check_at_close'), 'FAIL',
            'Without it a server clock behind real time could commit to a round already public (REV-1).');
        $add('delay', 'drand close delay is at least 60 seconds (VERITY_DRAND_CLOSE_DELAY)', (int) config('verity.drand.close_delay_seconds') >= 60, 'FAIL',
            'A redraw committed with less fails verification (spec §5.6.1).');
        // G-5: the data, not only the settings. A close, draw or redraw made on local randomness (a demo, a
        // test, a fallback, or the settings changed and changed back) is public as local-demo and unverifiable.
        $local = self::localRandomness();
        $add('local_draws', 'No close, draw or redraw in this database used local randomness', $local === [], 'FAIL',
            count($local).' made on local randomness ('.implode(', ', array_slice($local, 0, 8)).(count($local) > 8 ? ' …' : '').'): every verifier reports them unverifiable. '
            .'A live site starts from an empty database; if these are real, void or re-run them in the open and say so publicly.');
        $add('relays', 'At least two drand relays are configured', count((array) config('verity.drand.relays')) >= 2, 'warn', 'One relay down would hold every draw.');

        $seedKey = (string) config('verity.seed_key');
        $add('seed_key', 'Seeds are sealed with their own key (VERITY_SEED_KEY)', $seedKey !== '' && $seedKey !== (string) config('app.key'), 'FAIL',
            'Run php artisan verity:seal-seeds --new-key, put it in the environment, keep an offline copy, then verity:seal-seeds.');
        $unsealed = 0;
        if ($seedKey !== '') {
            Competition::query()->whereNull('revealed_seed')->select(['id', 'server_seed'])->each(function (Competition $c) use (&$unsealed) {
                $raw = $c->getRawOriginal('server_seed');
                if (is_string($raw) && ! SealedSeed::sealedWithCurrentKey($raw)) {
                    $unsealed++;
                }
            });
            if (Schema::hasTable('verity_hunts')) { // spec §18: hunt seeds are sealed the same way
                foreach (DB::table('verity_hunts')->whereNull('revealed_seed')->pluck('hunt_seed') as $raw) {
                    if (is_string($raw) && ! SealedSeed::sealedWithCurrentKey($raw)) {
                        $unsealed++;
                    }
                }
            }
        }
        $add('sealed', 'Every unrevealed seed is sealed with the current seed key', $unsealed === 0, 'FAIL', "{$unsealed} seed(s) still sealed with the app key: run php artisan verity:seal-seeds.");
        $add('pepper', 'Owner hashes use their own pepper (VERITY_OWNER_PEPPER)', (string) config('verity.owner_pepper') !== '', 'warn',
            'Derived from APP_KEY: rotating APP_KEY would break every owner_hash check.');

        $missing = IntegrityGuards::missing();
        $add('guards', 'Database integrity guards are installed', $missing === [], 'FAIL',
            IntegrityGuards::supported() ? 'Missing: '.implode(', ', array_slice($missing, 0, 8)).'. Run php artisan migrate, or IntegrityGuards::install().' : 'Use SQLite or MySQL/MariaDB: '.DB::getDriverName().' gets no guards.');
        // MySQL error 1419. FAIL while guards are missing (this is why); with them in place (installed by a
        // privileged user) it's a warning: a later migration that reinstalls them would be refused.
        $blocked = IntegrityGuards::triggerBlocker();
        $add('trigger_privilege', 'This database user can create the guards (MySQL binary logging, SUPER)', $blocked === null, $missing === [] ? 'warn' : 'FAIL',
            $missing === [] ? "{$blocked} The guards are in place now, but reinstalling them would be refused." : (string) $blocked);

        $chain = AuditLog::verifyChain();
        $add('chain', 'The audit chain re-hashes from genesis', $chain['valid'], 'FAIL', "Broken at seq {$chain['broken_at']}: {$chain['reason']}");
        $add('rollback', 'The last anchor is still in the chain', ($why = ChainRollback::problem()) === null, 'FAIL', (string) $why);

        $add('tsa', 'Closes are timestamped by an RFC 3161 authority (VERITY_TSA_URL)', (string) config('verity.tsa_url') !== '', 'warn', 'Closes are then witnessed by email only (threat model G-8).');
        $add('anchors', 'Anchors and witnesses go to independent people (VERITY_ANCHOR_EMAILS)', (array) config('verity.anchor_recipients') !== [], 'warn', 'The anchor is only in the local log.');
        $add('alerts', 'Operator alerts have somewhere to go (VERITY_ALERT_EMAILS)', (array) config('verity.alert_recipients') !== [], 'warn', 'Failing checks are only logged and dispatched as AlertRaised.');

        $tick = Cache::get(Tenancy::cacheKey(ProcessDueCommand::HEARTBEAT));
        $add('scheduler', 'verity:process-due ran in the last 5 minutes', is_int($tick) && now()->getTimestamp() - $tick < 300, 'warn', 'Add it to the scheduler, every minute (INTEGRATION.md).');

        $bad = CodeFingerprint::manifestMismatches();
        $add('manifest', 'The engine and draw path match SOURCE-MANIFEST.txt', $bad === [], 'FAIL',
            $bad === null ? 'SOURCE-MANIFEST.txt is missing from the package.' : 'Changed: '.implode(', ', array_slice($bad, 0, 8)));

        $add('debug', 'APP_DEBUG is off', ! config('app.debug') || ! $prod, 'FAIL', 'Debug pages can leak sealed seeds and keys.');

        return $rows;
    }

    /**
     * Competitions (and redraws, as "{ref} redraw {n}") committed to a beacon other than drand.
     *
     * @return array<int, string>
     */
    public static function localRandomness(): array
    {
        $found = Competition::query()->whereNotNull('beacon_source')->where('beacon_source', '!=', 'drand-quicknet')->orderBy('id')->pluck('ref')->all();
        $redraws = DB::table('verity_redraws as r')->join('verity_competitions as c', 'c.id', '=', 'r.competition_id')
            ->whereNotNull('r.beacon_source')->where('r.beacon_source', '!=', 'drand-quicknet')->orderBy('r.id')
            ->get(['c.ref', 'r.number'])->map(fn ($r) => "{$r->ref} redraw {$r->number}")->all();

        return array_values(array_map('strval', array_merge($found, $redraws)));
    }

    /** @return array<int, array{key:string, label:string, ok:bool, level:string, note:string}> */
    public static function runAndRecord(): array
    {
        $rows = self::run();
        $failing = array_values(array_filter($rows, fn ($r) => ! $r['ok']));
        AuditLog::record('check.run', [
            'check' => 'settings',
            'ok' => ! array_filter($failing, fn ($r) => $r['level'] === 'FAIL'),
            'failing' => implode(', ', array_column($failing, 'key')),
            // Which environment ran it: a check that passed outside production says nothing about the live site (G-5).
            'env' => (string) app()->environment(),
            'version' => CodeFingerprint::version(),
        ] + CodeFingerprint::current());

        return $rows;
    }
}
