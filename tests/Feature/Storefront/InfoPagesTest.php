<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Page;
use App\Models\User;
use App\Storefront\InfoPages;

class InfoPagesTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner, ['role' => 'owner']);
    }

    private function app(string $path): string
    {
        return 'http://'.config('platform.app_host').$path;
    }

    public function test_pages_use_the_standard_wording_until_the_operator_writes_their_own(): void
    {
        $this->get($this->url('/terms'))->assertOk()->assertSee('Who can enter');
        $this->actingAs($this->owner)->get($this->app('/sites/northstar/pages'))->assertOk();
        $this->actingAs($this->owner)->get($this->app('/sites/northstar/pages/terms'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('page.body', null)->where('page.standard', fn ($md) => str_contains($md, '## 1. Who can enter')));

        $body = "## Our rules\n\nYou must be **18 or over**. <script>alert(1)</script> [Bad](javascript:alert(1)) [Gambling help](https://www.begambleaware.org)";
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/pages/terms'), ['body' => $body])->assertSessionHasNoErrors();

        $page = $this->get($this->url('/terms'))->assertOk();
        $page->assertSee('<h2 class="hf">Our rules</h2>', false)->assertSee('<strong>18 or over</strong>', false)
            ->assertSee('href="https://www.begambleaware.org" target="_blank"', false)
            ->assertDontSee('<script>alert', false)->assertDontSee('javascript:alert', false)->assertDontSee('Who can enter');

        // Saving it empty goes back to the standard wording.
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/pages/terms'), ['body' => ''])->assertSessionHasNoErrors();
        $this->inOperator($this->operator, fn () => $this->assertSame(0, Page::count()));
        $this->get($this->url('/terms'))->assertSee('Who can enter');
    }

    public function test_the_postal_address_and_tracking_are_always_shown(): void
    {
        $this->operator->forceFill(['postal_address' => "1 Prize Street\nBristol BS1 1AA", 'theme' => ['tracking' => ['meta_pixel' => '1234567890123456']]])->save();
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/pages/postal-entry'), ['body' => 'Write to us!']);
        $this->actingAs($this->owner)->put($this->app('/sites/northstar/pages/privacy'), ['body' => 'We look after your data.']);

        $this->get($this->url('/postal-entry'))->assertSee('Write to us!')->assertSee('Where to send it')->assertSee('1 Prize Street');
        $this->get($this->url('/privacy'))->assertSee('We look after your data.')->assertSee('Cookies and tracking')
            ->assertSee('Meta (Facebook and Instagram) Pixel');
    }

    public function test_older_sites_keep_their_terms_until_they_edit_them(): void
    {
        $this->operator->forceFill(['theme' => ['terms' => 'Our old terms.']])->save();
        $this->get($this->url('/terms'))->assertSee('Our old terms.');

        $this->actingAs($this->owner)->put($this->app('/sites/northstar/pages/terms'), ['body' => 'New terms.']);
        $this->assertArrayNotHasKey('terms', (array) $this->operator->fresh()->theme);
        $this->get($this->url('/terms'))->assertSee('New terms.')->assertDontSee('Our old terms.');
    }

    public function test_every_standard_page_turns_into_markdown(): void
    {
        foreach (array_keys(InfoPages::PAGES) as $slug) {
            $md = $this->inOperator($this->operator, fn () => InfoPages::standardMarkdown($slug, $this->operator));
            $this->assertNotSame('', trim($md), $slug);
            $this->assertStringNotContainsString('<', $md, $slug);
        }
        $this->actingAs($this->owner)->get($this->app('/sites/northstar/pages/nonsense'))->assertNotFound();
    }
}
