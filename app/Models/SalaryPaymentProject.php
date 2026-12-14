<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One project of a salary payment batch (owner, 14 Dec 2026): that project's month is paid and locked. */
#[Fillable(['salary_payment_id', 'agency_id', 'project_id', 'month'])]
class SalaryPaymentProject extends Model
{
    use ScopedToAgency;

    protected function casts(): array
    {
        return ['month' => 'date'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SalaryPayment::class, 'salary_payment_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
