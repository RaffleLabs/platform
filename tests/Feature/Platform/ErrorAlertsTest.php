<?php

namespace Tests\Feature\Platform;

use App\Support\ErrorAlerts;
use RuntimeException;
use Tests\TestCase;

class ErrorAlertsTest extends TestCase
{
    public function test_an_error_is_emailed_once_then_kept_quiet(): void
    {
        config(['platform.error_alert_emails' => ['alerts@rafflelabs.test'], 'platform.error_alerts_in_tests' => true, 'mail.default' => 'array']);
        $e = new RuntimeException('Draw failed to close');

        ErrorAlerts::report($e);
        ErrorAlerts::report($e);

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Draw failed to close', $sent[0]->getOriginalMessage()->getSubject());
    }

    public function test_nothing_is_sent_without_an_address(): void
    {
        config(['platform.error_alert_emails' => [], 'platform.error_alerts_in_tests' => true, 'mail.default' => 'array']);
        ErrorAlerts::report(new RuntimeException('x'));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }
}
