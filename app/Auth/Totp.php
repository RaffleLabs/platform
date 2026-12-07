<?php

namespace App\Auth;

use Carbon\CarbonImmutable;

/**
 * Time-based one-time codes (RFC 6238), as used by Google Authenticator, 1Password, Authy and Microsoft
 * Authenticator: 6 digits, 30-second steps, HMAC-SHA1, a 160-bit secret written in base32.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    private const DIGITS = 6;

    public function secret(): string
    {
        return $this->base32(random_bytes(20));
    }

    /** The otpauth:// address an authenticator app reads from the QR code. */
    public function uri(string $secret, string $account, string $issuer = 'RaffleLabs'): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($account);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function code(string $secret, ?int $at = null): string
    {
        return $this->codeForStep($secret, intdiv($at ?? CarbonImmutable::now()->getTimestamp(), self::PERIOD));
    }

    /**
     * The time step the code matches (one step either side allowed for clock drift), or null.
     * Callers keep the last step used so the same code cannot be used twice.
     */
    public function verify(string $secret, string $code, ?int $afterStep = null, ?int $at = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $now = intdiv($at ?? CarbonImmutable::now()->getTimestamp(), self::PERIOD);
        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($afterStep !== null && $step <= $afterStep) {
                continue;
            }
            if (hash_equals($this->codeForStep($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    private function codeForStep(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $this->unbase32($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private function unbase32(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
