<?php

namespace App\Http\Controllers\Storefront;

use App\Growth\Affiliates;
use App\Growth\MarketingSync;
use App\Growth\Webhooks;
use App\Http\Controllers\Controller;
use App\Mail\CustomerNotice;
use App\Models\Tenant\Customer;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Storefront\Emails;
use App\Storefront\Mailer;
use App\Tenancy\CurrentOperator;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Customer accounts on an operator's site: sign up (18+), sign in, sign out, reset a password. */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('storefront.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'customer-login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        if (! Auth::guard('customer')->attempt(['email' => Str::lower($data['email']), 'password' => $data['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'That email and password don’t match an account.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        Auth::guard('customer')->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended('/account');
    }

    public function showRegister(): View
    {
        return view('storefront.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]); // so "Alex@…" and "alex@…" are one account
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:customers,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString(), 'after:1900-01-01'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'marketing_opt_in' => ['boolean'],
            'monthly_limit' => ['nullable', new Pounds(100_000_00)],
            'terms' => ['accepted'],
        ], [
            'date_of_birth.before_or_equal' => 'You need to be 18 or over to enter.',
            'email.unique' => 'There’s already an account with that email. Try signing in.',
            'terms.accepted' => 'Please accept the terms to create an account.',
        ]);

        $referrer = ($ref = $request->session()->get('referral')) ? Customer::where('referral_code', $ref)->first() : null;
        $customer = Customer::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => Str::lower($data['email']),
            'phone' => $data['phone'] ?? null,
            'date_of_birth' => $data['date_of_birth'],
            'password' => $data['password'],
            'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
            // A spending limit can be set from the start (Voluntary Code 1.4); blank means none, 0 means no spending.
            'monthly_limit_pence' => Money::parse($data['monthly_limit'] ?? null),
            'referred_by_id' => $referrer?->id,
        ]);
        $request->session()->forget('referral');
        app(Affiliates::class)->onSignUp($request->session(), $customer);
        app(Webhooks::class)->customerCreated($customer);
        app(MarketingSync::class)->queue($customer);
        $operator = app(CurrentOperator::class)->get();
        if ($operator && Emails::on($operator, 'welcome') && Emails::claim($customer, 'welcome')) {
            app(Mailer::class)->send($customer->email, new CustomerNotice('welcome', 'Welcome to '.$operator->name, ['customer' => $customer]));
        }
        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->intended('/account')->with('status', 'Welcome, '.$customer->first_name.'! Your account is ready.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function showForgot(): View
    {
        return view('storefront.auth.forgot');
    }

    public function sendReset(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::broker('customers')->sendResetLink(['email' => Str::lower($request->string('email'))]);

        // The same answer whether or not the account exists.
        return back()->with('status', 'If there’s an account with that email, we’ve sent a link to reset the password.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('storefront.auth.reset', ['token' => $token, 'email' => $request->string('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        $status = Password::broker('customers')->reset(
            ['email' => Str::lower($data['email']), 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token']],
            function (Customer $customer, string $password) {
                $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($customer));
            },
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'That reset link has expired or isn’t valid. Ask for a new one.']);
        }

        return to_route('store.login')->with('status', 'Password changed. You can sign in now.');
    }
}
