<?php

namespace App\Services\Reports;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Money;
use App\Support\Statutory;
use Carbon\CarbonImmutable;

/**
 * Statutory deduction reports (owner, 3 Dec 2026): for one agency and month, the staff whose EPF, ESIC or TDS was
 * deducted, grouped by work order and project, with sub-totals. Only locked (approved) months. Read only.
 *
 * The employee share is the same whole-rupee figure as on the salary payout sheet and bank letter (SalaryPayoutSheet).
 * The employer share (EPF 13% on wages up to the ceiling, ESIC 3.25% on earned, at the work order's own rates) is worked
 * out per person to the paisa; the bill works it out once on the sub-total, so the two can differ by a few paise.
 */
final class StatutoryDeductions
{
    public const KINDS = ['epf' => 'EPF', 'esic' => 'ESIC', 'tds' => 'TDS'];

    /** Money columns of each report (amounts in paise). */
    public const SUMS = ['epf' => ['earned', 'wages', 'ee', 'er', 'total'], 'esic' => ['earned', 'ee', 'er', 'total'], 'tds' => ['earned', 'ee', 'net']];

    public function __construct(private SalaryPayoutSheet $payouts) {}

    /**
     * @return array{groups: list<array{contract: mixed, total: array, projects: list<array{project: mixed, rows: list<array>, total: array}>}>,
     *               total: array, people: int, missing: int, sheets: int}
     */
    public function build(Agency $agency, CarbonImmutable $month, string $kind, ?int $contractId = null, ?int $projectId = null, ?array $employeeIds = null): array
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $sheets = AttendanceSheet::query()->where('status', 'locked')->where('month', $month->toDateString())
            ->whereHas('project.contract', fn ($q) => $q->where('agency_id', $agency->id)->when($contractId, fn ($c, $id) => $c->whereKey($id)))
            ->when($projectId, fn ($q, $id) => $q->where('project_id', $id))
            ->with('entries.employee.post', 'project.contract.client', 'project.incharge')->get()
            ->sortBy(fn ($s) => $s->project->contract->contract_no.'|'.$s->project->code)->values();
        $ceiling = Statutory::epfCeiling($month);

        $groups = [];
        $total = $this->zero($kind);
        $people = 0;
        $missing = 0;
        foreach ($sheets as $sheet) {
            $contract = $sheet->project->contract;
            $rows = [];
            foreach ($this->payouts->lines($sheet) as $l) {
                $e = $l['employee'];
                if ($employeeIds !== null && ! in_array($e->id, $employeeIds, true)) {
                    continue;   // the employee filters (owner, 21 Dec 2026)
                }
                $on = match ($kind) { 'epf' => (bool) $e->pf_applicable, 'esic' => (bool) $e->esic_applicable, 'tds' => (bool) ($e->tds_applicable ?? true) };
                if (! $on) {
                    continue;
                }
                $row = ['employee' => $e, 'post' => $e->post?->designation, 'days' => $l['paid_days'], 'earned' => $l['earned'],
                    'id' => match ($kind) { 'epf' => $e->uan, 'esic' => $e->esic_ip, 'tds' => $e->pan }];
                if ($kind === 'epf') {
                    $wages = $l['epf_base'] ?? Statutory::epfBase($l['earned'], $ceiling);   // Z Plus rule: e.g. CRPF days × ₹500
                    $er = Money::percent($wages, $this->rate($contract->epf_percent, '13'));
                    $row += ['wages' => $wages, 'ee' => $l['epf'], 'er' => $er, 'total' => $l['epf'] + $er];
                } elseif ($kind === 'esic') {
                    $er = Money::percent($l['earned'], $this->rate($contract->esic_percent, '3.25'));
                    $row += ['ee' => $l['esic'], 'er' => $er, 'total' => $l['esic'] + $er];
                } else {
                    $row += ['ee' => $l['tds'], 'net' => $l['net']];
                }
                $missing += blank($row['id']) ? 1 : 0;
                $rows[] = $row;
            }
            if ($rows === []) {
                continue;
            }
            $sub = $this->sum($kind, $rows);
            $groups[$contract->id] ??= ['contract' => $contract, 'projects' => [], 'total' => $this->zero($kind)];
            $groups[$contract->id]['projects'][] = ['project' => $sheet->project, 'rows' => $rows, 'total' => $sub];
            $groups[$contract->id]['total'] = $this->add($groups[$contract->id]['total'], $sub);
            $total = $this->add($total, $sub);
            $people += count($rows);
        }

        return ['groups' => array_values($groups), 'total' => $total, 'people' => $people, 'missing' => $missing, 'sheets' => $sheets->count()];
    }

    /** Rate of the work order ("13.00" → "13"), or the standard rate when not set. */
    private function rate(mixed $value, string $default): string
    {
        $v = trim((string) $value);

        return $v === '' || (float) $v <= 0 ? $default : rtrim(rtrim($v, '0'), '.');
    }

    private function zero(string $kind): array
    {
        return array_fill_keys(self::SUMS[$kind], 0) + ['count' => 0];
    }

    private function sum(string $kind, array $rows): array
    {
        $t = $this->zero($kind);
        foreach ($rows as $r) {
            foreach (self::SUMS[$kind] as $k) {
                $t[$k] += $r[$k];
            }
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
