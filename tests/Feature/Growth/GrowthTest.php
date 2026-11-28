<?php

namespace Tests\Feature\Growth;

use App\Customers\Wallet;
use App\Models\PlatformFee;
use App\Models\Tenant\Customer;
use App\Models\Tenant\DiscountCode;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Orders\TicketPricing;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Storefront\StorefrontTestCase;

class GrowthTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_bundles_and_sale_prices_give_the_cheapest_price(): void
    {
        $c = $this->competition(['ticket_price_pence' => 100]);
        $this->inOperator($this->operator, function () use ($c) {
            $c->update(['bundles' => [['quantity' => 5, 'price_pence' => 400], ['quantity' => 12, 'price_pence' => 900]]]);
            $this->assertSame(300, TicketPricing::linePence($c, 3));
            $this->assertSame(400, TicketPricing::linePence($c, 5));
            $this->assertSame(900, TicketPricing::linePence($c, 12));
            $this->assertSame(800 + 100, TicketPricing::linePence($c, 11)); // two fives and a single beats twelve
            $this->assertSame(900 + 400, TicketPricing::linePence($c, 17));

            $c->update(['sale_price_pence' => 50, 'sale_ends_at' => now()->addDay()]);
            $this->assertSame(50, TicketPricing::unitPence($c));
            $this->assertSame([], TicketPricing::bundles($c)); // no longer a saving at 50p each
            $this->assertSame(250, TicketPricing::linePence($c, 5));

            $c->update(['sale_ends_at' => now()->subMinute()]);
            $this->assertSame(100, TicketPricing::unitPence($c));
        });
    }

    public function test_the_basket_charges_the_bundle_price(): void
    {
        $c = $this->competition(['ticket_price_pence' => 100, 'bundles' => [['quantity' => 10, 'price_pence' => 800]]]);
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($customer, 5000, 'adjustment'));
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 10]);
        $this->get($this->url('/basket'))->assertSee('£8')->assertSee('Multi-buy and sale savings');
        $this->post($this->url('/checkout'), ['terms' => '1']);

        $order = $this->inOperator($this->operator, fn () => Order::with('lines')->sole());
        $this->assertSame([800, 800, 'fulfilled'], [$order->subtotal_pence, $order->lines[0]->total_pence, $order->status]);
    }

    public function test_discount_codes_apply_their_rules(): void
    {
        $c = $this->competition(['ticket_price_pence' => 200]);
        $other = $this->competition(['title' => 'Other', 'slug' => 'other']);
        $customer = $this->customer();
        $this->inOperator($this->operator, function () use ($other) {
            DiscountCode::create(['code' => 'TENOFF', 'type' => 'percent', 'value' => 10]);
            DiscountCode::create(['code' => 'BIGSPEND', 'type' => 'fixed', 'value' => 500, 'min_spend_pence' => 2000]);
            DiscountCode::create(['code' => 'OTHERONLY', 'type' => 'fixed', 'value' => 100, 'competition_id' => $other->id]);
            DiscountCode::create(['code' => 'GONE', 'type' => 'fixed', 'value' => 100, 'ends_at' => now()->subDay()]);
        });

        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 5]); // £10
        $this->post($this->url('/basket/discount'), ['code' => 'bigspend'])->assertSessionHasErrors(['discount' => 'Spend £20 or more to use that code.']);
        $this->post($this->url('/basket/discount'), ['code' => 'OTHERONLY'])->assertSessionHasErrors('discount');
        $this->post($this->url('/basket/discount'), ['code' => 'GONE'])->assertSessionHasErrors(['discount' => 'That code has expired.']);
        $this->post($this->url('/basket/discount'), ['code' => 'nope'])->assertSessionHasErrors(['discount' => 'We don’t recognise that code.']);
        $this->post($this->url('/basket/discount'), ['code' => 'tenoff'])->assertSessionHasNoErrors();
        $this->get($this->url('/checkout'))->assertSee('Code TENOFF')->assertSee('£9');

        $this->post($this->url('/checkout'), ['terms' => '1']);
        $order = $this->inOperator($this->operator, fn () => Order::sole());
        $this->assertSame([1000, 100, 900], [$order->subtotal_pence, $order->discount_pence, $order->total_pence]);
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        $this->assertSame(1, $this->inOperator($this->operator, fn () => DiscountCode::where('code', 'TENOFF')->value('uses')));
        // Once per customer.
        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/basket/discount'), ['code' => 'TENOFF'])->assertSessionHasErrors(['discount' => 'You’ve already used that code.']);
    }

    public function test_a_monthly_limit_stops_spending_and_raising_it_waits_a_day(): void
    {
        $c = $this->competition(['ticket_price_pence' => 500]);
        $customer = $this->customer();
        $this->signIn($customer)->put($this->url('/account/limits'), ['limit' => '8'])->assertSessionHasNoErrors();
        $this->assertSame(800, $this->inOperator($this->operator, fn () => $customer->refresh()->monthly_limit_pence));

        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 2]); // £10
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors('basket');

        // Raising waits 24 hours.
        $this->put($this->url('/account/limits'), ['limit' => '50']);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors('basket');
        $this->travel(25)->hours();
        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 2]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(5000, $this->inOperator($this->operator, fn () => $customer->refresh()->monthly_limit_pence));
    }

    public function test_a_break_blocks_entering_and_cannot_be_shortened(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $this->signIn($customer)->post($this->url('/account/break'), ['period' => '7d'])->assertSessionHasNoErrors();
        $this->post($this->url('/account/break'), ['period' => '1d']);
        $this->assertTrue($this->inOperator($this->operator, fn () => $customer->refresh()->excluded_until->gt(now()->addDays(6))));

        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors('basket');
        $this->get($this->url('/account'))->assertSee('taking a break');
    }

    public function test_referrers_get_credit_once_their_friends_first_order_completes(): void
    {
        $this->operator->forceFill(['referral_reward_pence' => 500])->save();
        $c = $this->competition(['ticket_price_pence' => 100]);
        $referrer = $this->customer(['email' => 'ref@example.com']);
        $this->signIn($referrer)->get($this->url('/account/limits'))->assertSee('register?ref='.$referrer->referral_code);
        $this->app['auth']->forgetGuards();
        $this->post($this->url('/logout'));

        $this->get($this->url('/?ref='.$referrer->referral_code));
        $this->post($this->url('/register'), [
            'first_name' => 'Fran', 'last_name' => 'Friend', 'email' => 'fran@example.com', 'date_of_birth' => '1990-01-01',
            'password' => 'correct-horse', 'password_confirmation' => 'correct-horse', 'terms' => '1',
        ]);
        $friend = $this->inOperator($this->operator, fn () => Customer::where('email', 'fran@example.com')->sole());
        $this->assertSame($referrer->id, $friend->referred_by_id);

        // Paid with credit (a real order, unlike the test checkout), twice: the reward comes once.
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($friend, 1000, 'adjustment'));
        foreach ([1, 2] as $i) {
            $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
            $this->post($this->url('/checkout'), ['terms' => '1']);
        }
        $this->assertSame(500, $this->inOperator($this->operator, fn () => $referrer->refresh()->credit_pence));
    }

    public function test_offers_and_reports_pages_for_the_operator_and_rafflelabs(): void
    {
        $owner = User::factory()->create();
        $this->operator->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->post('/sites/northstar/offers/codes', ['code' => 'spring', 'type' => 'percent', 'value' => '15', 'once_per_customer' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post('/sites/northstar/offers/codes', ['code' => 'bad', 'type' => 'percent', 'value' => '150'])->assertSessionHasErrors('value');
        $this->actingAs($owner)->put('/sites/northstar/offers/referrals', ['reward' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(500, $this->operator->refresh()->referral_reward_pence);
        $this->actingAs($owner)->get('/sites/northstar/offers')->assertOk()->assertInertia(fn (Assert $p) => $p->component('operator/offers')->where('codes.0.code', 'SPRING'));
        $this->actingAs($owner)->get('/sites/northstar/reports?days=7')->assertOk()->assertInertia(fn (Assert $p) => $p->component('operator/reports')->has('byDay', 7));

        PlatformFee::create(['operator_id' => $this->operator->id, 'order_reference' => 'A-1', 'order_total_pence' => 2000, 'fee_pence' => 10, 'charged_at' => now()]);
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/reports')->where('totals.fees_pence', 10));
        $csv = $this->actingAs($admin)->get('/admin/reports/fees.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Northstar Prizes",northstar,monthly,,1,20.00,0.10', $csv);
        $this->actingAs($owner)->get('/admin/reports')->assertForbidden();
    }
}
