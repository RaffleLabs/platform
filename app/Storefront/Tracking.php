<?php

namespace App\Storefront;

/**
 * Analytics and ad pixels an operator can add to their storefront (Settings → Tracking). Only IDs are stored,
 * never pasted code, and each must match its service's format, so nothing else can be injected into the page.
 * The storefront loads them only after the visitor accepts cookies (PECR / UK GDPR).
 */
final class Tracking
{
    /** key => [name, pattern, example] */
    public const SERVICES = [
        'meta_pixel' => ['Meta (Facebook and Instagram) Pixel', '/^\d{10,20}$/', '1234567890123456'],
        'ga4' => ['Google Analytics 4', '/^G-[A-Z0-9]{4,14}$/', 'G-ABC123XYZ9'],
        'gtm' => ['Google Tag Manager', '/^GTM-[A-Z0-9]{4,10}$/', 'GTM-ABC1234'],
        'tiktok' => ['TikTok Pixel', '/^[A-Z0-9]{15,30}$/', 'C4ABCDEFGHIJ1234567K'],
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function clean(array $input): array
    {
        $out = [];
        foreach (self::SERVICES as $key => [, $pattern]) {
            $value = strtoupper(trim((string) ($input[$key] ?? '')));
            if ($value !== '' && preg_match($pattern, $value)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $input  @return list<string> keys that were filled in but aren't valid */
    public static function invalid(array $input): array
    {
        return array_values(array_filter(array_keys(self::SERVICES), function ($key) use ($input) {
            $value = strtoupper(trim((string) ($input[$key] ?? '')));

            return $value !== '' && ! preg_match(self::SERVICES[$key][1], $value);
        }));
    }
}
