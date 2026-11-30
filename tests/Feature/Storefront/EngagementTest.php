<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Storefront\Activity;
use App\Storefront\DailySpin;
use App\Storefront\Sections;
use App\Storefront\Theme;
use App\Storefront\VipLevel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class EngagementTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function design(array $values): void
    {
        $this->operator->forceFill(['theme' => array_merge((array) $this->operator->theme, $values)])->save();
        Cache::flush();
    }

    private function buy(Customer $customer, int $competitionId, int $quantity): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));
        Cache::flush();

        return $order;
    }

    public function test_activity_shows_real_entries_as_first_name_and_initial(): void
    {
        $c = $this->competition();
        $this->buy($this->customer(['first_name' => 'Jo', 'last_name' => 'bloggs']), $c->id, 3);

        $items = $this->get($this->url('/activity'))->assertOk()->json('items');
        $this->assertCount(1, $items);
        $this->assertSame(['entry', 'Jo B.', 'Win a car', 3], [$items[0]['kind'], $items[0]['name'], $items[0]['title'], $items[0]['quantity']]);
        $this->assertStringNotContainsString('bloggs', json_encode($items));

        // Switched off everywhere: nothing is shared.
        $this->design(['activity_toasts' => false, 'sections' => [['id' => 'aaaa1111', 'type' => 'faq', 'enabled' => true, 'settings' => []]]]);
        $this->get($this->url('/activity'))->assertNotFound();
        $this->assertSame('Someone', Activity::name('', 'X'));
    }

    public function test_selling_fast_badge_follows_real_sales_and_the_setting(): void
    {
        $c = $this->competition(['max_tickets' => 100]);
        $this->get($this->url('/competitions'))->assertDontSee('Selling fast');

        $this->buy($this->customer(), $c->id, 6); // 6% of the competition in the last day
        $this->get($this->url('/competitions'))->assertSee('Selling fast');

        $this->design(['selling_fast' => false]);
        $this->get($this->url('/competitions'))->assertDontSee('Selling fast');
    }

    public function test_the_daily_spin_gives_credit_once_a_day(): void
    {
        $this->get($this->url('/spin'))->assertNotFound(); // off by default

        $this->design(['daily_spin' => true, 'spin_prizes' => [
            ['label' => '50p credit', 'credit_pence' => 50, 'weight' => 1],
            ['label' => 'No luck', 'credit_pence' => 0, 'weight' => 0],
        ]]);
        $this->get($this->url('/spin'))->assertOk()->assertSee('Log in or create a free account');
        $customer = $this->customer();

        $this->signIn($customer)->postJson($this->url('/spin'))->assertOk()->assertJson(['index' => 0, 'credit_pence' => 50, 'balance_pence' => 50]);
        $this->postJson($this->url('/spin'))->assertStatus(409);
        $this->get($this->url('/spin'))->assertSee('Today’s spin');

        $this->inOperator($this->operator, function () use ($customer) {
            $this->assertSame(50, $customer->fresh()->credit_pence);
            $this->assertSame(1, DB::table('daily_spins')->count());
            $this->assertSame('daily_spin', $customer->creditTransactions()->latest('id')->value('reason'));
        });

        $this->travel(1)->days();
        $this->postJson($this->url('/spin'))->assertOk();
    }

    public function test_nobody_on_a_break_can_spin(): void
    {
        $this->design(['daily_spin' => true]);
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => $customer->forceFill(['excluded_until' => now()->addWeek()])->save());

        $this->signIn($customer)->postJson($this->url('/spin'))->assertForbidden();
        $this->inOperator($this->operator, fn () => $this->assertSame(0, DB::table('daily_spins')->count()));
    }

    public function test_spin_prizes_and_vip_levels_are_cleaned(): void
    {
        $clean = Theme::sanitise([
            'spin_prizes' => [
                ['label' => '<b>Huge</b>', 'credit_pence' => 999999, 'weight' => 5],
                ['label' => 'Nothing', 'credit_pence' => -50, 'weight' => -3],
                ['label' => '', 'credit_pence' => 10, 'weight' => 1],
            ],
            'vip_tiers' => [
                ['name' => 'Gold', 'min_pence' => 25000, 'perk' => 'VIP comps'],
                ['name' => 'Bronze', 'min_pence' => 500, 'perk' => ''],
            ],
            'reveal_style' => 'slots',
        ]);
        $this->assertSame([['label' => 'Huge', 'credit_pence' => Theme::MAX_SPIN_PENCE, 'weight' => 5], ['label' => 'Nothing', 'credit_pence' => 0, 'weight' => 0]], $clean['spin_prizes']);
        $this->assertSame(['Bronze', 'Gold'], array_column($clean['vip_tiers'], 'name'));
        $this->assertSame(0, $clean['vip_tiers'][0]['min_pence']);
        $this->assertSame('slots', $clean['reveal_style']);

        // A wheel that can never land on anything isn't accepted.
        $this->assertArrayNotHasKey('spin_prizes', Theme::sanitise(['spin_prizes' => [['label' => 'A', 'weight' => 0], ['label' => 'B', 'weight' => 0]]]));
        $this->assertSame(1, DailySpin::pick([0, 5, 0]));
    }

    public function test_vip_level_follows_what_someone_has_spent(): void
    {
        $this->design(['vip' => true]);
        $c = $this->competition(['ticket_price_pence' => 2000, 'max_tickets' => 100]);
        $customer = $this->customer();
        $this->buy($customer, $c->id, 3); // £60

        $vip = $this->inOperator($this->operator, fn () => VipLevel::for($customer, Theme::for($this->operator->fresh())));
        $this->assertSame('Silver', $vip['tier']['name']);
        $this->assertSame('Gold', $vip['next']['name']);
        $this->assertSame(6000, $vip['spent_pence']);
        $this->signIn($customer)->get($this->url('/account'))->assertSee('VIP level')->assertSee('Silver');
    }

    public function test_new_sections_are_cleaned_and_shown(): void
    {
        $sections = Sections::sanitise([
            ['id' => 'aaaa1111', 'type' => 'hero', 'settings' => ['style' => 'full', 'video' => 'javascript:alert(1).mp4']],
            ['id' => 'bbbb2222', 'type' => 'trustpilot', 'settings' => ['business_unit_id' => 'not-an-id', 'profile_url' => 'https://evil.example/review/x']],
            ['id' => 'cccc3333', 'type' => 'trustpilot', 'settings' => ['business_unit_id' => '5f1a2b3c4d5e6f7a8b9c0d1e']],
        ], $this->operator);
        $this->assertSame('', $sections[0]['settings']['video']);
        $this->assertSame(['', ''], [$sections[1]['settings']['business_unit_id'], $sections[1]['settings']['profile_url']]);
        $this->assertCount(2, $sections); // one Trustpilot section only
        $this->assertSame('https://cdn.example.com/a.mp4', Sections::video('https://cdn.example.com/a.mp4'));

        $c = $this->competition();
        $this->buy($this->customer(['first_name' => 'Sam', 'last_name' => 'Taylor']), $c->id, 2);
        $this->design(['daily_spin' => true, 'sections' => [
            ['id' => 'aaaa1111', 'type' => 'hero', 'enabled' => true, 'settings' => ['style' => 'full']],
            ['id' => 'dddd4444', 'type' => 'live_feed', 'enabled' => true, 'settings' => []],
            ['id' => 'eeee5555', 'type' => 'daily_spin', 'enabled' => true, 'settings' => []],
        ]]);
        $this->get($this->url('/'))->assertOk()
            ->assertSee('is-full', false)->assertSee('data-unit="d"', false)
            ->assertSee('Sam T.')->assertSee('Spin to win, free, every day')->assertSee('Free spin');
    }

    public function test_the_reveal_style_and_motion_reach_the_page(): void
    {
        $this->design(['reveal_style' => 'wheel', 'motion' => false]);
        $this->get($this->url('/'))->assertSee('data-reveal-style="wheel"', false)->assertSee('data-motion="off"', false);
    }
}
