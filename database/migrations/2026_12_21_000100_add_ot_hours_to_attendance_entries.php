<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Overtime hours per day under each attendance mark (owner, 21 Dec 2026; Z Plus guard / sweeper / labour). Additive, null = none. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_entries', function (Blueprint $table) {
            $table->json('ot_hours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_entries', fn (Blueprint $table) => $table->dropColumn('ot_hours'));
    }
};
