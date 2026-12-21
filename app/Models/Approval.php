<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One "Send for approval" of attendance, a sub-bill, a tax invoice or a month's salary payout (maker–checker). */
#[Fillable(['agency_id', 'type', 'attendance_sheet_id', 'invoice_id', 'tax_invoice_id', 'employee_id', 'post_id', 'changes', 'month', 'label', 'fingerprint', 'details',
    'status', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'reason'])]
class Approval extends Model
{
    use ScopedToAgency;

    public const TYPES = ['attendance' => 'Attendance', 'sub_bill' => 'Sub-bill', 'tax_invoice' => 'Tax invoice', 'payout' => 'Salary payout & bank letter',
        'new_employee' => 'New employee', 'employee_change' => 'Staff / pay change', 'post_rate' => 'Post rate change', 'pay_rule' => 'Pay rules change'];

    public const STAFF_TYPES = ['new_employee', 'employee_change', 'post_rate', 'pay_rule'];

    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'returned' => 'Returned', 'superseded' => 'Sent again', 'withdrawn' => 'Withdrawn (record deleted)',
        'pulled_back' => 'Pulled back by the maker'];

    protected function casts(): array
    {
        return ['details' => 'array', 'changes' => 'encrypted:array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected function month(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn ($v) => $v === null ? null : \Carbon\CarbonImmutable::parse($v)->startOfDay(),
            set: fn ($v) => $v === null ? null : \Carbon\CarbonImmutable::parse($v)->startOfMonth()->toDateString(),
        );
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(AttendanceSheet::class, 'attendance_sheet_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function taxInvoice(): BelongsTo
    {
        return $this->belongsTo(TaxInvoice::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * The label is a 255-character column; a long project title (e.g. a full research title) is shortened with "…"
     * so sending for approval never fails (owner, 2 Dec 2026: "Data too long for column 'label'").
     */
    protected function label(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn ($v) => $v === null ? null : self::fit((string) $v));
    }

    public static function fit(string $text, int $max = 255): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    /**
     * Closes approvals still waiting for a record that is being deleted (month reset, bill deleted), so none is left on
     * the Approvals page without its record (owner, 2 Dec 2026: "The record no longer exists" on approve/return).
     */
    public static function withdrawFor(string $column, int $id, string $reason): void
    {
        self::query()->withoutGlobalScopes()->where($column, $id)->where('status', 'pending')
            ->update(['status' => 'withdrawn', 'decided_by' => auth()->id(), 'decided_at' => now(), 'reason' => $reason]);
    }

    /** True when the record this approval is about has been deleted (approvals sent before v2.62.1 could be left so). */
    public function recordMissing(): bool
    {
        return match ($this->type) {
            'attendance' => ! $this->attendance_sheet_id || ! AttendanceSheet::query()->withoutGlobalScopes()->whereKey($this->attendance_sheet_id)->exists(),
            'sub_bill' => ! $this->invoice_id || ! Invoice::query()->withoutGlobalScopes()->whereKey($this->invoice_id)->exists(),
            'tax_invoice' => ! $this->tax_invoice_id || ! TaxInvoice::query()->withoutGlobalScopes()->whereKey($this->tax_invoice_id)->exists(),
            'new_employee', 'employee_change' => ! $this->employee_id,
            'post_rate' => ! $this->post_id,
            'pay_rule' => ! GemContract::query()->withoutGlobalScopes()->whereKey($this->details['gem_contract_id'] ?? 0)->exists(),
            default => false,
        };
    }

    /**
     * Items returned to this maker and not sent again since for the same record: the "Returned to you" list and the
     * red number next to Approvals for makers (owner, 2 Dec 2026: the number also counted returns already sent again).
     */
    public static function openReturnsFor(User $user, int $limit = 30): \Illuminate\Support\Collection
    {
        return self::query()->where('status', 'returned')->whereIn('type', \App\Services\Approvals\Approvals::activeTypes())->where('submitted_by', $user->id)->latest('decided_at')->limit($limit)->get()
            ->filter(fn (self $a) => ! self::query()->where('type', $a->type)->where('id', '>', $a->id)->where(self::sameRecord($a))->exists())->values();
    }

    /** Approvals about the same record as $a (the same month, bill, employee or post). */
    public static function sameRecord(self $a): \Closure
    {
        return fn ($q) => match (true) {
            (bool) $a->attendance_sheet_id => $q->where('attendance_sheet_id', $a->attendance_sheet_id),
            (bool) $a->invoice_id => $q->where('invoice_id', $a->invoice_id),
            (bool) $a->tax_invoice_id => $q->where('tax_invoice_id', $a->tax_invoice_id),
            (bool) $a->employee_id => $q->where('employee_id', $a->employee_id),
            (bool) $a->post_id => $q->where('post_id', $a->post_id),
            default => $q->where('agency_id', $a->agency_id)->where('month', $a->month->toDateString()),
        };
    }

    /** Where to look at the thing being approved. */
    public function url(): ?string
    {
        return match ($this->type) {
            'attendance' => $this->attendance_sheet_id ? route('attendance.show', $this->attendance_sheet_id) : null,
            'sub_bill' => $this->invoice_id ? route('invoices.show', $this->invoice_id) : null,
            'tax_invoice' => $this->tax_invoice_id ? route('tax-invoices.show', $this->tax_invoice_id) : null,
            'payout' => route('bank-letters.index', ['agency' => $this->agency_id, 'month' => $this->month->format('Y-m')]),
            'new_employee', 'employee_change' => $this->employee_id ? route('employees.show', $this->employee_id) : null,
            'post_rate' => $this->post_id && $this->post ? route('contracts.show', $this->post->project->gem_contract_id) : null,
            'pay_rule' => isset($this->details['gem_contract_id']) ? route('contracts.pay-rule', $this->details['gem_contract_id']) : null,
            default => null,
        };
    }

    /**
     * Client, work order, project and Project In-charge the approval is about, for the Approvals page filters
     * (owner, 21 Dec 2026). Agency-wide ones (salary payout) have none.
     *
     * @return array{client: ?int, contract: ?int, project: ?int, pi: ?int}
     */
    public function about(): array
    {
        $project = $this->sheet?->project ?? $this->invoice?->project ?? $this->post?->project ?? $this->employee?->post?->project;
        $contractId = $project?->gem_contract_id ?? $this->taxInvoice?->gem_contract_id ?? ($this->details['gem_contract_id'] ?? null);
        $clientId = $this->taxInvoice?->client_id
            ?? ($contractId ? GemContract::query()->whereKey($contractId)->value('client_id') : null);

        return ['client' => $clientId ? (int) $clientId : null, 'contract' => $contractId ? (int) $contractId : null,
            'project' => $project?->id, 'pi' => $project?->project_incharge_id ? (int) $project->project_incharge_id : null];
    }
}
