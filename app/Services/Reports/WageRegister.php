<?php

namespace App\Services\Reports;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Services\Payroll\SalaryPayoutSheet;
use Carbon\CarbonImmutable;

/**
 * Register of Wages, Form X, Rule 26(1) of the Central Minimum Wages Rules 1950 (owner, 9 Dec 2026, first for the
 * Z Plus ASI work orders): one page per work order and month, one row per employee, from the locked (approved)
 * attendance. The figures are those of the salary payout sheet and bank letter (SalaryPayoutSheet), so the register,
 * the payout and the bank transfer always agree: gross in whole rupees, employee EPF 12% and ESIC 0.75% (when switched
 * on for the employee), TDS (if on) under "Other deduction", net paid. Work orders with a Z Plus pay rule add extra hours,
 * bonus, allowance and the owner's recovery (ZplusPay). Read only.
 */
final class WageRegister
{
    /** Money columns, amounts in paise. */
    public const SUMS = ['basic', 'da', 'overtime', 'bonus', 'allowance', 'gross', 'epf', 'esic', 'other', 'recovery', 'deductions', 'net'];

    public function __construct(private readonly SalaryPayoutSheet $payouts) {}

    /**
     * @return array{groups: list<array{contract: mixed, projects: list<array{project: mixed, sheet: mixed, rows: list<array>, total: array}>, total: array}>,
     *               total: array, people: int, sheets: int}
     */
    public function build(Agency $agency, CarbonImmutable $month, ?int $contractId = null, ?int $projectId = null, ?int $clientId = null, ?array $employeeIds = null): array
    {
        $sheets = AttendanceSheet::query()->where('status', 'locked')->where('month', $month->toDateString())
            ->whereHas('project.contract', fn ($q) => $q->where('agency_id', $agency->id)->when($contractId, fn ($c, $id) => $c->whereKey($id))->when($clientId, fn ($c, $id) => $c->where('client_id', $id)))
            ->when($projectId, fn ($q, $id) => $q->where('project_id', $id))
            ->with('entries.employee.post', 'project.contract.client', 'project.contract.wageRule')->get()
            ->sortBy(fn ($s) => $s->project->contract->contract_no.'|'.$s->project->code)->values();

        $groups = [];
        $total = $this->zero();
        $people = 0;
        foreach ($sheets as $sheet) {
            $contract = $sheet->project->contract;
            $rows = [];
            foreach ($this->payouts->lines($sheet) as $l) {
                $e = $l['employee'];
                if ($employeeIds !== null && ! in_array($e->id, $employeeIds, true)) {
                    continue;   // the employee filters (owner, 21 Dec 2026)
                }
                $basicPaise = (int) ($l['basic'] ?? $l['earned']);
                $rows[] = $this->hraSplit($agency, $basicPaise, (string) $l['rate']) + [
                    'employee' => $e, 'post' => $e->post?->designation, 'min_rate' => (string) ($e->post?->rate ?? $l['rate']), 'rate' => (string) $l['rate'],
                    'days' => $l['paid_days'], 'attended' => $l['attended_days'] ?? $l['paid_days'], 'ot_units' => $l['extra_hours'] ?? '0',
                    'basic' => $l['basic'] ?? $l['earned'], 'da' => 0, 'overtime' => $l['extra'] ?? 0, 'bonus' => $l['bonus'] ?? 0, 'allowance' => $l['allowance'] ?? 0,
                    'gross' => $l['earned'] + ($l['bonus'] ?? 0) + ($l['allowance'] ?? 0),
                    'epf' => $l['epf'], 'esic' => $l['esic'], 'other' => $l['tds'] + ($l['admin'] ?? 0), 'tds' => $l['tds'], 'admin' => $l['admin'] ?? 0, 'recovery' => $l['recovery'] ?? 0, 'recovery_reason' => $l['recovery_reason'] ?? null,
                    'deductions' => $l['epf'] + $l['esic'] + $l['tds'] + ($l['admin'] ?? 0) + ($l['recovery'] ?? 0), 'net' => $l['net'],
                ];
            }
            if ($rows === []) {
                continue;
            }
            $sub = $this->sum($rows);
            $groups[$contract->id] ??= ['contract' => $contract, 'projects' => [], 'total' => $this->zero()];
            $groups[$contract->id]['projects'][] = ['project' => $sheet->project, 'sheet' => $sheet, 'rows' => $rows, 'total' => $sub];
            $groups[$contract->id]['total'] = $this->add($groups[$contract->id]['total'], $sub);
            $total = $this->add($total, $sub);
            $people += count($rows);
        }

        return ['groups' => array_values($groups), 'total' => $total, 'people' => $people, 'sheets' => $sheets->count()];
    }

    /**
     * HRA inside the wage rate (owner, 15 Dec 2026): HRA is a % of basic (20% for both agencies), so Basic = wage ÷ 1.20
     * and HRA = the rest, to the paisa, so the two always add up to the same wage. Shown on the wage slip; no figure changes.
     *
     * @return array{hra_percent: float, basic_only: int, hra: int, rate_basic: string, rate_hra: string}
     */
    public function hraSplit(Agency $agency, int $basicPaise, string $rate): array
    {
        $p = (float) ($agency->hra_percent ?? 0);
        $part = fn (int $paise) => $p > 0 ? (int) round($paise * 100 / (100 + $p)) : $paise;
        $ratePaise = (int) round((float) $rate * 100);
        $rateBasic = $part($ratePaise);

        return ['hra_percent' => $p, 'basic_only' => $part($basicPaise), 'hra' => $basicPaise - $part($basicPaise),
            'rate_basic' => number_format($rateBasic / 100, 2, '.', ''), 'rate_hra' => number_format(($ratePaise - $rateBasic) / 100, 2, '.', '')];
    }

    private function zero(): array
    {
        return array_fill_keys(self::SUMS, 0) + ['count' => 0, 'days' => 0.0];
    }

    private function sum(array $rows): array
    {
        $t = $this->zero();
        foreach ($rows as $r) {
            foreach (self::SUMS as $k) {
                $t[$k] += $r[$k];
            }
            $t['days'] += (float) $r['days'];
            $t['count']++;
        }

        return $t;
    }

    private function add(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            $a[$k] = ($a[$k] ?? 0) + $v;
        }

        return $a;
    }
}
