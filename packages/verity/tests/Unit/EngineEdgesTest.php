<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\AuditChain;
use RaffleLabs\Verity\Engine\DrawEngine;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\InstantWinAllocator;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityTwo;
use ReflectionProperty;

/**
 * The engine's edges, found by mutation testing (Infection, the upstream mutation-testing notes):
 * each test pins down a behaviour a surviving mutant changed without any other test noticing.
 * Input checks (which check fires first, anchored patterns), defaults, types of what comes
 * back, the DRBG's reseed counter, the audit chain's exact canonical form.
 */
class EngineEdgesTest extends TestCase
{
    private const SEED = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private const BEACON = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    private static function entries(int $n): array
    {
        return array_map(fn ($i) => ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag("ORD-{$i}")], range(1, $n));
    }

    private function refused(callable $fn, string $message): void
    {
        try {
            $fn();
            $this->fail("Accepted; expected: {$message}");
        } catch (VerityException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    // ---- input checks: the seed first, anchored patterns ----

    public function test_a_bad_seed_is_refused_first_by_every_entry_point(): void
    {
        $seedMsg = 'Server seed must be 64 lowercase hex characters.';
        // A bad seed with a bad beacon and no entries: the seed is what's reported, in both specs.
        $this->refused(fn () => DrawEngine::run('R', 'nope', [], 'x'), $seedMsg);
        $this->refused(fn () => VerityTwo::run('R', 'nope', [], 'x'), $seedMsg);
        $this->refused(fn () => VerityTwo::drawSeedMaterial('R', 'nope', 'x', 'x'), $seedMsg);
        $this->refused(fn () => VerityTwo::allocate('R', 'nope', 10, []), $seedMsg);
        $this->refused(fn () => InstantWinAllocator::allocate('R', 'nope', 10, []), $seedMsg);

        // Anchored: 64 hex characters with anything before or after is not a seed.
        foreach (['z'.self::SEED, self::SEED.'z', strtoupper(self::SEED), substr(self::SEED, 1), self::SEED.'0'] as $bad) {
            $this->refused(fn () => Verity::assertSeed($bad), $seedMsg);
        }
        Verity::assertSeed(self::SEED);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', Verity::newServerSeed());
        $this->assertNotSame(Verity::newServerSeed(), Verity::newServerSeed());
    }

    public function test_beacon_and_entries_hash_patterns_are_anchored(): void
    {
        $v1 = 'Beacon randomness must be lowercase hex.';
        foreach (['Z'.str_repeat('a', 64), str_repeat('a', 64).'Z', str_repeat('a', 15), str_repeat('a', 129)] as $bad) {
            $this->refused(fn () => DrawEngine::run('R', self::SEED, self::entries(3), $bad), $v1);
        }
        DrawEngine::run('R', self::SEED, self::entries(3), str_repeat('a', 16));
        DrawEngine::run('R', self::SEED, self::entries(3), str_repeat('a', 128));

        $v2 = 'Beacon randomness must be lowercase hex (16 to 64 bytes).';
        $hash = str_repeat('b', 64);
        foreach (['ZZ'.str_repeat('a', 64), str_repeat('a', 64).'ZZ', str_repeat('a', 30), str_repeat('a', 130), str_repeat('a', 63)] as $bad) {
            $this->refused(fn () => VerityTwo::drawSeedMaterial('R', self::SEED, $bad, $hash), $v2);
        }
        $h = 'Entries hash must be 64 lowercase hex characters.';
        foreach (['z'.$hash, $hash.'z', substr($hash, 1), strtoupper($hash)] as $bad) {
            $this->refused(fn () => VerityTwo::drawSeedMaterial('R', self::SEED, self::BEACON, $bad), $h);
        }
        $this->assertSame([hex2bin(self::SEED), hex2bin(self::BEACON).hex2bin($hash), 'VERITY-2|main|R'], VerityTwo::drawSeedMaterial('R', self::SEED, self::BEACON, $hash));
    }

    public function test_empty_lists_and_winner_counts_are_refused_with_their_own_message(): void
    {
        foreach ([fn ($e, $w) => DrawEngine::run('R', self::SEED, $e, self::BEACON, $w), fn ($e, $w) => VerityTwo::run('R', self::SEED, $e, self::BEACON, $w)] as $run) {
            $this->refused(fn () => $run([], 1), 'No entries to draw from.');
            $this->refused(fn () => $run(self::entries(3), 0), 'Invalid number of winners.');
            $this->refused(fn () => $run(self::entries(3), 4), 'Invalid number of winners.');
            $this->assertCount(3, $run(self::entries(3), 3)['winners']);
        }
    }

    public function test_one_winner_by_default_and_the_spec_on_the_result(): void
    {
        $this->assertCount(1, DrawEngine::run('R', self::SEED, self::entries(5), self::BEACON)['winners']);
        $this->assertCount(1, VerityTwo::run('R', self::SEED, self::entries(5), self::BEACON)['winners']);
        $this->assertCount(1, Specs::run(null, 'R', self::SEED, self::entries(5), self::BEACON)['winners']);
        $this->assertCount(1, Specs::run('VERITY-2', 'R', self::SEED, self::entries(5), self::BEACON)['winners']);
        $this->assertSame('VERITY-1', DrawEngine::run('R', self::SEED, self::entries(5), self::BEACON)['spec']);
        $this->assertSame('VERITY-2', VerityTwo::run('R', self::SEED, self::entries(5), self::BEACON)['spec']);
        $this->refused(fn () => Specs::of('VERITY-4'), 'Unknown spec VERITY-4.');
        $this->assertSame('VERITY-1', Specs::of(null));
    }

    // ---- instant tables ----

    public function test_verity_two_tables_take_one_ticket_and_refuse_an_empty_or_overfull_range(): void
    {
        $this->assertSame([['ticket' => 1, 'prize' => 'a', 'slot' => 1]], VerityTwo::allocate('R', self::SEED, 1, [['prize' => 'a', 'quantity' => 1]]));
        $this->assertSame([], VerityTwo::allocate('R', self::SEED, 1, []));
        $msg = 'More instant-win prizes than tickets.';
        $this->refused(fn () => VerityTwo::allocate('R', self::SEED, 0, []), $msg);
        $this->refused(fn () => VerityTwo::allocate('R', self::SEED, 2, [['prize' => 'a', 'quantity' => 3]]), $msg);
        $this->refused(fn () => InstantWinAllocator::allocate('R', self::SEED, 2, [['prize' => 'a', 'quantity' => 3]]), $msg);
    }

    public function test_prize_keys_come_back_as_strings_whatever_they_were_given_as(): void
    {
        $prizes = [['prize' => 5, 'quantity' => '2'], ['prize' => 10, 'quantity' => 1]];
        foreach ([VerityTwo::allocate('R', self::SEED, 20, $prizes), InstantWinAllocator::allocate('R', self::SEED, 20, $prizes)] as $table) {
            $this->assertCount(3, $table);
            foreach ($table as $row) {
                $this->assertIsString($row['prize']);
            }
            $keys = array_column($table, 'prize');
            sort($keys, SORT_STRING);
            $this->assertSame(['10', '5', '5'], $keys);
        }
        // Owner tags too (a numeric-looking tag is still a string in the canonical list).
        $norm = EntrySnapshot::normalise([['ticket' => '2', 'owner' => 123], ['ticket' => 1, 'owner' => 'ab']]);
        $this->assertSame([['ticket' => 1, 'owner' => 'ab'], ['ticket' => 2, 'owner' => '123']], $norm);
    }

    // ---- sampling ----

    public function test_first_k_refuses_more_than_n_and_negative_k_with_its_own_message(): void
    {
        $d = new HmacDrbg(str_repeat("\x07", 32), 'n');
        $this->refused(fn () => Sampler::firstK($d, 3, 4), 'Cannot choose more values than there are.');
        $this->refused(fn () => Sampler::firstK($d, 3, -1), 'Cannot choose more values than there are.');
        $this->refused(fn () => Sampler::below($d, 0), 'Cannot sample from an empty range.');
        $this->refused(fn () => Sampler::below($d, Sampler::MAX_N + 1), 'Cannot sample from an empty range.');
    }

    public function test_below_reads_whole_bytes_for_ranges_whose_bit_count_is_a_multiple_of_eight(): void
    {
        // n - 1 has m = 8, 16 or 48 bits: exactly m/8 bytes per attempt, no shift (the leftmost m bits are all of them).
        foreach ([256 => 1, 257 => 2, 65536 => 2, 65537 => 3, Sampler::MAX_N => 6] as $n => $bytes) {
            $a = new HmacDrbg(str_repeat("\x2a", 32), 'below|'.$n);
            $b = new HmacDrbg(str_repeat("\x2a", 32), 'below|'.$n);
            $s = Sampler::below($a, $n);
            $m = strlen(decbin($n - 1));
            for ($i = 0; $i <= $s['discarded']; $i++) {
                $c = hexdec(bin2hex($b->generate($bytes))) >> (8 * $bytes - $m);
            }
            $this->assertSame($c, $s['value'], "n={$n}");
            $this->assertSame(bin2hex($b->generate(8)), bin2hex($a->generate(8)), "n={$n}: bytes read");
        }
        // m = 7 (n = 65..128): one byte, shifted by one.
        $a = new HmacDrbg(str_repeat("\x2a", 32), 'seven');
        $b = new HmacDrbg(str_repeat("\x2a", 32), 'seven');
        $s = Sampler::below($a, 100);
        for ($i = 0; $i <= $s['discarded']; $i++) {
            $c = ord($b->generate(1)) >> 1;
        }
        $this->assertSame($c, $s['value']);
        $this->assertSame(bin2hex($b->generate(8)), bin2hex($a->generate(8)));
    }

    // ---- HMAC_DRBG's reseed counter (SP 800-90A Table 2) ----

    public function test_the_reseed_counter_starts_at_one_counts_requests_and_stops_after_the_interval(): void
    {
        $counter = new ReflectionProperty(HmacDrbg::class, 'reseedCounter');
        $d = new HmacDrbg(str_repeat("\x01", 32), '');
        $this->assertSame(1, $counter->getValue($d));
        $d->generate(1);
        $d->generate(100);
        $this->assertSame(3, $counter->getValue($d));

        $counter->setValue($d, HmacDrbg::RESEED_INTERVAL);
        $d->generate(1); // request number 2^48 is still allowed
        $this->assertSame(HmacDrbg::RESEED_INTERVAL + 1, $counter->getValue($d));
        $this->refused(fn () => $d->generate(1), 'HMAC_DRBG reseed interval reached.');

        $this->refused(fn () => new HmacDrbg(str_repeat("\x01", 31), ''), 'HMAC_DRBG entropy input must be at least 256 bits.');
        $this->assertSame(65536, strlen((new HmacDrbg(str_repeat("\x01", 32), ''))->generate(HmacDrbg::MAX_REQUEST_BYTES)));
        $this->refused(fn () => (new HmacDrbg(str_repeat("\x01", 32), ''))->generate(0), 'HMAC_DRBG request must be 1 to 65536 bytes.');
    }

    // ---- canonical JSON and the audit chain ----

    public function test_canonical_json_keeps_list_order_and_sorts_keys_inside_lists(): void
    {
        $list = range(10, 0, -1); // 11 items: sorting the keys as strings ("10" before "2") would reorder them
        $this->assertSame('[10,9,8,7,6,5,4,3,2,1,0]', Verity::canonicalJson($list));
        $this->assertSame('[{"a":1,"b":2},[{"c":3,"d":4}]]', Verity::canonicalJson([['b' => 2, 'a' => 1], [['d' => 4, 'c' => 3]]]));
        $this->assertSame('{"10":"x","2":"y","a/b":"£"}', Verity::canonicalJson(['a/b' => '£', 2 => 'y', 10 => 'x']));
        $this->refused(fn () => Verity::canonicalJson(['n' => 1.5]), 'Floats are not allowed in canonical payloads; use integers (e.g. pence).');
    }

    public function test_audit_hashes_have_the_documented_canonical_form(): void
    {
        // Appendix A: SHA-256(prev_hash | seq | type | canonical_json(payload) | occurred_at), each field once, in that order.
        $prev = str_repeat('c', 64);
        $this->assertSame(
            hash('sha256', $prev.'|7|draw.completed|{"a":1,"b":[2,3]}|2026-11-06T20:00:00Z'),
            AuditChain::hash($prev, 7, 'draw.completed', ['b' => [2, 3], 'a' => 1], '2026-11-06T20:00:00Z'),
        );
        $this->assertSame(hash('sha256', AuditChain::GENESIS.'|1|t|[]|x'), AuditChain::hash(AuditChain::GENESIS, 1, 't', [], 'x'));
    }

    public function test_the_chain_verifies_rows_as_the_database_returns_them(): void
    {
        // Database drivers can hand back seq as a string: the chain still verifies, and breaks are reported as ints.
        $rows = [];
        $prev = AuditChain::GENESIS;
        foreach ([1, 2, 3] as $seq) {
            $hash = AuditChain::hash($prev, $seq, 'e', ['n' => $seq], 't'.$seq);
            $rows[] = ['seq' => (string) $seq, 'type' => 'e', 'payload' => ['n' => $seq], 'occurred_at' => 't'.$seq, 'prev_hash' => $prev, 'hash' => $hash];
            $prev = $hash;
        }
        $this->assertSame(['valid' => true, 'checked' => 3, 'broken_at' => null, 'reason' => null], AuditChain::verify($rows));

        $gap = [$rows[0], $rows[2]];
        $this->assertSame(['valid' => false, 'checked' => 1, 'broken_at' => 3, 'reason' => 'Sequence gap (a record is missing).'], AuditChain::verify($gap));
        $link = $rows;
        $link[1]['prev_hash'] = $rows[1]['hash'];
        $this->assertSame(['valid' => false, 'checked' => 1, 'broken_at' => 2, 'reason' => 'Previous-hash link does not match.'], AuditChain::verify($link));
        $edit = $rows;
        $edit[2]['payload'] = ['n' => 4];
        $this->assertSame(['valid' => false, 'checked' => 2, 'broken_at' => 3, 'reason' => 'Record contents were altered.'], AuditChain::verify($edit));
        $this->assertSame(['valid' => true, 'checked' => 0, 'broken_at' => null, 'reason' => null], AuditChain::verify([]));
    }
}
