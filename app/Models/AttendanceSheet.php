<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['project_id', 'month', 'holidays', 'status', 'certificate_path'])]
// status: draft → submitted (by the PI, PDF made) → locked (approved by the agency)
class AttendanceSheet extends Model
{
    use LogsActivity, ScopedToAgency;

    protected static function booted(): void
    {
        // A waiting approval of this month is closed with it (month reset), never left without its record.
        static::deleting(function (self $m): void {
            Approval::withdrawFor('attendance_sheet_id', $m->id, 'Attendance month deleted (reset)');
        });
    }

    /**
     * Always store the month as "Y-m-d" (first of the month). A plain date cast saves
     * "Y-m-d 00:00:00", which on SQLite no longer matches lookups by "Y-m-d".
     */
    protected function month(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : CarbonImmutable::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : CarbonImmutable::parse($value)->startOfMonth()->toDateString(),
        );
    }

    protected function casts(): array
    {
        return ['locked_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AttendanceEntry::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AttendanceChange::class)->orderBy('id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    /** @return int[] */
    public function holidayDays(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->holidays))));
    }
}
