<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service charge on wages only, not on EPF / ESIC (owner, 2 Dec 2026, as on the agencies' own bills). Stored per sub-bill:
 * additive only; existing bills keep false (their stored figures) until they are worked out again, paid bills never.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->boolean('service_charge_on_wages')->default(false)->after('service_charge_includes_gst'));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('service_charge_on_wages'));
    }
};
