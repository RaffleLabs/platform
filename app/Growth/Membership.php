<?php

namespace App\Growth;

use App\Customers\Wallet;
use App\Mail\CustomerNotice;
use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Membership as MembershipModel;
use App\Models\Tenant\MembershipPlan;
use App\Payments\Cards\CardDetails;
use App\Payments\Cashflows\CashflowsClient;
use App\Payments\PaymentFailed;
use App\Storefront\Mailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The members' club: a monthly payment that adds site credit to the member's account every month.
 *
 * Joining pays the first month on the operator's own Cashflows account and saves the card for repeat payments
 * (Cashflows "Unscheduled" recurring, the same way RaffleLabs bills operators); test-mode sites use a simulated
 * page. Each month renew() takes the next payment and adds the credit. Members cancel any time from their
 * account (it runs to the end of the month already paid). A member who takes a break or closes their account is
 * cancelled straight away, and a payment never goes over their monthly spending limit (prize draw code 1.4, 1.5).
 */
class Membership
{
    private const OK = ['Paid', 'Verified'];

    private const FAILED = ['Failed', 'Declined', 'Cancelled', 'Canceled', 'Expired', 'Rejected', 'Voided', 'Abandoned'];

    public const MAX_FAILED = 3;

    public function __construct(private Wallet $wallet, private Mailer $mailer) {}

    public static function supported(Operator $operator): bool
    {
        return in_array($operator->payment_provider, ['test', 'cashflows'], true);
    }

