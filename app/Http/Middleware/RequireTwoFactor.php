<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RaffleLabs staff can reach every operator's settings, so super-admin pages wait until they have set up
 * two-factor sign-in (config platform.require_admin_two_factor).
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->mustUseTwoFactor() && ! $user->hasTwoFactor()) {
            return to_route('two-factor.edit')->with('error', 'Set up two-factor sign-in to use the RaffleLabs admin.');
        }

        return $next($request);
    }
}
