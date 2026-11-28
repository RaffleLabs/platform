<?php

use App\Http\Middleware\EnterOperatorAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveOperatorFromHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Switch to the operator's database before route-model binding, so tenant models in URLs resolve there.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveOperatorFromHost::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterOperatorAdmin::class);
        $middleware->alias(['operator.admin' => EnterOperatorAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
