<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Services\Payroll\BankLetter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bank Letter: one salary transfer letter per agency and month, for all the employees of all its projects whose month
 * is locked (or the ticked projects), on the agency's own letterhead.
 */
class BankLetterController extends Controller
{
    public function __construct(private readonly BankLetter $letters) {}

    public function index(Request $request): View
    {
        Gate::authorize('view-bank-details');
        $agencies = Agency::query()->orderBy('name')->get();
        $agency = $agencies->firstWhere('id', $request->integer('agency')) ?? ($agencies->count() === 1 ? $agencies->first() : null);
        $month = $this->month($request->input('month'));
        // Client / work order / project filters like the other pages (owner, 7 Dec 2026): they narrow the projects in the
        // letter; the files follow, as they take the chosen projects.
        $clients = \App\Models\Client::query()->orderBy('name')->get(['id', 'agency_id', 'name']);
        $contracts = \App\Models\GemContract::query()->orderBy('contract_no')->get();
        $projects = \App\Models\Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name', 'pi_name']);
        // + Project In-charge and the salary batch (owner, 21 Dec 2026: pick an SBI DCR / NEFT batch to see who was in it).
        $batch = (string) $request->query('batch', '');
        $filters = ['client' => $request->integer('client') ?: null, 'contract' => $request->integer('contract') ?: null, 'project' => $request->integer('project') ?: null,
            'pi' => $request->integer('pi') ?: null, 'batch' => preg_match('/^(\d+|none|ref:.{1,80})$/u', $batch) ? $batch : null];
        $data = ['agencies' => $agencies, 'agency' => $agency, 'month' => $month, 'letter' => null, 'pending' => collect(), 'all' => collect(),
            'clients' => $clients, 'contracts' => $contracts, 'projects' => $projects, 'filters' => $filters];
        if ($agency) {
            [$locked, $pending] = $this->letters->sheets($agency, $month);
            $batchIds = match (true) {
                $filters['batch'] === 'none' => ['not' => \App\Services\Payroll\SalaryLock::paidProjectIds($agency->id, $month)],
                // one entry (#id), or every entry with the bank's batch number (ref:…), owner 21 Dec 2026
                $filters['batch'] !== null => ['in' => \App\Support\Agency\AgencyContext::unscoped(fn () => \App\Models\SalaryPaymentProject::query()
                    ->where('agency_id', $agency->id)->whereDate('month', $month->toDateString())
                    ->whereIn('salary_payment_id', str_starts_with($filters['batch'], 'ref:') ? \App\Services\Payroll\SalaryLock::paymentIdsForReference($agency->id, substr($filters['batch'], 4)) : [(int) $filters['batch']])
                    ->pluck('project_id')->map(fn ($id) => (int) $id)->all())],
                default => null,
            };
            $fits = fn ($s) => (! $filters['client'] || (int) $s->project->contract->client_id === $filters['client'])
                && (! $filters['contract'] || (int) $s->project->gem_contract_id === $filters['contract'])
                && (! $filters['project'] || (int) $s->project_id === $filters['project'])
                && (! $filters['pi'] || (int) $s->project->project_incharge_id === $filters['pi'])
                && ($batchIds === null || (isset($batchIds['in']) ? in_array((int) $s->project_id, $batchIds['in'], true) : ! in_array((int) $s->project_id, $batchIds['not'], true)));
            [$locked, $pending] = [$locked->filter($fits)->values(), $pending->filter($fits)->values()];
            $chosen = $request->has('projects') ? $locked->whereIn('project_id', array_map('intval', (array) $request->input('projects')))->values() : $locked;
            $data = ['letter' => $this->letters->build($agency, $month, $chosen), 'pending' => $pending, 'all' => $locked, 'chosen' => $chosen->pluck('project_id')->all()] + $data;
            // Salary paid project-wise / work order-wise (owner, 14 Dec 2026): the projects chosen above whose salary is not yet
            // marked paid are marked together; earlier batches of the month are listed with their projects.
            $paidIds = \App\Services\Payroll\SalaryLock::paidProjectIds($agency->id, $month);
            $toMark = $chosen->reject(fn ($s) => in_array((int) $s->project_id, $paidIds, true))->values();
            $data['salaryBatches'] = \App\Services\Payroll\SalaryLock::batches($agency->id, $month);
            $data['batchRefs'] = \App\Services\Payroll\SalaryLock::referenceGroups($agency->id, $month);
            $data['recentRefs'] = ['sbi' => \App\Services\Payroll\SalaryLock::recentReferences($agency->id, 'sbi_reference'), 'neft' => \App\Services\Payroll\SalaryLock::recentReferences($agency->id, 'neft_reference')];
            $data['salaryPaidIds'] = $paidIds;
            $data['salaryToMark'] = $toMark;
            $data['salaryToMarkLetter'] = $toMark->isNotEmpty() ? $this->letters->build($agency, $month, $toMark) : null;
        }

        return view('bank-letters.index', $data);
    }

    public function pdf(Request $request): Response
    {
        $data = $this->approvedLetter($request);

        return \App\Support\Documents\Document::respond('pdf.bank-letter', $data, 'bank-letter-'.$data['agency']->numberPrefix().'-'.$data['month']->format('Y-m').'.pdf');
    }

