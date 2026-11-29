<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Verity — verifiable prize draw engine.
 *
 * Everything in this namespace is framework-agnostic plain PHP, so it can be
 * unit tested in isolation and re-implemented byte-for-byte in other languages
 * (see resources/js/verity.js and verifiers/python, which must produce identical output).
 *
 * Spec "VERITY-1" in one paragraph:
 *   - Each competition gets a secret server seed (64 hex chars). Its SHA-256
 *     ("commitment") is published the moment the competition goes live.
 *   - Instant-win ticket numbers are derived from that seed, so the commitment
 *     also locks in the instant-win table before a single ticket is sold.
 *   - When entries close, the full entry list is hashed ("entries hash").
 *   - Public randomness nobody controls (a drand beacon round) is mixed in.
 *   - draw_seed = HMAC-SHA256(server_seed, "VERITY-1|draw|{ref}|{entries_hash}|{beacon}")
 *   - Winners are picked with rejection sampling (no modulo bias).
 *   - The seed is revealed afterwards so anyone can re-run every step.
 */
final class Verity
{
    public const SPEC = 'VERITY-1';

    /** 2^48 — we read 12 hex chars (48 bits) per sample; safe in PHP ints and JS numbers. */
    public const SAMPLE_SPACE = 281474976710656;

    public static function sha256(string $data): string
    {
        return hash('sha256', $data);
    }

    public static function hmac(#[\SensitiveParameter] string $key, string $message): string
    {
        return hash_hmac('sha256', $message, $key);
    }

    public static function newServerSeed(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function commitment(#[\SensitiveParameter] string $serverSeed): string
    {
        self::assertSeed($serverSeed);

        return self::sha256($serverSeed);
    }

    public static function assertSeed(#[\SensitiveParameter] string $seed): void
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $seed)) {
            throw new VerityException('Server seed must be 64 lowercase hex characters.');
        }
    }

    /**
     * Canonical JSON: keys sorted recursively, no escaped slashes or unicode.
     * Matches JSON.stringify on a key-sorted object in JavaScript.
     */
    public static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortKeys($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map([self::class, 'sortKeys'], $value);
            }
            ksort($value, SORT_STRING);

            return array_map([self::class, 'sortKeys'], $value);
        }
        if (is_float($value)) {
            throw new VerityException('Floats are not allowed in canonical payloads; use integers (e.g. pence).');
        }

        return $value;
    }
}
