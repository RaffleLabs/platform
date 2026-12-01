<?php

namespace Tests\Feature\Storefront;

use App\Models\CardBin;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Payments\Cards\BinLookup;
use App\Payments\Cards\CardDetails;
use App\Payments\Cashflows\CashflowsClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Facades\Verity;

/**
 * The credit card rules from the DCMS prize draw code: no credit cards on instant-win competitions, and at most
 * £250 a month by credit card per customer. Cards are checked after authorisation, before the money is taken.
 */
class CardRulesTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private ?Customer $shopper = null;

    private function pay(int $competitionId, int $quantity, string $outcome): Order
    {
        $customer = $this->shopper ??= $this->customer();
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => $outcome]);

        return $order;
    }

    public function test_a_credit_card_is_refused_for_instant_wins_and_never_charged(): void
    {
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 5, 'credit']]);
        $order = $this->pay($c->id, 2, 'pay_credit');

        $this->get($this->url("/checkout/return/{$order->reference}"))
            ->assertRedirect($this->url('/basket'))
            ->assertSessionHasErrors(['basket' => 'Credit cards can’t be used for competitions with instant wins. Please pay with a debit card. You haven’t been charged.']);

        $this->inOperator($this->operator, function () use ($order, $c) {
            $order->refresh();
            $this->assertSame('failed', $order->status);
            $this->assertSame('credit', $order->card_funding);
            $this->assertSame('cancelled', $order->gateway_data['state']); // the authorisation was released
            $this->assertNull($order->paid_at);
            $this->assertCount(0, Verity::entriesFor($c->verity_ref, $order->customer->ownerRef()));
        });
    }

    public function test_a_debit_card_is_fine_for_instant_wins(): void
    {
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 5, 'credit']]);
        $order = $this->pay($c->id, 2, 'pay');
        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url("/orders/{$order->reference}"));

        $this->inOperator($this->operator, function () use ($order) {
            $this->assertSame('fulfilled', $order->refresh()->status);
            $this->assertSame(['debit', 'captured'], [$order->card_funding, $order->gateway_data['state']]);
        });
    }

    public function test_credit_cards_are_capped_at_250_pounds_a_month_per_customer(): void
    {
        $c = $this->competition(['ticket_price_pence' => 10000, 'max_tickets' => 100, 'closes_at' => now()->addMonths(3)]);

        $first = $this->pay($c->id, 2, 'pay_credit'); // £200 by credit card: fine
        $this->get($this->url("/checkout/return/{$first->reference}"))->assertRedirect($this->url("/orders/{$first->reference}"));

        $second = $this->pay($c->id, 1, 'pay_credit'); // another £100 would make £300
        $this->get($this->url("/checkout/return/{$second->reference}"))->assertSessionHasErrors(['basket' => 'You can spend up to £250 a month by credit card and have £50 left this month. Please pay with a debit card. You haven’t been charged.']);

        $third = $this->pay($c->id, 1, 'pay'); // the same £100 on a debit card goes through
        $this->get($this->url("/checkout/return/{$third->reference}"))->assertRedirect($this->url("/orders/{$third->reference}"));

        // Next month the allowance starts again.
        $this->travel(1)->months();
        $fourth = $this->pay($c->id, 2, 'pay_credit');
        $this->get($this->url("/checkout/return/{$fourth->reference}"))->assertRedirect($this->url("/orders/{$fourth->reference}"));
    }

    public function test_operators_can_turn_the_rules_off(): void
    {
        $this->operator->forceFill(['payment_settings' => ['card_rules' => false]])->save();
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 5, 'credit']]);
        $order = $this->pay($c->id, 1, 'pay_credit');
        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url("/orders/{$order->reference}"));
    }

    public function test_checkout_warns_debit_only_when_the_basket_has_instant_wins(): void
    {
        $plain = $this->competition();
        $this->signIn($this->customer())->post($this->url('/basket'), ['competition' => $plain->id, 'quantity' => 1]);
        $this->get($this->url('/checkout'))->assertOk()->assertDontSee('please pay with a <b>debit card</b>', false);

        $instant = $this->competition(['slug' => 'instant'], [['end', 'Car', 4_000_000, 1], ['instant', '£5', 500, 5, 'credit']]);
        $this->post($this->url('/basket'), ['competition' => $instant->id, 'quantity' => 1]);
        $this->get($this->url('/checkout'))->assertOk()->assertSee('please pay with a <b>debit card</b>', false);
    }

    public function test_a_payment_already_taken_on_a_refused_card_is_refunded(): void
    {
        // Cashflows with Auto Capture left on: the payment is "Paid" straight away, so a refused card is refunded.
        $this->operator->forceFill(['payment_provider' => 'cashflows', 'payment_settings' => ['configuration_id' => 'C', 'api_key' => 'k', 'checkout' => 'hosted']])->save();
        $base = CashflowsClient::HOSTS['integration'];
        Http::fake([
            "{$base}/payment-jobs" => Http::response(['data' => ['reference' => 'J', 'payments' => [['reference' => 'P']]], 'links' => ['action' => ['url' => 'https://pay.example/J']]], 201),
            "{$base}/payment-jobs/J/payments/P/refunds" => Http::response(['data' => ['status' => 'Refunded']], 201),
            "{$base}/payment-jobs/J/payments/P" => Http::response(['data' => ['status' => 'Paid', 'amountToCollect' => '1.99', 'attributes' => ['cashFlowsAcquiringDetails' => '{"TruncatedCardNumber":"535522******0001"}']]]),
        ]);
        CardBin::create(['bin' => '535522', 'funding' => 'credit', 'source' => 'import']);
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5', 500, 5, 'credit']]);
        $this->signIn($this->customer())->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1']);
        $this->postJson($this->url('/payments/cashflows'), ['paymentJobReference' => 'J', 'paymentReference' => 'P'])->assertOk();

        $this->inOperator($this->operator, function () {
            $order = Order::sole();
            $this->assertSame(['failed', 'refunded', 'credit', '535522'], [$order->status, $order->refund_status, $order->card_funding, $order->card_bin]);
            $this->assertStringContainsString('refunded to your card', $order->failure_reason);
        });
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/P/refunds') && $r['amountToRefund'] === '1.99');
    }

    public function test_card_type_lookup_remembers_answers_and_admits_when_it_does_not_know(): void
    {
        config(['payments.bin_lookup.driver' => 'binlist']);
        Http::fake([
            'lookup.binlist.net/411111' => Http::response(['scheme' => 'visa', 'type' => 'credit', 'bank' => ['name' => 'Test Bank'], 'country' => ['alpha2' => 'GB']]),
            'lookup.binlist.net/*' => Http::response([], 404),
        ]);
        $lookup = app(BinLookup::class);

        $this->assertSame('credit', $lookup->funding('41111111'));
        $this->assertSame('credit', $lookup->funding('411111')); // from the table this time
        Http::assertSentCount(1);
        $this->assertSame(['credit', 'visa', 'Test Bank', 'GB'], [CardBin::find('411111')->funding, CardBin::find('411111')->scheme, CardBin::find('411111')->issuer, CardBin::find('411111')->country]);

        $this->assertNull($lookup->funding('999999'));
        $this->assertNull($lookup->funding('12'));
    }

    public function test_masked_numbers_and_funding_words_are_read_safely(): void
    {
        $this->assertSame(['400000', '0002'], CardDetails::fromMasked('400000******0002'));
        $this->assertSame([null, '9909'], CardDetails::fromMasked('************9909'));
        $this->assertSame([null, null], CardDetails::fromMasked('4000000000000002'));
        $this->assertSame('credit', CardDetails::normaliseFunding('Credit Card'));
        $this->assertSame('debit', CardDetails::normaliseFunding('DEBIT'));
        $this->assertSame('charge', CardDetails::normaliseFunding('deferred_debit'));
        $this->assertNull(CardDetails::normaliseFunding('unknown'));
    }
}
