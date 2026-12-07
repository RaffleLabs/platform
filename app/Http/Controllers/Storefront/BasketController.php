<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\DiscountCode;
use App\Orders\DiscountCalculator;
use App\Storefront\Basket;
use App\Storefront\Listing;
use App\Storefront\Upsells;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BasketController extends Controller
{
    public function show(Request $request, Basket $basket, DiscountCalculator $discounts): View
    {
        $lines = $basket->lines();
        [$code, $discount, $discountError] = $this->discount($basket, $discounts, $lines, $request->user('customer'));

        return view('storefront.basket', [
            'lines' => $lines,
            'upsells' => app(Upsells::class)->offer(app(CurrentOperator::class)->get(), 'basket', $lines->pluck('competition.id')->all()),
            'subtotal' => (int) $lines->sum('total_pence'),
            'saving' => (int) $lines->sum('full_price_pence') - (int) $lines->sum('total_pence'),
            'code' => $code,
            'discount' => $discount,
            'discountError' => $discountError,
        ]);
    }

    public function applyDiscount(Request $request, Basket $basket, DiscountCalculator $discounts): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:40']]);
        $code = $discounts->find($request->string('code'));
        if ($code === null) {
            throw ValidationException::withMessages(['discount' => 'We don’t recognise that code.']);
        }
        $discounts->amount($code, $basket->lines(), $request->user('customer')); // throws with the reason
        $basket->setDiscountCode($code->code);

        return to_route('store.basket')->with('status', "Code {$code->code} applied: {$code->label()}.");
    }

    public function removeDiscount(Basket $basket): RedirectResponse
    {
        $basket->setDiscountCode(null);

        return to_route('store.basket');
    }

    /**
     * The code in the basket, what it takes off, and why not if it no longer applies.
     *
     * @return array{0:?DiscountCode, 1:int, 2:?string}
     */
    public static function discount(Basket $basket, DiscountCalculator $discounts, Collection $lines, ?Customer $customer): array
    {
        $code = $discounts->find($basket->discountCode());
        if ($code === null) {
            return [null, 0, null];
        }
        try {
            return [$code, $discounts->amount($code, $lines, $customer), null];
        } catch (ValidationException $e) {
            return [$code, 0, $e->errors()['discount'][0] ?? 'That code can’t be used.'];
        }
    }

    public function add(Request $request, Basket $basket): RedirectResponse
    {
        $data = $request->validate([
            'competition' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:5000'],
            'numbers' => ['array', 'max:5000'],
            'numbers.*' => ['integer', 'min:1'],
            'skill_answer' => ['nullable', 'string'],
            'via' => ['nullable', Rule::in(array_keys(Upsells::PLACES))],
        ]);
        $competition = Competition::with('verity')->listed()->findOrFail($data['competition']);
        $listing = new Listing($competition);
        if (! $listing->isOnSale()) {
            throw ValidationException::withMessages(['quantity' => 'This competition isn’t on sale right now.']);
        }
        $quantity = min((int) $data['quantity'], $listing->maxPerOrder());
        $numbers = array_values(array_unique($data['numbers'] ?? []));
        if ($competition->ticket_allocation !== 'chosen') {
            $numbers = [];
        } elseif ($numbers !== [] && count($numbers) !== $quantity) {
            throw ValidationException::withMessages(['numbers' => "Pick {$quantity} numbers, or clear them for a lucky dip."]);
        }
        $basket->put($competition->id, $quantity, $numbers, $data['via'] ?? null);
        if (! empty($data['via'])) {
            app(Upsells::class)->clicked($data['via'], $competition->id);
        }

        return $request->boolean('buy_now') || ($data['via'] ?? null) === 'checkout'
            ? to_route('store.checkout')
            : to_route('store.basket')->with('status', "{$quantity} ".($quantity === 1 ? 'ticket' : 'tickets')." for {$competition->title} added to your basket.");
    }

    public function update(Request $request, Basket $basket, int $competition): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:5000']]);
        $line = $basket->lines()->firstWhere('competition.id', $competition);
        if ($line !== null) {
            $quantity = min($data['quantity'], (new Listing($line['competition']))->maxPerOrder());
            $basket->put($competition, $data['quantity'] === 0 ? 0 : $quantity, []);
        }

        return to_route('store.basket');
    }

    public function remove(Basket $basket, int $competition): RedirectResponse
    {
        $basket->remove($competition);

        return to_route('store.basket');
    }
}
