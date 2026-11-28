<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Platform staff (Liam, Steve). Operators' own team members are linked through operator_user.
            $table->string('platform_role')->nullable()->after('password');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            // Money is always stored in pence. Null means "not set yet" and is shown as "Price coming soon".
            $table->unsignedInteger('monthly_price_pence')->nullable();
            $table->unsignedInteger('per_order_fee_pence')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('setup_price_pence')->nullable();   // null = quoted ("Let's talk")
            $table->unsignedInteger('was_price_pence')->nullable();
            $table->unsignedInteger('hosting_monthly_pence')->nullable();
            $table->unsignedInteger('per_order_fee_pence')->default(0);
            $table->json('includes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_pence')->nullable();
            $table->string('billing')->default('one_off'); // one_off | monthly
            $table->boolean('price_is_from')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('operators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique(); // free web address: {slug}.{root domain}
            $table->string('status')->default('onboarding'); // onboarding | live | paused | suspended
            $table->string('billing_model')->default('monthly'); // monthly | done_for_you
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company_number')->nullable();
            $table->string('contact_email')->nullable();
            $table->json('theme')->nullable();
            $table->timestamp('went_live_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('operator_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $table->string('host')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('operator_user', function (Blueprint $table) {
            $table->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('staff'); // owner | admin | staff
            $table->timestamps();
            $table->primary(['operator_id', 'user_id']);
        });

        Schema::create('addon_operator', function (Blueprint $table) {
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('price_pence_at_purchase')->nullable();
            $table->timestamps();
            $table->primary(['addon_id', 'operator_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->nullableMorphs('subject');
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('addon_operator');
        Schema::dropIfExists('operator_user');
        Schema::dropIfExists('operator_domains');
        Schema::dropIfExists('operators');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('plans');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('platform_role'));
    }
};
