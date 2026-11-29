<?php

namespace RaffleLabs\Verity\Tests\Production;

use RaffleLabs\Verity\Tests\TestCase;

/**
 * The package booted as a live site: APP_ENV=production (phpunit.production.xml sets it for the whole run;
 * this class makes sure of it in the main run too), debug off, drand with two relays (faked by the tests
 * with real rounds), the clock check on and no fallback. Every production-only refusal is tested from here.
 *
 *   vendor/bin/phpunit -c phpunit.production.xml     (composer test:production)
 */
abstract class ProductionTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['env'] = 'production';
        $app['config']->set('app.env', 'production');
        $app['config']->set('app.debug', false);
        $app['config']->set('verity.beacon', 'drand');
        $app['config']->set('verity.drand.relays', ['https://relay-a.test', 'https://relay-b.test']);
        $app['config']->set('verity.drand.clock_check_at_close', true);
        $app['config']->set('verity.beacon_fallback_to_local', false);
    }

    /** Laravel's migrate commands ask before running in production. */
    protected function migrateFreshUsing(): array
    {
        return parent::migrateFreshUsing() + ['--force' => true];
    }

    /** Run $fn as a non-production site (to make data a live site must refuse or flag), then back to production. */
    protected function outsideProduction(callable $fn): mixed
    {
        $this->app['env'] = 'testing';
        try {
            return $fn();
        } finally {
            $this->app['env'] = 'production';
        }
    }
}
