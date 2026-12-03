<?php

namespace Tests\Feature\Marketing;

use App\Http\Controllers\MarketingController;
use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The migration hub, provider pages, comparison, guides and mega menu: built to rank, and every link works. */
class SeoPagesTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    /** @return list<string> */
    private function newPages(): array
    {
        $content = app(MarketingContent::class);

        return array_merge(
            ['/migrate/', '/compare/', '/guides/'],
            array_map(fn ($s) => "/migrate/{$s}/", array_keys($content->migrations('providers'))),
            array_map(fn ($s) => "/guides/{$s}/", array_keys($content->guides())),
        );
    }

    public function test_every_new_page_has_a_unique_title_description_and_one_h1(): void
    {
        $titles = $descriptions = [];
        foreach ($this->newPages() as $path) {
            $html = $this->browse(self::BASE.$path)->assertOk()->getContent();
            preg_match('#<title>(.*?)</title>#', $html, $t);
            preg_match('#<meta name="description" content="([^"]*)"#', $html, $d);
            $this->assertNotEmpty($t[1] ?? null, $path);
            $this->assertLessThanOrEqual(70, mb_strlen(html_entity_decode($t[1])), "{$path} title is short enough for results");
            $this->assertGreaterThanOrEqual(110, mb_strlen(html_entity_decode($d[1])), "{$path} description is long enough");
            $this->assertLessThanOrEqual(170, mb_strlen(html_entity_decode($d[1])), "{$path} description fits in results");
            $this->assertSame(1, substr_count($html, '<h1'), "{$path} has one H1");
            $this->assertStringContainsString('<link rel="canonical" href="https://rafflelabs.test'.$path.'"', $html);
            $this->assertStringContainsString('og:image', $html);
            $this->assertStringNotContainsString('{monthly}', $html, 'placeholders are filled in');
            $this->assertStringNotContainsString('**', $html, 'markup is rendered');
            $this->assertStringNotContainsString('£0', $html);
            $titles[] = $t[1];
            $descriptions[] = $d[1];
        }
        $this->assertSame(count($titles), count(array_unique($titles)), 'titles are unique');
        $this->assertSame(count($descriptions), count(array_unique($descriptions)), 'descriptions are unique');
    }

    public function test_the_old_rafflex_page_moves_permanently_to_its_new_address(): void
    {
        $this->browse(self::BASE.'/migrate-from-rafflex/')->assertMovedPermanently()->assertHeader('Location', self::BASE.'/migrate/rafflex/');
        $this->browse(self::BASE.'/migrate/nobody/')->assertNotFound();
    }

    public function test_provider_pages_are_tabs_with_their_own_content_and_schema(): void
    {
        $html = $this->browse(self::BASE.'/migrate/compengine/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<a href="/migrate/compengine/\#tabs"\s+aria-current="page"\s*>CompEngine</a>#', $html);
        $this->assertStringContainsString('href="/migrate/rafflex/#tabs"', $html);
        $this->assertStringContainsString('<h1 class="d">Moving from CompEngine</h1>', $html);
        $this->assertStringContainsString('£200 a month plus 5–10p per paid order', $html, 'their published prices');
        $this->assertStringContainsString('checked 1 December 2026', $html, 'dated and sourced');
        $this->assertStringContainsString('CompEngine (5p rate)', $html, 'fee table at their best rate too');

        $schema = $this->jsonLd($html);
        $this->assertNotNull(collect($schema)->firstWhere('@type', 'HowTo'));
        $this->assertNotNull(collect($schema)->firstWhere('@type', 'FAQPage'));
        $crumbs = collect($schema)->firstWhere('@type', 'BreadcrumbList');
        $this->assertSame(['Home', 'Migrate to RaffleLabs', 'From CompEngine'], array_column($crumbs['itemListElement'], 'name'));
    }

    public function test_fee_tables_work_out_published_prices_including_vat(): void
    {
        $rows = collect(app(MarketingContent::class)->feeTable()['rows'])->keyBy('label');

        // 1,000 orders: ours £80 + £100; RaffleX £89 + 1,000 × 20.4p; CompEngine (£200 + 1,000 × 5p) × 1.2.
        $this->assertSame(18000, $rows['RaffleLabs']['costs'][1]);
        $this->assertSame(8900 + 20400, $rows['RaffleX DIY']['costs'][1]);
        $this->assertSame(30000, $rows['CompEngine (5p rate)']['costs'][1]);
    }

    public function test_guides_are_articles_with_an_answer_first(): void
    {
        $html = $this->browse(self::BASE.'/guides/competition-website-cost/')->assertOk()->getContent();
        $article = collect($this->jsonLd($html))->firstWhere('@type', 'Article');

        $this->assertSame('2026-12-02', $article['dateModified']);
        $this->assertStringContainsString('£1,750', $article['abstract']);
        $this->assertStringContainsString('The short answer', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<a class="link" href="/payment-gateway/">payment gateway</a>', $html, 'inline links render');
    }

    public function test_the_menus_stay_short_and_every_new_page_is_linked_from_every_page(): void
    {
        $html = $this->browse(self::BASE.'/')->getContent();

        // Three short dropdowns, plus "Switch to us" and "Pricing" as plain links.
        $this->assertSame(3, substr_count($html, 'class="mega-trigger"'));
        $this->assertStringContainsString('<a href="/migrate/" class="menu-link"', $html);
        $this->assertLessThanOrEqual(6, max(array_map(fn ($m) => is_array($m) ? count($m['items']) : 0, app(MarketingContent::class)->get('nav'))));
        // Hubs are one click from every page (menus or footer); each guide is on the Guides page, and each
        // platform's migration page is a tab on /migrate/, so competitors aren't named in the site-wide menus.
        $guides = $this->browse(self::BASE.'/guides/')->getContent();
        $migrate = $this->browse(self::BASE.'/migrate/')->getContent();
        $this->assertStringNotContainsString('href="/migrate/rafflex/"', $html);
        foreach ($this->newPages() as $path) {
            $on = match (true) {
                str_starts_with($path, '/guides/') && $path !== '/guides/' => $guides,
                str_starts_with($path, '/migrate/') && $path !== '/migrate/' => $migrate,
                default => $html,
            };
            $this->assertMatchesRegularExpression('~href="'.preg_quote($path, '~').'(#[a-z-]+)?"~', $on, "{$path} is linked");
        }
    }

    public function test_every_internal_link_on_every_page_works(): void
    {
        $content = app(MarketingContent::class);
        $pages = array_merge(array_keys(MarketingController::PAGES), $this->newPages(), ['/portfolio/vaultnine/']);
        $checked = [];
        foreach ($pages as $page) {
            preg_match_all('#href="(/[^"\#]*)#', $this->browse(self::BASE.$page)->getContent(), $m);
            foreach (array_unique($m[1]) as $link) {
                if (isset($checked[$link]) || str_starts_with($link, '/build/') || preg_match('#\.(png|svg|ico|xml|txt|woff2)$#', $link)) {
                    continue;
                }
                $checked[$link] = true;
                $this->assertSame(200, $this->browse(self::BASE.$link)->getStatusCode(), "{$link} (linked from {$page})");
            }
        }
        $this->assertGreaterThan(30, count($checked));
    }

    public function test_sitemap_and_llms_txt_include_the_new_pages(): void
    {
        $xml = $this->get(self::BASE.'/sitemap.xml')->assertOk()->getContent();
        foreach ($this->newPages() as $path) {
            $this->assertStringContainsString('<loc>https://rafflelabs.test'.$path.'</loc>', $xml);
        }
        $this->assertStringContainsString('<lastmod>2026-12-02</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://rafflelabs.test/games/</loc>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));

        $this->get(self::BASE.'/llms.txt')->assertOk()
            ->assertSee('https://rafflelabs.test/migrate/compengine/')
            ->assertSee('https://rafflelabs.test/guides/prize-draw-voluntary-code/')
            ->assertSee('Key facts');
    }

    public function test_the_game_studio_can_be_found_in_search(): void
    {
        $html = $this->browse(self::BASE.'/games/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'name="robots"'));
        $this->assertStringNotContainsString('noindex', $html);
    }

    private function browse(string $url): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create($url)));
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
            ->flatMap(fn ($doc) => $doc['@graph'] ?? [$doc])->values()->all();
    }
}
