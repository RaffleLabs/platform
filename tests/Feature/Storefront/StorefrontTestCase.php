<?php

namespace Tests\Feature\Storefront;

use App\Competitions\PublishCompetition;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

abstract class StorefrontTestCase extends TestCase
{
    use RefreshDatabase, WithOperators;

    protected Operator $operator;

    protected string $site = 'http://northstar.rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = $this->makeOperator(['contact_email' => 'hello@northstar.test']);
    }

    /**
     * A published competition. $prizes: [kind, name, value pence, quantity, type].
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0:string,1:string,2:int,3:int,4?:string}>  $prizes
     */
    protected function competition(array $attributes = [], array $prizes = [['end', 'Car', 4_000_000, 1]]): Competition
    {
        return $this->inOperator($this->operator, function () use ($attributes, $prizes) {
            $c = Competition::create($attributes + [
                'title' => 'Win a car', 'slug' => 'win-a-car', 'ticket_price_pence' => 199,
                'max_tickets' => 1000, 'closes_at' => now()->addDays(3),
            ]);
            foreach ($prizes as $i => $p) {
                $c->prizes()->create(['kind' => $p[0], 'name' => $p[1], 'value_pence' => $p[2], 'quantity' => $p[3], 'prize_type' => $p[4] ?? 'item', 'position' => $i]);
            }
            app(PublishCompetition::class)($c);

            return $c->refresh();
        });
    }

    protected function customer(array $attributes = []): Customer
    {
        return $this->inOperator($this->operator, fn () => Customer::create($attributes + [
            'first_name' => 'Alex', 'last_name' => 'Smith', 'email' => 'alex@example.com',
            'password' => 'password123', 'date_of_birth' => '1990-01-01',
        ]));
    }

    protected function signIn(Customer $customer): static
    {
        return $this->actingAs($customer, 'customer');
    }

    protected function url(string $path): string
    {
        return $this->site.$path;
    }
}
