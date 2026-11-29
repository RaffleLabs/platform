<?php

namespace App\Domains;

use App\Models\OperatorDomain;

/**
 * An operator's own domain works once its DNS points at RaffleLabs: a CNAME to the sites host (www and
 * other subdomains) or an A record to one of the platform's IP addresses (the bare domain).
 */
class DomainVerifier
{
    /** Suffixes under which a name is still the bare domain (example.co.uk). */
    private const SECOND_LEVEL = ['co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'ac.uk', 'com.au', 'co.nz', 'co.za'];

    public function __construct(private DnsLookup $dns) {}

    /** Checks the domain and records the result. Returns null when it's set up, or what's wrong. */
    public function check(OperatorDomain $domain): ?string
    {
        $target = strtolower((string) config('platform.domains.cname_target'));
        $ips = (array) config('platform.domains.ips');

        $cnames = $this->dns->cnames($domain->host);
        $addresses = $this->dns->addresses($domain->host);
        $ok = in_array($target, $cnames, true) || array_intersect($ips, $addresses) !== [];

        $error = $ok ? null : match (true) {
            $cnames === [] && $addresses === [] => 'We can’t find any DNS records for this domain yet. Changes can take up to 24 hours to show.',
            default => 'This domain doesn’t point at RaffleLabs yet. Check the records below.',
        };
        $domain->forceFill([
            'last_checked_at' => now(),
            'check_error' => $error,
            'verified_at' => $ok ? ($domain->verified_at ?? now()) : null,
        ])->save();

        return $error;
    }

    /** What to set at the domain's DNS provider. @return list<array{type:string, name:string, value:string}> */
    public static function records(string $host): array
    {
        $labels = explode('.', $host);
        $registrable = in_array(implode('.', array_slice($labels, -2)), self::SECOND_LEVEL, true) ? 3 : 2;
        if (count($labels) <= $registrable) {
            return array_map(fn ($ip) => ['type' => 'A', 'name' => '@', 'value' => $ip], (array) config('platform.domains.ips'));
        }

        return [['type' => 'CNAME', 'name' => implode('.', array_slice($labels, 0, count($labels) - $registrable)), 'value' => (string) config('platform.domains.cname_target')]];
    }
}
