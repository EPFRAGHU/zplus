<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The date the month's bills go to the client, one per agency and month (owner, 3 Dec 2026): printed on every sub-bill,
 * covering letter, tax invoice, forwarding letter and the consolidated statement of that month. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_dates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $t->date('month');
            $t->date('date');
            $t->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['agency_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_dates');
    }
};
