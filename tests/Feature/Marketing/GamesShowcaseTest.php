<?php

namespace Tests\Feature\Marketing;

use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The public games demo at /games/: open to anyone, unlisted, and loads the games from packages/iw-games. */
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
            ->assertSee('Demo · sample results')
            ->assertSee('no tickets, payments or prizes are involved', false)
            ->assertSee('id="games"', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->browse(self::BASE.'/games')->assertRedirect(self::BASE.'/games/');
    }

    public function test_it_stays_out_of_the_sitemap_and_menus(): void
    {
        $this->assertStringNotContainsString('/games/', $this->browse(self::BASE.'/sitemap.xml')->getContent());
        $this->assertStringNotContainsString('href="/games/"', $this->browse(self::BASE.'/')->getContent());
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
