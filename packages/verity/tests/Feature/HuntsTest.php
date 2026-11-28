<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\Hunt;
use RaffleLabs\Verity\Models\HuntPick;
use RaffleLabs\Verity\Support\HuntMap;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;
use RaffleLabs\Verity\Verifier\RecordVerifier;

/** Spec §18: a hunt board sealed before any ticket, revealed one pick at a time, then all at once when it ends. */
class HuntsTest extends TestCase
{
    private const SYMBOLS = 6;

    /** @return list<array{name:string, value_pence:int}> */
    private function prizes(): array
    {
        return [['name' => '£50 Cash', 'value_pence' => 5000], ['name' => '£20 Cash', 'value_pence' => 2000], ['name' => '£10 Credit', 'value_pence' => 1000, 'meta' => ['type' => 'credit']],
            ['name' => '£5 Credit', 'value_pence' => 500], ['name' => '£3 Credit', 'value_pence' => 300], ['name' => '£2 Credit', 'value_pence' => 200]];
    }

    private function game(int $max = 40): Competition
    {
        return $this->verity()->publish(['title' => 'Bauble Hunt', 'max_tickets' => $max, 'ticket_price_pence' => 20, 'closes_at' => now()->addDay()],
            [['name' => '£100 Cash', 'value_pence' => 10000]],
            [['name' => 'Mystery Bauble', 'quantity' => self::SYMBOLS, 'value_pence' => 0], ['name' => '£1 Cash', 'quantity' => 4, 'value_pence' => 100]]);
    }

    /** Sell every ticket, play them all, and return the symbol-winning ticket numbers. @return list<int> */
    private function sellAndPlay(Competition $c, int $max = 40): array
    {
        $this->verity()->addEntries($c, 'owner:1', $max / 2);
        $this->verity()->addEntries($c, 'owner:2', $max / 2);
        foreach (Entry::query()->where('competition_id', $c->id)->whereNotNull('instant_ticket_id')->get() as $e) {
            $this->verity()->play($e);
        }

        return DB::table('verity_entries as e')->join('verity_instant_tickets as t', 't.id', '=', 'e.instant_ticket_id')
            ->join('verity_instant_prizes as p', 'p.id', '=', 't.instant_prize_id')->where('e.competition_id', $c->id)
            ->where('p.name', 'Mystery Bauble')->orderBy('e.number')->pluck('e.number')->map(fn ($n) => (int) $n)->all();
    }

