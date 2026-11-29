<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\AuditChain;
use RaffleLabs\Verity\Engine\Picker;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;

/**
 * Picker's range checks and rejection path, and the audit chain's link check
 * (mutation testing, MUT-). Pinned against the spec in each class's docblock.
 */
class PickerAndChainTest extends TestCase
{
    private const KEY = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    public function test_the_range_must_be_between_one_and_the_sample_space(): void
    {
        foreach ([0, -1, Verity::SAMPLE_SPACE + 1] as $n) {
            try {
                Picker::sample(self::KEY, 'x', $n);
                $this->fail("n = {$n} should be refused");
            } catch (VerityException $e) {
                $this->assertSame('Cannot sample from an empty range.', $e->getMessage());
            }
        }
        $this->assertSame(0, Picker::sample(self::KEY, 'x', 1)['value']);
        $whole = Picker::sample(self::KEY, 'x', Verity::SAMPLE_SPACE);
        $this->assertSame(hexdec(substr($whole['hmac'], 0, 12)), $whole['value']);
    }

    /**
     * With n just over 2^47, limit = n, so about half of all draws are rejected: the counter path
     * (c = 0, 1, 2 ...) is exercised and has to follow the spec exactly.
     */
    public function test_rejected_samples_move_on_to_the_next_counter_as_the_spec_says(): void
    {
        $n = intdiv(Verity::SAMPLE_SPACE, 2) + 1;
        $limit = intdiv(Verity::SAMPLE_SPACE, $n) * $n;
        $rejected = 0;
        for ($k = 0; $k < 40; $k++) {
            $label = "pick|{$k}";
            for ($c = 0; ; $c++) {
                $h = hash_hmac('sha256', "{$label}|{$c}", self::KEY);
                $x = hexdec(substr($h, 0, 12));
                if ($x < $limit) {
                    break;
                }
            }
            $rejected += $c;
            $this->assertSame(['value' => $x % $n, 'counter' => $c, 'hmac' => $h], Picker::sample(self::KEY, $label, $n), $label);
        }
        $this->assertGreaterThan(5, $rejected);
    }

    private function chain(int $n): array
    {
        $records = [];
        $prev = AuditChain::GENESIS;
        for ($seq = 1; $seq <= $n; $seq++) {
            $r = ['seq' => $seq, 'type' => 'test.event', 'payload' => ['n' => $seq], 'occurred_at' => '2026-11-05T20:00:0'.$seq.'Z', 'prev_hash' => $prev];
            $r['hash'] = AuditChain::hash($prev, $seq, $r['type'], $r['payload'], $r['occurred_at']);
            $records[] = $r;
            $prev = $r['hash'];
        }

        return $records;
    }

    public function test_a_record_rehashed_onto_a_different_previous_hash_breaks_the_link(): void
    {
        $this->assertTrue(AuditChain::verify($this->chain(3))['valid']);

        // Record 2 re-pointed at a made-up predecessor, with its own hash recomputed to match:
        // its contents check out, so only the link check can catch it.
        $records = $this->chain(3);
        $fake = str_repeat('ab', 32);
        $records[1]['prev_hash'] = $fake;
        $records[1]['hash'] = AuditChain::hash($fake, 2, 'test.event', ['n' => 2], $records[1]['occurred_at']);
        $records[2]['prev_hash'] = $records[1]['hash'];
        $records[2]['hash'] = AuditChain::hash($records[1]['hash'], 3, 'test.event', ['n' => 3], $records[2]['occurred_at']);

        $this->assertSame(['valid' => false, 'checked' => 1, 'broken_at' => 2, 'reason' => 'Previous-hash link does not match.'], AuditChain::verify($records));
    }
}