    /** Starts joining; returns the page to send the customer to. */
    public function start(Operator $operator, Customer $customer, MembershipPlan $plan, string $returnUrl): string
    {
        if (! self::supported($operator) || ! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'Membership isn’t available right now.']);
        }
        if ($block = $customer->entryBlock()) {
            throw ValidationException::withMessages(['plan' => $block]);
        }
        if (MembershipModel::where('customer_id', $customer->id)->whereIn('status', ['active', 'past_due'])->exists()) {
            throw ValidationException::withMessages(['plan' => 'You’re already a member. You can change plan by cancelling and joining again at the end of your month.']);
        }
        if ($customer->monthly_limit_pence !== null && $plan->price_pence > max(0, $customer->monthly_limit_pence - $customer->spentThisMonth())) {
            throw ValidationException::withMessages(['plan' => 'This would take you over your monthly spending limit.']);
        }

        $membership = MembershipModel::create(['customer_id' => $customer->id, 'membership_plan_id' => $plan->id, 'status' => 'pending', 'gateway' => $operator->payment_provider]);
        if ($operator->payment_provider === 'test') {
            return url('/members/test-pay/'.$membership->id);
        }

        $response = $this->client($operator)->send('POST', '/payment-jobs', [
            'amountToCollect' => CashflowsClient::amount($plan->price_pence),
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'options' => ['IsRecurringPaymentJobParent'],
            'recurrenceCriteria' => ['recurrenceType' => 'Unscheduled'],
            'order' => ['orderNumber' => 'MEM-'.$membership->id.'-1', 'billingIdentity' => ['emailAddress' => $customer->email]],
            'parameters' => ['returnUrlSuccess' => $returnUrl, 'returnUrlFailed' => $returnUrl, 'returnUrlCancelled' => $returnUrl],
        ]);
        $job = $response->json('data.reference');
        $action = $response->json('links.action.url');
        if (! $response->successful() || ! $job || ! $action) {
            $membership->forceFill(['status' => 'cancelled'])->save();
            Log::warning('Membership payment not started', ['membership' => $membership->id, 'status' => $response->status()]);
            throw new PaymentFailed('We couldn’t start the card payment. Please try again in a moment.');
        }
        $membership->forceFill(['gateway_data' => ['parent' => (string) $job]])->save();

        return $action;
    }

    /** Back from the payment page: true once the first month is paid and the membership is active. */
    public function complete(Operator $operator, MembershipModel $membership, ?string $testOutcome = null): bool
    {
        if ($membership->status !== 'pending') {
            return $membership->isCurrent();
        }
        if ($membership->gateway === 'test') {
            if ($testOutcome !== 'pay') {
                $membership->forceFill(['status' => 'cancelled'])->save();

                return false;
            }
            $last4 = '4242';
        } else {
            $parent = $membership->gateway_data['parent'] ?? null;
            $response = $this->client($operator)->send('GET', "/payment-jobs/{$parent}");
            $payments = (array) ($response->json('data.payments') ?? []);
            $status = (string) (($payments ? end($payments) : [])['status'] ?? $response->json('data.status') ?? '');
            if (! $response->successful() || ! in_array($status, self::OK, true)) {
                if (in_array($status, self::FAILED, true)) {
                    $membership->forceFill(['status' => 'cancelled'])->save();
                }

                return false;
            }
            [, $last4] = CardDetails::fromMasked((string) CashflowsClient::find($response->json(), ['TruncatedCardNumber', 'truncatedCardNumber', 'maskedCardNumber']));
        }

        $activated = DB::transaction(function () use ($membership, $last4) {
            // The return page and a refresh can both get here: only the first activates it (and adds the credit).
            $locked = MembershipModel::whereKey($membership->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return false;
            }
            $locked->forceFill(['status' => 'active', 'card_last4' => $last4, 'current_period_ends_at' => now()->addMonthNoOverflow()])->save();
            $membership->setRawAttributes($locked->getAttributes(), true);
            $this->paid($membership, 'first');

            return true;
        });
        if (! $activated) {
            return $membership->refresh()->isCurrent();
        }
        $this->mailer->send($membership->customer->email, new CustomerNotice('membership', 'Welcome to the '.$membership->plan->name, [
            'membership' => $membership->fresh('plan'), 'event' => 'joined',
        ]));

        return true;
    }

    /** Monthly: take the next payment for memberships whose month has ended (safe to run every hour). */
    public function renew(Operator $operator): int
    {
        // Joins whose first payment hadn't settled when the customer came back: finish them now, or give up after two days.
        MembershipModel::where('status', 'pending')->where('gateway', '!=', 'test')->each(function (MembershipModel $m) use ($operator) {
            try {
                if (! $this->complete($operator, $m) && $m->refresh()->status === 'pending' && $m->created_at->lt(now()->subDays(2))) {
                    $m->forceFill(['status' => 'cancelled'])->save();
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        $done = 0;
        MembershipModel::with('plan', 'customer')->whereIn('status', ['active', 'past_due'])->where('current_period_ends_at', '<=', now())
            ->each(function (MembershipModel $m) use ($operator, &$done) {
                $customer = $m->customer;
                if ($m->cancel_at_period_end !== null || $customer === null || $customer->entryBlock() !== null || ! $m->plan->is_active) {
                    $this->end($m, $customer?->entryBlock() ? 'paused because your account can’t enter right now' : 'cancelled as you asked');

                    return;
                }
                if ($customer->monthly_limit_pence !== null && $m->plan->price_pence > max(0, $customer->monthly_limit_pence - $customer->spentThisMonth())) {
                    $this->end($m, 'cancelled because this month’s payment would go over your spending limit');

                    return;
                }
                $pending = $m->gateway_data['pending'] ?? null;
                $result = $m->gateway === 'test' ? 'paid' : ($pending ? $this->status($operator, $pending) : $this->charge($operator, $m));
                if ($result === 'pending') {
                    return;
                }
                $data = $m->gateway_data ?? [];
                unset($data['pending']);
                if ($result === 'paid') {
                    DB::transaction(function () use ($m, $data) {
                        $m->forceFill(['status' => 'active', 'failed_attempts' => 0, 'gateway_data' => $data,
                            'current_period_ends_at' => $m->current_period_ends_at->copy()->addMonthNoOverflow()])->save();
                        $this->paid($m, 'renewal');
                    });
                    $done++;

                    return;
                }
                $attempts = $m->failed_attempts + 1;
                $m->payments()->create(['amount_pence' => $m->plan->price_pence, 'status' => 'failed', 'reference' => null]);
                if ($attempts >= self::MAX_FAILED) {
                    $m->forceFill(['gateway_data' => $data, 'failed_attempts' => $attempts])->save();
                    $this->end($m, 'cancelled because the payment didn’t go through after three tries');

                    return;
                }
                // Try again in two days.
                $m->forceFill(['status' => 'past_due', 'failed_attempts' => $attempts, 'gateway_data' => $data, 'current_period_ends_at' => now()->addDays(2)])->save();
            });

        return $done;
    }

    public function cancel(MembershipModel $m): void
    {
        $m->forceFill(['cancel_at_period_end' => now()])->save();
    }

    public function resume(MembershipModel $m): void
    {
        $m->forceFill(['cancel_at_period_end' => null])->save();
    }

    /** Ends a membership at once (a break, a closed account), with no further payments. */
    public function endNow(Customer $customer, string $why): void
    {
        MembershipModel::where('customer_id', $customer->id)->whereIn('status', ['active', 'past_due', 'pending'])->get()
            ->each(fn (MembershipModel $m) => $this->end($m, $why));
    }

    private function paid(MembershipModel $m, string $kind): void
    {
        $m->payments()->create(['amount_pence' => $m->plan->price_pence, 'status' => 'paid', 'reference' => $kind]);
        if ($m->plan->credit_pence > 0) {
            $this->wallet->credit($m->customer, $m->plan->credit_pence, 'membership', 'membership:'.$m->id.':'.$m->payments()->count(), $m->plan->name);
        }
    }

    private function end(MembershipModel $m, string $why): void
    {
        $m->forceFill(['status' => 'cancelled', 'cancel_at_period_end' => $m->cancel_at_period_end ?? now()])->save();
        if ($m->customer) {
            $this->mailer->send($m->customer->email, new CustomerNotice('membership', 'Your '.$m->plan->name.' membership has ended', [
                'membership' => $m, 'event' => 'ended', 'why' => $why,
            ]));
        }
    }

    private function charge(Operator $operator, MembershipModel $m): string
    {
        $count = $m->payments()->count() + 1;
        $response = $this->client($operator)->send('POST', '/payment-jobs', [
            'amountToCollect' => CashflowsClient::amount($m->plan->price_pence),
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'parentPaymentJobReference' => $m->gateway_data['parent'] ?? null,
            'order' => ['orderNumber' => 'MEM-'.$m->id.'-'.$count],
            'recurrenceCriteria' => ['recurrenceType' => 'Unscheduled'],
        ]);
        $job = $response->json('data.reference');
        if (! $response->successful() || ! $job) {
            return 'failed';
        }
        $m->forceFill(['gateway_data' => ['pending' => (string) $job] + ($m->gateway_data ?? [])])->save();

        return $this->status($operator, (string) $job);
    }

    private function status(Operator $operator, string $job): string
    {
        $response = $this->client($operator)->send('GET', "/payment-jobs/{$job}");
        $payments = (array) ($response->json('data.payments') ?? []);
        $status = (string) (($payments ? end($payments) : [])['status'] ?? $response->json('data.status') ?? '');

        return match (true) {
            ! $response->successful() => 'pending',
            in_array($status, self::OK, true) => 'paid',
            in_array($status, self::FAILED, true) => 'failed',
            default => 'pending',
        };
    }

    private function client(Operator $operator): CashflowsClient
    {
        return new CashflowsClient($operator->payment_settings ?? []);
    }
}
