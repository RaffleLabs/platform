<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;

/**
 * Races, run for real: several PHP processes (tests/Support/race-worker.php), each with its own application
 * and database connection, released at the same moment against one database. They share nothing else.
 *
 * The database is a SQLite file (busy timeout 10 s), or MySQL when VERITY_TEST_MYSQL_DATABASE is set
 * (with VERITY_TEST_MYSQL_HOST, _PORT, _USER, _PASSWORD). SQLite allows one writer at a time, so its races
 * test the engine's claims (the conditional update of revealed_at, the label check) and the guards under
 * real interleaving, while row locks (lockForUpdate) are a no-op there; on MySQL the same tests also go
 * through the row locks.
 */
class ConcurrencyTest extends TestCase
{
    private const WORKERS = 6;

    private ?string $file = null;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        if (getenv('VERITY_TEST_MYSQL_DATABASE')) {
            $conn = self::mysqlConnection();
        } else {
            $this->file = sys_get_temp_dir().'/verity-race-'.getmypid().'.sqlite';
            @unlink($this->file);
            touch($this->file);
            $conn = ['driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000];
        }
        $app['config']->set('database.connections.race', $conn);
        $app['config']->set('database.default', 'race');
    }

    /** Migrated and committed (no wrapping transaction), so the worker processes see it. */
    public function refreshDatabase(): void
    {
        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->file) {
            @unlink($this->file);
        }
    }

    /**
     * Start one worker per job, wait until all are connected, release them together, collect their outcomes.
     *
     * @param  array<int, array<string, mixed>>  $jobs
     * @return array<int, array<string, mixed>>
     */
    private function race(array $jobs): array
    {
        $tag = sys_get_temp_dir().'/verity-race-'.getmypid().'-'.bin2hex(random_bytes(4));
        $go = "{$tag}.go";
        $procs = [];
        foreach ($jobs as $i => $job) {
            file_put_contents("{$tag}.{$i}.json", json_encode($job + [
                'connection' => config('database.connections.race'), 'app_key' => config('app.key'),
                'seed_key' => config('verity.seed_key'), 'pepper' => config('verity.owner_pepper'),
                'go_file' => $go, 'ready_file' => "{$tag}.{$i}.ready",
            ]));
            $p = proc_open([PHP_BINARY, dirname(__DIR__).'/Support/race-worker.php', "{$tag}.{$i}.json"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assertIsResource($p);
            $procs[] = [$p, $pipes];
        }
        $deadline = microtime(true) + 60;
        while (count(glob("{$tag}.*.ready") ?: []) < count($jobs) && microtime(true) < $deadline) {
            usleep(20000);
        }
        $this->assertCount(count($jobs), glob("{$tag}.*.ready") ?: [], 'every worker connected before the start');
        touch($go);
        $out = [];
        foreach ($procs as [$p, $pipes]) {
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            proc_close($p);
            $r = json_decode(trim($stdout), true);
            $this->assertIsArray($r, "worker output: {$stdout} {$stderr}");
            $out[] = $r;
        }
        array_map('unlink', glob("{$tag}.*") ?: []);

        return $out;
    }

    /** Losers of a race may fail, but only by being refused: never a half-done write. */
    private function assertRefusals(array $failed): void
    {
        foreach ($failed as $f) {
            $this->assertContains($f['error'], ['RaffleLabs\Verity\Engine\VerityException', QueryException::class], json_encode($f));
        }
    }

    private function assertDatabaseConsistent(): void
    {
        $this->assertTrue(AuditLog::verifyChain()['valid']);
        $failing = array_filter(Invariants::run(), fn ($r) => ! $r['ok']);
        $this->assertSame([], array_values($failing));
    }

    public function test_concurrent_plays_of_one_entry_reveal_it_once(): void
    {
        // Every ticket wins, so a second reveal would mean a second prize.
        $c = $this->verity()->publish(['title' => 'Race', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [], [['name' => 'Cash', 'quantity' => 10]]);
        $entry = Entry::query()->where('entry_group_id', $this->verity()->addEntries($c, 'owner:a', 1)->id)->firstOrFail();

        $results = $this->race(array_fill(0, self::WORKERS, ['action' => 'play', 'entry' => $entry->id]));

        $ok = array_filter($results, fn ($r) => $r['ok']);
        $this->assertRefusals(array_filter($results, fn ($r) => ! $r['ok']));
        $this->assertNotEmpty($ok);
        $this->assertCount(1, array_filter($ok, fn ($r) => $r['result']['fresh']), 'exactly one caller revealed it');
        foreach ($ok as $r) {
            $this->assertTrue($r['result']['won']);
        }
        $this->assertSame(1, DB::table('verity_winners')->where('entry_id', $entry->id)->count());
        $this->assertSame(1, DB::table('verity_audit_events')->where('type', 'instant.won')->count());
        $this->assertDatabaseConsistent();
    }

    public function test_concurrent_play_next_never_hands_out_one_entry_twice(): void
    {
        $c = $this->verity()->publish(['title' => 'Race next', 'max_tickets' => 20, 'closes_at' => now()->addDay()], [], [['name' => 'Cash', 'quantity' => 20]]);
        $this->verity()->addEntries($c, 'owner:a', 4);

        $results = $this->race(array_fill(0, self::WORKERS + 2, ['action' => 'play_next', 'competition' => $c->ref, 'owner' => 'owner:a']));

        $this->assertRefusals(array_filter($results, fn ($r) => ! $r['ok']));
        $played = array_values(array_filter(array_map(fn ($r) => $r['ok'] && $r['result'] ? $r['result'] : null, $results)));
        $ids = array_column($played, 'entry');
        $this->assertSame(count($ids), count(array_unique($ids)), 'no entry was given to two callers');
        foreach ($played as $p) {
            $this->assertTrue($p['fresh']);
        }
        $this->assertSame(count($ids), DB::table('verity_entries')->where('competition_id', $c->id)->whereNotNull('revealed_at')->count());
        $this->assertSame(count($ids), DB::table('verity_winners')->where('competition_id', $c->id)->count());
        $this->assertDatabaseConsistent();
    }

    public function test_concurrent_entries_on_one_label_only_one_gets_in(): void
    {
        $c = $this->verity()->publish(['title' => 'Race label', 'spec' => 'VERITY-2', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']]);

        $results = $this->race(array_map(fn ($i) => ['action' => 'add_label', 'competition' => $c->ref, 'owner' => "owner:{$i}", 'label' => 'LBL-1'], range(1, self::WORKERS)));

        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']), json_encode($results));
        $this->assertRefusals(array_filter($results, fn ($r) => ! $r['ok']));
        $this->assertSame(1, DB::table('verity_entries')->where('competition_id', $c->id)->where('label', 'LBL-1')->count());
        $this->assertSame(1, DB::table('verity_entry_groups')->where('competition_id', $c->id)->count());
        $this->assertSame(1, DB::table('verity_audit_events')->where('type', 'order.paid')->count());
        $this->assertDatabaseConsistent();
    }

    public function test_on_sqlite_immediate_transactions_turn_lock_errors_into_clean_refusals(): void
    {
        // With SQLite's default (deferred) transactions the losers above may fail with "database is locked":
        // safe, but a host sees failed fulfilments. INTEGRATION.md tells SQLite hosts to use IMMEDIATE.
        if ($this->file === null) {
            $this->markTestSkipped('SQLite only');
        }
        if (! str_contains((string) file_get_contents((string) (new \ReflectionClass(SQLiteConnection::class))->getFileName()), 'transaction_mode')) {
            $this->markTestSkipped('this Laravel has no SQLite transaction_mode');
        }
        if (PHP_VERSION_ID < 80400) {
            // Laravel applies transaction_mode only on PHP 8.4+ (SQLiteConnection::executeBeginTransactionStatement);
            // before that every transaction is DEFERRED whatever the config says.
            $this->markTestSkipped('SQLite transaction_mode needs PHP 8.4+');
        }
        config(['database.connections.race.transaction_mode' => 'IMMEDIATE']);
        DB::purge('race');
        $c = $this->verity()->publish(['title' => 'Race label', 'spec' => 'VERITY-2', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']]);

        $results = $this->race(array_map(fn ($i) => ['action' => 'add_label', 'competition' => $c->ref, 'owner' => "owner:{$i}", 'label' => 'LBL-1'], range(1, self::WORKERS)));

        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        foreach (array_filter($results, fn ($r) => ! $r['ok']) as $f) {
            $this->assertSame('LBL-1 is already entered in '.$c->ref.'.', $f['message'], json_encode($f));
        }
        $this->assertDatabaseConsistent();
    }

    public function test_the_claim_path_a_play_takes(): void
    {
        // In one process, two callers holding the same (stale) entry: the claim is a conditional update of
        // revealed_at, and only the caller whose update changed the row records a win.
        $c = $this->verity()->publish(['title' => 'Claim', 'max_tickets' => 5, 'closes_at' => now()->addDay()], [], [['name' => 'Cash', 'quantity' => 5]]);
        $group = $this->verity()->addEntries($c, 'owner:a', 1);
        $first = Entry::query()->where('entry_group_id', $group->id)->firstOrFail();
        $second = Entry::query()->whereKey($first->id)->firstOrFail();

        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = strtolower(str_replace(['"', '`'], '', $q->sql)); // the same on SQLite and MySQL
        });
        $a = $this->verity()->play($first);
        $b = $this->verity()->play($second);

        $this->assertTrue($a['fresh']);
        $this->assertFalse($b['fresh']);
        $this->assertSame($a['winner_id'], $b['winner_id']);
        $claims = array_values(array_filter($sql, fn ($s) => str_starts_with($s, 'update verity_entries set revealed_at')));
        $this->assertCount(2, $claims);
        foreach ($claims as $s) {
            $this->assertStringContainsString('revealed_at is null', $s);
        }
        $inserts = array_keys(array_filter($sql, fn ($s) => str_starts_with($s, 'insert into verity_winners')));
        $this->assertCount(1, $inserts, 'one win recorded');
        $this->assertLessThan($inserts[0], array_search($claims[0], $sql, true), 'the claim comes before the win');

        // And underneath, the guards: a second win for the entry, or un-playing it, is refused.
        foreach ([
            fn () => DB::table('verity_winners')->insert(['competition_id' => $c->id, 'entry_id' => $first->id, 'type' => 'instant', 'prize_key' => 'p1', 'prize_name' => 'Cash', 'prize_value_pence' => 0, 'owner_ref' => 'owner:a', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]),
            fn () => DB::table('verity_entries')->where('id', $first->id)->update(['revealed_at' => null]),
        ] as $i => $attack) {
            try {
                $attack();
                $this->fail("attack {$i} not refused");
            } catch (QueryException $e) {
                $this->assertStringContainsString(IntegrityGuards::MESSAGE, $e->getMessage());
            }
        }
    }
}
