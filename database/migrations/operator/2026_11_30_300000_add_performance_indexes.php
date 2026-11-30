<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for queries that run on every storefront page (recent sales, the live activity feed, today's instant
 * wins) and on the operator dashboard (new customers, prizes won this month).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', fn (Blueprint $t) => $t->index(['status', 'created_at']));
        Schema::table('winners', function (Blueprint $t) {
            $t->index(['kind', 'won_at']);
            $t->index('won_at');
        });
        Schema::table('customers', fn (Blueprint $t) => $t->index('created_at'));
    }

    public function down(): void
    {
        Schema::table('order_lines', fn (Blueprint $t) => $t->dropIndex(['status', 'created_at']));
        Schema::table('winners', function (Blueprint $t) {
            $t->dropIndex(['kind', 'won_at']);
            $t->dropIndex(['won_at']);
        });
        Schema::table('customers', fn (Blueprint $t) => $t->dropIndex(['created_at']));
    }
};
