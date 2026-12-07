<?php

namespace Tests\Feature\Storefront;

use App\Customers\CashWallet;
use App\Http\Controllers\Storefront\UnsubscribeController;
use App\Mail\CustomerNotice;
use App\Mail\WithdrawalHandled;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\SavedBasket;
use App\Models\Tenant\Withdrawal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SellingToolsTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function pay(Customer $customer, int $competitionId, int $quantity, array $extra = []): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity] + $extra)->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        return $this->inOperator($this->operator, fn () => $order->refresh());
    }

    private function admin(string $path): string
    {
        return 'http://localhost/sites/northstar'.$path;
    }

    public function test_upsells_are_shown_and_counted_through_to_the_sale(): void
    {
        $car = $this->competition();
        $watch = $this->competition(['title' => 'Win a watch', 'slug' => 'win-a-watch', 'closes_at' => now()->addDay()]);
        $this->actingAs($this->owner)->put($this->admin('/offers/upsells'), ['enabled' => true, 'headline' => 'Add a watch?', 'mode' => 'auto'])
            ->assertSessionHasNoErrors();

        $customer = $this->customer();
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $car->id, 'quantity' => 1]);
        $this->get($this->url('/basket'))->assertOk()->assertSee('Add a watch?')->assertSee('Win a watch');

        // Added from the offer, then bought.
        $order = $this->pay($customer, $watch->id, 1, ['via' => 'basket']);
        $this->assertSame('fulfilled', $order->status);

        $stats = $this->inOperator($this->operator, fn () => DB::table('upsell_stats')->where('competition_id', $watch->id)->where('place', 'basket')->first());
        $this->assertGreaterThanOrEqual(1, $stats->impressions);
        $this->assertSame([1, 1, 199], [(int) $stats->clicks, (int) $stats->purchases, (int) $stats->revenue_pence]);

        $this->actingAs($this->owner)->get($this->admin('/offers'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('upsellReport.0.purchases', 1)->where('upsell.headline', 'Add a watch?'));
    }

    public function test_cash_instant_wins_go_to_the_cash_wallet_and_can_be_withdrawn(): void
    {
        $this->operator->forceFill(['cash_wallet' => true])->save();
        $c = $this->competition(['max_tickets' => 4], [['end', 'Car', 4_000_000, 1], ['instant', '£10 cash', 1000, 4, 'cash']]);
        $customer = $this->customer();
        $order = $this->pay($customer, $c->id, 2);
        $this->post($this->url("/orders/{$order->reference}/reveal"))->assertOk();

        $this->assertSame([2000, 0], $this->inOperator($this->operator, fn () => [$customer->refresh()->cash_pence, $customer->credit_pence]));

        // Withdraw £15: it leaves the balance at once.
        $this->signIn($customer)->post($this->url('/account/cash/withdraw'), ['amount' => '15', 'account_name' => 'Alex Smith', 'sort_code' => '12-34-56', 'account_number' => '12345678'])
            ->assertSessionHasNoErrors();
        $this->signIn($customer)->post($this->url('/account/cash/withdraw'), ['amount' => '10', 'account_name' => 'Alex Smith', 'sort_code' => '12-34-56', 'account_number' => '12345678'])
            ->assertSessionHasErrors('amount'); // only £5 left
        $this->post($this->url('/account/cash/to-credit'), ['amount' => '5'])->assertSessionHasNoErrors();
        $this->assertSame([0, 500], $this->inOperator($this->operator, fn () => [$customer->refresh()->cash_pence, $customer->credit_pence]));

        // The operator sees the bank details, pays and marks it paid: the details are then deleted.
        $withdrawal = $this->inOperator($this->operator, fn () => Withdrawal::sole());
        $this->actingAs($this->owner)->get($this->admin('/withdrawals'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('withdrawals.0.bank.account_number', '12345678'));
        $this->actingAs($this->owner)->post($this->admin("/withdrawals/{$withdrawal->id}/paid"))->assertSessionHasNoErrors();
        $this->inOperator($this->operator, function () use ($withdrawal) {
            $w = $withdrawal->refresh();
            $this->assertSame('paid', $w->status);
            $this->assertNull($w->payout_details);
        });
        Mail::assertSent(WithdrawalHandled::class);
    }

    public function test_a_rejected_withdrawal_goes_back_to_the_balance(): void
    {
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(CashWallet::class)->credit($customer, 2000, 'adjustment'));
        $this->signIn($customer)->post($this->url('/account/cash/withdraw'), ['amount' => '20', 'account_name' => 'A Smith', 'sort_code' => '123456', 'account_number' => '12345678']);
        $withdrawal = $this->inOperator($this->operator, fn () => Withdrawal::sole());
        $this->actingAs($this->owner)->post($this->admin("/withdrawals/{$withdrawal->id}/reject"), ['note' => 'Account name does not match'])->assertSessionHasNoErrors();
        $this->assertSame(2000, $this->inOperator($this->operator, fn () => $customer->refresh()->cash_pence));
    }

    public function test_draw_results_are_emailed_once_to_everyone_who_entered(): void
    {
        $c = $this->competition();
        $alex = $this->customer();
        $sam = $this->customer(['email' => 'sam@example.com', 'first_name' => 'Sam']);
        $this->pay($alex, $c->id, 1);
        $this->pay($sam, $c->id, 1);
        $this->travelTo($c->closes_at->copy()->addSeconds(20));
        $this->artisan('verity:process-due'); // close
        $this->travel(2)->minutes();
        $this->artisan('verity:process-due'); // draw

        $this->artisan('emails:customers', ['--operator' => 'northstar'])->assertSuccessful();
        $this->artisan('emails:customers', ['--operator' => 'northstar'])->assertSuccessful();

        $results = Mail::sent(CustomerNotice::class, fn ($m) => $m->kind === 'draw_results');
        $this->assertCount(2, $results);
        $this->assertSame(1, $results->filter(fn ($m) => $m->data['won'])->count());
    }

    public function test_closing_soon_goes_only_to_customers_who_opted_in(): void
    {
        $this->operator->forceFill(['emails' => ['closing_soon' => true]])->save();
        $this->competition(['closes_at' => now()->addHours(2)]);
        $this->customer(['marketing_opt_in' => true]);
        $this->customer(['email' => 'no@example.com', 'marketing_opt_in' => false]);
        $this->customer(['email' => 'break@example.com', 'marketing_opt_in' => true, 'excluded_until' => now()->addWeek()]);

        $this->artisan('emails:customers', ['--operator' => 'northstar']);
        $this->artisan('emails:customers', ['--operator' => 'northstar']); // once a day at most

        $sent = Mail::sent(CustomerNotice::class, fn ($m) => $m->kind === 'closing_soon');
        $this->assertCount(1, $sent);
        $this->assertTrue($sent->first()->hasTo('alex@example.com'));
        $this->assertNotNull($sent->first()->unsubscribeUrl);
    }

    public function test_a_basket_left_behind_gets_one_reminder_and_unsubscribe_works(): void
    {
        $this->operator->forceFill(['emails' => ['basket_reminder' => true]])->save();
        $c = $this->competition();
        $customer = $this->customer(['marketing_opt_in' => true]);
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 2]);
        $this->inOperator($this->operator, fn () => SavedBasket::query()->update(['updated_at' => now()->subHours(2)]));

        $this->artisan('emails:customers', ['--operator' => 'northstar']);
        $this->artisan('emails:customers', ['--operator' => 'northstar']);
        Mail::assertSent(CustomerNotice::class, fn ($m) => $m->kind === 'basket_reminder' && $m->data['lines'][0]['quantity'] === 2);
        $this->assertCount(1, Mail::sent(CustomerNotice::class, fn ($m) => $m->kind === 'basket_reminder'));

        $link = $this->inOperator($this->operator, fn () => UnsubscribeController::url($customer));
        $this->get(str_replace('https://northstar.rafflelabs.test', $this->site, $link))->assertOk()->assertSee('unsubscribed');
        $this->assertFalse($this->inOperator($this->operator, fn () => $customer->refresh()->marketing_opt_in));
    }

    public function test_new_customers_get_a_welcome_email(): void
    {
        $this->post($this->url('/register'), [
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
            'date_of_birth' => '1990-01-01', 'terms' => '1',
        ])->assertSessionHasNoErrors();
        Mail::assertSent(CustomerNotice::class, fn ($m) => $m->kind === 'welcome' && $m->hasTo('jo@example.com'));

        $this->operator->forceFill(['emails' => ['welcome' => false]])->save();
        $this->post($this->url('/logout'));
        $this->post($this->url('/register'), [
            'first_name' => 'Al', 'last_name' => 'B', 'email' => 'al@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
            'date_of_birth' => '1990-01-01', 'terms' => '1',
        ]);
        Mail::assertNotSent(CustomerNotice::class, fn ($m) => $m->hasTo('al@example.com'));
    }

    public function test_the_live_panel_counts_visitors_and_todays_sales(): void
    {
        $c = $this->competition();
        $this->get($this->url('/presence?p=/competitions/win-a-car'))->assertNoContent();
        $this->pay($this->customer(), $c->id, 2);

        $this->actingAs($this->owner)->get($this->admin('/live.json'))->assertOk()
            ->assertJsonPath('presence.online', 1)
            ->assertJsonPath('today.orders', 1)
            ->assertJsonPath('today.takings_pence', 398)
            ->assertJsonPath('selling.0.tickets', 2);
    }

    public function test_every_automatic_email_renders(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $this->inOperator($this->operator, function () use ($c, $customer) {
            $mails = [
                new CustomerNotice('welcome', 'Welcome', ['customer' => $customer]),
                new CustomerNotice('draw_results', 'Result', ['competition' => $c, 'winners' => [['prize' => 'Car', 'ticket' => 7, 'name' => 'Sam T.']], 'won' => false, 'next' => 'Win a watch', 'verifyUrl' => 'https://x.test/verify']),
                new CustomerNotice('closing_soon', 'Closing', ['competitions' => [['title' => 'Win a car', 'url' => 'https://x.test/c', 'price' => '£1.99', 'closes' => 'today 8pm']]], 'https://x.test/unsubscribe'),
                new CustomerNotice('basket_reminder', 'Basket', ['lines' => [['title' => 'Win a car', 'quantity' => 2, 'closes' => 'today 8pm']]], 'https://x.test/unsubscribe'),
            ];
            foreach ($mails as $mail) {
                $this->assertStringContainsString('Northstar Prizes', $mail->render());
            }
        });
    }
}
