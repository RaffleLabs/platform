<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Orders\ConfirmPayment;
use App\Orders\DiscountCalculator;
use App\Orders\FulfilOrder;
use App\Orders\ReleaseOrder;
use App\Orders\StartCheckout;
use App\Payments\Gateways;
use App\Payments\PaymentFailed;
use App\Payments\TestGateway;
use App\Storefront\Basket;
use App\Tenancy\CurrentOperator;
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
            'code' => $code,
            'discount' => $discount,
            'subtotal' => (int) $lines->sum('total_pence'),
            'credit' => $customer->credit_pence,
            'testMode' => $this->current->get()->payment_provider === 'test',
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

            return to_route('store.basket')->withErrors(['basket' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    /** The customer is back from the payment page: check with the provider (never trust the redirect alone). */
    public function return(Request $request, Order $order, ConfirmPayment $confirm): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $order = $confirm($order, $this->current->get());

        if ($order->status === 'failed') {
            return to_route('store.basket')->withErrors(['basket' => 'Your payment didn’t go through, so you haven’t been charged. Please try again.']);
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
        $paid = $request->input('outcome') === 'pay';
        $order->forceFill(['gateway_payment_reference' => $paid ? TestGateway::PAID : TestGateway::DECLINED])->save();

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

    private function authorizeOrder(Request $request, Order $order): void
    {
        abort_unless($order->customer_id === $request->user('customer')?->id, 404);
    }
}
