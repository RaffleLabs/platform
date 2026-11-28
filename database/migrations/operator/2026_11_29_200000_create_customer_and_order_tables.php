<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The operator's customers, their orders and their site credit (wallet). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('phone')->nullable();
            $table->date('date_of_birth');
            $table->boolean('marketing_opt_in')->default(false);
            $table->integer('credit_pence')->default(0); // wallet balance; the ledger below is the record
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->integer('amount_pence'); // + credit in, - spent
            $table->string('reason'); // instant_win | order | refund | adjustment
            $table->string('reference')->nullable(); // order reference, winner id …
            $table->integer('balance_after_pence');
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->string('status')->default('pending'); // pending | paid | fulfilled | failed | cancelled
            $table->unsignedInteger('subtotal_pence');
            $table->unsignedInteger('credit_applied_pence')->default(0);
            $table->unsignedInteger('total_pence'); // charged to the card
            $table->string('gateway')->nullable(); // test | cashflows | credit
            $table->string('gateway_reference')->nullable()->index();
            $table->string('gateway_payment_reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competition_id')->constrained();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_pence');
            $table->unsignedInteger('total_pence');
            $table->json('numbers')->nullable(); // chosen ticket numbers, when the competition lets entrants pick
            $table->string('status')->default('pending'); // pending | entered | refused
            $table->string('entry_reference')->nullable(); // Verity's entry group reference
            $table->string('owner_tag')->nullable(); // shown on the receipt to find the entries in the public list
            $table->string('refused_reason')->nullable();
            $table->timestamps();
        });

        Schema::table('competition_prizes', function (Blueprint $table) {
            // item: goods or a holiday · cash: paid out by the operator · credit: added to the winner's wallet at once
            $table->string('prize_type')->default('item')->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('competition_prizes', fn (Blueprint $table) => $table->dropColumn('prize_type'));
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('customers');
    }
};
