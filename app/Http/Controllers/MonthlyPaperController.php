<?php

namespace App\Http\Controllers;

use App\Models\GemContract;
use App\Models\MonthlyPaper;
use App\Services\Billing\BillPack;
use App\Support\Activity\Activity;
use App\Support\Codes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Monthly papers of a work order (EPF / ESIC challans, salary payment proof, logbook, feedback) and the GeM bill pack. */
class MonthlyPaperController extends Controller
{
    public function store(Request $request, GemContract $contract): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'kind' => ['required', Rule::in(array_keys(MonthlyPaper::KINDS))],
            'paper' => ['required', 'array', 'max:10'],
            'paper.*' => ['file', 'mimes:pdf,jpg,jpeg,png,xlsx,xls,csv', 'max:10240'],
        ], ['paper.required' => 'Choose the file(s) to upload.', 'paper.*.mimes' => 'Upload PDF, image or Excel files.', 'paper.*.max' => 'Each file must be under 10 MB.']);
        if (in_array($data['kind'], MonthlyPaper::BANK_KINDS, true)) {
            Gate::authorize('view-bank-details');
        }
        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);
        foreach ($request->file('paper') as $file) {
            $name = (Codes::fileSafe(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: $data['kind']).'.'.strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $paper = MonthlyPaper::query()->create(['agency_id' => $contract->agency_id, 'gem_contract_id' => $contract->id, 'month' => $month->toDateString(),
                'kind' => $data['kind'], 'path' => $file->store('papers/'.$month->format('Y-m'), 'local'), 'original_name' => $name, 'uploaded_by' => $request->user()->id]);
            Activity::log('created', $paper, [], "Monthly paper uploaded: {$paper->label()}, {$month->format('M Y')}, work order {$contract->contract_no}", section: 'Monthly papers', label: $contract->contract_no);
        }

        return redirect()->route('contracts.show', ['contract' => $contract, 'month' => $data['month']])->withFragment('papers')
            ->with('status', MonthlyPaper::KINDS[$data['kind']]." for {$month->format('F Y')} uploaded.");
    }

    public function show(MonthlyPaper $paper): Response
    {
        Gate::authorize('billing');
        if (in_array($paper->kind, MonthlyPaper::BANK_KINDS, true)) {
            Gate::authorize('view-bank-details');
        }
        abort_unless(Storage::disk('local')->exists($paper->path), 404);

        return Storage::disk('local')->response($paper->path, $paper->original_name);
    }

    /** Admin only: removes a paper uploaded by mistake. */
    public function destroy(MonthlyPaper $paper): RedirectResponse
    {
        Gate::authorize('remove-papers');
        $paper->load('contract');
        $what = "{$paper->label()}, {$paper->month->format('M Y')}, work order {$paper->contract->contract_no} ({$paper->original_name})";
        $paper->delete();
        Activity::log('deleted', null, [], "Monthly paper removed: {$what}", section: 'Monthly papers', label: $paper->contract->contract_no);

        return back()->with('status', 'Paper removed.');
    }

    /** Logbook of the work order's month (owner, 2 Dec 2026): each project's staff with the days worked, for the PI to sign. */
    public function logbook(Request $request, GemContract $contract): Response
    {
        Gate::authorize('billing');
        [$month, $rows] = $this->monthRows($request, $contract);
        Activity::log('downloaded', $contract, [], "Logbook {$month->format('M Y')}, work order {$contract->contract_no}", section: 'Monthly papers', label: $contract->contract_no);

        return \App\Support\Documents\Document::respond('pdf.logbook', ['contract' => $contract, 'agency' => $contract->agency, 'client' => $contract->client, 'month' => $month, 'rows' => $rows],
            'logbook-'.Codes::fileSafe($contract->contract_no).'-'.$month->format('Y-m').'.pdf', 'landscape');
    }

    /** Service feedback form of the work order's month (owner, 2 Dec 2026), on the agency letterhead, for the PI / client to fill in and sign. */
    public function feedbackForm(Request $request, GemContract $contract): Response
    {
        Gate::authorize('billing');
        [$month, $rows] = $this->monthRows($request, $contract);
        Activity::log('downloaded', $contract, [], "Service feedback form {$month->format('M Y')}, work order {$contract->contract_no}", section: 'Monthly papers', label: $contract->contract_no);

        return \App\Support\Documents\Document::respond('pdf.feedback-form', ['contract' => $contract, 'agency' => $contract->agency, 'client' => $contract->client, 'month' => $month, 'rows' => $rows],
            'service-feedback-'.Codes::fileSafe($contract->contract_no).'-'.$month->format('Y-m').'.pdf');
    }

    /**
     * The work order's projects for the month: each with its attendance (staff, post, days worked) when the month is
     * entered, otherwise the staff now on the project with no days.
     *
     * @return array{0: CarbonImmutable, 1: \Illuminate\Support\Collection<int, array{project: \App\Models\Project, sheet: ?\App\Models\AttendanceSheet, staff: \Illuminate\Support\Collection}>}
     */
    private function monthRows(Request $request, GemContract $contract): array
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth();
        $contract->load(['agency', 'client', 'projects' => fn ($q) => $q->orderBy('code'), 'projects.incharge', 'projects.employees.post']);
        $sheets = \App\Models\AttendanceSheet::query()->whereIn('project_id', $contract->projects->pluck('id'))->where('month', $month->toDateString())
            ->with('entries.employee.post')->get()->keyBy('project_id');
        $rows = $contract->projects->map(function ($project) use ($sheets) {
            $sheet = $sheets[$project->id] ?? null;
            $staff = $sheet
                ? $sheet->entries->sortBy(fn ($e) => $e->employee?->name)->map(fn ($e) => ['name' => $e->employee?->name, 'code' => $e->employee?->emp_code,
                    'post' => $e->employee?->post?->designation, 'days' => rtrim(rtrim(number_format((float) $e->paid_days, 1, '.', ''), '0'), '.')])->values()
                : $project->employees->whereIn('status', ['active', 'notice'])->sortBy('name')->map(fn ($e) => ['name' => $e->name, 'code' => $e->emp_code,
                    'post' => $e->post?->designation, 'days' => null])->values();

            return ['project' => $project, 'sheet' => $sheet, 'staff' => $staff];
        })->filter(fn ($r) => $r['staff']->isNotEmpty())->values();

        return [$month, $rows];
    }

    public function pack(Request $request, GemContract $contract, BillPack $pack): Response
    {
        Gate::authorize('billing');
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        try {
            [$path, $name, $count, $missing] = $pack->zip($contract, CarbonImmutable::createFromFormat('!Y-m', $request->input('month')), Gate::allows('view-bank-details'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['pack' => $e->getMessage()]);
        }
        Activity::log('downloaded', null, [], "GeM bill pack: {$name} ({$count} files".($missing ? '; missing: '.implode(', ', $missing) : '').')', section: 'Monthly papers', label: $contract->contract_no);

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
