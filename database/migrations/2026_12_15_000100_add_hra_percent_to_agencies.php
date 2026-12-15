<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRA inside the wage rate (owner, 15 Dec 2026): for Z Plus and SWACHHA the wage rate already includes HRA at 20% of
 * basic, so the wage slip shows Basic = wage ÷ 1.20 and HRA = the rest. One new column with a default; no figure changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->decimal('hra_percent', 5, 2)->default(20);
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn('hra_percent');
        });
    }
};
