<?php

namespace App\Tenancy;

use App\Models\Operator;
use App\Models\OperatorDomain;

/** Works out which operator's storefront a host name belongs to. */
class HostResolver
{
    public function resolve(string $host): ?Operator
    {
        $host = strtolower(rtrim($host, '.'));
        $root = strtolower(config('platform.root_domain'));

        if (in_array($host, [config('platform.app_host'), config('platform.marketing_host'), 'www.'.$root], true)) {
            return null;
        }

        if (str_ends_with($host, '.'.$root)) {
            $slug = substr($host, 0, -strlen('.'.$root));
            if ($slug !== '' && ! str_contains($slug, '.')) {
                return Operator::where('slug', $slug)->first();
            }

            return null;
        }

        $bare = preg_replace('/^www\./', '', $host);

        return OperatorDomain::query()
            ->whereIn('host', [$host, $bare])
            ->whereNotNull('verified_at')
            ->first()?->operator;
    }
}
