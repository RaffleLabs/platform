<?php

namespace Tests\Feature\Storefront;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use Illuminate\Support\Facades\Artisan;
use RaffleLabs\Verity\Facades\Verity;

class BrowseTest extends StorefrontTestCase
{
    public function test_the_home_and_competition_pages_show_what_is_on_sale(): void
    {
        $this->competition(['title' => 'Win a Rolex', 'slug' => 'rolex', 'is_featured' => true]);
        $this->inOperator($this->operator, fn () => Competition::create(['title' => 'Secret draft', 'slug' => 'draft']));

        $this->get($this->url('/'))->assertOk()->assertSee('Win a Rolex')->assertDontSee('Secret draft')->assertSee('Northstar Prizes');
        $this->get($this->url('/competitions'))->assertOk()->assertSee('Win a Rolex');
        $this->get($this->url('/competitions/rolex'))->assertOk()->assertSee('How many tickets?')->assertSee('£1.99');
        $this->get($this->url('/competitions/draft'))->assertNotFound();
    }

    public function test_info_pages_render_with_the_operators_details(): void
    {
        foreach (['how-it-works', 'faq', 'postal-entry', 'terms', 'privacy', 'responsible-play'] as $page) {
            $this->get($this->url('/'.$page))->assertOk()->assertSee('Northstar Prizes');
        }
        $this->get($this->url('/postal-entry'))->assertSee('hello@northstar.test');
    }

    public function test_the_verification_record_and_live_status_are_public_without_owner_references(): void
    {
        $c = $this->competition(['draw_mode' => 'live']);
        $this->inOperator($this->operator, fn () => Verity::addEntries($c->verity_ref, 'customer:42', 2, ['host_ref' => 'order:1']));
        $this->inOperator($this->operator, fn () => Verity::liveDraw($c->verity_ref, 'Live on the Friday stream'));
        $this->travel(2)->minutes();

        $this->get($this->url("/draws/{$c->verity_ref}/live"))->assertOk();
        $status = $this->getJson($this->url("/draws/{$c->verity_ref}/status"))->assertOk()->assertJsonPath('drawn', true);
        $this->assertArrayNotHasKey('owner_ref', $status->json('winners.0'));
        $this->assertStringNotContainsString('customer:42', $status->getContent());

        $this->get($this->url("/verify/{$c->verity_ref}"))->assertOk()->assertSee('verity-verify', false);
        $this->getJson($this->url("/verify/{$c->verity_ref}/record.json"))->assertOk()->assertJsonPath('data.competition.ref', $c->verity_ref);
        $this->get($this->url('/results'))->assertOk()->assertSee($c->verity_ref);
    }

    public function test_one_operators_competitions_never_show_on_another_site(): void
    {
        $this->competition(['title' => 'Northstar car', 'slug' => 'car']);
        $this->makeOperator(['name' => 'Vault Nine', 'slug' => 'vaultnine']);

        $this->get('http://vaultnine.rafflelabs.test/')->assertOk()->assertSee('Vault Nine')->assertDontSee('Northstar car');
        $this->get('http://vaultnine.rafflelabs.test/competitions/car')->assertNotFound();
    }

    public function test_a_site_that_is_not_set_up_yet_is_unavailable(): void
    {
        Operator::create(['name' => 'New', 'slug' => 'new']);
        $this->get('http://new.rafflelabs.test/')->assertStatus(503);
        Artisan::call('operators:migrate', ['operator' => 'new']);
        $this->get('http://new.rafflelabs.test/')->assertOk();
    }
}
