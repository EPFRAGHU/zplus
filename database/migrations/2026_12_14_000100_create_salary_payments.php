<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salary paid (owner, 14 Dec 2026): once a company's salary for a month is paid into the employees' bank accounts it is
 * marked here with the date and the payment instrument (SBI / NEFT references); the month is then locked for changes
 * (attendance, sub-bills, tax invoices) except payments received, and the wage slips (Form VIII-C) can be issued.
 * New table only; nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('status', 12)->default('paid');           // paid | reopened
            $table->date('paid_on');
            $table->string('mode', 12)->default('neft');              // neft | rtgs | cheque | dcr | mixed
            $table->string('sbi_reference', 80)->nullable();          // SBI list: DCR / cheque / transfer reference
            $table->string('neft_reference', 80)->nullable();         // other banks: NEFT batch / UTR
            $table->string('remarks', 500)->nullable();
            $table->unsignedInteger('employees')->default(0);
            $table->unsignedBigInteger('total_paise')->default(0);
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_payments');
    }
};
