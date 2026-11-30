<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Order;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class OperatorStoreAdminTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    public function test_orders_and_customers_are_listed_for_the_team(): void
    {
        $customer = $this->customer(['marketing_opt_in' => true]);
        $order = $this->inOperator($this->operator, fn () => Order::create([
            'reference' => 'ABC-123456', 'customer_id' => $customer->id, 'status' => 'fulfilled', 'subtotal_pence' => 500, 'total_pence' => 500,
        ]));

        $this->actingAs($this->owner)->get('/sites/northstar/orders?q=alex')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('operator/orders/index')->where('orders.data.0.reference', 'ABC-123456'));
        $this->actingAs($this->owner)->get('/sites/northstar/orders/ABC-123456')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('operator/orders/show'));
        $this->actingAs($this->owner)->get('/sites/northstar/customers')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('operator/customers/index')->where('customers.data.0.spent_pence', 500));
        $this->actingAs($this->owner)->get("/sites/northstar/customers/{$customer->id}")->assertOk();

        $csv = $this->actingAs($this->owner)->get('/sites/northstar/customers-marketing.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('alex@example.com', $csv);
        $this->assertSame('fulfilled', $order->status);
    }

    public function test_credit_can_be_adjusted_with_a_note(): void
    {
        $customer = $this->customer();
        $this->actingAs($this->owner)->post("/sites/northstar/customers/{$customer->id}/credit", ['direction' => 'add', 'amount' => '5', 'note' => 'Sorry for the delay'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post("/sites/northstar/customers/{$customer->id}/credit", ['direction' => 'remove', 'amount' => '50', 'note' => 'Too much'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(500, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));
    }

    public function test_payment_settings_keep_the_api_key_secret(): void
    {
        $this->operator->forceFill(['status' => 'onboarding'])->save();
        $this->actingAs($this->owner)->put('/sites/northstar/settings/payments', ['provider' => 'cashflows', 'environment' => 'integration'])
            ->assertSessionHasErrors(['configuration_id', 'api_key']);
        $this->actingAs($this->owner)->put('/sites/northstar/settings/payments', ['provider' => 'cashflows', 'environment' => 'integration', 'configuration_id' => 'CFG', 'api_key' => 'sk_secret'])
            ->assertSessionHasNoErrors();

        $this->operator->refresh();
        $this->assertSame('cashflows', $this->operator->payment_provider);
        $this->assertSame('sk_secret', $this->operator->payment_settings['api_key']);
        $this->assertStringNotContainsString('sk_secret', (string) $this->operator->getRawOriginal('payment_settings')); // encrypted at rest

        $page = $this->actingAs($this->owner)->get('/sites/northstar/settings/payments')->assertOk();
        $this->assertStringNotContainsString('sk_secret', $page->getContent());

        // Saving again without a key keeps the saved one.
        $this->actingAs($this->owner)->put('/sites/northstar/settings/payments', ['provider' => 'cashflows', 'environment' => 'production', 'configuration_id' => 'CFG'])->assertSessionHasNoErrors();
        $this->assertSame('sk_secret', $this->operator->refresh()->payment_settings['api_key']);

        // Once live, the site can't go back to taking test payments.
        $this->operator->forceFill(['status' => 'live'])->save();
        $this->actingAs($this->owner)->put('/sites/northstar/settings/payments', ['provider' => 'test', 'environment' => 'production'])->assertSessionHasErrors('provider');
        $this->actingAs($this->owner)->put('/sites/northstar/settings/payments', ['provider' => 'cashflows', 'environment' => 'integration', 'configuration_id' => 'CFG'])->assertSessionHasErrors('provider');
        $this->assertSame('production', $this->operator->refresh()->payment_settings['environment']);
    }

    public function test_staff_cannot_change_payments_or_credit(): void
    {
        $staff = User::factory()->create();
        $this->operator->users()->attach($staff->id, ['role' => 'staff']);
        $customer = $this->customer();

        $this->actingAs($staff)->get('/sites/northstar/orders')->assertOk();
        $this->actingAs($staff)->get('/sites/northstar/settings/payments')->assertForbidden();
        $this->actingAs($staff)->post("/sites/northstar/customers/{$customer->id}/credit", ['direction' => 'add', 'amount' => '5', 'note' => 'x'])->assertForbidden();
    }
}
