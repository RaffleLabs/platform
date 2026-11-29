<?php

use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Operator\CompetitionController;
use App\Http\Controllers\Operator\LiveDrawStatusController;
use App\Http\Controllers\Operator\SiteController;
use App\Http\Controllers\Operator\WinnerController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\StorefrontController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\ResolveOperatorFromHost;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Three kinds of host share this app:
|  - the dashboard host (operators' admin + RaffleLabs super-admin)
|  - the marketing host (rafflelabs.co.uk) — public price list API for now
|  - every operator storefront ({slug}.root domain or a verified custom domain)
| Host-specific routes are registered first; storefront routes match any other host.
*/

Route::domain(config('platform.app_host'))->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

    Route::middleware(['auth'])->group(function () {
        Route::get('dashboard', function () {
            return Inertia::render('dashboard', [
                'operators' => request()->user()->operators()->get(['operators.id', 'name', 'slug', 'status']),
            ]);
        })->name('dashboard');

        Route::middleware(EnsurePlatformAdmin::class)->prefix('admin')->name('admin.')->group(function () {
            Route::get('/', OverviewController::class)->name('overview');
            Route::get('catalog', [CatalogController::class, 'index'])->name('catalog');
            Route::put('catalog/plans/{plan}', [CatalogController::class, 'updatePlan'])->name('catalog.plans.update');
            Route::put('catalog/packages/{package}', [CatalogController::class, 'updatePackage'])->name('catalog.packages.update');
            Route::put('catalog/addons/{addon}', [CatalogController::class, 'updateAddon'])->name('catalog.addons.update');
            Route::post('catalog/addons', [CatalogController::class, 'storeAddon'])->name('catalog.addons.store');
            Route::put('catalog/settings', [CatalogController::class, 'updateSettings'])->name('catalog.settings.update');
            Route::get('operators', [OperatorController::class, 'index'])->name('operators.index');
            Route::post('operators', [OperatorController::class, 'store'])->name('operators.store');
            Route::get('operators/{operator}', [OperatorController::class, 'show'])->name('operators.show');
            Route::put('operators/{operator}', [OperatorController::class, 'update'])->name('operators.update');
        });

        // An operator's own admin. EnterOperatorAdmin checks the team and switches to the operator's database.
        Route::prefix('sites/{operator}')->middleware('operator.admin')->name('operator.')->group(function () {
            Route::get('/', [SiteController::class, 'show'])->name('overview');
            Route::get('competitions', [CompetitionController::class, 'index'])->name('competitions.index');
            Route::get('competitions/create', [CompetitionController::class, 'create'])->name('competitions.create');
            Route::post('competitions', [CompetitionController::class, 'store'])->name('competitions.store');
            Route::get('competitions/{competition}', [CompetitionController::class, 'show'])->name('competitions.show');
            Route::get('competitions/{competition}/edit', [CompetitionController::class, 'edit'])->name('competitions.edit');
            Route::post('competitions/{competition}', [CompetitionController::class, 'update'])->name('competitions.update'); // POST: the form can carry an image
            Route::delete('competitions/{competition}', [CompetitionController::class, 'destroy'])->name('competitions.destroy');
            Route::post('competitions/{competition}/archive', [CompetitionController::class, 'archive'])->name('competitions.archive');
            Route::get('competitions/{competition}/live-status', LiveDrawStatusController::class)->name('competitions.live-status');

            Route::middleware('operator.admin:admin')->group(function () {
                Route::post('competitions/{competition}/publish', [CompetitionController::class, 'publish'])->name('competitions.publish');
                Route::post('competitions/{competition}/live-draw', [CompetitionController::class, 'liveDraw'])->name('competitions.live-draw');
                Route::post('competitions/{competition}/close', [CompetitionController::class, 'closeEarly'])->name('competitions.close');
                Route::post('competitions/{competition}/extend', [CompetitionController::class, 'extend'])->name('competitions.extend');
            });

            Route::get('winners', [WinnerController::class, 'index'])->name('winners.index');
            Route::put('winners/{winner}', [WinnerController::class, 'update'])->name('winners.update');
        });
    });

    require __DIR__.'/settings.php';
    require __DIR__.'/auth.php';
});

Route::domain(config('platform.marketing_host'))->group(function () {
    Route::get('api/pricing', PricingController::class)->name('pricing.api');
});

Route::middleware(ResolveOperatorFromHost::class)->group(function () {
    Route::get('/', [StorefrontController::class, 'home'])->name('storefront.home');
});
