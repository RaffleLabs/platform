<?php

namespace App\Http\Middleware;

use App\Growth\Affiliates;
use App\Tenancy\CurrentOperator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A storefront link with ?ref=CODE remembers the influencer (App\Growth\Affiliates) or friend who referred the visitor. */
class CaptureReferral
{
    public function handle(Request $request, Closure $next): Response
    {
        $ref = $request->query('ref');
        if (is_string($ref) && $request->hasSession() && preg_match('/^[A-Za-z0-9_-]{2,30}$/', $ref)) {
            // An influencer's link (App\Growth\Affiliates), or else a customer's refer-a-friend code.
            if (! app(CurrentOperator::class)->has() || ! app(Affiliates::class)->capture($request->session(), $ref)) {
                if (preg_match('/^[A-Z0-9]{6,12}$/', strtoupper($ref))) {
                    $request->session()->put('referral', strtoupper($ref));
                }
            }
        }

        return $next($request);
    }
}