    public function test_a_pick_reveals_only_its_prize_and_the_map_is_revealed_after_the_close(): void
    {
        $c = $this->game();
        $hunt = $this->verity()->createHunt($c, 'Mystery Bauble', $this->prizes(), 'admin:1');
        $this->assertSame(self::SYMBOLS, $hunt->size);
        $this->assertSame(HuntMap::commitment($hunt->hunt_seed), $hunt->commitment);
        $this->assertArrayNotHasKey('hunt_seed', $hunt->toArray(), 'the seed is never serialised');
        $this->assertNotSame($hunt->hunt_seed, $hunt->getRawOriginal('hunt_seed'), 'sealed at rest');

        $live = $this->verity()->verification($c);
        $this->assertSame($hunt->commitment, $live['hunt']['commitment']);
        $this->assertNull($live['hunt']['seed']);
        $this->assertNull($live['hunt']['map']);

        $symbols = $this->sellAndPlay($c);
        $this->assertCount(self::SYMBOLS, $symbols);
        $map = HuntMap::map($hunt->hunt_seed, $c->ref, self::SYMBOLS);
        $this->assertEqualsCanonicalizing(range(1, self::SYMBOLS), $map, 'every prize behind exactly one number');

        $won = $this->verity()->pickHuntNumber($c, 3, $symbols[0], 'claim:1', 'admin:1');
        $this->assertSame($map[2], $won['prize']);
        $this->assertSame($this->prizes()[$map[2] - 1]['name'], $won['name']);
        $this->assertSame(Entry::query()->where('competition_id', $c->id)->where('number', $symbols[0])->firstOrFail()->group->owner_ref, $won['owner_ref']);
        $event = AuditEvent::query()->where('type', 'hunt.picked')->firstOrFail()->payload;
        $this->assertSame([3, $symbols[0], $map[2]], [$event['number'], $event['ticket'], $event['prize']]);

        foreach ([
            fn () => $this->verity()->pickHuntNumber($c, 3, $symbols[1]),           // number taken
            fn () => $this->verity()->pickHuntNumber($c, 4, $symbols[0]),           // ticket already picked
            fn () => $this->verity()->pickHuntNumber($c, 0, $symbols[1]),           // off the board
            fn () => $this->verity()->pickHuntNumber($c, self::SYMBOLS + 1, $symbols[1]),
            fn () => $this->verity()->pickHuntNumber($c, 4, $this->nonSymbolTicket($c, $symbols)), // not a symbol win
            fn () => $this->verity()->revealHunt($c),                               // still on sale
        ] as $i => $f) {
            try {
                $f();
                $this->fail("refusal {$i} accepted");
            } catch (VerityException) {
                $this->assertTrue(true);
            }
        }

        $drawn = $this->verity()->draw($this->verity()->close($c, 'Sold out: closing for the hunt test'));
        // Picks carry on after the close and the draw, until the hunt is revealed.
        $this->verity()->pickHuntNumber($c, 1, $symbols[1]);
        $doc = $this->verity()->verification($drawn);
        $this->assertNull($doc['hunt']['map'], 'still secret after the draw: claims are still open');
        $rows = RecordVerifier::verify($doc, false);
        $this->assertFalse(RecordVerifier::failed($rows), $this->rows($rows));
        $this->assertContains('hunt map', array_column(array_filter($rows, fn ($r) => $r[0] === 'PENDING'), 1));

        $this->verity()->revealHunt($c);
        $this->assertSame(0, $this->verity()->revealHunt($c)->picks()->where('number', 99)->count(), 'a second reveal changes nothing');
        try {
            $this->verity()->pickHuntNumber($c, 2, $symbols[2]);
            $this->fail('picked after the reveal');
        } catch (VerityException) {
            $this->assertTrue(true);
        }
        $doc = $this->verity()->verification($c);
        $this->assertSame($map, $doc['hunt']['map']);
        $this->assertCount(2, $doc['hunt']['picks']);
        $rows = RecordVerifier::verify($doc, false);
        $this->assertFalse(RecordVerifier::failed($rows), $this->rows($rows));
        $this->assertContains('hunt map re-derived from the seed', array_column($rows, 1));
        $this->assertTrue(collect(Invariants::run(['hunts']))->every('ok'));

        foreach ([
            fn (&$d) => $d['hunt']['picks'][0]['prize'] = $d['hunt']['picks'][0]['prize'] % self::SYMBOLS + 1,
            fn (&$d) => $d['hunt']['seed'] = str_repeat('a', 64),
            fn (&$d) => [$d['hunt']['map'][0], $d['hunt']['map'][1]] = [$d['hunt']['map'][1], $d['hunt']['map'][0]],
            fn (&$d) => $d['hunt']['prizes'][0]['value_pence'] = 99999,
            fn (&$d) => $d['hunt']['picks'][0]['ticket'] = $this->nonSymbolTicket($c, $symbols),
            fn (&$d) => array_pop($d['hunt']['picks']),
            fn (&$d) => $d['hunt'] = null,
        ] as $i => $tamper) {
            $t = $doc;
            $tamper($t);
            $this->assertTrue(RecordVerifier::failed(RecordVerifier::verify($t, false)), "tamper {$i}: ".$this->rows(RecordVerifier::verify($t, false)));
        }
    }

