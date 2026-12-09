<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use App\Support\Activity\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Monthly bonus / allowance of a post for 26 days, paid and billed pro rata (OCC; owner, 9 Dec 2026). */
#[Fillable(['agency_id', 'post_id', 'bonus_monthly', 'allowance_monthly'])]
class WageRulePost extends Model
{
    use LogsActivity, ScopedToAgency;

    public const BASE_DAYS = 26;

    protected function casts(): array
    {
        return ['bonus_monthly' => 'decimal:2', 'allowance_monthly' => 'decimal:2'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
