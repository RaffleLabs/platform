<?php

namespace Tests\Feature\Storefront;

use App\Billing\Terms;
use App\Growth\Affiliates;
use App\Growth\MarketingSync;
use App\Jobs\DeliverWebhook;
use App\Jobs\SyncMarketingContact;
use App\Mail\OrderConfirmed;
use App\Models\Tenant\Affiliate;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Membership;
use App\Models\Tenant\MembershipPlan;
use App\Models\Tenant\Order;
use App\Models\Tenant\PushSubscription;
use App\Models\Tenant\Webhook;
use App\Models\User;
use App\Tenancy\OperatorDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

class StandoutFeaturesTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function admin(string $path): string
    {
        return 'http://localhost/sites/northstar'.$path;
    }

    private function pay(Customer $customer, int $competitionId, int $quantity): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        return $this->inOperator($this->operator, fn () => $order->refresh());
    }

    public function test_an_influencer_link_counts_visits_sign_ups_and_sales(): void
    {
        $c = $this->competition();
        $this->actingAs($this->owner)->post($this->admin('/influencers'), [
            'name' => 'James', 'code' => 'james', 'commission_type' => 'percent', 'commission' => '10', 'window_days' => 30,
        ])->assertSessionHasNoErrors();

        $this->get($this->url('/?ref=JAMES'))->assertOk();
        $this->get($this->url('/competitions?ref=JAMES'))->assertOk(); // same visit: counted once
        $this->post($this->url('/register'), [
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
            'date_of_birth' => '1990-01-01', 'terms' => '1',
        ])->assertSessionHasNoErrors();
        $jo = $this->inOperator($this->operator, fn () => Customer::where('email', 'jo@example.com')->first());
        $order = $this->pay($jo, $c->id, 5); // £9.95

        $this->inOperator($this->operator, function () use ($order, $jo) {
            $a = Affiliate::where('code', 'JAMES')->first();
            $this->assertSame([1, $a->id, $a->id], [$a->clicks, $jo->refresh()->affiliate_id, $order->affiliate_id]);
            $this->assertSame(0, $order->affiliate_commission_pence, 'test-mode orders earn no commission');
        });

        // A real (non-test) paid order earns 10%.
        $this->inOperator($this->operator, function () use ($order) {
            $order->forceFill(['gateway' => 'cashflows'])->save();
            app(Affiliates::class)->paid($order);
            $this->assertSame(99, $order->refresh()->affiliate_commission_pence);
        });
        $this->actingAs($this->owner)->get($this->admin('/influencers'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('affiliates.0.signups', 1)->where('affiliates.0.earned_pence', 99));
    }

    public function test_a_customers_own_refer_a_friend_code_still_works(): void
    {
        $friend = $this->customer(['email' => 'friend@example.com']);
        $this->get($this->url('/?ref='.$friend->referral_code))->assertOk()->assertSessionHas('referral', $friend->referral_code);
    }

    public function test_a_mystery_box_must_have_a_prize_for_every_ticket(): void
    {
        $this->expectException(ValidationException::class);
        $this->competition(['is_mystery_box' => true, 'max_tickets' => 10], [['instant', '£5', 500, 6, 'credit'], ['instant', '£1', 100, 3, 'credit']]);
    }

    public function test_a_full_mystery_box_publishes_and_every_ticket_wins(): void
    {
        $c = $this->competition(['is_mystery_box' => true, 'max_tickets' => 10], [['instant', '£5', 500, 2, 'credit'], ['instant', '£1', 100, 8, 'credit']]);
        $this->get($this->url('/competitions/'.$c->slug))->assertOk()->assertSee('every ticket wins');
        $customer = $this->customer();
        $order = $this->pay($customer, $c->id, 3);
        $this->post($this->url("/orders/{$order->reference}/reveal"))->assertOk();
        $this->assertGreaterThanOrEqual(300, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));
    }

    public function test_trustpilot_gets_a_copy_of_order_emails_when_switched_on(): void
    {
        $this->actingAs($this->owner)->put($this->admin('/settings/emails'), [
            'welcome' => true, 'draw_results' => true, 'trustpilot_bcc' => 'northstar+abc@invite.trustpilot.com', 'trustpilot_when' => 'orders',
        ])->assertSessionHasNoErrors();
        $this->pay($this->customer(), $this->competition()->id, 1);
        Mail::assertSent(OrderConfirmed::class, fn ($m) => $m->hasBcc('northstar+abc@invite.trustpilot.com'));
    }

    public function test_the_results_post_has_the_winner_and_an_image(): void
    {
        $c = $this->competition();
        $this->pay($this->customer(), $c->id, 2);
        $this->travelTo($c->closes_at->copy()->addSeconds(20));
        $this->artisan('verity:process-due');
        $this->travel(2)->minutes();
        $this->artisan('verity:process-due');

        $this->actingAs($this->owner)->get($this->admin("/competitions/{$c->id}"))->assertOk()
            ->assertInertia(fn ($p) => $p->where('resultPost.caption', fn ($caption) => str_contains($caption, 'Win a car') && str_contains($caption, '/verify/')));
        $png = $this->actingAs($this->owner)->get($this->admin("/competitions/{$c->id}/result.png"))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame([1080, 1080], array_slice(getimagesizefromstring($png), 0, 2));
    }

    public function test_a_volume_rate_lowers_the_fee_past_the_threshold(): void
    {
        $terms = new Terms(8000, 10, 1000, 5);
        $this->assertSame(500, $terms->orderFees(50, 500));
        $this->assertSame(10_000 + 500 * 5, $terms->orderFees(1500, 15_000));
        $this->assertSame(15_000, (new Terms(8000, 10))->orderFees(1500, 15_000));
    }

    public function test_the_site_installs_as_an_app_and_takes_push_subscriptions(): void
    {
        config(['services.webpush.public_key' => 'BPublicKeyForTests', 'services.webpush.private_key' => 'private']);
        $this->get($this->url('/manifest.webmanifest'))->assertOk()->assertJsonPath('name', 'Northstar Prizes')->assertJsonPath('display', 'standalone');
        $this->get($this->url('/sw.js'))->assertOk()->assertHeader('Content-Type', 'application/javascript');
        $png = $this->get($this->url('/app-icon.png'))->assertOk()->getContent();
        $this->assertSame([512, 512], array_slice(getimagesizefromstring($png), 0, 2));

        $customer = $this->customer();
        $this->signIn($customer)->postJson($this->url('/push/subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'key', 'auth' => 'auth'],
        ])->assertOk();
        $this->assertSame($customer->id, $this->inOperator($this->operator, fn () => PushSubscription::sole()->customer_id));

        $this->actingAs($this->owner)->get($this->admin('/notifications'))->assertOk()->assertInertia(fn ($p) => $p->where('subscribers', 1));
    }

    public function test_webhooks_are_signed_and_sent_when_an_order_is_paid(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->post($this->admin('/settings/webhooks'), ['url' => 'https://hooks.example.com/rl', 'events' => ['order.paid']])
            ->assertSessionHasNoErrors()->assertSessionHas('webhook_secret');
        $this->pay($this->customer(), $this->competition()->id, 1);
        Queue::assertPushed(DeliverWebhook::class, fn ($job) => $job->payload['event'] === 'order.paid' && $job->payload['data']['total_pence'] === 199);

        // Delivering it signs the body with the secret.
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        $job = Queue::pushed(DeliverWebhook::class)->first();
        $job->handle(app(OperatorDatabase::class));
        $secret = $this->inOperator($this->operator, fn () => Webhook::sole()->secret);
        Http::assertSent(fn ($request) => $request->header('X-RaffleLabs-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), $secret));
        $this->assertNotNull($this->inOperator($this->operator, fn () => Webhook::sole()->last_success_at));
    }

    public function test_klaviyo_is_checked_on_connect_and_customers_are_synced_with_consent(): void
    {
        Queue::fake();
        Http::fake(['a.klaviyo.com/api/lists/*' => Http::response(['data' => []], 200), 'a.klaviyo.com/*' => Http::response([], 202)]);
        $this->actingAs($this->owner)->post($this->admin('/settings/integrations'), ['service' => 'klaviyo', 'key' => 'pk_live', 'list' => 'AbC123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('pk_live', $this->operator->refresh()->integrations['klaviyo_key']);

        $customer = $this->customer(['marketing_opt_in' => true]);
        $this->inOperator($this->operator, fn () => app(MarketingSync::class)->sync($this->operator->refresh(), $customer));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'profile-subscription-bulk-create-jobs') && $r['data']['relationships']['list']['data']['id'] === 'AbC123');

        $onBreak = $this->customer(['email' => 'b@example.com', 'marketing_opt_in' => true, 'excluded_until' => now()->addWeek()]);
        $this->inOperator($this->operator, fn () => app(MarketingSync::class)->sync($this->operator->refresh(), $onBreak));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'profile-subscription-bulk-delete-jobs'));

        $this->post($this->url('/register'), [
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
            'date_of_birth' => '1990-01-01', 'terms' => '1', 'marketing_opt_in' => '1',
        ]);
        Queue::assertPushed(SyncMarketingContact::class);
    }

    public function test_members_join_get_monthly_credit_and_can_cancel(): void
    {
        $this->actingAs($this->owner)->post($this->admin('/members/plans'), ['name' => 'Gold club', 'price' => '20', 'credit' => '25'])->assertSessionHasNoErrors();
        $plan = $this->inOperator($this->operator, fn () => MembershipPlan::sole());
        $this->get($this->url('/members'))->assertOk()->assertSee('Gold club')->assertSee('£25');

        $customer = $this->customer();
        $this->signIn($customer)->post($this->url("/members/{$plan->id}/join"))->assertRedirect();
        $membership = $this->inOperator($this->operator, fn () => Membership::sole());
        $this->post($this->url("/members/test-pay/{$membership->id}"), ['outcome' => 'pay'])->assertRedirect('/account/membership');
        $this->assertSame(2500, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));

        // A month later the renewal adds another month of credit.
        $this->travel(32)->days();
        $this->artisan('memberships:renew', ['--operator' => 'northstar'])->assertSuccessful();
        $this->assertSame(5000, $this->inOperator($this->operator, fn () => $customer->refresh()->credit_pence));

        // Cancelling keeps it to the end of the month, then it ends with no further payment.
        $this->signIn($customer)->post($this->url('/account/membership/cancel'))->assertSessionHas('status');
        $this->travel(32)->days();
        $this->artisan('memberships:renew', ['--operator' => 'northstar']);
        $this->assertSame(['cancelled', 5000], $this->inOperator($this->operator, fn () => [$membership->refresh()->status, $customer->refresh()->credit_pence]));
    }

    public function test_taking_a_break_ends_a_membership(): void
    {
        $plan = $this->inOperator($this->operator, fn () => MembershipPlan::create(['name' => 'Club', 'price_pence' => 1000, 'credit_pence' => 1200]));
        $customer = $this->customer();
        $this->signIn($customer)->post($this->url("/members/{$plan->id}/join"));
        $m = $this->inOperator($this->operator, fn () => Membership::sole());
        $this->post($this->url("/members/test-pay/{$m->id}"), ['outcome' => 'pay']);
        $this->post($this->url('/account/break'), ['period' => '7d'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->inOperator($this->operator, fn () => $m->refresh()->status));
    }
}
