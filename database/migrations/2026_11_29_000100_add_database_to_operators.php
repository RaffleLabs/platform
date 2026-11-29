<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $table) {
            // When the operator's own database was created and migrated (App\Tenancy\OperatorDatabase).
            $table->timestamp('database_provisioned_at')->nullable()->after('went_live_at');
        });
    }

    public function down(): void
    {
        Schema::table('operators', fn (Blueprint $table) => $table->dropColumn('database_provisioned_at'));
    }
};
