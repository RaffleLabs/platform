<?php

namespace Tests\Feature;

use Tests\TestCase;

class AllowDashboardFramingTest extends TestCase
{
    public function test_only_the_site_and_the_dashboard_may_frame_a_page(): void
    {
        config(['platform.app_host' => 'app.example.test', 'platform.site_scheme' => 'https']);

        $this->get('/up')->assertHeader('Content-Security-Policy', "frame-ancestors 'self' https://app.example.test");
    }
}
