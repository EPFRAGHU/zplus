<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostReplacement;
use App\Services\Masters\Replacements;
use App\Support\Ifsc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** "Replace" pop-up on a post: A leaves, B joins, saved together (owner, 3 Dec 2026). */
class PostReplacementController extends Controller
{
    /** All replacements of the agency, newest first, optionally for one month of the last working day; Excel with ?format=excel. */
    public function index(Request $request): \Illuminate\View\View|\Symfony\Component\HttpFoundation\Response
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? \Carbon\CarbonImmutable::parse($request->input('month').'-01') : null;
        $rows = PostReplacement::query()->with('post.project.contract.agency', 'oldEmployee', 'newEmployee', 'creator')
            ->when($month, fn ($q) => $q->whereBetween('last_working_day', [$month->toDateString(), $month->endOfMonth()->toDateString()]))
            ->latest('last_working_day')->get();
        if ($request->query('format') === 'excel') {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            $ws = $book->getActiveSheet()->setTitle('Replacements');
            $ws->fromArray([['Agency', 'Work order', 'Project', 'Post', 'Left (ID)', 'Left', 'Last working day', 'Reason', 'Note', 'Replaced by (ID)', 'Replaced by', 'Joining date', 'Entered by', 'Entered on']], null, 'A1');
            $r = 2;
            foreach ($rows as $x) {
                $cells = [$x->post?->project->contract->agency->name, $x->post?->project->contract->contract_no, $x->post?->project->code, $x->post?->designation,
                    $x->oldEmployee?->emp_code, $x->oldEmployee?->name, $x->last_working_day->format('d.m.Y'), $x->reasonLabel(), $x->note,
                    $x->newEmployee?->emp_code, $x->newEmployee?->name, $x->joining_date->format('d.m.Y'), $x->creator?->name, $x->created_at->format('d.m.Y')];
                foreach ($cells as $i => $v) {
                    $ws->setCellValueExplicit([$i + 1, $r], (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $r++;
            }
            $ws->getStyle('A1:N1')->getFont()->setBold(true);
            foreach (range('A', 'N') as $col) {
                $ws->getColumnDimension($col)->setAutoSize(true);
            }
            $file = tempnam(sys_get_temp_dir(), 'rp');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);

            return response()->download($file, 'replacements'.($month ? '-'.$month->format('Y-m') : '').'.xlsx')->deleteFileAfterSend();
        }

        return view('posts.replacements', ['rows' => $rows, 'month' => $month, 'workingAgency' => \App\Support\Agency\AgencyContext::agency()]);
    }

    public function store(Request $request, Post $post, Replacements $replacements): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $request->validateWithBag('replace', [
            'old_employee_id' => ['required', 'integer', new \App\Rules\ExistsInMyAgency(\App\Models\Employee::class)],
            'last_working_day' => ['required', 'date'],
            'reason' => ['required', Rule::in(array_keys(PostReplacement::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'joining_date' => ['required', 'date', 'after:last_working_day'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'regex:/^\d{6,20}$/'],
            'ifsc' => ['nullable', fn ($a, $v, $fail) => Ifsc::isValid($v) || $fail('An IFSC has 11 characters: 4 letters, a zero, then 6 letters or digits.')],
        ], [
            'mobile.regex' => 'Enter a 10-digit mobile number.', 'account_number.regex' => 'Enter the account number using digits only.',
            'joining_date.after' => 'The new person must join after the last working day.',
        ]);
        $data += ['pf_applicable' => $request->boolean('pf_applicable'), 'esic_applicable' => $request->boolean('esic_applicable'), 'tds_applicable' => $request->boolean('tds_applicable')];

        try {
            $r = $replacements->replace($post, $data, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withInput()->withErrors($e->errors(), 'replace')->with('replace_post', $post->id);
        }
        $r->load('oldEmployee', 'newEmployee');

        return redirect()->route('posts.history', $post)->with('status', "Saved: {$r->oldEmployee->name} last working day {$r->last_working_day->format('d.m.Y')}, replaced by {$r->newEmployee->name} ({$r->newEmployee->emp_code}) from {$r->joining_date->format('d.m.Y')}."
            .(\App\Services\Approvals\StaffChanges::applies() ? " {$r->newEmployee->name} waits for the owner's approval; complete the other details on the employee page." : ''));
    }
}
