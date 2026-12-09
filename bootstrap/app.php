<?php

use App\Http\Middleware\AllowDashboardFraming;
use App\Http\Middleware\EnterOperatorAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepOutOfSearch;
use App\Http\Middleware\ResolveOperatorFromHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustEdgeProxies;
use App\Support\ErrorAlerts;
use App\Tenancy\CurrentOperator;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind the Caddy edge that serves operators' sites (deploy/README.md): trust its https scheme.
        $middleware->replace(TrustProxies::class, TrustEdgeProxies::class);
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
        $middleware->validateCsrfTokens(except: ['payments/cashflows', 'payments/dna', 'unsubscribe/*']); // unsubscribe: mail apps' one-click POST (RFC 8058)
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Email RaffleLabs about errors (PLATFORM_ERROR_ALERT_EMAILS); logging carries on as normal.
        $exceptions->report(fn (Throwable $e) => ErrorAlerts::report($e));

        // A form left open until its session expired: go back to it with what was typed, rather than "Page Expired".
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return null;
            }
            $message = 'That page timed out, so nothing was sent. Please try again.';

            return back()->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                ->withErrors(['session' => $message])->with('error', $message);
        });
        // On rafflelabs.co.uk, a missing page has the full site header and footer and links to the main pages.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $host = config('platform.marketing_host');
            if ($request->expectsJson() || ! in_array($request->getHost(), [$host, 'www.'.$host], true)) {
                return null;
            }
            try {
                return response()->view('marketing.not-found', ['path' => '/'.ltrim($request->path(), '/')], 404);
            } catch (Throwable) {
                return null;
            }
        });
        // On an operator's site, a missing page keeps the site's own look, with a way back to its competitions.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->expectsJson() || ! app(CurrentOperator::class)->has()) {
                return null;
            }
            try {
                return response()->view('storefront.not-found', [], 404);
            } catch (Throwable) {
                return null;
            }
        });
    })->create();
