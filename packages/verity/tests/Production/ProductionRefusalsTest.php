<?php

namespace RaffleLabs\Verity\Tests\Production;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\Beacon;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Support\ChainRollback;

/**
 * Every production-only behaviour, run with APP_ENV=production. Each test also shows the same step allowed
 * outside production, so it's the environment that refuses and not something else.
 */
class ProductionRefusalsTest extends ProductionTestCase
{
    /** drand faked with the real rounds; "latest" answers $latest (a fixture round) or 404. */
    private function relays(?int $latest = null): void
    {
        Http::fake(function ($request) use ($latest) {
            $url = $request->url();
            if ($latest !== null && str_ends_with($url, '/public/latest')) {
                return Http::response(['round' => $latest] + self::rounds()[$latest]);
            }
            if (preg_match('#/public/(\d+)$#', $url, $m) && isset(self::rounds()[$m[1]])) {
                return Http::response(['round' => (int) $m[1]] + self::rounds()[$m[1]]);
            }

            return Http::response('not found', 404);
        });
    }

    /** A drawn competition planned on $round, closed now (just after its closing time), with entries. */
    private function closedOn(int $round, string $title = 'Live draw'): Competition
    {
        $closes = self::closesForRound($round);
        Carbon::setTestNow($closes->copy()->subHour());
        $c = $this->verity()->publish(['title' => $title, 'max_tickets' => 100, 'closes_at' => $closes], [['name' => 'Prize']]);
        $this->verity()->addEntries($c, 'owner:a', 3);
        $this->verity()->addEntries($c, 'owner:b', 2, ['source' => 'free']);
        Carbon::setTestNow($closes->copy()->addSecond());

        return $this->verity()->close($c);
    }

    private function lastCheck(): array
    {
        return (array) AuditEvent::query()->where('type', 'check.run')->orderByDesc('seq')->firstOrFail()->payload;
    }

    public function test_the_suite_runs_as_production(): void
    {
        $this->assertTrue(app()->isProduction());
        $this->assertSame('production', app()->environment());
    }

    public function test_a_correctly_configured_live_site_passes_verity_check(): void
    {
        $this->relays();
        $this->artisan('verity:check')->assertSuccessful();
        $p = $this->lastCheck();
        $this->assertTrue($p['ok']);
        $this->assertSame('production', $p['env']);
    }

    public function test_verity_check_fails_the_deploy_on_each_unsafe_setting(): void
    {
        $this->relays();
        $safe = config()->all();
        foreach ([
            'beacon' => ['verity.beacon' => 'local'],
            'fallback' => ['verity.beacon_fallback_to_local' => true],
            'clock' => ['verity.drand.clock_check_at_close' => false],
            'delay' => ['verity.drand.close_delay_seconds' => 30],
            'seed_key' => ['verity.seed_key' => config('app.key')],
            'debug' => ['app.debug' => true],
        ] as $row => $unsafe) {
            config($unsafe);
            $this->artisan('verity:check')->assertFailed();
            $p = $this->lastCheck();
            $this->assertFalse($p['ok'], $row);
            $this->assertContains($row, explode(', ', $p['failing']), $row);
            config($safe);
        }
        // Outside production the same settings are reported but don't fail the command (unless --strict).
        config(['verity.beacon' => 'local']);
        $this->outsideProduction(fn () => $this->artisan('verity:check')->assertSuccessful()->run());
        $this->outsideProduction(fn () => $this->artisan('verity:check --strict')->assertFailed()->run());
    }

    public function test_the_local_beacon_is_refused_at_close_draw_and_redraw(): void
    {
        config(['verity.beacon' => 'local']);
        $open = $this->verity()->publish(['title' => 'Local', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($open, 'owner:a', 2);
        try {
            $this->verity()->close($open, 'Closing early to test the local beacon refusal');
            $this->fail('closed on the local beacon in production');
        } catch (VerityException $e) {
            $this->assertStringContainsString('can\'t be used in production', $e->getMessage());
        }
        $this->assertSame('live', $open->fresh()?->status);

        // Closed on it before the site went live: still never drawn in production.
        $closed = $this->outsideProduction(fn () => $this->verity()->close($open, 'Closing early to test the local beacon refusal'));
        $this->assertSame('local-demo', $closed->beacon_source);
        try {
            $this->verity()->draw($closed);
            $this->fail('drew on the local beacon in production');
        } catch (VerityException $e) {
            $this->assertStringContainsString('can\'t be used in production', $e->getMessage());
        }
        $this->assertSame('closed', $closed->fresh()?->status);

        // Drawn on it outside production: a redraw can't be committed to it in production.
        $drawn = $this->outsideProduction(fn () => $this->verity()->draw($closed));
        $winner = Winner::query()->where('competition_id', $drawn->id)->where('type', 'main')->firstOrFail();
        $this->expectExceptionMessage('can\'t be used in production');
        $this->verity()->redraw($winner, 'The winner did not respond in time.', 'operator:a', 'operator:b');
    }

    public function test_the_fallback_to_local_randomness_is_ignored(): void
    {
        $this->relays();
        config(['verity.beacon_fallback_to_local' => true]);
        $this->assertFalse(Beacon::fallbackAllowed());

        // Round 4000001 isn't served by the relays (unreachable, as far as the draw can tell).
        $c = $this->closedOn(4000001);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4000001) + 5));
        try {
            $this->verity()->draw($c);
            $this->fail('fell back to local randomness in production');
        } catch (VerityException $e) {
            $this->assertStringContainsString('Couldn\'t get a verified drand round 4000001', $e->getMessage());
        }
        $this->assertSame('closed', $c->fresh()?->status);
        $this->assertSame('drand-quicknet', $c->fresh()?->beacon_source);

