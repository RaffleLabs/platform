<?php

namespace App\Http\Middleware;

use App\Tenancy\HostResolver;
use App\Tenancy\OperatorDatabase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Storefront requests: find the operator from the host name and switch to its database. */
class ResolveOperatorFromHost
{
    public function __construct(private HostResolver $resolver, private OperatorDatabase $database) {}

    public function handle(Request $request, Closure $next): Response
    {
        $operator = $this->resolver->resolve($request->getHost());
        abort_if($operator === null, 404);
        abort_if(in_array($operator->status, ['suspended', 'paused'], true), 503);
        abort_unless($operator->hasDatabase(), 503);

        $this->database->enter($operator);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->database->leaveAll();
    }
}
