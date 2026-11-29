<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * The engine's own tables, all prefixed verity_. Nothing here refers to the host's tables: an
 * entry's owner is the host's opaque owner reference (verity_entry_groups.owner_ref), never a
 * foreign key into the host's users or orders. The database guards (IntegrityGuards) are
 * installed at the end and must be installed again by any later migration that rebuilds one of
 * these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // First: on MySQL/MariaDB with binary logging, a user without SUPER can't create the guards
        // (error 1419). Refuse now, with both fixes, instead of leaving tables behind with no guards.
        IntegrityGuards::assertInstallable();

        Schema::create('verity_competitions', function (Blueprint $t) {
            $t->id();
            $t->string('ref', 64)->unique();                 // in every hash; written once
            $t->string('slug')->unique();
            $t->string('title');
            $t->string('status', 16)->default('draft');      // draft | live | paused | closed | drawn | carried | void
            $t->string('spec', 16);                          // VERITY-1 | VERITY-2 | VERITY-3, fixed at creation
            $t->string('ticket_allocation', 16);             // random | sequential, fixed at creation
            $t->unsignedInteger('ticket_price_pence')->default(0); // the published price (terms); payment is the host's
            $t->unsignedInteger('max_tickets');
            $t->unsignedInteger('max_per_person')->nullable(); // per owner_ref, all sources included (null = no limit)
            $t->unsignedInteger('tickets_sold')->default(0); // every entry ever allocated; never goes down
            $t->unsignedInteger('winner_count')->default(0); // end-draw places (0 = instant wins only)
            $t->unsignedInteger('min_entries')->nullable();  // spec §13.3 (VERITY-3 only)
            $t->unsignedInteger('carry_days')->nullable();
            $t->foreignId('carried_into')->nullable()->constrained('verity_competitions');
            $t->timestamp('carried_at')->nullable();
            $t->timestamp('carry_done_at')->nullable();
            $t->timestamp('publish_at')->nullable();         // a draft goes live then (verity:process-due)
            $t->timestamp('opens_at')->nullable();
            $t->timestamp('closes_at');

            // Commitments and results (spec §2-§5).
            $t->text('server_seed');                         // sealed with VERITY_SEED_KEY, revealed after the draw
            $t->string('commitment', 64);
            $t->string('instant_table_hash', 64)->nullable();
            $t->string('entries_hash', 64)->nullable();
            $t->unsignedInteger('entries_count')->nullable();
            $t->string('beacon_source', 32)->nullable();     // drand-quicknet | local-demo
            $t->unsignedBigInteger('beacon_planned_round')->nullable();
            $t->unsignedBigInteger('beacon_round')->nullable();
            $t->boolean('beacon_late')->default(false);
            $t->string('beacon_randomness', 128)->nullable();
            $t->string('beacon_signature', 192)->nullable();
            $t->string('draw_seed', 64)->nullable();
            $t->string('revealed_seed', 64)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('drawn_at')->nullable();
            $t->string('public_notice', 300)->nullable();
            $t->json('meta')->nullable();                    // anything the host wants to keep with it (never hashed)
            $t->timestamps();
            $t->index(['status', 'closes_at']);
        });

        Schema::create('verity_instant_prizes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->string('key', 32);                           // p1, p2 … in the instant-table hash
            $t->string('name');
            $t->unsignedInteger('value_pence')->default(0);
            $t->unsignedInteger('quantity');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->json('meta')->nullable();
            $t->unique(['competition_id', 'key']);
        });

        Schema::create('verity_instant_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->foreignId('instant_prize_id')->constrained('verity_instant_prizes');
            $t->unsignedInteger('ticket_number');
            $t->unsignedInteger('slot');
            $t->unique(['competition_id', 'ticket_number']);
        });

        Schema::create('verity_end_prizes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedInteger('position');                 // 1 = first prize
            $t->string('name');
            $t->unsignedInteger('value_pence')->default(0);
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->unique(['competition_id', 'position']);
        });

        // One call to addEntries(): the host's order, postal entry or free entry (the spec's "order").
        Schema::create('verity_entry_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->string('reference', 32)->unique();           // ORD-XXXXXXXX: owner_tag = owner_tag(reference)
            $t->string('owner_tag', 12)->index();            // published in the entry list
            $t->string('owner_ref', 191)->index();           // the host's owner reference (opaque to the engine)
            $t->string('host_ref', 191)->nullable()->index(); // the host's order id, for idempotency
            $t->unsignedInteger('quantity');
            $t->string('source', 16);                        // paid | free | postal | bonus | carried
            $t->unsignedInteger('total_pence')->default(0);
            $t->timestamp('withdrawn_at')->nullable();       // entries taken out while open (a host refund)
            $t->timestamps();
            $t->unique(['competition_id', 'host_ref']);
        });

        Schema::create('verity_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->foreignId('entry_group_id')->constrained('verity_entry_groups');
            $t->unsignedInteger('number');
            $t->foreignId('instant_ticket_id')->nullable()->constrained('verity_instant_tickets');
            $t->string('label', 64)->nullable();             // a host-chosen ticket label (never hashed)
            $t->unsignedInteger('label_seq')->nullable();    // VERITY-3: label #1, #2 …
            $t->string('source', 16);
            $t->string('origin_ref', 64)->nullable();        // a carried entry's origin draw (spec §13.3)
            $t->foreignId('carried_from_entry_id')->nullable()->unique()->constrained('verity_entries');
            $t->timestamp('revealed_at')->nullable();
            $t->unique(['competition_id', 'number']);
            $t->unique(['competition_id', 'label', 'label_seq']);
            $t->index(['entry_group_id']);
        });

        Schema::create('verity_winners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->foreignId('entry_id')->constrained('verity_entries');
            $t->string('type', 8);                           // main | instant
            $t->unsignedInteger('position')->nullable();
            $t->string('prize_key', 32)->nullable();
            $t->string('prize_name');
            $t->unsignedInteger('prize_value_pence')->default(0);
            $t->string('owner_ref', 191)->index();
            $t->string('status', 16)->default('active');     // active | forfeited
            $t->unsignedBigInteger('redraw_id')->nullable()->index(); // an R2 replacement's redraw
            $t->timestamps();
            $t->index(['competition_id', 'type']);
        });

        Schema::create('verity_redraws', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedInteger('number');                   // n: 1, 2 … per competition
            $t->string('protocol', 4);                       // R2 (R1 only verifies old records)
            $t->string('status', 12);                        // scheduled | done
            $t->foreignId('forfeited_winner_id')->nullable()->unique()->constrained('verity_winners');
            $t->unsignedInteger('forfeited_ticket');
            $t->unsignedInteger('position');
            $t->unsignedBigInteger('forfeit_seq')->nullable();
            $t->string('forfeit_hash', 64)->nullable();
            $t->unsignedInteger('eligible_count')->nullable();
            $t->string('eligible_hash', 64)->nullable();
            $t->timestamp('scheduled_at')->nullable();
            $t->unsignedBigInteger('schedule_seq')->nullable();
            $t->string('beacon_source', 32)->nullable();
            $t->unsignedBigInteger('beacon_planned_round')->nullable();
            $t->unsignedBigInteger('beacon_round')->nullable();
            $t->boolean('beacon_late')->default(false);
            $t->unsignedBigInteger('drand_latest_round')->nullable();
            $t->unsignedInteger('ms_since_latest')->nullable();
            $t->string('beacon_randomness', 64)->nullable(); // local demo only: made at schedule, hidden until done
            $t->string('beacon_signature', 192)->nullable();
            $t->string('redraw_seed', 64)->nullable();
            $t->unsignedInteger('pick_index')->nullable();
            $t->unsignedInteger('winning_ticket')->nullable();
            $t->foreignId('winner_id')->nullable()->constrained('verity_winners');
            $t->timestamp('drawn_at')->nullable();
            $t->unsignedInteger('ran_late_seconds')->nullable();
            $t->timestamps();
            $t->unique(['competition_id', 'number']);
            $t->index(['status', 'beacon_round']);
        });

        Schema::create('verity_audit_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('seq')->unique();
            $t->foreignId('competition_id')->nullable()->constrained('verity_competitions');
            $t->string('type', 64);
            $t->json('payload');
            $t->string('occurred_at', 20);                   // ISO-8601 UTC, hashed verbatim
            $t->string('prev_hash', 64);
            $t->string('hash', 64)->unique();
            $t->index(['competition_id', 'type']);
        });

        Schema::create('verity_close_witnesses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedBigInteger('redraw_id')->nullable(); // a witness of an R2 schedule, not of a close
            $t->string('kind', 16);                          // rfc3161 | email
            $t->string('imprint', 64);
            $t->timestamp('witnessed_at')->nullable();
            $t->longText('token')->nullable();               // the TSA's TimeStampResp, base64
            $t->boolean('ok')->default(false);
            $t->string('detail', 500)->nullable();
            $t->timestamps();
            $t->index(['competition_id', 'kind']);
        });

        // One audit append at a time, queued on a fixed row (AuditLog::record).
        Schema::create('verity_locks', function (Blueprint $t) {
            $t->string('name', 40)->primary();
        });
        DB::table('verity_locks')->insert(['name' => 'audit']);

        Schema::create('verity_markers', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->string('value', 64);
        });
        $now = now()->utc()->format('Y-m-d\TH:i:s\Z');
        DB::table('verity_markers')->insert([
            ['key' => 'installed_at', 'value' => $now],
            // Every redraw this engine makes is protocol R2 (spec §5.6): a draw.redrawn without a
            // protocol after this time would be a downgrade, and verifiers fail it.
            ['key' => 'redraw_r2_since', 'value' => $now],
        ]);

        IntegrityGuards::install();
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        foreach (['verity_markers', 'verity_locks', 'verity_close_witnesses', 'verity_audit_events', 'verity_redraws', 'verity_winners',
            'verity_entries', 'verity_entry_groups', 'verity_end_prizes', 'verity_instant_tickets', 'verity_instant_prizes', 'verity_competitions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
