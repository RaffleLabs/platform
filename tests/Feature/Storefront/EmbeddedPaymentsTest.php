<?php

namespace Tests\Feature\Storefront;

use App\Models\CardBin;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Payments\Cashflows\CashflowsClient;
use App\Payments\DnaGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Facades\Verity;

/** Paying on the operator's own site: Cashflows' embedded card fields and DNA Payments' payment window. */
class EmbeddedPaymentsTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function checkout(int $competitionId, int $quantity = 1): Order
    {
        $this->signIn($this->customer())->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity]);
        $response = $this->post($this->url('/checkout'), ['terms' => '1']);
        $order = $this->inOperator($this->operator, fn () => Order::sole());
        $response->assertRedirect($this->url("/checkout/pay/{$order->reference}"));

        return $order;
    }

    private function cashflows(array $fakes): string
    {
        $this->operator->forceFill(['payment_provider' => 'cashflows', 'payment_settings' => ['configuration_id' => 'CFG', 'api_key' => 'key', 'environment' => 'integration']])->save();
        $base = CashflowsClient::HOSTS['integration'];
        Http::fake(array_merge([
            "{$base}/payment-intents/" => Http::response(['data' => ['paymentJobReference' => 'JOB9', 'token' => 'TOK9', 'paymentStatus' => 'Pending']], 201),
            "{$base}/payment-jobs/JOB9" => Http::response(['data' => ['reference' => 'JOB9', 'payments' => [['reference' => 'PAY9']]]]),
            "{$base}/payment-jobs/JOB9/payments/PAY9" => Http::response(['data' => ['status' => 'Pending', 'attributes' => ['cashFlowsAcquiringDetails' => '{"TruncatedCardNumber":"535522******0001","AuthCode":"123"}']]]),
        ], $fakes));

        return $base;
    }

    public function test_cashflows_card_fields_on_the_site_then_check_card_then_capture(): void
    {
        $base = $this->cashflows([
            'https://gateway-int.cashflows.com/api/gateway/payment-intents/TOK9' => Http::response(['data' => ['paymentStatus' => 'Pending', 'lastPaymentStatus' => 'Reserved', 'amountToCollect' => '3.98']]),
            'https://gateway-int.cashflows.com/api/gateway/payment-jobs/JOB9/payments/PAY9/captures' => Http::response(['data' => ['status' => 'Paid']], 201),
        ]);
        CardBin::create(['bin' => '535522', 'funding' => 'debit', 'source' => 'import']);
        $c = $this->competition();
        $order = $this->checkout($c->id, 2);

        Http::assertSent(fn ($r) => $r->url() === "{$base}/payment-intents/" && $r['amountToCollect'] === '3.98' && $r['paymentMethodsToUse'] === ['Card']
            && $r->header('Hash')[0] === strtoupper(hash('sha512', 'key'.$r->body())));

        // The payment page is on the operator's own site, and only for the customer who placed the order.
        $this->get($this->url("/checkout/pay/{$order->reference}"))->assertOk()
            ->assertSee('data-pay="cashflows"', false)->assertSee('data-token="TOK9"', false)->assertSee('id="card-number"', false)
            ->assertDontSee('key'); // never the API key
        $this->signIn($this->customer(['email' => 'someone@example.com']))->get($this->url("/checkout/pay/{$order->reference}"))->assertNotFound();

        // Cashflows' notification: authorised ("Reserved"), a debit card, so it's captured and the tickets go in.
        $this->postJson($this->url('/payments/cashflows'), ['paymentJobReference' => 'JOB9', 'paymentReference' => 'PAY9'])->assertOk();
        $this->inOperator($this->operator, function () use ($order, $c) {
            $order->refresh();
            $this->assertSame(['fulfilled', 'debit', '535522', '0001', 'PAY9'], [$order->status, $order->card_funding, $order->card_bin, $order->card_last4, $order->gateway_payment_reference]);
            $this->assertCount(2, Verity::entriesFor($c->verity_ref, $order->customer->ownerRef()));
        });
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/PAY9/captures') && $r['amountToCapture'] === '3.98' && $r['isFinalCapture'] === 'true');
    }

    public function test_cashflows_cancels_a_credit_card_on_instant_wins_without_charging(): void
    {
        $this->cashflows([
            'https://gateway-int.cashflows.com/api/gateway/payment-intents/TOK9' => Http::response(['data' => ['paymentStatus' => 'Pending', 'lastPaymentStatus' => 'Reserved', 'amountToCollect' => '1.99']]),
            'https://gateway-int.cashflows.com/api/gateway/payment-jobs/JOB9/payments/PAY9/cancel' => Http::response(['data' => ['status' => 'Cancelled']]),
        ]);
        CardBin::create(['bin' => '535522', 'funding' => 'credit', 'source' => 'import']);
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5', 500, 5, 'credit']]);
        $order = $this->checkout($c->id);
        $this->get($this->url("/checkout/pay/{$order->reference}"))->assertSee('please pay with a <b>debit card</b>', false);

        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url('/basket'))->assertSessionHasErrors('basket');
        $this->inOperator($this->operator, fn () => $this->assertSame(['failed', null], [$order->refresh()->status, $order->refund_status]));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/PAY9/cancel'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/captures'));
    }

    private function dna(array $fakes): void
    {
        $this->operator->forceFill(['payment_provider' => 'dna', 'payment_settings' => ['client_id' => 'shop', 'client_secret' => 'sek', 'terminal_id' => 'T1', 'environment' => 'integration']])->save();
        Http::fake(array_merge([
            DnaGateway::HOSTS['test']['oauth'] => Http::response(['access_token' => 'AT', 'expires_in' => 7200, 'scope' => 'x', 'token_type' => 'Bearer']),
        ], $fakes));
    }

    private function signed(array $result): array
    {
        $message = $result['id'].$result['amount'].$result['currency'].$result['invoiceId'].$result['errorCode'].($result['success'] ? 'true' : 'false');

        return $result + ['signature' => base64_encode(hash_hmac('sha256', $message, 'sek', true))];
    }

    public function test_dna_payment_window_on_the_site_then_signed_result_then_charge(): void
    {
        $api = DnaGateway::HOSTS['test']['api'];
        $this->dna([
            "{$api}/transaction/*/search*" => Http::response(['id' => 'TX1', 'transactionState' => 'AUTH', 'amount' => 1.99, 'cardPanStarred' => '************4242', 'cardSchemeName' => 'Visa']),
            "{$api}/transaction/operation/charge" => Http::response(['success' => true]),
        ]);
        $c = $this->competition();
        $order = $this->checkout($c->id);

        Http::assertSent(fn ($r) => $r->url() === DnaGateway::HOSTS['test']['oauth'] && $r['scope'] === 'payment integration_embedded'
            && $r['invoiceId'] === $order->reference && $r['amount'] === '1.99' && $r['terminal'] === 'T1');
        $page = $this->get($this->url("/checkout/pay/{$order->reference}"))->assertOk()->assertSee('data-pay="dna"', false)->assertDontSee('sek');
        $payment = json_decode(str($page->getContent())->between('<script type="application/json" id="dna-payment">', '</script>')->toString(), true);
        $this->assertSame([$order->reference, 'AUTH', 'T1', 1.99], [$payment['invoiceId'], $payment['transactionType'], $payment['paymentSettings']['terminalId'], $payment['amount']]);
        $this->assertStringEndsWith('/payments/dna', $payment['paymentSettings']['callbackUrl']);

        // A result that isn't signed with the operator's secret is ignored.
        $this->postJson($this->url('/payments/dna'), ['id' => 'TX1', 'invoiceId' => $order->reference, 'amount' => 1.99, 'currency' => 'GBP', 'success' => true, 'signature' => 'nope'])->assertStatus(400);
        $this->inOperator($this->operator, fn () => $this->assertSame('pending', $order->refresh()->status));

        $this->postJson($this->url('/payments/dna'), $this->signed(['id' => 'TX1', 'invoiceId' => $order->reference, 'amount' => 1.99, 'currency' => 'GBP', 'errorCode' => 0, 'success' => true]))->assertOk();
        $this->inOperator($this->operator, fn () => $this->assertSame(['fulfilled', 'TX1', '4242'], [$order->refresh()->status, $order->gateway_payment_reference, $order->card_last4]));
        Http::assertSent(fn ($r) => $r->url() === "{$api}/transaction/operation/charge" && $r['id'] === 'TX1' && $r['amount'] === 1.99 && $r->header('Authorization')[0] === 'Bearer AT');
    }

    public function test_dna_amount_mismatch_is_never_fulfilled(): void
    {
        $api = DnaGateway::HOSTS['test']['api'];
        $this->dna(["{$api}/transaction/*/search*" => Http::response(['id' => 'TX2', 'transactionState' => 'CHARGE', 'amount' => 0.01])]);
        $c = $this->competition();
        $order = $this->checkout($c->id);
        $this->get($this->url("/checkout/return/{$order->reference}"));
        $this->inOperator($this->operator, fn () => $this->assertSame('pending', $order->refresh()->status));
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        $this->operator->users()->attach($owner->id, ['role' => 'owner']);

        return $owner;
    }

    private function app(string $path): string
    {
        return 'http://'.config('platform.app_host').$path;
    }

    public function test_payment_settings_take_dna_and_never_send_secrets_back(): void
    {
        $owner = $this->owner();
        $this->operator->forceFill(['status' => 'onboarding'])->save(); // a live site can't use a test account
        $this->actingAs($owner)->put($this->app("/sites/{$this->operator->slug}/settings/payments"), [
            'provider' => 'dna', 'environment' => 'integration', 'client_id' => 'shop', 'terminal_id' => 'T1', 'client_secret' => 'sek', 'card_rules' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['dna', 'sek', true], [$this->operator->refresh()->payment_provider, $this->operator->payment_settings['client_secret'], $this->operator->payment_settings['card_rules']]);

        $this->actingAs($owner)->get($this->app("/sites/{$this->operator->slug}/settings/payments"))->assertOk()
            ->assertDontSee('sek')->assertInertia(fn ($p) => $p->where('settings.has_client_secret', true)->where('settings.client_id', 'shop'));

        // Leaving the secret blank keeps the saved one.
        $this->actingAs($owner)->put($this->app("/sites/{$this->operator->slug}/settings/payments"), [
            'provider' => 'dna', 'environment' => 'integration', 'client_id' => 'shop', 'terminal_id' => 'T2', 'client_secret' => '', 'card_rules' => false,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['sek', 'T2', false], [$this->operator->refresh()->payment_settings['client_secret'], $this->operator->payment_settings['terminal_id'], $this->operator->payment_settings['card_rules']]);
    }

    public function test_when_the_provider_cannot_be_reached_the_customer_sees_a_checking_page_not_an_error(): void
    {
        $this->cashflows([]);
        $c = $this->competition();
        $order = $this->checkout($c->id);
        Http::fake(['*' => fn () => throw new ConnectionException('unreachable')]);

        $this->get($this->url("/checkout/return/{$order->reference}"))->assertRedirect($this->url("/orders/{$order->reference}"));
        $this->get($this->url("/orders/{$order->reference}"))->assertOk()->assertSee('Total');
        $this->inOperator($this->operator, fn () => $this->assertSame('pending', $order->refresh()->status));
    }
}
