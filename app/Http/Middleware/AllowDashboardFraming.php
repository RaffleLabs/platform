<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the dashboard show the site in the website builder's live preview, and nothing else frame it.
 *
 * The web server sends `X-Frame-Options: SAMEORIGIN`, which blocks the preview because the dashboard is on a
 * different host. Browsers ignore X-Frame-Options when a `frame-ancestors` rule is present, so this states
 * exactly who may frame a page: the site itself and the dashboard.
 */
class AllowDashboardFraming
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // A host with no scheme takes the page's own scheme, so this works over http locally and https live.
        $dashboard = config('platform.app_host').':*';
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self' {$dashboard}");
        }
        $response->headers->remove('X-Frame-Options');

        return $response;
    }
}
