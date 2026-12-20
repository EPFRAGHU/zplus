<?php

namespace App\Services\Billing;

use App\Models\AttendanceSheet;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WageRule;
use App\Models\WageRulePost;
use App\Services\Payroll\ZplusPay;
use App\Support\Exact;
use App\Support\Statutory;
use Brick\Math\BigRational;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Direct bill of a Z Plus work order with pay rules (owner, 9 Dec 2026): one bill a month IS the tax invoice; there are
 * no sub-bills grouped into a tax invoice. Worked out exactly (like the owner's Excel), only the grand total rounded:
 *
 *   wages        one row per post: persons × days × rate (days as paid: at most 26 / 27 when the pay rule caps them),
 *                or every day of the month for the sanctioned posts (TBPM)
 *   extra hours  hours paid × the hourly rate (CPWD BBSR 50 × ₹114.75; ASI at double rate)
 *   EPF          12% + EDLI 0.5% + admin 0.5% (ASI, CRPF), 12% only (CPWD Berhampur), 13% (OCC, TBPM, Khurda) or none,
 *                on the same EPF wage as the pay: wages up to the ceiling, days × ₹500 (CRPF), ₹15,000 for 26 days (CPWD)
 *   ESI          3.25% of wages + extra hours, a fixed amount (CPWD Berhampur ₹1,200) or none
 *   bonus, allowance  as paid; before the service charge (CRPF) or after it (OCC)
 *   CPOH         % of the sub-total (CPWD BBSR 7.5%)
 *   service charge    % of wages, of wages + EPF + ESI, or of the whole sub-total; ÷ 1.18 when the % includes GST
 *   lines added by hand (description, quantity × rate) are added before GST
 *   GST 18% (CGST 9 + SGST 9, or IGST) on everything; the grand total is rounded to the rupee.
 */
final class DirectBill
{
    public function __construct(private readonly ZplusPay $pay) {}

    public static function ruleFor(AttendanceSheet $sheet): ?WageRule
    {
        return $sheet->project?->contract?->wageRule;
    }

    /** Makes the month's bill (draft) from the locked attendance. */
    public function generate(AttendanceSheet $sheet, WageRule $rule, User $user): Invoice
    {
        $sheet->loadMissing('project.contract.agency', 'project.contract.client');
        $contract = $sheet->project->contract;
        $month = $sheet->month;
        $bill = $this->build($sheet, $rule, collect());

        return DB::transaction(function () use ($sheet, $rule, $user, $contract, $month, $bill) {
            $serial = app(BillNumbers::class)->serial($contract, $month);
            $number = sprintf('%s/%s/%03d', $contract->agency->numberPrefix(), BillNumbers::financialYear($month), $serial);
            if (Invoice::query()->where('agency_id', $contract->agency_id)->where('invoice_no', $number)->exists()) {
                $number .= '('.$sheet->project->code.')';   // a second project of the same work order and month
            }
            [$from, $to] = self::period($rule, $month);
            $invoice = Invoice::query()->create($this->figures($rule, $contract, $bill) + [
                'agency_id' => $contract->agency_id, 'invoice_no' => $number, 'gem_contract_id' => $contract->id, 'project_id' => $sheet->project_id,
                'attendance_sheet_id' => $sheet->id, 'month' => $month->toDateString(),
                'invoice_date' => (\App\Models\SubmissionDate::for($contract->agency_id, $month) ?? now())->toDateString(),
                'status' => 'draft', 'created_by' => $user->id, 'direct' => true,
                'ref_no' => $rule->bill_ref ? str_replace('{n}', (string) $serial, $rule->bill_ref) : null,
                'period_from' => $from, 'period_to' => $to,
            ]);
            $this->writeLines($invoice, $bill);

            return $invoice;
        });
    }

    /** Works an open direct bill out again (rules, attendance, lines added by hand); number, date, period and reference stay. */
    public function refresh(Invoice $invoice): void
    {
        \App\Services\Payroll\SalaryLock::assertProjectsOpen([$invoice->project_id], $invoice->month);   // salary paid: project's month locked (owner, 14 Dec 2026)
        if ($invoice->status === 'paid') {
            throw new RuntimeException("Bill {$invoice->invoice_no} is already paid, so it cannot be changed.");
        }
        $sheet = $invoice->sheet ?? throw new RuntimeException('The attendance of this bill is missing.');
        $rule = self::ruleFor($sheet) ?? throw new RuntimeException('This work order has no pay rules any more, so its direct bill cannot be worked out.');
        $bill = $this->build($sheet, $rule, $invoice->extraLines()->orderBy('id')->get());
        DB::transaction(function () use ($invoice, $rule, $sheet, $bill) {
            $invoice->update($this->figures($rule, $sheet->project->contract, $bill));
            $invoice->lines()->delete();
            $this->writeLines($invoice, $bill);
        });
    }

    /** [from, to] of a month's bill: the calendar month, or from day N of last month to day N − 1 (CRPF: 28th to 27th). */
    public static function period(WageRule $rule, \Carbon\CarbonInterface $month): array
    {
        $m = \Carbon\CarbonImmutable::parse($month->format('Y-m-01'));
        $start = (int) $rule->bill_period_start;

        return $start >= 2
            ? [$m->subMonthNoOverflow()->day($start)->toDateString(), $m->day($start - 1)->toDateString()]
            : [$m->toDateString(), $m->endOfMonth()->toDateString()];
    }

    /**
     * The whole bill, worked out: post rows, the lines below them and the totals (money strings to 2 decimals).
     *
     * @param  Collection<int, \App\Models\InvoiceExtraLine>  $extraLines
     */
    public function build(AttendanceSheet $sheet, WageRule $rule, Collection $extraLines): array
    {
        $sheet->loadMissing('project.contract', 'project.posts', 'entries.employee.post');
        $contract = $sheet->project->contract;
        $month = $sheet->month;
        $dim = $month->daysInMonth;
        $ceiling = Statutory::epfCeiling($month);
        $pay = $this->pay->lines($sheet, $rule);
        $postRules = WageRulePost::query()->whereIn('post_id', $pay->pluck('employee.post_id')->filter()->unique())->get()->keyBy('post_id');
        $base26 = Exact::of(WageRulePost::BASE_DAYS);

        $W = $X = $epfBase = $esiBase = $bonus = $allow = Exact::zero();
        $hours = Exact::zero();
        $people = [];   // per person: wages, and the EPF / ESI wage (made employer amounts at the end)
        $posts = [];
        foreach ($pay as $l) {
            $e = $l['employee'];
            if ($e->is_reliever) {
                continue;   // reliever: shown, not billed (owner, 20 Dec 2026)
            }
            $days = Exact::of($l['paid_days']);
            $rate = Exact::of($e->rate());
            $amount = $l['daily'] ? $rate->multipliedBy($days) : Exact::mulDiv($rate, $days, $dim);
            $h = Exact::of($l['extra_hours']);
            $hourRate = $rule->extra_hour_mode === 'double'
                ? ($l['daily'] ? $rate : Exact::mulDiv($rate, '1', $dim))->dividedBy(4)
                : Exact::of((string) ($rule->extra_hour_rate ?? '0'));
            $extra = $h->multipliedBy($hourRate);
            $d26 = $days->compareTo($base26) > 0 ? $base26 : $days;
            $pr = $e->post_id ? $postRules->get($e->post_id) : null;
            $b = ($rule->bonus_per_day !== null ? Exact::of((string) $rule->bonus_per_day)->multipliedBy($days) : Exact::zero())
                ->plus($pr?->bonus_monthly !== null ? Exact::mulDiv(Exact::of((string) $pr->bonus_monthly), $d26, $base26) : Exact::zero());
            $a = $pr?->allowance_monthly !== null ? Exact::mulDiv(Exact::of((string) $pr->allowance_monthly), $d26, $base26) : Exact::zero();
            $pEpf = match (true) {
                $rule->epf_base === 'per_day' && $rule->epf_per_day !== null => Exact::of((string) $rule->epf_per_day)->multipliedBy($days),
                $rule->epf_base === 'fixed' && $rule->epf_fixed !== null => Exact::mulDiv(Exact::of((string) $rule->epf_fixed), $d26, $base26),
                default => $amount->compareTo($ceiling) > 0 ? $ceiling : $amount,
            };
            $W = $W->plus($amount);
            $X = $X->plus($extra);
            $hours = $hours->plus($h);
            $bonus = $bonus->plus($b);
            $allow = $allow->plus($a);
            if ($e->pf_applicable) {
                $epfBase = $epfBase->plus($pEpf);
            }
            if ($e->esic_applicable) {
                $esiBase = $esiBase->plus($amount)->plus($extra);
            }
            $key = ($e->post_id ?? 0).'|'.$e->rate();
            $posts[$key] ??= ['designation' => $e->post?->designation ?? 'Manpower', 'rate' => $e->rate(), 'daily' => $l['daily'], 'qty' => 0, 'days' => Exact::zero(), 'amount' => Exact::zero(),
                'place' => $e->post?->place, 'note' => $e->post?->bill_note];
            if ($days->isPositive()) {
                $posts[$key]['qty']++;
            }
            $posts[$key]['days'] = $posts[$key]['days']->plus($days);
            $posts[$key]['amount'] = $posts[$key]['amount']->plus($amount);
            $people[] = ['line' => $l, 'amount' => $amount, 'epf' => $e->pf_applicable ? $pEpf : Exact::zero(), 'esic' => $e->esic_applicable ? $amount->plus($extra) : Exact::zero()];
        }

        // TBPM: every day of the month for the sanctioned posts, whoever worked (relief staff cover the offs).
        if ($rule->bill_calendar_days) {
            $posts = [];
            $W = Exact::zero();
            foreach ($sheet->project->posts as $post) {
                $qty = $post->capacity();
                if ($qty < 1) {
                    continue;
                }
                $rate = Exact::of((string) $post->rate);
                $daily = $contract->isDaily() || $post->man_day_rate;
                $amount = $daily ? $rate->multipliedBy($qty * $dim) : $rate->multipliedBy($qty);
                $posts[] = ['designation' => $post->designation, 'rate' => (string) $post->rate, 'daily' => $daily, 'qty' => $qty, 'days' => Exact::of($qty * $dim), 'amount' => $amount,
                    'place' => $post->place, 'note' => $post->bill_note];
                $W = $W->plus($amount);
            }
            $epfBase = $esiBase = $W;
        }

        $rows = [];
        // 'code' names each line for the bill layouts (ASI sheet, TBPM letter-head; owner 20 Dec 2026); bills made earlier have none.
        $add = function (string $label, BigRational $amount, string $basis = '', string $kind = 'line', ?string $code = null, array $more = []) use (&$rows) {
            $rows[] = ['label' => $label, 'basis' => $basis, 'amount' => Exact::money($amount), 'kind' => $kind, 'code' => $code] + $more;
        };
        $rs = fn (BigRational $v) => '₹'.number_format((float) Exact::money($v), 2);
        $hourLabel = rtrim(rtrim(Exact::money($hours), '0'), '.');
        if ($X->isPositive()) {
            $add($rule->extra_hour_mode === 'double' ? "Extra hours at double rate ({$hourLabel} hours)" : "Extra hours ({$hourLabel} hours × ₹".rtrim(rtrim((string) $rule->extra_hour_rate, '0'), '.').')', $X, '', 'line', 'extra_hours');
        }
        $epfNote = match ($rule->epf_base) {
            'per_day' => 'number of working days × ₹'.rtrim(rtrim((string) $rule->epf_per_day, '0'), '.').' = '.$rs($epfBase),
            'fixed' => 'on '.$rs($epfBase).' (₹'.number_format((float) $rule->epf_fixed).' a person for 26 days)',
            default => 'on '.$rs($epfBase),
        };
        $epf = Exact::zero();
        foreach (['split' => [['EPF @ 12%', '12', 'epf'], ['EDLI @ 0.5%', '0.5', 'edli'], ['PF administrative charges @ 0.5%', '0.5', 'pf_admin']], 'p12' => [['EPF @ 12%', '12', 'epf']], 'p13' => [['EPF @ 13% (employer share)', '13', 'epf']], 'none' => []][$rule->bill_epf] ?? [] as [$label, $pct, $code]) {
            $v = Exact::mulDiv($epfBase, $pct, 100);
            $add($label, $v, $epfNote, 'line', $code, ['pct' => $pct]);
            $epf = $epf->plus($v);
        }
        $esi = match ($rule->bill_esi) {
            'percent' => Exact::mulDiv($esiBase, '3.25', 100),
            'fixed' => Exact::of((string) ($rule->bill_esi_fixed ?? '0')),
            default => null,
        };
        if ($esi !== null) {
            $add($rule->bill_esi === 'percent' ? 'ESI @ 3.25% (employer share)' : 'ESI (employer share)', $esi, $rule->bill_esi === 'percent' ? 'on '.$rs($esiBase) : 'fixed a month', 'line', 'esi', ['pct' => $rule->bill_esi === 'percent' ? '3.25' : null]);
        }
        $esi ??= Exact::zero();
        $after = (bool) $rule->bill_extras_after_sc;
        $extrasRows = function () use ($bonus, $allow, $add, $rule) {
            if ($bonus->isPositive()) {
                $add('Bonus', $bonus, $rule->bonus_per_day !== null ? 'number of working days × ₹'.rtrim(rtrim((string) $rule->bonus_per_day, '0'), '.') : 'as paid (register of bonus)', 'line', 'bonus');
            }
            if ($allow->isPositive()) {
                $add('Allowance', $allow, 'as paid (register of allowances)', 'line', 'allowance');
            }
        };
        if (! $after) {
            $extrasRows();
        }
        $wagesX = $W->plus($X);
        $pre = $wagesX->plus($epf)->plus($esi)->plus($after ? Exact::zero() : $bonus->plus($allow));
        $add('Sub-total', $pre, '', 'sum', 'subtotal');
        $cpoh = $rule->bill_cpoh_percent !== null ? Exact::mulDiv($pre, (string) $rule->bill_cpoh_percent, 100) : Exact::zero();
        if ($rule->bill_cpoh_percent !== null) {
            $add('CPOH @ '.self::pct($rule->bill_cpoh_percent).'% on sub-total', $cpoh, '', 'line', 'cpoh');
        }
        $gst = (string) ($contract->gst_percent ?? '18');
        $scBase = match ($rule->bill_sc_base) {
            'wages' => $wagesX,
            'statutory' => $wagesX->plus($epf)->plus($esi),
            // switches (owner, 20 Dec 2026): wages + each of EPF / ESI / bonus and allowance switched on
            'custom' => $wagesX->plus($rule->bill_sc_on_epf ? $epf : Exact::zero())->plus($rule->bill_sc_on_esi ? $esi : Exact::zero())
                ->plus($rule->bill_sc_on_bonus ? $bonus->plus($allow) : Exact::zero()),
            default => $pre,
        };
        $sc = $rule->bill_sc_incl_gst
            ? Exact::mulDiv($scBase, (string) $rule->bill_sc_percent, Exact::of(100)->plus(Exact::of($gst)))
            : Exact::mulDiv($scBase, (string) $rule->bill_sc_percent, 100);
        $scOn = $rule->bill_sc_base === 'custom'
            ? implode(' + ', array_filter(['wages', $rule->bill_sc_on_epf ? 'EPF' : null, $rule->bill_sc_on_esi ? 'ESI' : null, $rule->bill_sc_on_bonus ? 'bonus / allowance' : null]))
            : (['wages' => 'wages', 'statutory' => 'wages + EPF + ESI', 'subtotal' => 'sub-total'][$rule->bill_sc_base] ?? 'sub-total');
        $add('Service charge @ '.self::pct($rule->bill_sc_percent).'% on '.$scOn.($rule->bill_sc_incl_gst ? ' (including GST) ÷ '.rtrim(rtrim(number_format(1 + (float) $gst / 100, 2), '0'), '.').' = excluding GST' : ''), $sc, 'on '.$rs($scBase), 'line', 'sc',
            ['pct' => self::pct($rule->bill_sc_percent), 'on' => $scOn, 'incl_gst' => (bool) $rule->bill_sc_incl_gst, 'gross' => Exact::money(Exact::mulDiv($scBase, (string) $rule->bill_sc_percent, 100))]);
        if ($after) {
            $extrasRows();
        }
        $manual = Exact::zero();
        foreach ($extraLines as $x) {
            $v = Exact::of((string) $x->amount);
            $add($x->description, $v, $x->quantity !== null && $x->rate !== null ? rtrim(rtrim((string) $x->quantity, '0'), '.').' × ₹'.number_format((float) $x->rate, 2) : '', 'manual', 'manual');
            $manual = $manual->plus($v);
        }
        $taxable = $pre->plus($cpoh)->plus($sc)->plus($after ? $bonus->plus($allow) : Exact::zero())->plus($manual);
        $add('Total before GST', $taxable, '', 'sum', 'taxable');
        $inter = (bool) $contract->inter_state;
        $igst = $inter ? Exact::mulDiv($taxable, $gst, 100) : Exact::zero();
        $cgst = $inter ? Exact::zero() : Exact::mulDiv($taxable, $gst, 200);
        if ($inter) {
            $add('IGST @ '.self::pct($gst).'%', $igst, '', 'gst', 'igst');
        } else {
            $add('CGST @ '.self::pct((float) $gst / 2).'%', $cgst, '', 'gst', 'cgst');
            $add('SGST @ '.self::pct((float) $gst / 2).'%', $cgst, '', 'gst', 'sgst');
        }
        $total = $taxable->plus($cgst)->plus($cgst)->plus($igst);
        $epfPct = ['split' => '13', 'p12' => '12', 'p13' => '13'][$rule->bill_epf] ?? '0';
        $esiPct = $rule->bill_esi === 'percent' ? '3.25' : '0';
        $people = array_map(fn ($p) => ['line' => $p['line'], 'amount' => $p['amount'], 'epf' => Exact::mulDiv($p['epf'], $epfPct, 100), 'esic' => Exact::mulDiv($p['esic'], $esiPct, 100)], $people);

        return [
            'posts' => array_values(array_map(fn ($p) => ['designation' => $p['designation'], 'rate' => $p['rate'], 'daily' => $p['daily'], 'qty' => $p['qty'],
                'days' => rtrim(rtrim(Exact::money($p['days']), '0'), '.'), 'amount' => Exact::money($p['amount']),
                'place' => $p['place'] ?? null, 'note' => $p['note'] ?? null], $posts)),
            'rows' => $rows, 'people' => $people,
            'wages' => Exact::money($wagesX), 'epf' => Exact::money($epf), 'esic' => Exact::money($esi), 'subtotal' => Exact::money($pre),
            'service_charge' => Exact::money($sc), 'taxable' => Exact::money($taxable), 'cgst' => Exact::money($cgst), 'sgst' => Exact::money($cgst),
            'igst' => Exact::money($igst), 'total' => Exact::money($total), 'rounded_total' => Exact::rupees($total), 'gst' => $gst,
        ];
    }

    private static function pct(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }

    private function figures(WageRule $rule, $contract, array $bill): array
    {
        return [
            'billing_type' => $contract->billing_type,
            'service_charge_percent' => (string) $rule->bill_sc_percent, 'service_charge_includes_gst' => (bool) $rule->bill_sc_incl_gst,
            'service_charge_on_wages' => $rule->bill_sc_base === 'wages', 'gst_percent' => $bill['gst'],
            'wages' => $bill['wages'], 'epf' => $bill['epf'], 'esic' => $bill['esic'], 'subtotal' => $bill['subtotal'], 'service_charge' => $bill['service_charge'],
            'taxable' => $bill['taxable'], 'cgst' => $bill['cgst'], 'sgst' => $bill['sgst'], 'igst' => $bill['igst'], 'total' => $bill['total'], 'rounded_total' => $bill['rounded_total'],
            'bill_rows' => ['posts' => $bill['posts'], 'rows' => $bill['rows']],
        ];
    }

    private function writeLines(Invoice $invoice, array $bill): void
    {
        foreach ($bill['people'] as $p) {
            $l = $p['line'];
            $e = $l['employee'];
            $invoice->lines()->create([
                'employee_id' => $e->id, 'employee_name' => $e->name, 'designation' => $e->post?->designation ?? '',
                'rate' => $e->rate(), 'rate_type' => $l['daily'] ? 'daily' : 'monthly', 'days_in_month' => $l['daily'] ? null : $invoice->month->daysInMonth,
                'paid_days' => $l['paid_days'], 'amount' => Exact::money($p['amount']),
                'epf' => Exact::money($p['epf']), 'esic' => Exact::money($p['esic']),
            ]);
        }
    }
}
