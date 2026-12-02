<?php

namespace App\Marketing;

/** Reads the manifest written by `php artisan marketing:images` (public/images/m/manifest.json). */
final class MarketingImages
{
    /** @var array<string, array{width: int, height: int, widths: list<int>, formats: list<string>}>|null */
    private static ?array $manifest = null;

    /** @return array{width: int, height: int, widths: list<int>, formats: list<string>}|null */
    public static function get(string $name): ?array
    {
        if (self::$manifest === null) {
            $file = public_path('images/m/manifest.json');
            self::$manifest = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return self::$manifest[$name] ?? null;
    }

    public static function forget(): void
    {
        self::$manifest = null;
    }
}
