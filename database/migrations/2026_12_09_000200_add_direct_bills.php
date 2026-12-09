<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Direct bills (owner, 9 Dec 2026): for Z Plus work orders with pay rules, one bill per month is the tax invoice itself
 * (no sub-bills grouped into a tax invoice). New nullable columns on invoices and a new table for lines added by hand;
 * existing bills are not touched (direct = false).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('direct')->default(false);
            $table->string('ref_no', 60)->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->json('bill_rows')->nullable();   // the lines of the bill as worked out (label, basis, amount)
        });

        Schema::create('invoice_extra_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('rate', 12, 2)->nullable();
            $table->decimal('amount', 14, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_extra_lines');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['direct', 'ref_no', 'period_from', 'period_to', 'bill_rows']);
        });
    }
};
