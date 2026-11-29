<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Order;

class DemoOrdersTest extends StorefrontTestCase
{
    public function test_demo_orders_go_through_the_normal_checkout_into_verity(): void
    {
        $this->competition();

        $this->artisan('platform:demo-orders', ['operator' => $this->operator->slug, '--count' => 3])->assertSuccessful();

        $this->inOperator($this->operator, function () {
            $this->assertSame(3, Order::where('status', 'fulfilled')->count());
            $this->assertSame(0, Order::whereHas('lines', fn ($q) => $q->where('status', '!=', 'entered'))->count());
            $this->assertNotNull(Order::first()->lines()->first()->entry_reference);
        });
    }

    public function test_demo_orders_refuse_a_site_taking_real_payments(): void
    {
        $this->operator->forceFill(['payment_provider' => 'cashflows'])->save();

        $this->artisan('platform:demo-orders', ['operator' => $this->operator->slug])->assertFailed();
    }
}
