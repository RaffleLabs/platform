<?php

namespace Tests\Feature\Marketing;

use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Stage 5 of the SEO plan: quality gates run over every page in the sitemap, so a new page or guide can't
 * ship as an orphan, with a broken link, a wrong canonical, broken structured data or an image without
 * alt text and dimensions.
 */
class QualityGateTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    /** @var array<string, string> path => HTML, per test */
    private array $html = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_every_sitemap_url_returns_200_with_a_self_referencing_canonical(): void
    {
        foreach ($this->sitemapPaths() as $path) {
            $html = $this->page($path);
            $this->assertStringContainsString('<link rel="canonical" href="https://rafflelabs.test'.$path.'">', $html, "{$path} canonical points at itself");
            $this->assertStringNotContainsString('noindex', $this->robotsMeta($html), "{$path} is indexable");
        }
    }

    public function test_no_internal_link_redirects_or_is_missing(): void
    {
        $checked = [];
        foreach ($this->sitemapPaths() as $page) {
            foreach ($this->links($this->page($page)) as $link) {
                $path = strtok($link, '#');
                if (isset($checked[$path])) {
                    continue;
                }
                $checked[$path] = true;
                $status = $this->statusOf($path);
                $this->assertSame(200, $status, "{$path} (linked from {$page}) answers {$status}, not 200");
            }
        }
        $this->assertGreaterThan(40, count($checked));
    }

    public function test_every_indexable_page_has_an_in_body_link_pointing_to_it(): void
    {
        $pages = $this->sitemapPaths();
        $linked = [];
        foreach ($pages as $page) {
            foreach ($this->links($this->main($this->page($page))) as $link) {
                $target = strtok($link, '#');
                if ($target !== $page) {
                    $linked[$target] = true;
                }
            }
        }
        foreach ($pages as $page) {
            if ($page === '/') {
                continue;
            }
            $this->assertArrayHasKey($page, $linked, "{$page} is linked from another page’s main content, not just menus");
        }
    }

    public function test_every_page_has_at_least_two_in_body_links_out(): void
    {
        foreach ($this->sitemapPaths() as $page) {
            $out = array_unique(array_filter(
                array_map(fn ($l) => strtok($l, '#'), $this->links($this->main($this->page($page)))),
                fn ($l) => $l !== $page,
            ));
            $this->assertGreaterThanOrEqual(2, count($out), "{$page} links to at least two other pages in its main content");
        }
    }

    public function test_structured_data_is_valid_json_with_the_required_fields(): void
    {
        foreach ($this->sitemapPaths() as $page) {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->page($page), $m);
            $this->assertNotEmpty($m[1], "{$page} has structured data");
            foreach ($m[1] as $json) {
                $data = json_decode($json, true);
                $this->assertIsArray($data, "{$page} JSON-LD parses");
                $this->assertSame('https://schema.org', $data['@context'] ?? null, "{$page} JSON-LD has a schema.org context");
                foreach (isset($data['@graph']) ? $data['@graph'] : [$data] as $node) {
                    $this->assertRequired($node, $page);
                }
            }
        }
    }

    public function test_every_image_has_alt_text_and_dimensions(): void
    {
        foreach ($this->sitemapPaths() as $page) {
            preg_match_all('#<img\b[^>]*>#i', $this->page($page), $m);
            foreach ($m[0] as $img) {
                $this->assertMatchesRegularExpression('#\balt="#', $img, "{$page}: image has an alt attribute: {$img}");
                $this->assertMatchesRegularExpression('#\bwidth="\d+"#', $img, "{$page}: image has a width: {$img}");
                $this->assertMatchesRegularExpression('#\bheight="\d+"#', $img, "{$page}: image has a height: {$img}");
            }
        }
    }

    public function test_competitor_prices_were_checked_in_the_last_60_days_and_the_dates_are_shown(): void
    {
        $content = app(MarketingContent::class);
        $today = now('Europe/London')->startOfDay();
        $checks = [];
        foreach ($content->migrations('providers') as $slug => $p) {
            $checks["provider {$slug}"] = $p['checked'] ?? null;
        }
        foreach ($content->migrations('compare.sources') as $source) {
            $checks["source {$source[0]}"] = $source[2] ?? null;
        }
        foreach ($checks as $what => $date) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $date, "{$what} has a check date");
            $age = Carbon::parse($date, 'Europe/London')->diffInDays($today);
            $this->assertLessThanOrEqual(60, $age, "{$what} prices were last checked {$date}: re-check them on the provider’s site and update resources/content/migrations.php");
        }

        $this->assertStringContainsString('Prices last checked '.$content->pricesChecked(), $this->page('/compare/'));
        $this->assertStringContainsString('(checked '.MarketingContent::checkedOn($content->migrations('compare.sources')[0][2]).')', $this->page('/compare/'));
        foreach ($content->migrations('providers') as $slug => $p) {
            $this->assertStringContainsString('checked '.MarketingContent::checkedOn($p['checked']), $this->page("/migrate/{$slug}/"), "/migrate/{$slug}/ shows its check date");
        }
        $this->assertStringContainsString('last checked '.$content->pricesChecked(), $this->page('/guides/competition-website-cost/'));
    }

    /** The fields Google needs for each kind of rich result we use. */
    private function assertRequired(array $node, string $page): void
    {
        $type = $node['@type'] ?? null;
        $this->assertNotNull($type, "{$page}: every JSON-LD node has a @type");
        $need = match ($type) {
            'Article' => ['headline', 'datePublished', 'dateModified', 'author', 'publisher'],
            'BreadcrumbList' => ['itemListElement'],
            'FAQPage' => ['mainEntity'],
            'Organization' => ['name', 'url', 'logo'],
            'WebSite' => ['name', 'url'],
            'Product', 'Service', 'SoftwareApplication' => ['name'],
            default => [],
        };
        foreach ($need as $field) {
            $this->assertNotEmpty($node[$field] ?? null, "{$page}: {$type} has {$field}");
        }
        if ($type === 'BreadcrumbList') {
            foreach ($node['itemListElement'] as $i => $item) {
                $this->assertSame($i + 1, $item['position'] ?? null, "{$page}: breadcrumb positions run in order");
                $this->assertNotEmpty($item['name'] ?? null, "{$page}: breadcrumb item has a name");
            }
        }
        if ($type === 'FAQPage') {
            foreach ($node['mainEntity'] as $q) {
                $this->assertNotEmpty($q['name'] ?? null, "{$page}: FAQ question has text");
                $this->assertNotEmpty($q['acceptedAnswer']['text'] ?? null, "{$page}: FAQ question has an answer");
            }
        }
    }

    /** @return list<string> */
    private function sitemapPaths(): array
    {
        preg_match_all('#<loc>https://rafflelabs\.test([^<]*)</loc>#', $this->page('/sitemap.xml'), $m);
        $this->assertNotEmpty($m[1]);

        return array_values(array_unique($m[1]));
    }

    /** Internal page links (no files, no build assets), as written in the page. @return list<string> */
    private function links(string $html): array
    {
        preg_match_all('#href="(/[^"]*)"#', $html, $m);

        return array_values(array_filter(array_unique($m[1]), fn ($l) => ! str_starts_with($l, '/build/')
            && ! preg_match('#\.(png|jpe?g|webp|avif|svg|ico|xml|txt|woff2|ics|mp4)(\#|\?|$)#', $l)));
    }

    private function main(string $html): string
    {
        return preg_match('#<main id="main">(.*)</main>#s', $html, $m) ? $m[1] : '';
    }

    private function robotsMeta(string $html): string
    {
        return preg_match('#<meta name="robots" content="([^"]*)"#', $html, $m) ? $m[1] : '';
    }

    private function page(string $path): string
    {
        if (! isset($this->html[$path])) {
            $response = app(Kernel::class)->handle(Request::create(self::BASE.$path));
            $this->assertSame(200, $response->getStatusCode(), "{$path} answers 200");
            $this->html[$path] = $response->getContent();
        }

        return $this->html[$path];
    }

    private function statusOf(string $path): int
    {
        return isset($this->html[$path]) ? 200 : app(Kernel::class)->handle(Request::create(self::BASE.$path))->getStatusCode();
    }
}
