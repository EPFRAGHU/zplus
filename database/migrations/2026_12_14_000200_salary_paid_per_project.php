<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary paid project-wise or work order-wise (owner, 14 Dec 2026): a salary payment is a batch for the projects it
 * covers (one project, a work order, or all projects chosen on the Bank Letter page), so a project whose attendance is
 * approved later is paid and locked in a later batch. New table salary_payment_projects (one row per project and month)
 * and a scope label on salary_payments. The one-batch-per-company-and-month rule (a unique index, no data) is removed so
 * a month can have several batches; existing batches get their projects filled in from the locked attendance. No data
 * is deleted or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_payment_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->timestamps();
            $table->unique(['project_id', 'month']);
        });

        Schema::table('salary_payments', function (Blueprint $table) {
            $table->string('scope', 300)->nullable();
            $table->index('agency_id', 'salary_payments_agency_idx');   // keeps an index for the agency foreign key
        });
        Schema::table('salary_payments', function (Blueprint $table) {
            $table->dropUnique(['agency_id', 'month']);
        });

        // Batches marked while it was company-wide (v2.106.0): every project whose attendance of that month is locked.
        foreach (DB::table('salary_payments')->where('status', 'paid')->get() as $p) {
            $month = substr((string) $p->month, 0, 10);
            $projects = DB::table('attendance_sheets')->join('projects', 'projects.id', '=', 'attendance_sheets.project_id')
                ->join('gem_contracts', 'gem_contracts.id', '=', 'projects.gem_contract_id')
                ->where('gem_contracts.agency_id', $p->agency_id)->where('attendance_sheets.status', 'locked')
                ->whereDate('attendance_sheets.month', $month)->pluck('attendance_sheets.project_id')->unique();
            foreach ($projects as $projectId) {
                DB::table('salary_payment_projects')->insertOrIgnore(['salary_payment_id' => $p->id, 'agency_id' => $p->agency_id,
                    'project_id' => $projectId, 'month' => $month, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('salary_payments')->where('id', $p->id)->update(['scope' => 'All projects of the company']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_payment_projects');
        Schema::table('salary_payments', function (Blueprint $table) {
            $table->dropColumn('scope');
        });
    }
};
