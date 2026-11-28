<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $table) {
            $table->string('legal_name')->nullable()->after('name'); // shown in the footer and terms
            $table->text('postal_address')->nullable()->after('company_number'); // for free postal entries
            $table->string('support_phone')->nullable()->after('contact_email');
        });

        Schema::table('operator_domains', function (Blueprint $table) {
            $table->timestamp('last_checked_at')->nullable();
            $table->string('check_error')->nullable();
        });

        // What each operator owes RaffleLabs per order (the plan's per-order fee), for monthly billing.
        Schema::create('platform_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $table->string('order_reference');
            $table->unsignedInteger('order_total_pence');
            $table->unsignedInteger('fee_pence');
            $table->timestamp('charged_at');
            $table->timestamps();
            $table->unique(['operator_id', 'order_reference']);
            $table->index(['operator_id', 'charged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_fees');
        Schema::table('operator_domains', fn (Blueprint $table) => $table->dropColumn(['last_checked_at', 'check_error']));
        Schema::table('operators', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'postal_address', 'support_phone']));
    }
};
