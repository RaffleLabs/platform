<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What we know about card number prefixes (the first 6 to 8 digits identify the issuer and whether a card is
 * credit or debit). Filled by App\Payments\Cards\BinLookup from its data source, or imported with cards:import-bins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_bins', function (Blueprint $t) {
            $t->string('bin', 8)->primary();
            $t->string('funding', 12)->nullable(); // credit | debit | prepaid | charge | null (unknown)
            $t->string('scheme', 30)->nullable();
            $t->string('issuer', 120)->nullable();
            $t->string('country', 2)->nullable();
            $t->string('source', 30);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_bins');
    }
};
