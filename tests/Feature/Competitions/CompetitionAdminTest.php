<?php

namespace Tests\Feature\Competitions;

use App\Competitions\PublishCompetition;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Winner;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use RaffleLabs\Verity\Facades\Verity;
use RaffleLabs\Verity\Models\Competition as VerityCompetition;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class CompetitionAdminTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    private Operator $operator;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = $this->makeOperator();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    /** @return array<string, mixed> */
    private function draft(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Audi RS3 or £40,000',
            'subtitle' => 'Cash alternative available',
            'description' => 'A brand new RS3.',
            'ticket_price' => '2.49',
            'max_tickets' => 5000,
            'max_per_person' => 100,
            'closes_at' => LocalTime::toInput(now()->addDays(7)),
            'draw_mode' => 'auto',
            'ticket_allocation' => 'random',
            'cash_alternative' => '40,000',
            'prizes' => [
                ['kind' => 'end', 'name' => 'Audi RS3', 'value' => '45000', 'quantity' => 1],
                ['kind' => 'instant', 'name' => '£10 site credit', 'value' => '10', 'quantity' => 20],
            ],
        ];
    }

    private function url(string $path = ''): string
    {
        return "/sites/{$this->operator->slug}{$path}";
    }

    private function createDraft(array $overrides = []): Competition
    {
        $this->actingAs($this->owner)->post($this->url('/competitions'), $this->draft($overrides))->assertSessionHasNoErrors()->assertRedirect();

        return $this->inOperator($this->operator, fn () => Competition::with('prizes')->latest('id')->firstOrFail());
    }

    public function test_the_team_can_open_the_site_admin_and_others_cannot(): void
    {
        $this->get($this->url())->assertRedirect('/login');
        $this->actingAs($this->owner)->get($this->url())->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator/overview'));
        $this->actingAs(User::factory()->create())->get($this->url())->assertForbidden();
        $this->actingAs($this->owner)->get('/sites/nobody')->assertNotFound();
    }

    public function test_a_draft_is_saved_in_the_operators_database_with_its_prizes(): void
    {
        $c = $this->createDraft();

        $this->assertSame('draft', $this->inOperator($this->operator, fn () => $c->status()));
        $this->assertSame(249, $c->ticket_price_pence);
        $this->assertSame(4_000_000, $c->cash_alternative_pence);
        $this->assertSame('audi-rs3-or-40000', $c->slug);
        $this->assertSame([['end', 'Audi RS3', 4_500_000, 1], ['instant', '£10 site credit', 1000, 20]],
            $c->prizes->map(fn ($p) => [$p->kind, $p->name, $p->value_pence, $p->quantity])->all());
    }

    public function test_publishing_hands_the_terms_to_verity_and_locks_them(): void
    {
        $c = $this->createDraft();
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"))->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($c) {
            $c->refresh();
            $this->assertNotNull($c->verity_ref);
            $this->assertSame('live', $c->status());
            $v = VerityCompetition::where('ref', $c->verity_ref)->firstOrFail();
            $this->assertSame(249, (int) $v->ticket_price_pence);
            $this->assertSame(5000, (int) $v->max_tickets);
            $this->assertSame(1, (int) $v->winner_count);
            $this->assertSame(20, (int) $v->instantPrizes()->sum('quantity'));
            $this->assertSame('p1', $c->instantPrizes()->first()->verity_key);
        });

        // Price and prizes can no longer change; the listing can.
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}"), $this->draft([
            'ticket_price' => '0.99', 'subtitle' => 'New subtitle', 'prizes' => [],
        ]))->assertSessionHasNoErrors();
        $this->inOperator($this->operator, function () use ($c) {
            $c->refresh();
            $this->assertSame(249, $c->ticket_price_pence);
            $this->assertSame('New subtitle', $c->subtitle);
            $this->assertCount(2, $c->prizes);
        });

        $this->actingAs($this->owner)->delete($this->url("/competitions/{$c->id}"))->assertSessionHasErrors('competition');
    }

    public function test_a_competition_made_in_code_publishes_with_the_table_defaults(): void
    {
        $this->inOperator($this->operator, function () {
            $c = Competition::create(['title' => 'Cash', 'slug' => 'cash', 'ticket_price_pence' => 99, 'max_tickets' => 100, 'closes_at' => now()->addDay()]);
            $c->prizes()->create(['kind' => 'instant', 'name' => '£1', 'value_pence' => 100, 'quantity' => 5]);
            app(PublishCompetition::class)($c);
            $this->assertSame('live', $c->refresh()->status());
        });
    }

    public function test_an_incomplete_draft_cannot_be_published(): void
    {
        $c = $this->createDraft(['prizes' => [], 'closes_at' => LocalTime::toInput(now()->addMinute())]);

        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"))
            ->assertSessionHasErrors(['prizes', 'closes_at']);
        $this->assertNull($this->inOperator($this->operator, fn () => $c->refresh()->verity_ref));
    }

    public function test_cash_and_credit_prizes_need_a_value_to_publish(): void
    {
        $this->inOperator($this->operator, function () {
            $c = Competition::create(['title' => 'Credit', 'slug' => 'credit', 'ticket_price_pence' => 99, 'max_tickets' => 100, 'closes_at' => now()->addDay()]);
            $c->prizes()->create(['kind' => 'instant', 'name' => '£5 credit', 'prize_type' => 'credit', 'value_pence' => 0, 'quantity' => 5]);
            try {
                app(PublishCompetition::class)($c);
                $this->fail('A £0 credit prize was published.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('prizes', $e->errors());
            }
            $this->assertNull($c->refresh()->verity_ref);
        });
    }

    public function test_closing_early_with_no_entries_cancels_it_and_with_entries_closes_it(): void
    {
        $empty = $this->createDraft();
        $this->actingAs($this->owner)->post($this->url("/competitions/{$empty->id}/publish"));
        $this->actingAs($this->owner)->post($this->url("/competitions/{$empty->id}/close"), ['reason' => 'Prize no longer available'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Cancelled'));
        $this->assertSame('void', $this->inOperator($this->operator, fn () => $empty->refresh()->status()));

        $sold = $this->createDraft(['title' => 'Second', 'slug' => 'second']);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$sold->id}/publish"));
        $this->inOperator($this->operator, fn () => Verity::addEntries($sold->refresh()->verity_ref, 'customer:1', 2));
        $this->actingAs($this->owner)->post($this->url("/competitions/{$sold->id}/close"), ['reason' => 'Closing early for the stream'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Closed'));
        $this->assertSame('closed', $this->inOperator($this->operator, fn () => $sold->refresh()->status()));
    }

    public function test_instant_wins_need_random_ticket_numbers(): void
    {
        $c = $this->createDraft(['ticket_allocation' => 'sequential']);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"))->assertSessionHasErrors('ticket_allocation');
    }

    public function test_staff_can_edit_but_not_publish(): void
    {
        $staff = User::factory()->create();
        $this->operator->users()->attach($staff->id, ['role' => 'staff']);
        $c = $this->createDraft();

        $this->actingAs($staff)->get($this->url("/competitions/{$c->id}/edit"))->assertOk();
        $this->actingAs($staff)->post($this->url("/competitions/{$c->id}/publish"))->assertForbidden();
    }

    public function test_the_scheduled_draw_picks_winners_and_lists_them_for_the_operator(): void
    {
        $c = $this->createDraft(['prizes' => [['kind' => 'end', 'name' => 'Rolex', 'value' => '9000', 'quantity' => 2]]]);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"));
        $ref = $this->inOperator($this->operator, fn () => $c->refresh()->verity_ref);

        $this->inOperator($this->operator, function () use ($ref) {
            Verity::addEntries($ref, 'customer:1', 3, ['host_ref' => 'order:1']);
            Verity::addEntries($ref, 'customer:2', 2, ['host_ref' => 'order:2']);
        });

        $this->travelTo($this->inOperator($this->operator, fn () => $c->refresh()->closes_at)->addSeconds(20));
        Artisan::call('verity:process-due'); // close, on time
        $this->travel(2)->minutes();
        Artisan::call('verity:process-due'); // draw

        $this->inOperator($this->operator, function () use ($c) {
            $this->assertSame('drawn', $c->refresh()->status());
            $winners = Winner::orderBy('position')->get();
            $this->assertCount(2, $winners);
            $this->assertSame([1, 2], $winners->pluck('position')->all());
            $this->assertSame('end', $winners[0]->kind);
            $this->assertContains($winners[0]->customer_id, [1, 2]);
            $this->assertSame('Rolex', $winners[0]->prize_name);
        });

        $this->actingAs($this->owner)->get($this->url('/winners'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator/winners')->has('winners.data', 2));
    }

    public function test_a_live_draw_closes_now_and_draws_on_the_next_round(): void
    {
        $c = $this->createDraft(['draw_mode' => 'live', 'prizes' => [['kind' => 'end', 'name' => 'BMW M2', 'value' => '60000', 'quantity' => 1]]]);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"));
        $ref = $this->inOperator($this->operator, fn () => $c->refresh()->verity_ref);
        $this->inOperator($this->operator, fn () => Verity::addEntries($ref, 'customer:7', 5, ['host_ref' => 'order:7']));

        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/live-draw"))->assertSessionHasNoErrors();
        $this->travel(2)->minutes();

        $this->actingAs($this->owner)->getJson($this->url("/competitions/{$c->id}/live-status"))
            ->assertOk()->assertJsonPath('drawn', true)->assertJsonPath('winners.0.owner_ref', 'customer:7');
        $this->assertSame(1, $this->inOperator($this->operator, fn () => Winner::count()));
    }

    public function test_an_instant_win_is_listed_when_it_is_played(): void
    {
        $c = $this->createDraft(['max_tickets' => 10, 'max_per_person' => null, 'prizes' => [['kind' => 'instant', 'name' => '£5 credit', 'value' => '5', 'quantity' => 10]]]);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"));

        $this->inOperator($this->operator, function () use ($c) {
            $group = Verity::addEntries($c->refresh()->verity_ref, 'customer:3', 1, ['host_ref' => 'order:3']);
            $result = Verity::playGroup($group);
            $this->assertNotEmpty($result);
            $winner = Winner::sole();
            $this->assertSame('instant', $winner->kind);
            $this->assertSame(3, $winner->customer_id);
            $this->assertSame(500, $winner->prize_value_pence);
        });
    }

    public function test_closing_early_needs_a_public_reason(): void
    {
        $c = $this->createDraft();
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/publish"));
        $this->inOperator($this->operator, fn () => Verity::addEntries($c->refresh()->verity_ref, 'customer:1', 1, ['host_ref' => 'order:1']));

        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/close"), ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->actingAs($this->owner)->post($this->url("/competitions/{$c->id}/close"), ['reason' => 'Prize supplier withdrew the car'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->inOperator($this->operator, fn () => $c->refresh()->status()));
    }

    public function test_winners_can_be_marked_claimed_and_paid(): void
    {
        $winner = $this->inOperator($this->operator, fn () => Winner::create([
            'competition_id' => Competition::create(['title' => 'X', 'slug' => 'x'])->id,
            'verity_winner_id' => 1, 'kind' => 'end', 'ticket_number' => 12, 'owner_ref' => 'customer:1',
            'prize_name' => 'Car', 'won_at' => now(),
        ]));

        $this->actingAs($this->owner)->put($this->url("/winners/{$winner->id}"), ['claim_status' => 'paid', 'display_name' => 'Sam T., Bristol'])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $this->inOperator($this->operator, fn () => $winner->refresh()->claim_status));
    }

    public function test_the_list_is_split_into_stages_with_counts(): void
    {
        $draft = $this->createDraft();
        $live = $this->createDraft(['title' => 'Rolex Submariner']);
        $this->actingAs($this->owner)->post($this->url("/competitions/{$live->id}/publish"))->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get($this->url('/competitions'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator/competitions/index')
                ->where('tab', 'live')->where('counts.live', 1)->where('counts.draft', 1)
                ->has('competitions', 1)->where('competitions.0.title', 'Rolex Submariner')->where('competitions.0.turnover_pence', 0));

        $this->actingAs($this->owner)->get($this->url('/competitions?status=draft'))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'draft')->where('competitions.0.id', $draft->id));

        $this->actingAs($this->owner)->get($this->url('/competitions?tab=live&q=nothing'))
            ->assertInertia(fn (Assert $page) => $page->has('competitions', 0)->where('search', 'nothing'));
    }

    public function test_the_builder_can_save_and_publish_in_one_go(): void
    {
        $this->actingAs($this->owner)->post($this->url('/competitions'), $this->draft(['publish_now' => true]))->assertSessionHasNoErrors()->assertRedirect();

        $c = $this->inOperator($this->operator, fn () => Competition::latest('id')->firstOrFail());
        $this->assertTrue($c->isPublished());
        $this->assertSame('live', $this->inOperator($this->operator, fn () => $c->fresh()->status()));
    }

    public function test_publishing_an_unready_draft_keeps_it_saved_and_says_why(): void
    {
        $this->actingAs($this->owner)->post($this->url('/competitions'), $this->draft(['publish_now' => true, 'ticket_allocation' => 'sequential']))
            ->assertRedirect()->assertSessionHasErrors();

        $c = $this->inOperator($this->operator, fn () => Competition::latest('id')->firstOrFail());
        $this->assertFalse($c->isPublished());
    }

    public function test_staff_cannot_publish_from_the_builder(): void
    {
        $staff = User::factory()->create();
        $this->operator->users()->attach($staff->id, ['role' => 'staff']);

        $this->actingAs($staff)->post($this->url('/competitions'), $this->draft(['publish_now' => true]))->assertForbidden();
        $this->assertSame(0, $this->inOperator($this->operator, fn () => Competition::count()));
    }

    public function test_instant_wins_keep_their_type(): void
    {
        $c = $this->createDraft(['prizes' => [
            ['kind' => 'end', 'name' => 'Audi RS3', 'value' => '45000', 'quantity' => 1],
            ['kind' => 'instant', 'name' => '£50 cash', 'value' => '50', 'quantity' => 5, 'prize_type' => 'cash'],
            ['kind' => 'instant', 'name' => '£10 credit', 'value' => '10', 'quantity' => 20, 'prize_type' => 'credit'],
        ]]);

        $this->assertSame(['item', 'cash', 'credit'], $c->prizes->sortBy('position')->pluck('prize_type')->all());
        $this->actingAs($this->owner)->get($this->url("/competitions/{$c->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page->where('competition.prizes.1.prize_type', 'cash'));
    }

    public function test_the_competition_page_shows_its_takings(): void
    {
        $c = $this->createDraft();

        $this->actingAs($this->owner)->get($this->url("/competitions/{$c->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator/competitions/show')
                ->where('stats.turnover_pence', 0)->where('stats.entrants', 0)->where('liveScreenUrl', null));
    }
}
