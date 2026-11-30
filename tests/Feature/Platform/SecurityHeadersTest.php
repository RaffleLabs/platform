<?php

namespace Tests\Feature\Platform;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_storefront_and_dashboard_send_hardening_headers(): void
    {
        $operator = $this->makeOperator();
        $app = 'http://'.config('platform.app_host');

        foreach ([$operator->url('/'), $app.'/login'] as $url) {
            $res = $this->get($url);
            $res->assertHeader('X-Content-Type-Options', 'nosniff');
            $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString('camera=()', (string) $res->headers->get('Permissions-Policy'));
            $res->assertHeaderMissing('X-Powered-By');
        }
    }

    public function test_hsts_only_over_https(): void
    {
        $this->get('https://'.config('platform.app_host').'/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
