<?php

namespace App\Domains;

/** DNS answers for a host, so domain checks can be faked in tests. */
interface DnsLookup
{
    /** @return list<string> CNAME targets (lower case, no trailing dot) */
    public function cnames(string $host): array;

    /** @return list<string> IPv4 addresses */
    public function addresses(string $host): array;
}
