<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Player protection from the DCMS Voluntary Code of Good Practice for Prize Draw Operators:
 * permanent account closure (1.5), operator restrictions after signs of harm (1.7) and a record of
 * every check and conversation about a customer's wellbeing (1.6, 1.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('excluded_until');
            $table->timestamp('restricted_at')->nullable()->after('closed_at');
            $table->string('restriction_reason', 300)->nullable()->after('restricted_at');
        });

        Schema::create('customer_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            // The platform user (central database) who wrote it; null for notes the system adds.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('kind', 20)->default('note');
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notes');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['closed_at', 'restricted_at', 'restriction_reason']);
        });
    }
};
