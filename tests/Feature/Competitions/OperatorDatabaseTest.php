<?php

namespace Tests\Feature\Competitions;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\User;
use App\Tenancy\OperatorDatabase;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class OperatorDatabaseTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_provisioning_creates_a_database_with_the_competition_and_verity_tables(): void
    {
        if (config('platform.operator_database.driver') !== 'sqlite') {
            $this->markTestSkipped('Checks the SQLite files; MySQL databases are covered by the rest of the suite.');
        }
        $operator = Operator::create(['name' => 'Northstar', 'slug' => 'northstar']);
        app(OperatorDatabase::class)->provision($operator);

        $this->assertNotNull($operator->refresh()->database_provisioned_at);
        $this->assertFileExists(app(OperatorDatabase::class)->sqlitePath($operator));
        $this->inOperator($operator, function () {
            $this->assertTrue(Schema::hasTable('competitions'));
            $this->assertTrue(Schema::hasTable('verity_competitions'));
            $this->assertTrue(Schema::hasTable('verity_audit_events'));
        });

        // Running it again is safe (nothing to migrate).
        app(OperatorDatabase::class)->provision($operator);
    }

    public function test_the_central_database_never_gets_verity_tables(): void
    {
        $this->assertTrue(Schema::hasTable('operators'));
        $this->assertFalse(Schema::hasTable('verity_competitions'));
        $this->assertFalse(Schema::hasTable('competitions'));
    }

    public function test_each_operator_only_sees_its_own_competitions(): void
    {
        $a = $this->makeOperator(['slug' => 'alpha', 'name' => 'Alpha']);
        $b = $this->makeOperator(['slug' => 'beta', 'name' => 'Beta']);

        $this->inOperator($a, fn () => Competition::create(['title' => 'Alpha car', 'slug' => 'alpha-car']));
        $this->inOperator($b, fn () => Competition::create(['title' => 'Beta watch', 'slug' => 'beta-watch']));

        $this->assertSame(['Alpha car'], $this->inOperator($a, fn () => Competition::pluck('title')->all()));
        $this->assertSame(['Beta watch'], $this->inOperator($b, fn () => Competition::pluck('title')->all()));
    }

    public function test_platform_models_stay_on_the_central_database_inside_an_operator(): void
    {
        $operator = $this->makeOperator();
        $central = config('platform.central_connection');

        $this->inOperator($operator, function () use ($central) {
            $this->assertSame('operator', DB::getDefaultConnection());
            $this->assertSame($central, (new User)->getConnectionName());
            $this->assertSame(1, Operator::count());
        });
        $this->assertSame($central, DB::getDefaultConnection());
    }

    public function test_switching_nests_and_restores(): void
    {
        $a = $this->makeOperator(['slug' => 'alpha']);
        $b = $this->makeOperator(['slug' => 'beta']);
        $this->inOperator($a, fn () => Competition::create(['title' => 'A', 'slug' => 'a']));

        $this->inOperator($a, function () use ($b) {
            $this->inOperator($b, fn () => $this->assertSame(0, Competition::count()));
            $this->assertSame(1, Competition::count()); // back in alpha
        });
    }

    public function test_super_admin_can_set_up_an_operator_with_its_owner(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();

        $this->actingAs($admin)->post('/admin/operators', [
            'name' => 'Vault Nine', 'slug' => 'vault-nine', 'billing_model' => 'done_for_you',
            'owner_name' => 'Jo Bloggs', 'owner_email' => 'Jo@VaultNine.test',
        ])->assertRedirect('/admin/operators/vault-nine');

        $operator = Operator::where('slug', 'vault-nine')->firstOrFail();
        $owner = User::where('email', 'jo@vaultnine.test')->firstOrFail();
        $this->assertSame('owner', $owner->roleAt($operator));
        $this->assertTrue($operator->hasDatabase());
        Notification::assertSentTo($owner, ResetPassword::class);
    }

    public function test_reserved_and_taken_addresses_are_refused(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        Operator::create(['name' => 'Taken', 'slug' => 'taken']);
        $base = ['name' => 'X', 'billing_model' => 'monthly', 'owner_name' => 'X', 'owner_email' => 'x@x.test'];

        $this->actingAs($admin)->post('/admin/operators', $base + ['slug' => 'app'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/operators', $base + ['slug' => 'taken'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/operators', $base + ['slug' => 'Bad Name!'])->assertSessionHasErrors('slug');
    }
}
