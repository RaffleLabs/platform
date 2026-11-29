<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * Prize Choice for end draws (spec §21, VERITY-CHOICE-1): a competition flag, fixed once published, and each
 * entry group's ranking of the prizes, fixed when written. Boosted instant wins (spec §22, VERITY-BOOST-1): one
 * row per boost, written once. Additive: existing competitions have no choice and no boosts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verity_competitions', function (Blueprint $t) {
            $t->boolean('prize_choice')->default(false)->after('draw_method');
        });
        Schema::table('verity_entry_groups', function (Blueprint $t) {
            $t->json('ranking')->nullable()->after('total_pence');
        });
        Schema::create('verity_instant_boosts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained('verity_competitions');
            $t->unsignedInteger('number');                     // 1, 2 … within the competition
            $t->json('prize_keys');
            $t->unsignedInteger('multiplier_bp')->nullable();   // 20000 = 2×
            $t->unsignedInteger('add_pence')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('reason', 200);
            $t->string('created_by', 191);
            $t->timestamp('created_at')->nullable();
            $t->unique(['competition_id', 'number']);
        });
        IntegrityGuards::install();
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        Schema::dropIfExists('verity_instant_boosts');
        Schema::table('verity_entry_groups', function (Blueprint $t) {
            $t->dropColumn('ranking');
        });
        Schema::table('verity_competitions', function (Blueprint $t) {
            $t->dropColumn('prize_choice');
        });
        IntegrityGuards::install();
    }
};
