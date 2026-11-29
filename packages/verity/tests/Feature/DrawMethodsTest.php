<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/** Spec §16: "close & draw now" (Verity live draw) and external draws (sealed list, host-drawn on a livestream). */
class DrawMethodsTest extends TestCase
{
    private const REASON = 'Closed live on the draw stream';

    private const TOOL = ['name' => 'random.org', 'url' => 'https://www.random.org/integers/'];

    /** @return array<string, string> check => status */
    private function verifyRows(Competition $c, ?callable $tamper = null): array
    {
        $record = json_decode((string) json_encode($this->verity()->verification($c)), true);
        if ($tamper) {
            $record = $tamper($record);
        }
        $out = [];
        foreach (RecordVerifier::verify($record) as [$status, $check]) {
            $out[$check] = $status;
        }

        return $out;
    }

    private function assertHealthy(): void
    {
        $this->assertTrue(AuditLog::verifyChain()['valid']);
        foreach (Invariants::run() as $row) {
            $this->assertTrue($row['ok'], "{$row['name']}: {$row['detail']}");
        }
    }

    public function test_close_and_draw_now_commits_to_the_next_round_not_the_planned_one(): void
    {
        $this->useFakeDrand();
        $planned = 5000000;
        $next = 4500000;
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 3600));
        $c = $this->verity()->publish(['title' => 'Live', 'max_tickets' => 100, 'closes_at' => self::closesForRound($planned)], [['name' => 'Car']]);
        $this->assertSame($planned, (int) $c->beacon_planned_round);
        for ($i = 0; $i < 12; $i++) {
            $this->verity()->addEntries($c, 'owner:'.($i % 5), 1);
        }

        // Pressed on stream: the first round safely after now is $next (commit_ahead_seconds = 9).
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) - 10));
        try {
            $this->verity()->closeAndDrawNow($c, 'too short');
            $this->fail('closed early without a public reason');
        } catch (VerityException) {
        }
        $c = $this->verity()->closeAndDrawNow($c, self::REASON);
        $this->assertSame('closed', $c->status);
        $this->assertSame($next, (int) $c->beacon_round);
        $this->assertSame($planned, (int) $c->beacon_planned_round); // the published plan is unchanged
        $this->assertFalse((bool) $c->beacon_late);
        $closed = AuditEvent::query()->where('type', 'competition.closed')->firstOrFail();
        $this->assertTrue($closed->payload['draw_now']);
        $this->assertSame(self::REASON, AuditEvent::query()->where('type', 'competition.closed_early')->firstOrFail()->payload['reason']);

        // A minute later: drawn by verity:process-due on that round.
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($next) + 2));
        $this->artisan('verity:process-due')->assertSuccessful();
        $c = $c->fresh();
        $this->assertSame('drawn', $c?->status);
        $this->assertSame(self::rounds()[(string) $next]['randomness'], $c->beacon_randomness);

        $v = $this->verity()->verification($c);
        $this->assertTrue($v['verity']['draw_now']);
        $this->assertArrayNotHasKey('draw_method', $v['verity']);
        $rows = $this->verifyRows($c);
        $this->assertSame('PASS', $rows['close & draw now used the next round']);
        $this->assertArrayNotHasKey('on-time close used the planned round', $rows);
        $this->assertNotContains('FAIL', $rows);

        // A round chosen later than the next one fails.
        $rows = $this->verifyRows($c, function ($r) {
            $r['verity']['closed_at'] = gmdate('Y-m-d\TH:i:s\Z', Drand::roundTime(4500000) - 600);

            return $r;
        });
        $this->assertSame('FAIL', $rows['close & draw now used the next round']);
        $this->assertHealthy();
    }

    public function test_an_ordinary_close_is_unchanged(): void
    {
        $c = $this->drawnOnRound(5000000, 10);
        $v = $this->verity()->verification($c);
        $this->assertArrayNotHasKey('draw_now', $v['verity']);
        $this->assertArrayNotHasKey('draw_method', $v['verity']);
        $this->assertSame('PASS', $this->verifyRows($c)['on-time close used the planned round']);
        $this->assertSame('verity', $c->draw_method);
    }

    public function test_external_draw_seals_the_list_and_records_the_hosts_winning_ticket(): void
    {
        $this->useFakeDrand();
        Carbon::setTestNow('2026-12-01 18:00:00');
        $c = $this->verity()->publish(['title' => 'Stream draw', 'max_tickets' => 100, 'closes_at' => '2026-12-20 20:00:00', 'draw_method' => 'external', 'external_tool' => self::TOOL, 'ticket_allocation' => 'sequential'], [['name' => 'Car']]);
        $this->assertSame('external', $c->draw_method);
        $this->assertNull($c->beacon_planned_round);
        $this->assertSame('external', AuditEvent::query()->where('type', 'competition.published')->firstOrFail()->payload['draw_method']);
        for ($i = 0; $i < 8; $i++) {
            $this->verity()->addEntries($c, 'owner:'.$i, 1);
        }

        // "Close entries" on stream: sealed and fingerprinted, no drand round.
        Carbon::setTestNow('2026-12-10 20:00:00');
        try {
            $this->verity()->closeAndDrawNow($c, self::REASON);
            $this->fail('an external draw was given a drand round');
        } catch (VerityException) {
        }
        $c = $this->verity()->close($c, self::REASON);
        $this->assertSame('closed', $c->status);
        $this->assertSame('external', $c->beacon_source);
        $this->assertNull($c->beacon_round);
        $this->assertSame(8, (int) $c->entries_count);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $c->entries_hash);
        $closed = AuditEvent::query()->where('type', 'competition.closed')->firstOrFail()->payload;
        $this->assertSame('external', $closed['draw_method']);
        $this->assertEquals(self::TOOL, $closed['external_tool']); // a map: MySQL JSON doesn't keep key order
        $this->assertSame(DrawService::externalSeal($c->ref, (string) $c->entries_hash, self::TOOL['name'], self::TOOL['url']), $closed['external_seal']);
        try {
            $this->verity()->setExternalTool($c, 'Dice', 'https://example.com/dice');
            $this->fail('changed the random number tool after the close');
        } catch (VerityException) {
        }

        // Verity never draws it, and the scheduler leaves it alone (no stuck-draw alert).
        try {
            $this->verity()->draw($c);
            $this->fail('Verity drew an external competition');
        } catch (VerityException) {
        }
        Carbon::setTestNow('2026-12-11 20:00:00');
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('closed', $c->fresh()?->status);
        $this->assertSame('PENDING', $this->verifyRows($c)['status']);

        // The host's RNG picked ticket 5 on the livestream.
        foreach ([[99, 'https://youtube.com/live/abc'], [5, 'http://youtube.com/live/abc'], [5, 'javascript:alert(1)']] as [$t, $url]) {
            try {
                $this->verity()->recordExternalResult($c, $t, $url, 'admin:1');
                $this->fail("recorded ticket {$t} / {$url}");
            } catch (VerityException) {
            }
        }
        $c = $this->verity()->recordExternalResult($c, 5, 'https://www.youtube.com/live/abc123', 'admin:1');
        $this->assertSame('drawn', $c->status);
        $winner = Winner::query()->where('competition_id', $c->id)->where('type', 'main')->with('entry')->firstOrFail();
        $this->assertSame(5, (int) $winner->entry->number);
        $this->assertSame(DrawService::externalDrawSeed($c->ref, (string) $c->entries_hash, 5), $c->draw_seed);
        try {
            $this->verity()->recordExternalResult($c, 6, 'https://www.youtube.com/live/abc123');
            $this->fail('recorded a second result');
        } catch (VerityException) {
        }

        $v = $this->verity()->verification($c);
        $this->assertSame('external', $v['verity']['draw_method']);
        $this->assertSame('https://www.youtube.com/live/abc123', $v['verity']['external']['livestream_url']);
        $this->assertSame([5], $v['winning_tickets']);
        $rows = $this->verifyRows($c);
        $this->assertNotContains('FAIL', $rows);
        $this->assertSame('PASS', $rows['winning ticket is in the sealed entry list']);
        $this->assertSame('PASS', $rows['external result on the audit chain']);
        $this->assertSame('WARN', $rows['external draw']);
        $this->assertSame('PASS', $rows['random number tool sealed with the entry list']);
        $this->assertSame('PASS', $rows['random number tool on the close record']);
        $this->assertSame(self::TOOL, $v['verity']['external']['tool']);
        $this->assertSame($closed['external_seal'], $v['verity']['external']['seal']);

        // A different tool in the record (say, swapped after a disappointing pick) fails.
        $this->assertSame('FAIL', $this->verifyRows($c, function ($r) {
            $r['verity']['external']['tool'] = ['name' => 'My dice', 'url' => 'https://example.com/dice'];

            return $r;
        })['random number tool sealed with the entry list']);

        // Edited records fail.
        $this->assertSame('FAIL', $this->verifyRows($c, function ($r) {
            $r['winning_tickets'] = [6];

            return $r;
        })['external result on the audit chain']);
        $this->assertSame('FAIL', $this->verifyRows($c, function ($r) {
            $r['entries'] = array_values(array_filter($r['entries'], fn ($e) => (int) $e['ticket'] !== 3));

            return $r;
        })['entries hash']);
        $this->assertHealthy();
    }

    public function test_external_winner_can_be_forfeited_and_redrawn_from_drand(): void
    {
        $this->useFakeDrand();
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) - 7200));
        $c = $this->verity()->publish(['title' => 'Stream draw', 'max_tickets' => 100, 'closes_at' => Carbon::now()->addHour(), 'draw_method' => 'external', 'external_tool' => self::TOOL], [['name' => 'Car']]);
        for ($i = 0; $i < 10; $i++) {
            $this->verity()->addEntries($c, 'owner:'.$i, 1);
        }
        Carbon::setTestNow(Carbon::now()->addHour()->addSecond());
        $this->artisan('verity:process-due')->assertSuccessful(); // the closing time is the backstop: sealed
        $c = $c->fresh();
        $this->assertSame('closed', $c?->status);
        $ticket = (int) $this->verity()->verification($c, false)['verity']['entries_count'] > 0
            ? (int) DB::table('verity_entries')->where('competition_id', $c->id)->orderBy('id')->value('number') : 0;
        $c = $this->verity()->recordExternalResult($c, $ticket, 'https://instagram.com/wds_originals/live', 'admin:1');

        $winner = Winner::query()->where('competition_id', $c->id)->where('type', 'main')->firstOrFail();
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) - 60));
        $r = $this->verity()->redraw($winner, 'Did not respond in time', 'admin:1', 'admin:2');
        $this->assertNotNull($r);
        $this->assertSame(5000000, (int) $r->beacon_round);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(5000000) + 5));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('done', $r->fresh()?->status);

        $rows = $this->verifyRows($c->fresh());
        $this->assertNotContains('FAIL', $rows);
        $this->assertHealthy();
    }

    public function test_external_publish_rules_and_the_method_is_fixed(): void
    {
        foreach ([
            [['draw_method' => 'dice'], [['name' => 'Car']], []],
            [['draw_method' => 'external', 'external_tool' => self::TOOL], [['name' => 'Car'], ['name' => 'Bike']], []],
            [['draw_method' => 'external', 'external_tool' => self::TOOL], [], []],
            [['draw_method' => 'external', 'external_tool' => self::TOOL], [['name' => 'Car']], [['name' => '£10', 'quantity' => 2]]],
            // No tool, a tool without an https link, or a name that would make the seal ambiguous.
            [['draw_method' => 'external'], [['name' => 'Car']], []],
            [['draw_method' => 'external', 'external_tool' => ['name' => 'random.org', 'url' => 'http://www.random.org/']], [['name' => 'Car']], []],
            [['draw_method' => 'external', 'external_tool' => ['name' => 'a|b', 'url' => 'https://www.random.org/']], [['name' => 'Car']], []],
        ] as [$terms, $end, $instant]) {
            try {
                $this->verity()->publish($terms + ['title' => 'Bad', 'max_tickets' => 100, 'closes_at' => now()->addDay()], $end, $instant);
                $this->fail('published '.json_encode($terms));
            } catch (VerityException) {
            }
        }

        $c = $this->verity()->publish(['title' => 'Fixed', 'max_tickets' => 100, 'closes_at' => now()->addDay(), 'draw_method' => 'external', 'external_tool' => self::TOOL], [['name' => 'Car']]);
        if (! IntegrityGuards::supported()) {
            $this->markTestSkipped('no database guards on this driver');
        }
        $this->assertSame([], IntegrityGuards::missing());
        $this->expectException(QueryException::class);
        DB::table('verity_competitions')->where('id', $c->id)->update(['draw_method' => 'verity']);
    }

    public function test_the_random_number_tool_can_change_until_the_close_and_is_on_the_chain(): void
    {
        $c = $this->verity()->publish(['title' => 'Tool', 'max_tickets' => 100, 'closes_at' => now()->addDay(), 'draw_method' => 'external', 'external_tool' => self::TOOL], [['name' => 'Car']]);
        $this->assertEquals(self::TOOL, AuditEvent::query()->where('type', 'competition.published')->firstOrFail()->payload['external_tool']);
        foreach ([['', 'https://www.random.org/'], ['random.org', 'ftp://random.org/'], ['random.org', 'https://random.org/a b']] as [$name, $url]) {
            try {
                $this->verity()->setExternalTool($c, $name, $url);
                $this->fail("accepted {$name} / {$url}");
            } catch (VerityException) {
            }
        }
        $tool = ['name' => 'Google random number generator', 'url' => 'https://www.google.com/search?q=random+number'];
        $c = $this->verity()->setExternalTool($c, '  Google   random number generator ', $tool['url'], 'admin:1');
        $this->assertSame($tool, $c->externalTool());
        $changed = AuditEvent::query()->where('type', 'competition.external_tool')->firstOrFail()->payload;
        $this->assertEquals($tool, $changed['external_tool']);
        $this->assertSame('admin:1', $changed['changed_by']);
        $this->verity()->addEntries($c, 'owner:1', 2);
        $c = $this->verity()->close($c, self::REASON);
        $this->assertEquals($tool, AuditEvent::query()->where('type', 'competition.closed')->firstOrFail()->payload['external_tool']);

        try {
            $this->verity()->setExternalTool($this->drawnOnRound(5000000, 3), 'Dice', 'https://example.com/dice');
            $this->fail('a Verity draw took a random number tool');
        } catch (VerityException) {
        }
        if (! IntegrityGuards::supported()) {
            $this->markTestSkipped('no database guards on this driver');
        }
        $this->expectException(QueryException::class);
        DB::table('verity_competitions')->where('id', $c->id)->update(['external_tool_url' => 'https://example.com/other']);
    }

    /** docs/verity/test-vectors-external.json: the same known answers the browser and Python verifiers check. */
    public function test_external_known_answers(): void
    {
        $vec = json_decode((string) file_get_contents(__DIR__.'/../../docs/verity/test-vectors-external.json'), true);
        $this->assertCount(3, $vec['seal']);
        foreach ($vec['seal'] as $c) {
            $this->assertSame($c['seal'], DrawService::externalSeal($c['ref'], $c['entries_hash'], $c['tool_name'], $c['tool_url']));
        }
        foreach ($vec['draw_seed'] as $c) {
            $this->assertSame($c['draw_seed'], DrawService::externalDrawSeed($c['ref'], $c['entries_hash'], (int) $c['ticket']));
        }
    }
}
