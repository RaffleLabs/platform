<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Totp;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second step of signing in: after the password is right, someone with two-factor sign-in enters the code
 * from their authenticator app, or one of their recovery codes. Until then they are not signed in at all.
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_USER = 'login.two_factor.user';

    public const SESSION_REMEMBER = 'login.two_factor.remember';

    public function __construct(private Totp $totp) {}

    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return to_route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return to_route('login');
        }
        $request->validate(['code' => ['nullable', 'string', 'max:12'], 'recovery_code' => ['nullable', 'string', 'max:40']]);

        $key = 'two-factor:'.$user->id.'|'.$request->ip();
        $userKey = 'two-factor:'.$user->id; // across every address, so spreading guesses over many IPs doesn't help
        foreach ([[$key, 5], [$userKey, 20]] as [$k, $max]) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($k).' seconds.']);
            }
        }

        if (! $this->passes($request, $user)) {
            RateLimiter::hit($key, 120);
            RateLimiter::hit($userKey, 3600);
            $field = $request->filled('recovery_code') ? 'recovery_code' : 'code';
            throw ValidationException::withMessages([$field => $field === 'code' ? 'That code didn’t match. Try the newest code in your app.' : 'That recovery code isn’t right, or has been used.']);
        }
        RateLimiter::clear($key);
        RateLimiter::clear($userKey);

        $remember = (bool) $request->session()->pull(self::SESSION_REMEMBER, false);
        $request->session()->forget(self::SESSION_USER);
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function passes(Request $request, User $user): bool
    {
        if ($request->filled('recovery_code')) {
            $hash = hash('sha256', strtolower(trim((string) $request->input('recovery_code'))));
            $codes = $user->two_factor_recovery_codes ?? [];
            $index = array_search($hash, $codes, true);
            if ($index === false) {
                return false;
            }
            unset($codes[$index]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

            return true;
        }

        $step = $this->totp->verify((string) $user->two_factor_secret, (string) $request->input('code'), $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(self::SESSION_USER);
        $user = $id ? User::find($id) : null;

        return $user?->hasTwoFactor() ? $user : null;
    }
}
