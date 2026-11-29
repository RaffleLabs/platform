<?php

namespace RaffleLabs\Verity\Tests\Feature;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Casts\SealedSeed;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Support\IntegrityGuards;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Tests\TestCase;

/** The database guards refuse result-altering writes; with the guards dropped, the checks still catch them. */
class IntegrityTest extends TestCase
{
    private function closed(): Competition
    {
        $c = $this->verity()->publish(['title' => 'Guarded', 'max_tickets' => 50, 'closes_at' => now()->addDay()],
            [['name' => 'P']], [['name' => 'I', 'quantity' => 3]]);
        $this->verity()->addEntries($c, 'owner:a', 10);
        $this->verity()->addEntries($c, 'owner:b', 10, ['label' => 'L-1']);

        return $this->verity()->close($c, 'Closing early in the integrity test');
    }

    /** @return array<string, \Closure(Competition): mixed> */
    public static function attacks(): array
    {
        return [
            'edit an audit event' => fn () => DB::table('verity_audit_events')->where('seq', 1)->update(['type' => 'x']),
            'delete an audit event' => fn () => DB::table('verity_audit_events')->where('seq', 1)->delete(),
            'add an entry after close' => fn ($c) => DB::table('verity_entries')->insert(['competition_id' => $c->id, 'entry_group_id' => DB::table('verity_entry_groups')->value('id'), 'number' => 49, 'source' => 'paid']),
            'delete an entry after close' => fn ($c) => DB::table('verity_entries')->where('competition_id', $c->id)->limit(1)->delete(),
            'move an entry to another group' => fn ($c) => DB::table('verity_entries')->where('competition_id', $c->id)->update(['entry_group_id' => DB::table('verity_entry_groups')->max('id')]),
            'renumber an entry' => fn ($c) => DB::table('verity_entries')->where('competition_id', $c->id)->limit(1)->update(['number' => 50]),
            'change an owner after close' => fn () => DB::table('verity_entry_groups')->update(['owner_ref' => 'owner:mallory']),
            'change the entries hash' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['entries_hash' => str_repeat('0', 64)]),
            'change the committed randomness' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['beacon_randomness' => str_repeat('c', 64)]),
            'reopen it' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'live']),
            'change the commitment' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['commitment' => str_repeat('a', 64)]),
            'change the spec' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['spec' => 'VERITY-1']),
            'move an instant win' => fn ($c) => DB::table('verity_instant_tickets')->where('competition_id', $c->id)->limit(1)->update(['ticket_number' => 1]),
            'change the price once sold' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['ticket_price_pence' => 1]),
            'move the closing time' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['closes_at' => now()->addYear()]),
            'void it with entries' => fn ($c) => DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'void']),
        ];
    }

    public function test_every_guard_refuses_its_attack(): void
    {
        $c = $this->closed();
        foreach (self::attacks() as $name => $attack) {
            try {
                DB::transaction(fn () => $attack($c));
                $this->fail("Not refused: {$name}");
            } catch (QueryException $e) {
                $this->assertStringContainsString(IntegrityGuards::MESSAGE, $e->getMessage(), $name);
            }
        }
        $this->assertSame([], IntegrityGuards::missing());
    }

    public function test_guard_messages_are_safe_sql_string_bodies(): void
    {
        // install() puts each message into the trigger as it is, so a quote must be doubled (can''t).
        foreach (['sqlite', 'mysql'] as $driver) {
            foreach (IntegrityGuards::rules($driver) as $name => $rule) {
                $this->assertMatchesRegularExpression("/^(?:[^']|'')+$/", $rule[3], "{$driver} {$name}");
            }
        }
        // And the database reads it back with one quote.
        $c = $this->closed();
        try {
            DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'live']);
            $this->fail('not refused');
        } catch (QueryException $e) {
            $this->assertStringContainsString("Integrity guard: a closed or drawn competition can't be changed or re-run.", $e->getMessage());
        }
    }

    public function test_winners_can_not_be_moved_or_deleted_and_a_drawn_competition_not_redrawn(): void
    {
        $c = $this->verity()->draw($this->closed());
        foreach ([
            fn () => DB::table('verity_winners')->update(['owner_ref' => 'owner:mallory']),
            fn () => DB::table('verity_winners')->delete(),
            fn () => DB::table('verity_competitions')->where('id', $c->id)->update(['revealed_seed' => str_repeat('1', 64)]),
            fn () => DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'closed']),
        ] as $i => $attack) {
            try {
                $attack();
                $this->fail("attack {$i} not refused");
            } catch (QueryException $e) {
                $this->assertStringContainsString(IntegrityGuards::MESSAGE, $e->getMessage());
            }
        }
    }

    public function test_with_the_guards_dropped_tampering_is_still_caught(): void
    {
        $c = $this->closed();
        IntegrityGuards::drop();
        // A hand-made "close" with a different entry list, and an owner swapped.
        DB::table('verity_entries')->where('competition_id', $c->id)->limit(1)->delete();
        DB::table('verity_entry_groups')->limit(1)->update(['owner_ref' => 'owner:mallory']);
        $failing = array_column(array_filter(Invariants::run(), fn ($r) => ! $r['ok']), 'name');
        $this->assertContains('entry_counts', $failing);
        $this->assertContains('audit_chain', $failing);

        // An audit event rewritten: the chain breaks there.
        DB::table('verity_audit_events')->where('seq', 2)->update(['payload' => json_encode(['competition' => 'forged'])]);
        $r = AuditLog::verifyChain();
        $this->assertFalse($r['valid']);
        $this->assertSame(2, $r['broken_at']);
        $this->artisan('verity:verify-chain')->assertFailed();
    }

    public function test_a_close_written_by_hand_is_refused_by_the_draw(): void
    {
        $c = $this->verity()->publish(['title' => 'Forged close', 'max_tickets' => 50, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 5);
        DB::table('verity_competitions')->where('id', $c->id)->update(['status' => 'closed', 'entries_hash' => str_repeat('a', 64), 'entries_count' => 5,
            'beacon_source' => 'local-demo', 'beacon_randomness' => str_repeat('b', 64), 'closed_at' => now()]);
        $this->expectExceptionObject(new VerityException('Refusing to draw: its close isn\'t on the audit chain.'));
        $this->verity()->draw($c);
    }

    public function test_seeds_are_sealed_with_the_seed_key_not_the_app_key(): void
    {
        $c = $this->verity()->publish(['title' => 'Sealed', 'max_tickets' => 5, 'closes_at' => now()->addDay()]);
        $raw = (string) DB::table('verity_competitions')->where('id', $c->id)->value('server_seed');
        $this->assertStringNotContainsString($c->server_seed, $raw);
        $this->assertTrue(SealedSeed::sealedWithCurrentKey($raw));
        $this->expectException(DecryptException::class);
        app('encrypter')->decryptString($raw);
    }
}
