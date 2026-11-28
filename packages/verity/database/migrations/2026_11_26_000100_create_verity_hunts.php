<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * Hunts (spec §18, VERITY-HUNT-1): a board of numbers 1 … N with a prize behind each, fixed by a hunt seed of its own,
 * committed to before any ticket is issued. Each symbol instant win picks one number (a pick reveals only that prize);
 * the seed and the whole map are revealed once the hunt is finished. Additive: nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verity_hunts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->unique()->constrained('verity_competitions');
            $t->string('symbol_key', 40);                 // the instant prize whose wins are the symbols
            $t->string('symbol_name', 120);
            $t->unsignedInteger('size');                  // N: the board's numbers, = the symbol prize's quantity
            $t->json('prizes');                           // [{name, value_pence, meta?}] in list order, prize 1 … N
            $t->char('prizes_hash', 64);
            $t->text('hunt_seed');                        // sealed with VERITY_SEED_KEY, revealed when the hunt is finished
            $t->char('commitment', 64);                   // SHA-256 of the seed (hex)
            $t->string('created_by', 120)->nullable();
            $t->timestamp('committed_at');
            $t->char('revealed_seed', 64)->nullable();    // written once
            $t->timestamp('revealed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('verity_hunt_picks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hunt_id')->constrained('verity_hunts');
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedInteger('number');                // the board number the player picked
            $t->unsignedInteger('ticket_number');         // the symbol-winning ticket that earned the pick
            $t->foreignId('entry_id')->constrained('verity_entries');
            $t->unsignedInteger('prize');                 // 1 … N, from the map
            $t->string('claim_ref', 120)->nullable();     // the host's reference for the claim
            $t->string('picked_by', 120)->nullable();
            $t->timestamp('picked_at');
            $t->timestamps();
            $t->unique(['hunt_id', 'number']);
            $t->unique(['hunt_id', 'ticket_number']);
        });
        IntegrityGuards::install();
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        Schema::dropIfExists('verity_hunt_picks');
        Schema::dropIfExists('verity_hunts');
        IntegrityGuards::install();
    }
};
