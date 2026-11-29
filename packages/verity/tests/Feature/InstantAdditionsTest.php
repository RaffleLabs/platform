<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\InstantAddition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\BeaconNotReady;
use RaffleLabs\Verity\Services\InstantAdditions;
use RaffleLabs\Verity\Support\DrawReverify;
use RaffleLabs\Verity\Support\InstantAdditionTable as Engine;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/** Spec §17: instant prizes added to a live competition, only ever added, on numbers nobody holds. */
class InstantAdditionsTest extends TestCase
{
    private const PRIZES = [['name' => 'Added Fiver', 'quantity' => 3, 'value_pence' => 500], ['name' => 'Added Quid', 'quantity' => 20, 'value_pence' => 100]];

    private function game(int $max = 60, array $terms = []): Competition
    {
        return $this->verity()->publish($terms + ['title' => 'Addition game', 'max_tickets' => $max, 'ticket_price_pence' => 50, 'closes_at' => now()->addDay()],
            [['name' => 'End', 'value_pence' => 10000]], [['name' => 'Original Tenner', 'quantity' => 4, 'value_pence' => 1000]]);
    }

    /** @return array{0: list<int>, 1: list<array{ticket:int, prize:string}>} issued numbers, original table */
    private function snapshot(Competition $c): array
    {
        $issued = Entry::query()->where('competition_id', $c->id)->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all();
        $table = DB::table('verity_instant_tickets')->join('verity_instant_prizes as p', 'p.id', '=', 'verity_instant_tickets.instant_prize_id')
            ->where('verity_instant_tickets.competition_id', $c->id)->whereNull('verity_instant_tickets.addition_id')->orderBy('ticket_number')
            ->get(['ticket_number', 'p.key', 'p.name', 'p.value_pence', 'p.quantity', 'verity_instant_tickets.id'])->map(fn ($r) => (array) $r)->all();

        return [$issued, $table];
    }

    public function test_prizes_are_added_only_on_numbers_nobody_holds_and_nothing_else_changes(): void
    {
        $c = $this->game();
        $this->verity()->addEntries($c, 'owner:1', 15);
        [$issued, $before] = $this->snapshot($c);
        $hash = DrawReverify::storedTableHash($c->fresh());
        $events = AuditEvent::query()->count();

        $a = $this->verity()->addInstantPrizes($c, self::PRIZES, 'Prize boost – 23 Nov 2026', 'admin:1');
        $this->assertSame('sealed', $a->status);
        [, $after] = $this->snapshot($c);
        $this->assertSame($before, $after, 'the original table, its prizes and ids are untouched');
        $this->assertSame($hash, DrawReverify::storedTableHash($c->fresh()));
        $this->assertSame($c->instant_table_hash, $c->fresh()->instant_table_hash);

        $added = DB::table('verity_instant_tickets')->where('addition_id', $a->id)->pluck('ticket_number')->map(fn ($n) => (int) $n)->all();
        $this->assertCount(23, array_unique($added));
        $this->assertSame([], array_intersect($added, $issued), 'never a sold ticket');
        $this->assertSame([], array_intersect($added, array_column($after, 'ticket_number')), 'never an original winning number');
        $this->assertSame(Engine::listHash(array_values(array_unique(array_merge($issued, array_column($after, 'ticket_number'))))), $a->excluded_hash);
        $this->assertSame(['a1p1', 'a1p2'], DB::table('verity_instant_prizes')->where('addition_id', $a->id)->orderBy('sort')->pluck('key')->all());

        // Committed, then added, on the chain; nothing else changed.
        $this->assertSame(['instant.prizes_committed', 'instant.prizes_added'], AuditEvent::query()->where('seq', '>', $events)->orderBy('seq')->pluck('type')->all());
        $committed = AuditEvent::query()->where('type', 'instant.prizes_committed')->firstOrFail()->payload;
        $this->assertSame(['Prize boost – 23 Nov 2026', 1, 'a1p1', 500], [$committed['reason'], $committed['addition'], $committed['prizes'][0]['key'], $committed['prizes'][0]['value_pence']]);
        $this->assertTrue(collect(Invariants::run())->every('ok'), json_encode(Invariants::run()));
    }

