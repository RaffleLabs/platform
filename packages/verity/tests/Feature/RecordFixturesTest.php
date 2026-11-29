<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\InstantAdditions;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/**
 * The verification records every verifier is tested on (tests/Fixtures/records/): made by this package,
 * on real drand quicknet rounds (the relays faked with tests/Fixtures/drand-rounds.json). The browser
 * verifier (resources/js/tests/records.test.mjs) and the Python verifier (verifiers/python/tests) read
 * the same files, so all three are checked on identical inputs.
 *
 *   WRITE_FIXTURES=1 vendor/bin/phpunit tests/Feature/RecordFixturesTest.php     writes the missing ones
 *   WRITE_FIXTURES=all vendor/bin/phpunit tests/Feature/RecordFixturesTest.php   rewrites them all
 */
class RecordFixturesTest extends TestCase
{
    public const DIR = __DIR__.'/../Fixtures/records';

    /** @return array<string, array<string, mixed>> name => record */
    private function make(): array
    {
        $out = [];
        $at = fn (int $round, int $offset) => Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($round) + $offset));
        $this->useFakeDrand();
        $v = $this->verity();
        $entries = function (Competition $c, int $n, array $opts = []) use ($v) {
            for ($i = 0; $i < $n; $i++) {
                $v->addEntries($c, 'owner:'.($i % 9), 1 + $i % 3, $opts + ['host_ref' => "{$c->ref}-o{$i}"] + ($i % 4 === 0 ? ['source' => 'free'] : []));
            }
        };
        $draw = function (Competition $c, int $round) use ($v, $at) {
            $at($round, -59);
            $v->close($c);
            $at($round, 2);

            return $v->draw($c);
        };

        // VERITY-1 with instant wins and two end prizes.
        $at(2000000, -3600);
        $c = $v->publish(['ref' => 'VTY-FIX-V1', 'slug' => 'fixture-v1', 'title' => 'Fixture VERITY-1', 'spec' => 'VERITY-1', 'max_tickets' => 300,
            'ticket_price_pence' => 100, 'closes_at' => self::closesForRound(2000000)], [['name' => 'First', 'value_pence' => 50000], ['name' => 'Second', 'value_pence' => 10000]],
            [['name' => 'Cash 5', 'quantity' => 6, 'value_pence' => 500], ['name' => 'Cash 25', 'quantity' => 2, 'value_pence' => 2500]]);
        $entries($c, 40);
        $out['v1-drawn-instant'] = $draw($c, 2000000);

        // VERITY-2, sequential numbers, one entry per label.
        $at(3000000, -3600);
        $c = $v->publish(['ref' => 'VTY-FIX-V2', 'slug' => 'fixture-v2', 'title' => 'Fixture VERITY-2', 'spec' => 'VERITY-2', 'ticket_allocation' => 'sequential',
            'max_tickets' => 500, 'closes_at' => self::closesForRound(3000000)], [['name' => 'First'], ['name' => 'Second'], ['name' => 'Third']]);
        for ($i = 1; $i <= 25; $i++) {
            $v->addEntries($c, 'owner:'.($i % 6), 1, ['label' => sprintf('LBL-%03d', $i)]);
        }
        $out['v2-drawn-labels'] = $draw($c, 3000000);

        // VERITY-2, fewer entries than prizes: every entry wins, the rest unawarded.
        $at(4000000, -3600);
        $c = $v->publish(['ref' => 'VTY-FIX-FEW', 'slug' => 'fixture-few', 'title' => 'Fixture fewer entries', 'spec' => 'VERITY-2', 'max_tickets' => 50,
            'closes_at' => self::closesForRound(4000000)], [['name' => 'First'], ['name' => 'Second'], ['name' => 'Third']]);
        $v->addEntries($c, 'owner:1', 1);
        $v->addEntries($c, 'owner:2', 1);
        $out['v2-fewer-entries-than-prizes'] = $draw($c, 4000000);

        // VERITY-3: several entries per label, instant wins, drawn on 4,500,000, a winner redrawn (R2) on 5,000,000.
        $at(4500000, -3600);
        $c = $v->publish(['ref' => 'VTY-FIX-V3', 'slug' => 'fixture-v3', 'title' => 'Fixture VERITY-3', 'max_tickets' => 1000, 'ticket_price_pence' => 200,
            'closes_at' => self::closesForRound(4500000)], [['name' => 'First', 'value_pence' => 100000], ['name' => 'Second', 'value_pence' => 20000]],
            [['name' => 'Instant 10', 'quantity' => 5, 'value_pence' => 1000]]);
        $entries($c, 30, ['label' => 'TEAM-RED']);
        for ($i = 0; $i < 30; $i++) {
            $v->addEntries($c, 'owner:'.($i % 9), 1 + $i % 2);
        }
        // Spec §17: a competition on sale gets instant prizes added, committed to round 4,500,000 (tickets sold
        // between the commit and the seal are the window), then closes and is drawn on 5,000,000 with the others.
        $add = $v->publish(['ref' => 'VTY-FIX-ADD', 'slug' => 'fixture-added', 'title' => 'Fixture instant prizes added', 'max_tickets' => 120,
            'ticket_price_pence' => 50, 'closes_at' => self::closesForRound(5000000)], [['name' => 'End', 'value_pence' => 5000]],
            [['name' => 'Instant 5', 'quantity' => 6, 'value_pence' => 500]]);
        $entries($add, 12);
        $at(4500000, -59);
        $v->close($c);
        $at(4500000, -9);
        $addition = app(InstantAdditions::class)->commit($add, [['name' => 'Added 2', 'quantity' => 4, 'value_pence' => 200], ['name' => 'Added 1', 'quantity' => 15, 'value_pence' => 100]],
            'Fixture: prizes added while on sale');
        for ($i = 0; $i < 3; $i++) {
            $v->addEntries($add, 'owner:'.$i, 2, ['host_ref' => "VTY-FIX-ADD-w{$i}"]); // the window: sold between commit and seal
        }
        $at(4500000, 2);
        $c = $v->draw($c);
        app(InstantAdditions::class)->seal($addition);
        $after = $v->addEntries($add, 'owner:7', 20, ['host_ref' => 'VTY-FIX-ADD-after']);
        $v->playGroup($after);

        // Spec §16.1 and §16.2, both finishing on round 5,000,000:
        // "close & draw now" (closed live, drawn on the first round safely after the close, not the planned one);
        // an external draw (random number tool named, changed, sealed with the list at close; the host's ticket
        // recorded with the livestream link), whose winner is then forfeited and redrawn under R2 from drand.
        $at(5000000, -3600);
        $now = $v->publish(['ref' => 'VTY-FIX-NOW', 'slug' => 'fixture-draw-now', 'title' => 'Fixture close & draw now', 'max_tickets' => 200,
            'closes_at' => self::closesForRound(5000000)->addDay()], [['name' => 'First', 'value_pence' => 50000]]);
        $entries($now, 15);
        $ext = $v->publish(['ref' => 'VTY-FIX-EXT', 'slug' => 'fixture-external', 'title' => 'Fixture external draw', 'max_tickets' => 200,
            'closes_at' => self::closesForRound(5000000)->addDay(), 'draw_method' => 'external',
            'external_tool' => ['name' => 'Dice app', 'url' => 'https://example.com/dice']], [['name' => 'First', 'value_pence' => 50000]]);
        $entries($ext, 15);
        // v4: a growing prize (spec §20: £500 + 10% of sales up to £600, and a second prize that hits its cap)
        // and a competition whose entrants chose their numbers (spec §9.1), both closed with the others.
        $grow = $v->publish(['ref' => 'VTY-FIX-GROW', 'slug' => 'fixture-growing', 'title' => 'Fixture growing prize', 'max_tickets' => 300, 'ticket_price_pence' => 200,
            'closes_at' => self::closesForRound(5000000)], [
                ['name' => 'Jackpot', 'formula' => ['base_pence' => 50000, 'per_entry_bp' => 1000, 'cap_pence' => 60000]],
                ['name' => 'Runner-up', 'formula' => ['base_pence' => 1000, 'per_entry_bp' => 10000, 'cap_pence' => 2000]],
            ]);
        $entries($grow, 15);
        $pick = $v->publish(['ref' => 'VTY-FIX-PICK', 'slug' => 'fixture-chosen', 'title' => 'Fixture chosen numbers', 'max_tickets' => 99, 'ticket_allocation' => 'chosen',
            'closes_at' => self::closesForRound(5000000)], [['name' => 'First', 'value_pence' => 10000]]);
        for ($i = 0; $i < 8; $i++) { // chosen numbers first, then lucky dips from what's left
            $v->addEntries($pick, 'owner:'.($i % 5), 1, ['host_ref' => "VTY-FIX-PICK-o{$i}", 'numbers' => [7 * $i + 3]]);
        }
        $v->addEntries($pick, 'owner:9', 4, ['host_ref' => 'VTY-FIX-PICK-dip']);
        // v4.1: Prize Choice (spec §21): a pool of three options, entrants ranking them (some not at all).
        $choose = $v->publish(['ref' => 'VTY-FIX-CHOICE', 'slug' => 'fixture-choice', 'title' => 'Fixture prize choice', 'max_tickets' => 200, 'prize_choice' => true,
            'closes_at' => self::closesForRound(5000000)], [['name' => '£5,000 cash', 'value_pence' => 500000], ['name' => 'Watch', 'value_pence' => 400000],
                ['name' => '£500 credit', 'value_pence' => 50000], ['name' => '£500 credit', 'value_pence' => 50000]]);
        foreach ([[2, 1, 3], [1], [3, 2], [], [2], [1, 2], [2, 3]] as $i => $ranking) {
            $v->addEntries($choose, 'owner:'.$i, 2 + $i % 3, ['host_ref' => "VTY-FIX-CHOICE-o{$i}"] + ($ranking ? ['ranking' => $ranking] : []));
        }
        $at(5000000, -3100);
        $v->setExternalTool($ext, 'random.org', 'https://www.random.org/integers/', 'operator:1');
        $at(5000000, -3000);
        $v->close($ext, 'Entries closed live on the draw stream');
        $at(5000000, -2900);
        $v->recordExternalResult($ext, (int) DB::table('verity_entries')->where('competition_id', $ext->id)->orderBy('id')->skip(4)->value('number'),
            'https://www.youtube.com/live/fixture', 'operator:1');
        $at(5000000, -60);
        $v->close($add);
        $v->close($grow);
        $v->close($pick);
        $v->close($choose);
        $v->redraw(Winner::query()->where('competition_id', $ext->id)->where('type', 'main')->firstOrFail(), 'Winner did not respond in time', 'operator:1', 'operator:2');
        $v->redraw(Winner::query()->where('competition_id', $c->id)->where('type', 'main')->orderBy('position')->firstOrFail(), 'Winner failed the host\'s ID check', 'operator:1', 'operator:2');
        $at(5000000, -10);
        $v->closeAndDrawNow($now, 'Entries closed live on the draw stream');
        $at(5000000, 5);
        $this->artisan('verity:process-due')->assertSuccessful();
        $out['v3-drawn-redrawn'] = $c;
        $out['v3-draw-now'] = $now;
        $out['v3-external-redrawn'] = $ext;
        $out['v3-instant-added'] = $add;
        $out['v4-growing-prize'] = $grow;
        $out['v4-chosen-numbers'] = $pick;
        $out['v4-prize-choice'] = $choose;

        // Instant wins only (no end draw).
        $at(5000000, 100);
        $c = $v->publish(['ref' => 'VTY-FIX-IW', 'slug' => 'fixture-instant', 'title' => 'Fixture instant only', 'max_tickets' => 100, 'closes_at' => now()->addDay()],
            [], [['name' => 'Instant 1', 'quantity' => 10, 'value_pence' => 100]]);
        $g = $v->addEntries($c, 'owner:1', 30);
        $v->playGroup($g);
        $out['v3-instant-only'] = $v->draw($v->close($c, 'Fixture closes early to finish the instant table'));

        // Spec §18: a hunt sealed before any ticket, two symbols picked (one after the draw), then revealed.
        $h = $v->publish(['ref' => 'VTY-FIX-HUNT', 'slug' => 'fixture-hunt', 'title' => 'Fixture hunt', 'max_tickets' => 60, 'closes_at' => now()->addDay()],
            [], [['name' => 'Mystery Bauble', 'quantity' => 5, 'value_pence' => 0], ['name' => 'Instant 1', 'quantity' => 5, 'value_pence' => 100]]);
        $v->createHunt($h, 'Mystery Bauble', [['name' => '£50 Cash', 'value_pence' => 5000], ['name' => '£20 Cash', 'value_pence' => 2000],
            ['name' => '£10 Credit', 'value_pence' => 1000], ['name' => '£5 Credit', 'value_pence' => 500], ['name' => '£2 Credit', 'value_pence' => 200]], 'operator:1');
        $v->playGroup($v->addEntries($h, 'owner:1', 30, ['host_ref' => 'VTY-FIX-HUNT-a']));
        $v->playGroup($v->addEntries($h, 'owner:2', 30, ['host_ref' => 'VTY-FIX-HUNT-b']));
        $symbols = DB::table('verity_entries as e')->join('verity_instant_tickets as t', 't.id', '=', 'e.instant_ticket_id')->join('verity_instant_prizes as p', 'p.id', '=', 't.instant_prize_id')
            ->where('e.competition_id', $h->id)->where('p.name', 'Mystery Bauble')->orderBy('e.number')->pluck('e.number')->map(fn ($n) => (int) $n)->all();
        $v->pickHuntNumber($h, 4, $symbols[0], 'claim:1', 'operator:1');
        $h = $v->draw($v->close($h, 'Fixture hunt sold out'));
        $v->pickHuntNumber($h, 2, $symbols[1], 'claim:2', 'operator:1');
        $v->revealHunt($h);
        $out['v3-hunt'] = $h;

        // v4.1: boosted instant wins (spec §22): double cash for half an hour, then 50p extra on both prizes.
        $bst = $v->publish(['ref' => 'VTY-FIX-BOOST', 'slug' => 'fixture-boost', 'title' => 'Fixture boosted instant wins', 'max_tickets' => 60, 'closes_at' => now()->addDay()],
            [], [['name' => 'Cash 5', 'quantity' => 20, 'value_pence' => 500], ['name' => 'Credit 1', 'quantity' => 20, 'value_pence' => 100]]);
        $v->playGroup($v->addEntries($bst, 'owner:1', 10, ['host_ref' => 'VTY-FIX-BOOST-a']));
        $v->boostInstantPrizes($bst, ['p1'], 20000, null, null, now()->addMinutes(30), 'Fixture: double cash prizes', 'operator:1');
        Carbon::setTestNow(now()->addMinutes(5));
        $v->playGroup($v->addEntries($bst, 'owner:2', 10, ['host_ref' => 'VTY-FIX-BOOST-b']));
        Carbon::setTestNow(now()->addMinutes(40));
        $v->boostInstantPrizes($bst, ['p1', 'p2'], null, 50, null, now()->addHour(), 'Fixture: 50p extra on everything', 'operator:1');
        Carbon::setTestNow(now()->addMinutes(1));
        $v->playGroup($v->addEntries($bst, 'owner:3', 10, ['host_ref' => 'VTY-FIX-BOOST-c']));
        $out['v4-instant-boost'] = $v->draw($v->close($bst, 'Fixture closes early to finish the instant table'));

        // Void: no entries at all.
        $c = $v->publish(['ref' => 'VTY-FIX-VOID', 'slug' => 'fixture-void', 'title' => 'Fixture void', 'max_tickets' => 10, 'closes_at' => now()->addMinute()], [['name' => 'P']]);
        $at(5000000, 200);
        $v->void($c);
        $out['void'] = $c;

        // Carry-over chain: two rounds under the minimum, the third drawn on round 5,000,000 (it closes 14 days after the first).
        $c3closes = self::closesForRound(5000000);
        Carbon::setTestNow($c3closes->copy()->subDays(14)->subHour());
        $c1 = $v->publish(['ref' => 'VTY-FIX-MIN', 'slug' => 'fixture-min', 'title' => 'Fixture minimum', 'max_tickets' => 200, 'min_entries' => 20, 'carry_days' => 7,
            'ticket_price_pence' => 300, 'closes_at' => $c3closes->copy()->subDays(14)], [['name' => 'Cash', 'value_pence' => 300000]]);
        $entries($c1, 5, ['label' => 'CARRY']);
        Carbon::setTestNow($c1->closes_at->copy()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful();
        $c2 = Competition::query()->where('ref', 'VTY-FIX-MIN-C2')->firstOrFail();
        $entries($c2, 3);
        Carbon::setTestNow($c2->closes_at->copy()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful();
        $c3 = Competition::query()->where('ref', 'VTY-FIX-MIN-C3')->firstOrFail();
        $entries($c3, 12);
        Carbon::setTestNow($c3->closes_at->copy()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful();
        $at(5000000, 2);
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('drawn', $c3->fresh()?->status);
        $this->assertSame(5000000, (int) $c3->fresh()?->beacon_round);
        $out['v3-carried-1'] = $c1;
        $out['v3-carried-2'] = $c2;
        $out['v3-carried-drawn'] = $c3;

        // Tampered: the planned round moved in the database (guards dropped) with no audit event (spec §4.2).
        $at(1000, -3600);
        $c = $v->publish(['ref' => 'VTY-FIX-TAMPER', 'slug' => 'fixture-tampered', 'title' => 'Fixture tampered', 'spec' => 'VERITY-2', 'max_tickets' => 50,
            'closes_at' => self::closesForRound(1000)->addHour()], [['name' => 'First']]);
        $entries($c, 10);
        IntegrityGuards::drop();
        DB::table('verity_competitions')->where('id', $c->id)->update(['closes_at' => self::closesForRound(1000), 'beacon_planned_round' => 1000]);
        IntegrityGuards::install();
        $out['tampered/planned-round-moved'] = $draw($c->fresh() ?? $c, 1000);

        return array_map(fn (Competition $c) => $v->verification($c->fresh() ?? $c), $out);
    }

    public function test_records_made_now_verify_and_the_committed_ones_too(): void
    {
        $made = $this->make();
        $byRef = [];
        foreach ($made as $doc) {
            $byRef[$doc['competition']['ref']] = $doc;
        }
        foreach ($made as $name => $doc) {
            $rows = RecordVerifier::verify($doc, true, $byRef);
            $tampered = str_starts_with($name, 'tampered/');
            $this->assertSame($tampered, RecordVerifier::failed($rows), $name.":\n".implode("\n", array_map(fn ($r) => implode(' | ', $r), $rows)));
            if ($tampered) {
                $this->assertContains('planned round on the chain', array_column(array_filter($rows, fn ($r) => $r[0] === 'FAIL'), 1));
            }
        }
        if (getenv('WRITE_FIXTURES')) {
            foreach ($made as $name => $doc) {
                if (getenv('WRITE_FIXTURES') !== 'all' && is_file(self::DIR."/{$name}.json")) {
                    continue; // records made by earlier versions stay as they were: they must still verify
                }
                @mkdir(dirname(self::DIR."/{$name}.json"), 0777, true);
                file_put_contents(self::DIR."/{$name}.json", json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            }
        }

        // The committed fixtures (what the JS and Python suites read) verify the same way.
        $files = glob(self::DIR.'/*.json') ?: [];
        $this->assertGreaterThanOrEqual(11, count($files));
        $committed = [];
        foreach ($files as $f) {
            $doc = json_decode((string) file_get_contents($f), true);
            $committed[$doc['competition']['ref']] = $doc;
        }
        foreach ($committed as $ref => $doc) {
            $this->assertFalse(RecordVerifier::failed(RecordVerifier::verify($doc, true, $committed)), $ref);
        }
        $tampered = json_decode((string) file_get_contents(self::DIR.'/tampered/planned-round-moved.json'), true);
        $this->assertTrue(RecordVerifier::failed(RecordVerifier::verify($tampered, false)));
    }

    /**
     * A record with its close witnesses (threat model G-8): an RFC 3161 time $offset seconds from when its
     * drand round was published, and an email at its close. The imprint is the close's (CloseWitnesses).
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public static function witnessed(array $doc, int $offset): array
    {
        $v = $doc['verity'];
        $closed = array_values(array_filter($doc['audit'], fn ($e) => $e['type'] === 'competition.closed'));
        $closed = end($closed);
        $imprint = hash('sha256', "VERITY-close|{$doc['competition']['ref']}|{$closed['seq']}|{$closed['hash']}|{$v['entries_hash']}|{$v['beacon_round']}");
        $doc['close_witnesses'] = [
            ['kind' => 'rfc3161', 'ok' => true, 'imprint' => $imprint, 'witnessed_at' => gmdate('Y-m-d\TH:i:s\Z', Drand::roundTime((int) $v['beacon_round']) + $offset), 'token' => null],
            ['kind' => 'email', 'ok' => true, 'imprint' => $imprint, 'witnessed_at' => $v['closed_at'], 'token' => null],
        ];

        return $doc;
    }

    /**
     * tampered/close-timestamped-after-round.json, read by all three verifiers: the committed v1-drawn-instant
     * record with its close timestamped one second after its drand round was out (a close written after
     * peeking at the round). Derived from that record, and pinned here. With the time before the round, it verifies.
     */
    public function test_a_close_timestamped_after_its_round_fails(): void
    {
        $honest = json_decode((string) file_get_contents(self::DIR.'/v1-drawn-instant.json'), true);
        $tampered = self::witnessed($honest, 1);
        $file = self::DIR.'/tampered/close-timestamped-after-round.json';
        if (getenv('WRITE_FIXTURES')) {
            file_put_contents($file, json_encode($tampered, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }
        $this->assertSame($tampered, json_decode((string) file_get_contents($file), true));

        $rows = RecordVerifier::verify($tampered, false);
        $this->assertTrue(RecordVerifier::failed($rows));
        $this->assertSame(['close timestamped before the drand round'], array_values(array_column(array_filter($rows, fn ($r) => $r[0] === 'FAIL'), 1)));

        $rows = RecordVerifier::verify(self::witnessed($honest, -5), false);
        $this->assertFalse(RecordVerifier::failed($rows));
        $this->assertContains('close timestamped before the drand round', array_column(array_filter($rows, fn ($r) => $r[0] === 'PASS'), 1));
    }

    /**
     * tampered/prize-choice-reranked.json and tampered/boost-backdated.json, read by all three verifiers: the
     * committed v4 prize-choice record with the first winner's ranking changed (spec §21), and the boost record with
     * its first boost starting before it was announced (spec §22). Each fails on that one check and nothing else.
     */
    public function test_a_changed_ranking_and_a_backdated_boost_fail(): void
    {
        $choice = json_decode((string) file_get_contents(self::DIR.'/v4-prize-choice.json'), true);
        $first = $choice['verity']['prize_choice']['allocations'][0];
        $choice['verity']['prize_choice']['allocations'][0]['ranking'] = $first['ranking'] === [3] ? [2] : [3];
        $boost = json_decode((string) file_get_contents(self::DIR.'/v4-instant-boost.json'), true);
        $boost['instant_boosts'][0]['starts_at'] = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($boost['instant_boosts'][0]['starts_at']) - 3600);
        foreach (['prize-choice-reranked' => [$choice, 'prize choice re-allocated'], 'boost-backdated' => [$boost, 'instant-win boosts announced before they start']] as $name => [$doc, $check]) {
            $file = self::DIR."/tampered/{$name}.json";
            if (getenv('WRITE_FIXTURES')) {
                file_put_contents($file, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            }
            $this->assertSame($doc, json_decode((string) file_get_contents($file), true), $name);
            $fails = array_values(array_column(array_filter(RecordVerifier::verify($doc, false), fn ($r) => $r[0] === 'FAIL'), 1));
            $this->assertSame([$check], $fails, $name);
        }
    }

    /**
     * tampered/growing-prize-inflated.json and tampered/chosen-with-instant.json, read by all three verifiers:
     * the committed v4 growing-prize record with its jackpot raised above the formula (spec §20), and the
     * instant-only record relabelled as chosen numbers (spec §9: instant prizes need random numbers). Each fails on
     * that one check and nothing else.
     */
    public function test_an_inflated_growing_prize_and_chosen_numbers_with_instant_prizes_fail(): void
    {
        $grow = json_decode((string) file_get_contents(self::DIR.'/v4-growing-prize.json'), true);
        $grow['competition']['end_prizes'][0]['value_pence'] = 60000;
        $chosen = json_decode((string) file_get_contents(self::DIR.'/v3-instant-only.json'), true);
        $chosen['verity']['ticket_allocation'] = 'chosen';
        foreach (['growing-prize-inflated' => [$grow, 'growing prizes re-computed'], 'chosen-with-instant' => [$chosen, 'ticket allocation']] as $name => [$doc, $check]) {
            $file = self::DIR."/tampered/{$name}.json";
            if (getenv('WRITE_FIXTURES')) {
                file_put_contents($file, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            }
            $this->assertSame($doc, json_decode((string) file_get_contents($file), true), $name);
            $rows = RecordVerifier::verify($doc, false);
            $this->assertSame([$check], array_values(array_column(array_filter($rows, fn ($r) => $r[0] === 'FAIL'), 1)), $name);
        }
        // The value fixed on the chain at the close disagreeing with the record fails the same check.
        $grow = json_decode((string) file_get_contents(self::DIR.'/v4-growing-prize.json'), true);
        foreach ($grow['audit'] as $i => $e) {
            if ($e['type'] === 'competition.closed') {
                $grow['audit'][$i]['payload']['prize_values'][1]['value_pence'] = 1999;
            }
        }
        $this->assertContains('growing prizes re-computed', array_column(array_filter(RecordVerifier::verify($grow, false), fn ($r) => $r[0] === 'FAIL'), 1));
    }
}
