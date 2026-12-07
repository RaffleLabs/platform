<?php

namespace App\Http\Controllers\Settings;

use App\Auth\Totp;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Two-factor: turn on sign-in codes from an authenticator app, confirm them with a first code,
 * see or replace the one-use recovery codes, and turn it off again (with the password).
 */
class TwoFactorController extends Controller
{
    public function __construct(private Totp $totp) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $pending = ! $user->hasTwoFactor() && $user->two_factor_secret !== null;

        return Inertia::render('settings/two-factor', [
            'enabled' => $user->hasTwoFactor(),
            'required' => $user->mustUseTwoFactor(),
            'setup' => $pending ? [
                'secret' => trim(chunk_split($user->two_factor_secret, 4, ' ')),
                'uri' => $this->totp->uri($user->two_factor_secret, $user->email),
            ] : null,
            'recoveryCodes' => $request->session()->get('two_factor_recovery_codes'),
            'remainingCodes' => $user->hasTwoFactor() ? count($user->two_factor_recovery_codes ?? []) : 0,
        ]);
    }

    /** Starts setting up: a new secret, shown as a QR code until the first code confirms it. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 409);
        $user->forceFill(['two_factor_secret' => $this->totp->secret(), 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return to_route('two-factor.edit');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();
        abort_if($user->hasTwoFactor() || $user->two_factor_secret === null, 409);
        $step = $this->totp->verify($user->two_factor_secret, $request->string('code'));
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'That code didn’t match. Check the time on your phone is set automatically, then try the newest code.']);
        }
        $codes = $this->newCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => $this->hashed($codes)])->save();

        return to_route('two-factor.edit')->with('two_factor_recovery_codes', $codes)->with('success', 'Two-factor sign-in is on.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 409);
        $codes = $this->newCodes();
        $user->forceFill(['two_factor_recovery_codes' => $this->hashed($codes)])->save();

        return to_route('two-factor.edit')->with('two_factor_recovery_codes', $codes)->with('success', 'New recovery codes made. The old ones no longer work.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        if ($user->mustUseTwoFactor()) {
            throw ValidationException::withMessages(['password' => 'RaffleLabs team accounts have to keep two-factor sign-in on. You can set it up again on a new phone instead.']);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return to_route('two-factor.edit')->with('success', 'Two-factor sign-in is off.');
    }

    /** Cancels a setup that was never confirmed (e.g. to start again with a new phone). */
    public function cancel(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            $user->forceFill(['two_factor_secret' => null])->save();
        }

        return to_route('two-factor.edit');
    }

    /** @return list<string> */
    private function newCodes(): array
    {
        return collect(range(1, 8))->map(fn () => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)))->all();
    }

    /** @param list<string> $codes @return list<string> */
    private function hashed(array $codes): array
    {
        return array_map(fn ($c) => hash('sha256', $c), $codes);
    }
}
