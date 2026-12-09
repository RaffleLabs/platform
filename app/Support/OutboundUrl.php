<?php

namespace App\Support;

/**
 * Addresses the platform sends requests to on someone else's say-so (an operator's webhook, a browser's push
 * endpoint). Without these checks, a webhook pointed at https://169.254.169.254/ or https://localhost/ would make
 * our server call its own private network for them.
 */
class OutboundUrl
{
    /** The browsers' push services. A push subscription's endpoint must be one of them. */
    public const PUSH_HOSTS = [
        'fcm.googleapis.com',                   // Chrome, Edge (Chromium), Samsung, Opera
        'updates.push.services.mozilla.com',    // Firefox
        'push.services.mozilla.com',
        'web.push.apple.com',                   // Safari, iPhone home-screen apps
        'notify.windows.com',                   // older Edge (*.notify.windows.com)
        'push.apple.com',
    ];

    public static function isPushEndpoint(string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::PUSH_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An https address whose host is (or resolves only to) public internet addresses. A host that doesn't
     * resolve yet is allowed when saving (its DNS may still be on its way); sending re-checks it.
     */
    public static function isPublic(string $url, bool $mustResolve = false): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user'])) {
            return false;
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            return false;
        }
        $ips = self::resolve($host);
        if ($ips === []) {
            return ! $mustResolve && filter_var($host, FILTER_VALIDATE_IP) === false;
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /** The first public address the host resolves to, to connect to exactly that one (no second lookup). */
    public static function pinnedIp(string $url): ?string
    {
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        $ips = self::resolve($host);

        return $ips !== [] && collect($ips)->every(fn ($ip) => self::isPublicIp($ip)) ? $ips[0] : null;
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! str_starts_with($ip, '100.64.') // carrier-grade NAT
            && ! in_array($ip, ['0.0.0.0', '::'], true);
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $ips = [];
        foreach ([DNS_A, DNS_AAAA] as $type) {
            foreach (@dns_get_record($host, $type) ?: [] as $record) {
                if (isset($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
