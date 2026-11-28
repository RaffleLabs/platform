<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Competition;
use App\Storefront\Basket;
use App\Storefront\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BasketController extends Controller
{
    public function show(Basket $basket): View
    {
        return view('storefront.basket', ['lines' => $basket->lines(), 'subtotal' => $basket->subtotal()]);
    }

    public function add(Request $request, Basket $basket): RedirectResponse
    {
        $data = $request->validate([
            'competition' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:5000'],
            'numbers' => ['array', 'max:5000'],
            'numbers.*' => ['integer', 'min:1'],
            'skill_answer' => ['nullable', 'string'],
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
        $basket->put($competition->id, $quantity, $numbers);

        return $request->boolean('buy_now')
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
