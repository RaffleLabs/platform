<?php

namespace Tests;

use App\Tenancy\OperatorDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RaffleLabs\Verity\Tenancy\Tenancy;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // PHP tests don't need built front-end assets
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) {
            $this->app->make(OperatorDatabase::class)->leaveAll();
            $dir = config('platform.operator_database.path');
            foreach (File::glob($dir.'/'.config('platform.operator_database.prefix').'*') as $file) {
                File::delete($file);
            }
            foreach (Concerns\WithOperators::$mysqlOperatorDatabases as $name) {
                DB::connection('operator_provisioner')->statement("DROP DATABASE IF EXISTS `{$name}`");
            }
            Concerns\WithOperators::$mysqlOperatorDatabases = [];
        }
        Tenancy::reset();
        parent::tearDown();
    }
}
