<?php

namespace RaffleLabs\Verity\Tests\Feature;

use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\SecurityChecks;
use RaffleLabs\Verity\Tests\TestCase;

/**
 * MySQL error 1419: with binary logging on and log_bin_trust_function_creators = 0, only a user with SUPER can
 * create triggers. The migration refuses before creating anything (MysqlTriggerBlockedTest runs that against
 * a real MySQL 8.4 in CI), and verity:check reports it.
 */
class TriggerPrivilegeTest extends TestCase
{
    public function test_the_rule(): void
    {
        $who = "verity@'%'";
        foreach ([[false, false, false], [true, true, false], [true, false, true], [true, true, true], [false, true, true]] as [$logBin, $trust, $super]) {
            $this->assertNull(IntegrityGuards::triggerBlockReason($logBin, $trust, $super, $who), json_encode([$logBin, $trust, $super]));
        }
        $why = IntegrityGuards::triggerBlockReason(true, false, false, 'verity@%');
        $this->assertNotNull($why);
        foreach (['log_bin = 1', 'log_bin_trust_function_creators = 0', 'verity@%', 'SUPER', 'error 1419',
            'SET PERSIST log_bin_trust_function_creators = 1', 'run php artisan migrate as a user with SUPER'] as $part) {
            $this->assertStringContainsString($part, $why);
        }
    }

    public function test_this_database_user_can_create_the_guards_and_verity_check_says_so(): void
    {
        if (getenv('VERITY_TEST_EXPECT_TRIGGER_BLOCK')) {
            $this->markTestSkipped('this run is the blocked case (MysqlTriggerBlockedTest)');
        }
        $this->assertNull(IntegrityGuards::triggerBlocker());
        IntegrityGuards::assertInstallable();
        $row = collect(SecurityChecks::run())->firstWhere('key', 'trigger_privilege');
        $this->assertIsArray($row);
        $this->assertTrue($row['ok']);
        $this->assertSame('warn', $row['level'], 'guards in place, so a block would only be a warning');
    }
}
