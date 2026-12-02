<?php

namespace Tests\Feature\Marketing;

use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Stage 3 of the SEO plan: what a guide can hold, and the rules every guide follows. */
class GuideFormatTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_no_two_guides_share_a_primary_keyword(): void
    {
        $primary = [];
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            $this->assertNotEmpty($g['keywords']['primary'], "{$slug} has a primary keyword");
            $this->assertNotContains(strtolower($g['keywords']['primary']), $primary, "{$slug} targets its own search");
            $primary[] = strtolower($g['keywords']['primary']);
        }
    }

    public function test_every_guide_has_an_author_a_short_answer_and_sections_with_ids(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            $this->assertNotNull(app(MarketingContent::class)->author($g['author']), "{$slug} author exists");
            $sentences = preg_split('/(?<=[.!?])\s+/', trim(MarketingContent::plain($g['answer'])));
            $this->assertLessThanOrEqual(3, count($sentences), "{$slug}: the short answer is at most three sentences");
            $ids = array_column($g['sections'], 'id');
            $this->assertSame(count($ids), count(array_unique($ids)), "{$slug} section ids are unique");
            $this->assertGreaterThan(0, $g['minutes']);
        }
    }

    public function test_a_guide_page_shows_the_byline_author_toc_notice_and_sources(): void
    {
        $html = $this->browse('/guides/prize-draw-voluntary-code/')->getContent();
        $this->assertStringContainsString('By <strong>Liam O’Leary</strong>, Founder, RaffleLabs', $html);
        $this->assertStringContainsString('class="author-box', $html);
        $this->assertStringContainsString('Not legal advice.', $html);

        preg_match_all('#<h2 id="([^"]+)">#', $html, $h2);
        preg_match('#<nav class="toc".*?</nav>#s', $html, $toc);
        foreach ($h2[1] as $id) {
            if (! in_array($id, ['faq', 'sources'], true)) {
                $this->assertStringContainsString('href="#'.$id.'"', $toc[0], "the contents link to #{$id}");
            }
        }

        $article = collect($this->jsonLd($html))->firstWhere('@type', 'Article');
        $this->assertSame('Person', $article['author']['@type']);
        $this->assertSame('Liam O’Leary', $article['author']['name']);
        $this->assertGreaterThan(300, $article['wordCount']);

        $this->assertStringNotContainsString('Not legal advice.', $this->browse('/guides/wordpress-vs-competition-platform/')->getContent());
    }

    public function test_sections_can_hold_steps_tables_images_and_sources(): void
    {
        $guide = app(MarketingContent::class)->guides('competition-website-cost');
        $guide['sources'] = [['Gambling Act 2005, section 14', 'https://www.legislation.gov.uk/ukpga/2005/19/section/14', 'legislation.gov.uk']];
        $guide['sections'][] = [
            'h' => 'A worked example', 'id' => 'example',
            'steps' => [['Pick a price.', 'Start with your prize cost.']],
            'table' => ['caption' => 'Ticket prices', 'head' => ['Tickets', 'Price'], 'rows' => [['1,000', '£1']]],
            'image' => ['src' => '/images/og/compare.png', 'alt' => 'A comparison of platforms', 'width' => 1200, 'height' => 630],
        ];
        $html = view('marketing.guides.show', ['slug' => 'competition-website-cost', 'guide' => $guide, 'path' => '/guides/competition-website-cost/'])->render();

        $this->assertStringContainsString('<ol class="steps"><li><strong>Pick a price.</strong> Start with your prize cost.</li></ol>', $html);
        $this->assertStringContainsString('<caption class="tbl-cap">Ticket prices</caption>', $html);
        $this->assertStringContainsString('<th scope="row">1,000</th>', $html);
        $this->assertStringContainsString('alt="A comparison of platforms" width="1200" height="630" loading="lazy"', $html);
        $this->assertStringContainsString('id="sources"', $html);
        $this->assertStringContainsString('"citation"', $html);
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