    public function test_a_ticket_sold_after_on_an_added_number_wins_that_prize_through_verity(): void
    {
        $c = $this->game(30);
        $this->verity()->addEntries($c, 'owner:1', 3);
        // Every number nobody holds that isn't already a winner gets an added prize.
        $free = 30 - count(InstantAdditions::taken($c));
        $a = $this->verity()->addInstantPrizes($c, [['name' => 'Added Fiver', 'quantity' => 3, 'value_pence' => 500], ['name' => 'Added Quid', 'quantity' => $free - 3, 'value_pence' => 100]],
            'Every ticket left wins something now');
        $g = $this->verity()->addEntries($c, 'owner:2', 5);
        $results = $this->verity()->playGroup($g)['entries'];
        $this->assertCount(5, $results);
        foreach ($results as $r) {
            $this->assertTrue($r['won']);
        }
        $wins = Winner::query()->where('competition_id', $c->id)->where('type', 'instant')->get();
        $this->assertSame(5, $wins->count(), 'every number left is a winner: original or added');
        $added = $wins->filter(fn ($w) => str_starts_with($w->prize_key, 'a1p'));
        $this->assertGreaterThanOrEqual(1, $added->count());
        $this->assertSame('owner:2', $added->first()->owner_ref);
        $this->assertContains((int) $added->first()->prize_value_pence, [500, 100]);
        $this->assertNotNull($a);
    }

