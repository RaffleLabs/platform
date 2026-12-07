<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moving customers across from another platform (App\Customers\ImportCustomers). Imported customers may not
 * have a date of birth on file: they're asked for it before their first entry (Customer::entryBlock).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->date('date_of_birth')->nullable()->change();
            $t->string('imported_from', 30)->nullable();
            $t->timestamp('imported_at')->nullable();
        });
        Schema::create('customer_imports', function (Blueprint $t) {
            $t->id();
            $t->string('source', 30); // rafflex | compengine | woocommerce | other
            $t->string('file_path');
            $t->string('file_name');
            $t->json('mapping')->nullable();
            $t->string('status', 20)->default('uploaded'); // uploaded | importing | done | failed
            $t->boolean('send_invites')->default(false);
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('created_count')->default(0);
            $t->unsignedInteger('skipped_count')->default(0);
            $t->unsignedInteger('credit_pence')->default(0);
            $t->json('problems')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_imports');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['imported_from', 'imported_at']));
    }
};
