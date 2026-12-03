<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A leaves the post (last working day), B takes the place (joining date), entered together (owner, 3 Dec 2026). */
#[Fillable(['agency_id', 'post_id', 'old_employee_id', 'new_employee_id', 'last_working_day', 'joining_date', 'reason', 'note', 'created_by'])]
class PostReplacement extends Model
{
    use ScopedToAgency;

    public const REASONS = ['resigned' => 'Resigned', 'terminated' => 'Terminated', 'transferred' => 'Transferred', 'absconded' => 'Absconded', 'other' => 'Other'];

    protected function casts(): array
    {
        return ['last_working_day' => 'date', 'joining_date' => 'date'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function oldEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'old_employee_id');
    }

    public function newEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'new_employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst($this->reason);
    }
}
