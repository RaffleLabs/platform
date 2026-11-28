<?php

namespace RaffleLabs\Verity\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/**
 * Server seeds at rest: encrypted with VERITY_SEED_KEY (a key that lives in the environment,
 * never in the database), so a database dump or a read-only SQL login can't reveal a seed before
 * its draw. Without VERITY_SEED_KEY the app key is used (verity:check FAILs in production). Seeds
 * sealed with the app key are still read after a seed key is added; `php artisan verity:seal-seeds`
 * moves them over.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class SealedSeed implements CastsAttributes
{
    public static function encrypter(): Encrypter
    {
        $key = (string) config('verity.seed_key');
        if ($key === '') {
            return app('encrypter');
        }
        $raw = Str::startsWith($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;

        return new Encrypter($raw, (string) config('app.cipher', 'AES-256-CBC'));
    }

    public function get($model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        try {
            return self::encrypter()->decryptString((string) $value);
        } catch (DecryptException $e) {
            if (config('verity.seed_key')) {
                return app('encrypter')->decryptString((string) $value); // sealed before the seed key was set
            }
            throw $e;
        }
    }

    public function set($model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::encrypter()->encryptString((string) $value);
    }

    /** Is this stored value sealed with the current seed key? */
    public static function sealedWithCurrentKey(string $stored): bool
    {
        try {
            self::encrypter()->decryptString($stored);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
