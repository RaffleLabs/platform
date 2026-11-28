<?php

namespace Tests\Feature\Platform;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Operator;
use App\Tenancy\CurrentOperator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantThing extends Model
{
    use BelongsToOperator;

    protected $table = 'tenant_things';

    protected $guarded = [];
}

class BelongsToOperatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_are_stamped_and_isolated_per_operator(): void
    {
        Schema::create('tenant_things', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operator_id');
            $t->string('name');
            $t->timestamps();
        });
        $a = Operator::create(['name' => 'A', 'slug' => 'a']);
        $b = Operator::create(['name' => 'B', 'slug' => 'b']);
        $current = app(CurrentOperator::class);

        $current->set($a);
        TenantThing::create(['name' => 'a1']);
        $current->set($b);
        TenantThing::create(['name' => 'b1']);
        TenantThing::create(['name' => 'b2']);

        $this->assertSame(['b1', 'b2'], TenantThing::orderBy('name')->pluck('name')->all());
        $current->set($a);
        $this->assertSame(['a1'], TenantThing::pluck('name')->all());
        $this->assertSame($a->id, TenantThing::first()->operator_id);

        $current->set(null); // super-admin context sees everything
        $this->assertSame(3, TenantThing::count());
    }
}
