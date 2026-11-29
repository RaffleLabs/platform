<?php

namespace App\Models\Concerns;

/**
 * For the platform's own tables (users, operators, plans...). They stay on the central database even while
 * an operator's database is the default connection (a storefront request, an operator's admin, a scheduled
 * draw). Every model in app/Models (not app/Models/Tenant) uses this.
 */
trait UsesCentralConnection
{
    public function getConnectionName(): ?string
    {
        return config('platform.central_connection');
    }
}
