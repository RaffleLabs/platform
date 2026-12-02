<?php

namespace Tests\Feature\Marketing;

use App\Docs\Docs;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The help docs at /docs/ (App\Docs\Docs, resources/docs). */
class DocsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    private function browse(string $path): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create(self::BASE.$path)));
    }

    public function test_every_page_in_the_sidebar_exists_and_renders(): void
    {
        $docs = app(Docs::class);
        $this->assertGreaterThan(25, count($docs->slugs()));
        $this->assertSame(count($docs->slugs()), count(array_unique($docs->slugs())), 'No page is listed twice');

        foreach ($docs->slugs() as $slug) {
            $this->assertFileExists(resource_path("docs/{$slug}.md"));
            $page = $docs->page($slug);
            $this->assertNotSame('', $page['description'], "{$slug} has a description");
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $page['updated'], "{$slug} has an updated date");
            $this->browse("/docs/{$slug}/")->assertOk()->assertSee($page['title'])->assertSee('aria-current="page"', false);
        }
        // Nothing in resources/docs is left out of the sidebar.
        foreach (glob(resource_path('docs/*.md')) as $file) {
            $this->assertContains(basename($file, '.md'), $docs->slugs(), basename($file).' is in _index.php');
        }
    }

    public function test_links_between_pages_all_work(): void
    {
        $docs = app(Docs::class);
        foreach ($docs->slugs() as $slug) {
            preg_match_all('#\]\((/[^)\s]*)\)#', $docs->page($slug)['markdown'], $m);
            foreach ($m[1] as $link) {
                $path = strtok($link, '#');
                if (str_starts_with($path, '/docs/')) {
                    $this->assertTrue($docs->exists(trim(substr($path, 6), '/')), "{$slug} links to {$link}");
                } else {
                    $this->assertContains($this->browse($path)->getStatusCode(), [200], "{$slug} links to {$link}");
                }
            }
        }
    }

    public function test_index_search_markdown_and_sitemap(): void
    {
        $this->browse('/docs/')->assertOk()->assertSee('How to run your site on RaffleLabs')->assertSee('href="/docs/create-a-competition/"', false);
        $this->browse('/docs')->assertRedirect(self::BASE.'/docs/');
        $this->browse('/docs/no-such-page/')->assertNotFound();

        $index = json_decode($this->browse('/docs/search.json')->assertOk()->getContent(), true);
        $this->assertCount(count(app(Docs::class)->slugs()), $index);
        $this->assertSame('getting-started', $index[0]['s']);

        $this->browse('/docs/instant-wins.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->assertSee('# Instant wins');

        $xml = $this->browse('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>https://rafflelabs.test/docs/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://rafflelabs.test/docs/free-postal-entry/</loc>', $xml);
    }

    public function test_callouts_anchors_and_contents_list(): void
    {
        $page = app(Docs::class)->page('take-payments');
        $this->assertStringContainsString('class="callout callout-important"', $page['html']);
        $this->assertStringContainsString('<h2 id="cashflows">', $page['html']);
        $this->assertContains('DNA Payments', array_column($page['toc'], 'text'));
    }
}
