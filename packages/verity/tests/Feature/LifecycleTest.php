<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\CompetitionClosed;
use RaffleLabs\Verity\Events\CompetitionDrawn;
use RaffleLabs\Verity\Events\WinnerDrawn;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Services\Beacon;
use RaffleLabs\Verity\Services\BeaconNotReady;
use RaffleLabs\Verity\Support\DrawReverify;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;

class LifecycleTest extends TestCase
{
    public function test_publish_enter_close_draw_on_a_real_drand_round_and_reverify(): void
    {
        Event::fake([CompetitionClosed::class, CompetitionDrawn::class, WinnerDrawn::class]);
        $c = $this->drawnOnRound(5000000, 30, [], 3);

        $this->assertSame('drawn', $c->status);
        $this->assertSame('VERITY-3', $c->spec);
        $this->assertSame('drand-quicknet', $c->beacon_source);
        $this->assertSame(5000000, (int) $c->beacon_round);
        $this->assertFalse((bool) $c->beacon_late);
        $this->assertSame(self::rounds()['5000000']['randomness'], $c->beacon_randomness);
        $this->assertSame($c->commitment, Verity::commitment((string) $c->revealed_seed));
        $this->assertSame(3, Winner::query()->where('competition_id', $c->id)->where('type', 'main')->count());
        $this->assertSame([], DrawReverify::problems($c, true));
        $this->assertTrue(AuditLog::verifyChain()['valid']);
        foreach (Invariants::run() as $row) {
            $this->assertTrue($row['ok'], "{$row['name']}: {$row['detail']}");
        }
        Event::assertDispatched(CompetitionClosed::class);
        Event::assertDispatched(CompetitionDrawn::class);
        Event::assertDispatchedTimes(WinnerDrawn::class, 3);

        // The engine re-run from the published record alone gives the same winners.
        $v = $this->verity()->verification($c);
        $run = Specs::run($v['verity']['spec'], $c->ref, $v['verity']['revealed_seed'], $v['entries'], $v['verity']['beacon_randomness'], 3);
        $this->assertSame($v['winning_tickets'], array_column($run['winners'], 'ticket'));
        $this->assertSame($v['verity']['entries_hash'], $run['entries_hash']);
        $this->assertNotEmpty($v['audit']);
        $this->assertArrayHasKey('engine_sha256', $v['engine']);
        $completed = AuditEvent::query()->where('type', 'draw.completed')->firstOrFail();
        $this->assertSame($v['engine']['engine_sha256'], $completed->payload['engine_sha256']);
    }

    public function test_the_draw_waits_for_its_round_and_refuses_a_round_already_public(): void
    {
        $this->useFakeDrand();
        $closes = self::closesForRound(5000000);
        Carbon::setTestNow($closes->copy()->subMinute());
        $c = $this->verity()->publish(['title' => 'Wait', 'max_tickets' => 10, 'closes_at' => $closes], [['name' => 'Prize']]);
        $this->verity()->addEntries($c, 'a', 2);
        Carbon::setTestNow($closes->copy()->addSecond());
        $c = $this->verity()->close($c);
        try {
            $this->verity()->draw($c);
            $this->fail('drew before the round was out');
        } catch (BeaconNotReady $e) {
            $this->assertGreaterThan(0, $e->secondsToWait);
        }
        $this->assertSame('closed', $c->fresh()?->status);
    }

    public function test_a_late_close_commits_to_a_fresh_future_round_and_says_so(): void
    {
        $this->useFakeDrand();
        $closes = self::closesForRound(1000);
        Carbon::setTestNow($closes->copy()->subMinute());
        $c = $this->verity()->publish(['title' => 'Late', 'max_tickets' => 10, 'closes_at' => $closes], [['name' => 'Prize']]);
        $this->verity()->addEntries($c, 'a', 1);
        Carbon::setTestNow($closes->copy()->addMinutes(10)); // the scheduler was down
        $c = $this->verity()->close($c);
        $this->assertTrue($c->beacon_late);
        $this->assertSame(1000, (int) $c->beacon_planned_round);
        $this->assertGreaterThan(1000, (int) $c->beacon_round);
        $closed = AuditEvent::query()->where('type', 'competition.closed')->firstOrFail();
        $this->assertSame(600, $closed->payload['closed_late_seconds']);
    }

