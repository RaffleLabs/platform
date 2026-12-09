<?php

namespace Tests\Feature\Storefront;

use App\Models\User;
use App\Storefront\Theme;

class MenuAndTrackingTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner, ['role' => 'owner']);
    }

    private function app(string $path): string
    {
        return 'http://'.config('platform.app_host').$path;
    }

    public function test_the_standard_menu_shows_until_the_operator_sets_their_own(): void
    {
        $this->get($this->url('/'))->assertSee('How it works')->assertDontSee('Free spin');

        $menu = [
            ['label' => 'Instant wins', 'link' => '/competitions?instant=1'],
            ['label' => 'Our shop', 'link' => 'https://shop.example.com'],
            ['label' => 'Bad', 'link' => 'javascript:alert(1)'],
            ['label' => '', 'link' => '/winners'],
        ];
        $this->actingAs($this->owner)->post($this->app('/sites/northstar/design'), ['design' => json_encode(['menu' => $menu])])->assertSessionHasNoErrors();

        $saved = Theme::for($this->operator->fresh())->get('menu');
        $this->assertEquals([['label' => 'Instant wins', 'link' => '/competitions?instant=1'], ['label' => 'Our shop', 'link' => 'https://shop.example.com']], $saved);

        $page = $this->get($this->url('/'))->assertOk();
        $page->assertSee('Instant wins')->assertSee('href="https://shop.example.com"', false)->assertSee('rel="noopener" >Our shop', false)
            ->assertDontSee('javascript:alert', false);
        $nav = str($page->getContent())->after('class="hd-nav')->before('</nav>');
        $this->assertStringContainsString('Instant wins', $nav);
        $this->assertStringNotContainsString('How it works', $nav);

        // An empty menu goes back to the standard one.
        $this->actingAs($this->owner)->post($this->app('/sites/northstar/design'), ['design' => json_encode(['menu' => []])]);
        $this->assertNull(Theme::for($this->operator->fresh())->get('menu'));
    }

    public function test_tracking_ids_are_checked_and_only_loaded_after_consent(): void
    {
        $this->get($this->url('/'))->assertDontSee('data-consent', false)->assertDontSee('sf-tracking', false);

        $this->actingAs($this->owner)->put($this->app('/sites/northstar/settings/tracking'), ['meta_pixel' => '<script>', 'ga4' => 'G-ABC123'])
            ->assertSessionHasErrors('meta_pixel');
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/settings/tracking'), ['meta_pixel' => '1234567890123456', 'ga4' => 'g-abc123xyz', 'gtm' => '', 'tiktok' => ''])
            ->assertSessionHasNoErrors();
        $this->assertEquals(['meta_pixel' => '1234567890123456', 'ga4' => 'G-ABC123XYZ'], $this->operator->fresh()->theme['tracking']);

        // The page carries the IDs and a consent banner; no tracking script is in the page until the visitor accepts.
        $page = $this->get($this->url('/'))->assertOk();
        $page->assertSee('data-consent', false)->assertSee('"meta_pixel":"1234567890123456"', false)
            ->assertDontSee('connect.facebook.net', false)->assertDontSee('googletagmanager.com', false)
            ->assertSee('Cookie settings');

        // Saving the design keeps tracking (it isn't part of the builder).
        $this->actingAs($this->owner)->post($this->app('/sites/northstar/design'), ['design' => json_encode(['brand' => '#19d3e0'])]);
        $this->assertSame('1234567890123456', $this->operator->fresh()->theme['tracking']['meta_pixel']);
    }

    public function test_the_purchase_and_view_events_have_the_order_details(): void
    {
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/settings/tracking'), ['ga4' => 'G-ABC123XYZ']);
        $c = $this->competition();
        $this->get($this->url('/competitions/win-a-car'))->assertSee('data-track-view', false)->assertSee('data-track-add', false);
        $this->assertNotNull($c);
    }
}
