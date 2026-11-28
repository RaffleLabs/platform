<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\BeaconNotReady;
use RaffleLabs\Verity\Support\DrawReverify;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;

class RedrawAndCarryTest extends TestCase
{
    private function assertInvariants(): void
    {
        foreach (Invariants::run() as $row) {
            $this->assertTrue($row['ok'], "{$row['name']}: {$row['detail']}");
        }
    }

    public function test_r2_redraw_commits_to_a_future_round_and_draws_from_it_once(): void
    {
        $c = $this->drawnOnRound(1000, 15);
        $winner = Winner::query()->where('competition_id', $c->id)->where('type', 'main')->firstOrFail();

        // Forfeit at a moment whose redraw round (scheduled + 60 s) is the real round 5,000,000.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) - 60));
        $r = $this->verity()->redraw($winner, 'ID check failed', 'admin:7', 'admin:9');
        $this->assertNotNull($r);
        $this->assertSame('scheduled', $r->status);
        $this->assertSame(5000000, (int) $r->beacon_round);
        $this->assertSame('forfeited', $winner->fresh()?->status);
        $this->assertSame(14, (int) $r->eligible_count);
        try {
            $this->verity()->runRedraw($r);
            $this->fail('redrawn before its round');
        } catch (BeaconNotReady) {
        }
        try {
            $this->verity()->redraw($winner, 'twice over');
            $this->fail('a forfeited winner was forfeited again');
        } catch (VerityException) {
        }

        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) + 5));
        $this->artisan('verity:process-due')->assertSuccessful();
        $r = $r->fresh();
        $this->assertNotNull($r);
        $this->assertSame('done', $r->status);
        $new = Winner::query()->findOrFail($r->winner_id);
        $this->assertSame($r->id, $new->redraw_id);
        $this->assertNotSame($winner->entry_id, $new->entry_id);

        // The replacement re-run from the published record alone.
        $v = $this->verity()->verification($c);
        $pick = RedrawR2::run($c->ref, $v['verity']['draw_seed'], 1, $v['redraws'][0]['forfeit_hash'], $v['entries'], $v['winning_tickets'], $v['redraws'][0]['beacon_randomness']);
        $this->assertSame($v['redraws'][0]['winning_ticket'], $pick['ticket']);
        $this->assertSame([], DrawReverify::problems($c->fresh() ?? $c, true));
        $this->assertInvariants();
        $this->assertSame(1, AuditEvent::query()->where('type', 'draw.redrawn')->count());
    }

    public function test_past_the_redraw_limit_the_prize_is_unawarded(): void
    {
        config(['verity.redraw.max_per_draw' => 0]);
        $c = $this->drawnOnRound(1000, 5);
        $winner = Winner::query()->where('competition_id', $c->id)->firstOrFail();
        $this->assertNull($this->verity()->redraw($winner, 'Claim deadline passed'));
        $this->assertSame('forfeited', $winner->fresh()?->status);
        $f = AuditEvent::query()->where('type', 'draw.forfeited')->firstOrFail();
        $this->assertSame('Redraw limit reached', $f->payload['reason']);
        $this->assertCount(1, $this->verity()->verification($c)['forfeits']);
        $this->assertInvariants();
    }

    public function test_a_competition_below_its_minimum_carries_every_entry_into_its_next_round(): void
    {
        $c = $this->verity()->publish(['title' => 'Minimum', 'max_tickets' => 100, 'min_entries' => 10, 'carry_days' => 3,
            'closes_at' => now()->addHour(), 'ticket_price_pence' => 200], [['name' => 'Cash', 'value_pence' => 100000]]);
        $this->verity()->addEntries($c, 'o:1', 3, ['label' => 'TEAM-A']);
        $this->verity()->addEntries($c, 'o:2', 2);
        $this->verity()->addPostalEntry($c, 'o:3');
        Carbon::setTestNow(now()->addHour()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful();

        $c = $c->fresh();
        $this->assertNotNull($c);
        $this->assertSame('carried', $c->status);
        $this->assertNotNull($c->carry_done_at);
        $next = Competition::query()->where('ref', $c->ref.'-C2')->firstOrFail();
        $this->assertSame('live', $next->status);
        $this->assertSame(6, $next->entries()->count());
        $this->assertTrue($next->closes_at->eq($c->closes_at->copy()->addDays(3)));
        $this->assertSame(['TEAM-A' => 3], $next->entries()->whereNotNull('label')->get()->countBy('label')->all());
        $this->assertCount(6, $this->verity()->verification($c)['entries'], 'a carried list is published at once');

        // Enough new entries: the next round is drawn, and its carried entries check against the first list.
        $this->verity()->addEntries($next, 'o:4', 5);
        Carbon::setTestNow($next->closes_at->copy()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful();
        $next = $next->fresh();
        $this->assertNotNull($next);
        $this->assertSame('drawn', $next->status);
        $this->assertSame([], DrawReverify::problems($next));
        $this->assertSame([], DrawReverify::carryProblems($next));
        $this->assertCount(1, $this->verity()->verification($next)['carried_in']);
        $this->assertInvariants();
    }

    public function test_labels_one_entry_each_under_verity_2_several_under_verity_3(): void
    {
        $v2 = $this->verity()->publish(['title' => 'V2', 'spec' => 'VERITY-2', 'ticket_allocation' => 'sequential', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->assertSame('VERITY-2', $v2->spec);
        $g = $this->verity()->addEntries($v2, 'a', 1, ['label' => 'AB-1']);
        $this->assertSame([1], $g->entries()->pluck('number')->all());
        $this->assertSame([2], $this->verity()->addEntries($v2, 'b', 1, ['label' => 'AB-2'])->entries()->pluck('number')->all());
        try {
            $this->verity()->addEntries($v2, 'c', 1, ['label' => 'AB-1']);
            $this->fail('a label entered twice under VERITY-2');
        } catch (VerityException) {
        }

        $v3 = $this->verity()->publish(['title' => 'V3', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($v3, 'a', 3, ['label' => 'AB-1']);
        $this->verity()->addEntries($v3, 'b', 2, ['label' => 'AB-1']);
        $this->assertSame([1, 2, 3, 4, 5], $v3->entries()->where('label', 'AB-1')->orderBy('label_seq')->pluck('label_seq')->all());
        $this->assertCount(3, $this->verity()->entriesFor($v3, 'a'));
        $this->assertCount(2, $this->verity()->entriesFor($v3, 'b'));
        $this->assertInvariants();
    }

    public function test_verity_1_and_2_competitions_still_draw_and_reverify(): void
    {
        foreach (['VERITY-1', 'VERITY-2'] as $spec) {
            $c = $this->verity()->publish(['title' => $spec, 'spec' => $spec, 'max_tickets' => 100, 'closes_at' => now()->addDay()],
                [['name' => '1st'], ['name' => '2nd']], [['name' => 'Instant', 'quantity' => 4]]);
            $this->verity()->addEntries($c, 'x', 20);
            $c = $this->verity()->draw($this->verity()->close($c, 'Closing early in the test for each spec'));
            $this->assertSame($spec, $this->verity()->verification($c)['verity']['spec']);
            $this->assertSame([], DrawReverify::problems($c), $spec);
        }
        $this->assertInvariants();
    }

    public function test_withdrawn_entries_leave_while_open_and_never_after_close(): void
    {
        $c = $this->verity()->publish(['title' => 'Refund', 'max_tickets' => 20, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $g = $this->verity()->addEntries($c, 'x', 4, ['host_ref' => 'o-1']);
        $keep = $this->verity()->addEntries($c, 'y', 2);
        $this->verity()->withdrawEntries('o-1', 'Refunded by the host');
        $this->assertSame(0, $g->entries()->count());
        $this->assertSame(6, $c->fresh()?->tickets_sold);
        $c = $this->verity()->close($c, 'Closing early in the withdrawal test');
        $this->expectException(VerityException::class);
        $this->verity()->withdrawEntries($keep, 'Too late now');
    }

    public function test_no_redraw_code_path_knows_the_replacement_before_the_round(): void
    {
        $c = $this->drawnOnRound(1000, 8);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) - 60));
        $r = $this->verity()->redraw(Winner::query()->where('competition_id', $c->id)->firstOrFail(), 'Winner unreachable');
        $this->assertNotNull($r);
        $row = Redraw::query()->findOrFail($r->id);
        $this->assertNull($row->winning_ticket);
        $this->assertNull($row->beacon_randomness);
        $this->assertArrayNotHasKey('winning_ticket', $this->verity()->verification($c)['redraws'][0]);
    }
}
