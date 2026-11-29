<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Models\OperatorDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * For the web server's on-demand TLS (Caddy's "ask" URL): may a certificate be issued for this host? Yes for
 * a connected (verified) custom domain or an existing operator's free address; no for anything else.
 */
class TlsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $host = strtolower(rtrim((string) $request->query('domain'), '.'));
        $root = strtolower((string) config('platform.root_domain'));
        $bare = preg_replace('/^www\./', '', $host);

        $allowed = match (true) {
            $host === '' => false,
            str_ends_with($host, '.'.$root) => Operator::where('slug', substr($host, 0, -strlen('.'.$root)))->exists(),
            default => OperatorDomain::whereIn('host', [$host, $bare])->whereNotNull('verified_at')->exists(),
        };

        return response($allowed ? 'ok' : 'no', $allowed ? 200 : 404);
    }
}
