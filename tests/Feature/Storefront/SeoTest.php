<?php

namespace Tests\Feature\Storefront;

class SeoTest extends StorefrontTestCase
{
    public function test_live_sites_have_robots_and_a_sitemap_of_their_competitions(): void
    {
        $this->competition();

        $this->get($this->url('/robots.txt'))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /checkout')->assertSee('Sitemap: https://northstar.rafflelabs.test/sitemap.xml');

        $xml = $this->get($this->url('/sitemap.xml'))->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://northstar.rafflelabs.test/competitions/win-a-car</loc>', $xml);
        $this->assertStringContainsString('<loc>https://northstar.rafflelabs.test/</loc>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_sites_that_are_not_live_ask_not_to_be_indexed(): void
    {
        $this->operator->update(['status' => 'onboarding']);

        $this->get($this->url('/robots.txt'))->assertOk()->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap:');
    }
}
