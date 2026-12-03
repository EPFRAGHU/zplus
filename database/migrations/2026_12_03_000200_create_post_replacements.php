<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One person leaving a post and the person who takes their place (owner, 3 Dec 2026). New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('old_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('new_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('last_working_day');
            $table->date('joining_date');
            $table->string('reason', 30);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('old_employee_id');
            $table->index('new_employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_replacements');
    }
};
