<?php

namespace Tests\Feature\Marketing;

use App\Marketing\MarketingContent;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The game studio at /games/: open to anyone, in the sitemap and menus, and loads the games from packages/iw-games. */
class GamesShowcaseTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        $this->withoutVite();
    }

    private function browse(string $url): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create($url)));
    }

    public function test_anyone_can_open_the_demo_and_it_says_it_is_a_demo(): void
    {
        $this->browse(self::BASE.'/games/')->assertOk()
            ->assertSee('Try our instant-win games')
            ->assertSee('Game studio · sample results')
            ->assertSee('no tickets, payments or prizes are involved', false)
            ->assertSee('id="games"', false)
            ->assertDontSee('noindex', false);

        $this->browse(self::BASE.'/games')->assertRedirect(self::BASE.'/games/');
    }

    public function test_it_is_in_the_sitemap_and_linked_from_the_games_pages(): void
    {
        $this->assertStringContainsString('<loc>https://rafflelabs.test/games/</loc>', $this->browse(self::BASE.'/sitemap.xml')->getContent());
        foreach (['/', '/mini-games/'] as $page) {
            $this->assertStringContainsString('href="/games/"', $this->browse(self::BASE.$page)->getContent(), $page);
        }
    }

    public function test_every_game_has_a_clip_and_a_still_and_each_links_to_the_studio(): void
    {
        $html = $this->browse(self::BASE.'/mini-games/')->getContent();
        $games = app(MarketingContent::class)->get('games');
        $this->assertCount(11, $games);
        foreach ($games as [$id]) {
            $this->assertFileExists(public_path("images/games/{$id}.mp4"));
            $this->assertFileExists(public_path("images/games/{$id}.webp"));
            $this->assertStringContainsString("href=\"/games/#{$id}\"", $html, "{$id} links to the studio");
            $this->assertStringContainsString("/images/games/{$id}.mp4", $html);
            $this->assertStringContainsString("'{$id}'", (string) file_get_contents(base_path('packages/iw-games/src/kit/config.ts')), "{$id} is a game in the package");
        }
    }

    public function test_the_games_package_and_its_artwork_are_in_place(): void
    {
        $this->assertFileExists(base_path('packages/iw-games/src/index.ts'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', trim(file_get_contents(base_path('packages/iw-games/.upstream-commit'))));
        foreach (['symbols/cherry.webp', 'characters/mole-up.webp', 'textures/foil-gold.webp'] as $file) {
            $this->assertFileExists(base_path("packages/iw-games/public/iw-games/{$file}"));
        }
    }
}
