<?php

namespace App\Http\Controllers\Storefront;

use App\Customers\WelcomeLink;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Customers moved across from another platform set their password here, from the link in AccountMoved. */
class WelcomeController extends Controller
{
    public function show(Request $request, Customer $customer, WelcomeLink $links): View|RedirectResponse
    {
        if (! $links->valid($customer, (int) $request->query('expires'), (string) $request->query('signature'))) {
            return redirect('/forgot-password')->with('status', 'That link has expired or been used. Enter your email and we’ll send you a new one.');
        }

        return view('storefront.auth.welcome', ['person' => $customer, 'expires' => (int) $request->query('expires'), 'signature' => (string) $request->query('signature')]);
    }

    public function store(Request $request, Customer $customer, WelcomeLink $links): RedirectResponse
    {
        abort_unless($links->valid($customer, (int) $request->input('expires'), (string) $request->input('signature')), 403);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]]);
        $customer->forceFill(['password' => $data['password']])->save();
        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect('/account')->with('status', 'Welcome! Your password is set.');
    }
}
