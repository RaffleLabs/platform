<?php

namespace Tests\Feature\Storefront;

use App\Customers\Wallet;
use App\Mail\OrderConfirmed;
use App\Mail\PrizeWon;
use App\Models\Plan;
use App\Models\PlatformFee;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Winner;
use App\Orders\ConfirmPayment;
use App\Payments\Cashflows\CashflowsClient;
use App\Payments\TestGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Facades\Verity;

class CheckoutTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function buy(Customer $customer, int $competitionId, int $quantity, array $extra = []): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), $extra + ['terms' => '1'])->assertSessionHasNoErrors();

        return $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
    }

    public function test_paying_on_the_test_checkout_enters_the_tickets_with_verity(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 3);

        $this->assertSame('pending', $order->status);
        $this->assertSame(597, $order->total_pence);
        $this->get($this->url("/checkout/test-payment/{$order->reference}"))->assertOk()->assertSee('Test payment');

        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay'])
            ->assertRedirect($this->url("/checkout/return/{$order->reference}"));
        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url("/orders/{$order->reference}"));

        $this->inOperator($this->operator, function () use ($order, $c, $customer) {
            $order->refresh()->load('lines');
            $this->assertSame('fulfilled', $order->status);
            $this->assertSame('entered', $order->lines[0]->status);
            $this->assertCount(3, Verity::entriesFor($c->verity_ref, $customer->ownerRef()));
        });
        $this->get($this->url("/orders/{$order->reference}"))->assertOk()->assertSee('You’re in!');
        $this->assertSame(0, PlatformFee::count()); // test checkout orders aren't billed
        Mail::assertSent(OrderConfirmed::class, fn ($m) => $m->hasTo('alex@example.com') && $m->from[0]['name'] === 'Northstar Prizes' && $m->replyTo[0]['address'] === 'hello@northstar.test');

        // The email lists the ticket numbers.
        Mail::assertSent(OrderConfirmed::class, function (OrderConfirmed $mail) use ($c, $customer) {
            $html = $this->inOperator($this->operator, fn () => $mail->render());
            $tickets = $this->inOperator($this->operator, fn () => collect(Verity::entriesFor($c->verity_ref, $customer->ownerRef()))->pluck('ticket'));
            $tickets->each(fn ($t) => $this->assertStringContainsString((string) $t, $html));

            return str_contains($html, 'https://northstar.rafflelabs.test/orders/');
        });

        // Returning again (or a retried webhook) never enters twice.
        $this->get($this->url("/checkout/return/{$order->reference}"));
        $this->assertCount(3, $this->inOperator($this->operator, fn () => Verity::entriesFor($c->verity_ref, $customer->ownerRef())));
    }

    public function test_a_declined_payment_enters_nothing_and_returns_reserved_credit(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($customer, 100, 'adjustment'));
        $order = $this->buy($customer, $c->id, 2);
        $this->assertSame(100, $order->credit_applied_pence);
        $this->assertSame(0, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));

        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'decline']);
        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url('/basket'));

        $this->inOperator($this->operator, function () use ($order, $customer, $c) {
            $this->assertSame('failed', $order->refresh()->status);
            $this->assertSame(100, $customer->refresh()->credit_pence);
            $this->assertCount(0, Verity::entriesFor($c->verity_ref, $customer->ownerRef()));
        });
    }

    public function test_an_order_covered_by_credit_needs_no_card(): void
    {
        $c = $this->competition(['ticket_price_pence' => 100]);
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($customer, 500, 'adjustment'));

        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 2]);
        $response = $this->post($this->url('/checkout'), ['terms' => '1']);
        $order = $this->inOperator($this->operator, fn () => Order::sole());
        $response->assertRedirect($this->url("/orders/{$order->reference}"));
        $this->assertSame(['fulfilled', 'credit', 300], [$order->status, $order->gateway, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence)]);
        $this->assertSame(0, PlatformFee::count(), 'orders paid entirely with site credit carry no RaffleLabs fee');
    }

    public function test_the_per_person_limit_is_checked_before_payment(): void
    {
        $c = $this->competition(['max_per_person' => 5]);
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => Verity::addEntries($c->verity_ref, $customer->ownerRef(), 4, ['host_ref' => 'order:0']));

        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 3]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors("line.{$c->id}");
        $this->assertSame(0, $this->inOperator($this->operator, fn () => Order::count()));
    }

    public function test_tickets_verity_refuses_after_payment_are_refunded_as_credit(): void
    {
        $c = $this->competition(['max_tickets' => 3]);
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 2);
        // Someone else buys the last tickets while this customer is on the payment page.
        $this->inOperator($this->operator, fn () => Verity::addEntries($c->verity_ref, 'customer:999', 2, ['host_ref' => 'order:other']));

        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        $this->inOperator($this->operator, function () use ($order, $customer) {
            $line = $order->refresh()->lines()->sole();
            $this->assertSame('refused', $line->status);
            $this->assertSame('fulfilled', $order->status);
            $this->assertSame(398, $customer->refresh()->credit_pence);
        });
        $this->get($this->url("/orders/{$order->reference}"))->assertSee('site credit');
    }

    public function test_instant_wins_are_revealed_and_credit_prizes_paid_into_the_wallet(): void
    {
        $c = $this->competition(['max_tickets' => 4, 'ticket_price_pence' => 50], [['instant', '£5 site credit', 500, 4, 'credit']]);
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 2);
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));
        $this->get($this->url("/orders/{$order->reference}"))->assertSee('data-iw-game', false); // the default reveal is the Scratch Card game

        $results = $this->postJson($this->url("/orders/{$order->reference}/reveal"))->assertOk()->json('results');
        $this->assertCount(2, $results);
        $this->assertTrue(collect($results)->every(fn ($r) => $r['won'] === true)); // every ticket wins here

        $this->inOperator($this->operator, function () use ($customer) {
            $this->assertSame(1000, $customer->refresh()->credit_pence);
            $this->assertSame(['paid', 'paid'], Winner::pluck('claim_status')->all());
        });
        Mail::assertSent(PrizeWon::class, function (PrizeWon $mail) {
            $html = $this->inOperator($this->operator, fn () => $mail->render());

            return str_contains($html, 'added to your account as site credit');
        });

        // Revealing again changes nothing.
        $this->postJson($this->url("/orders/{$order->reference}/reveal"))->assertOk();
        $this->assertSame(1000, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));
    }

    public function test_customers_cannot_see_each_others_orders(): void
    {
        $c = $this->competition();
        $order = $this->buy($this->customer(), $c->id, 1);
        $other = $this->customer(['email' => 'other@example.com']);

        $this->signIn($other)->get($this->url("/orders/{$order->reference}"))->assertNotFound();
        $this->signIn($other)->postJson($this->url("/orders/{$order->reference}/reveal"))->assertNotFound();
    }

    public function test_cashflows_payments_are_confirmed_with_cashflows_not_the_redirect(): void
    {
        $plan = Plan::create(['key' => 'growth', 'name' => 'Growth', 'per_order_fee_pence' => 5]);
        $this->operator->forceFill(['plan_id' => $plan->id, 'payment_provider' => 'cashflows', 'payment_settings' => ['configuration_id' => 'CFG1', 'api_key' => 'secret', 'environment' => 'integration', 'checkout' => 'hosted']])->save();
        $base = CashflowsClient::HOSTS['integration'];
        Http::fake([
            "{$base}/payment-jobs" => Http::response(['data' => ['reference' => 'JOB1', 'payments' => [['reference' => 'PAY1']]], 'links' => ['action' => ['url' => 'https://secure-int.cashflows.com/hpp/JOB1']]], 201),
            "{$base}/payment-jobs/JOB1/payments/PAY1" => Http::sequence()
                ->push(['data' => ['status' => 'Pending', 'amountToCollect' => '3.98']])
                ->push(['data' => ['status' => 'Paid', 'amountToCollect' => '3.98']])
                ->push(['data' => ['status' => 'Paid', 'amountToCollect' => '3.98', 'attributes' => ['cashFlowsAcquiringDetails' => '{"TruncatedCardNumber":"424242******4242"}']]]),
        ]);
        $c = $this->competition();
        $customer = $this->customer();
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 2]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertRedirect('https://secure-int.cashflows.com/hpp/JOB1');

        Http::assertSent(fn ($request) => $request->url() === "{$base}/payment-jobs"
            && $request->header('ConfigurationId')[0] === 'CFG1'
            && $request->header('Hash')[0] === strtoupper(hash('sha512', 'secret'.$request->body()))
            && $request['amountToCollect'] === '3.98');

        // The shopper is back but Cashflows still says pending: nothing entered yet.
        $order = $this->inOperator($this->operator, fn () => Order::sole());
        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url("/orders/{$order->reference}"));
        $this->assertSame('pending', $this->inOperator($this->operator, fn () => $order->refresh()->status));

        // Cashflows' notification: we ask Cashflows, it says paid, the tickets go in.
        $this->postJson($this->url('/payments/cashflows'), ['notifyType' => 'PaymentStatusChange', 'paymentJobReference' => 'JOB1', 'paymentReference' => 'PAY1'])
            ->assertOk()->assertJson(['paymentJobReference' => 'JOB1', 'paymentReference' => 'PAY1']);
        $this->inOperator($this->operator, function () use ($order, $c, $customer) {
            $this->assertSame('fulfilled', $order->refresh()->status);
            $this->assertCount(2, Verity::entriesFor($c->verity_ref, $customer->ownerRef()));
        });

        // The card's first six and last four digits are kept (type unknown here: no lookup configured).
        $this->inOperator($this->operator, fn () => $this->assertSame(['424242', '4242', null], [$order->refresh()->card_bin, $order->card_last4, $order->card_funding]));

        // RaffleLabs' per-order fee is recorded for billing (the plan's fee: 5p here).
        $fee = PlatformFee::sole();
        $this->assertSame([$this->operator->id, $order->reference, 398, 5], [$fee->operator_id, $fee->order_reference, $fee->order_total_pence, $fee->fee_pence]);
    }

    public function test_a_paid_amount_that_does_not_match_is_never_fulfilled(): void
    {
        $this->operator->forceFill(['payment_provider' => 'cashflows', 'payment_settings' => ['configuration_id' => 'C', 'api_key' => 'k', 'checkout' => 'hosted']])->save();
        $base = CashflowsClient::HOSTS['integration'];
        Http::fake([
            "{$base}/payment-jobs" => Http::response(['data' => ['reference' => 'J', 'payments' => [['reference' => 'P']]], 'links' => ['action' => ['url' => 'https://pay.example/J']]], 201),
            "{$base}/payment-jobs/J/payments/P" => Http::response(['data' => ['status' => 'Paid', 'amountToCollect' => '0.01']]),
        ]);
        $c = $this->competition();
        $this->signIn($this->customer())->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1']);
        $this->postJson($this->url('/payments/cashflows'), ['paymentJobReference' => 'J', 'paymentReference' => 'P'])->assertOk();

        $this->assertSame('pending', $this->inOperator($this->operator, fn () => Order::sole()->status));
    }

    public function test_the_test_checkout_is_closed_when_live_payments_are_on(): void
    {
        $c = $this->competition();
        $order = $this->buy($this->customer(), $c->id, 1);
        $this->operator->forceFill(['payment_provider' => 'cashflows'])->save();

        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay'])->assertNotFound();
    }

    public function test_abandoned_orders_are_cancelled_and_credit_returned(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($customer, 50, 'adjustment'));
        $order = $this->buy($customer, $c->id, 1);

        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('pending', $this->inOperator($this->operator, fn () => $order->refresh()->status));

        $this->travel(61)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->inOperator($this->operator, function () use ($order, $customer) {
            $this->assertSame('cancelled', $order->refresh()->status);
            $this->assertSame(50, $customer->refresh()->credit_pence);
        });
    }

    public function test_a_payment_that_arrives_after_the_order_closed_becomes_site_credit(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 2);
        $this->travel(61)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();

        // The provider now says the money was taken (the customer finished paying late, or a notification was missed).
        $this->inOperator($this->operator, fn () => $order->refresh()->forceFill(['gateway_payment_reference' => TestGateway::PAID, 'gateway_data' => ['state' => 'captured']])->save());
        $confirm = fn () => $this->inOperator($this->operator, fn () => app(ConfirmPayment::class)($order->refresh(), $this->operator));
        $confirm();
        $confirm(); // a retried notification changes nothing

        $this->inOperator($this->operator, function () use ($order, $customer) {
            $order->refresh();
            $this->assertSame('cancelled', $order->status);
            $this->assertNotNull($order->paid_at);
            $this->assertSame($order->total_pence, $customer->refresh()->credit_pence);
            $this->assertSame(1, CreditTransaction::where('reference', 'late:'.$order->reference)->count());
            $this->assertSame(0, $order->lines()->where('status', 'entered')->count());
            $this->assertStringContainsString('site credit', $order->failure_reason);
        });
    }

    public function test_a_closed_order_the_provider_never_took_payment_for_stays_as_it_is(): void
    {
        $order = $this->buy($this->customer(), $this->competition()->id, 1);
        $this->travel(61)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();

        $this->inOperator($this->operator, function () use ($order) {
            app(ConfirmPayment::class)($order->refresh(), $this->operator);
            $this->assertNull($order->refresh()->paid_at);
            $this->assertSame(0, CreditTransaction::count());
        });
    }
}
