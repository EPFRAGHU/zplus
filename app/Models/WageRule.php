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
    'bill_esi_fixed', 'bill_extras_after_sc', 'bill_calendar_days', 'bill_period_start', 'bill_ref', 'bill_sc_on_epf', 'bill_sc_on_esi', 'bill_sc_on_bonus', 'bill_layout', 'bill_intro', 'bill_sign_note'])]
class WageRule extends Model
{
    use LogsActivity, ScopedToAgency;

    /** How the bill paper is laid out (owner, 20 Dec 2026). Figures are the same in every layout. */
    public const LAYOUTS = [
        'standard' => 'Standard tax invoice',
        'asi' => 'ASI sheet (HSN, Sub-Divn, service charge in two lines)',
        'tbpm' => 'TBPM letter-head "BILL" (description paragraph, rate per day and per month)',
        'hostel' => 'Place-wise rows (Khurda hostels: hostel name above the post)',
    ];

    protected function casts(): array
    {
        return ['day_cap' => 'boolean', 'epf_per_day' => 'decimal:2', 'extra_hour_rate' => 'decimal:2', 'extra_hours_max' => 'integer', 'bonus_per_day' => 'decimal:2',
            'epf_fixed' => 'decimal:2', 'pay_paise' => 'boolean', 'tds' => 'boolean', 'bill_sc_percent' => 'decimal:3', 'bill_sc_incl_gst' => 'boolean',
            'bill_cpoh_percent' => 'decimal:3', 'bill_esi_fixed' => 'decimal:2', 'bill_extras_after_sc' => 'boolean', 'bill_calendar_days' => 'boolean', 'bill_period_start' => 'integer',
            'bill_sc_on_epf' => 'boolean', 'bill_sc_on_esi' => 'boolean', 'bill_sc_on_bonus' => 'boolean'];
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

    /**
     * Service charge base from the switches (owner, 20 Dec 2026): wages always, EPF / ESI / bonus and allowance each on
     * or off. Stored as the named bases where they match, so older rules and presets read the same.
     */
    public static function scBaseFromSwitches(bool $epf, bool $esi, bool $bonus): string
    {
        return match (true) {
            ! $epf && ! $esi && ! $bonus => 'wages',
            $epf && $esi && ! $bonus => 'statutory',
            $epf && $esi && $bonus => 'subtotal',
            default => 'custom',
        };
    }

    /** The switches as they read for this rule: [epf, esi, bonus]. */
    public function scSwitches(): array
    {
        return match ($this->bill_sc_base) {
            'wages' => [false, false, false],
            'statutory' => [true, true, false],
            'custom' => [(bool) $this->bill_sc_on_epf, (bool) $this->bill_sc_on_esi, (bool) $this->bill_sc_on_bonus],
            default => [true, true, true],
        };
    }
}
