<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'designation', 'sanctioned_qty', 'shifts_per_day', 'rate', 'man_day_rate'])]
class Post extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'shifts_per_day' => 'integer', 'man_day_rate' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function activeEmployees(): HasMany
    {
        return $this->employees()->whereIn('status', ['active', 'notice']);
    }

    /** SQL for the people a post needs (sanctioned posts x shifts a day), for sums in queries. */
    public const PEOPLE_SQL = 'sanctioned_qty * shifts_per_day';

    /**
     * People this post needs: sanctioned posts x shifts a day (owner, 2 Dec 2026: a 24-hour guard point is 1 post with
     * 3 shifts = 3 guards). Posts without shifts: the sanctioned number, as before.
     */
    public function capacity(): int
    {
        return (int) $this->sanctioned_qty * max(1, (int) ($this->shifts_per_day ?? 1));
    }

    public function hasShifts(): bool
    {
        return (int) ($this->shifts_per_day ?? 1) > 1;
    }

    /** Man-days sanctioned in a month: posts x shifts x days in the month. */
    public function manDays(int $daysInMonth): int
    {
        return $this->capacity() * $daysInMonth;
    }

    /** "1" or, for a shift post, "1 × 3 shifts". */
    public function sanctionedLabel(): string
    {
        return $this->hasShifts() ? $this->sanctioned_qty.' × '.$this->shifts_per_day.' shifts' : (string) $this->sanctioned_qty;
    }

    public function label(): string
    {
        return $this->project->name.' · '.$this->designation.' · ₹'.number_format((float) $this->rate).($this->man_day_rate ? ' per man-day' : '');
    }
}
