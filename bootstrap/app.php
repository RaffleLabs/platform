<?php

use App\Http\Middleware\AllowDashboardFraming;
use App\Http\Middleware\EnterOperatorAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepOutOfSearch;
use App\Http\Middleware\ResolveOperatorFromHost;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(KeepOutOfSearch::class);
        $middleware->append(AllowDashboardFraming::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Switch to the operator's database before customers are authenticated and before route-model
        // binding, so both look in the operator's database.
        // (Before authentication implies before route-model binding.) Registered once: a second entry would
        // move it after authentication again.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveOperatorFromHost::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterOperatorAdmin::class);
        $middleware->alias(['operator.admin' => EnterOperatorAdmin::class]);

        // Both the dashboard and every storefront sign people in at /login on their own host.
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn (Request $request) => $request->getHost() === config('platform.app_host') ? '/dashboard' : '/account');
        $middleware->validateCsrfTokens(except: ['payments/cashflows']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
