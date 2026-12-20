<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin charges deducted from the salary each month, per employee (owner, 21 Dec 2026). Additive, default 0 = nothing changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->decimal('admin_charges', 10, 2)->default(0));
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('admin_charges'));
    }
};
