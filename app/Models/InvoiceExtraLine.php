<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line added by hand to a direct bill: description, quantity × rate = amount, added before GST (owner, 9 Dec 2026). */
#[Fillable(['agency_id', 'invoice_id', 'description', 'quantity', 'rate', 'amount', 'created_by'])]
class InvoiceExtraLine extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
