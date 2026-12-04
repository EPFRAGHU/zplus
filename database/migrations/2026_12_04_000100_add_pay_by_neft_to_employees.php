<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Pay by NEFT" (owner, 4 Dec 2026): an account whose IFSC starts with SBIN but is with another bank (e.g. a Grameen
 * bank sponsored by SBI) goes in the NEFT file, not the SBI list. Additive only, default false = as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->boolean('pay_by_neft')->default(false)->after('ifsc'));
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('pay_by_neft'));
    }
};
