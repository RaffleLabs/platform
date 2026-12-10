<?php

namespace App\Http\Controllers\Storefront;

use App\Growth\Affiliates;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Orders\ConfirmPayment;
use App\Orders\DiscountCalculator;
use App\Orders\FulfilOrder;
use App\Orders\ReleaseOrder;
use App\Orders\StartCheckout;
use App\Payments\CardPolicy;
use App\Payments\DnaGateway;
use App\Payments\Gateways;
use App\Payments\PaymentFailed;
use App\Payments\TestGateway;
use App\Storefront\Basket;
use App\Storefront\Upsells;
use App\Tenancy\CurrentOperator;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(private CurrentOperator $current) {}

    public function show(Request $request, Basket $basket, DiscountCalculator $discounts): View|RedirectResponse
    {
        $lines = $basket->lines();
        if ($lines->isEmpty()) {
            return to_route('store.basket');
        }
        /** @var Customer $customer */
        $customer = $request->user('customer');
        [$code, $discount, $discountError] = BasketController::discount($basket, $discounts, $lines, $customer);
        if ($discountError !== null) {
            $basket->setDiscountCode(null);

            return to_route('store.basket')->withErrors(['discount' => $discountError.' It’s been removed from your basket.']);
        }

        return view('storefront.checkout', [
            'lines' => $lines,
            'upsells' => app(Upsells::class)->offer($this->current->get(), 'checkout', $lines->pluck('competition.id')->all()),
            'code' => $code,
            'discount' => $discount,
            'subtotal' => (int) $lines->sum('total_pence'),
            'credit' => $customer->credit_pence,
            'testMode' => $this->current->get()->payment_provider === 'test',
            'debitOnly' => app(CardPolicy::class)->applies($this->current->get())
                && $lines->contains(fn ($line) => $line['competition']->instantPrizes()->exists()),
        ]);
    }

    public function start(Request $request, Basket $basket, StartCheckout $startCheckout, Gateways $gateways, FulfilOrder $fulfil, ReleaseOrder $release): RedirectResponse
    {
        $request->validate([
            'terms' => ['accepted'],
            'use_credit' => ['boolean'],
        ], ['terms.accepted' => 'Please confirm you’re 18 or over, in the UK, and accept the terms.']);
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $order = $startCheckout($customer, $basket, $request->boolean('use_credit', true), $request->ip());
        app(Affiliates::class)->attribute($request->session(), $order, $customer);
        $basket->clear();

        if ($order->total_pence === 0) {
            $order->forceFill(['gateway' => 'credit'])->save();
            $fulfil($order);

            return to_route('store.orders.show', $order);
        }

        $operator = $this->current->get();
        try {
            $url = $gateways->for($operator)->start($order, $operator, url('/checkout/return/'.$order->reference));
        } catch (PaymentFailed $e) {
            $release($order, 'failed', $e->getMessage());
            $basket->restoreFrom($order);

            return to_route('store.basket')->withErrors(['basket' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    /**
     * The payment page on the operator's own site: card fields hosted by Cashflows, or DNA's payment window. The
     * customer never leaves the site. When they finish, the page sends them to checkout/return to be checked.
     */
    public function pay(Request $request, Order $order, Gateways $gateways): View|RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $order->gateway_data ?? [];
        if (! $order->isPending() || ($data['mode'] ?? null) !== 'embedded' || ! in_array($order->gateway, ['cashflows', 'dna'], true)) {
            return to_route('store.checkout.return', $order);
        }
        $operator = $this->current->get();

        return view('storefront.pay', [
            'order' => $order->load('lines.competition'),
            'provider' => $order->gateway,
            'returnUrl' => url('/checkout/return/'.$order->reference),
            'cashflows' => $order->gateway === 'cashflows' ? ['token' => $data['token'] ?? '', 'integration' => (bool) ($data['integration'] ?? true)] : null,
            'dna' => $order->gateway === 'dna' ? [
                'script' => app(DnaGateway::class)->script($operator),
                'test' => (bool) ($data['test'] ?? true),
                'payment' => $data['payment'] ?? [],
            ] : null,
            'debitOnly' => app(CardPolicy::class)->applies($operator) && app(CardPolicy::class)->hasInstantWins($order),
        ]);
    }

    /** The customer is back from the payment page: check with the provider (never trust the redirect alone). */
    public function return(Request $request, Order $order, ConfirmPayment $confirm, Basket $basket): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        try {
            $order = $confirm($order, $this->current->get());
        } catch (PaymentFailed|LockTimeoutException) {
            // The provider can't be reached right now (or another check is still running): the order stays pending and is checked again by its
            // notification or the order expiry job. The order page says the payment is being checked.
            return to_route('store.orders.show', $order);
        }

        if ($order->status === 'failed') {
            $message = $order->card_funding !== null && $order->failure_reason
                ? $order->failure_reason // refused under the credit card rules: say why
                : 'Your payment didn’t go through, so you haven’t been charged. Please try again.';
            $basket->restoreFrom($order); // their tickets are still in the basket to try again

            return to_route('store.basket')->withErrors(['basket' => $message]);
        }

        return to_route('store.orders.show', $order);
    }

    public function testPayment(Request $request, Order $order): View
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->gateway === 'test' && $this->current->get()->payment_provider === 'test', 404);

        return view('storefront.test-payment', ['order' => $order]);
    }

    public function completeTestPayment(Request $request, Order $order, ConfirmPayment $confirm): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->gateway === 'test' && $this->current->get()->payment_provider === 'test' && $order->isPending(), 404);
        $reference = match ($request->input('outcome')) {
            'pay' => TestGateway::PAID,
            'pay_credit' => TestGateway::PAID_CREDIT,
            default => TestGateway::DECLINED,
        };
        $order->forceFill(['gateway_payment_reference' => $reference])->save();

        return to_route('store.checkout.return', $order);
    }

    /**
     * Cashflows' status-change notification. It is only a prompt: the status comes from asking Cashflows
     * (ConfirmPayment), so a forged notification can't fulfil anything.
     */
    public function cashflowsWebhook(Request $request, ConfirmPayment $confirm): JsonResponse
    {
        $job = (string) $request->input('paymentJobReference');
        $payment = (string) $request->input('paymentReference');
        $order = $job !== '' ? Order::where('gateway', 'cashflows')->where('gateway_reference', $job)->first() : null;
        if ($order !== null) {
            try {
                $confirm($order, $this->current->get());
            } catch (\Throwable $e) {
                Log::error('Cashflows notification not processed', ['order' => $order->reference, 'error' => $e->getMessage()]);

                return response()->json(['error' => 'retry'], 503); // Cashflows retries
            }
        }

        return response()->json(['paymentJobReference' => $job, 'paymentReference' => $payment]);
    }

    /**
     * DNA's payment result. Its signature is checked, and even then it is only a prompt: the status comes from
     * asking DNA (ConfirmPayment), so a forged result can't fulfil anything.
     */
    public function dnaCallback(Request $request, ConfirmPayment $confirm, DnaGateway $dna): JsonResponse
    {
        $operator = $this->current->get();
        $result = $request->json()->all() ?: $request->all();
        preg_match('/"amount"\s*:\s*"?([0-9.]+)"?/', (string) $request->getContent(), $m);
        $amount = $m[1] ?? (string) ($result['amount'] ?? '');
        if (! $dna->validSignature($operator, $result, $amount)) {
            Log::warning('DNA payment result with a bad signature', ['invoiceId' => $result['invoiceId'] ?? null]);

            return response()->json(['error' => 'signature'], 400);
        }
        $order = Order::where('gateway', 'dna')->where('reference', (string) ($result['invoiceId'] ?? ''))->first();
        if ($order !== null) {
            try {
                $confirm($order, $operator);
            } catch (\Throwable $e) {
                Log::error('DNA payment result not processed', ['order' => $order->reference, 'error' => $e->getMessage()]);

                return response()->json(['error' => 'retry'], 503);
            }
        }

        return response()->json(['ok' => true]);
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        abort_unless($order->customer_id === $request->user('customer')?->id, 404);
    }
}
