<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/** Trusts the edge server(s) listed in config platform.trusted_proxies (read per request, so config caching works). */
class TrustEdgeProxies extends TrustProxies
{
    protected function proxies()
    {
        $list = config('platform.trusted_proxies', []);

        return $list === [] ? null : $list;
    }
}
