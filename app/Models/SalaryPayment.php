<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Salary of one month marked paid into the bank for some projects of a company (owner, 14 Dec 2026): locks those projects' month and opens their wage slips. */
#[Fillable(['agency_id', 'month', 'status', 'paid_on', 'mode', 'sbi_reference', 'neft_reference', 'remarks', 'employees', 'total_paise',
    'proof_path', 'proof_name', 'marked_by', 'reopened_by', 'reopened_at', 'reopen_reason', 'scope'])]
class SalaryPayment extends Model
{
    use LogsActivity, ScopedToAgency;

    public const MODES = ['neft' => 'NEFT', 'rtgs' => 'RTGS', 'dcr' => 'SBI DCR (bulk transfer)', 'cheque' => 'Cheque', 'mixed' => 'SBI DCR + NEFT'];

    protected function casts(): array
    {
        return ['month' => 'date', 'paid_on' => 'date', 'reopened_at' => 'datetime', 'employees' => 'integer', 'total_paise' => 'integer'];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function projects(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalaryPaymentProject::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** "Paid on 05.12.2026 by SBI DCR + NEFT (SBI ref …, NEFT ref …)" for the wage slip and the pages. */
    public function instrument(): string
    {
        $refs = array_filter([$this->sbi_reference ? 'SBI ref '.$this->sbi_reference : null, $this->neft_reference ? 'NEFT ref '.$this->neft_reference : null]);

        return 'Paid on '.$this->paid_on->format('d.m.Y').' by '.(self::MODES[$this->mode] ?? $this->mode).($refs ? ' ('.implode(', ', $refs).')' : '');
    }
}
