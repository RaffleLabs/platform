<?php

namespace Tests\Feature\Builder;

use App\Domains\DnsLookup;
use App\Domains\DomainVerifier;
use App\Models\OperatorDomain;
use App\Models\Tenant\Category;
use App\Models\User;
use App\Storefront\Theme;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Storefront\StorefrontTestCase;

class BuilderTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    public function test_the_design_is_saved_and_shown_on_the_storefront(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner)->get('/sites/northstar/design')->assertOk();
        $this->actingAs($this->owner)->post('/sites/northstar/design', [
            'brand' => '#FF3FA4', 'background' => '#f4f5f8', 'cards' => '#ffffff', 'text' => '#14161c', 'muted' => '#646a78',
            'heading_style' => 'condensed', 'body_font' => 'outfit', 'corners' => 'sharp', 'pill_buttons' => '1', 'glow' => '0',
            'logo' => UploadedFile::fake()->image('logo.png', 300, 80),
        ])->assertSessionHasNoErrors();

        $theme = $this->operator->refresh()->theme;
        $this->assertSame('#ff3fa4', $theme['brand']);
        Storage::disk('public')->assertExists($theme['logo_path']);

        $this->get($this->url('/'))->assertOk()->assertSee('--b:#ff3fa4', false)->assertSee('Bebas+Neue', false)->assertSee('--rb:999px', false);
    }

    public function test_bad_colours_are_refused(): void
    {
        $this->actingAs($this->owner)->post('/sites/northstar/design', [
            'brand' => 'red;background:url(x)', 'background' => '#000', 'cards' => '#000', 'text' => '#fff', 'muted' => '#999',
            'heading_style' => 'wide', 'body_font' => 'inter', 'corners' => 'rounded',
        ])->assertSessionHasErrors('brand');
    }

    public function test_the_preview_link_only_changes_the_look(): void
    {
        $design = json_encode(['brand' => '#19d3e0', 'announcement' => 'FREE MONEY', 'background' => 'javascript:alert(1)']);
        $this->actingAs($this->owner)->postJson('/sites/northstar/design/preview', ['design' => $design])->assertUnprocessable();

        $design = json_encode(['brand' => '#19d3e0', 'announcement' => 'FREE MONEY']);
        $url = $this->actingAs($this->owner)->postJson('/sites/northstar/design/preview', ['design' => $design])->assertOk()->json('url');
        $this->assertMatchesRegularExpression('/\?sf_preview=[A-Za-z0-9]{40}$/', $url);
        $token = substr($url, -40);

        $page = $this->get($this->url('/?sf_preview='.$token))->assertOk();
        $page->assertSee('--b:#19d3e0', false)->assertDontSee('FREE MONEY')->assertSee('Design preview');
        $this->get($this->url('/'))->assertDontSee('--b:#19d3e0', false);
        $this->get($this->url('/?sf_preview='.str_repeat('a', 40)))->assertDontSee('--b:#19d3e0', false);
    }

    public function test_a_preview_cannot_be_used_on_another_operators_site(): void
    {
        $other = $this->makeOperator(['name' => 'Vault Nine', 'slug' => 'vaultnine']);
        $url = $this->actingAs($this->owner)->postJson('/sites/northstar/design/preview', ['design' => json_encode(['brand' => '#19d3e0'])])->json('url');
        $this->get('http://vaultnine.rafflelabs.test/?sf_preview='.substr($url, -40))->assertOk()->assertDontSee('--b:#19d3e0', false);
        $this->actingAs($this->owner)->postJson('http://'.config('platform.app_host').'/sites/vaultnine/design/preview', ['design' => '{}'])->assertForbidden();
        $this->assertNotNull($other);
    }

    public function test_sections_are_saved_cleaned_and_shown_in_order(): void
    {
        $sections = [
            ['id' => 'aaaa1111', 'type' => 'text', 'enabled' => true, 'settings' => ['heading' => 'Hello <b>world</b>', 'body' => 'Our story', 'button_link' => 'javascript:alert(1)']],
            ['id' => 'bbbb2222', 'type' => 'faq', 'enabled' => false, 'settings' => ['heading' => 'Hidden questions', 'items' => [['q' => 'Q?', 'a' => 'A.']]]],
            ['id' => 'cccc3333', 'type' => 'banner', 'enabled' => true, 'settings' => ['image' => 'operators/999/sections/x.png']],
            ['id' => 'dddd4444', 'type' => 'nonsense', 'enabled' => true, 'settings' => []],
            ['id' => 'eeee5555', 'type' => 'cta', 'enabled' => true, 'settings' => ['heading' => 'Join the VIP club', 'button_label' => 'Join', 'button_link' => '/competitions']],
        ];
        $this->actingAs($this->owner)->post('/sites/northstar/design', ['design' => json_encode(['sections' => $sections])])->assertSessionHasNoErrors();

        $saved = Theme::for($this->operator->fresh())->sections();
        $this->assertSame(['text', 'faq', 'banner', 'cta'], array_column($saved, 'type'));
        $this->assertSame('', $saved[0]['settings']['button_link']);
        $this->assertEmpty($saved[2]['settings']['image']);

        $page = $this->get($this->url('/'))->assertOk();
        $page->assertSeeInOrder(['Hello world', 'Join the VIP club'])->assertDontSee('<b>world', false)->assertDontSee('Hidden questions')->assertDontSee('javascript:alert', false);
    }

    public function test_section_images_are_uploaded_to_the_operators_folder(): void
    {
        Storage::fake('public');
        $path = $this->actingAs($this->owner)->post('/sites/northstar/design/media', ['image' => UploadedFile::fake()->image('banner.png', 1200, 400)], ['Accept' => 'application/json'])
            ->assertOk()->json('path');
        $this->assertStringStartsWith("operators/{$this->operator->id}/sections/", $path);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($this->owner)->post('/sites/northstar/design', ['design' => json_encode(['sections' => [['id' => 'ffff6666', 'type' => 'banner', 'enabled' => true, 'settings' => ['image' => $path, 'alt' => 'Big summer giveaway']]]])]);
        $this->get($this->url('/'))->assertSee('Big summer giveaway');
    }

    public function test_site_details_appear_on_the_free_entry_page_and_footer(): void
    {
        $this->actingAs($this->owner)->put('/sites/northstar/settings/site', [
            'name' => 'Northstar Prizes', 'legal_name' => 'Northstar Prizes Ltd', 'company_number' => '12345678',
            'postal_address' => "1 High Street\nBristol\nBS1 1AA", 'contact_email' => 'hello@northstar.test',
            'announcement' => '', 'socials' => ['instagram' => 'https://instagram.com/northstar'],
        ])->assertSessionHasNoErrors();

        $this->get($this->url('/postal-entry'))->assertSee('Northstar Prizes Ltd')->assertSee('BS1 1AA');
        $this->get($this->url('/'))->assertSee('Company no. 12345678')->assertSee('instagram.com/northstar')
            ->assertDontSee(Theme::DEFAULTS['announcement']);
    }

    public function test_categories_can_be_managed(): void
    {
        $this->actingAs($this->owner)->post('/sites/northstar/categories', ['name' => 'Cars'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/sites/northstar/categories', ['name' => 'Cars'])->assertSessionHasNoErrors();
        $slugs = $this->inOperator($this->operator, fn () => Category::orderBy('id')->pluck('slug')->all());
        $this->assertSame(['cars', 'cars-2'], $slugs);
    }

    public function test_owners_manage_the_team_and_a_site_always_keeps_an_owner(): void
    {
        Notification::fake();
        $this->actingAs($this->owner)->post('/sites/northstar/settings/team', ['name' => 'Kim', 'email' => 'kim@northstar.test', 'role' => 'admin'])->assertSessionHasNoErrors();
        $kim = User::where('email', 'kim@northstar.test')->firstOrFail();
        $this->assertSame('admin', $kim->roleAt($this->operator));
        Notification::assertSentTo($kim, ResetPassword::class);

        // Admins can't manage the team.
        $this->actingAs($kim)->post('/sites/northstar/settings/team', ['name' => 'X', 'email' => 'x@x.test', 'role' => 'owner'])->assertForbidden();

        // The only owner can't step down or be removed.
        $this->actingAs($this->owner)->put("/sites/northstar/settings/team/{$this->owner->id}", ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->actingAs($this->owner)->delete("/sites/northstar/settings/team/{$this->owner->id}")->assertSessionHasErrors('role');
        $this->actingAs($this->owner)->delete("/sites/northstar/settings/team/{$kim->id}")->assertSessionHasNoErrors();
        $this->assertNull($kim->roleAt($this->operator));
    }

    public function test_a_custom_domain_connects_once_its_dns_points_here(): void
    {
        config(['platform.domains.cname_target' => 'sites.rafflelabs.co.uk', 'platform.domains.ips' => ['203.0.113.10']]);
        $dns = new class implements DnsLookup
        {
            public array $cnames = [];

            public array $a = [];

            public function cnames(string $host): array
            {
                return $this->cnames[$host] ?? [];
            }

            public function addresses(string $host): array
            {
                return $this->a[$host] ?? [];
            }
        };
        $this->app->instance(DnsLookup::class, $dns);

        $this->actingAs($this->owner)->post('/sites/northstar/settings/domains', ['host' => 'https://WWW.NorthstarPrizes.co.uk/'])->assertSessionHasNoErrors();
        $domain = OperatorDomain::where('host', 'www.northstarprizes.co.uk')->firstOrFail();
        $this->assertNull($domain->verified_at);
        $this->assertSame([['type' => 'CNAME', 'name' => 'www', 'value' => 'sites.rafflelabs.co.uk']], DomainVerifier::records($domain->host));
        $this->assertSame('A', DomainVerifier::records('northstarprizes.co.uk')[0]['type']);
        $this->get('http://www.northstarprizes.co.uk/')->assertNotFound();

        $dns->cnames['www.northstarprizes.co.uk'] = ['sites.rafflelabs.co.uk'];
        $this->actingAs($this->owner)->post("http://localhost/sites/northstar/settings/domains/{$domain->id}/verify")->assertRedirect();
        $this->assertNotNull($domain->refresh()->verified_at);
        $this->assertTrue($domain->is_primary);

        $this->get('http://www.northstarprizes.co.uk/')->assertOk()->assertSee('Northstar Prizes');
        $this->get('http://localhost/tls/allowed?domain=www.northstarprizes.co.uk')->assertOk();
        $this->get('http://localhost/tls/allowed?domain=northstar.rafflelabs.test')->assertOk();
        $this->get('http://localhost/tls/allowed?domain=evil.example.com')->assertNotFound();
        $this->assertSame('https://www.northstarprizes.co.uk/competitions/x', $this->operator->refresh()->url('/competitions/x'));
    }

    public function test_rafflelabs_addresses_cannot_be_added_as_custom_domains(): void
    {
        $this->actingAs($this->owner)->post('/sites/northstar/settings/domains', ['host' => 'other.rafflelabs.test'])->assertSessionHasErrors('host');
        $this->actingAs($this->owner)->post('/sites/northstar/settings/domains', ['host' => 'not a domain'])->assertSessionHasErrors('host');
    }

    public function test_going_live_needs_details_a_competition_and_live_payments(): void
    {
        $this->operator->forceFill(['status' => 'onboarding'])->save();
        $this->actingAs($this->owner)->post('/sites/northstar/setup/go-live')->assertSessionHasErrors('go_live');

        $this->operator->forceFill([
            'legal_name' => 'Northstar Ltd', 'postal_address' => '1 High St', 'contact_email' => 'a@b.test',
            'payment_provider' => 'cashflows', 'payment_settings' => ['configuration_id' => 'c', 'api_key' => 'k', 'environment' => 'production'],
        ])->save();
        $this->competition();

        $this->actingAs($this->owner)->post('/sites/northstar/setup/go-live')->assertRedirect('/sites/northstar');
        $this->assertSame('live', $this->operator->refresh()->status);
        $this->assertNotNull($this->operator->went_live_at);
        $this->get($this->url('/'))->assertDontSee('noindex', false);
    }

    public function test_paused_sites_are_unavailable(): void
    {
        $this->operator->forceFill(['status' => 'paused'])->save();
        $this->get($this->url('/'))->assertStatus(503);
    }
}
