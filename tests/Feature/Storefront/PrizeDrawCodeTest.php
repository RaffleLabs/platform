<?php

namespace Tests\Feature\Storefront;

use App\Competitions\PublishCompetition;
use App\Customers\HarmSignals;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\PostalEntry;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use RaffleLabs\Verity\Facades\Verity;

/**
 * The DCMS Voluntary Code of Good Practice for Prize Draw Operators, as built into every operator's site.
 * Numbers in test names are the Code's clauses. The credit card rules (1.3) have their own CardRulesTest.
 */
class PrizeDrawCodeTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function draft(string $slug, array $prizes, array $attributes = []): Competition
    {
        return $this->inOperator($this->operator, function () use ($slug, $prizes, $attributes) {
            $c = Competition::create($attributes + ['title' => $slug, 'slug' => $slug, 'ticket_price_pence' => 100, 'max_tickets' => 500, 'closes_at' => now()->addDays(3)]);
            foreach ($prizes as $i => [$kind, $name]) {
                $c->prizes()->create(['kind' => $kind, 'name' => $name, 'value_pence' => 500, 'quantity' => 1, 'prize_type' => 'credit', 'position' => $i]);
            }

            return $c;
        });
    }

    private function publishError(Competition $c): ?string
    {
        return $this->inOperator($this->operator, function () use ($c) {
            try {
                app(PublishCompetition::class)($c);

                return null;
            } catch (ValidationException $e) {
                return collect($e->errors())->flatten()->implode(' ');
            }
        });
    }

    public function test_1_9_a_competition_must_run_for_the_minimum_time(): void
    {
        config(['platform.min_draw_hours' => 24]);

        $this->assertStringContainsString('at least 24 hours', (string) $this->publishError($this->draft('short', [['end', 'Car']], ['closes_at' => now()->addHours(5)])));
        $this->assertNull($this->publishError($this->draft('long', [['end', 'Car']], ['closes_at' => now()->addHours(30)])));
        // Counted from the launch time when it opens later.
        $this->assertStringContainsString('at least 24 hours', (string) $this->publishError($this->draft('later', [['end', 'Car']], ['opens_at' => now()->addDays(2), 'closes_at' => now()->addDays(2)->addHours(3)])));
    }

    public function test_1_10_instant_win_competitions_are_never_the_majority(): void
    {
        config(['platform.instant_win_share_rule' => true]);

        $this->assertStringContainsString('more than half', (string) $this->publishError($this->draft('iw-1', [['end', 'Car'], ['instant', '£5']])));
        $this->assertNull($this->publishError($this->draft('plain-1', [['end', 'Car']])));
        $this->assertNull($this->publishError($this->draft('iw-2', [['end', 'Car'], ['instant', '£5']]))); // 1 of 2: not a majority
        $this->assertStringContainsString('2 of 3', (string) $this->publishError($this->draft('iw-3', [['end', 'Car'], ['instant', '£5']])));
    }

    public function test_1_4_a_limit_can_be_set_at_sign_up_including_zero_which_stops_all_spending(): void
    {
        $c = $this->competition();
        $this->post($this->url('/register'), [
            'first_name' => 'Sam', 'last_name' => 'Lee', 'email' => 'sam@example.com', 'date_of_birth' => '1990-05-05',
            'password' => 'password123', 'password_confirmation' => 'password123', 'monthly_limit' => '0', 'terms' => '1',
        ])->assertSessionHasNoErrors();

        $this->inOperator($this->operator, fn () => $this->assertSame(0, Customer::where('email', 'sam@example.com')->value('monthly_limit_pence')));
        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors('basket');
    }

    public function test_1_1_under_18s_cannot_sign_up(): void
    {
        $this->post($this->url('/register'), [
            'first_name' => 'Kid', 'last_name' => 'Lee', 'email' => 'kid@example.com', 'date_of_birth' => now()->subYears(17)->toDateString(),
            'password' => 'password123', 'password_confirmation' => 'password123', 'terms' => '1',
        ])->assertSessionHasErrors(['date_of_birth' => 'You need to be 18 or over to enter.']);
    }

    public function test_1_5_closing_an_account_stops_entries_and_marketing(): void
    {
        $c = $this->competition();
        $customer = $this->customer(['marketing_opt_in' => true]);

        $this->signIn($customer)->post($this->url('/account/close'), ['confirm' => 'nope'])->assertSessionHasErrors('confirm');
        $this->post($this->url('/account/close'), ['confirm' => 'CLOSE'])->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($customer) {
            $customer->refresh();
            $this->assertTrue($customer->isClosed());
            $this->assertFalse($customer->marketing_opt_in);
            $this->assertSame('closed', $customer->notes()->value('kind'));
        });
        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors(['basket' => 'This account is closed, so it can’t be used to enter.']);
    }

    public function test_1_5_nobody_on_a_break_is_in_the_marketing_export(): void
    {
        $this->customer(['marketing_opt_in' => true, 'email' => 'happy@example.com']);
        $this->customer(['marketing_opt_in' => true, 'email' => 'resting@example.com', 'excluded_until' => now()->addMonths(6)]);

        $csv = $this->actingAs($this->owner)->get('/sites/northstar/customers-marketing.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('happy@example.com', $csv);
        $this->assertStringNotContainsString('resting@example.com', $csv);
    }

    public function test_1_6_signs_of_harm_are_flagged_for_the_operator(): void
    {
        $customer = $this->customer();
        $this->inOperator($this->operator, function () use ($customer) {
            foreach (['1111', '2222', '3333'] as $i => $last4) {
                Order::create(['reference' => "SPEND-{$i}", 'customer_id' => $customer->id, 'status' => 'fulfilled', 'subtotal_pence' => 20000,
                    'total_pence' => 20000, 'paid_at' => now()->subDays($i + 1), 'card_bin' => '400000', 'card_last4' => $last4]);
            }
            $keys = array_column(app(HarmSignals::class)->for($customer), 'key');
            $this->assertContains('high_spend', $keys);
            $this->assertContains('cards', $keys);
        });

        $this->actingAs($this->owner)->get('/sites/northstar/customers')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('customers.data.0.signals', 2));
        $this->actingAs($this->owner)->get("/sites/northstar/customers/{$customer->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('operator/customers/show')->has('wellbeing.signals', 2)->where('wellbeing.status', 'ok'));
    }

    public function test_1_7_the_operator_can_pause_entries_and_every_step_is_recorded(): void
    {
        $c = $this->competition();
        $customer = $this->customer();

        $this->actingAs($this->owner)->post("/sites/northstar/customers/{$customer->id}/restrict", ['reason' => 'Spending rising fast, calling them'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post("/sites/northstar/customers/{$customer->id}/notes", ['body' => 'Called. Agreed a £50 limit.'])->assertSessionHasNoErrors();

        $this->signIn($this->inOperator($this->operator, fn () => $customer->refresh()))->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasErrors(['basket' => 'Entries on this account are paused. Please contact us so we can talk it through.']);

        $this->flushSession();
        $this->actingAs($this->owner)->post("http://localhost/sites/northstar/customers/{$customer->id}/lift", ['reason' => 'Limit agreed on the phone'])->assertSessionHasNoErrors();
        $this->inOperator($this->operator, function () use ($customer) {
            $this->assertFalse($customer->refresh()->isRestricted());
            $this->assertSame(['lifted', 'note', 'restricted'], $customer->notes()->pluck('kind')->all());
            $this->assertSame($this->owner->id, $customer->notes()->where('kind', 'note')->value('user_id'));
        });
    }

    public function test_1_8_support_services_are_signposted(): void
    {
        $html = $this->get($this->url('/responsible-play'))->assertOk()->getContent();
        foreach (['National Debtline', 'Money Advice Trust', 'Citizens Advice', 'Samaritans', 'Mind', 'GamCare'] as $service) {
            $this->assertStringContainsString($service, $html);
        }
    }

    public function test_2_1_to_2_4_each_competition_explains_the_draw_chances_and_free_route(): void
    {
        $this->competition();
        $this->get($this->url('/competitions/win-a-car'))->assertOk()
            ->assertSee('laws of chance')
            ->assertSee('No more than 1,000 tickets are available')
            ->assertSee('1 in 1,000 chance')
            ->assertSee('It goes ahead however many tickets are sold, and the prize won’t change.')
            ->assertSee('Post it at least 3 working days before the closing time');
    }

    public function test_1_2_and_3_4_complaints_and_commitments_pages_are_published_and_linked(): void
    {
        config(['platform.min_draw_hours' => 24]);
        $this->get($this->url('/complaints'))->assertOk()->assertSee('within 14 days')->assertSee('hello@northstar.test');
        $this->get($this->url('/player-protection'))->assertOk()
            ->assertSee('Voluntary Code of Good Practice for Prize Draw Operators')
            ->assertSee('Credit cards can’t be used for competitions with instant wins', false)
            ->assertSee('at least 24 hours');
        $this->get($this->url('/'))->assertSee('href="'.$this->url('/complaints').'"', false)->assertSee('href="'.$this->url('/player-protection').'"', false);
    }

    public function test_2_4_postal_entries_go_into_the_same_draw_as_paid_tickets(): void
    {
        $c = $this->competition();
        $member = $this->customer(['email' => 'member@example.com']);
        $post = fn (array $data) => $this->actingAs($this->owner)->post("http://localhost/sites/northstar/competitions/{$c->id}/postal-entries", $data + [
            'first_name' => 'Pat', 'last_name' => 'Jones', 'postcode' => 'bs1 4dj', 'received_on' => now()->toDateString(), 'checked' => '1',
        ]);

        $post(['checked' => ''])->assertSessionHasErrors('checked');
        $post([])->assertSessionHasNoErrors();
        $post(['email' => 'MEMBER@example.com'])->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($c, $member) {
            [$member_entry, $stranger] = [PostalEntry::where('customer_id', $member->id)->firstOrFail(), PostalEntry::whereNull('customer_id')->firstOrFail()];
            $this->assertSame('BS1 4DJ', $stranger->postcode);
            $this->assertSame('postal:'.$stranger->id, $stranger->owner_ref);
            $this->assertNotNull($stranger->ticket_number);
            $this->assertCount(1, Verity::entriesFor($c->verity_ref, 'postal:'.$stranger->id));
            $this->assertCount(1, Verity::entriesFor($c->verity_ref, $member->ownerRef())); // on their account
            $this->assertSame('customer:'.$member->id, $member_entry->owner_ref);
        });

        $this->actingAs($this->owner)->get("http://localhost/sites/northstar/competitions/{$c->id}")
            ->assertInertia(fn (Assert $p) => $p->where('postal.count', 2));
    }

    public function test_2_4_no_postal_entries_once_a_competition_has_closed(): void
    {
        $c = $this->competition();
        $this->inOperator($this->operator, fn () => Verity::void($c->verity_ref, 'Cancelled for the test, nobody entered'));

        $this->actingAs($this->owner)->post("http://localhost/sites/northstar/competitions/{$c->id}/postal-entries", [
            'first_name' => 'Pat', 'last_name' => 'Jones', 'postcode' => 'BS1 4DJ', 'received_on' => now()->toDateString(), 'checked' => '1',
        ])->assertSessionHasErrors('competition');
        $this->inOperator($this->operator, fn () => $this->assertSame(0, PostalEntry::count()));
    }
}
