<?php

namespace App\Domains;

class SystemDnsLookup implements DnsLookup
{
    public function cnames(string $host): array
    {
        $records = @dns_get_record($host, DNS_CNAME) ?: [];

        return array_values(array_map(fn ($r) => rtrim(strtolower((string) ($r['target'] ?? '')), '.'), $records));
    }

    public function addresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_A) ?: [];

        return array_values(array_map(fn ($r) => (string) ($r['ip'] ?? ''), $records));
    }
}
