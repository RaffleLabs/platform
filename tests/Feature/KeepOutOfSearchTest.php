<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeepOutOfSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_staging_copies_are_kept_out_of_search(): void
    {
        config(['platform.noindex' => true]);

        $this->get('http://rafflelabs.test/robots.txt')->assertOk()->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap');
        $this->get('http://rafflelabs.test/llms.txt')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('http://localhost/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_the_live_site_is_indexed_as_normal(): void
    {
        $this->get('http://rafflelabs.test/robots.txt')->assertOk()->assertSee('Allow: /')->assertHeaderMissing('X-Robots-Tag');
    }
}
