<?php

namespace Tests\Feature\Storefront;

use App\Customers\CashWallet;
use App\Growth\Membership as MembershipActions;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\DiscountCode;
use App\Models\Tenant\Membership;
use App\Models\Tenant\MembershipPlan;
use App\Models\Tenant\Order;
use App\Models\Tenant\Withdrawal;
use App\Models\User;
use App\Payments\PaymentFailed;
use App\Payments\PaymentStatus;
use App\Payments\TestGateway;
use App\Support\OutboundUrl;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Facades\Verity;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Regression tests for the December 2026 bug sweep. */
class BugSweepTest extends StorefrontTestCase
{
    private User $owner;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
        $this->staff = User::factory()->create();
        $this->operator->users()->attach($this->staff->id, ['role' => 'staff']);
    }

    private function admin(string $path): string
    {
        return 'http://localhost/sites/northstar'.$path;
    }

    /** Basket → checkout → (test) payment. */
    private function buy(Customer $customer, int $competitionId, int $quantity, string $outcome = 'pay'): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        if ($order->status === 'pending') {
            $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => $outcome]);
            $this->get($this->url("/checkout/return/{$order->reference}"));
        }

        return $this->inOperator($this->operator, fn () => $order->refresh()->load('lines'));
    }

    public function test_tickets_that_cant_be_entered_are_refunded_at_what_was_paid_not_the_list_price(): void
    {
        $c = $this->competition(); // £1.99 a ticket
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => DiscountCode::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50]));

        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 5])->assertSessionHasNoErrors(); // £9.95
        $this->post($this->url('/basket/discount'), ['code' => 'HALF']);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->assertSame(498, $order->total_pence);

        // The competition is cancelled while the customer is on the payment page.
        $this->inOperator($this->operator, fn () => Competition::whereKey($c->id)->update(['cancelled_at' => now()]));
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        $this->inOperator($this->operator, function () use ($order, $customer) {
            $this->assertSame('refused', $order->lines()->first()->status);
            $this->assertSame(498, $customer->refresh()->credit_pence); // not £9.95
        });
    }

    public function test_a_withdrawal_can_only_be_handled_once(): void
    {
        $customer = $this->customer();
        $withdrawal = $this->inOperator($this->operator, function () use ($customer) {
            app(CashWallet::class)->credit($customer, 2000, 'instant_win');

            return app(CashWallet::class)->requestWithdrawal($customer, 1500, ['name' => 'Alex Smith', 'sort_code' => '123456', 'account_number' => '12345678']);
        });

        $this->inOperator($this->operator, function () use ($withdrawal, $customer) {
            $stale = Withdrawal::find($withdrawal->id); // a second admin's copy, loaded before the first acted
            app(CashWallet::class)->reject($withdrawal, $this->owner->id, 'Wrong account details');
            try {
                app(CashWallet::class)->reject($stale, $this->owner->id, 'Pressed twice');
                $this->fail('A handled withdrawal was handled again.');
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
            $this->assertSame(2000, $customer->refresh()->cash_pence); // returned once, not twice
        });
    }

    public function test_staff_edit_drafts_and_see_reports_but_cant_change_live_competitions_or_winners(): void
    {
        $c = $this->competition();
        $this->actingAs($this->staff)->get($this->admin('/reports'))->assertOk();
        $this->actingAs($this->staff)->post($this->admin("/competitions/{$c->id}/archive"))->assertForbidden();
        $this->actingAs($this->staff)->post($this->admin("/competitions/{$c->id}"), ['subtitle' => 'Changed by staff'])->assertForbidden();
        $this->actingAs($this->staff)->post($this->admin('/categories'), ['name' => 'Cars'])->assertForbidden();
        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}/archive"))->assertRedirect();
    }

    public function test_the_competition_page_shows_the_ticket_limit_without_template_code(): void
    {
        $limited = $this->competition(['max_per_person' => 25]);
        $this->get($this->url('/competitions/'.$limited->slug))->assertOk()
            ->assertSee('with a limit of 25 per person')->assertDontSee('@if', false)->assertDontSee('@endif', false);
    }

    public function test_the_membership_page_opens(): void
    {
        $this->signIn($this->customer())->get($this->url('/account/membership'))->assertOk()->assertSee('You’re not a member', false);
    }

    public function test_refunded_tickets_leave_the_entry_list_and_the_customers_tickets(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $kept = $this->buy($customer, $c->id, 2);
        $refunded = $this->buy($customer, $c->id, 3);
        $this->actingAs($this->owner)->post($this->admin("/orders/{$refunded->reference}/refund"), ['method' => 'credit', 'reason' => 'Bought twice'])
            ->assertSessionHasNoErrors();

        $csv = $this->actingAs($this->owner)->get($this->admin("/competitions/{$c->id}/entries.csv"))->assertOk()->streamedContent();
        $this->assertSame(2, substr_count($csv, $kept->reference));
        $this->assertStringNotContainsString($refunded->reference, $csv);

        $page = $this->signIn($customer)->get($this->url('/account'))->assertOk();
        $this->assertSame(2, preg_match_all('/class="ticket[ "]/', $page->getContent())); // ticket chips
    }

    public function test_webhooks_and_push_endpoints_cant_point_at_private_networks(): void
    {
        foreach (['https://localhost/hook', 'https://127.0.0.1/hook', 'https://169.254.169.254/latest/meta-data', 'https://10.0.0.5/hook', 'https://[::1]/hook'] as $url) {
            $this->assertFalse(OutboundUrl::isPublic($url), $url);
            $this->actingAs($this->owner)->post($this->admin('/settings/webhooks'), ['url' => $url, 'events' => ['order.paid']])->assertSessionHasErrors('url');
        }
        $this->assertTrue(OutboundUrl::isPushEndpoint('https://fcm.googleapis.com/fcm/send/abc'));
        $this->assertTrue(OutboundUrl::isPushEndpoint('https://web.push.apple.com/QHx'));
        $this->assertFalse(OutboundUrl::isPushEndpoint('https://169.254.169.254/'));
        $this->assertFalse(OutboundUrl::isPushEndpoint('https://fcm.googleapis.com.evil.example/x'));
    }

    public function test_a_declined_payment_keeps_the_tickets_in_the_basket(): void
    {
        $c = $this->competition();
        $order = $this->buy($this->customer(), $c->id, 4, 'decline');
        $this->assertSame('failed', $order->status);
        $this->get($this->url('/basket'))->assertOk()->assertSee($c->title);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors(); // and can try again straight away
    }

    public function test_instant_wins_cant_be_played_once_a_competition_is_being_cancelled(): void
    {
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5 credit', 500, 2, 'credit']]);
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 2);
        $line = $order->lines->first();
        $this->inOperator($this->operator, fn () => Competition::whereKey($c->id)->update(['cancelled_at' => now()]));

        $this->signIn($customer)->postJson($this->url("/orders/{$order->reference}/play/{$line->id}"), ['ticketIds' => []])->assertStatus(409);
        $this->inOperator($this->operator, function () use ($c, $customer) {
            $this->assertTrue(collect(Verity::entriesFor($c->verity_ref, $customer->ownerRef()))->every(fn ($e) => ! $e['revealed']));
        });
    }

    public function test_a_session_from_one_site_never_signs_anyone_in_on_another(): void
    {
        $other = $this->makeOperator(['name' => 'Other Prizes', 'slug' => 'otherprizes']);
        $this->inOperator($other, fn () => Customer::create(['first_name' => 'Victim', 'last_name' => 'Other', 'email' => 'victim@example.com', 'password' => 'password123', 'date_of_birth' => '1990-01-01']));
        $this->customer(); // customer 1 on Northstar too

        $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'password123'])->assertRedirect();
        $this->get($this->url('/account/details'))->assertOk()->assertSee('alex@example.com');

        // The same session presented to another site: not signed in there as its customer 1.
        $this->get('http://otherprizes.rafflelabs.test/account/details')->assertRedirect('http://otherprizes.rafflelabs.test/login');
    }

    public function test_an_unpaid_order_isnt_cancelled_while_its_payment_cant_be_checked(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1']);
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->travel(61)->minutes();

        // The provider can't be reached: the order may have been paid, so it stays open to be checked again.
        $this->app->bind(TestGateway::class, fn () => new class extends TestGateway
        {
            public function check(Order $order, Operator $operator): PaymentStatus
            {
                throw new PaymentFailed('Provider unavailable');
            }
        });
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('pending', $this->inOperator($this->operator, fn () => $order->refresh()->status));

        // A day on and still unreachable: closed.
        $this->travel(1)->days();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('cancelled', $this->inOperator($this->operator, fn () => $order->refresh()->status));
    }

    public function test_a_membership_is_credited_once_and_counts_toward_the_spending_limit(): void
    {
        $plan = $this->inOperator($this->operator, fn () => MembershipPlan::create(['name' => 'Club', 'price_pence' => 1000, 'credit_pence' => 1200]));
        $customer = $this->customer(['monthly_limit_pence' => 1500]);
        $this->signIn($customer)->post($this->url("/members/{$plan->id}/join"));
        $m = $this->inOperator($this->operator, fn () => Membership::sole());

        $this->inOperator($this->operator, function () use ($m) {
            $stale = Membership::find($m->id); // the return page and a refresh, both holding the pending membership
            $this->assertTrue(app(MembershipActions::class)->complete($this->operator, $m, 'pay'));
            $this->assertTrue(app(MembershipActions::class)->complete($this->operator, $stale->forceFill(['status' => 'pending']), 'pay'));
        });
        $this->inOperator($this->operator, function () use ($customer) {
            $this->assertSame(1200, $customer->refresh()->credit_pence); // credited once
            $this->assertSame(1000, $customer->spentThisMonth()); // the membership payment counts
        });
    }

    public function test_exports_dont_let_a_customer_name_run_as_a_spreadsheet_formula(): void
    {
        $this->customer(['first_name' => '=HYPERLINK("https://evil.example","Click")', 'marketing_opt_in' => true]);
        $csv = $this->actingAs($this->owner)->get($this->admin('/customers-marketing.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', "\n".$csv);
    }
}
