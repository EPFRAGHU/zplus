<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee on leave (owner, 20 Dec 2026): from a date to a date, until the rejoining date. The days on leave are not
 * shown in attendance (code LV, not paid); from the rejoining date the attendance shows again.
 */
#[Fillable(['agency_id', 'employee_id', 'from_date', 'to_date', 'rejoin_date', 'reason', 'created_by'])]
class EmployeeLeave extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'rejoin_date' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Last day of the leave: the day before rejoining, else the "to" date, else open (null). */
    public function lastDay(): ?CarbonInterface
    {
        return $this->rejoin_date ? $this->rejoin_date->copy()->subDay() : $this->to_date;
    }

    public function covers(CarbonInterface $day): bool
    {
        $last = $this->lastDay();

        return $day->gte($this->from_date->copy()->startOfDay()) && ($last === null || $day->lte($last->copy()->endOfDay()));
    }

    public function label(): string
    {
        $last = $this->lastDay();

        return 'On leave from '.$this->from_date->format('d.m.Y').($last ? ' to '.$last->format('d.m.Y') : '')
            .($this->rejoin_date ? ' · rejoined '.$this->rejoin_date->format('d.m.Y') : ($last ? '' : ' (not rejoined yet)'));
    }
}
