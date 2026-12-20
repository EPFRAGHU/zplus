<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'designation', 'sanctioned_qty', 'shifts_per_day', 'rate', 'man_day_rate', 'max_duties', 'place', 'bill_note', 'ot_rate'])]
class Post extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'shifts_per_day' => 'integer', 'man_day_rate' => 'boolean', 'max_duties' => 'integer', 'ot_rate' => 'decimal:2'];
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
        // Staff on the post now: Active / On notice, leaving out someone whose last working day has passed (they stay
        // Active until that month is locked, but no longer fill the post; owner, 3 Dec 2026).
        return $this->employees()->whereIn('status', ['active', 'notice'])
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhere('exit_date', '>=', now()->toDateString()));
    }

    /** SQL for the people a post needs (sanctioned posts x shifts a day), for sums in queries. */
    /** Staff who can be replaced from the "Replace" pop-up: Active / On notice and not already replaced (an entered last day is fine). */
    public function replaceable(): HasMany
    {
        return $this->employees()->whereIn('status', ['active', 'notice'])->whereDoesntHave('replacedBy')->orderBy('name');
    }

    /** New staff on this post still waiting for the owner's first approval (shown as "waiting for approval"). */
    public function waitingStaff(): HasMany
    {
        return $this->employees()->whereNotIn('status', ['active', 'notice'])->whereNull('exit_date')
            ->whereIn('id', Approval::query()->select('employee_id')->where('type', 'new_employee')->where('status', 'pending'))->orderBy('name');
    }

    /** The data the "Fill vacancy" button gives the pop-up; $filled = staff on the post now, $waiting = new staff waiting for approval. */
    public function fillData(int $filled, int $waiting): string
    {
        $this->loadMissing('project.contract.agency');
        $k = $this->project->contract;

        return json_encode(['action' => route('posts.fill', $this), 'post' => $this->id,
            'title' => $this->designation.' · '.$this->project->code.' · '.$k->contract_no.' · '.$k->agency->name,
            'counts' => 'Sanctioned '.$this->sanctionedLabel().' · on the post '.$filled.($waiting ? ' · waiting for approval '.$waiting : '').' · '.max(0, $this->capacity() - $filled - $waiting).' vacant',
            'rate' => inr($this->rate).($this->man_day_rate ? ' / man-day' : ' / month')], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** The data the "Replace" button gives the pop-up. */
    public function replaceData(): string
    {
        $this->loadMissing('project', 'replaceable');

        return json_encode(['action' => route('posts.replace', $this), 'post' => $this->id,
            'title' => $this->designation.' · '.$this->project->code, 'rate' => inr($this->rate).($this->man_day_rate ? '/man-day' : ''),
            'staff' => $this->replaceable->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'code' => $e->emp_code])->values()], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
    }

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

    /**
     * Most duties a day in attendance: the post's own setting, or, while it is still 1, the one its designation suggests
     * (owner, 21 Dec 2026: 2 / 3 duties must show without setting every post first).
     */
    public function maxDuties(): int
    {
        $own = (int) ($this->max_duties ?? 1);

        return $own > 1 ? $own : self::suggestedDuties((string) $this->designation);
    }

    /** Overtime ₹ an hour on a sub-bill work order: the post's own rate, else the work order's (owner, 21 Dec 2026). */
    public function otRate(): ?string
    {
        $rate = $this->ot_rate ?? $this->project?->contract?->ot_rate;

        return $rate !== null && (float) $rate > 0 ? (string) $rate : null;
    }

    /** Overtime hours may be entered for the post (owner, 21 Dec 2026): security guard, sweeper / housekeeping, labourer. */
    public function allowsOvertime(): bool
    {
        return preg_match('/guard|security|sweeper|house\s*-?\s*keep|safai|cleaner|scavenger|labou?r|unskilled/i', (string) $this->designation) === 1;
    }

    /** Most duties a day suggested from the designation (Z Plus, owner 20 Dec 2026): DEO / MTS 2; guard, housekeeping, sweeper, labour, unskilled 3. */
    public static function suggestedDuties(string $designation): int
    {
        return match (true) {
            preg_match('/\b(deo|mts)\b|data\s*entry|multi[\s-]*task/i', $designation) === 1 => 2,
            preg_match('/guard|security|house\s*-?\s*keep|sweeper|safai|cleaner|labou?r|unskilled/i', $designation) === 1 => 3,
            default => 1,
        };
    }
}
