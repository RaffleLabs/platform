<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A storefront link with ?ref=CODE remembers who referred the visitor until they sign up. */
class CaptureReferral
{
    public function handle(Request $request, Closure $next): Response
    {
        $ref = $request->query('ref');
        if (is_string($ref) && preg_match('/^[A-Z0-9]{6,12}$/', strtoupper($ref)) && $request->hasSession()) {
            $request->session()->put('referral', strtoupper($ref));
        }

        return $next($request);
    }
}
