<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Operators' connections to Klaviyo and Mailchimp (App\Growth\MarketingSync), stored encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', fn (Blueprint $t) => $t->text('integrations')->nullable());
    }

    public function down(): void
    {
        Schema::table('operators', fn (Blueprint $t) => $t->dropColumn('integrations'));
    }
};