    /** The same letter as an Excel file (owner, 22 Nov 2026): one sheet for SBI accounts, one for NEFT, one for missing bank details. */
    public function excel(Request $request): Response
    {
        $data = $this->approvedLetter($request);
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->removeSheetByIndex(0);
        $sheets = ['SBI' => $data['sbi'], 'NEFT' => $data['neft'], 'Missing bank details' => $data['missing']];
        foreach ($sheets as $title => $lines) {
            $ws = $book->createSheet()->setTitle($title);
            $ws->fromArray([[$data['agency']->name.' · salary for '.$data['month']->format('F Y').' · '.$title], ['Ref: '.$data['reference']]], null, 'A1');
            $ws->fromArray([['Sl.', 'Emp ID', 'Name as per bank', 'Project', 'Bank', 'IFSC', 'Account no.', 'Net salary (Rs.)']], null, 'A4');
            $row = 5;
            foreach ($lines->values() as $i => $l) {
                $e = $l['employee'];
                $cells = [$i + 1, $e->emp_code, $e->account_holder ?: $e->name, $l['project']->code, $e->bank_name, $e->ifsc, (string) $e->account_number];
                foreach ($cells as $c => $value) {
                    // Text, never a formula or a number in scientific form (account numbers, names typed by users).
                    $ws->setCellValueExplicit([$c + 1, $row], (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $ws->setCellValue([8, $row], $l['net'] / 100);
                $row++;
            }
            if ($lines->isNotEmpty()) {
                $ws->setCellValue([7, $row], 'Total');
                $ws->setCellValue([8, $row], $lines->sum('net') / 100);
                $ws->getStyle("A{$row}:H{$row}")->getFont()->setBold(true);
            }
            $ws->getStyle('A4:H4')->getFont()->setBold(true);
            $ws->getStyle('A1')->getFont()->setBold(true);
            $ws->getStyle('H5:H'.max(5, $row))->getNumberFormat()->setFormatCode('#,##0.00');
            foreach (range('A', 'H') as $col) {
                $ws->getColumnDimension($col)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);
        $file = tempnam(sys_get_temp_dir(), 'bank');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);

        return response()->download($file, 'bank-letter-'.$data['agency']->numberPrefix().'-'.$data['month']->format('Y-m').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** NEFT intimation file for the bank's bulk upload, in the owner's sheet layout (owner, 26 Nov 2026). */
    public function neftExcel(Request $request, \App\Services\Payroll\NeftFile $neft): Response
    {
        $data = $this->approvedLetter($request);
        \App\Support\Activity\Activity::log('downloaded', $data['agency'], [], 'NEFT file '.$data['month']->format('F Y').' (Excel)', section: 'Bank Letter', label: $data['agency']->code.' '.$data['month']->format('M Y'));

        return response()->download($neft->xlsx($neft->rows($data)), $neft->fileName($data['agency'], $data['month'], 'xlsx'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** DCR file: the SBI accounts for the bank's bulk upload, in the owner's SWACHHA sheet layout (owner, 4 Dec 2026). */
    public function dcrExcel(Request $request, \App\Services\Payroll\DcrFile $dcr): Response
    {
        $data = $this->approvedLetter($request);
        \App\Support\Activity\Activity::log('downloaded', $data['agency'], [], 'DCR file '.$data['month']->format('F Y').' (Excel)', section: 'Bank Letter', label: $data['agency']->code.' '.$data['month']->format('M Y'));

        return response()->download($dcr->xlsx($dcr->rows($data)), $dcr->fileName($data['agency'], $data['month']),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function neftPdf(Request $request, \App\Services\Payroll\NeftFile $neft): Response
    {
        $data = $this->approvedLetter($request);
        \App\Support\Activity\Activity::log('downloaded', $data['agency'], [], 'NEFT file '.$data['month']->format('F Y').' (PDF)', section: 'Bank Letter', label: $data['agency']->code.' '.$data['month']->format('M Y'));

        return \App\Support\Documents\Document::respond('pdf.neft-file', ['rows' => $neft->rows($data), 'agency' => $data['agency'], 'month' => $data['month'], 'reference' => $data['reference']], $neft->fileName($data['agency'], $data['month'], 'pdf'), 'landscape');
    }

    /** Bank details leave the app only after the owner has approved the month's salary payout. */
    private function approvedLetter(Request $request): array
    {
        Gate::authorize('view-bank-details');
        $request->validate(['agency' => ['required', new \App\Rules\ExistsInMyAgency(Agency::class)], 'month' => ['required', 'date_format:Y-m'],
            'projects' => ['nullable', 'array'], 'projects.*' => ['integer']]);
        $agency = Agency::query()->findOrFail($request->integer('agency'));
        $month = $this->month($request->input('month'));
        [$locked] = $this->letters->sheets($agency, $month, $request->input('projects') ? array_map('intval', (array) $request->input('projects')) : null);
        abort_if($locked->isEmpty(), 422, 'No locked attendance for this agency and month.');
        $approvals = app(\App\Services\Approvals\Approvals::class);
        abort_unless(\App\Services\Approvals\Approvals::canApprove($request->user()) || $locked->every(fn ($s) => $approvals->payoutClearedFor($s)), 403,
            'The salary payout for this month is not approved by the owner yet. Use "Send for approval" on the Bank Letter page.');

        return $this->letters->build($agency, $month, $locked);
    }

    private function month(?string $value): CarbonImmutable
    {
        return $value && preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value)
            : \App\Support\WorkingMonth::current();
    }
}
