<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which instant-win game a competition's tickets are revealed with (null: the site's default from Design). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->string('instant_game', 20)->nullable()->after('is_featured');
            $table->string('instant_game_skin', 20)->nullable()->after('instant_game');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn(['instant_game', 'instant_game_skin']);
        });
    }
};
