<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\VerityException;

/**
 * HMAC_DRBG against every NIST CAVP SHA-256 known-answer vector with no prediction
 * resistance and no additional input (the "no reseed" set: instantiate, generate and
 * discard, generate and compare). Fixture: tests/Fixtures/cavp-hmac-drbg-sha256.json.
 */
class HmacDrbgTest extends TestCase
{
    private static function vectors(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/cavp-hmac-drbg-sha256.json'), true);
    }

    public function test_every_nist_cavp_sha256_vector_matches(): void
    {
        $doc = self::vectors();
        $this->assertCount(120, $doc['cases']);
        $withPersonalisation = 0;
        foreach ($doc['cases'] as $c) {
            $drbg = new HmacDrbg(hex2bin($c['entropy_input']), hex2bin($c['nonce']), hex2bin($c['personalization_string']));
            $bytes = intdiv($c['returned_bits_len'], 8);
            $drbg->generate($bytes);
            $this->assertSame($c['returned_bits'], bin2hex($drbg->generate($bytes)), "CAVP COUNT {$c['count']}");
            $withPersonalisation += $c['personalization_string'] !== '' ? 1 : 0;
        }
        $this->assertSame(60, $withPersonalisation, 'both halves of the set: with and without a personalization string');
    }

    public function test_a_request_is_the_leftmost_bytes_of_one_generate_call(): void
    {
        $c = self::vectors()['cases'][0];
        $a = new HmacDrbg(hex2bin($c['entropy_input']), hex2bin($c['nonce']));
        $b = new HmacDrbg(hex2bin($c['entropy_input']), hex2bin($c['nonce']));
        // One 128-byte request is not two 64-byte requests: each Generate ends with an Update.
        $this->assertSame(substr($a->generate(128), 0, 5), $b->generate(5));
        $this->assertNotSame($a->generate(64), $b->generate(64));
    }

    public function test_limits(): void
    {
        $drbg = new HmacDrbg(str_repeat("\x07", 32), '');
        $this->assertSame(65536, strlen($drbg->generate(65536)));
        foreach ([0, 65537] as $n) {
            try {
                $drbg->generate($n);
                $this->fail("{$n} bytes accepted");
            } catch (VerityException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(VerityException::class);
        new HmacDrbg(str_repeat("\x07", 31), '');
    }
}
