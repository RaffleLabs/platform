<?php

namespace Tests\Feature\Marketing;

use App\Http\Controllers\MarketingController;
use App\Mail\EnquiryReceived;
use App\Marketing\MarketingContent;
use App\Models\Enquiry;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * rafflelabs.co.uk relaunch: every URL that ranked before keeps its address, title phrase and H1 (SEO plan, "same URLs").
 */
class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    /** The pages indexed on the old site: path, phrase the title must keep, phrase the H1 must keep. */
    public static function existingPages(): array
    {
        return [
            'home' => ['/', 'Prize Competition & Raffle Website Development', 'raffle web design'],
            'features' => ['/features/', 'Website Features', 'prize competition needs'],
            'mini games' => ['/mini-games/', 'Instant Win Mini Games', 'instant win'],
            'pricing' => ['/pricing/', 'Website Pricing', 'Pricing'],
            'portfolio' => ['/portfolio/', 'Portfolio', 'Competition sites'],
            'payment gateway' => ['/payment-gateway/', 'Payment Gateway for Prize Competitions', 'payment gateway'],
            'licensing' => ['/licensing/', 'META RMG Licensing', 'Facebook'],
            'funding' => ['/funding/', 'Funding for Prize Competition', 'Funding'],
            'influencers' => ['/influencers/', 'Influencers', 'following'],
            'contact' => ['/contact/', 'Contact RaffleLabs', 'talk'],
            'book a demo' => ['/book-a-demo/', 'Book a Live Demo', 'platform in action'],
            'privacy' => ['/privacy-policy/', 'Privacy Policy', 'Privacy Policy'],
            'terms' => ['/terms-of-use/', 'Terms of Use', 'Terms of Use'],
            'complaints' => ['/complaints-policy/', 'Complaints Policy', 'Complaints Policy'],
        ];
    }

    #[DataProvider('existingPages')]
    public function test_existing_urls_keep_their_title_and_h1(string $path, string $title, string $h1): void
    {
        $html = $this->browse(self::BASE.$path)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<title>[^<]*'.preg_quote(e($title), '#').'#i', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>[^<]*'.preg_quote(e($h1), '#').'#iu', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://rafflelabs.test'.$path.'"', $html);
        $this->assertSame(1, substr_count($html, '<h1'), 'one H1 per page');
        $this->assertStringNotContainsString('href="#"', $html, 'no dead # links');
    }

    public function test_new_pages_are_served(): void
    {
        foreach (['/platform/', '/verity/', '/migrate/', '/compare/', '/guides/', '/portfolio/vaultnine/'] as $path) {
            $this->browse(self::BASE.$path)->assertOk();
        }
        $this->browse(self::BASE.'/portfolio/not-a-site/')->assertNotFound();
    }

    public function test_urls_without_a_trailing_slash_redirect_permanently(): void
    {
        $this->browse(self::BASE.'/pricing')->assertMovedPermanently()->assertHeader('Location', self::BASE.'/pricing/');
        $this->browse(self::BASE.'/pricing?x=1')->assertMovedPermanently()->assertHeader('Location', self::BASE.'/pricing/?x=1');
        $this->browse(self::BASE.'/robots.txt')->assertOk(); // files and the API are left alone
        $this->browse(self::BASE.'/api/pricing')->assertOk();
        $this->browse(self::BASE.'/pricing/')->assertOk();
    }

    public function test_www_redirects_to_the_bare_domain(): void
    {
        $this->browse('http://www.rafflelabs.test/pricing/')->assertMovedPermanently()->assertHeader('Location', 'https://rafflelabs.test/pricing/');
    }

    public function test_pricing_shows_the_build_packages_then_pay_monthly_with_offer_schema(): void
    {
        $html = $this->browse(self::BASE.'/pricing/')->assertOk()->getContent();

        foreach (['id="starter"', 'id="growth"', 'id="bespoke"', 'id="pay-monthly"', 'id="monthly"', 'id="diy"', 'id="we_build"', 'id="bespoke_design"', 'id="bespoke_build"', 'id="bolt-ons"'] as $anchor) {
            $this->assertStringContainsString($anchor, $html);
        }
        foreach (['£1,995', '£2,495', '£2,999', '£99 a month', '0p per order', 'Priced to your requirements', '£80', '10p per', '£1,750', '£3,999', 'Free', 'Quoted from your brief'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('"@type":"Offer"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('£0', $html);
        $this->assertLessThan(strpos($html, 'id="pay-monthly"'), strpos($html, 'id="starter"'), 'the build packages come first');
    }

    public function test_faqs_are_h3s_with_faq_schema_and_organization_schema_is_on_every_page(): void
    {
        $html = $this->browse(self::BASE.'/pricing/')->getContent();
        $schema = $this->jsonLd($html);

        $faq = collect($schema)->firstWhere('@type', 'FAQPage');
        $this->assertNotNull($faq);
        $this->assertNotEmpty($faq['mainEntity']);
        foreach ($faq['mainEntity'] as $q) {
            $this->assertStringContainsString(e($q['name']), $html);
            $this->assertStringNotContainsString('{', $q['acceptedAnswer']['text'], 'price placeholders are filled in');
        }
        $this->assertMatchesRegularExpression('#<h3[^>]*>[^<]*'.preg_quote(e($faq['mainEntity'][0]['name']), '#').'#', $html);

        $org = collect($this->jsonLd($this->browse(self::BASE.'/contact/')->getContent()))->firstWhere('@type', 'Organization');
        $this->assertSame('RaffleLabs', $org['name']);
    }

    public function test_sitemap_lists_every_page(): void
    {
        $xml = $this->get(self::BASE.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();

        foreach (array_keys(MarketingController::PAGES) as $path) {
            $this->assertStringContainsString('<loc>https://rafflelabs.test'.$path.'</loc>', $xml);
        }
        $this->assertStringContainsString('<loc>https://rafflelabs.test/portfolio/vaultnine/</loc>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_robots_welcomes_search_and_ai_crawlers_and_llms_txt_exists(): void
    {
        $this->get(self::BASE.'/robots.txt')->assertOk()
            ->assertSee('User-agent: GPTBot')->assertSee('User-agent: ClaudeBot')->assertSee('Allow: /')
            ->assertSee('Sitemap: https://rafflelabs.test/sitemap.xml')
            ->assertDontSee("Disallow: /\n", false);

        $this->get(self::BASE.'/llms.txt')->assertOk()->assertSee('RaffleLabs')->assertSee('https://rafflelabs.test/pricing/');
    }

    public function test_the_dashboard_is_kept_out_of_search(): void
    {
        $this->get('http://localhost/robots.txt')->assertOk()->assertSee("Disallow: /\n", false);
    }

    public function test_an_enquiry_is_stored_and_emailed(): void
    {
        Mail::fake();

        $this->post(self::BASE.'/enquiries', [
            'type' => 'payments', 'first_name' => 'Sam', 'email' => 'sam@example.com',
            'volume' => app(MarketingContent::class)->get('volumes')[0],
            'page' => '/payment-gateway/',
        ])->assertRedirect('/payment-gateway/#enquiry')->assertSessionHas('enquiry_sent', 'payments');

        $enquiry = Enquiry::sole();
        $this->assertSame('sam@example.com', $enquiry->email);
        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo(config('platform.enquiries_to')) && $m->enquiry->is($enquiry));
    }

    public function test_enquiries_are_validated(): void
    {
        $this->post(self::BASE.'/enquiries', ['type' => 'payments', 'first_name' => 'Sam', 'email' => 'sam@example.com'])
            ->assertSessionHasErrors(['volume' => 'Choose your monthly processing volume.']);
        $this->post(self::BASE.'/enquiries', ['type' => 'contact', 'first_name' => 'Sam', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['email', 'message']);
        $this->post(self::BASE.'/enquiries', ['type' => 'spam', 'first_name' => 'Sam', 'email' => 'sam@example.com'])
            ->assertSessionHasErrors('type');
        $this->assertSame(0, Enquiry::count());
    }

    public function test_bots_filling_the_hidden_field_are_ignored(): void
    {
        Mail::fake();

        $this->post(self::BASE.'/enquiries', ['type' => 'contact', 'first_name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Hi', 'nickname' => 'gotcha'])
            ->assertRedirect();

        $this->assertSame(0, Enquiry::count());
        Mail::assertNothingSent();
    }

    public function test_super_admins_see_and_close_enquiries(): void
    {
        $enquiry = Enquiry::create(['type' => 'demo', 'first_name' => 'Ana', 'email' => 'ana@example.com']);
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();

        $this->actingAs($admin)->get('http://localhost/admin/enquiries')->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/enquiries')->where('open', 1)->where('enquiries.data.0.email', 'ana@example.com'));

        $this->put('http://localhost/admin/enquiries/'.$enquiry->id, ['handled' => true])->assertRedirect();
        $this->assertNotNull($enquiry->fresh()->handled_at);

        $this->get('http://localhost/admin/enquiries')->assertInertia(fn ($page) => $page->where('open', 0)->where('enquiries.data', []));
    }

    public function test_operators_cannot_see_enquiries(): void
    {
        $this->actingAs(User::factory()->create())->get('http://localhost/admin/enquiries')->assertForbidden();
    }

    /**
     * A GET exactly as a browser sends it. Laravel's test client trims the trailing "/" from URLs, which would hide
     * the very thing these tests check.
     */
    private function browse(string $url): TestResponse
    {
        $response = $this->app->make(Kernel::class)->handle(Request::create($url));

        return TestResponse::fromBaseResponse($response);
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
            ->flatMap(fn ($doc) => isset($doc['@graph']) ? $doc['@graph'] : [$doc])->values()->all();
    }
}
