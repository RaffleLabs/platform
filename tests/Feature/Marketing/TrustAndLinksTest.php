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

/** Stage 2 of the SEO plan: testimonials, case-study fields, breadcrumbs, in-body links, 404, schema and fonts. */
class TrustAndLinksTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_breadcrumbs_are_in_the_schema_but_not_shown_on_the_page(): void
    {
        $pages = array_merge(array_keys(MarketingController::PAGES), ['/migrate/', '/migrate/zap/', '/guides/competition-website-cost/', '/portfolio/vaultnine/']);
        $withSchema = 0;
        foreach ($pages as $path) {
            $html = $this->browse($path)->getContent();
            $this->assertStringNotContainsString('aria-label="Breadcrumb"', $html, "{$path} has no visible breadcrumb trail");
            $schema = collect($this->jsonLd($html))->firstWhere('@type', 'BreadcrumbList');
            if ($schema) {
                $withSchema++;
                $this->assertSame('Home', $schema['itemListElement'][0]['name'], "{$path} trail starts at Home");
            }
        }
        $this->assertGreaterThan(10, $withSchema, 'Inner pages keep their BreadcrumbList schema for search results');
    }

    public function test_service_pages_link_in_their_body_to_the_guide_that_goes_deeper(): void
    {
        $expect = [
            '/pricing/' => ['/guides/competition-website-cost/', '/compare/'],
            '/payment-gateway/' => ['/guides/payment-gateways-for-competition-websites/'],
            '/licensing/' => ['/guides/meta-rmg-approval/'],
            '/features/' => ['/guides/prize-draw-voluntary-code/'],
            '/platform/' => ['/guides/wordpress-vs-competition-platform/', '/migrate/'],
            '/verity/' => ['/guides/prize-draw-voluntary-code/'],
            '/funding/' => ['/guides/competition-website-cost/'],
            '/influencers/' => ['/guides/start-a-competition-website/'],
            '/mini-games/' => ['/guides/prize-draw-voluntary-code/'],
        ];
        foreach ($expect as $page => $links) {
            preg_match('#<main id="main">(.*)</main>#s', $this->browse($page)->getContent(), $main);
            foreach ($links as $link) {
                $this->assertMatchesRegularExpression('#<a class="link reading-link" href="'.preg_quote($link, '#').'">[^<]{20,}</a>#', $main[1], "{$page} links to {$link} with descriptive text");
            }
        }
    }

    public function test_testimonials_are_word_for_word_and_have_no_review_schema(): void
    {
        $home = $this->browse('/')->getContent();
        $this->assertSame(3, substr_count($home, '<figure class="cd pad tq">'), 'three on the homepage');
        $this->assertSame(7, substr_count($this->browse('/portfolio/')->getContent(), '<figure class="cd pad tq">'), 'every one on the portfolio');
        $this->assertStringContainsString('buying cheap often means buying twice', $home);
        foreach (['Review', 'AggregateRating'] as $type) {
            $this->assertNotContains($type, array_column($this->jsonLd($home), '@type'));
            $this->assertStringNotContainsString('"'.$type.'"', $home);
        }

        $case = $this->browse('/portfolio/ca-competitions/')->getContent();
        $this->assertStringContainsString('What CA Competitions says', $case);
        $this->assertStringContainsString('my first competition had sold out', $case);
        $this->assertStringNotContainsString('The challenge', $case, 'empty case-study fields stay hidden');
        // Pricing shows every testimonial, as the live site did.
        $this->assertSame(count(app(MarketingContent::class)->get('testimonials')), substr_count($this->browse('/pricing/')->getContent(), '<figure class="cd pad tq">'));
    }

    public function test_every_build_has_a_full_case_study_with_links_in_and_out(): void
    {
        $content = app(MarketingContent::class);
        foreach (array_keys($content->get('portfolio')) as $slug) {
            $cs = $content->caseStudy($slug);
            $this->assertNotNull($cs, "{$slug} has a case study");
            foreach (['headline', 'title', 'meta', 'intro', 'brief', 'sections', 'features', 'result', 'read', 'sources', 'updated'] as $field) {
                $this->assertNotEmpty($cs[$field] ?? null, "{$slug} has {$field}");
            }
            $this->assertLessThanOrEqual(160, mb_strlen($cs['meta']), "{$slug}: meta description fits in results");

            $html = $this->browse("/portfolio/{$slug}/")->getContent();
            $this->assertStringContainsString('<h2>The brief</h2>', $html);
            $this->assertStringContainsString('"@type":"Article"', $html);
            $this->assertMatchesRegularExpression('~<article class="prose">.*href="/(custom-platforms|platform|mini-games|docs|guides|verity|licensing)/~s', $html, "{$slug} links on to our own pages");
            $this->assertMatchesRegularExpression('~href="https://[^"]+" rel="noopener" target="_blank"~', $html, "{$slug} links out safely");
        }
    }

    public function test_a_portfolio_entry_without_a_long_case_study_still_shows_its_short_fields(): void
    {
        $portfolio = app(MarketingContent::class)->get('portfolio');
        foreach ($portfolio as $study) {
            $this->assertArrayHasKey('challenge', $study);
            $this->assertArrayHasKey('built', $study);
            $this->assertArrayHasKey('result', $study);
        }
        $html = view('marketing.case-study', ['slug' => 'not-written-yet', 'path' => '/portfolio/not-written-yet/', 'study' => ['challenge' => 'A mock-up to make real.', 'built' => ['Instant wins'], 'result' => 'Live in two weeks.'] + $portfolio['wild-win']])->render();
        $this->assertStringContainsString('The challenge', $html);
        $this->assertStringContainsString('Live in two weeks.', $html);
    }

    public function test_a_missing_page_has_the_full_site_around_it(): void
    {
        $response = $this->browse('/no-such-page/');
        $response->assertNotFound();
        $html = $response->getContent();
        $this->assertStringContainsString('<title>Page Not Found | RaffleLabs</title>', $html);
        $this->assertStringContainsString('class="mega-trigger"', $html, 'header');
        $this->assertStringContainsString('<footer', $html);
        foreach (['href="/"', 'href="/pricing/"', 'href="/guides/"', 'href="/contact/"'] as $link) {
            $this->assertStringContainsString($link, $html);
        }
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringNotContainsString('rel="canonical"', $html);
    }

    public function test_organization_schema_takes_phone_and_profiles_from_config(): void
    {
        $org = collect($this->jsonLd($this->browse('/')->getContent()))->firstWhere('@type', 'Organization');
        $this->assertArrayNotHasKey('telephone', $org);
        $this->assertArrayNotHasKey('sameAs', $org);

        config(['platform.company_phone' => '+44 1234 567890', 'platform.company_profiles' => ['https://www.linkedin.com/company/rafflelabs']]);
        $org = collect($this->jsonLd($this->browse('/')->getContent()))->firstWhere('@type', 'Organization');
        $this->assertSame('+44 1234 567890', $org['telephone']);
        $this->assertSame(['https://www.linkedin.com/company/rafflelabs'], $org['sameAs']);
    }

    public function test_fonts_are_self_hosted_and_pages_have_their_own_sharing_image(): void
    {
        $html = $this->browse('/')->getContent();
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringContainsString('<link rel="preload" href="/fonts/inter-latin-wght-normal.woff2" as="font"', $html);
        foreach (['inter-latin-wght-normal', 'inter-tight-latin-wght-normal'] as $font) {
            $this->assertFileExists(public_path("fonts/{$font}.woff2"));
        }

        foreach (['/guides/prize-draw-voluntary-code/' => '/images/og/guides/prize-draw-voluntary-code.png', '/migrate/zap/' => '/images/og/migrate/zap.png', '/migrate/' => '/images/og/migrate/index.png', '/compare/' => '/images/og/compare.png'] as $page => $image) {
            $this->assertStringContainsString('<meta property="og:image" content="https://rafflelabs.test'.$image.'">', $this->browse($page)->getContent());
            $this->assertFileExists(public_path(ltrim($image, '/')));
        }
    }

    private function browse(string $path): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create(self::BASE.$path)));
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
            ->flatMap(fn ($doc) => $doc['@graph'] ?? [$doc])->values()->all();
    }
}
