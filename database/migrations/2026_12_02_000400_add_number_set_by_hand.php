<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks sub-bills and tax invoices whose number was changed by hand (owner, 2 Dec 2026), so recalculating never gives
 * them the app's number again. Additive only, default false.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->boolean('number_set_by_hand')->default(false)->after('invoice_no'));
        Schema::table('tax_invoices', fn (Blueprint $t) => $t->boolean('number_set_by_hand')->default(false)->after('number'));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('number_set_by_hand'));
        Schema::table('tax_invoices', fn (Blueprint $t) => $t->dropColumn('number_set_by_hand'));
    }
};