        // Outside production the same draw falls back (and says so: local-demo).
        $drawn = $this->outsideProduction(fn () => $this->verity()->draw($c));
        $this->assertSame('local-demo', $drawn->beacon_source);
    }

    public function test_without_gmp_a_round_is_never_accepted_on_relays_agreeing(): void
    {
        $this->relays();
        $noGmp = new class extends Beacon
        {
            protected function canVerifySignatures(): bool
            {
                return false;
            }
        };
        try {
            $noGmp->fetchVerified(4000000);
            $this->fail('accepted a round without checking its signature in production');
        } catch (VerityException $e) {
            $this->assertStringContainsString('gmp extension is missing', $e->getMessage());
        }
        // Through the draw: it waits (stays closed) instead.
        $this->app->instance(Beacon::class, $noGmp);
        $c = $this->closedOn(4000000);
        Carbon::setTestNow(Carbon::createFromTimestampUTC(Drand::roundTime(4000000) + 5));
        try {
            app(DrawService::class)->draw($c);
            $this->fail('drew without gmp in production');
        } catch (VerityException $e) {
            $this->assertStringContainsString('gmp extension is missing', $e->getMessage());
        }
        $this->assertSame('closed', $c->fresh()?->status);

        // Outside production two agreeing relays are enough for a local copy without gmp.
        $round = $this->outsideProduction(fn () => $noGmp->fetchVerified(4000000));
        $this->assertSame(self::rounds()[4000000]['randomness'], $round['randomness']);
    }

    public function test_a_requested_spec_is_ignored(): void
    {
        $c = $this->verity()->publish(['title' => 'Old spec please', 'spec' => 'VERITY-1', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->assertSame(Specs::CURRENT, $c->spec);
        $this->assertSame(Specs::CURRENT, AuditEvent::query()->where('type', 'competition.published')->firstOrFail()->payload['spec']);

        $old = $this->outsideProduction(fn () => $this->verity()->publish(['title' => 'Old spec', 'spec' => 'VERITY-1', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]));
        $this->assertSame('VERITY-1', $old->spec);
    }

    public function test_the_drand_clock_check_runs_even_when_turned_off(): void
    {
        // drand's latest round is 4000000, but this server's clock says the planned round, 3999990, is still
        // ahead (a clock running behind). The check must commit to a round after 4000000.
        $this->relays(latest: 4000000);
        config(['verity.drand.clock_check_at_close' => false]);
        $c = $this->closedOn(3999990);
        $this->assertTrue($c->beacon_late);
        $this->assertGreaterThan(4000000, $c->beacon_round);
        $this->assertSame(4000000, DrawService::closeRecord($c)?->payload['drand_latest_round']);

        // Outside production, turned off means off: the server's clock alone decides.
        $c2 = $this->outsideProduction(fn () => $this->closedOn(3999990, 'Second'));
        $this->assertFalse($c2->beacon_late);
        $this->assertSame(3999990, (int) $c2->beacon_round);
    }

    public function test_test_only_commands_and_settings_stay_off(): void
    {
        $this->artisan('verity:evidence allocation')->expectsOutputToContain('only runs in local or testing')->assertFailed();

        config(['verity.anchor_log_check' => null]);
        $this->assertTrue(ChainRollback::enabled(), 'rollback detection is on by default in production');
        $this->assertFalse($this->outsideProduction(fn () => ChainRollback::enabled()), 'and off by default elsewhere');
    }

    public function test_verity_check_finds_draws_made_on_local_randomness(): void
    {
        // Threat model G-5: settings that are right now say nothing about draws already made on local
        // randomness (a demo database promoted to live, or the settings changed and changed back).
        $c = $this->outsideProduction(function () {
            config(['verity.beacon' => 'local']);
            $c = $this->verity()->publish(['ref' => 'VTY-LOCAL1', 'title' => 'Made locally', 'max_tickets' => 20, 'closes_at' => now()->addDay()], [['name' => 'P']]);
            $this->verity()->addEntries($c, 'owner:a', 5);
            $c = $this->verity()->draw($this->verity()->close($c, 'Closing early to make a local draw'));
            $winner = Winner::query()->where('competition_id', $c->id)->firstOrFail();
            $this->verity()->redraw($winner, 'The winner did not respond in time.', 'operator:a', 'operator:b');

            return $c;
        });
        $this->relays();
        $this->artisan('verity:check')->assertFailed();
        $p = $this->lastCheck();
        $this->assertContains('local_draws', explode(', ', $p['failing']));
        $this->assertSame('production', $p['env']);
        $this->artisan('verity:check --json')->expectsOutputToContain('VTY-LOCAL1, VTY-LOCAL1 redraw 1')->assertFailed();
        $this->assertSame('local-demo', $c->beacon_source);
    }
}
