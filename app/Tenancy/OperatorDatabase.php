<?php

namespace App\Tenancy;

use App\Models\Operator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RaffleLabs\Verity\Tenancy\Tenancy;
use RuntimeException;

/**
 * Each operator's own database: creating it, migrating it and switching to it.
 *
 * While an operator is active its database is the default connection, so tenant models (app/Models/Tenant)
 * and Verity read and write there, while platform models stay on the central connection
 * (UsesCentralConnection). Calls nest: leave() restores whatever was active before.
 */
class OperatorDatabase
{
    public const CONNECTION = 'operator';

    /** @var list<array{default:string, operator:?Operator, verity:bool}> */
    private array $stack = [];

    /** The operator the 'operator' connection is configured for right now. */
    private ?int $configuredFor = null;

    public function __construct(private CurrentOperator $current) {}

    /** @return array<string, mixed> */
    public function connectionConfig(Operator $operator): array
    {
        $settings = config('platform.operator_database');

        return match ($settings['driver']) {
            'sqlite' => [
                'driver' => 'sqlite',
                'database' => $this->sqlitePath($operator),
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
                'transaction_mode' => 'IMMEDIATE', // Verity INTEGRATION §1: concurrent fulfilments wait instead of failing
            ],
            'mysql', 'mariadb' => array_merge(
                config('database.connections.'.config('platform.central_connection')),
                ['driver' => $settings['driver'], 'database' => $this->databaseName($operator)],
            ),
            default => throw new RuntimeException("Unsupported operator database driver [{$settings['driver']}]. Use sqlite, mysql or mariadb (Verity needs its triggers)."),
        };
    }

    public function databaseName(Operator $operator): string
    {
        return config('platform.operator_database.prefix').$operator->getKey();
    }

    public function sqlitePath(Operator $operator): string
    {
        return rtrim(config('platform.operator_database.path'), '/').'/'.$this->databaseName($operator).'.sqlite';
    }

    /** Create the database and run every operator migration (the platform's and Verity's). */
    public function provision(Operator $operator): void
    {
        $driver = config('platform.operator_database.driver');
        if ($driver === 'sqlite') {
            File::ensureDirectoryExists(dirname($this->sqlitePath($operator)));
            if (! file_exists($this->sqlitePath($operator))) {
                touch($this->sqlitePath($operator));
            }
        } else {
            $name = $this->databaseName($operator);
            DB::connection(config('platform.central_connection'))
                ->statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        $this->migrate($operator);

        if ($operator->database_provisioned_at === null) {
            $operator->forceFill(['database_provisioned_at' => now()])->save();
        }
    }

    public function migrate(Operator $operator, bool $fresh = false): int
    {
        return $this->run($operator, fn () => Artisan::call($fresh ? 'migrate:fresh' : 'migrate', [
            '--database' => self::CONNECTION,
            '--path' => self::migrationPaths(),
            '--realpath' => true,
            '--force' => true,
        ]));
    }

    /** @return list<string> */
    public static function migrationPaths(): array
    {
        return [database_path('migrations/operator'), base_path('vendor/rafflelabs/verity/database/migrations')];
    }

    /** Delete an operator's database. Only for tests and removing an operator that never went live. */
    public function drop(Operator $operator): void
    {
        if ($this->configuredFor === $operator->getKey()) {
            DB::purge(self::CONNECTION);
            $this->configuredFor = null;
        }
        if (config('platform.operator_database.driver') === 'sqlite') {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                File::delete($this->sqlitePath($operator).$suffix);
            }

            return;
        }
        DB::connection(config('platform.central_connection'))->statement("DROP DATABASE IF EXISTS `{$this->databaseName($operator)}`");
    }

    /**
     * Run $callback with $operator's database as the default connection.
     *
     * $withVerity false is for Verity's own tenant runner, which applies the operator's Verity settings itself.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(Operator $operator, callable $callback, bool $withVerity = true): mixed
    {
        $this->enter($operator, $withVerity);
        try {
            return $callback();
        } finally {
            $this->leave();
        }
    }

    public function enter(Operator $operator, bool $withVerity = true): void
    {
        $this->stack[] = ['default' => DB::getDefaultConnection(), 'operator' => $this->current->get(), 'verity' => $withVerity];
        $this->configure($operator);
        DB::setDefaultConnection(self::CONNECTION);
        $this->current->set($operator);
        if ($withVerity) {
            Tenancy::enter((string) $operator->getKey());
        }
    }

    public function leave(): void
    {
        $frame = array_pop($this->stack);
        if ($frame === null) {
            return;
        }
        if ($frame['verity']) {
            Tenancy::leave();
        }
        if ($frame['operator'] !== null) {
            $this->configure($frame['operator']);
        }
        DB::setDefaultConnection($frame['default']);
        $this->current->set($frame['operator']);
    }

    /** Leave every operator (end of a request or job). */
    public function leaveAll(): void
    {
        while ($this->stack !== []) {
            $this->leave();
        }
    }

    public function active(): ?Operator
    {
        return $this->stack === [] ? null : $this->current->get();
    }

    private function configure(Operator $operator): void
    {
        if ($this->configuredFor === $operator->getKey()) {
            return;
        }
        DB::purge(self::CONNECTION);
        config(['database.connections.'.self::CONNECTION => $this->connectionConfig($operator)]);
        $this->configuredFor = $operator->getKey();
    }
}
