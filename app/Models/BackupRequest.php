<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Take backup now" request (owner, 7 Dec 2026). requested → running (server job picked it up) → done / failed
 * (reported by backups:record), or expired when no server job picked it up in time.
 */
#[Fillable(['requested_by', 'reason', 'status', 'claimed_at', 'finished_at', 'backup_run_id', 'note'])]
class BackupRequest extends Model
{
    /** Minutes a request may wait for the server job before it is marked expired (job not set up / server off). */
    public const WAIT_MINUTES = 10;

    /** Minutes a picked-up backup may run before it is marked failed (no result reported). */
    public const RUN_MINUTES = 30;

    public const STATUSES = ['requested' => 'Waiting for the server', 'running' => 'Backup running', 'done' => 'Backed up', 'failed' => 'Failed', 'expired' => 'Not picked up'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(BackupRun::class, 'backup_run_id');
    }

    /** Mark requests that waited or ran too long, so the page never shows "running" for ever. */
    public static function tidy(): void
    {
        self::query()->where('status', 'requested')->where('created_at', '<', now()->subMinutes(self::WAIT_MINUTES))
            ->update(['status' => 'expired', 'finished_at' => now(), 'note' => 'The server did not pick it up within '.self::WAIT_MINUTES.' minutes: is the every-minute job set up (docs/guides/BACKUPS.md, section 4)?']);
        self::query()->where('status', 'running')->where('claimed_at', '<', now()->subMinutes(self::RUN_MINUTES))
            ->update(['status' => 'failed', 'finished_at' => now(), 'note' => 'No result reported within '.self::RUN_MINUTES.' minutes.']);
    }

    public static function latestOne(): ?self
    {
        self::tidy();

        return self::query()->with('requester:id,name', 'run')->latest('id')->first();
    }

    public function pending(): bool
    {
        return in_array($this->status, ['requested', 'running'], true);
    }
}
