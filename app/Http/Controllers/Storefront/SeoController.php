<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Competition;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\Response;

/** robots.txt and sitemap.xml for an operator's site. Sites that aren't live yet ask not to be indexed. */
class SeoController extends Controller
{
    public function robots(CurrentOperator $current): Response
    {
        $operator = $current->get();
        $body = $operator->status === 'live'
            ? "User-agent: *\nAllow: /\nDisallow: /basket\nDisallow: /checkout\nDisallow: /account\nDisallow: /orders\n\nSitemap: ".$operator->url('/sitemap.xml')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    public function sitemap(CurrentOperator $current): Response
    {
        $operator = $current->get();
        $urls = collect(['/', '/competitions', '/results', '/winners', '/how-it-works', '/faq', '/postal-entry', '/terms', '/privacy', '/responsible-play'])
            ->merge(Competition::listed()->orderByDesc('closes_at')->pluck('slug')->map(fn ($s) => '/competitions/'.$s))
            ->map(fn ($p) => $operator->url($p));
        $xml = view('marketing.sitemap', ['urls' => $urls->all(), 'base' => ''])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
