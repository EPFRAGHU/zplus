<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use App\Support\Activity\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's extras for one attendance month: extra hours (paid and billed) and a recovery (owner only; taken from the
 * salary and kept by the agency, the bill is not changed). Amount in paise. Owner, 9 Dec 2026.
 */
#[Fillable(['agency_id', 'attendance_sheet_id', 'employee_id', 'extra_hours', 'recovery', 'recovery_reason', 'updated_by'])]
class WageExtra extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['extra_hours' => 'decimal:2', 'recovery' => 'integer'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(AttendanceSheet::class, 'attendance_sheet_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
