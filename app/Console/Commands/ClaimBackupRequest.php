<?php

namespace App\Console\Commands;

use App\Models\BackupRequest;
use Illuminate\Console\Command;

/**
 * Called every minute by the server job (docs/guides/BACKUPS.md, section 4). Exit 0 = a "Take backup now" request was
 * waiting and is now marked running, so the job runs the backup script; exit 1 = nothing to do.
 */
class ClaimBackupRequest extends Command
{
    protected $signature = 'backups:claim';

    protected $description = 'Pick up a waiting "Take backup now" request (used by the server job)';

    public function handle(): int
    {
        BackupRequest::tidy();
        $claimed = BackupRequest::query()->where('status', 'requested')->oldest('id')->first();
        if (! $claimed) {
            return self::FAILURE;
        }
        // Only one at a time: later waiting requests ride along with this backup.
        BackupRequest::query()->where('status', 'requested')->update(['status' => 'running', 'claimed_at' => now()]);
        $this->info("Backup request #{$claimed->id} picked up.");

        return self::SUCCESS;
    }
}
