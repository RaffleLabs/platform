<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Storefront\Games;
use App\Storefront\Theme;
use Illuminate\Support\Facades\Mail;

/** The instant-win games from packages/iw-games on the storefront order page (App\Storefront\Games, OrderController::play). */
class InstantWinGamesTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_the_catalogue_matches_the_games_package(): void
    {
        preg_match('/GAME_IDS = \[(.*?)\]/s', (string) file_get_contents(base_path('packages/iw-games/src/kit/config.ts')), $m);
        preg_match_all("/'([a-z]+)'/", $m[1], $ids);
        $this->assertSame($ids[1], array_keys(Games::ALL), 'Every game in the package is offered, in the same order');

        foreach (Games::ALL as $id => [, , $skins]) {
            preg_match_all("/^\s{2,4}id: '([a-z-]+)'/m", (string) file_get_contents(base_path("packages/iw-games/src/games/{$id}/skins.ts")), $s);
            $this->assertSame($s[1], array_keys($skins), "{$id}'s styles match the package");
        }
    }

    private function paidOrder(Customer $customer, int $competitionId, int $quantity): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        return $order;
    }

    public function test_the_site_game_or_the_competitions_own_game_is_played_on_the_order_page(): void
    {
        $this->operator->forceFill(['theme' => Theme::sanitise(['reveal_style' => 'claw', 'game_skin' => 'candy'])])->save();
        $site = $this->competition(['max_tickets' => 10], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 3, 'credit']]);
        $own = $this->competition(['slug' => 'own-game', 'max_tickets' => 10, 'instant_game' => 'plinko', 'instant_game_skin' => 'sweet'], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 3, 'credit']]);
        $customer = $this->customer();

        $order = $this->paidOrder($customer, $site->id, 2);
        $game = $this->mount($order);
        $this->assertSame(['claw', 'candy'], [$game['game'], $game['skin']]);
        $this->assertCount(2, $game['ticketIds']);
        $this->assertSame([['id' => 'p1', 'name' => '£5 site credit', 'rank' => 1, 'valueLabel' => '£5', 'valuePence' => 500]], $game['tiers']);

        $order2 = $this->paidOrder($customer, $own->id, 1);
        $this->assertSame(['plinko', 'sweet'], [$this->mount($order2)['game'], $this->mount($order2)['skin']]);
    }

    public function test_flip_tiles_keeps_the_simple_reveal(): void
    {
        $this->operator->forceFill(['theme' => ['reveal_style' => 'tiles']])->save();
        $c = $this->competition(['max_tickets' => 10], [['end', 'Car', 4_000_000, 1], ['instant', '£5 site credit', 500, 3, 'credit']]);
        $order = $this->paidOrder($this->customer(), $c->id, 1);

        $this->get($this->url("/orders/{$order->reference}"))->assertSee('Reveal all')->assertDontSee('data-iw-game', false);
    }

    public function test_the_game_gets_results_from_verity_for_exactly_the_tickets_asked_for(): void
    {
        $c = $this->competition(['max_tickets' => 4], [['instant', '£5 site credit', 500, 4, 'credit']]);
        $customer = $this->customer();
        $order = $this->paidOrder($customer, $c->id, 2);
        $game = $this->mount($order);

        $results = $this->postJson($game['playUrl'], ['ticketIds' => [$game['ticketIds'][0], 'e999999', 'nonsense']])->assertOk()->json('results');
        $this->assertCount(1, $results);
        $this->assertSame($game['ticketIds'][0], $results[0]['ticketId']);
        $this->assertSame(['kind' => 'win', 'prizeTierId' => 'p1'], $results[0]['outcome']); // every ticket wins here
        // Playing reveals the whole line through Verity, and pays the credit prizes.
        $this->inOperator($this->operator, fn () => $this->assertSame(1000, $customer->refresh()->credit_pence));
        // Asking again is safe and gives the same answer.
        $this->assertSame($results, $this->postJson($game['playUrl'], ['ticketIds' => [$game['ticketIds'][0]]])->json('results'));

        $other = $this->customer(['email' => 'someone@example.com']);
        $this->signIn($other)->postJson($game['playUrl'], ['ticketIds' => $game['ticketIds']])->assertNotFound();
    }

    public function test_operators_choose_a_game_and_style_in_design(): void
    {
        $this->assertSame(['reveal_style' => 'duck', 'game_skin' => 'rainbow'], Theme::sanitise(['reveal_style' => 'duck', 'game_skin' => 'rainbow']));
        $this->assertSame(['reveal_style' => 'duck', 'game_skin' => null], Theme::sanitise(['reveal_style' => 'duck', 'game_skin' => 'not-a-style']));
        $this->assertSame([], Theme::sanitise(['reveal_style' => 'roulette']));
    }

    /** @return array<string, mixed> */
    private function mount(Order $order): array
    {
        $html = $this->get($this->url("/orders/{$order->reference}"))->assertOk()->getContent();
        $this->assertMatchesRegularExpression("/data-iw-game='([^']+)'/", $html);
        preg_match("/data-iw-game='([^']+)'/", $html, $m);

        return json_decode(html_entity_decode($m[1]), true);
    }
}