    public function test_local_beacon_cycle_with_instant_wins_free_and_postal_entries(): void
    {
        $c = $this->verity()->publish(
            ['title' => 'Mixed', 'max_tickets' => 200, 'closes_at' => now()->addDay(), 'ticket_price_pence' => 250],
            [['name' => 'Car', 'value_pence' => 2_000_000]],
            [['name' => 'Cash 10', 'quantity' => 5, 'value_pence' => 1000], ['name' => 'Cash 50', 'quantity' => 1, 'value_pence' => 5000]],
        );
        $this->assertNotNull($c->instant_table_hash);
        $this->assertSame(6, $c->instantTickets()->count());
        $paid = $this->verity()->addEntries($c, 'user:1', 50, ['host_ref' => 'A1']);
        $again = $this->verity()->addEntries($c, 'user:1', 50, ['host_ref' => 'A1']);
        $this->assertSame($paid->id, $again->id, 'a retried fulfilment allocates nothing more');
        $this->assertSame(12500, $paid->total_pence);
        $this->verity()->addEntries($c, 'user:2', 3, ['source' => 'free']);
        $this->verity()->addPostalEntry($c, 'postal:jane');
        $this->assertSame(54, $c->fresh()?->tickets_sold);

        $plays = $this->verity()->playGroup($paid, 100);
        $this->assertSame(50, $plays['played']);
        $won = collect($plays['entries'])->where('won', true)->count();
        $this->assertSame($won, Winner::query()->where('type', 'instant')->count());

        $c = $this->verity()->close($c, 'Closing early in the test to draw it now');
        $c = $this->verity()->draw($c);
        $this->assertSame('drawn', $c->status);
        $this->assertSame([], DrawReverify::problems($c));
        $v = $this->verity()->verification($c);
        $this->assertCount(6, $v['instant_table']);
        $this->assertSame($c->instant_table_hash, $v['verity']['instant_table_hash']);
        $this->assertSame(54, $v['competition']['tickets_sold']);
        foreach (Invariants::run() as $row) {
            $this->assertTrue($row['ok'], "{$row['name']}: {$row['detail']}");
        }
    }

    public function test_nothing_secret_is_published_before_the_draw(): void
    {
        $c = $this->verity()->publish(['title' => 'Secret', 'max_tickets' => 50, 'closes_at' => now()->addDay()],
            [['name' => 'P']], [['name' => 'Instant', 'quantity' => 2]]);
        $this->verity()->addEntries($c, 'o', 5);
        $v = $this->verity()->verification($c);
        $this->assertNull($v['verity']['revealed_seed']);
        $this->assertNull($v['verity']['instant_table_hash']);
        $this->assertNull($v['entries']);
        $this->assertNull($v['instant_table']);
        $this->assertArrayNotHasKey('tickets_sold', $v['competition']);
        $json = (string) json_encode($v);
        $this->assertStringNotContainsString($c->server_seed, $json);
        $this->assertStringNotContainsString((string) $c->instant_table_hash, $json, 'the unsalted table hash stays back (LEAK-1)');
        $this->assertArrayNotHasKey('server_seed', $c->toArray());
        $c = $this->verity()->close($c, 'Closing early in the test, before the draw runs');
        $this->assertNull($this->verity()->verification($c)['verity']['revealed_seed']);
    }

    public function test_entry_rules(): void
    {
        $c = $this->verity()->publish(['title' => 'Rules', 'max_tickets' => 10, 'max_per_person' => 3, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 3);
        $this->expectExceptionObject(new VerityException('Already the maximum 3 entries in this competition.'));
        $this->verity()->addEntries($c, 'x', 1);
    }

    public function test_sold_out_and_closed_competitions_take_no_entries(): void
    {
        $c = $this->verity()->publish(['title' => 'Small', 'max_tickets' => 3, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 3);
        try {
            $this->verity()->addEntries($c, 'y', 1);
            $this->fail('sold out');
        } catch (VerityException $e) {
            $this->assertStringContainsString('no longer accepting', $e->getMessage());
        }
        $c = $this->verity()->close($c); // sold out: no reason needed
        $this->expectException(VerityException::class);
        $this->verity()->addEntries($c, 'y', 1, ['ordered_at' => now()->subDay()]);
    }

    public function test_an_empty_competition_is_void_and_never_drawn(): void
    {
        $c = $this->verity()->publish(['title' => 'Empty', 'max_tickets' => 3, 'closes_at' => now()->addMinute()], [['name' => 'P']]);
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('void', $c->fresh()?->status);
        $this->assertNull($c->fresh()?->revealed_seed);
    }

    public function test_extend_is_recorded_first_and_moves_the_planned_round(): void
    {
        $this->useFakeDrand();
        $c = $this->verity()->publish(['title' => 'Extend', 'max_tickets' => 3, 'closes_at' => now()->addHour()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 1);
        $before = (int) $c->fresh()?->beacon_planned_round;
        $c = $this->verity()->extend($c, now()->addHours(2), 'The site was down for an hour');
        $this->assertSame(app(Beacon::class)->plannedRound($c->closes_at), (int) $c->beacon_planned_round);
        $this->assertGreaterThan($before + 1100, (int) $c->beacon_planned_round);
        $this->assertSame('competition.extended', AuditEvent::query()->orderByDesc('seq')->value('type'));
        $this->expectException(VerityException::class);
        $this->verity()->extend($c, now()->addMinutes(30), 'Trying to close it earlier');
    }
}
