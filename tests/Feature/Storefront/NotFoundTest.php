<?php

namespace Tests\Feature\Storefront;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class NotFoundTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_missing_pages_on_a_site_keep_the_sites_look(): void
    {
        $operator = $this->makeOperator();

        foreach (['old-link', 'competitions/no-such-competition'] as $path) {
            $this->get($operator->url($path))
                ->assertNotFound()
                ->assertSee('We can’t find that page')
                ->assertSee($operator->name)
                ->assertSee('See live competitions');
        }
    }

    public function test_unknown_hosts_and_the_dashboard_keep_the_plain_page(): void
    {
        $this->get('http://nobody-here.'.config('platform.root_domain').'/')->assertNotFound()->assertDontSee('See live competitions');
        $this->get('http://'.config('platform.app_host').'/no-such-page')->assertNotFound()->assertDontSee('See live competitions');
    }
}
