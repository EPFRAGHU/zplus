<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EPF wage ceiling each sub-bill was worked out with (owner, 2 Dec 2026: Rs 25,000 from 17.09.2026). Additive only:
 * existing bills keep null, read as Rs 15,000, so their figures and their tax invoices never change unless recalculated.
 * Stored exactly (e.g. "59000/3" for September 2026, split by days).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->string('epf_ceiling', 32)->nullable()->after('esic'));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('epf_ceiling'));
    }
};
