<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * Instant-prize additions (spec §17, VERITY-ADD-1): extra instant prizes added to a live competition after
 * publish, on ticket numbers nobody holds, drawn from a drand round committed to before it was out. The
 * original table is never touched: added prizes and tickets carry addition_id, and the guards let rows in
 * only for an addition that is committed and not yet sealed, only while the competition is on sale, and
 * never on a ticket number that has been issued. Additive: existing rows have no addition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verity_instant_additions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedInteger('number');                   // 1, 2 … per competition
            $t->string('status', 16)->default('committed');  // committed → sealed | abandoned
            $t->string('reason', 300);
            $t->string('committed_by', 120)->nullable();
            $t->timestamp('committed_at');
            $t->json('prizes');                              // [{key, name, quantity, value_pence}] in slot order
            $t->unsignedInteger('max_tickets');
            $t->longText('excluded_numbers');                // issued + every winning number at the commit, ascending, comma-separated
            $t->unsignedInteger('excluded_count');
            $t->char('excluded_hash', 64);
            $t->string('beacon_source', 32);
            $t->unsignedBigInteger('beacon_round')->nullable();
            $t->unsignedBigInteger('drand_latest_round')->nullable();
            $t->char('beacon_randomness', 64)->nullable();   // written once, when sealed
            $t->string('beacon_signature', 192)->nullable();
            $t->longText('window_numbers')->nullable();      // numbers issued between the commit and the seal
            $t->unsignedInteger('window_count')->nullable();
            $t->char('window_hash', 64)->nullable();
            $t->char('table_hash', 64)->nullable();
            $t->timestamp('sealed_at')->nullable();
            $t->timestamps();
            $t->unique(['competition_id', 'number']);
        });
        Schema::table('verity_instant_prizes', function (Blueprint $t) {
            $t->foreignId('addition_id')->nullable()->constrained('verity_instant_additions');
        });
        Schema::table('verity_instant_tickets', function (Blueprint $t) {
            $t->foreignId('addition_id')->nullable()->constrained('verity_instant_additions');
        });
        IntegrityGuards::install(); // the addition guards, and the instant-table guards that let only an open addition in
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        Schema::table('verity_instant_tickets', fn (Blueprint $t) => $t->dropConstrainedForeignId('addition_id'));
        Schema::table('verity_instant_prizes', fn (Blueprint $t) => $t->dropConstrainedForeignId('addition_id'));
        Schema::dropIfExists('verity_instant_additions');
        IntegrityGuards::install();
    }
};
