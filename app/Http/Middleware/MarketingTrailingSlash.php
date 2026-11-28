<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * rafflelabs.co.uk's pages have always lived at URLs ending in "/": keep it that way (301 the bare form).
 * Files (robots.txt, sitemap.xml) and the JSON API keep their exact URLs.
 */
class MarketingTrailingSlash
{
    public function handle(Request $request, Closure $next): Response
    {
        $uri = $request->getRequestUri();
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $path !== '/' && ! str_ends_with($path, '/')
            && ! str_contains(basename($path), '.') && ! str_starts_with($path, '/api/')) {
            $query = parse_url($uri, PHP_URL_QUERY);

            return redirect($request->getSchemeAndHttpHost().$path.'/'.($query ? '?'.$query : ''), 301);
        }

        return $next($request);
    }
}
