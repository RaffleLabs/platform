<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * Growing end prizes (spec §20, VERITY-PRIZE-1): an optional formula per end prize, fixed at publish like the
 * rest of the prize (guards verity_ep_locked_*). Additive: every existing prize has none and keeps its value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verity_end_prizes', function (Blueprint $t) {
            $t->json('formula')->nullable()->after('value_pence');
        });
        IntegrityGuards::install();
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        Schema::table('verity_end_prizes', function (Blueprint $t) {
            $t->dropColumn('formula');
        });
        IntegrityGuards::install();
    }
};
