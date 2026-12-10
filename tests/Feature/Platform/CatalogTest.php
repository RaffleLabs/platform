<?php

namespace Tests\Feature\Platform;

use App\Models\Addon;
use App\Models\AuditLog;
use App\Models\Package;
use App\Models\Plan;
use App\Models\User;
use App\Pricing\Catalog;
use App\Pricing\Money;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    private function admin(): User
    {
        return tap(User::factory()->create())->forceFill(['platform_role' => 'owner'])->save() ? User::latest('id')->first() : null;
    }

    public function test_money_parses_and_formats(): void
    {
        $this->assertSame(199500, Money::parse('£1,995'));
        $this->assertSame(249, Money::parse('2.49'));
        $this->assertNull(Money::parse(''));
        $this->assertSame('£1,995', Money::format(199500));
        $this->assertSame('£2.49', Money::format(249));
        $this->assertSame('25p', Money::format(25));
        $this->assertSame('Price coming soon', Money::format(null));
    }

    public function test_seeded_catalogue_has_the_build_packages_and_one_plan_with_four_setup_options(): void
    {
        $c = app(Catalog::class)->public();
        $this->assertSame(['platform'], array_column($c['plans'], 'key'));
        $this->assertSame('£80', $c['plans'][0]['monthly_price']);
        $this->assertSame('10p', $c['plans'][0]['per_order_fee']);
        $this->assertSame(['starter', 'growth', 'bespoke', 'diy', 'we_build', 'bespoke_design', 'bespoke_build'], array_column($c['packages'], 'key'));
        $this->assertSame(['build', 'build', 'build', 'platform', 'platform', 'platform', 'platform'], array_column($c['packages'], 'kind'));
        $this->assertSame('£1,995', collect($c['packages'])->firstWhere('key', 'starter')['setup_price']);
        $this->assertSame('£2,999', collect($c['packages'])->firstWhere('key', 'growth')['was_price']);
        $this->assertSame('£99', collect($c['packages'])->firstWhere('key', 'growth')['hosting_monthly']);
        $this->assertSame('0p', collect($c['packages'])->firstWhere('key', 'growth')['per_order_fee']);
        $this->assertSame('£1,000', collect($c['addons'])->firstWhere('key', 'rmg_licensing')['price']);
        $this->assertSame(0, collect($c['packages'])->firstWhere('key', 'diy')['setup_price_pence']);
        $this->assertSame('£1,750', collect($c['packages'])->firstWhere('key', 'we_build')['setup_price']);
        $this->assertSame('£3,999', collect($c['packages'])->firstWhere('key', 'bespoke_design')['setup_price']);
        $this->assertSame('Let’s talk', collect($c['packages'])->firstWhere('key', 'bespoke_build')['setup_price']);
    }

    public function test_reseeding_never_overwrites_an_edited_price(): void
    {
        Plan::where('key', 'platform')->update(['monthly_price_pence' => 4900]);
        $this->seed(CatalogSeeder::class);
        $this->assertSame(4900, Plan::where('key', 'platform')->value('monthly_price_pence'));
    }

    public function test_only_platform_admins_can_see_or_change_prices(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/catalog')->assertForbidden();
        $plan = Plan::where('key', 'platform')->first();
        $this->actingAs($user)->put("/admin/catalog/plans/{$plan->id}", ['name' => 'RaffleLabs Platform', 'is_active' => true, 'monthly_price' => '1'])->assertForbidden();
        $this->assertSame(8000, $plan->fresh()->monthly_price_pence);
    }

    public function test_admin_changes_a_plan_price_and_it_shows_everywhere_with_an_audit_entry(): void
    {
        $admin = $this->admin();
        app(Catalog::class)->public(); // warm the cache
        $plan = Plan::where('key', 'platform')->first();

        $this->actingAs($admin)->put("/admin/catalog/plans/{$plan->id}", [
            'name' => 'RaffleLabs Platform', 'is_active' => true, 'monthly_price' => '£49.99', 'per_order_fee' => '0.05', 'features' => ['Everything'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(4999, $plan->fresh()->monthly_price_pence);
        $this->assertSame('£49.99', collect(app(Catalog::class)->public()['plans'])->firstWhere('key', 'platform')['monthly_price']);
        $this->getJson('http://rafflelabs.test/api/pricing')->assertOk()->assertJsonPath('plans.0.monthly_price', '£49.99');

        $log = AuditLog::latest('id')->first();
        $this->assertSame('Plan.updated', $log->action);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEquals(['from' => 8000, 'to' => 4999], $log->changes['monthly_price_pence']);
    }

    public function test_admin_edits_package_and_addon_prices_and_can_clear_them(): void
    {
        $admin = $this->admin();
        $pkg = Package::where('key', 'we_build')->first();
        $this->actingAs($admin)->put("/admin/catalog/packages/{$pkg->id}", ['name' => 'We build it', 'is_active' => true, 'setup_price' => '2,195', 'hosting_monthly' => '99'])->assertSessionHasNoErrors();
        $this->assertSame(219500, $pkg->fresh()->setup_price_pence);

        $addon = Addon::where('key', 'extra_game')->first();
        $this->actingAs($admin)->put("/admin/catalog/addons/{$addon->id}", ['name' => 'Extra game', 'is_active' => true, 'price' => '', 'billing' => 'one_off'])->assertSessionHasNoErrors();
        $this->assertNull($addon->fresh()->price_pence);
        $this->assertSame('Quoted', collect(app(Catalog::class)->public()['addons'])->firstWhere('key', 'extra_game')['price']);
    }

    public function test_bad_amounts_are_rejected(): void
    {
        $admin = $this->admin();
        $plan = Plan::first();
        $this->actingAs($admin)->put("/admin/catalog/plans/{$plan->id}", ['name' => 'X', 'is_active' => true, 'monthly_price' => 'ten pounds'])->assertSessionHasErrors('monthly_price');
        $this->actingAs($admin)->put("/admin/catalog/plans/{$plan->id}", ['name' => 'X', 'is_active' => true, 'monthly_price' => '-5'])->assertSessionHasErrors('monthly_price');
    }

    public function test_admin_can_add_a_new_addon(): void
    {
        $this->actingAs($this->admin())->post('/admin/catalog/addons', ['key' => 'sms_pack', 'name' => 'SMS pack', 'is_active' => true, 'price' => '20', 'billing' => 'monthly'])->assertSessionHasNoErrors();
        $this->assertSame('£20/month', collect(app(Catalog::class)->public()['addons'])->firstWhere('key', 'sms_pack')['price']);
    }
}
