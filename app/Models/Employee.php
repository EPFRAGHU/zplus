<?php

namespace App\Models;

use App\Support\Activity\LogsActivity;
use App\Support\Agency\ScopedToAgency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['emp_code', 'agency_id', 'client_id', 'post_id', 'name', 'father_name', 'dob', 'gender', 'mobile', 'whatsapp', 'email', 'address',
    'qualification', 'joining_date', 'exit_date', 'status', 'rate_override', 'bank_name', 'account_holder', 'pay_by_neft',
    'account_number', 'ifsc', 'upi_id', 'pan', 'aadhaar', 'uan', 'esic_ip', 'pf_applicable', 'esic_applicable', 'tds_applicable', 'pay_by_hand', 'is_reliever', 'admin_charges'])]
#[Hidden(['account_number', 'aadhaar'])]
class Employee extends Model
{
    use LogsActivity, ScopedToAgency;

    public const STATUSES = ['active' => 'Active', 'notice' => 'On notice', 'inactive' => 'Inactive'];

    public const DOCUMENT_TYPES = [
        'aadhaar' => 'Aadhaar card', 'pan' => 'PAN card', 'photo' => 'Passport photo', 'bank_proof' => 'Bank passbook / statement',
        'police_verification' => 'Police verification', 'education' => 'Education certificate',
        'appointment_signed' => 'Signed appointment letter', 'medical' => 'Medical fitness',
    ];

    /** New staff start with TDS off (owner, 22 Nov 2026); EPF and ESIC are off by default in the database. */
    protected $attributes = ['tds_applicable' => false];

    protected function casts(): array
    {
        return [
            'dob' => 'date', 'joining_date' => 'date', 'exit_date' => 'date', 'bank_verified_at' => 'datetime',
            'account_number' => 'encrypted', 'aadhaar' => 'encrypted',
            'pf_applicable' => 'boolean', 'esic_applicable' => 'boolean', 'tds_applicable' => 'boolean', 'pay_by_neft' => 'boolean', 'pay_by_hand' => 'boolean', 'is_reliever' => 'boolean', 'admin_charges' => 'decimal:2', 'rate_override' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $e) {
            if ($e->isDirty('account_number')) {
                $digits = preg_replace('/\D/', '', (string) $e->account_number);
                $e->account_last4 = $digits === '' ? null : substr($digits, -4);
                if ($e->getOriginal('account_number') !== null) {
                    $e->bank_verified_at = null;   // a changed account must be verified again
                }
            }
            if ($e->isDirty('aadhaar')) {
                $digits = preg_replace('/\D/', '', (string) $e->aadhaar);
                $e->aadhaar_last4 = $digits === '' ? null : substr($digits, -4);
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(EmployeeLeave::class)->orderByDesc('from_date');
    }

    /** The leave covering this day, if any (owner, 20 Dec 2026). */
    public function leaveOn(\Carbon\CarbonInterface $day): ?EmployeeLeave
    {
        return $this->leaves->first(fn (EmployeeLeave $l) => $l->covers($day));
    }

    /** Day numbers of the month on leave. @return int[] */
    public function leaveDaysIn(\Carbon\CarbonInterface $month): array
    {
        $days = [];
        $start = $month->copy()->startOfMonth();
        if ($this->leaves->isEmpty()) {
            return [];
        }
        for ($d = 1; $d <= $start->daysInMonth; $d++) {
            if ($this->leaveOn($start->copy()->setDay($d))) {
                $days[] = $d;
            }
        }

        return $days;
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /** Monthly (or daily) rate used for billing. */
    public function rate(): string
    {
        return (string) ($this->rate_override ?? $this->post?->rate ?? '0');
    }

    /** PAN for people who may not see bank details (Operators): last 4 characters only (security audit M5). */
    public function maskedPan(): ?string
    {
        return $this->pan ? '••••••'.substr($this->pan, -4) : null;
    }

    /** Bank details enough to pay: an account number, and an IFSC unless it is an SBI account (owner, 3 Dec 2026). */
    public function bankComplete(): bool
    {
        return (bool) $this->account_last4 && (filled($this->ifsc) || \App\Services\Payroll\BankLetter::isSbi($this));
    }

    /** How the salary is paid (owner, 21 Dec 2026): sbi | neft | hand | reliever | missing, as on the Bank Letter. */
    public function payChannel(): string
    {
        return \App\Services\Payroll\MonthPayments::channel($this);
    }

    public function payChannelLabel(): string
    {
        return ['sbi' => 'Bank · SBI', 'neft' => 'Bank · NEFT', 'hand' => 'By hand', 'reliever' => 'Reliever (not paid)', 'missing' => 'Bank details missing'][$this->payChannel()];
    }

    /** Name with "(R)" for a reliever (owner, 30 Dec 2026), so attendance shows who is relieving and is not paid / billed. */
    public function displayName(): string
    {
        return $this->name.($this->is_reliever ? ' (R)' : '');
    }

    public function maskedAccount(): ?string
    {
        return $this->account_last4 ? '••••'.$this->account_last4 : null;
    }

    /**
     * Next employee ID of an agency: SW-1001, SW-1002 … (ZP-1001 … for Z Plus), from the agency's number prefix.
     * Codes are unique across both agencies, so every employee is looked at. Without an agency: EMP-1001 … as before.
     */
    public static function nextCode(Agency|int|null $agency = null): string
    {
        $agency = is_int($agency) ? \App\Support\Agency\AgencyContext::unscoped(fn () => Agency::query()->find($agency)) : $agency;
        $prefix = ($agency?->numberPrefix() ?? 'EMP').'-';
        $codes = \App\Support\Agency\AgencyContext::unscoped(fn () => static::query()->where('emp_code', 'like', $prefix.'%')->pluck('emp_code'));
        $max = $codes->map(fn ($c) => substr($c, strlen($prefix)))->filter(fn ($n) => ctype_digit($n))->map(fn ($n) => (int) $n)->max();

        return $prefix.max(1001, ($max ?? 1000) + 1);
    }

    /** The last working day when it falls in the given month (a resignation shown in red on that month's papers). */
    /** The replacement in which this person left the post (who took their place). */
    public function replacedBy(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PostReplacement::class, 'old_employee_id');
    }

    /** The replacement in which this person joined (whose place they took). */
    public function replacementFor(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PostReplacement::class, 'new_employee_id')->latestOfMany();
    }

    public function exitIn(\Carbon\CarbonInterface $month): ?\Carbon\CarbonInterface
    {
        return $this->exit_date && $this->exit_date->between($month->copy()->startOfMonth(), $month->copy()->endOfMonth()) ? $this->exit_date : null;
    }
}
