<?php

namespace RaffleLabs\Verity;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RaffleLabs\Verity\Http\VerificationController;

class VerityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/verity.php', 'verity');
        $this->app->singleton(VerityEngine::class);
        $this->app->alias(VerityEngine::class, 'verity');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/verity.php' => config_path('verity.php')], 'verity-config');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'verity-migrations');
            $this->publishes([__DIR__.'/../resources/js' => public_path('vendor/verity')], 'verity-assets');
            $this->commands([
                Console\CheckCommand::class,
                Console\InvariantsCommand::class,
                Console\VerifyChainCommand::class,
                Console\AnchorCommand::class,
                Console\ProcessDueCommand::class,
                Console\SealSeedsCommand::class,
                Console\ExtendCommand::class,
                Console\RandomnessReportCommand::class,
                Console\EvidenceCommand::class,
            ]);
        }

        if (config('verity.routes.enabled')) {
            Route::prefix((string) config('verity.routes.prefix', 'verity'))
                ->middleware((array) config('verity.routes.middleware', ['api']))
                ->group(function () {
                    Route::get('competitions/{ref}/verification', [VerificationController::class, 'verification'])->name('verity.verification');
                    Route::get('audit', [VerificationController::class, 'audit'])->name('verity.audit');
                });
        }
    }
}
