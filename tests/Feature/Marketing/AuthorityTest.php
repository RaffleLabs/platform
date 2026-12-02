<?php

namespace Tests\Feature\Marketing;

use App\Marketing\Calculators;
use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Stage 6 of the SEO plan: glossary, free tools, RSS, llms.txt, and every page saying who RaffleLabs is. */
class AuthorityTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_the_glossary_lists_every_term_with_defined_term_schema(): void
    {
        $html = $this->page('/glossary/');
        $terms = app(MarketingContent::class)->glossary();
        $this->assertGreaterThanOrEqual(20, count($terms));
        foreach ($terms as $slug => $t) {
            $this->assertStringContainsString('<div id="'.$slug.'">', $html);
            $this->assertStringContainsString('<dt>'.e($t['term']).'</dt>', $html);
            $this->assertNotNull(app(MarketingContent::class)->guides($t['guide']), "{$slug} links to a real guide");
        }
        $set = collect($this->jsonLd($html))->firstWhere('@type', 'DefinedTermSet');
        $this->assertCount(count($terms), $set['hasDefinedTerm']);
        $this->assertSame('DefinedTerm', $set['hasDefinedTerm'][0]['@type']);
        $this->assertStringStartsWith('https://rafflelabs.test/glossary/#', $set['hasDefinedTerm'][0]['url']);
    }

    public function test_guides_link_the_first_mention_of_a_term_to_the_glossary_once(): void
    {
        $html = $this->page('/guides/start-a-competition-website/');
        $article = substr($html, strpos($html, '<article'), strpos($html, '</article>') - strpos($html, '<article'));
        $this->assertSame(1, substr_count($article, 'href="/glossary/#free-draw"'), 'linked once, at the first mention');
        $this->assertStringContainsString('<a class="gloss" href="/glossary/#lottery">', $article);
        $this->assertDoesNotMatchRegularExpression('#<a [^>]*>[^<]*<a class="gloss"#', $article, 'never a link inside a link');

        // A guide doesn't link its own subject's terms to the glossary.
        $licence = $this->page('/guides/licence-for-prize-competitions/');
        $this->assertStringNotContainsString('href="/glossary/#lottery"', $licence);
    }

    public function test_the_calculators_work_without_javascript_and_explain_themselves(): void
    {
        foreach (['/tools/ticket-price-calculator/', '/tools/odds-calculator/'] as $path) {
            $html = $this->page($path);
            $article = substr($html, strpos($html, '<article'), strpos($html, '</article>') - strpos($html, '<article'));
            $this->assertGreaterThanOrEqual(400, str_word_count(strip_tags($article)), "{$path} explains itself in 400+ words");
            $this->assertStringContainsString('href="/guides/cost-to-start-a-competition-business/"', $article, "{$path} links to the cost guide");
            $this->assertStringContainsString('RaffleLabs builds pay-monthly websites for UK prize competition and raffle businesses', $article);
        }
        $ticket = $this->page('/tools/ticket-price-calculator/');
        $this->assertStringContainsString('data-out="break_even">1,032 tickets (52%)', $ticket, 'server renders the first result');
        $this->assertStringContainsString('data-out="profit">£940', $ticket);
        $this->assertStringContainsString('data-out="main">1 in 200', $this->page('/tools/odds-calculator/'));
    }

    public function test_the_calculator_sums(): void
    {
        $r = Calculators::ticket(100000, 99, 2000, 10, 0, 5, 0);
        $this->assertSame([198000, 94000, 1032, -3000, 45500], [$r['income'], $r['profit'], $r['break_even'], $r['at'][50], $r['at'][75]]);
        $this->assertNull(Calculators::ticket(500000, 99, 2000)['break_even'], 'a £5,000 prize on 2,000 × 99p never breaks even');
        $this->assertNull(Calculators::ticket(1000, 10, 100, 20, 0, 1)['break_even'], 'fees bigger than the ticket price never break even');

        $o = Calculators::odds(2000, 2000, 10, 1, 20);
        $this->assertEqualsWithDelta(0.005, $o['main'], 1e-9);
        $this->assertEqualsWithDelta(0.0958, $o['instant'], 1e-4);
        $this->assertEqualsWithDelta(0.01, Calculators::odds(2000, 1000, 10)['main'], 1e-9, 'fewer sold, better odds');
        $this->assertSame('1 in 200', Calculators::oneIn(0.005));
        $this->assertSame('No chance', Calculators::oneIn(0));
    }

    public function test_the_guides_feed_is_valid_rss_with_every_guide(): void
    {
        $response = app(Kernel::class)->handle(Request::create(self::BASE.'/guides/feed.xml'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('application/rss+xml', $response->headers->get('Content-Type'));
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'the feed parses as XML');
        $this->assertCount(count(app(MarketingContent::class)->guides()), $xml->channel->item);
        $this->assertStringStartsWith('https://rafflelabs.test/guides/', (string) $xml->channel->item[0]->link);
        $this->assertStringContainsString('<link rel="alternate" type="application/rss+xml" title="RaffleLabs guides" href="/guides/feed.xml">', $this->page('/'));
    }

    public function test_llms_txt_lists_the_tools_glossary_and_every_guide(): void
    {
        $llms = app(Kernel::class)->handle(Request::create(self::BASE.'/llms.txt'))->getContent();
        foreach (['/tools/ticket-price-calculator/', '/tools/odds-calculator/', '/glossary/', '/guides/feed.xml'] as $path) {
            $this->assertStringContainsString('https://rafflelabs.test'.$path, $llms);
        }
        foreach (array_keys(app(MarketingContent::class)->guides()) as $slug) {
            $this->assertStringContainsString("https://rafflelabs.test/guides/{$slug}/", $llms);
        }
    }

    public function test_every_page_says_what_rafflelabs_is_and_who_it_is_for(): void
    {
        $definition = e(app(MarketingContent::class)->get('company.definition'));
        preg_match_all('#<loc>https://rafflelabs\.test([^<]*)</loc>#', $this->page('/sitemap.xml'), $m);
        foreach (array_unique($m[1]) as $path) {
            $this->assertStringContainsString($definition, $this->page($path), "{$path} says what RaffleLabs is and who it’s for");
        }
    }

    public function test_every_guide_opens_with_an_answer_that_stands_alone(): void
    {
        foreach (app(MarketingContent::class)->guides() as $slug => $g) {
            $answer = MarketingContent::plain($g['answer']);
            $this->assertDoesNotMatchRegularExpression('/^(It|This|That|These|They|Yes|No)\b/u', $answer, "{$slug}: the answer doesn’t lean on the heading");
            $this->assertStringNotContainsString('this guide', strtolower($answer), "{$slug}: the answer makes sense quoted on its own");
            $this->assertLessThanOrEqual(3, count(preg_split('/(?<=[.!?])\s+/', trim($answer))), "{$slug}: two or three sentences");
        }
    }

    private function page(string $path): string
    {
        $response = app(Kernel::class)->handle(Request::create(self::BASE.$path));
        $this->assertSame(200, $response->getStatusCode(), $path);

        return $response->getContent();
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
            ->flatMap(fn ($d) => $d['@graph'] ?? [$d])->all();
    }
}
