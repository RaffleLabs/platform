<?php

namespace Tests\Feature\Platform;

use App\Models\Operator;
use App\Models\OperatorDomain;
use App\Models\User;
use App\Tenancy\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_free_subdomain_shows_that_operators_storefront(): void
    {
        $this->makeOperator(['name' => 'Northstar Prizes', 'slug' => 'northstar']);
        $this->makeOperator(['name' => 'Vault Nine', 'slug' => 'vaultnine']);

        $this->get('http://northstar.rafflelabs.test/')->assertOk()->assertSee('Northstar Prizes')->assertDontSee('Vault Nine');
        $this->get('http://vaultnine.rafflelabs.test/')->assertOk()->assertSee('Vault Nine');
    }

    public function test_unknown_or_suspended_storefronts_are_not_served(): void
    {
        Operator::create(['name' => 'Gone', 'slug' => 'gone', 'status' => 'suspended']);
        $this->get('http://nobody.rafflelabs.test/')->assertNotFound();
        $this->get('http://gone.rafflelabs.test/')->assertStatus(503);
    }

    public function test_custom_domain_only_works_once_verified(): void
    {
        $op = $this->makeOperator(['name' => 'Northstar Prizes', 'slug' => 'northstar']);
        $d = OperatorDomain::create(['operator_id' => $op->id, 'host' => 'northstarprizes.co.uk', 'is_primary' => true]);
        $this->get('http://northstarprizes.co.uk/')->assertNotFound();

        $d->update(['verified_at' => now()]);
        $this->get('http://northstarprizes.co.uk/')->assertOk()->assertSee('Northstar Prizes');
        $this->get('http://www.northstarprizes.co.uk/')->assertOk()->assertSee('Northstar Prizes');
    }

    public function test_dashboard_and_marketing_hosts_are_never_storefronts(): void
    {
        $r = app(HostResolver::class);
        $this->assertNull($r->resolve('localhost'));
        $this->assertNull($r->resolve('rafflelabs.test'));
        $this->assertNull($r->resolve('www.rafflelabs.test'));
        $this->assertNull($r->resolve('a.b.rafflelabs.test'));
    }

    public function test_dashboard_lists_only_the_operators_a_user_belongs_to(): void
    {
        $user = User::factory()->create();
        $mine = Operator::create(['name' => 'Mine', 'slug' => 'mine']);
        Operator::create(['name' => 'Theirs', 'slug' => 'theirs']);
        $also = Operator::create(['name' => 'Also mine', 'slug' => 'also-mine']);
        $mine->users()->attach($user, ['role' => 'owner']);
        $also->users()->attach($user, ['role' => 'staff']);

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard')->has('operators', 2)->where('operators.0.name', 'Mine'));
        $this->assertSame('owner', $user->roleAt($mine));
    }

    public function test_someone_with_one_site_goes_straight_to_it(): void
    {
        $user = User::factory()->create();
        Operator::create(['name' => 'Mine', 'slug' => 'mine'])->users()->attach($user, ['role' => 'owner']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/sites/mine');
    }

    public function test_operator_admin_pages_are_platform_admin_only(): void
    {
        $op = Operator::create(['name' => 'Northstar', 'slug' => 'northstar']);
        $this->actingAs(User::factory()->create())->get("/admin/operators/{$op->slug}")->assertForbidden();

        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'staff'])->save();
        $this->actingAs($admin)->get('/admin/operators')->assertOk();
        $this->actingAs($admin)->put("/admin/operators/{$op->slug}", ['status' => 'live', 'billing_model' => 'done_for_you'])->assertSessionHasNoErrors();
        $this->assertSame('done_for_you', $op->fresh()->billing_model);
    }
}
