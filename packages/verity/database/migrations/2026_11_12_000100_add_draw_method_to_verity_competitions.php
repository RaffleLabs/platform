<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Support\IntegrityGuards;

/**
 * Draw methods (spec §16): "verity" (the engine draws on a drand round, as before) or "external" (Verity
 * seals and fingerprints the entry list; the host draws on a livestream with its own RNG and records the
 * winning ticket). Additive: every existing competition is "verity". Fixed once published (a guard).
 * An external draw names the random number tool it will use (name + https link) at publish; it can be
 * changed until the close, which seals it with the entry fingerprint (guard verity_comp_tool_sealed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verity_competitions', function (Blueprint $t) {
            $t->string('draw_method', 16)->default('verity')->after('spec');
            $t->string('external_tool_name', 80)->nullable()->after('draw_method');
            $t->string('external_tool_url', 300)->nullable()->after('external_tool_name');
        });
        IntegrityGuards::install(); // adds verity_comp_method_fixed and verity_comp_tool_sealed
    }

    public function down(): void
    {
        IntegrityGuards::drop();
        Schema::table('verity_competitions', function (Blueprint $t) {
            $t->dropColumn(['draw_method', 'external_tool_name', 'external_tool_url']);
        });
        IntegrityGuards::install();
    }
};
