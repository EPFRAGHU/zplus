<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Z Plus pay rules per work order (owner, 9 Dec 2026: ASI, CPWD, CRPF, OCC, TBPM …), monthly bonus / allowance per post
 * (OCC) and each employee's monthly extras: extra hours (CPWD BBSR) and a recovery entered by the owner, kept by the agency.
 * New tables only; nothing existing is changed. A work order without a rule is paid exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wage_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gem_contract_id')->constrained()->cascadeOnDelete();
            $table->boolean('day_cap')->default(true);                 // pay at most days in month − 4 (26 in a 30-day month, 27 in a 31-day month)
            $table->string('epf_base', 10)->default('wages');           // wages | per_day | fixed
            $table->decimal('epf_per_day', 10, 2)->nullable();          // CRPF: ₹500 a day
            $table->decimal('extra_hour_rate', 10, 2)->nullable();      // CPWD BBSR: ₹114.75 an hour
            $table->unsignedSmallInteger('extra_hours_max')->nullable();// … at most 50 hours a month
            $table->decimal('bonus_per_day', 10, 2)->nullable();        // CRPF: ₹57.72 a day
            $table->decimal('epf_fixed', 10, 2)->nullable();            // CPWD: EPF on ₹15,000 for 26 days, pro rata
            $table->string('extra_hour_mode', 8)->default('fixed');     // fixed ₹ an hour | double (day rate ÷ 4 = twice the hourly rate; ASI)
            $table->boolean('pay_paise')->default(true);                // pay to the paisa, as in the owner's wage sheets (false = whole rupees)
            $table->boolean('tds')->default(false);                     // TDS 2% from the salary (owner: off for these work orders)
            // The bill (owner, 9 Dec 2026): one bill = the tax invoice, no sub-bills. See App\Services\Billing\DirectBill.
            $table->decimal('bill_sc_percent', 6, 3)->default(3.85);    // service charge %
            $table->string('bill_sc_base', 10)->default('subtotal');    // wages | statutory (wages + EPF + ESI) | subtotal (everything before it)
            $table->boolean('bill_sc_incl_gst')->default(true);         // the % includes GST: ÷ 1.18
            $table->decimal('bill_cpoh_percent', 6, 3)->nullable();     // CPWD BBSR: CPOH 7.5% on the sub-total
            $table->string('bill_epf', 8)->default('split');            // split (12 + EDLI 0.5 + admin 0.5) | p12 | p13 | none
            $table->string('bill_esi', 8)->default('percent');          // percent (3.25% of wages) | fixed | none
            $table->decimal('bill_esi_fixed', 10, 2)->nullable();       // CPWD Berhampur: ₹1,200 a month
            $table->boolean('bill_extras_after_sc')->default(false);    // OCC: bonus and allowance added after the service charge
            $table->boolean('bill_calendar_days')->default(false);      // TBPM: billed for every day of the month, sanctioned posts
            $table->unsignedTinyInteger('bill_period_start')->nullable(); // CRPF: period from the 28th of last month to the 27th
            $table->string('bill_ref', 60)->nullable();                 // reference, e.g. ZP/OCC/{n}
            $table->string('note', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('gem_contract_id');
        });

        Schema::create('wage_rule_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->decimal('bonus_monthly', 10, 2)->nullable();        // OCC: ₹1,131 a month for 26 days, pro rata
            $table->decimal('allowance_monthly', 10, 2)->nullable();    // OCC: ₹1,000 a month for 26 days, pro rata
            $table->timestamps();
            $table->unique('post_id');
        });

        Schema::create('wage_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_sheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('extra_hours', 6, 2)->default(0);
            $table->unsignedInteger('recovery')->default(0);            // paise, taken from the salary, kept by the agency
            $table->string('recovery_reason', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['attendance_sheet_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wage_extras');
        Schema::dropIfExists('wage_rule_posts');
        Schema::dropIfExists('wage_rules');
    }
};
