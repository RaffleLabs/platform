<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Order;
use Illuminate\Support\Facades\Mail;

class CompetitionStatesTest extends StorefrontTestCase
{
    public function test_a_closed_competition_shows_why_and_cannot_be_bought(): void
    {
        $c = $this->competition(['closes_at' => now()->addHour()]);
        $this->travel(2)->hours();

        $this->get($this->url('/competitions/'.$c->slug))
            ->assertOk()
            ->assertSee('Entries are closed')
            ->assertDontSee('Add to basket');

        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1])
            ->assertSessionHasErrors(['quantity' => 'This competition isn’t on sale right now.']);
    }

    public function test_a_sold_out_competition_says_so(): void
    {
        Mail::fake();
        $c = $this->competition(['max_tickets' => 1]);
        $customer = $this->customer();
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
        $this->get($this->url("/checkout/return/{$order->reference}"));

        $this->get($this->url('/competitions/'.$c->slug))->assertOk()->assertSee('Sold out!')->assertDontSee('Add to basket');
    }

    public function test_bad_basket_input_is_refused_politely(): void
    {
        $c = $this->competition();
        foreach ([['quantity' => 0], ['quantity' => -3], ['quantity' => 'lots'], ['quantity' => 999999], ['competition' => 999, 'quantity' => 1]] as $bad) {
            $res = $this->post($this->url('/basket'), $bad + ['competition' => $c->id]);
            $this->assertContains($res->getStatusCode(), [302, 404], json_encode($bad));
        }
    }
}
