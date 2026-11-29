<?php

namespace RaffleLabs\Verity\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Facades\Verity;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\VerityEngine;
use RaffleLabs\Verity\VerityServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase {
        refreshDatabase as refreshInMemoryDatabaseOrTestDatabase;
    }

    /** The whole suite on MySQL instead of in-memory SQLite: VERITY_TEST_DB=mysql (with VERITY_TEST_MYSQL_*). */
    public static function onMysql(): bool
    {
        return getenv('VERITY_TEST_DB') === 'mysql';
    }

    /**
     * The MySQL connection the tests use: VERITY_TEST_MYSQL_DATABASE, _HOST, _PORT, _USER, _PASSWORD.
     *
     * @return array<string, mixed>
     */
    public static function mysqlConnection(): array
    {
        return ['driver' => 'mysql', 'host' => getenv('VERITY_TEST_MYSQL_HOST') ?: '127.0.0.1', 'port' => getenv('VERITY_TEST_MYSQL_PORT') ?: '3306',
            'database' => getenv('VERITY_TEST_MYSQL_DATABASE') ?: 'verity_test', 'username' => getenv('VERITY_TEST_MYSQL_USER') ?: 'root',
            'password' => getenv('VERITY_TEST_MYSQL_PASSWORD') ?: '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
            'strict' => true, 'engine' => null, 'timezone' => '+00:00'];
    }

    private static bool $mysqlMigrated = false;

    /**
     * In-memory SQLite: migrated fresh for every test (RefreshDatabase). MySQL: migrated once, then every test
     * starts from empty engine tables with the guards in place. (Not RefreshDatabase's wrapping transaction:
     * DROP TRIGGER, which some tests do, commits on MySQL.) TRUNCATE fires no triggers; the markers the
     * migration writes are kept.
     */
    public function refreshDatabase(): void
    {
        if (! self::onMysql()) {
            $this->refreshInMemoryDatabaseOrTestDatabase();

            return;
        }
        if (! self::$mysqlMigrated) {
            $this->artisan('migrate:fresh', ['--force' => true]);
            self::$mysqlMigrated = true;

            return;
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'verity\\_%' AND table_name <> 'verity_markers'") as $row) {
            DB::statement("TRUNCATE TABLE `{$row->t}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        if (IntegrityGuards::missing() !== []) {
            IntegrityGuards::install();
        }
    }

    /** Real quicknet rounds (BLS-valid): tests/Fixtures/drand-rounds.json. */
    public static function rounds(): array
    {
        static $r = null;

        return $r ??= array_map(fn ($x) => $x, json_decode((string) file_get_contents(__DIR__.'/Fixtures/drand-rounds.json'), true)['rounds']);
    }

    protected function getPackageProviders($app): array
    {
        return [VerityServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Verity' => Verity::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        if (self::onMysql()) {
            $app['config']->set('database.connections.testing', self::mysqlConnection());
        }
        $app['config']->set('verity.anchor_log', sys_get_temp_dir().'/verity-test-anchors-'.getmypid().'.log');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        @unlink(sys_get_temp_dir().'/verity-test-anchors-'.getmypid().'.log');
        parent::tearDown();
    }

    protected function verity(): VerityEngine
    {
        return app(VerityEngine::class);
    }

    /** Use drand, with the relays faked to serve the real rounds above (and nothing else). */
    protected function useFakeDrand(): void
    {
        config(['verity.beacon' => 'drand', 'verity.drand.relays' => ['https://relay-a.test', 'https://relay-b.test']]);
        Http::fake(function ($request) {
            if (preg_match('#/public/(\d+)$#', $request->url(), $m) && isset(self::rounds()[$m[1]])) {
                return Http::response(['round' => (int) $m[1]] + self::rounds()[$m[1]]);
            }

            return Http::response('not found', 404);
        });
    }

    /** The closing time whose planned round (close + close_delay_seconds) is exactly $round. */
    protected static function closesForRound(int $round): Carbon
    {
        return Carbon::createFromTimestampUTC(Drand::roundTime($round) - (int) config('verity.drand.close_delay_seconds'));
    }

    /**
     * Publish a drawn competition planned on $round with $n entries from $owners owners, close it, travel past
     * the round and draw it (drand faked with the real round).
     *
     * @param  array<string, mixed>  $terms
     */
    protected function drawnOnRound(int $round, int $n = 20, array $terms = [], int $prizes = 1): Competition
    {
        $this->useFakeDrand();
        $closes = self::closesForRound($round);
        Carbon::setTestNow($closes->copy()->subHour());
        $c = $this->verity()->publish($terms + ['title' => 'Round draw', 'max_tickets' => 500, 'closes_at' => $closes, 'ticket_price_pence' => 100],
            array_map(fn ($i) => ['name' => 'Prize '.$i, 'value_pence' => 1000 * $i], range(1, $prizes)));
        for ($i = 0; $i < $n; $i++) {
            $this->verity()->addEntries($c, 'owner:'.($i % 7), 1, ['host_ref' => 'order-'.$i]);
        }
        Carbon::setTestNow($closes->copy()->addSecond());
        $this->verity()->close($c);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime($round) + 2));

        return $this->verity()->draw($c);
    }
}
