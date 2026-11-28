<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentOperator;
use App\Tenancy\HostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOperatorFromHost
{
    public function __construct(private HostResolver $resolver, private CurrentOperator $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $operator = $this->resolver->resolve($request->getHost());
        abort_if($operator === null, 404);
        abort_if(in_array($operator->status, ['suspended'], true), 503);
        $this->current->set($operator);

        return $next($request);
    }
}
