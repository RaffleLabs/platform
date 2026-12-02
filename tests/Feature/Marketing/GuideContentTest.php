<?php

namespace Tests\Feature\Marketing;

use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Stage 4 of the SEO plan: the content rules every guide follows. */
class GuideContentTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    private const FLAGSHIP = 'start-a-competition-website';

    /** Pages that sell something a guide can point to. */
    private const SERVICE_PAGES = ['/pricing/', '/platform/', '/features/', '/payment-gateway/', '/licensing/', '/influencers/', '/verity/', '/migrate/', '/compare/', '/book-a-demo/', '/contact/'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_the_flagship_is_the_long_step_by_step_guide(): void
    {
        $g = app(MarketingContent::class)->guides(self::FLAGSHIP);
        $this->assertGreaterThanOrEqual(2500, $g['words']);
        $this->assertTrue($g['legal']);
        $ids = array_column($g['sections'], 'id');
        $this->assertContains('payments', $ids, 'service pages link to #payments');
        $this->assertContains('meta-approval', $ids, 'service pages link to #meta-approval');
    }

    public function test_every_other_guide_is_at_least_1500_words(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            if ($slug !== self::FLAGSHIP) {
                $this->assertGreaterThanOrEqual(1500, $g['words'], "{$slug} is deep enough");
            }
        }
    }

    public function test_every_guide_links_to_the_flagship_related_guides_and_a_service_page(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            $html = $this->page("/guides/{$slug}/");
            $body = substr($html, strpos($html, '<article'), strpos($html, '</article>') - strpos($html, '<article'));
            if ($slug !== self::FLAGSHIP) {
                $this->assertStringContainsString('href="/guides/'.self::FLAGSHIP.'/', $body, "{$slug} links to the flagship in its body");
            }
            $this->assertGreaterThanOrEqual(2, count($g['related']), "{$slug} has related guides");
            $service = array_filter(self::SERVICE_PAGES, fn ($p) => str_contains($body, 'href="'.$p));
            $this->assertNotEmpty($service, "{$slug} links to a service page in its body");
        }
    }

    public function test_legal_guides_cite_official_sources(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            if (! $g['legal']) {
                continue;
            }
            $hosts = array_map(fn ($s) => parse_url($s[1], PHP_URL_HOST), $g['sources']);
            $official = array_filter($hosts, fn ($h) => preg_match('/(gov\.uk|legislation\.gov\.uk|gamblingcommission\.gov\.uk|meta\.com|asa\.org\.uk|ico\.org\.uk)$/', (string) $h));
            $this->assertNotEmpty($official, "{$slug} cites an official source");
        }
    }

    public function test_no_guide_says_no_licence_is_needed_without_the_conditions(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            $text = strtolower(MarketingContent::plain(json_encode($g, JSON_UNESCAPED_UNICODE)));
            $this->assertDoesNotMatchRegularExpression('/(you )?(don.t|do not|never) need a (gambling )?licence\b(?![^.]{0,80}(if|as long as|provided|unless))/u', $text, "{$slug} gives the conditions");
        }
    }

    public function test_a_section_links_to_its_detailed_guide_only_once_it_exists(): void
    {
        $g = app(MarketingContent::class)->guides(self::FLAGSHIP);
        $sec = collect($g['sections'])->firstWhere('id', 'follow-the-voluntary-code') ?? collect($g['sections'])->first(fn ($s) => str_contains($s['h'], 'Voluntary Code'));
        $this->assertSame('/guides/prize-draw-voluntary-code/', $sec['more']['url']);
        foreach ($g['sections'] as $s) {
            if ($s['more']) {
                $this->assertNotNull(app(MarketingContent::class)->guides(trim(substr($s['more']['url'], 8), '/')), 'only existing guides are linked');
            }
        }
        $this->assertStringContainsString('<p class="more"><strong>Full guide:</strong> <a href="/guides/prize-draw-voluntary-code/">', $this->page('/guides/'.self::FLAGSHIP.'/'));
    }

    private function page(string $path): string
    {
        $response = app(Kernel::class)->handle(Request::create(self::BASE.$path));
        $this->assertSame(200, $response->getStatusCode(), $path);

        return $response->getContent();
    }
}
