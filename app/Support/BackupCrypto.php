<?php

namespace App\Support;

use RuntimeException;

/**
 * Encrypts backup files with BACKUP_KEY (libsodium secretstream, XChaCha20-Poly1305), in 1 MB chunks so a big
 * database never has to fit in memory. Anyone holding a backup file but not the key learns nothing from it, and a
 * changed or cut-short file fails to decrypt rather than restoring silently broken data.
 */
final class BackupCrypto
{
    private const MAGIC = "RLBK1\n";

    private const CHUNK = 1 << 20;

    public static function key(): ?string
    {
        $raw = (string) config('backups.key');
        if ($raw === '') {
            return null;
        }
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY must be 32 bytes, base64-encoded (run `php artisan backups:key`).');
        }

        return $key;
    }

    public static function newKey(): string
    {
        return 'base64:'.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public static function encryptFile(string $from, string $to, string $key): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($out, self::MAGIC.$header);
        $chunk = (string) fread($in, self::CHUNK);
        do {
            $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
            $tag = $next === '' && feof($in) ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
            $chunk = $next;
        } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        fclose($in);
        fclose($out);
    }

    public static function decryptFile(string $from, string $to, string $key): void
    {
        $in = fopen($from, 'rb');
        if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('This is not a RaffleLabs backup file.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
        $out = fopen($to, 'wb');
        $size = self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
        $finished = false;
        while (! feof($in)) {
            $block = (string) fread($in, $size);
            if ($block === '') {
                break;
            }
            $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block);
            if ($result === false) {
                fclose($out);
                @unlink($to);
                throw new RuntimeException('The backup could not be decrypted: wrong key, or the file has been changed.');
            }
            [$plain, $tag] = $result;
            fwrite($out, $plain);
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                $finished = true;
                break;
            }
        }
        fclose($in);
        fclose($out);
        if (! $finished) {
            @unlink($to);
            throw new RuntimeException('The backup file is cut short.');
        }
    }
}
