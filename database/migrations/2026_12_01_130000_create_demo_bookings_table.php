<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live demos booked on rafflelabs.co.uk/book-a-demo/. Times are UTC. `slot` holds the start time while a booking
 * stands and is cleared when it's cancelled, so the unique index stops two people booking the same time.
 * Availability, questions and meeting details live in platform_settings (key demo_booking).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_bookings', function (Blueprint $t) {
            $t->id();
            $t->string('first_name', 60);
            $t->string('last_name', 60)->nullable();
            $t->string('email');
            $t->string('phone', 30)->nullable();
            $t->string('company', 120)->nullable();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->string('slot', 25)->nullable()->unique();
            $t->json('answers')->nullable();
            $t->string('status', 12)->default('confirmed'); // confirmed | cancelled
            $t->string('token', 64)->unique();
            $t->dateTime('cancelled_at')->nullable();
            $t->string('cancelled_by', 12)->nullable(); // customer | admin
            $t->text('notes')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_bookings');
    }
};
