<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An operator's competitions as shown on their site. The binding terms of a published competition (price,
 * tickets, closing time, prizes) are held by Verity in verity_competitions; this is the listing around them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->string('verity_ref')->nullable()->unique(); // set once published
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->longText('description')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('image_path')->nullable();
            $table->json('gallery')->nullable();
            $table->unsignedInteger('ticket_price_pence')->default(0);
            $table->unsignedInteger('max_tickets')->default(0);
            $table->unsignedInteger('max_per_person')->nullable();
            $table->timestamp('opens_at')->nullable(); // a later launch; null = as soon as it is published
            $table->timestamp('closes_at')->nullable();
            $table->string('draw_mode')->default('auto'); // auto | live
            $table->string('ticket_allocation')->default('random'); // random | sequential | chosen
            $table->unsignedInteger('cash_alternative_pence')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable(); // hidden from the site; published ones are never deleted
            $table->timestamps();
            $table->index(['archived_at', 'closes_at']);
        });

        Schema::create('competition_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('kind'); // end | instant
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('value_pence')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->string('image_path')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('verity_key')->nullable(); // the instant prize's key in Verity (p1, p2 …)
            $table->timestamps();
            $table->index(['competition_id', 'kind', 'position']);
        });

        Schema::create('winners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('verity_winner_id')->unique();
            $table->string('kind'); // end | instant
            $table->unsignedInteger('position')->nullable();
            $table->unsignedInteger('ticket_number');
            $table->string('owner_ref');
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('prize_name');
            $table->unsignedInteger('prize_value_pence')->default(0);
            $table->string('display_name')->nullable(); // what the site shows, e.g. "Sam T., Bristol"
            $table->string('claim_status')->default('unclaimed'); // unclaimed | claimed | paid | forfeited
            $table->text('notes')->nullable();
            $table->timestamp('won_at');
            $table->timestamps();
            $table->index(['competition_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('winners');
        Schema::dropIfExists('competition_prizes');
        Schema::dropIfExists('competitions');
        Schema::dropIfExists('categories');
    }
};
