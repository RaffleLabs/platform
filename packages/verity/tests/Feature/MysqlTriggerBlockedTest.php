<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Tests\TestCase;

/**
 * The real MySQL 1419 case, run in CI (job "MySQL 8.4 · non-root · binary logging on"): a user without SUPER,
 * binary logging on, log_bin_trust_function_creators = 0. Set VERITY_TEST_EXPECT_TRIGGER_BLOCK=1 to run it
 * (with VERITY_TEST_DB=mysql); otherwise it skips.
 */
class MysqlTriggerBlockedTest extends TestCase
{
    private static function enabled(): bool
    {
        return (bool) getenv('VERITY_TEST_EXPECT_TRIGGER_BLOCK') && self::onMysql();
    }

    /** Not migrated: the point is what the migration does. Start from an empty database. */
    public function refreshDatabase(): void
    {
        if (! self::enabled()) {
            return;
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $row) {
            DB::statement("DROP TABLE `{$row->t}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return array<int, string> */
    private function verityTables(): array
    {
        return array_column(DB::select("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'verity\\_%'"), 't');
    }

    public function test_the_migration_refuses_before_creating_anything(): void
    {
        if (! self::enabled()) {
            $this->markTestSkipped('needs MySQL with binary logging, a non-SUPER user and log_bin_trust_function_creators = 0 (CI)');
        }
        $v = (array) DB::selectOne('SELECT @@log_bin AS b, @@log_bin_trust_function_creators AS t');
        $this->assertSame([1, 0], [(int) $v['b'], (int) $v['t']], 'the server is set up as the case needs');
        $this->assertNotNull(IntegrityGuards::triggerBlocker());

        foreach ([1, 2] as $attempt) { // and again: a second attempt fails the same way, not on existing tables
            try {
                Artisan::call('migrate', ['--force' => true]);
                $this->fail("attempt {$attempt}: the migration ran");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('error 1419', $e->getMessage());
                $this->assertStringContainsString('SET PERSIST log_bin_trust_function_creators = 1', $e->getMessage());
                $this->assertStringContainsString('as a user with SUPER', $e->getMessage());
                $this->assertStringContainsString('Nothing was created or changed.', $e->getMessage());
            }
            $this->assertSame([], $this->verityTables(), "attempt {$attempt}: no verity_ tables");
        }

        // The check itself: CREATE TRIGGER really is refused for this user (so the rule matches the server).
        DB::statement('CREATE TABLE verity_probe (id INT)');
        try {
            DB::unprepared('CREATE TRIGGER verity_probe_t BEFORE INSERT ON verity_probe FOR EACH ROW SET NEW.id = NEW.id');
            $this->fail('CREATE TRIGGER was allowed');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1419', $e->getMessage());
        } finally {
            DB::statement('DROP TABLE verity_probe');
        }
    }
}
