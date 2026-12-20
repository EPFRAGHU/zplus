<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_sheet_id', 'employee_id', 'codes', 'paid_days', 'ot_hours'])]
class AttendanceEntry extends Model
{
    protected function casts(): array
    {
        return ['codes' => 'array', 'paid_days' => 'decimal:1', 'ot_hours' => 'array'];
    }

    /** Overtime hours of the month: the sum of the day boxes (owner, 21 Dec 2026). */
    public function otTotal(): float
    {
        return (float) array_sum(array_map('floatval', (array) ($this->ot_hours ?? [])));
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
