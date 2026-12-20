<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Overtime on sub-bill work orders (owner, 21 Dec 2026; Z Plus, e.g. BJB College): ₹ an hour on the work order, or on a
 * post (the post's wins); paid and billed with the wages (EPF, ESIC and service charge on it too). Each sub-bill line
 * keeps the hours and rate it was made with. Additive, null = no overtime: every existing bill stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gem_contracts', fn (Blueprint $t) => $t->decimal('ot_rate', 10, 2)->nullable());
        Schema::table('posts', fn (Blueprint $t) => $t->decimal('ot_rate', 10, 2)->nullable());
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->decimal('ot_hours', 8, 2)->nullable();
            $t->decimal('ot_rate', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn(['ot_hours', 'ot_rate']));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('ot_rate'));
        Schema::table('gem_contracts', fn (Blueprint $t) => $t->dropColumn('ot_rate'));
    }
};
