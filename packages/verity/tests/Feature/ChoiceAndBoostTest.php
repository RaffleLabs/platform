<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\PrizeChoice;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/**
 * Prize Choice for end draws (spec §21) and boosted instant wins (spec §22).
 */
class ChoiceAndBoostTest extends TestCase
{
    // ----- Prize Choice -----

    public function test_the_allocation_rule(): void
    {
        $opts = [['quantity' => 1], ['quantity' => 2], ['quantity' => 1]];
        // In draw order: each gets the best option left in their ranking; no ranking (or none left) = first left.
        $this->assertSame([2, 2, 3, 1], PrizeChoice::allocate($opts, [[2, 1], [2], [2, 3], []]));
        $this->assertSame([1, 2, 2, 3], PrizeChoice::allocate($opts, [[], [], [], []]));
        $this->assertSame([3, 1, 2, 2], PrizeChoice::allocate($opts, [[3], [3, 1], [1, 2], [3]]));
        $this->expectException(VerityException::class);
        PrizeChoice::allocate($opts, [[], [], [], [], []]);
    }

    public function test_winners_get_the_best_prize_left_in_their_ranking_and_it_verifies(): void
    {
        foreach ([
            [[['name' => 'Only']], 'at least two'],
            [[['name' => 'Car', 'value_pence' => 100], ['name' => 'Car', 'value_pence' => 200]], 'same value'],
            [[['name' => 'A'], ['name' => 'B', 'formula' => ['base_pence' => 1, 'per_entry_bp' => 1]]], 'growing'],
        ] as [$prizes, $msg]) {
            try {
                $this->verity()->publish(['title' => 'No', 'max_tickets' => 10, 'closes_at' => now()->addDay(), 'prize_choice' => true], $prizes);
                $this->fail($msg);
            } catch (VerityException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }

        $this->useFakeDrand();
        $round = 4000000;
        $closes = self::closesForRound($round);
        Carbon::setTestNow($closes->copy()->subHour());
        $c = $this->verity()->publish(['title' => 'Choose', 'max_tickets' => 200, 'closes_at' => $closes, 'prize_choice' => true], [
            ['name' => '£10,000 cash', 'value_pence' => 1000000],
            ['name' => 'Rolex', 'value_pence' => 900000],
            ['name' => '£1,000 credit', 'value_pence' => 100000],
            ['name' => '£1,000 credit', 'value_pence' => 100000],
        ]);
        $options = $this->verity()->prizeOptions($c);
        $this->assertSame([['option' => 1, 'name' => '£10,000 cash', 'value_pence' => 1000000, 'quantity' => 1],
            ['option' => 2, 'name' => 'Rolex', 'value_pence' => 900000, 'quantity' => 1],
            ['option' => 3, 'name' => '£1,000 credit', 'value_pence' => 100000, 'quantity' => 2]], $options);
        $published = AuditEvent::query()->where('type', 'competition.published')->latest('seq')->firstOrFail()->payload;
        $this->assertSame('VERITY-CHOICE-1', $published['prize_choice']['spec']);

        foreach ([[[4], 'from 1 to 3'], [[1, 1], 'ranked twice'], ['1', 'from 1 to 3'], [[1, 2, 3, 1], 'from 1 to 3']] as [$ranking, $msg]) {
            try {
                $this->verity()->addEntries($c, 'owner:x', 1, ['ranking' => $ranking]);
                $this->fail($msg);
            } catch (VerityException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $rankings = [[2, 1, 3], [1], [3, 2], [], [2]];
        for ($i = 0; $i < 25; $i++) {
            $r = $rankings[$i % 5];
            $this->verity()->addEntries($c, 'owner:'.$i, 1 + $i % 3, $r ? ['ranking' => $r] : []);
        }
        $paid = AuditEvent::query()->where('type', 'order.paid')->orderBy('seq')->firstOrFail()->payload;
        $this->assertSame([2, 1, 3], $paid['ranking']);
        // A ranking can't be changed afterwards.
        try {
            DB::table('verity_entry_groups')->where('competition_id', $c->id)->limit(1)->update(['ranking' => '[1]']);
            $this->fail('changed a ranking');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('ranking', $e->getMessage());
        }

        Carbon::setTestNow($closes->copy()->addSecond());
        $this->verity()->close($c);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($round) + 2));
        $c = $this->verity()->draw($c);

        $winners = Winner::query()->where('competition_id', $c->id)->where('type', 'main')->orderBy('position')->get();
        $this->assertCount(4, $winners);
        $expected = PrizeChoice::allocate($options, $winners->map(fn (Winner $w) => array_values((array) Entry::query()->with('group')->findOrFail($w->entry_id)->group->ranking))->all());
        $this->assertSame(array_map(fn ($o) => $options[$o - 1]['name'], $expected), $winners->pluck('prize_name')->all());
        $this->assertSame(array_map(fn ($o) => $options[$o - 1]['value_pence'], $expected), $winners->pluck('prize_value_pence')->map(fn ($v) => (int) $v)->all());

        $record = $this->verity()->verification($c);
        $this->assertSame($expected, array_column($record['verity']['prize_choice']['allocations'], 'option'));
        $rows = RecordVerifier::verify($record, false);
        $this->assertFalse(RecordVerifier::failed($rows), implode("\n", array_map(fn ($r) => implode(' | ', $r), $rows)));
        $this->assertContains('prize choice re-allocated', array_column(array_filter($rows, fn ($r) => $r[0] === 'PASS'), 1));

        // A winner's ranking edited in the record (or on the chain) fails.
        $bad = $record;
        $bad['verity']['prize_choice']['allocations'][0]['ranking'] = [3];
        $this->assertContains('prize choice re-allocated', array_column(array_filter(RecordVerifier::verify($bad, false), fn ($r) => $r[0] === 'FAIL'), 1));
    }

    // ----- boosted instant wins -----

    public function test_a_boost_pays_more_for_tickets_issued_while_it_runs_and_is_on_the_record(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');
        $c = $this->verity()->publish(['title' => 'Boost', 'max_tickets' => 40, 'closes_at' => now()->addDays(3)], [],
            [['name' => '£5 credit', 'quantity' => 40, 'value_pence' => 500]]); // every ticket wins, to keep it simple
        foreach ([
            [[['p9'], 20000, null], 'Unknown instant prize'],
            [[['p1'], 10000, null], 'above 10000'],
            [[['p1'], 20000, 100], 'either a multiplier'],
            [[['p1'], null, 0], 'from 1p'],
        ] as [[$keys, $mult, $add], $msg]) {
            try {
                $this->verity()->boostInstantPrizes($c, $keys, $mult, $add, null, now()->addHour(), 'Weekend double prizes', 'admin:1');
                $this->fail($msg);
            } catch (VerityException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $before = $this->verity()->addEntries($c, 'owner:a', 2);
        // Asking to start an hour ago starts it now: a boost can't be backdated to tickets already sold.
        $b = $this->verity()->boostInstantPrizes($c, ['p1'], 20000, null, now()->subHour(), now()->addHour(), 'Double prizes for one hour', 'admin:1');
        $this->assertSame('2026-12-01 12:00:01', Carbon::parse($b->starts_at)->format('Y-m-d H:i:s'));
        try {
            $this->verity()->boostInstantPrizes($c, ['p1'], null, 100, now()->addMinutes(30), now()->addHours(2), 'Overlapping boost attempt', 'admin:1');
            $this->fail('overlap');
        } catch (VerityException $e) {
            $this->assertStringContainsString('already covers', $e->getMessage());
        }
        Carbon::setTestNow('2026-12-01 12:30:00');
        $during = $this->verity()->addEntries($c, 'owner:b', 2);
        Carbon::setTestNow('2026-12-01 13:00:01');
        $after = $this->verity()->addEntries($c, 'owner:c', 1);
        $this->verity()->boostInstantPrizes($c, ['p1'], null, 250, null, now()->addHour(), 'Plus £2.50 this hour', 'admin:2');
        Carbon::setTestNow('2026-12-01 13:30:00');
        $add = $this->verity()->addEntries($c, 'owner:d', 1);

        $value = fn ($g) => Winner::query()->whereIn('entry_id', Entry::query()->where('entry_group_id', $g->id)->pluck('id'))->pluck('prize_value_pence')->map(fn ($v) => (int) $v)->sort()->values()->all();
        foreach ([$before, $during, $after, $add] as $g) {
            $this->verity()->playGroup($g);
        }
        $this->assertSame([500, 500], $value($before));
        $this->assertSame([1000, 1000], $value($during));
        $this->assertSame([500], $value($after));
        $this->assertSame([750], $value($add));
        $won = AuditEvent::query()->where('type', 'instant.won')->orderBy('seq')->get()->pluck('payload');
        $this->assertCount(2, $won->filter(fn ($p) => ($p['boost'] ?? null) === 1 && $p['value_pence'] === 1000));

        // Never edited or deleted.
        foreach (['update' => fn () => DB::table('verity_instant_boosts')->update(['add_pence' => 1]), 'delete' => fn () => DB::table('verity_instant_boosts')->delete()] as $what => $fn) {
            try {
                $fn();
                $this->fail("a boost {$what}");
            } catch (\Throwable $e) {
                $this->assertStringContainsString('boost', $e->getMessage());
            }
        }

        $record = $this->verity()->verification($c);
        $this->assertCount(2, $record['instant_boosts']);
        $this->assertSame(['boost' => 1, 'prizes' => ['p1'], 'multiplier_bp' => 20000, 'add_pence' => null,
            'starts_at' => '2026-12-01T12:00:01Z', 'ends_at' => '2026-12-01T13:00:00Z', 'reason' => 'Double prizes for one hour'], $record['instant_boosts'][0]);
        $rows = RecordVerifier::verify($record, false);
        $this->assertContains('instant-win boosts announced before they start', array_column(array_filter($rows, fn ($r) => $r[0] === 'PASS'), 1));
        // A boost backdated in the record (starting before it was announced) fails; so does one missing from the chain.
        $bad = $record;
        $bad['instant_boosts'][0]['starts_at'] = '2026-12-01T11:00:00Z';
        $this->assertContains('instant-win boosts announced before they start', array_column(array_filter(RecordVerifier::verify($bad, false), fn ($r) => $r[0] === 'FAIL'), 1));
        $bad = $record;
        $bad['audit'] = array_values(array_filter($record['audit'], fn ($e) => $e['type'] !== 'instant.boosted'));
        $this->assertContains('instant-win boosts announced before they start', array_column(array_filter(RecordVerifier::verify($bad, false), fn ($r) => $r[0] === 'FAIL'), 1));
        $this->assertSame([], IntegrityGuards::missing());
    }
}
