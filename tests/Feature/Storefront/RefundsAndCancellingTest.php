<?php

namespace Tests\Feature\Storefront;

use App\Customers\Wallet;
use App\Mail\OrderRefunded;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RaffleLabs\Verity\Facades\Verity;

class RefundsAndCancellingTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function buy(Customer $customer, int $competitionId, int $quantity): Order
    {
        $this->signIn($customer)->post($this->url('/basket'), ['competition' => $competitionId, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $this->post($this->url('/checkout'), ['terms' => '1'])->assertSessionHasNoErrors();
        $order = $this->inOperator($this->operator, fn () => Order::latest('id')->firstOrFail());
        if ($order->status === 'pending') {
            $this->post($this->url("/checkout/test-payment/{$order->reference}"), ['outcome' => 'pay']);
            $this->get($this->url("/checkout/return/{$order->reference}"));
        }

        return $this->inOperator($this->operator, fn () => $order->refresh()->load('lines'));
    }

    private function admin(string $path): string
    {
        return 'http://localhost/sites/northstar'.$path;
    }

    public function test_refunding_an_open_competition_cancels_the_tickets_and_pays_back_the_card(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 3);
        $this->assertSame('fulfilled', $order->status);

        $this->actingAs($this->owner)->post($this->admin("/orders/{$order->reference}/refund"), ['method' => 'original', 'reason' => 'Bought by mistake'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->inOperator($this->operator, function () use ($order, $c, $customer) {
            $order->refresh()->load('lines');
            $this->assertSame([597, 597, 0], [$order->refunded_pence, $order->refunded_card_pence, $order->refunded_credit_pence]);
            $this->assertSame('withdrawn', $order->lines[0]->status);
            $this->assertCount(0, Verity::entriesFor($c->verity_ref, $customer->ownerRef()));
            $this->assertSame('refunded', $order->gateway_data['state']); // the test gateway recorded the card refund
        });
        Mail::assertSent(OrderRefunded::class);

        // Nothing left to refund.
        $this->actingAs($this->owner)->post($this->admin("/orders/{$order->reference}/refund"), ['method' => 'credit', 'reason' => 'Again'])
            ->assertSessionHasErrors('refund');
    }

    public function test_a_refund_as_credit_after_the_close_keeps_the_tickets_in_the_draw(): void
    {
        $c = $this->competition();
        $customer = $this->customer();
        $order = $this->buy($customer, $c->id, 2);
        $this->inOperator($this->operator, fn () => Verity::close($c->verity_ref, 'Closed early for this refund test'));

        $this->actingAs($this->owner)->post($this->admin("/orders/{$order->reference}/refund"), ['method' => 'credit', 'reason' => 'Goodwill'])
            ->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($order, $c, $customer) {
            $line = $order->lines()->first();
            $this->assertSame('entered', $line->status);
            $this->assertNotNull($line->refund_note);
            $this->assertSame(398, $customer->refresh()->credit_pence);
            $this->assertCount(2, Verity::entriesFor($c->verity_ref, $customer->ownerRef()));
        });
    }

    public function test_the_part_paid_with_site_credit_goes_back_as_credit(): void
    {
        $c = $this->competition(['ticket_price_pence' => 100]);
        $customer = $this->customer();
        $this->inOperator($this->operator, fn () => app(Wallet::class)->credit($customer, 150, 'adjustment'));
        $order = $this->buy($customer, $c->id, 4); // £4: £1.50 credit, £2.50 card

        $this->actingAs($this->owner)->post($this->admin("/orders/{$order->reference}/refund"), ['method' => 'original', 'reason' => 'Customer asked'])
            ->assertSessionHasNoErrors();
        $this->inOperator($this->operator, function () use ($order, $customer) {
            $order->refresh();
            $this->assertSame([250, 150], [$order->refunded_card_pence, $order->refunded_credit_pence]);
            $this->assertSame(150, $customer->refresh()->credit_pence);
        });
    }

    public function test_staff_cannot_refund(): void
    {
        $c = $this->competition();
        $order = $this->buy($this->customer(), $c->id, 1);
        $staff = User::factory()->create();
        $this->operator->users()->attach($staff->id, ['role' => 'staff']);
        $this->actingAs($staff)->post($this->admin("/orders/{$order->reference}/refund"), ['method' => 'credit', 'reason' => 'x x x'])->assertForbidden();
    }

    public function test_cancelling_a_competition_refunds_everyone_and_voids_the_draw(): void
    {
        $c = $this->competition();
        $alex = $this->customer();
        $sam = $this->customer(['email' => 'sam@example.com', 'first_name' => 'Sam']);
        $this->buy($alex, $c->id, 2);
        $this->buy($sam, $c->id, 1);

        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}/cancel"), ['reason' => 'short', 'method' => 'original'])
            ->assertSessionHasErrors(['reason', 'confirm']);
        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}/cancel"), [
            'reason' => 'The prize supplier has withdrawn the car', 'method' => 'original', 'confirm' => '1',
        ])->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($c, $alex, $sam) {
            $c = Competition::find($c->id);
            $this->assertSame('cancelled', $c->status());
            $this->assertSame('done', $c->cancel_report['state']);
            $this->assertSame(597, $c->cancel_report['to_card_pence']);
            $this->assertSame('void', Verity::competition($c->verity_ref)->status);
            $this->assertCount(0, Verity::entriesFor($c->verity_ref, $alex->ownerRef()));
            $this->assertCount(0, Verity::entriesFor($c->verity_ref, $sam->ownerRef()));
        });
        Mail::assertSent(OrderRefunded::class, 2);

        // Off the site's open list, and nobody can buy it.
        $this->get($this->url('/competitions/'.$c->slug))->assertOk()->assertSee('was cancelled before its draw');
        $this->signIn($alex)->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1])->assertSessionHasErrors();
    }

    public function test_a_competition_with_played_instant_wins_cannot_be_cancelled(): void
    {
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5 credit', 500, 5, 'credit']]);
        $order = $this->buy($this->customer(), $c->id, 2);
        $this->post($this->url("/orders/{$order->reference}/reveal"));

        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}/cancel"), [
            'reason' => 'The prize supplier has withdrawn the car', 'method' => 'credit', 'confirm' => '1',
        ])->assertSessionHasErrors('competition');
        $this->inOperator($this->operator, fn () => $this->assertNull(Competition::find($c->id)->cancelled_at));
    }

    public function test_run_again_makes_a_new_draft_with_the_same_prizes(): void
    {
        $c = $this->competition([], [['end', 'Car', 4_000_000, 1], ['instant', '£5', 500, 3, 'credit']]);
        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}/duplicate"))->assertRedirect();

        $this->inOperator($this->operator, function () use ($c) {
            $copy = Competition::latest('id')->first();
            $this->assertNotSame($c->id, $copy->id);
            $this->assertNull($copy->verity_ref);
            $this->assertSame('draft', $copy->status());
            $this->assertSame('Win a car', $copy->title);
            $this->assertNotSame($c->slug, $copy->slug);
            $this->assertSame(199, $copy->ticket_price_pence);
            $this->assertCount(2, $copy->prizes);
            $this->assertTrue($copy->closes_at->isFuture());
        });
    }

    public function test_the_entry_list_downloads_every_ticket(): void
    {
        $c = $this->competition();
        $order = $this->buy($this->customer(), $c->id, 3);
        $csv = $this->actingAs($this->owner)->get($this->admin("/competitions/{$c->id}/entries.csv"))->assertOk()->streamedContent();
        $rows = array_filter(explode("\n", trim($csv)));
        $this->assertCount(4, $rows);
        $this->assertStringContainsString('Alex Smith', $rows[1]);
        $this->assertStringContainsString($order->reference, $rows[1]);
    }

    public function test_competition_photos_can_be_added_and_removed(): void
    {
        Storage::fake('public');
        config(['platform.media_disk' => 'public']);
        $c = $this->competition();
        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}"), [
            'gallery_changed' => '1',
            'gallery_new' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)],
        ])->assertSessionHasNoErrors();
        $gallery = $this->inOperator($this->operator, fn () => Competition::find($c->id)->gallery);
        $this->assertCount(2, $gallery);

        $this->actingAs($this->owner)->post($this->admin("/competitions/{$c->id}"), ['gallery_changed' => '1', 'gallery_keep' => [$gallery[1]]])
            ->assertSessionHasNoErrors();
        $this->assertSame([$gallery[1]], $this->inOperator($this->operator, fn () => Competition::find($c->id)->gallery));
        Storage::disk('public')->assertMissing($gallery[0]);
    }
}
