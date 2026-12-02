<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free postal entries the operator has received and entered into a draw (prize draw code 2.4; Verity's
 * addPostalEntry). One row per envelope. Someone with an account on the site is entered under their account,
 * so their limit per person and "my tickets" work; anyone else under "postal:{id}".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name', 60);
            $table->string('last_name', 60);
            $table->string('email')->nullable();
            $table->string('postcode', 12);
            $table->date('received_on');
            $table->string('owner_ref', 40)->nullable();
            $table->string('entry_reference')->nullable();
            $table->unsignedInteger('ticket_number')->nullable();
            $table->unsignedBigInteger('user_id')->nullable(); // who entered it (central users table)
            $table->timestamps();
            $table->index(['competition_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('postal_entries');
    }
};
