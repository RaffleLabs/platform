<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\AuditChain;
use RaffleLabs\Verity\Engine\DrawEngine;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\InstantWinAllocator;
use RaffleLabs\Verity\Engine\Picker;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;

class VerityEngineTest extends TestCase
{
    private const SEED = '9f2c4e6a8b0d1f3e5a7c9e1b3d5f7a9c2e4b6d8f0a1c3e5b7d9f1a3c5e7b9d0f';

    private const BEACON = 'a3f1c9e2b7d4085e6c1f9a2b3d4e5f60718293a4b5c6d7e8f9012a3b4c5d6e7f8';

    private function entries(int $n): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag('ORD-'.intdiv($i, 3))];
        }

        return $out;
    }

    public function test_draw_is_deterministic(): void
    {
        $a = DrawEngine::run('COMP-1', self::SEED, $this->entries(500), self::BEACON, 3);
        $b = DrawEngine::run('COMP-1', self::SEED, array_reverse($this->entries(500)), self::BEACON, 3);
        $this->assertSame($a, array_merge($b, ['entry_count' => $a['entry_count']]));
        $this->assertCount(3, $a['winners']);
        $tickets = array_column($a['winners'], 'ticket');
        $this->assertSame($tickets, array_unique($tickets), 'winners are drawn without replacement');
    }

    public function test_any_input_change_changes_result(): void
    {
        $base = DrawEngine::run('COMP-1', self::SEED, $this->entries(500), self::BEACON);
        $extra = $this->entries(500);
        $extra[] = ['ticket' => 501, 'owner' => 'aaaaaaaaaaaa'];
        $this->assertNotSame($base['entries_hash'], DrawEngine::run('COMP-1', self::SEED, $extra, self::BEACON)['entries_hash']);
        $this->assertNotSame($base['draw_seed'], DrawEngine::run('COMP-2', self::SEED, $this->entries(500), self::BEACON)['draw_seed']);
        $this->assertNotSame($base['draw_seed'], DrawEngine::run('COMP-1', self::SEED, $this->entries(500), str_repeat('b', 64))['draw_seed']);
    }

    public function test_sampler_is_roughly_uniform(): void
    {
        $counts = array_fill(0, 7, 0);
        for ($i = 0; $i < 7000; $i++) {
            $counts[Picker::sample(self::SEED, 'u|'.$i, 7)['value']]++;
        }
        foreach ($counts as $c) {
            $this->assertGreaterThan(850, $c);
            $this->assertLessThan(1150, $c);
        }
    }

    public function test_instant_wins_are_distinct_and_in_range(): void
    {
        $table = InstantWinAllocator::allocate('COMP-1', self::SEED, 50, [
            ['prize' => 'cash-100', 'quantity' => 20],
            ['prize' => 'cash-10', 'quantity' => 30],
        ]);
        $this->assertCount(50, $table);
        $tickets = array_column($table, 'ticket');
        sort($tickets);
        $this->assertSame(range(1, 50), $tickets, 'every ticket used exactly once when prizes == tickets');
        $this->assertSame($table, InstantWinAllocator::allocate('COMP-1', self::SEED, 50, [
            ['prize' => 'cash-100', 'quantity' => 20],
            ['prize' => 'cash-10', 'quantity' => 30],
        ]));
    }

    public function test_too_many_instant_wins_rejected(): void
    {
        $this->expectException(VerityException::class);
        InstantWinAllocator::allocate('COMP-1', self::SEED, 5, [['prize' => 'x', 'quantity' => 6]]);
    }

    public function test_duplicate_tickets_rejected(): void
    {
        $this->expectException(VerityException::class);
        EntrySnapshot::hash('C', [['ticket' => 1, 'owner' => 'a'], ['ticket' => 1, 'owner' => 'b']]);
    }

    public function test_audit_chain_detects_tampering(): void
    {
        $records = [];
        $prev = AuditChain::GENESIS;
        foreach ([['competition.created', ['price' => 199]], ['order.paid', ['tickets' => [4, 9]]], ['draw.completed', ['ticket' => 9]]] as $i => [$type, $payload]) {
            $at = '2026-11-04T10:0'.$i.':00Z';
            $hash = AuditChain::hash($prev, $i + 1, $type, $payload, $at);
            $records[] = ['seq' => $i + 1, 'type' => $type, 'payload' => $payload, 'occurred_at' => $at, 'prev_hash' => $prev, 'hash' => $hash];
            $prev = $hash;
        }
        $this->assertTrue(AuditChain::verify($records)['valid']);

        $tampered = $records;
        $tampered[1]['payload']['tickets'] = [4, 10];
        $this->assertSame(2, AuditChain::verify($tampered)['broken_at']);

        $missing = [$records[0], $records[2]];
        $this->assertFalse(AuditChain::verify($missing)['valid']);
    }

    public function test_canonical_json_sorts_keys(): void
    {
        $this->assertSame('{"a":1,"b":{"x":[3,1],"y":"/é"}}', Verity::canonicalJson(['b' => ['y' => '/é', 'x' => [3, 1]], 'a' => 1]));
    }

    /** Fixed vectors shared with the JavaScript verifier (resources/js/tests/verity.test.mjs). */
    public function test_shared_vectors(): void
    {
        $vectors = json_decode(file_get_contents(__DIR__.'/../Fixtures/verity-vectors.json'), true);
        foreach ($vectors['draws'] as $v) {
            $r = Specs::run($v['spec'], $v['competition_ref'], $v['server_seed'], $v['entries'], $v['beacon'], $v['winner_count']);
            $this->assertSame($v['expected']['entries_hash'], $r['entries_hash']);
            $this->assertSame($v['expected']['draw_seed'], $r['draw_seed']);
            $this->assertSame($v['expected']['winning_tickets'], array_column($r['winners'], 'ticket'));
        }
        foreach ($vectors['instant'] as $v) {
            $t = Specs::allocate($v['spec'], $v['competition_ref'], $v['server_seed'], $v['max_tickets'], $v['prizes']);
            $this->assertSame($v['expected'], array_map(fn ($r) => [$r['ticket'], $r['prize']], $t));
        }
    }
}
