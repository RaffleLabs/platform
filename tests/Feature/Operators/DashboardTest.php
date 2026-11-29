<?php

namespace Tests\Feature\Operators;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Winner;
use App\Models\User;
use App\Operators\Dashboard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    private Operator $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = $this->makeOperator();
        // A Saturday afternoon in December (GMT, so UK time = UTC).
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:00:00', 'UTC'));
    }

    private function order(Customer $customer, int $pence, string $at, string $status = 'fulfilled', int $discount = 0): Order
    {
        return Order::forceCreate([
            'reference' => 'ORD-'.fake()->unique()->numerify('######'), 'customer_id' => $customer->id, 'status' => $status,
            'subtotal_pence' => $pence, 'discount_pence' => $discount, 'total_pence' => $pence - $discount, 'gateway' => 'test',
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function customer(string $at = '2026-11-01 10:00:00'): Customer
    {
        $c = Customer::create(['first_name' => 'Priya', 'last_name' => 'Shah', 'email' => fake()->unique()->safeEmail(), 'password' => 'x', 'date_of_birth' => '1990-01-01']);
        $c->forceFill(['created_at' => $at])->save();

        return $c;
    }

    public function test_today_is_compared_with_the_same_day_last_week(): void
    {
        $data = $this->inOperator($this->operator, function () {
            $c = $this->customer();
            $this->order($c, 1500, '2026-12-12 09:00:00');
            $this->order($c, 2500, '2026-12-12 14:30:00', discount: 500); // takings are after discount
            $this->order($c, 9999, '2026-12-12 14:40:00', 'failed');        // not takings
            $this->order($c, 2000, '2026-12-05 10:00:00');                  // last Saturday, before 3pm
            $this->order($c, 7000, '2026-12-05 18:00:00');                  // last Saturday, after 3pm: not compared yet

            return (new Dashboard($this->operator))->toArray();
        });

        $takings = collect($data['kpis'])->firstWhere('key', 'takings');
        $this->assertSame(3500, $takings['value']);
        $this->assertSame(75, $takings['change']);
        $this->assertSame('+75% vs last Saturday', $takings['note']);
        $this->assertCount(14, $takings['spark']);

        $orders = collect($data['kpis'])->firstWhere('key', 'orders');
        $this->assertSame(2, $orders['value']);

        $this->assertCount(14, $data['series']['d14']);
        $this->assertSame(3500, end($data['series']['d14'])['pence']);
        $this->assertCount(12, $data['series']['m12']);
        $this->assertSame(3500 + 2000 + 7000, end($data['series']['m12'])['pence']);
    }

    public function test_it_lists_what_needs_doing_and_recent_activity(): void
    {
        $data = $this->inOperator($this->operator, function () {
            $c = $this->customer('2026-12-12 12:00:00');
            $this->order($c, 1000, '2026-12-12 13:00:00');
            $this->order($c, 1000, '2026-12-12 14:00:00', 'failed');
            $competition = Competition::create(['title' => 'Rolex', 'slug' => 'rolex', 'ticket_price_pence' => 100, 'max_tickets' => 100]);
            Winner::create([
                'competition_id' => $competition->id, 'verity_winner_id' => 1, 'kind' => 'end', 'ticket_number' => 7, 'owner_ref' => 'customer:'.$c->id,
                'customer_id' => $c->id, 'prize_name' => 'Rolex Submariner', 'prize_value_pence' => 1_000_000, 'display_name' => 'Priya S.', 'won_at' => now()->subMinutes(5),
            ]);

            return (new Dashboard($this->operator))->toArray();
        });

        $kinds = collect($data['needs'])->pluck('kind')->all();
        $this->assertContains('winner', $kinds);
        $this->assertContains('failed', $kinds);
        $this->assertSame('Priya S.', $data['activity'][0]['who']);
        $this->assertStringContainsString('won Rolex Submariner', $data['activity'][0]['what']);
        $this->assertSame(['win', 'order', 'join'], array_column($data['activity'], 'kind'));

        $profit = collect($data['kpis'])->firstWhere('key', 'profit');
        $this->assertSame(1000 - 1_000_000, $profit['value']);
        $this->assertSame('down', $profit['trend']);
    }

    public function test_a_new_site_is_told_to_create_its_first_competition(): void
    {
        $data = $this->inOperator($this->operator, fn () => (new Dashboard($this->operator))->toArray());

        $this->assertSame('draft', $data['needs'][0]['kind']);
        $this->assertSame('Create your first competition', $data['needs'][0]['title']);
        $this->assertSame([], $data['ending']);
        $this->assertSame(0, collect($data['kpis'])->firstWhere('key', 'takings')['value']);
    }

    public function test_the_dashboard_page_greets_the_user_by_first_name(): void
    {
        $owner = User::factory()->create(['name' => 'Liam O’Leary']);
        $this->operator->users()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($owner)->get("/sites/{$this->operator->slug}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator/overview')->where('firstName', 'Liam')->has('dashboard.kpis', 4)
                ->where('site.counts.winners', 0));
    }
}
