<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\AlertRaised;
use RaffleLabs\Verity\Facades\Verity as VerityFacade;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Services\EntryAllocator;
use RaffleLabs\Verity\Services\Publisher;
use RaffleLabs\Verity\Support\ChainRollback;
use RaffleLabs\Verity\Support\DrawReverify;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Support\Verification;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;
use RaffleLabs\Verity\VerityEngine;

/**
 * The engine controls docs/verity/THREAT-MODEL.md lists, each tested by name against the attack it stops
 * or catches. Production-only refusals are in tests/Production, races in ConcurrencyTest.
 */
class ThreatModelControlsTest extends TestCase
{
    // ----- helpers -----

    /** A closed competition (local beacon) with a labelled group, as IntegrityTest's. */
    private function closed(): Competition
    {
        $c = $this->verity()->publish(['title' => 'Guarded', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']], [['name' => 'I', 'quantity' => 3]]);
        $this->verity()->addEntries($c, 'owner:a', 10);
        $this->verity()->addEntries($c, 'owner:b', 10, ['label' => 'L-1']);

        return $this->verity()->close($c, 'Closing early in the controls test');
    }

    /** @return array<int, string> names of the failing invariants */
    private static function failing(?array $only = null): array
    {
        return array_values(array_column(array_filter(Invariants::run($only), fn ($r) => ! $r['ok']), 'detail', 'name'));
    }

    /** @return array<string, string> name => detail of the failing invariants */
    private static function failingDetail(?array $only = null): array
    {
        return array_column(array_filter(Invariants::run($only), fn ($r) => ! $r['ok']), 'detail', 'name');
    }

    /**
     * A granted RFC 3161 TimeStampResp for $imprintHex at $at, shaped as CloseWitnesses::grantedTime reads it
     * (status, then a token whose TSTInfo has the SHA-256 imprint, a serial and genTime). Unsigned: the
     * package doesn't check a TSA's signature (that is `openssl ts -verify` on the published token).
     */
    private static function tsaReply(string $imprintHex, Carbon $at): string
    {
        $gen = $at->copy()->utc()->format('YmdHis').'Z';
        $sha256 = "\x30\x0d\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01\x05\x00";
        $tst = "\x02\x01\x01"."\x06\x03\x2a\x03\x04"."\x30\x31".$sha256."\x04\x20".hex2bin($imprintHex)."\x02\x01\x07"."\x18".chr(strlen($gen)).$gen;
        $body = "\x30\x03\x02\x01\x00"."\x30".chr(strlen($tst)).$tst;

        return "\x30".chr(strlen($body)).$body;
    }

    /**
     * drand relays serving the real rounds (when $up), and a timestamp authority at https://tsa.test (when
     * $tsaUp) answering with the time it is now.
     */
    private function fakeNetwork(bool &$up, bool &$tsaUp): void
    {
        config(['verity.beacon' => 'drand', 'verity.drand.relays' => ['https://relay-a.test', 'https://relay-b.test'], 'verity.tsa_url' => 'https://tsa.test/ts']);
        Http::fake(function ($request) use (&$up, &$tsaUp) {
            if (str_starts_with($request->url(), 'https://tsa.test')) {
                if (! $tsaUp) {
                    return Http::response('unavailable', 503);
                }
                $at = strpos($request->body(), "\x04\x20");

                return Http::response(self::tsaReply(bin2hex(substr($request->body(), $at + 2, 32)), now()), 200, ['Content-Type' => 'application/timestamp-reply']);
            }
            if ($up && preg_match('#/public/(\d+)$#', $request->url(), $m) && isset(self::rounds()[$m[1]])) {
                return Http::response(['round' => (int) $m[1]] + self::rounds()[$m[1]]);
            }

            return Http::response('not found', 404);
        });
    }

    private function closeOnRound(int $round, int $entries = 6): Competition
    {
        $closes = self::closesForRound($round);
        Carbon::setTestNow($closes->copy()->subHour());
        $c = $this->verity()->publish(['title' => "Round {$round}", 'max_tickets' => 100, 'closes_at' => $closes], [['name' => 'Prize']]);
        $this->verity()->addEntries($c, 'owner:a', $entries);
        Carbon::setTestNow($closes->copy()->addSecond());

        return $this->verity()->close($c);
    }

    // ----- ticket allocation (spec §9) -----

    public function test_sequential_allocation_is_refused_for_a_competition_with_instant_wins(): void
    {
        foreach ([true, false] as $live) {
            try {
                $this->verity()->publish(['title' => 'Seq', 'ticket_allocation' => 'sequential', 'max_tickets' => 10, 'closes_at' => now()->addDay()],
                    [['name' => 'P']], [['name' => 'I', 'quantity' => 2]], $live);
                $this->fail('sequential with instant wins was published');
            } catch (VerityException $e) {
                $this->assertSame(Publisher::SEQUENTIAL_WITH_INSTANT, $e->getMessage());
            }
        }
        // Instant wins only, no end draw: refused as well.
        $this->expectExceptionObject(new VerityException(Publisher::SEQUENTIAL_WITH_INSTANT));
        try {
            $this->verity()->publish(['title' => 'Seq', 'ticket_allocation' => 'sequential', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [], [['name' => 'I', 'quantity' => 2]]);
        } finally {
            $this->assertSame(0, Competition::query()->count(), 'nothing was created');
        }
    }

    public function test_sequential_allocation_still_works_for_a_draw_with_no_instant_wins(): void
    {
        $c = $this->verity()->publish(['title' => 'Seq', 'ticket_allocation' => 'sequential', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->assertSame('sequential', $c->ticket_allocation);
        $numbers = [];
        foreach (['a', 'b', 'c'] as $o) {
            $numbers[] = Entry::query()->where('entry_group_id', $this->verity()->addEntries($c, "owner:{$o}", 2)->id)->orderBy('number')->pluck('number')->all();
        }
        $this->assertSame([[1, 2], [3, 4], [5, 6]], $numbers);
        $this->assertSame('random', $this->verity()->publish(['title' => 'Default', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [], [['name' => 'I', 'quantity' => 1]])->ticket_allocation);
    }

    public function test_a_sequential_row_with_an_instant_table_gets_no_entries(): void
    {
        // Made by hand with the guards dropped (Publisher refuses it): the allocator refuses too.
        $c = $this->verity()->publish(['title' => 'Forged', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [], [['name' => 'I', 'quantity' => 2]]);
        IntegrityGuards::drop();
        DB::table('verity_competitions')->where('id', $c->id)->update(['ticket_allocation' => 'sequential']);
        $this->expectExceptionObject(new VerityException(Publisher::SEQUENTIAL_WITH_INSTANT));
        $this->verity()->addEntries($c, 'owner:a', 1);
    }

    public function test_buyers_can_not_choose_ticket_numbers(): void
    {
        $c = $this->verity()->publish(['title' => 'Pick', 'max_tickets' => 100, 'closes_at' => now()->addDay()], [], [['name' => 'I', 'quantity' => 5]]);
        foreach (['number' => 7, 'ticket' => 7, 'tickets' => [7], 'carried' => [['id' => 1, 'number' => 7]]] as $key => $value) {
            try {
                $this->verity()->addEntries($c, 'owner:a', 1, [$key => $value]);
                $this->fail("option {$key} was accepted");
            } catch (VerityException $e) {
                $this->assertStringContainsString("Unknown entry option(s): {$key}", $e->getMessage());
            }
        }
        // `numbers` is only for a competition published with chosen numbers (spec §9.1), never with instant wins.
        try {
            $this->verity()->addEntries($c, 'owner:a', 1, ['numbers' => [7]]);
            $this->fail('option numbers was accepted');
        } catch (VerityException $e) {
            $this->assertStringContainsString("entrants can't choose them", $e->getMessage());
        }
        $this->assertSame(0, DB::table('verity_entries')->count());
        $this->assertSame(['source', 'host_ref', 'label', 'ordered_at', 'total_pence', 'numbers', 'ranking'], VerityEngine::ENTRY_OPTIONS);
    }

    public function test_random_allocation_picks_every_unsold_number_equally_often(): void
    {
        $alloc = app(EntryAllocator::class);
        // Sparse (random numbers, taken ones skipped): 20 numbers, 20,000 single picks.
        $c = $this->verity()->publish(['title' => 'Uniform', 'max_tickets' => 20, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $counts = array_fill(1, 20, 0);
        for ($i = 0; $i < 20000; $i++) {
            $counts[$alloc->pickNumbers($c, 1)[0]]++;
        }
        // Chi-squared, 19 degrees of freedom: 61 is the 1-in-a-million point.
        $this->assertLessThan(61, self::chi2($counts), json_encode($counts));

        // Dense (every unsold number listed and shuffled): 16 of 20 sold, 8,000 picks among the 4 left.
        $this->verity()->addEntries($c, 'owner:a', 16);
        $c->refresh();
        $taken = DB::table('verity_entries')->where('competition_id', $c->id)->pluck('number')->map(fn ($n) => (int) $n)->all();
        $counts = [];
        for ($i = 0; $i < 8000; $i++) {
            $n = $alloc->pickNumbers($c, 1)[0];
            $this->assertNotContains($n, $taken);
            $counts[$n] = ($counts[$n] ?? 0) + 1;
        }
        $this->assertCount(4, $counts);
        // 3 degrees of freedom: 30.7 is the 1-in-a-million point.
        $this->assertLessThan(31, self::chi2($counts), json_encode($counts));

        // Ranks (the last numbers of a very large competition: no rejection round fits): pairs among the 4 left,
        // 6,000 picks, every one of the 6 pairs equally likely.
        $was = EntryAllocator::$maxCandidates;
        EntryAllocator::$maxCandidates = 0;
        try {
            $pairs = [];
            for ($i = 0; $i < 6000; $i++) {
                $two = $alloc->pickNumbers($c, 2);
                $this->assertCount(2, array_unique($two));
                $this->assertSame([], array_intersect($two, $taken));
                $this->assertSame($two, array_values(array_unique(array_merge([], $two))));
                $key = implode('-', $two);
                $pairs[$key] = ($pairs[$key] ?? 0) + 1;
            }
            $this->assertCount(6, $pairs);
            // 5 degrees of freedom: 33.4 is the 1-in-a-million point.
            $this->assertLessThan(34, self::chi2($pairs), json_encode($pairs));
            // And it fills a competition to the last number.
            $this->assertCount(4, $alloc->pickNumbers($c, 4));
        } finally {
            EntryAllocator::$maxCandidates = $was;
        }
    }

    public function test_allocation_stays_fast_near_sell_out_in_a_large_competition(): void
    {
        // 200,000 numbers, 199,990 sold (written directly: this measures picking, not selling).
        $c = $this->verity()->publish(['title' => 'Big', 'max_tickets' => 200000, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $g = $this->verity()->addEntries($c, 'owner:seed', 1);
        $keep = (int) DB::table('verity_entries')->where('entry_group_id', $g->id)->value('number');
        $free = array_flip([$keep, 7, 70, 700, 7000, 70000, 100000, 123456, 150001, 199999, 200000]);
        IntegrityGuards::drop();
        $rows = [];
        for ($n = 1; $n <= 200000; $n++) {
            if (! isset($free[$n]) && $n !== $keep) {
                $rows[] = ['competition_id' => $c->id, 'entry_group_id' => $g->id, 'number' => $n, 'source' => 'paid'];
            }
            if (count($rows) === 2000) {
                DB::table('verity_entries')->insert($rows);
                $rows = [];
            }
        }
        DB::table('verity_entries')->insert($rows);
        $c->refresh();
        $left = array_values(array_diff([7, 70, 700, 7000, 70000, 100000, 123456, 150001, 199999, 200000], [$keep]));
        $alloc = app(EntryAllocator::class);
        $t = microtime(true);
        $got = $alloc->pickNumbers($c, 3);
        $this->assertLessThan(5.0, microtime(true) - $t);
        $this->assertCount(3, $got);
        $this->assertSame([], array_diff($got, $left));
        $this->assertSame($left, $alloc->pickNumbers($c, count($left)));
    }

    /** @param  array<int|string, int>  $counts */
    private static function chi2(array $counts): float
    {
        $e = array_sum($counts) / count($counts);

        return array_sum(array_map(fn ($o) => ($o - $e) ** 2 / $e, $counts));
    }

    public function test_free_postal_and_paid_entries_have_equal_odds(): void
    {
        // Structurally: the list the draw runs on carries the ticket and the owner tag, never the source.
        $c = $this->verity()->publish(['title' => 'Equal', 'max_tickets' => 100, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        foreach (['paid', 'free', 'postal', 'bonus'] as $i => $source) {
            for ($j = 0; $j < 5; $j++) {
                $this->verity()->addEntries($c, "owner:{$source}{$j}", 1, ['source' => $source]);
            }
        }
        $entries = app(DrawService::class)->entries($c);
        $this->assertCount(20, $entries);
        foreach ($entries as $e) {
            $keys = array_values(array_diff(array_keys($e), ['origin', 'from']));
            sort($keys);
            $this->assertSame(['owner', 'ticket'], $keys);
        }
        $sourceOf = DB::table('verity_entries')->where('competition_id', $c->id)->pluck('source', 'number')->all();

        // Statistically: 4,000 draws with fresh seeds and beacons; each source should win about a quarter.
        $wins = ['paid' => 0, 'free' => 0, 'postal' => 0, 'bonus' => 0];
        for ($i = 0; $i < 4000; $i++) {
            $run = Specs::run($c->spec, $c->ref, Verity::newServerSeed(), $entries, bin2hex(random_bytes(32)), 1);
            $wins[$sourceOf[$run['winners'][0]['ticket']]]++;
        }
        // Each count is Binomial(4000, 1/4): mean 1000, sd 27.4. Five sd either way.
        foreach ($wins as $source => $n) {
            $this->assertEqualsWithDelta(1000, $n, 137, "{$source}: ".json_encode($wins));
        }
        $this->assertLessThan(23, self::chi2($wins)); // 3 df, about 1 in 25,000
    }

    // ----- entries -----

    public function test_a_group_with_a_played_entry_can_not_be_withdrawn(): void
    {
        $c = $this->verity()->publish(['title' => 'Refund fishing', 'max_tickets' => 20, 'closes_at' => now()->addDay()], [], [['name' => 'I', 'quantity' => 2]]);
        $group = $this->verity()->addEntries($c, 'owner:a', 3);
        $this->verity()->play(Entry::query()->where('entry_group_id', $group->id)->orderBy('id')->firstOrFail());
        try {
            $this->verity()->withdrawEntries($group, 'Customer asked for a refund');
            $this->fail('withdrew a played group');
        } catch (VerityException $e) {
            $this->assertStringContainsString('has entries already played', $e->getMessage());
        }
        $this->assertNull($group->fresh()?->withdrawn_at);
        $this->assertSame(3, DB::table('verity_entries')->where('entry_group_id', $group->id)->count());
        $this->assertSame(0, AuditEvent::query()->where('type', 'order.withdrawn')->count());
    }

    public function test_a_group_written_in_by_hand_is_caught_by_the_audit_chain_invariant(): void
    {
        $c = $this->verity()->publish(['title' => 'Hand-made', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $real = $this->verity()->addEntries($c, 'owner:a', 2);
        $this->assertSame([], self::failing(['audit_chain']));

        $id = DB::table('verity_entry_groups')->insertGetId(['competition_id' => $c->id, 'reference' => 'ORD-FORGED01', 'owner_tag' => 'forged', 'owner_ref' => 'owner:mallory',
            'quantity' => 1, 'source' => 'paid', 'total_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $taken = DB::table('verity_entries')->where('competition_id', $c->id)->pluck('number')->all();
        $free = array_values(array_diff(range(1, 50), $taken));
        DB::table('verity_entries')->insert(['competition_id' => $c->id, 'entry_group_id' => $id, 'number' => $free[0], 'source' => 'paid']);
        DB::table('verity_entries')->insert(['competition_id' => $c->id, 'entry_group_id' => $real->id, 'number' => $free[1], 'source' => 'paid']);

        $detail = self::failingDetail(['audit_chain'])['audit_chain'] ?? '';
        $this->assertStringContainsString('ORD-FORGED01 isn\'t on the audit chain (no order.paid)', $detail);
        $this->assertStringContainsString("{$real->reference}: ticket #{$free[1]} isn't one the group was given", $detail);
    }

    public function test_a_label_swapped_with_the_guards_dropped_is_caught(): void
    {
        $c = $this->closed();
        $this->assertSame([], self::failing(['audit_chain']));
        IntegrityGuards::drop();
        DB::table('verity_entries')->where('competition_id', $c->id)->where('label', 'L-1')->update(['label' => 'L-2']);
        $this->assertStringContainsString('no longer carries the ticket label it was entered with', self::failingDetail(['audit_chain'])['audit_chain'] ?? '');
        $this->artisan('verity:verify-chain')->assertFailed();
    }

    // ----- draws and winners -----

    public function test_the_api_has_no_way_to_name_a_winner(): void
    {
        // Every public method of the integration API, so a new one has to be added here, deliberately. The
        // only ones that create winners run the engine: draw (end draw), redraw/runRedraw (R2), play* (instant),
        // with one exception (spec §16.2): recordExternalResult, which names the winner the host drew on a
        // livestream, and only for a competition published as an external draw (fixed at publish by
        // verity_comp_method_fixed), from the list sealed at its close. closeAndDrawNow runs the engine.
        // addInstantPrizes / sealInstantAddition (spec §17) add prizes on numbers nobody holds, from a drand round
        // committed to first: they never name a winner (a ticket wins one only when it's issued and played).
        // createHunt / pickHuntNumber / revealHunt / hunt (spec §18) only say which prize a symbol win's chosen number
        // holds, from a map sealed before any ticket: they never choose who wins a symbol.
        // liveDraw / liveDrawStatus (spec §16.3) close & draw now and then call the same draw(); takenNumbers (§9.1)
        // lists numbers already sold in a chosen-numbers competition; useTenants (§19) only says which database is whose.
        // prizeOptions (§21) lists a Prize Choice pool (it picks no one); boostInstantPrizes (§22) changes what a win pays, never who wins.
        $methods = array_values(array_diff(array_map(fn ($m) => $m->getName(), (new \ReflectionClass(VerityEngine::class))->getMethods(\ReflectionMethod::IS_PUBLIC)), ['__construct']));
        sort($methods);
        $this->assertSame(['addEntries', 'addInstantPrizes', 'addPostalEntry', 'auditEvents', 'boostInstantPrizes', 'close', 'closeAndDrawNow', 'competition', 'createHunt', 'draw', 'entriesFor', 'extend', 'find', 'fingerprint', 'forfeit',
            'goLive', 'hunt', 'liveDraw', 'liveDrawStatus', 'pickHuntNumber', 'play', 'playGroup', 'playNext', 'prizeOptions', 'publish', 'recordExternalResult', 'redraw', 'revealHunt', 'runRedraw', 'schedule', 'sealInstantAddition', 'setExternalTool', 'takenNumbers', 'useTenants', 'verification', 'void', 'withdrawEntries'], $methods);
        // The exception can't name a winner for a competition the engine draws.
        $verityDrawn = $this->closed();
        try {
            $this->verity()->recordExternalResult($verityDrawn, 1, 'https://example.com/live');
            $this->fail('named a winner for a Verity-drawn competition');
        } catch (VerityException) {
        }
        $this->assertSame(0, DB::table('verity_winners')->where('competition_id', $verityDrawn->id)->count());
        $this->assertSame(VerityEngine::class, VerityFacade::getFacadeRoot()::class);

        // Underneath, a winner written in by hand while the competition is open is refused.
        $c = $this->verity()->publish(['title' => 'Open', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $entry = Entry::query()->where('entry_group_id', $this->verity()->addEntries($c, 'owner:a', 1)->id)->firstOrFail();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage(IntegrityGuards::MESSAGE);
        DB::table('verity_winners')->insert(['competition_id' => $c->id, 'entry_id' => $entry->id, 'type' => 'main', 'position' => 1, 'prize_name' => 'P', 'owner_ref' => 'owner:a', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_with_the_guards_dropped_a_drawn_competition_is_still_drawn_only_once(): void
    {
        $c = $this->verity()->draw($this->closed());
        $winners = DB::table('verity_winners')->where('competition_id', $c->id)->where('type', 'main')->pluck('entry_id')->all();
        IntegrityGuards::drop();
        // Set back to closed by hand, as if never drawn (REV-11).
        DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'closed', 'draw_seed' => null, 'revealed_seed' => null, 'drawn_at' => null]);
        try {
            $this->verity()->draw($c->fresh() ?? $c);
            $this->fail('drawn a second time');
        } catch (VerityException $e) {
            $this->assertSame('This competition has already been drawn — refusing to draw it again.', $e->getMessage());
        }
        $this->assertSame($winners, DB::table('verity_winners')->where('competition_id', $c->id)->where('type', 'main')->pluck('entry_id')->all());
        $this->assertSame(1, AuditEvent::query()->where('competition_id', $c->id)->where('type', 'draw.completed')->count());
    }

    public function test_with_the_guards_dropped_an_extra_winner_is_caught(): void
    {
        $c = $this->verity()->draw($this->closed());
        $this->assertSame([], self::failing(['draws_reverify', 'draws_committed']));
        IntegrityGuards::drop();
        $loser = DB::table('verity_entries')->where('competition_id', $c->id)->whereNotIn('id', DB::table('verity_winners')->where('competition_id', $c->id)->pluck('entry_id'))->value('id');
        DB::table('verity_winners')->insert(['competition_id' => $c->id, 'entry_id' => $loser, 'type' => 'main', 'position' => 2, 'prize_name' => 'P', 'owner_ref' => 'owner:mallory', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringContainsString('re-running the draw gives different winners from the winners table', self::failingDetail(['draws_reverify'])['draws_reverify'] ?? '');
        $this->assertNotSame([], DrawReverify::problems($c->fresh() ?? $c));
    }

    public function test_with_the_guards_dropped_a_closing_time_moved_to_hide_a_late_close_is_caught(): void
    {
        $closes = now()->addHour();
        $c = $this->verity()->publish(['title' => 'Late', 'max_tickets' => 10, 'closes_at' => $closes], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'owner:a', 2);
        Carbon::setTestNow($closes->copy()->addMinutes(10));
        $c = $this->verity()->close($c);
        $this->assertSame(600, DrawService::closeRecord($c)?->payload['closed_late_seconds']);
        $this->assertSame([], self::failing(['draws_committed']));

        IntegrityGuards::drop();
        DB::table('verity_competitions')->where('id', $c->id)->update(['closes_at' => $closes->copy()->addMinutes(9)]);
        $this->assertStringContainsString('the audit chain says it closed 600 seconds late, but its closing time now says otherwise', self::failingDetail(['draws_committed'])['draws_committed'] ?? '');
    }

    public function test_a_live_competition_with_entries_can_not_be_made_void(): void
    {
        $c = $this->verity()->publish(['title' => 'Void me', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'owner:a', 1);
        $this->assertFalse($this->verity()->void($c));
        $this->assertSame('live', $c->fresh()?->status);
        $this->assertSame(0, AuditEvent::query()->where('type', 'competition.void')->count());
        try {
            DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'void']);
            $this->fail('a live competition with entries was voided by hand');
        } catch (QueryException $e) {
            $this->assertStringContainsString(IntegrityGuards::MESSAGE, $e->getMessage());
            $this->assertStringContainsString('only a competition with no entries can be void', $e->getMessage());
        }
    }

    // ----- witnesses, alerts, anchors -----

    public function test_a_close_is_witnessed_by_a_timestamp_authority_and_by_email(): void
    {
        Mail::fake();
        config(['verity.anchor_recipients' => ['witness@example.test']]);
        $up = true;
        $tsaUp = true;
        $this->fakeNetwork($up, $tsaUp);
        $c = $this->closeOnRound(4000000);

        $rows = DB::table('verity_close_witnesses')->where('competition_id', $c->id)->orderBy('id')->get();
        $this->assertSame(['rfc3161', 'email'], $rows->pluck('kind')->all());
        $this->assertTrue((bool) $rows[0]->ok);
        $this->assertSame(now()->utc()->format('Y-m-d H:i:s'), Carbon::parse($rows[0]->witnessed_at)->format('Y-m-d H:i:s'));
        $closed = DrawService::closeRecord($c);
        $this->assertNotNull($closed);
        $imprint = hash('sha256', "VERITY-close|{$c->ref}|{$closed->seq}|{$closed->hash}|{$c->entries_hash}|{$c->beacon_round}");
        $this->assertSame($imprint, $rows[0]->imprint);
        $this->assertNotEmpty($rows[0]->token);
        $this->assertTrue((bool) $rows[1]->ok);
        Mail::assertSent(PlainNotice::class, fn (PlainNotice $m) => $m->hasTo('witness@example.test') && str_contains($m->body, $imprint) && str_contains($m->body, 'drand round: 4000000'));
        // Key order aside: MySQL's JSON type stores keys in its own order (the chain hashes canonical JSON).
        $event = AuditEvent::query()->where('type', 'close.witnessed')->firstOrFail()->payload;
        $expected = ['competition' => $c->ref, 'imprint' => $imprint, 'closed_seq' => (int) $closed->seq, 'tsa_ok' => true,
            'tsa_time' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'mailed' => true];
        ksort($expected);
        ksort($event);
        $this->assertSame($expected, $event);

        // Drawn: the published record carries both witnesses, and every check passes.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4000000) + 2));
        $c = $this->verity()->draw($c);
        $record = Verification::record($c);
        $this->assertCount(2, $record['close_witnesses']);
        $this->assertSame([], DrawReverify::problems($c));
        $checks = RecordVerifier::verify($record, false);
        $this->assertFalse(RecordVerifier::failed($checks));
        $this->assertContains(['PASS', 'close timestamped before the drand round', 'round 4000000'], $checks);

        // A timestamp from after the round (a close written after peeking at it) fails, on the server and in the record.
        IntegrityGuards::drop();
        DB::table('verity_close_witnesses')->where('competition_id', $c->id)->where('kind', 'rfc3161')->update(['witnessed_at' => Carbon::createFromTimestampUTC(Drand::roundTime(4000000) + 1)]);
        $this->assertStringContainsString('after drand round 4000000 was published', implode(' ', DrawReverify::problems($c)));
        $checks = RecordVerifier::verify(Verification::record($c->fresh() ?? $c), false);
        $this->assertContains(['FAIL', 'close timestamped before the drand round', 'round 4000000'], $checks);
    }

    public function test_a_close_that_can_not_be_witnessed_alerts_and_still_draws(): void
    {
        Mail::fake();
        Event::fake([AlertRaised::class]);
        config(['verity.alert_recipients' => ['ops@example.test']]);
        $up = true;
        $tsaUp = false;
        $this->fakeNetwork($up, $tsaUp);
        $c = $this->closeOnRound(4000000);

        $row = DB::table('verity_close_witnesses')->where('competition_id', $c->id)->where('kind', 'rfc3161')->first();
        $this->assertFalse((bool) $row?->ok);
        $this->assertSame('TSA answered 503', DB::table('verity_close_witnesses')->where('competition_id', $c->id)->value('detail'));
        $this->assertFalse(AuditEvent::query()->where('type', 'close.witnessed')->firstOrFail()->payload['tsa_ok']);
        Event::assertDispatched(AlertRaised::class, fn (AlertRaised $a) => $a->alert === 'close-witness' && $a->kind === 'new' && isset($a->failing["{$c->ref} close witness"]));
        Mail::assertSent(PlainNotice::class, fn (PlainNotice $m) => $m->hasTo('ops@example.test') && str_contains($m->subjectLine, 'could not be witnessed'));

        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4000000) + 2));
        $this->assertSame('drawn', $this->verity()->draw($c)->status);
    }

    public function test_a_stuck_draw_alerts_once_and_clears_when_drawn(): void
    {
        Mail::fake();
        Event::fake([AlertRaised::class]);
        config(['verity.alert_recipients' => ['ops@example.test'], 'verity.stuck_draw_minutes' => 15]);
        $up = false; // the relays don't answer
        $tsaUp = true;
        $this->fakeNetwork($up, $tsaUp);
        config(['verity.tsa_url' => '']);
        $c = $this->closeOnRound(4000000);
        $due = Drand::roundTime(4000000);
        $stuck = fn () => Event::dispatched(AlertRaised::class, fn (AlertRaised $a) => $a->alert === 'stuck-draw');

        Carbon::setTestNow(Carbon::createFromTimestampUTC($due + 14 * 60));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('closed', $c->fresh()?->status);
        $this->assertCount(0, $stuck(), 'not stuck yet at 14 minutes');

        Carbon::setTestNow(Carbon::createFromTimestampUTC($due + 16 * 60));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertCount(1, $stuck());
        $alert = $stuck()->first()[0];
        $this->assertSame('new', $alert->kind);
        $this->assertSame(['ref' => "{$c->ref} not drawn"], ['ref' => array_key_first($alert->failing)]);
        Mail::assertSent(PlainNotice::class, fn (PlainNotice $m) => $m->hasTo('ops@example.test') && str_contains($m->subjectLine, 'not being drawn') && str_contains($m->body, $c->ref));

        Carbon::setTestNow(Carbon::createFromTimestampUTC($due + 17 * 60));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertCount(1, $stuck(), 'one alert while it stays stuck, not one a minute');

        $up = true;
        Carbon::setTestNow(Carbon::createFromTimestampUTC($due + 18 * 60));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('drawn', $c->fresh()?->status);
        $this->assertCount(2, $stuck());
        $this->assertSame('all_clear', $stuck()->last()[0]->kind);
    }

    public function test_a_late_close_alerts_the_operators(): void
    {
        // G-11. Late by the clock (the scheduler was down), late on drand (the planned round already out), and a
        // carried competition closed late: each alerts once. An on-time close doesn't.
        Mail::fake();
        Event::fake([AlertRaised::class]);
        config(['verity.alert_recipients' => ['ops@example.test']]);
        $closes = now()->addHour();
        $late = $this->verity()->publish(['title' => 'Late', 'max_tickets' => 10, 'closes_at' => $closes], [['name' => 'P']]);
        $onTime = $this->verity()->publish(['title' => 'On time', 'max_tickets' => 10, 'closes_at' => $closes->copy()->addMinutes(10)], [['name' => 'P']]);
        $carried = $this->verity()->publish(['title' => 'Carried', 'spec' => 'VERITY-3', 'min_entries' => 5, 'max_tickets' => 10, 'closes_at' => $closes], [['name' => 'P']]);
        foreach ([$late, $onTime, $carried] as $c) {
            $this->verity()->addEntries($c, 'owner:a', 2);
        }
        Carbon::setTestNow($closes->copy()->addMinutes(10)->addSeconds(30));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertContains($onTime->fresh()?->status, ['closed', 'drawn']);
        $this->assertSame('carried', $carried->fresh()?->status);

        $alerts = Event::dispatched(AlertRaised::class, fn (AlertRaised $a) => $a->alert === 'late-close')->map(fn ($e) => $e[0]);
        $this->assertEqualsCanonicalizing(["{$late->ref} closed late", "{$carried->ref} closed late"], $alerts->map(fn ($a) => $a->subject)->all());
        foreach ($alerts as $a) {
            $this->assertSame('event', $a->kind);
            $this->assertStringContainsString('630 seconds late', (string) array_values($a->failing)[0]);
        }
        Mail::assertSent(PlainNotice::class, fn (PlainNotice $m) => $m->hasTo('ops@example.test') && $m->subjectLine === "Verity: {$late->ref} closed late");

        // On time by the clock, but drand's latest round shows the planned one was already public.
        config(['verity.beacon' => 'drand', 'verity.drand.relays' => ['https://relay-a.test', 'https://relay-b.test'], 'verity.drand.clock_check_at_close' => true]);
        Http::fake(fn ($request) => str_ends_with($request->url(), '/public/latest') ? Http::response(['round' => 4000000] + self::rounds()[4000000]) : Http::response('not found', 404));
        $c = $this->closeOnRound(3999990);
        $this->assertTrue($c->beacon_late);
        Event::assertDispatched(AlertRaised::class, fn (AlertRaised $a) => $a->subject === "{$c->ref} closed late" && str_contains((string) array_values($a->failing)[0], 'planned drand round 3999990 was already public'));
    }

    public function test_the_hourly_local_anchor_writes_the_log_only(): void
    {
        Mail::fake();
        config(['verity.anchor_recipients' => ['witness@example.test'], 'verity.anchor_log_check' => null]);
        $this->assertFalse(ChainRollback::enabled(), 'rollback detection is off by default outside production');
        $this->verity()->publish(['title' => 'Anchored', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $events = AuditEvent::query()->count();

        $this->artisan('verity:anchor --local')->assertSuccessful();
        $log = (string) file_get_contents(ChainRollback::logPath());
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ seq='.$events.' head=[0-9a-f]{64}\r?$/m', $log);
        Mail::assertNothingSent();
        $this->assertSame($events, AuditEvent::query()->count(), 'nothing recorded on the chain when it works');

        // With rollback detection on, an anchor log ahead of the chain (a restored database) fails the hourly run, on the record.
        config(['verity.anchor_log_check' => true]);
        file_put_contents(ChainRollback::logPath(), '2026-01-01T00:00:00Z seq=999 head='.str_repeat('a', 64).PHP_EOL, FILE_APPEND);
        $this->artisan('verity:anchor --local')->assertFailed();
        $check = AuditEvent::query()->where('type', 'check.run')->orderByDesc('seq')->firstOrFail()->payload;
        $this->assertSame('anchor', $check['check']);
        $this->assertFalse($check['ok']);
    }
}
