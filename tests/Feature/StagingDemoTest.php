<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class StagingDemoTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_an_existing_account_becomes_super_admin_and_owner_of_the_demo_site(): void
    {
        $user = User::factory()->create(['email' => 'liam@example.com']);

        $this->artisan('platform:demo', ['email' => 'liam@example.com'])->assertSuccessful();

        $this->assertSame('owner', $user->fresh()->platform_role);
        $operator = Operator::where('slug', 'northstar')->sole();
        $this->assertSame('owner', $operator->users()->whereKey($user->id)->sole()->pivot->role);
        $this->assertSame(5, $this->inOperator($operator, fn () => Competition::count()));

        $this->artisan('platform:demo', ['email' => 'liam@example.com'])->assertSuccessful(); // safe to run again
        $this->assertSame(5, $this->inOperator($operator, fn () => Competition::count()));
    }

    public function test_it_needs_an_account_that_exists(): void
    {
        $this->artisan('platform:demo', ['email' => 'nobody@example.com'])->assertFailed();
        $this->assertSame(0, Operator::count());
    }
}
