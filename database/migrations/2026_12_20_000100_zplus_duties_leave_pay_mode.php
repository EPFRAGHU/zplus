<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 20 Dec 2026 (additive only, safe defaults; nothing existing changes):
 *  - employee_leaves: an employee on leave from / to, with the rejoining date; leave days are not shown in attendance
 *  - employees.pay_by_hand: salary paid by hand (cash), kept out of the SBI / NEFT lists and files
 *  - employees.is_reliever: reliever on a guard / housekeeping post: works the others' off days; shown, not paid or billed
 *  - posts.max_duties: most duties a day on the post (1 = as before; 2 DEO / MTS; 3 guard, housekeeping, labour)
 *  - wage_rules.bill_sc_on_*: service charge base switches, used only when bill_sc_base = 'custom' (old rules unchanged)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->date('rejoin_date')->nullable();
            $table->string('reason', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'from_date']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('pay_by_hand')->default(false);
            $table->boolean('is_reliever')->default(false);
        });
        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_duties')->default(1);
        });
        Schema::table('wage_rules', function (Blueprint $table) {
            $table->boolean('bill_sc_on_epf')->default(false);
            $table->boolean('bill_sc_on_esi')->default(false);
            $table->boolean('bill_sc_on_bonus')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('wage_rules', fn (Blueprint $table) => $table->dropColumn(['bill_sc_on_epf', 'bill_sc_on_esi', 'bill_sc_on_bonus']));
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('max_duties'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['pay_by_hand', 'is_reliever']));
        Schema::dropIfExists('employee_leaves');
    }
};
