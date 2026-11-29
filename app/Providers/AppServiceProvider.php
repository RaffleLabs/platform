<?php

namespace App\Providers;

use App\Domains\DnsLookup;
use App\Domains\SystemDnsLookup;
use App\Listeners\RecordVerityWinner;
use App\Marketing\MarketingContent;
use App\Storefront\StorefrontStats;
use App\Tenancy\CentralMigrator;
use App\Tenancy\CurrentOperator;
use App\Tenancy\OperatorDatabase;
use App\Tenancy\VerityPlatform;
use App\View\MarketingComposer;
use App\View\StorefrontComposer;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNAdapter;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNClient;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNRegion;
use RaffleLabs\Verity\Events\InstantWinRevealed;
use RaffleLabs\Verity\Events\PrizeForfeited;
use RaffleLabs\Verity\Events\WinnerDrawn;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Shared storefront data is worked out once per request, not once per view and component.
        $this->app->scoped(StorefrontComposer::class);
        $this->app->scoped(StorefrontStats::class);
        $this->app->scoped(CurrentOperator::class);
        $this->app->scoped(OperatorDatabase::class);
        $this->app->bind(DnsLookup::class, SystemDnsLookup::class);
        $this->app->scoped(MarketingContent::class);

        // `php artisan migrate` is the central database: keep Verity's tables out of it.
        $this->app->extend('migrator', fn ($migrator, $app) => new CentralMigrator(
            $app['migration.repository'], $app['db'], $app['files'], $app['events'],
        ));
    }

    public function boot(): void
    {
        VerityPlatform::register();

        // Bunny Storage for operators' images (config/filesystems.php, disk "bunny").
        Storage::extend('bunny', function ($app, array $config) {
            $adapter = new BunnyCDNAdapter(
                new BunnyCDNClient((string) $config['storage_zone'], (string) $config['api_key'], (string) ($config['region'] ?: BunnyCDNRegion::DEFAULT)),
                (string) ($config['pull_zone_url'] ?? ''),
                (string) ($config['root'] ?? ''),
            );

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });

        Event::listen([WinnerDrawn::class, InstantWinRevealed::class, PrizeForfeited::class], RecordVerityWinner::class);

        View::composer(['storefront.*', 'components.sf.*'], StorefrontComposer::class);
        View::composer(['marketing.*', 'components.mk.*'], MarketingComposer::class);
    }
}
