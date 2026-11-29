<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $table) {
            // Refer a friend: site credit for the referrer when a friend's first order completes (0 = off).
            $table->unsignedInteger('referral_reward_pence')->default(0)->after('payment_settings');
        });
    }

    public function down(): void
    {
        Schema::table('operators', fn (Blueprint $table) => $table->dropColumn('referral_reward_pence'));
    }
};
