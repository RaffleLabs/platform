<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RaffleLabs\Verity\Console\ProcessDueCommand;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Jobs\DrawWhenReady;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\Alerts;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Services\Beacon;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Services\Publisher;
use RaffleLabs\Verity\Support\ChainRollback;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Support\Verification;
use RaffleLabs\Verity\Tenancy\ClosureTenantRunner;
use RaffleLabs\Verity\Tenancy\Tenancy;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/**
 * The platform additions (spec §9.1, §16.3, §19): one installation running many operators, each in its own
 * database; live draws that draw the moment their round is out; entrants choosing their own numbers; growing
 * prizes (spec §20); cached records of finished competitions.
 */
class PlatformTest extends TestCase
{
    private const REASON = 'Closed live on the draw stream';

    protected function tearDown(): void
    {
        Tenancy::reset();
        foreach (['alpha', 'beta'] as $k) {
            @unlink(storage_path("logs/verity-anchors-{$k}.log"));
        }
        parent::tearDown();
    }

    // ----- one installation, many operators (spec §19) -----

    /** Two operators, each with its own in-memory database, switched the way a tenancy package would. */
    private function twoOperators(): void
    {
        if (self::onMysql()) {
            $this->markTestSkipped('The two-operator test uses two SQLite databases.');
        }
        foreach (['alpha', 'beta'] as $k) {
            config(["database.connections.tenant_{$k}" => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        }
        $current = null;
        $runner = new ClosureTenantRunner(
            keys: fn () => ['alpha', 'beta'],
            run: function (string $key, callable $fn) use (&$current) {
                $prev = DB::getDefaultConnection();
                $was = $current;
                DB::setDefaultConnection("tenant_{$key}");
                $current = $key;
                try {
                    return $fn();
                } finally {
                    DB::setDefaultConnection($prev);
                    $current = $was;
                }
            },
            current: function () use (&$current) {
                return $current;
            },
        );
        $this->verity()->useTenants($runner, fn (string $key) => [
            'ref_prefix' => strtoupper($key).'-',
            'alert_recipients' => ["ops@{$key}.test"],
            'anchor_log' => null, // each operator's default anchor log
        ]);
        foreach (['alpha', 'beta'] as $k) {
            Tenancy::run($k, fn () => Artisan::call('migrate', ['--force' => true]));
        }
    }

    public function test_one_installation_runs_every_operator_in_its_own_database(): void
    {
        $this->twoOperators();
        Mail::fake();
        Carbon::setTestNow('2026-12-01 12:00:00');
        $a = Tenancy::run('alpha', function () {
            $c = $this->verity()->publish(['title' => 'Alpha car', 'max_tickets' => 50, 'closes_at' => now()->addHour()], [['name' => 'Car']]);
            $this->verity()->addEntries($c, 'user:1', 5);

            return $c->ref;
        });
        $b = Tenancy::run('beta', function () {
            $c = $this->verity()->publish(['title' => 'Beta cash', 'max_tickets' => 20, 'closes_at' => now()->addHour()], [['name' => 'Cash']]);
            $this->verity()->addEntries($c, 'user:1', 3);
            $this->verity()->addEntries($c, 'user:2', 2);

            return $c->ref;
        });
        // Each operator's settings applied while it was active.
        $this->assertStringStartsWith('ALPHA-', $a);
        $this->assertStringStartsWith('BETA-', $b);
        $this->assertNull(Tenancy::key());
        $this->assertNotSame('ALPHA-', config('verity.ref_prefix')); // restored afterwards

        // Each database holds only its own operator's competition, with its own audit chain from seq 1.
        foreach (['alpha' => [$a, $b], 'beta' => [$b, $a]] as $k => [$own, $other]) {
            Tenancy::run($k, function () use ($own, $other) {
                $this->assertNotNull(Competition::query()->where('ref', $own)->first());
                $this->assertNull(Competition::query()->where('ref', $other)->first());
                $this->assertSame(1, (int) AuditEvent::query()->min('seq'));
                $this->assertTrue(AuditLog::verifyChain()['valid']);
            });
        }
        // The central database has none of it.
        $this->assertSame(0, Competition::query()->count());

        // One scheduler run closes and draws every operator's due competitions.
        Carbon::setTestNow('2026-12-01 13:00:01');
        $this->artisan('verity:process-due')->expectsOutputToContain('== operator alpha')->expectsOutputToContain('== operator beta')->assertSuccessful();
        foreach (['alpha' => $a, 'beta' => $b] as $k => $ref) {
            Tenancy::run($k, function () use ($ref, $k) {
                $c = Competition::query()->where('ref', $ref)->firstOrFail();
                $this->assertSame('drawn', $c->status);
                $this->assertNotNull(Cache::get(Tenancy::cacheKey(ProcessDueCommand::HEARTBEAT)));
                $this->assertStringContainsString("verity.tenant.{$k}:", Tenancy::cacheKey('x'));
                foreach (Invariants::run() as $row) {
                    $this->assertTrue($row['ok'], "{$k} {$row['name']}: {$row['detail']}");
                }
            });
        }
        $this->assertNull(Cache::get(ProcessDueCommand::HEARTBEAT)); // not written centrally

        // Anchors: one log per operator, each of its own chain.
        $this->artisan('verity:anchor', ['--local' => true])->assertSuccessful();
        foreach (['alpha', 'beta'] as $k) {
            $path = storage_path("logs/verity-anchors-{$k}.log");
            $this->assertFileExists($path);
            Tenancy::run($k, function () use ($path) {
                $this->assertSame($path, ChainRollback::logPath());
                $this->assertNull(ChainRollback::problem());
            });
        }

        // Alerts go to that operator's recipients, naming the operator.
        Tenancy::run('beta', fn () => Alerts::notify('test', 'Something happened', ['detail' => 'x']));
        Mail::assertSent(PlainNotice::class, fn (PlainNotice $m) => $m->hasTo('ops@beta.test') && str_starts_with($m->subjectLine, '[beta] ')
            && str_contains($m->body, 'Operator: beta'));

        // --tenant runs one operator only; it needs a platform.
        $this->artisan('verity:verify-chain', ['--tenant' => 'alpha'])->doesntExpectOutputToContain('== operator')->assertSuccessful();
        Tenancy::reset();
        $this->artisan('verity:verify-chain', ['--tenant' => 'alpha'])->assertFailed();
    }

    public function test_one_operator_failing_does_not_stop_the_others(): void
    {
        $this->twoOperators();
        // Break alpha's database: its run fails, beta's still runs.
        Tenancy::run('alpha', fn () => DB::statement('DROP TABLE verity_competitions'));
        Carbon::setTestNow('2026-12-01 12:00:00');
        $b = Tenancy::run('beta', function () {
            $c = $this->verity()->publish(['title' => 'Beta', 'max_tickets' => 10, 'closes_at' => now()->addMinute()], [['name' => 'P']]);
            $this->verity()->addEntries($c, 'user:1', 2);

            return $c->ref;
        });
        Carbon::setTestNow('2026-12-01 12:01:01');
        $this->artisan('verity:process-due')->expectsOutputToContain('alpha:')->assertFailed();
        $this->assertSame('drawn', Tenancy::run('beta', fn () => Competition::query()->where('ref', $b)->value('status')));
    }

    public function test_a_verified_drand_round_is_shared_between_operators_but_never_trusted_from_the_cache(): void
    {
        $this->useFakeDrand();
        $round = (int) array_key_first(self::rounds());
        $beacon = app(Beacon::class);
        $first = $beacon->fetchVerified($round);
        $sent = count(Http::recorded());
        $this->assertSame($first, $beacon->fetchVerified($round));
        $this->assertSame($sent, count(Http::recorded()), 'the second fetch went to the relays');

        // A cached round that doesn't verify is ignored and fetched again.
        Cache::put(Beacon::ROUND_CACHE.$round, ['randomness' => str_repeat('a', 64), 'signature' => str_repeat('b', 96)], 60);
        $this->assertSame($first, $beacon->fetchVerified($round));
        $this->assertGreaterThan($sent, count(Http::recorded()));
    }

    // ----- live draws (spec §16.3) -----

    public function test_a_live_draw_is_drawn_the_moment_its_round_is_out(): void
    {
        Queue::fake();
        $this->useFakeDrand();
        $next = 4500000;
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 3600));
        $c = $this->verity()->publish(['title' => 'Live', 'max_tickets' => 100, 'closes_at' => self::closesForRound(5000000)], [['name' => 'Car'], ['name' => 'Bike']]);
        for ($i = 0; $i < 12; $i++) {
            $this->verity()->addEntries($c, 'owner:'.($i % 5), 1);
        }

        // Before: nothing to show but the countdown's absence.
        $s = $this->verity()->liveDrawStatus($c);
        $this->assertSame('live', $s['status']);
        $this->assertFalse($s['drawn']);
        $this->assertSame([], $s['winners']);

        // "Close entries" on stream: committed to the next round, and a job waits for it.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 10));
        $c = $this->verity()->liveDraw($c, self::REASON);
        $this->assertSame('closed', $c->status);
        $this->assertSame($next, (int) $c->beacon_round);
        Queue::assertPushed(DrawWhenReady::class, fn (DrawWhenReady $j) => $j->competitionRef === $c->ref && $j->tenant === null);

        $s = $this->verity()->liveDrawStatus($c);
        $this->assertSame('closed', $s['status']);
        $this->assertSame($next, $s['beacon_round']);
        $this->assertSame(10, $s['seconds_to_round']);
        $this->assertFalse($s['drawn']);
        $this->assertSame([], $s['winners'], 'a winner before the round');

        // The job before the round: nothing drawn (it waits and tries again).
        (new DrawWhenReady($c->ref))->handle(app(DrawService::class));
        $this->assertSame('closed', $c->fresh()?->status);

        // The round is out: the job draws it; a poll then shows the winners in position order.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) + 1));
        (new DrawWhenReady($c->ref))->handle(app(DrawService::class));
        $s = $this->verity()->liveDrawStatus($c);
        $this->assertTrue($s['drawn']);
        $this->assertSame([1, 2], array_column($s['winners'], 'position'));
        $this->assertSame(0, $s['seconds_to_round']);
        $this->assertStringEndsWith('/'.$c->ref, $s['verify_url']);
        // A second job finds it drawn and does nothing.
        (new DrawWhenReady($c->ref))->handle(app(DrawService::class));
        $this->assertSame(1, AuditEvent::query()->where('type', 'draw.completed')->count());

        // It verifies like any close & draw now.
        $record = json_decode((string) json_encode($this->verity()->verification($c->fresh())), true);
        $rows = [];
        foreach (RecordVerifier::verify($record) as [$status, $check]) {
            $rows[$check] = $status;
        }
        $this->assertSame('PASS', $rows['close & draw now used the next round']);
        $this->assertNotContains('FAIL', $rows);
    }

