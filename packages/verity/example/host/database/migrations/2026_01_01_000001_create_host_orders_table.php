<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The host's own order table (the example's stand-in for a real shop): the engine never reads it.
 * The only link is the host_ref the host passes to Verity::addEntries() ("order:{id}").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('host_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('competition_ref', 64);
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('total_pence');
            $t->string('status', 16)->default('pending'); // pending | paid | fulfilled
            $t->string('entry_group', 32)->nullable();    // the engine's group reference, kept for the receipt
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('host_orders');
    }
};
