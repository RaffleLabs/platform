<?php

namespace Tests\Concerns;

use App\Models\Operator;
use App\Tenancy\OperatorDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Operators with their own (SQLite) databases. The operator migrations run once per test run into a
 * template file, which each new operator copies, so tests stay quick. Tests\TestCase deletes the copies.
 */
trait WithOperators
{
    private static ?string $operatorTemplate = null;

    /** @var list<string> MySQL operator databases made by this test, dropped when it ends */
    public static array $mysqlOperatorDatabases = [];

    /** @param array<string, mixed> $attributes */
    protected function makeOperator(array $attributes = []): Operator
    {
        $operator = Operator::create($attributes + ['name' => 'Northstar Prizes', 'slug' => 'northstar', 'status' => 'live']);
        if (config('platform.operator_database.driver') === 'sqlite') {
            File::copy($this->operatorTemplate(), app(OperatorDatabase::class)->sqlitePath($operator));
        } else {
            // MySQL/MariaDB (OPERATOR_DB_DRIVER=mysql, to run the suite against production's database engine): a fresh
            // database per operator. Created on its own connection, as CREATE DATABASE would commit the test's transaction.
            $name = app(OperatorDatabase::class)->databaseName($operator);
            config(['database.connections.operator_provisioner' => config('database.connections.'.config('platform.central_connection'))]);
            DB::connection('operator_provisioner')->statement("DROP DATABASE IF EXISTS `{$name}`");
            DB::connection('operator_provisioner')->statement("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            app(OperatorDatabase::class)->migrate($operator);
            self::$mysqlOperatorDatabases[] = $name;
        }
        $operator->forceFill(['database_provisioned_at' => now()])->save();

        return $operator;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inOperator(Operator $operator, callable $callback): mixed
    {
        return app(OperatorDatabase::class)->run($operator, $callback);
    }

    private function operatorTemplate(): string
    {
        $path = config('platform.operator_database.path').'/_template.sqlite';
        if (self::$operatorTemplate === null || ! file_exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::delete($path);
            touch($path);
            config(['database.connections.operator_template' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);
            Artisan::call('migrate', ['--database' => 'operator_template', '--path' => OperatorDatabase::migrationPaths(), '--realpath' => true, '--force' => true]);
            DB::purge('operator_template');
            self::$operatorTemplate = $path;
        }

        return $path;
    }
}
