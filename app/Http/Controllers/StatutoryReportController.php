<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\GemContract;
use App\Models\Project;
use App\Services\Reports\StatutoryDeductions;
use App\Support\Activity\Activity;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Statutory deductions (owner, 3 Dec 2026): EPF, ESIC and TDS reports of one agency and month, each its own PDF /
 * Word / Excel, for all work orders or one work order or project. Locked months only; read only.
 */
class StatutoryReportController extends Controller
{
    public function show(Request $request, StatutoryDeductions $report): View
    {
        Gate::authorize('billing');
        $f = $this->filters($request);
        $kind = array_key_exists((string) $request->input('tab'), StatutoryDeductions::KINDS) ? $request->input('tab') : 'epf';
        $all = $f['agency'] ? collect(StatutoryDeductions::KINDS)->map(fn ($l, $k) => $report->build($f['agency'], $f['month'], $k, $f['contract']?->id, $f['project']?->id, \App\Services\Masters\EmployeeFilters::ids($request))) : collect();

        return view('reports.statutory', $f + ['kind' => $kind, 'all' => $all, 'data' => $all[$kind] ?? null]);
    }

    public function pdf(Request $request, string $kind, StatutoryDeductions $report): Response
    {
        Gate::authorize('billing');
        [$f, $data] = $this->data($request, $kind, $report, 'PDF');

        return \App\Support\Documents\Document::respond('pdf.statutory', $f + ['kind' => $kind, 'data' => $data], $this->fileName($f, $kind).'.pdf',
            'portrait');   // all three in portrait (owner, 4 Dec 2026)
    }

