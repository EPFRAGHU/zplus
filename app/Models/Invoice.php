<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use App\Support\AmountInWords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['agency_id', 'invoice_no', 'gem_contract_id', 'project_id', 'attendance_sheet_id', 'month', 'invoice_date', 'billing_type',
    'service_charge_percent', 'service_charge_includes_gst', 'service_charge_on_wages', 'gst_percent', 'wages', 'epf', 'esic', 'subtotal', 'service_charge', 'taxable',
    'cgst', 'sgst', 'igst', 'total', 'rounded_total', 'status', 'created_by', 'epf_ceiling',
    'direct', 'ref_no', 'period_from', 'period_to', 'bill_rows'])]
class Invoice extends Model
{
    use LogsActivity, ScopedToAgency;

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

    public const STATUSES = ['draft' => 'Draft', 'approved' => 'Approved', 'submitted' => 'Submitted', 'paid' => 'Paid'];

    protected static function booted(): void
    {
        // Signed copies go with the bill (the rows cascade in the database; their files are removed here).
        // Listeners return nothing: a "deleting" listener that returns a value stops the ones after it.
        static::deleting(function (self $m): void {
            SignedDocument::query()->withoutGlobalScopes()->where('invoice_id', $m->id)->get()->each->delete();
        });
        static::deleting(function (self $m): void {
            Approval::withdrawFor('invoice_id', $m->id, "Sub-bill {$m->invoice_no} deleted");   // never left on the Approvals page without its bill
        });
    }

    protected function casts(): array
    {
        $money = ['service_charge_includes_gst' => 'boolean', 'service_charge_on_wages' => 'boolean', 'number_set_by_hand' => 'boolean'] + array_fill_keys(['wages', 'epf', 'esic', 'subtotal', 'service_charge', 'taxable', 'cgst', 'sgst', 'igst', 'total', 'rounded_total'], 'decimal:2');

        return $money + ['invoice_date' => 'date', 'approved_at' => 'datetime', 'paid_on' => 'date', 'direct' => 'boolean', 'period_from' => 'date', 'period_to' => 'date', 'bill_rows' => 'array'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(GemContract::class, 'gem_contract_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(AttendanceSheet::class, 'attendance_sheet_id');
    }

    public function taxInvoice(): BelongsTo
    {
        return $this->belongsTo(TaxInvoice::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** Lines added by hand to a direct bill (owner, 9 Dec 2026). */
    public function extraLines(): HasMany
    {
        return $this->hasMany(InvoiceExtraLine::class);
    }

    public function amountInWords(): string
    {
        return AmountInWords::rupees((string) $this->rounded_total);
    }

    /** "Service charge @ 3.85% (incl. 18% GST) ÷ 1.18 = 3.26% (excluding GST)" or the older "@ 3.85% (excluding GST @ 18%)". */
    public function serviceChargeLabel(): string
    {
        $sc = (float) $this->service_charge_percent;
        $gst = (float) $this->gst_percent;
        if ($this->service_charge_includes_gst) {
            $factor = 1 + $gst / 100;

            return sprintf('Service charge @ %s%% (incl. %s%% GST) ÷ %s = %s%% (excluding GST)', $sc, $gst, rtrim(rtrim(number_format($factor, 2), '0'), '.'),
                rtrim(rtrim(number_format($sc / $factor, 2), '0'), '.'));
        }

        return sprintf('Service charge @ %s%% (excluding GST @ %s%%)', $sc, $gst);
    }
}