    public function test_the_window_tickets_sold_between_commit_and_seal_are_left_out(): void
    {
        $this->useFakeDrand();
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4500000) - 9 - 3600));
        $c = $this->game(80, ['closes_at' => Carbon::createFromTimestampUTC(Drand::roundTime(4500000) + 86400)]);
        $this->verity()->addEntries($c, 'owner:1', 10);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4500000) - 9));
        $a = app(InstantAdditions::class)->commit($c, self::PRIZES, 'Committed before the round is out');
        $this->assertSame([4500000, 'committed'], [(int) $a->beacon_round, $a->status]);
        $this->expectNotReady(fn () => app(InstantAdditions::class)->seal($a));
        $window = $this->verity()->addEntries($c, 'owner:2', 6); // sold meanwhile: not excluded, so in the window
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4500000) + 2));
        $this->artisan('verity:process-due')->assertSuccessful();
        $a->refresh();
        $this->assertSame('sealed', $a->status);
        $sold = Entry::query()->where('entry_group_id', $window->id)->pluck('number')->map(fn ($n) => (int) $n)->sort()->values()->all();
        // The window is what was sold meanwhile, less any original winning numbers (already excluded).
        $this->assertSame(array_values(array_diff($sold, $a->excluded())), $a->window());
        $added = DB::table('verity_instant_tickets')->where('addition_id', $a->id)->pluck('ticket_number')->map(fn ($n) => (int) $n)->all();
        $this->assertSame([], array_intersect($added, $sold));
        $this->assertSame(self::rounds()['4500000']['randomness'], $a->beacon_randomness);
        // Anyone can re-derive the table from the public inputs.
        $table = Engine::table($a->beacon_randomness, $c->ref, 1, 80, $a->excluded(), $a->window(), [['key' => 'a1p1', 'quantity' => 3], ['key' => 'a1p2', 'quantity' => 20]]);
        $this->assertSame($a->table_hash, Engine::tableHash($c->ref, 1, 80, $table));
    }

    private function expectNotReady(callable $f): void
    {
        try {
            $f();
            $this->fail('sealed before the round was out');
        } catch (BeaconNotReady) {
            $this->assertTrue(true);
        }
    }

    public function test_the_guards_let_nothing_else_in(): void
    {
        $c = $this->game();
        $this->verity()->addEntries($c, 'owner:1', 5);
        $a = $this->verity()->addInstantPrizes($c, self::PRIZES, 'Prize boost – 23 Nov 2026');
        $prize = DB::table('verity_instant_prizes')->where('competition_id', $c->id)->value('id');
        $sold = (int) Entry::query()->where('competition_id', $c->id)->value('number');
        $refused = function (callable $f, string $why) {
            try {
                $f();
                $this->fail($why);
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        };
        // Nothing gets into the tables except through an open addition…
        $refused(fn () => DB::table('verity_instant_tickets')->insert(['competition_id' => $c->id, 'instant_prize_id' => $prize, 'ticket_number' => 59, 'slot' => 99]), 'a ticket with no addition');
        $refused(fn () => DB::table('verity_instant_tickets')->insert(['competition_id' => $c->id, 'addition_id' => $a->id, 'instant_prize_id' => $prize, 'ticket_number' => 59, 'slot' => 99]), 'a ticket for a sealed addition');
        $refused(fn () => DB::table('verity_instant_prizes')->insert(['competition_id' => $c->id, 'addition_id' => $a->id, 'key' => 'x', 'name' => 'x', 'quantity' => 1]), 'a prize for a sealed addition');
        // …nothing already added changes or goes…
        $refused(fn () => DB::table('verity_instant_tickets')->where('addition_id', $a->id)->limit(1)->update(['ticket_number' => 60]), 'move an added number');
        $refused(fn () => DB::table('verity_instant_tickets')->where('addition_id', $a->id)->delete(), 'delete added numbers');
        $refused(fn () => DB::table('verity_instant_prizes')->where('addition_id', $a->id)->update(['value_pence' => 1]), 'change an added prize');
        $refused(fn () => DB::table('verity_instant_additions')->where('id', $a->id)->delete(), 'delete an addition');
        $refused(fn () => DB::table('verity_instant_additions')->where('id', $a->id)->update(['reason' => 'changed after the fact']), 'rewrite an addition');
        // …and even an open addition can't put a prize on a sold ticket.
        $open = InstantAddition::query()->create(['competition_id' => $c->id, 'number' => 2, 'reason' => 'Direct test of the guard', 'committed_at' => now(), 'prizes' => [],
            'max_tickets' => 60, 'excluded_numbers' => '', 'excluded_count' => 0, 'excluded_hash' => Engine::listHash([]), 'beacon_source' => 'local-demo']);
        $refused(fn () => DB::table('verity_instant_tickets')->insert(['competition_id' => $c->id, 'addition_id' => $open->id, 'instant_prize_id' => $prize, 'ticket_number' => $sold, 'slot' => 1]), 'a prize on a sold ticket');
        $refused(fn () => InstantAddition::query()->create(['competition_id' => $c->id, 'number' => 3, 'reason' => 'A second one at once', 'committed_at' => now(), 'prizes' => [],
            'max_tickets' => 60, 'excluded_numbers' => '', 'excluded_count' => 0, 'excluded_hash' => Engine::listHash([]), 'beacon_source' => 'local-demo']), 'two open at once');
    }

    public function test_refused_when_not_on_sale_or_too_many_and_abandoned_if_it_closes_first(): void
    {
        $c = $this->game(30);
        $this->verity()->addEntries($c, 'owner:1', 3);
        foreach ([fn () => $this->verity()->addInstantPrizes($c, [['name' => 'Too many', 'quantity' => 26]], 'Too many prizes for the numbers left'),
            fn () => $this->verity()->addInstantPrizes($c, self::PRIZES, 'short'),
            fn () => $this->verity()->addInstantPrizes($c, [['name' => '', 'quantity' => 1]], 'A prize with no name at all')] as $f) {
            try {
                $f();
                $this->fail('accepted');
            } catch (VerityException) {
                $this->assertTrue(true);
            }
        }
        $noTable = $this->verity()->publish(['title' => 'Draw only', 'max_tickets' => 30, 'closes_at' => now()->addDay()], [['name' => 'End']]);
        $this->expectRefused(fn () => $this->verity()->addInstantPrizes($noTable, self::PRIZES, 'No instant table to add to'));

        // Committed, then the competition closes before the round is out: nothing is added, and the chain says so.
        $this->useFakeDrand();
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4500000) - 9));
        $d = $this->game(40, ['closes_at' => Carbon::createFromTimestampUTC(Drand::roundTime(4500000) - 5)]);
        $this->verity()->addEntries($d, 'owner:1', 2);
        $a = app(InstantAdditions::class)->commit($d, self::PRIZES, 'Committed just before the close');
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4500000) + 2));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('abandoned', $a->fresh()->status);
        $this->assertSame(0, DB::table('verity_instant_tickets')->where('addition_id', $a->id)->count());
        $this->assertTrue(AuditEvent::query()->where('type', 'instant.prizes_abandoned')->exists());
        $this->expectRefused(fn () => $this->verity()->addInstantPrizes($d->fresh(), self::PRIZES, 'After the close: refused'));
    }

    private function expectRefused(callable $f): void
    {
        try {
            $f();
            $this->fail('accepted');
        } catch (VerityException) {
            $this->assertTrue(true);
        }
    }

    public function test_the_record_lists_the_additions_and_every_verifier_check_passes(): void
    {
        $c = $this->game(60);
        $this->verity()->addEntries($c, 'owner:1', 10);
        $this->verity()->addInstantPrizes($c, self::PRIZES, 'Prize boost – 23 Nov 2026');
        $this->verity()->addEntries($c, 'owner:2', 10);
        // A second addition leaves out the first one's numbers too.
        $second = $this->verity()->addInstantPrizes($c, [['name' => 'Second Boost', 'quantity' => 5, 'value_pence' => 300]], 'A second prize boost later on');
        $first = DB::table('verity_instant_tickets')->where('addition_id', '<>', $second->id)->whereNotNull('addition_id')->pluck('ticket_number')->map(fn ($n) => (int) $n)->all();
        $this->assertSame($first, array_values(array_intersect($first, $second->excluded())));
        $this->assertSame(2, (int) $second->number);
        $live = $this->verity()->verification($c);
        $this->assertCount(4, array_sum(array_column($live['instant_prizes'], 'quantity')) === 4 ? [1, 2, 3, 4] : []);
        $this->assertSame(1, $live['instant_additions'][0]['addition']);
        $this->assertNull($live['instant_additions'][0]['excluded_numbers'], 'kept back until the draw: it holds the secret table');
        $this->assertCount(23, $live['instant_additions'][0]['table']);
        $drawn = $this->verity()->draw($this->verity()->close($c, 'Closing early for the record test'));
        $doc = $this->verity()->verification($drawn);
        $this->assertNotNull($doc['instant_additions'][0]['excluded_numbers']);
        $rows = RecordVerifier::verify($doc, false);
        $this->assertFalse(RecordVerifier::failed($rows), implode("\n", array_map(fn ($r) => implode(' | ', $r), $rows)));
        $this->assertContains('instant prizes added (2)', array_column($rows, 1));

        // Tampering with an added number, the round, the excluded list or a prize is caught.
        foreach ([
            fn (&$d) => $d['instant_additions'][0]['table'][0]['ticket'] = $d['instant_additions'][0]['table'][0]['ticket'] + 1,
            fn (&$d) => $d['instant_additions'][0]['beacon_randomness'] = str_repeat('a', 64),
            fn (&$d) => array_pop($d['instant_additions'][0]['excluded_numbers']),
            fn (&$d) => $d['instant_additions'][0]['prizes'][0]['value_pence'] = 99999,
            fn (&$d) => $d['instant_additions'] = [],
        ] as $i => $tamper) {
            $t = $doc;
            $tamper($t);
            $this->assertTrue(RecordVerifier::failed(RecordVerifier::verify($t, false)), "tamper {$i}: ".implode("\n", array_map(fn ($r) => implode(' | ', $r), RecordVerifier::verify($t, false))));
        }
    }
}
