<?php

namespace App\Tenancy;

use Illuminate\Database\Migrations\Migrator;

/**
 * Verity registers its migrations with the app, but its tables belong in each operator's database, never the
 * central one. A plain `php artisan migrate` (the central database) skips them; operator databases are
 * migrated with explicit paths by OperatorDatabase::migrate().
 */
class CentralMigrator extends Migrator
{
    public function paths()
    {
        $verity = realpath(base_path('vendor/rafflelabs/verity/database/migrations')) ?: 'vendor/rafflelabs/verity/database/migrations';

        return array_values(array_filter(parent::paths(), fn (string $path) => (realpath($path) ?: $path) !== $verity));
    }
}
