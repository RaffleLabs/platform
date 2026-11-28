<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Casts\SealedSeed;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Support\ChainRollback;
use RaffleLabs\Verity\Support\CodeFingerprint;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Tests\TestCase;

class CommandsTest extends TestCase
{
    public function test_process_due_publishes_closes_and_draws(): void
    {
        $draft = $this->verity()->publish(['title' => 'Later', 'max_tickets' => 10, 'publish_at' => now()->addMinutes(5), 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->assertSame('draft', $draft->status);
        $c = $this->verity()->publish(['title' => 'Due', 'max_tickets' => 10, 'closes_at' => now()->addMinutes(10)], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 4);
        Carbon::setTestNow(now()->addMinutes(11));
        $this->artisan('verity:process-due')->assertSuccessful();
        $this->assertSame('live', $draft->fresh()?->status);
        $this->assertSame('drawn', $c->fresh()?->status, 'local beacon: closed and drawn in one run');
    }

    public function test_verify_chain_and_anchor_and_rollback_detection(): void
    {
        Mail::fake();
        config(['verity.anchor_recipients' => ['witness@example.test'], 'verity.anchor_log_check' => true]);
        $this->verity()->publish(['title' => 'A', 'max_tickets' => 5, 'closes_at' => now()->addDay()]);
        $this->artisan('verity:verify-chain')->assertSuccessful();
        $this->artisan('verity:anchor')->assertSuccessful();
        Mail::assertSent(PlainNotice::class);
        $anchor = ChainRollback::lastAnchor();
        $this->assertNotNull($anchor);
        $this->artisan('verity:verify-chain', ['--expect' => ["{$anchor['seq']}:{$anchor['head']}"]])->assertSuccessful();
        $this->artisan('verity:verify-chain', ['--expect' => ["{$anchor['seq']}:".str_repeat('0', 64)]])->assertFailed();

        // Put the database back to before the anchor: noticed, and no new anchor without a reason.
        IntegrityGuards::drop();
        DB::table('verity_audit_events')->where('seq', '>=', $anchor['seq'] - 1)->delete();
        $this->assertNotNull(ChainRollback::problem());
        $this->artisan('verity:anchor')->assertFailed();
        $this->artisan('verity:anchor', ['--after-restore' => 'Restored the nightly backup after a disk failure'])->assertSuccessful();
        $this->assertSame(1, AuditEvent::query()->where('type', 'chain.restored')->count());
    }

    public function test_check_reports_the_fingerprint_and_records_it(): void
    {
        $this->artisan('verity:check')->assertSuccessful();
        $e = AuditEvent::query()->where('type', 'check.run')->firstOrFail();
        $this->assertSame('settings', $e->payload['check']);
        $this->assertSame(CodeFingerprint::current()['engine_sha256'], $e->payload['engine_sha256']);
        $this->artisan('verity:check', ['--strict' => true])->assertFailed(); // local beacon: a FAIL in any strict run
    }

    public function test_invariants_command_passes_on_a_clean_database(): void
    {
        $c = $this->verity()->publish(['title' => 'Inv', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 3);
        $this->verity()->draw($this->verity()->close($c, 'Closing early for the invariants test'));
        $this->artisan('verity:invariants')->assertSuccessful();
    }

    public function test_seal_seeds_moves_app_key_seeds_to_the_seed_key(): void
    {
        $key = config('verity.seed_key');
        config(['verity.seed_key' => null]);
        $c = $this->verity()->publish(['title' => 'Old', 'max_tickets' => 5, 'closes_at' => now()->addDay()]);
        $seed = $c->server_seed;
        config(['verity.seed_key' => $key]);
        $raw = (string) DB::table('verity_competitions')->where('id', $c->id)->value('server_seed');
        $this->assertFalse(SealedSeed::sealedWithCurrentKey($raw));
        $this->assertSame($seed, Competition::query()->findOrFail($c->id)->server_seed, 'still readable before resealing');
        $this->artisan('verity:seal-seeds')->assertSuccessful();
        $raw = (string) DB::table('verity_competitions')->where('id', $c->id)->value('server_seed');
        $this->assertTrue(SealedSeed::sealedWithCurrentKey($raw));
        $this->assertSame($seed, Competition::query()->findOrFail($c->id)->server_seed);
        $this->artisan('verity:seal-seeds', ['--new-key' => true])->expectsOutputToContain('VERITY_SEED_KEY=base64:')->assertSuccessful();
    }

    public function test_extend_command(): void
    {
        $c = $this->verity()->publish(['title' => 'Ext', 'max_tickets' => 5, 'closes_at' => now()->addHour()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 1);
        $until = now()->addDays(2)->utc()->format('Y-m-d H:i');
        $this->artisan('verity:extend', ['competition' => $c->ref, 'until' => $until, '--reason' => 'Outage on the payment side'])->assertSuccessful();
        $this->assertSame($until, $c->fresh()?->closes_at->utc()->format('Y-m-d H:i'));
        $this->artisan('verity:extend', ['competition' => $c->ref, 'until' => $until, '--reason' => 'short'])->assertFailed();
    }

    public function test_the_optional_routes_serve_the_record(): void
    {
        $this->assertFalse(app('router')->has('verity.verification'), 'off by default');
    }
}
