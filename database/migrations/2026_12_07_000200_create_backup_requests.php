<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Take backup now" (owner, 7 Dec 2026): the developer asks for a backup from the app; a job on the server checks every
 * minute (php artisan backups:claim), runs the same backup script and reports back. Additive only: a new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason', 200)->nullable();
            $t->string('status', 12)->default('requested');   // requested | running | done | failed | expired
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->foreignId('backup_run_id')->nullable()->constrained('backup_runs')->nullOnDelete();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_requests');
    }
};
