<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The free daily spin: one row per customer per UK day, with what it landed on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_spins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('spun_on'); // the UK date
            $table->string('label');
            $table->unsignedInteger('credit_pence')->default(0);
            $table->timestamps();
            $table->unique(['customer_id', 'spun_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_spins');
    }
};
