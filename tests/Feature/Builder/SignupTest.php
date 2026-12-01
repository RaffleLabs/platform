<?php

namespace Tests\Feature\Builder;

use App\Models\Operator;
use App\Models\Plan;
use App\Models\User;
use App\Tenancy\OperatorDatabase;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_the_sign_up_page_lists_the_live_plans(): void
    {
        $this->get('/get-started')->assertOk()->assertInertia(fn (Assert $p) => $p->component('onboarding/start')->has('plans', 1));
    }

    public function test_the_address_check_says_what_is_wrong(): void
    {
        Operator::create(['name' => 'Taken', 'slug' => 'taken']);
        $this->getJson('/get-started/address?slug=taken')->assertJson(['available' => false, 'message' => 'That address is taken.']);
        $this->getJson('/get-started/address?slug=www')->assertJson(['available' => false]);
        $this->getJson('/get-started/address?slug=northstar-prizes')->assertJson(['available' => true]);
    }

    public function test_a_new_business_gets_an_account_a_site_and_a_database(): void
    {
        $this->post('/get-started', [
            'business_name' => 'Northstar Prizes', 'slug' => 'northstar-prizes', 'plan' => 'platform',
            'name' => 'Sam Turner', 'email' => 'Sam@Northstar.test', 'password' => 'correct-horse', 'password_confirmation' => 'correct-horse', 'terms' => '1',
        ])->assertRedirect('/sites/northstar-prizes/setup');

        $operator = Operator::where('slug', 'northstar-prizes')->firstOrFail();
        $user = User::where('email', 'sam@northstar.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('owner', $user->roleAt($operator));
        $this->assertSame('onboarding', $operator->status);
        $this->assertSame(Plan::where('key', 'platform')->value('id'), $operator->plan_id);
        $this->assertTrue($operator->hasDatabase());

        $this->get('/sites/northstar-prizes/setup')->assertOk()->assertInertia(fn (Assert $p) => $p->component('operator/setup')->has('steps', 5));
        $this->get('http://northstar-prizes.rafflelabs.test/')->assertOk()->assertSee('this site isn’t live yet')->assertSee('noindex', false);
        app(OperatorDatabase::class)->drop($operator);
    }

    public function test_a_signed_in_user_can_add_another_site(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/get-started', ['business_name' => 'Second', 'slug' => 'second-site', 'terms' => '1'])
            ->assertRedirect('/sites/second-site/setup');
        $operator = Operator::where('slug', 'second-site')->firstOrFail();
        $this->assertSame('owner', $user->roleAt($operator));
        app(OperatorDatabase::class)->drop($operator);
    }

    public function test_existing_emails_and_bad_addresses_are_refused(): void
    {
        User::factory()->create(['email' => 'sam@northstar.test']);
        $this->post('/get-started', [
            'business_name' => 'X', 'slug' => 'admin', 'name' => 'Sam', 'email' => 'sam@northstar.test',
            'password' => 'correct-horse', 'password_confirmation' => 'correct-horse',
        ])->assertSessionHasErrors(['slug', 'email', 'terms']);
        $this->assertSame(0, Operator::count());
    }
}
