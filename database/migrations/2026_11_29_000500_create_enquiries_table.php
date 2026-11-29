<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Forms on rafflelabs.co.uk: contact, demo, payment gateway, licensing, funding.
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // contact | demo | payments | licensing | funding
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('company')->nullable();
            $table->string('website')->nullable();
            $table->string('volume')->nullable(); // average monthly processing volume
            $table->text('message')->nullable();
            $table->string('page')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiries');
    }
};
