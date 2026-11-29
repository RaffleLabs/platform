<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For staging and other test copies (PLATFORM_NOINDEX=true): nothing on any host may be indexed, so a copy of
 * rafflelabs.co.uk or an operator's site never competes with the real one in search.
 */
class KeepOutOfSearch
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('platform.noindex')) {
            return $next($request);
        }
        if ($request->path() === 'robots.txt') {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain', 'X-Robots-Tag' => 'noindex, nofollow']);
        }
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
