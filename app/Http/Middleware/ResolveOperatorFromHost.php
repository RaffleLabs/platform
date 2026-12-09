<?php

namespace App\Http\Middleware;

use App\Tenancy\HostResolver;
use App\Tenancy\OperatorDatabase;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Storefront requests: find the operator from the host name and switch to its database. */
class ResolveOperatorFromHost
{
    public const SESSION_KEY = 'store.operator';

    public function __construct(private HostResolver $resolver, private OperatorDatabase $database) {}

    public function handle(Request $request, Closure $next): Response
    {
        $operator = $this->resolver->resolve($request->getHost());
        abort_if($operator === null, 404);
        abort_if(in_array($operator->status, ['suspended', 'paused'], true), 503);
        abort_unless($operator->hasDatabase(), 503);

        $this->database->enter($operator);
        $this->keepSessionToThisSite($request, $operator->id);

        return $next($request);
    }

    /**
     * A session belongs to the site it started on. Customer ids are per site (each has its own database), so a
     * session cookie carried to another site must never sign anyone in there: customer 12 here isn't customer 12
     * there. A session from another site is thrown away and a fresh one started.
     */
    private function keepSessionToThisSite(Request $request, int $operatorId): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $session = $request->session();
        $owner = $session->get(self::SESSION_KEY);
        if ($owner !== null && (int) $owner !== $operatorId) {
            Auth::guard('customer')->logout();
            $session->invalidate();
            $session->regenerateToken();
        }
        $session->put(self::SESSION_KEY, $operatorId);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->database->leaveAll();
    }
}