    public function excel(Request $request, string $kind, StatutoryDeductions $report): StreamedResponse
    {
        Gate::authorize('billing');
        [$f, $data] = $this->data($request, $kind, $report, 'Excel');
        $cols = self::columns($kind);

        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle(StatutoryDeductions::KINDS[$kind].' '.$f['month']->format('M Y'));
        $text = fn (int $c, int $r, $v) => $ws->setCellValueExplicit([$c, $r], (string) $v, DataType::TYPE_STRING);   // never a formula
        $text(1, 1, $f['agency']->name.' – '.self::title($kind).', '.$f['month']->format('F Y'));
        $text(1, 2, 'Work order: '.($f['contract']?->contract_no ?? 'all').' · Project: '.($f['project'] ? $f['project']->code.' – '.$f['project']->name : 'all'));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $head = array_merge(['Sl', 'Work order', 'Project', 'Emp ID', 'Name', self::idLabel($kind), 'Post', 'Days'], array_values($cols));
        foreach ($head as $i => $h) {
            $text($i + 1, 4, $h);
        }
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($head));
        $ws->getStyle('A4:'.$lastCol.'4')->getFont()->setBold(true);
        $ws->getStyle('A4:'.$lastCol.'4')->getFill()->setFillType('solid')->getStartColor()->setRGB('DCE6F5');
        $r = 5;
        $sl = 0;
        foreach ($data['groups'] as $g) {
            foreach ($g['projects'] as $p) {
                foreach ($p['rows'] as $row) {
                    $ws->setCellValue([1, $r], ++$sl);
                    $text(2, $r, $g['contract']->contract_no);
                    $text(3, $r, $p['project']->code);
                    $text(4, $r, $row['employee']->emp_code);
                    $text(5, $r, $row['employee']->name);
                    $text(6, $r, $row['id'] ?: 'missing');
                    $text(7, $r, $row['post']);
                    $ws->setCellValue([8, $r], (float) $row['days']);
                    foreach (array_keys($cols) as $i => $k) {
                        $ws->setCellValueExplicit([9 + $i, $r], $row[$k] / 100, DataType::TYPE_NUMERIC);
                    }
                    $r++;
                }
            }
        }
        $text(5, $r, 'Total ('.$data['people'].' staff)');
        foreach (array_keys($cols) as $i => $k) {
            $ws->setCellValueExplicit([9 + $i, $r], $data['total'][$k] / 100, DataType::TYPE_NUMERIC);
        }
        $ws->getStyle('A'.$r.':'.$lastCol.$r)->getFont()->setBold(true);
        $ws->getStyle('I5:'.$lastCol.$r)->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range(1, count($head)) as $i) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $this->fileName($f, $kind).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Column headings of the money columns, by key. */
    public static function columns(string $kind): array
    {
        return match ($kind) {
            'epf' => ['earned' => 'Gross earned', 'wages' => 'EPF wages', 'ee' => 'Employee 12%', 'er' => 'Employer 13%', 'total' => 'Total EPF'],
            'esic' => ['earned' => 'Gross earned', 'ee' => 'Employee 0.75%', 'er' => 'Employer 3.25%', 'total' => 'Total ESIC'],
            'tds' => ['earned' => 'Gross earned', 'ee' => 'TDS '.\App\Support\Statutory::TDS_PERCENT.'%', 'net' => 'Net paid'],
        };
    }

    public static function idLabel(string $kind): string
    {
        return ['epf' => 'UAN', 'esic' => 'ESIC IP no.', 'tds' => 'PAN'][$kind];
    }

    public static function title(string $kind): string
    {
        return ['epf' => 'EPF deduction report', 'esic' => 'ESIC deduction report', 'tds' => 'TDS deduction report'][$kind];
    }

    /** @return array{0: array, 1: array} */
    private function data(Request $request, string $kind, StatutoryDeductions $report, string $format): array
    {
        abort_unless(isset(StatutoryDeductions::KINDS[$kind]), 404);
        $f = $this->filters($request);
        abort_unless($f['agency'], 404);
        $data = $report->build($f['agency'], $f['month'], $kind, $f['contract']?->id, $f['project']?->id, \App\Services\Masters\EmployeeFilters::ids($request));
        abort_if($data['people'] === 0, 404, 'No staff with '.StatutoryDeductions::KINDS[$kind].' deducted for this choice.');
        Activity::log('downloaded', $f['contract'] ?? $f['agency'], [], self::title($kind).' '.$f['month']->format('F Y').' ('.$format.')', section: 'Payroll',
            label: ($f['contract']?->contract_no ?? $f['agency']->code).' '.$f['month']->format('M Y'));

        return [$f, $data];
    }

    /**
     * Agency (the working company; a both-agency login may pick one), month (default last month), work order and
     * project of that agency (other agencies' ids give 404 through the agency scope).
     */
    private function filters(Request $request): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth()
            : \App\Support\WorkingMonth::current();
        $agencies = Agency::query()->orderBy('name')->get();
        $agencyId = AgencyContext::id() ?? ($request->integer('agency') ?: $agencies->first()?->id);
        $agency = $agencyId ? $agencies->firstWhere('id', $agencyId) ?? abort(404) : null;
        $contract = $request->integer('contract') ? GemContract::query()->where('agency_id', $agency?->id)->findOrFail($request->integer('contract')) : null;
        $project = $contract && $request->integer('project') ? Project::query()->where('gem_contract_id', $contract->id)->findOrFail($request->integer('project')) : null;

        $locked = AttendanceSheet::query()->where('status', 'locked')->where('month', $month->toDateString())->select('project_id');
        $contracts = $agency ? GemContract::query()->where('agency_id', $agency->id)->whereHas('projects', fn ($q) => $q->whereIn('id', $locked))->orderBy('contract_no')->get() : collect();
        $projects = $contract ? Project::query()->where('gem_contract_id', $contract->id)->whereIn('id', $locked)->orderBy('code')->get() : collect();

        return ['month' => $month, 'agency' => $agency, 'agencies' => $agencies, 'contract' => $contract, 'project' => $project,
            'contracts' => $contracts, 'projects' => $projects, 'canPickAgency' => AgencyContext::id() === null && $agencies->count() > 1];
    }

    private function fileName(array $f, string $kind): string
    {
        $name = $kind.'-deductions-'.$f['agency']->code.'-'.$f['month']->format('Y-m').($f['contract'] ? '-'.$f['contract']->contract_no : '').($f['project'] ? '-'.$f['project']->code : '');

        return trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $name), '-');
    }
}
