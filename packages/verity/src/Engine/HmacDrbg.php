<?php

namespace RaffleLabs\Verity\Engine;

/**
 * HMAC_DRBG with SHA-256, exactly as NIST SP 800-90A Rev. 1 §10.1.2 (no prediction
 * resistance, no reseed, no additional input). VERITY-2 uses it as a deterministic,
 * standard expansion of public-after-the-draw inputs into a random stream: the same
 * inputs always give the same bytes, so anyone can re-run a draw.
 *
 * Checked against the NIST CAVP HMAC_DRBG SHA-256 known-answer vectors
 * (tests/Unit/HmacDrbgTest.php).
 */
final class HmacDrbg
{
    /** SP 800-90A Table 2: at most 2^19 bits per Generate request. */
    public const MAX_REQUEST_BYTES = 65536;

    /** SP 800-90A Table 2: reseed_interval for HMAC_DRBG is at most 2^48 requests. */
    public const RESEED_INTERVAL = 281474976710656;

    private string $key;

    private string $v;

    private int $reseedCounter;

    /** HMAC_DRBG_Instantiate_algorithm (§10.1.2.3): seed_material = entropy_input || nonce || personalization_string. */
    public function __construct(#[\SensitiveParameter] string $entropyInput, string $nonce, string $personalisation = '')
    {
        if (strlen($entropyInput) < 32) {
            throw new VerityException('HMAC_DRBG entropy input must be at least 256 bits.');
        }
        $this->key = str_repeat("\x00", 32);
        $this->v = str_repeat("\x01", 32);
        $this->update($entropyInput.$nonce.$personalisation);
        $this->reseedCounter = 1;
    }

    /** HMAC_DRBG_Generate_algorithm (§10.1.2.5), no additional input: the leftmost $bytes bytes. */
    public function generate(int $bytes): string
    {
        if ($bytes < 1 || $bytes > self::MAX_REQUEST_BYTES) {
            throw new VerityException('HMAC_DRBG request must be 1 to 65536 bytes.');
        }
        if ($this->reseedCounter > self::RESEED_INTERVAL) {
            throw new VerityException('HMAC_DRBG reseed interval reached.');
        }
        $temp = '';
        while (strlen($temp) < $bytes) {
            $this->v = hash_hmac('sha256', $this->v, $this->key, true);
            $temp .= $this->v;
        }
        $this->update('');
        $this->reseedCounter++;

        return substr($temp, 0, $bytes);
    }

    /** HMAC_DRBG_Update (§10.1.2.2). */
    private function update(string $providedData): void
    {
        $this->key = hash_hmac('sha256', $this->v."\x00".$providedData, $this->key, true);
        $this->v = hash_hmac('sha256', $this->v, $this->key, true);
        if ($providedData === '') {
            return;
        }
        $this->key = hash_hmac('sha256', $this->v."\x01".$providedData, $this->key, true);
        $this->v = hash_hmac('sha256', $this->v, $this->key, true);
    }
}
