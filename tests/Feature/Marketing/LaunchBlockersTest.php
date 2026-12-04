<?php

namespace Tests\Feature\Marketing;

use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Stage 1 of the SEO plan: measurement hooks, old-URL redirects, old anchors and the launch check. */
class LaunchBlockersTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_search_console_verification_tag_comes_from_config(): void
    {
        $this->assertStringNotContainsString('google-site-verification', $this->browse('/')->getContent());

        config(['platform.google_site_verification' => 'abc123_TOKEN']);
        $this->assertStringContainsString('<meta name="google-site-verification" content="abc123_TOKEN">', $this->browse('/pricing/')->getContent());
    }

    public function test_with_no_analytics_provider_nothing_loads_and_the_policy_says_so(): void
    {
        $html = $this->browse('/')->getContent();
        $this->assertStringNotContainsString('rlAnalytics', $html);
        $this->assertStringNotContainsString('data-cookie-panel', $html);
        $this->assertStringContainsString('<a href="/privacy-policy/#cookies" >Cookie settings</a>', $html);
        $this->browse('/privacy-policy/')->assertSee('We don’t use advertising or analytics cookies', false);

        config(['platform.analytics.provider' => 'plausible']); // a provider but no domain is still off
        $this->assertStringNotContainsString('rlAnalytics', $this->browse('/')->getContent());
    }

    public function test_plausible_loads_behind_cookie_settings_and_the_policy_describes_it(): void
    {
        config(['platform.analytics.provider' => 'plausible', 'platform.analytics.plausible_domain' => 'rafflelabs.co.uk']);

        $html = $this->browse('/')->getContent();
        $this->assertStringContainsString('window.rlAnalytics={"provider":"plausible","consent":"optin","domain":"rafflelabs.co.uk","script":"https://plausible.io/js/script.js"}', $html);
        $this->assertStringContainsString('data-cookie-panel', $html);
        $this->assertMatchesRegularExpression('#href="/privacy-policy/\#cookies"\s+data-cookie-settings\s*>Cookie settings#', $html);
        $this->assertStringContainsString('Allow statistics', $html);
        $this->browse('/privacy-policy/')->assertSee('We use Plausible Analytics', false)->assertSee('only collected if you choose “Allow statistics”', false);

        config(['platform.analytics.consent' => 'optout']);
        $this->assertStringContainsString('Turn off statistics', $this->browse('/')->getContent());
        $this->browse('/privacy-policy/')->assertSee('unless you switch them off', false);

        // Never on storefronts or the dashboard: the hook is only in the marketing layout.
        $this->assertStringNotContainsString('rlAnalytics', file_get_contents(resource_path('views/components/sf/layout.blade.php')));
    }

    public function test_a_sent_enquiry_is_marked_on_the_page_it_returns_to(): void
    {
        Mail::fake();
        $this->post(self::BASE.'/enquiries/', ['type' => 'contact', 'page' => '/contact/', 'first_name' => 'Sam', 'email' => 'sam@example.com', 'phone' => '07000000000', 'message' => 'Hello there'])
            ->assertRedirect(self::BASE.'/contact/#message')->assertSessionHas('enquiry_sent', 'contact');

        // The page it lands on carries the type for the "Enquiry sent: …" event (the flash only lasts that one page).
        // (The demo page now books a time; its fallback enquiry form shares the same layout, so 'demo' is checked on /contact/.)
        foreach (['demo' => 'contact', 'contact' => 'contact', 'payments' => 'payment-gateway', 'licensing' => 'licensing', 'funding' => 'funding'] as $type => $view) {
            session()->put('enquiry_sent', $type);
            $this->assertStringContainsString('data-enquiry-sent="'.$type.'"', view('marketing.'.$view, ['path' => "/{$view}/"])->render());
        }
        session()->forget('enquiry_sent');
        $this->assertStringNotContainsString('data-enquiry-sent', view('marketing.contact', ['path' => '/contact/'])->render());
    }

    public function test_old_urls_redirect_in_one_hop(): void
    {
        $this->browse('/migrate-from-rafflex/')->assertStatus(301)->assertHeader('Location', self::BASE.'/migrate/rafflex/');
        foreach (['scratch', 'slots', 'plinko', 'wheel'] as $game) {
            $this->browse("/videos/mini-games/{$game}.mp4")->assertStatus(301)->assertHeader('Location', self::BASE.'/mini-games/');
        }
        $this->browse('/videos/mini-games/other.mp4')->assertNotFound();
        // /lets-talk/ ranks on the old site, so it keeps its own page and its wording.
        $this->browse('/lets-talk/')->assertOk()->assertSee('Let’s talk about your competition business');
        $this->assertStringContainsString('/lets-talk/', $this->get(self::BASE.'/sitemap.xml')->getContent());
        $this->browse('/migrate/rafflex/')->assertOk();
    }

    public function test_old_anchor_ids_still_land_on_a_section(): void
    {
        $pricing = $this->browse('/pricing/')->getContent();
        foreach (['starter', 'growth', 'bespoke', 'monthly', 'we_build', 'bespoke_design', 'bolt-ons'] as $id) {
            $this->assertSame(1, substr_count($pricing, 'id="'.$id.'"'), "#{$id} appears once on /pricing/");
        }
        $this->assertSame(1, substr_count($this->browse('/influencers/')->getContent(), 'id="case-study"'));
    }

    public function test_launch_check_fails_in_production_with_the_wrong_host_or_noindex(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('platform:launch-check')->expectsOutputToContain('not rafflelabs.co.uk')->assertExitCode(1);

        config(['platform.live_marketing_host' => 'rafflelabs.test', 'platform.noindex' => true]);
        $this->artisan('platform:launch-check')->expectsOutputToContain('PLATFORM_NOINDEX is on')->assertExitCode(1);

        config(['platform.noindex' => false]);
        $this->artisan('platform:launch-check')
            ->expectsOutputToContain('Home canonical is https://rafflelabs.test/')
            ->expectsOutputToContain('Every sitemap URL is on https://rafflelabs.test')
            ->expectsOutputToContain('robots.txt points to https://rafflelabs.test/sitemap.xml')
            ->expectsOutputToContain('Launch check passed.')
            ->assertExitCode(0);
    }

    public function test_launch_check_only_warns_outside_production(): void
    {
        $this->artisan('platform:launch-check')->expectsOutputToContain('Not production')->assertExitCode(0);
    }

    private function browse(string $path): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create(self::BASE.$path)));
    }
}
