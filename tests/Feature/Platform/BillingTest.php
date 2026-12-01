<?php

namespace Tests\Feature\Platform;

use App\Billing\Invoicer;
use App\Mail\InvoiceIssued;
use App\Mail\InvoicePaymentFailed;
use App\Models\Invoice;
use App\Models\Operator;
use App\Models\Plan;
use App\Models\PlatformFee;
use App\Models\User;
use App\Payments\Cashflows\CashflowsClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

/** RaffleLabs' monthly bill to operators: £80 a month from going live plus 10p per paid order, taken from a saved card. */
class BillingTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    private Operator $operator;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', 'Europe/London'));
        $plan = Plan::where('key', 'platform')->first() ?? Plan::create(['key' => 'platform', 'name' => 'RaffleLabs Platform', 'monthly_price_pence' => 8000, 'per_order_fee_pence' => 10]);
        $this->operator = $this->makeOperator(['contact_email' => 'owner@site.test']);
        $this->operator->forceFill(['plan_id' => $plan->id, 'status' => 'live', 'went_live_at' => CarbonImmutable::parse('2026-11-16 09:00', 'Europe/London')])->save();
        config(['payments.rafflelabs_cashflows' => ['configuration_id' => 'RL', 'api_key' => 'rl-key', 'environment' => 'integration']]);
        $this->base = CashflowsClient::HOSTS['integration'];
    }

    private function fees(int $count, string $when): void
    {
        foreach (range(1, $count) as $i) {
            PlatformFee::create(['operator_id' => $this->operator->id, 'order_reference' => "ORD-{$when}-{$i}", 'order_total_pence' => 500, 'fee_pence' => 10, 'charged_at' => CarbonImmutable::parse($when, 'Europe/London')->utc()]);
        }
    }

    private function app(string $path): string
    {
        return 'http://'.config('platform.app_host').$path;
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        $this->operator->users()->attach($owner->id, ['role' => 'owner']);

        return $owner;
    }

    public function test_the_first_month_is_charged_from_the_day_the_site_went_live_plus_10p_an_order(): void
    {
        $this->fees(250, '2026-11-20 10:00');
        $this->fees(3, '2026-12-01 00:30'); // December (UK time): not on November's bill

        $amounts = app(Invoicer::class)->amounts($this->operator, CarbonImmutable::parse('2026-11-01', 'Europe/London'));
        // Live 16–30 November: 15 of 30 days of £80 = £40, plus 250 orders × 10p = £25.
        $this->assertSame(['monthly_pence' => 4000, 'orders_count' => 250, 'per_order_pence' => 10, 'order_fees_pence' => 2500, 'total_pence' => 6500], $amounts);

        // A full month after that.
        $this->assertSame(8000 + 30, app(Invoicer::class)->amounts($this->operator, CarbonImmutable::parse('2026-12-01', 'Europe/London'))['total_pence']);
    }

    public function test_nothing_is_charged_before_a_site_goes_live(): void
    {
        $this->operator->forceFill(['went_live_at' => null, 'status' => 'onboarding'])->save();
        $this->assertNull(app(Invoicer::class)->raise($this->operator, CarbonImmutable::parse('2026-11-01', 'Europe/London')));
    }

    public function test_invoices_are_raised_once_a_month_and_emailed(): void
    {
        $this->fees(10, '2026-11-20 10:00');
        $this->artisan('billing:invoice')->assertSuccessful();
        $this->artisan('billing:invoice')->assertSuccessful(); // safe to run again

        $invoice = Invoice::sole();
        $this->assertSame(['RL-202611-'.str_pad((string) $this->operator->id, 4, '0', STR_PAD_LEFT), '2026-11-01', '2026-11-30', 4100, 'due'],
            [$invoice->number, $invoice->period_start->toDateString(), $invoice->period_end->toDateString(), $invoice->total_pence, $invoice->status]);
        Mail::assertSent(InvoiceIssued::class, 1);
    }

    public function test_saving_a_card_then_paying_invoices_from_it(): void
    {
        Http::fake([
            "{$this->base}/payment-jobs" => Http::sequence()
                ->push(['data' => ['reference' => 'PARENT1'], 'links' => ['action' => ['url' => 'https://secure-int.cashflows.com/hpp/PARENT1']]], 201)
                ->push(['data' => ['reference' => 'CHILD1', 'payments' => [['reference' => 'CP1', 'status' => 'Pending']]]], 201),
            "{$this->base}/payment-jobs/PARENT1" => Http::response(['data' => ['payments' => [['reference' => 'V1', 'status' => 'Verified', 'attributes' => ['cashFlowsAcquiringDetails' => '{"TruncatedCardNumber":"424242******4242"}']]]]]),
            "{$this->base}/payment-jobs/CHILD1/payments/CP1" => Http::response(['data' => ['status' => 'Paid', 'amountToCollect' => '41.00']]),
        ]);
        $this->fees(10, '2026-11-20 10:00');
        $invoice = app(Invoicer::class)->raise($this->operator, CarbonImmutable::parse('2026-11-01', 'Europe/London'));
        $owner = $this->owner();
        $slug = $this->operator->slug;

        $this->actingAs($owner)->post($this->app("/sites/{$slug}/billing/card"))->assertRedirect('https://secure-int.cashflows.com/hpp/PARENT1');
        Http::assertSent(fn ($r) => $r->url() === "{$this->base}/payment-jobs" && $r['amountToCollect'] === '0.00'
            && $r['options'] === ['IsRecurringPaymentJobParent'] && $r['recurrenceCriteria']['recurrenceType'] === 'Unscheduled'
            && $r->header('ConfigurationId')[0] === 'RL');

        // Back from Cashflows: the card is saved, and the unpaid invoice is taken from it straight away.
        $this->actingAs($owner)->get($this->app("/sites/{$slug}/billing/card"))->assertRedirect()->assertSessionHas('success');
        $this->operator->refresh();
        $this->assertSame(['PARENT1', '4242', null], [$this->operator->billing_card_job, $this->operator->billing_card_last4, $this->operator->billing_card_pending_job]);
        Http::assertSent(fn ($r) => $r->url() === "{$this->base}/payment-jobs" && ($r['parentPaymentJobReference'] ?? null) === 'PARENT1'
            && $r['amountToCollect'] === '41.00' && $r['order']['orderNumber'] === $invoice->number);
        $this->assertSame(['paid', 'card'], [$invoice->refresh()->status, $invoice->paid_by]);

        $this->actingAs($owner)->get($this->app("/sites/{$slug}/billing"))->assertOk()
            ->assertInertia(fn ($p) => $p->component('operator/billing')->where('card.last4', '4242')->where('invoices.0.status', 'paid')->where('month.orders_count', 0));
        $this->actingAs($owner)->get($this->app("/sites/{$slug}/billing/invoices/{$invoice->id}"))->assertOk()->assertSee($invoice->number)->assertSee('£41');
    }

    public function test_a_declined_charge_is_retried_and_the_operator_is_told(): void
    {
        $this->operator->forceFill(['billing_card_job' => 'PARENT1', 'billing_card_last4' => '4242'])->save();
        Http::fake([
            "{$this->base}/payment-jobs" => Http::response(['data' => ['reference' => 'CHILD2', 'payments' => [['reference' => 'CP2']]]], 201),
            "{$this->base}/payment-jobs/CHILD2/payments/CP2" => Http::response(['data' => ['status' => 'Declined']]),
        ]);
        $this->fees(5, '2026-11-20 10:00');
        $invoice = app(Invoicer::class)->raise($this->operator, CarbonImmutable::parse('2026-11-01', 'Europe/London'));

        $this->artisan('billing:charge')->assertSuccessful();
        $invoice->refresh();
        $this->assertSame(['failed', 1], [$invoice->status, $invoice->attempts]);
        $this->assertTrue($invoice->next_attempt_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));
        Mail::assertSent(InvoicePaymentFailed::class, fn ($m) => $m->hasTo('owner@site.test') && $m->willRetry);

        $this->artisan('billing:charge')->assertSuccessful(); // not due again yet
        $this->assertSame(1, $invoice->refresh()->attempts);
    }

    public function test_without_a_card_invoices_wait(): void
    {
        Http::fake();
        $this->fees(5, '2026-11-20 10:00');
        $invoice = app(Invoicer::class)->raise($this->operator, CarbonImmutable::parse('2026-11-01', 'Europe/London'));
        $this->artisan('billing:charge')->assertSuccessful();
        $this->assertSame(['due', 0, 'No card saved yet.'], [$invoice->refresh()->status, $invoice->attempts, $invoice->last_error]);
        Http::assertNothingSent();
    }

    public function test_only_owners_see_billing_and_only_their_own_invoices(): void
    {
        $invoice = Invoice::create(['operator_id' => $this->operator->id, 'number' => 'RL-1', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'total_pence' => 100]);
        $staff = User::factory()->create();
        $this->operator->users()->attach($staff->id, ['role' => 'admin']);
        $this->actingAs($staff)->get($this->app("/sites/{$this->operator->slug}/billing"))->assertForbidden();

        $other = $this->makeOperator(['slug' => 'other-site']);
        $otherOwner = User::factory()->create();
        $other->users()->attach($otherOwner->id, ['role' => 'owner']);
        $this->actingAs($otherOwner)->get($this->app("/sites/other-site/billing/invoices/{$invoice->id}"))->assertNotFound();
    }

    public function test_platform_admins_record_payments_cancel_and_see_totals(): void
    {
        $invoice = Invoice::create(['operator_id' => $this->operator->id, 'number' => 'RL-2', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'total_pence' => 4100, 'status' => 'failed']);
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        $user = User::factory()->create();

        $this->actingAs($user)->get($this->app('/admin/billing'))->assertForbidden();
        $this->actingAs($user)->put($this->app("/admin/billing/{$invoice->id}"), ['action' => 'paid'])->assertForbidden();

        $this->actingAs($admin)->get($this->app('/admin/billing'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/billing')->where('totals.outstanding_pence', 4100)->where('invoices.data.0.number', 'RL-2'));
        $this->actingAs($admin)->put($this->app("/admin/billing/{$invoice->id}"), ['action' => 'paid'])->assertSessionHas('success');
        $this->assertSame(['paid', 'manual'], [$invoice->refresh()->status, $invoice->paid_by]);
        $this->actingAs($admin)->put($this->app("/admin/billing/{$invoice->id}"), ['action' => 'void'])->assertSessionHas('success');
        $this->assertSame('void', $invoice->refresh()->status);
    }
}
