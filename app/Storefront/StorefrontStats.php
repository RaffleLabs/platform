<?php

namespace App\Storefront;

use App\Models\Tenant\Winner;
use App\Support\LocalTime;

/** Small live numbers the storefront shows, worked out once per request (scoped). Runs in the operator's database. */
final class StorefrontStats
{
    /** @var \WeakMap<object, int>|null Per request: tests send several requests through one app. */
    private ?\WeakMap $instantToday = null;

    /** Instant wins since midnight UK time. */
    public function instantWinsToday(): int
    {
        $this->instantToday ??= new \WeakMap;

        return $this->instantToday[request()] ??= Winner::where('kind', 'instant')
            ->where('won_at', '>=', now()->setTimezone(LocalTime::zone())->startOfDay()->utc())->count();
    }
}
