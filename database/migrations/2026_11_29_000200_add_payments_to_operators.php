<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $table) {
            // test: the built-in test checkout (no money moves) · cashflows: live card payments
            $table->string('payment_provider')->default('test')->after('theme');
            $table->text('payment_settings')->nullable()->after('payment_provider'); // encrypted JSON (API keys)
        });
    }

    public function down(): void
    {
        Schema::table('operators', fn (Blueprint $table) => $table->dropColumn(['payment_provider', 'payment_settings']));
    }
};