    public function test_a_live_page_poll_draws_once_the_round_is_out_without_a_queue(): void
    {
        $this->useFakeDrand();
        $next = 4500000;
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 3600));
        $c = $this->verity()->publish(['title' => 'Live', 'max_tickets' => 100, 'closes_at' => self::closesForRound(5000000)], [['name' => 'Car']]);
        $this->verity()->addEntries($c, 'owner:a', 3);
        $this->verity()->addEntries($c, 'owner:b', 3);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 10));
        $this->verity()->closeAndDrawNow($c, self::REASON);
        $this->assertFalse($this->verity()->liveDrawStatus($c)['drawn']);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next)));
        // Without $drawIfDue a poll only reports.
        $this->assertFalse($this->verity()->liveDrawStatus($c, false)['drawn']);
        $s = $this->verity()->liveDrawStatus($c);
        $this->assertTrue($s['drawn']);
        $this->assertCount(1, $s['winners']);
        $this->assertSame((int) $c->fresh()?->winners()->first()?->entry?->number, $s['winners'][0]['ticket']);
        // Polling again changes nothing.
        $this->assertSame($s['winners'], $this->verity()->liveDrawStatus($c)['winners']);
        $this->assertSame(1, AuditEvent::query()->where('type', 'draw.completed')->count());
    }

    public function test_a_live_draw_on_a_platform_queues_the_operator_with_it(): void
    {
        $this->twoOperators();
        Queue::fake();
        $this->useFakeDrand();
        $next = 4500000;
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 3600));
        $ref = Tenancy::run('beta', function () use ($next) {
            $c = $this->verity()->publish(['title' => 'Live', 'max_tickets' => 100, 'closes_at' => self::closesForRound(5000000)], [['name' => 'Car']]);
            $this->verity()->addEntries($c, 'owner:a', 4);
            Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 10));

            return $this->verity()->liveDraw($c, self::REASON)->ref;
        });
        Queue::assertPushed(DrawWhenReady::class, fn (DrawWhenReady $j) => $j->tenant === 'beta' && $j->competitionRef === $ref);
        // The job, run centrally, switches to beta's database.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) + 1));
        (new DrawWhenReady($ref, 'beta'))->handle(app(DrawService::class));
        $this->assertSame('drawn', Tenancy::run('beta', fn () => Competition::query()->where('ref', $ref)->value('status')));
    }

    // ----- chosen numbers (spec §9.1) -----

    public function test_entrants_can_choose_their_numbers_only_where_the_competition_allows_it(): void
    {
        // Never with instant wins.
        try {
            $this->verity()->publish(['title' => 'No', 'max_tickets' => 100, 'closes_at' => now()->addDay(), 'ticket_allocation' => 'chosen'], [], [['name' => 'I', 'quantity' => 5]]);
            $this->fail('chosen numbers with an instant-win table');
        } catch (VerityException $e) {
            $this->assertSame(Publisher::CHOSEN_WITH_INSTANT, $e->getMessage());
        }
        $random = $this->verity()->publish(['title' => 'Random', 'max_tickets' => 100, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        try {
            $this->verity()->addEntries($random, 'owner:a', 1, ['numbers' => [7]]);
            $this->fail('chose a number in a random competition');
        } catch (VerityException $e) {
            $this->assertStringContainsString("can't choose them", $e->getMessage());
        }
        try {
            $this->verity()->takenNumbers($random);
            $this->fail('listed the taken numbers of a random competition');
        } catch (VerityException) {
        }

        $c = $this->verity()->publish(['title' => 'Pick', 'max_tickets' => 50, 'closes_at' => now()->addDay(), 'ticket_allocation' => 'chosen'], [['name' => 'Car']]);
        $g = $this->verity()->addEntries($c, 'owner:a', 3, ['numbers' => [7, 42, '13']]);
        $this->assertSame([7, 13, 42], DB::table('verity_entries')->where('entry_group_id', $g->id)->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([7, 13, 42], $this->verity()->takenNumbers($c));
        $paid = AuditEvent::query()->where('type', 'order.paid')->latest('seq')->firstOrFail()->payload;
        $this->assertSame([7, 13, 42], $paid['tickets']);

        foreach ([
            [[7], 1, 'Number 7 has just been taken'],
            [[8, 42], 2, 'Number 42 has just been taken'],
            [[8], 2, 'Choose one number per entry'],
            [[0], 1, 'run from 1 to 50'],
            [[51], 1, 'run from 1 to 50'],
            [['x'], 1, 'run from 1 to 50'],
            [[9, 9], 2, 'Number 9 is chosen twice'],
            ['9', 1, 'Choose one number per entry'],
        ] as [$numbers, $qty, $msg]) {
            try {
                $this->verity()->addEntries($c, 'owner:b', $qty, ['numbers' => $numbers]);
                $this->fail('accepted '.json_encode($numbers));
            } catch (VerityException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        // A lucky dip in the same competition: random unsold numbers. A postal entry can choose too.
        $dip = $this->verity()->addEntries($c, 'owner:c', 2);
        $this->assertCount(2, array_diff(DB::table('verity_entries')->where('entry_group_id', $dip->id)->pluck('number')->map(fn ($n) => (int) $n)->all(), [7, 13, 42]));
        $free = min(array_diff(range(1, 50), $this->verity()->takenNumbers($c))); // the dip's numbers are random
        $post = $this->verity()->addPostalEntry($c, 'owner:d', ['numbers' => [$free]]);
        $this->assertSame($free, (int) DB::table('verity_entries')->where('entry_group_id', $post->id)->value('number'));
        $this->assertSame(6, DB::table('verity_entries')->where('competition_id', $c->id)->count());

        // The draw doesn't care how numbers were chosen: it draws and verifies as usual.
        $this->verity()->close($c, 'Closed early for the chosen-numbers test');
        $c = $this->verity()->draw($c->fresh() ?? $c);
        $this->assertSame('drawn', $c->status);
        $this->assertSame('chosen', $this->verity()->verification($c)['verity']['ticket_allocation']);
    }

    // ----- growing prizes (spec §20) -----

    public function test_a_growing_prize_is_fixed_at_the_close_and_paid_at_that_value(): void
    {
        foreach ([
            [['base_pence' => -1, 'per_entry_bp' => 10], 'base_pence'],
            [['base_pence' => 100, 'per_entry_bp' => 0], 'per_entry_bp'],
            [['base_pence' => 100, 'per_entry_bp' => 10001], 'per_entry_bp'],
            [['base_pence' => 100, 'per_entry_bp' => 10, 'cap_pence' => 99], 'cap_pence'],
            [['base_pence' => 100, 'per_entry_bp' => 10, 'bonus' => 1], 'only'],
        ] as [$formula, $msg]) {
            try {
                $this->verity()->publish(['title' => 'Bad', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'J', 'formula' => $formula]]);
                $this->fail('accepted '.json_encode($formula));
            } catch (VerityException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }

        $this->useFakeDrand();
        $round = 4000000;
        $closes = self::closesForRound($round);
        Carbon::setTestNow($closes->copy()->subHour());
        $c = $this->verity()->publish(['title' => 'Jackpot', 'max_tickets' => 500, 'closes_at' => $closes, 'ticket_price_pence' => 250],
            [['name' => 'Jackpot', 'value_pence' => 1, 'formula' => ['base_pence' => 10000, 'per_entry_bp' => 2000]], ['name' => 'Fixed', 'value_pence' => 700]]);
        $published = AuditEvent::query()->where('type', 'competition.published')->latest('seq')->firstOrFail()->payload;
        $this->assertEquals(['base_pence' => 10000, 'per_entry_bp' => 2000, 'cap_pence' => null], $published['end_prizes'][0]['formula']); // MySQL's JSON may reorder keys
        $this->assertSame(10000, $published['end_prizes'][0]['value_pence']); // the base, whatever value was passed
        $this->assertArrayNotHasKey('formula', $published['end_prizes'][1]);
        $this->verity()->addEntries($c, 'owner:a', 7);
        $this->verity()->addPostalEntry($c, 'owner:b'); // free entries count at the ticket price too
        $this->assertSame(10000, $this->verity()->verification($c)['competition']['end_prizes'][0]['value_pence']); // the base until the close

        Carbon::setTestNow($closes->copy()->addSecond());
        $this->verity()->close($c);
        $closed = DrawService::closeRecord($c->fresh() ?? $c)?->payload;
        $this->assertSame([['position' => 1, 'value_pence' => 10000 + intdiv(8 * 250 * 2000, 10000)]], $closed['prize_values']);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($round) + 2));
        $c = $this->verity()->draw($c);
        $this->assertSame([1 => 10400, 2 => 700], DB::table('verity_winners')->where('competition_id', $c->id)->orderBy('position')->pluck('prize_value_pence', 'position')->map(fn ($v) => (int) $v)->all());
        $record = $this->verity()->verification($c);
        $this->assertSame(10400, $record['competition']['end_prizes'][0]['value_pence']);
        $this->assertFalse(RecordVerifier::failed(RecordVerifier::verify($record, false)));
        // A redraw keeps the forfeited prize's value (Redraws copies prize_value_pence).
    }

    public function test_a_growing_prize_carries_its_formula_into_the_next_round(): void
    {
        $c = $this->verity()->publish(['title' => 'Min', 'max_tickets' => 100, 'closes_at' => now()->addHour(), 'min_entries' => 50, 'carry_days' => 7, 'ticket_price_pence' => 100],
            [['name' => 'Jackpot', 'formula' => ['base_pence' => 5000, 'per_entry_bp' => 5000, 'cap_pence' => 9000]]]);
        $this->verity()->addEntries($c, 'owner:a', 3);
        Carbon::setTestNow(now()->addHours(2));
        $this->artisan('verity:process-due')->assertSuccessful();
        $next = Competition::query()->where('ref', $c->ref.'-C2')->firstOrFail();
        $this->assertEquals(['base_pence' => 5000, 'per_entry_bp' => 5000, 'cap_pence' => 9000], $next->endPrizes()->firstOrFail()->formula);
        $this->assertArrayNotHasKey('prize_values', (array) DrawService::closeRecord($c->fresh() ?? $c)?->payload); // carried: never drawn here
    }

    // ----- cached verification records -----

    public function test_a_finished_record_is_cached_until_something_changes(): void
    {
        $c = $this->drawnOnRound(4000000, 10);
        $first = $this->verity()->verification($c);
        DB::enableQueryLog();
        $this->assertSame($first, $this->verity()->verification($c));
        $this->assertLessThan(6, count(DB::getQueryLog()), 'a cached record costs only its key lookups');
        DB::disableQueryLog();
        // A forfeit writes an audit event: a new key, a fresh record.
        $w = Winner::query()->where('competition_id', $c->id)->firstOrFail();
        $this->verity()->redraw($w, 'No response', 'operator:1', 'operator:2');
        $this->assertNotSame($first, $this->verity()->verification($c));
        // Off when set to 0; never for a competition that isn't finished.
        config(['verity.record_cache_seconds' => 0]);
        $this->assertSame(Verification::record($c->fresh() ?? $c), $this->verity()->verification($c));
    }
}