    public function test_a_hunt_is_sealed_before_any_ticket_and_must_match_the_symbols(): void
    {
        $c = $this->game();
        foreach ([
            fn () => $this->verity()->createHunt($c, 'Mystery Bauble', array_slice($this->prizes(), 0, 5)), // one short
            fn () => $this->verity()->createHunt($c, 'Nothing Like It', $this->prizes()),
            fn () => $this->verity()->createHunt($c, 'Mystery Bauble', [['name' => '', 'value_pence' => 1]] + $this->prizes()),
        ] as $i => $f) {
            try {
                $f();
                $this->fail("refusal {$i} accepted");
            } catch (VerityException) {
                $this->assertTrue(true);
            }
        }
        $this->verity()->addEntries($c, 'owner:1', 1);
        try {
            $this->verity()->createHunt($c, 'Mystery Bauble', $this->prizes());
            $this->fail('a hunt after a ticket');
        } catch (VerityException $e) {
            $this->assertStringContainsString('before any ticket', $e->getMessage());
        }

        // A draft gets one, once.
        $d = $this->verity()->publish(['title' => 'Draft hunt', 'max_tickets' => 40, 'closes_at' => now()->addDay()], [], [['name' => 'Mystery Bauble', 'quantity' => 6]], false);
        $this->verity()->createHunt($d, 'Mystery Bauble', $this->prizes());
        $this->expectException(VerityException::class);
        $this->verity()->createHunt($d, 'Mystery Bauble', $this->prizes());
    }

    public function test_the_guards_let_nothing_else_in(): void
    {
        $c = $this->game();
        $hunt = $this->verity()->createHunt($c, 'Mystery Bauble', $this->prizes());
        $symbols = $this->sellAndPlay($c);
        $this->verity()->pickHuntNumber($c, 2, $symbols[0]);
        $pick = HuntPick::query()->firstOrFail();
        $entry = Entry::query()->where('competition_id', $c->id)->where('number', $this->nonSymbolTicket($c, $symbols))->firstOrFail();
        $row = fn (array $over) => array_merge(['hunt_id' => $hunt->id, 'competition_id' => $c->id, 'number' => 5, 'ticket_number' => $symbols[1],
            'entry_id' => Entry::query()->where('competition_id', $c->id)->where('number', $symbols[1])->value('id'), 'prize' => 1, 'picked_at' => now(), 'created_at' => now(), 'updated_at' => now()], $over);

        foreach ([
            'change the prize list' => fn () => DB::table('verity_hunts')->where('id', $hunt->id)->update(['prizes' => '[]']),
            'change the commitment' => fn () => DB::table('verity_hunts')->where('id', $hunt->id)->update(['commitment' => str_repeat('0', 64)]),
            'reveal on sale' => fn () => DB::table('verity_hunts')->where('id', $hunt->id)->update(['revealed_seed' => $hunt->hunt_seed, 'revealed_at' => now()]),
            'delete the hunt' => fn () => DB::table('verity_hunts')->where('id', $hunt->id)->delete(),
            'change a pick' => fn () => DB::table('verity_hunt_picks')->where('id', $pick->id)->update(['prize' => $pick->prize % self::SYMBOLS + 1]),
            'delete a pick' => fn () => DB::table('verity_hunt_picks')->where('id', $pick->id)->delete(),
            'pick with a ticket that won no symbol' => fn () => DB::table('verity_hunt_picks')->insert($row(['ticket_number' => $entry->number, 'entry_id' => $entry->id])),
            'pick off the board' => fn () => DB::table('verity_hunt_picks')->insert($row(['number' => self::SYMBOLS + 1])),
            'a hunt row after a ticket is sold' => function () use ($hunt) {
                $other = $this->game();
                $this->verity()->addEntries($other, 'owner:9', 1);
                DB::table('verity_hunts')->insert(['competition_id' => $other->id, 'symbol_key' => $hunt->symbol_key, 'symbol_name' => 'Mystery Bauble', 'size' => 6,
                    'prizes' => '[]', 'prizes_hash' => str_repeat('0', 64), 'hunt_seed' => 'x', 'commitment' => str_repeat('0', 64), 'committed_at' => now()]);
            },
        ] as $what => $f) {
            try {
                $f();
                $this->fail("{$what}: accepted");
            } catch (QueryException|VerityException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(1, HuntPick::query()->count());
        $this->assertSame($hunt->commitment, Hunt::query()->findOrFail($hunt->id)->commitment);
    }

    /** @param list<int> $symbols */
    private function nonSymbolTicket(Competition $c, array $symbols): int
    {
        return (int) Entry::query()->where('competition_id', $c->id)->whereNotIn('number', $symbols)->orderBy('number')->value('number');
    }

    /** @param array<int, array<int, string>> $rows */
    private function rows(array $rows): string
    {
        return implode("\n", array_map(fn ($r) => implode(' | ', $r), $rows));
    }
}
