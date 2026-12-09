<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use App\Support\Activity\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Z Plus pay rule of one work order (owner, 9 Dec 2026). Man-day working, no work no pay: pay = rate × days (at most
 * days in month − 4 when day_cap is on), plus extra hours, bonus and allowance, all pro rata. See App\Services\Payroll\ZplusPay.
 */
#[Fillable(['agency_id', 'gem_contract_id', 'day_cap', 'epf_base', 'epf_per_day', 'extra_hour_rate', 'extra_hours_max', 'bonus_per_day', 'note', 'updated_by',
    'epf_fixed', 'extra_hour_mode', 'pay_paise', 'tds', 'bill_sc_percent', 'bill_sc_base', 'bill_sc_incl_gst', 'bill_cpoh_percent', 'bill_epf', 'bill_esi',
    'bill_esi_fixed', 'bill_extras_after_sc', 'bill_calendar_days', 'bill_period_start', 'bill_ref'])]
class WageRule extends Model
{
    use LogsActivity, ScopedToAgency;

    protected function casts(): array
    {
        return ['day_cap' => 'boolean', 'epf_per_day' => 'decimal:2', 'extra_hour_rate' => 'decimal:2', 'extra_hours_max' => 'integer', 'bonus_per_day' => 'decimal:2',
            'epf_fixed' => 'decimal:2', 'pay_paise' => 'boolean', 'tds' => 'boolean', 'bill_sc_percent' => 'decimal:3', 'bill_sc_incl_gst' => 'boolean',
            'bill_cpoh_percent' => 'decimal:3', 'bill_esi_fixed' => 'decimal:2', 'bill_extras_after_sc' => 'boolean', 'bill_calendar_days' => 'boolean', 'bill_period_start' => 'integer'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(GemContract::class, 'gem_contract_id');
    }

    /** Most days paid in a month: 26 in a 30-day month, 27 in a 31-day month (24 / 25 in February). */
    public static function maxDays(\Carbon\CarbonInterface $month): int
    {
        return $month->daysInMonth - 4;
    }
}
