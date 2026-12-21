<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use App\Models\DocumentSequence;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\GeneratedDocument;
use App\Models\Post;
use App\Models\Project;
use App\Support\Activity\Activity;
use App\Support\AmountInWords;
use App\Support\Ifsc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filtered = Employee::query()
            ->when($request->integer('agency'), fn ($q, $id) => $q->where('agency_id', $id))
            ->when($request->integer('client'), fn ($q, $id) => $q->where('client_id', $id))
            ->when($request->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('emp_code', 'like', "%{$s}%")->orWhere('mobile', 'like', "%{$s}%")))
            ->when($request->integer('contract'), fn ($q, $id) => $q->whereHas('post.project', fn ($p) => $p->where('gem_contract_id', $id)))
            ->when($request->integer('project'), fn ($q, $id) => $q->whereHas('post', fn ($p) => $p->where('project_id', $id)))
            // Project In-charge / post (owner, 21 Dec 2026)
            ->when($request->integer('pi'), fn ($q, $id) => $q->whereHas('post.project', fn ($p) => $p->where('project_incharge_id', $id)))
            ->when(\App\Support\Filters\ExtraFilters::post($request), fn ($q, $d) => $q->whereHas('post', fn ($p) => \App\Support\Filters\ExtraFilters::designationIs($p, $d)))
            ->when($request->string('bank')->value() === 'problem', fn ($q) => $q->whereIn('id', self::bankMissingIds(clone $q)))
            // Where the record is used (owner, 8 Dec 2026): find duplicates and the ones that can be deleted.
            ->when($request->string('use')->value() === 'unused', fn ($q) => \App\Services\Masters\EmployeeUsage::onlyUnused($q))
            ->when($request->string('use')->value() === 'used', fn ($q) => \App\Services\Masters\EmployeeUsage::onlyUsed($q))
            ->when($request->string('use')->value() === 'duplicate', fn ($q) => \App\Services\Masters\EmployeeUsage::onlyDuplicateNames($q))
            // One person on several projects with the same bank account (owner, 21 Dec 2026)
            ->when($request->string('use')->value() === 'same_account', fn ($q) => $q->whereIn('id', array_keys(\App\Services\Masters\SameAccount::sharedMap())));
        // Figures and status tabs in the Work Orders style (owner, 23 Nov 2026), counted before the status tab is applied.
        $statusCounts = (clone $filtered)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $figures = ['total' => (int) $statusCounts->sum(), 'active' => (int) ($statusCounts['active'] ?? 0), 'notice' => (int) ($statusCounts['notice'] ?? 0),
            'placed' => (clone $filtered)->whereNotNull('post_id')->count(),
            'bank' => count(self::bankMissingIds(clone $filtered))];
        $leaveCounts = \App\Services\Masters\EmployeeFilters::leaveCounts(clone $filtered);
        $filtered->when($request->string('status')->value(), fn ($q, $s) => $q->where('status', $s));
        \App\Services\Masters\EmployeeFilters::leaveScope($filtered, $request->query('leave'));   // On leave / Rejoined tabs (owner, 21 Dec 2026)

        // One block per agency (ZPS, SWH, ...): sort by agency name, then client, then employee name.
        $agencyName = Agency::query()->select('name')->whereColumn('agencies.id', 'employees.agency_id');
        $clientName = Client::query()->select('name')->whereColumn('clients.id', 'employees.client_id');
        $employees = (clone $filtered)->with('post.project.contract', 'post.project.incharge', 'agency', 'client', 'leaves')
            ->orderByRaw('agency_id is null')->orderBy($agencyName)->orderBy($clientName)->orderBy('name')
            ->paginate(50)->withQueryString();
        $blockCounts = (clone $filtered)->selectRaw('agency_id, count(*) as total')->groupBy('agency_id')->pluck('total', 'agency_id');
        $clientCounts = (clone $filtered)->selectRaw('agency_id, client_id, count(*) as total, sum(case when post_id is null then 0 else 1 end) as placed')
            ->groupBy('agency_id', 'client_id')->get()->keyBy(fn ($r) => $r->agency_id.'-'.$r->client_id);
        // Agency of the last employee on the previous page, so a block split across pages says "continued".
        $carriedAgency = $employees->onFirstPage() ? false : (clone $filtered)
            ->orderByRaw('agency_id is null')->orderBy($agencyName)->orderBy($clientName)->orderBy('name')
            ->skip(($employees->currentPage() - 1) * $employees->perPage() - 1)->take(1)->value('agency_id');

        $usage = \App\Services\Masters\EmployeeUsage::counts($employees->pluck('id')->all());

        $adminWait = \App\Services\Approvals\StaffChanges::pendingField(collect($employees instanceof \Illuminate\Pagination\AbstractPaginator ? $employees->items() : $employees)->pluck('id'), 'admin_charges');

        return view('employees.index', ['leaveCounts' => $leaveCounts, 'sharedAccounts' => \App\Services\Masters\SameAccount::sharedMap(), 'adminWait' => $adminWait, 'usage' => $usage, 'figures' => $figures, 'statusCounts' => $statusCounts, 'workingAgency' => \App\Support\Agency\AgencyContext::agency(), 'employees' => $employees, 'blockCounts' => $blockCounts, 'carriedAgency' => $carriedAgency, 'clientCounts' => $clientCounts, 'projects' => Project::query()->with('contract')->orderBy('name')->get(),
            'contracts' => GemContract::query()->with('client:id,name,short_code')->orderBy('bid_no')->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'agencies' => Agency::query()->orderBy('name')->get(), 'clients' => Client::query()->with('agency')->orderBy('name')->get()]);
    }

    /**
     * Ids of staff whose bank details are really incomplete, by the same rule as the bank letter (owner, 4 Dec 2026):
     * no account number, or no IFSC for an account outside SBI. SBI staff with account number only are complete.
     */
    public static function bankMissingIds($query): array
    {
        return $query->get(['id', 'account_last4', 'ifsc', 'bank_name', 'pay_by_neft'])
            ->reject(fn (Employee $e) => $e->bankComplete())->pluck('id')->all();
    }

    public function create(): View
    {
        Gate::authorize('manage-masters');

        $agencyId = \App\Support\Agency\AgencyContext::id();   // an agency login (or the company chosen) knows its prefix now; others get it when the agency is chosen

        return view('employees.form', ['employee' => new Employee(['status' => 'active', 'agency_id' => $agencyId, 'emp_code' => $agencyId ? Employee::nextCode($agencyId) : null])] + $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $this->validated($request);
        $data['emp_code'] = $data['emp_code'] ?? null ?: Employee::nextCode((int) $data['agency_id']);   // blank: SW-1001 / ZP-1001 …
        $employee = app(\App\Services\Approvals\StaffChanges::class)->create($data, $request->user());

        return redirect()->route('employees.show', $employee)->with('status', \App\Services\Approvals\StaffChanges::applies()
            ? 'Employee added and sent to the owner for approval. Until approved the employee stays Inactive (not on attendance or bills).' : 'Employee added.');
    }

    public function show(Employee $employee): View
    {
        $employee->load('post.project.contract.agency', 'documents', 'agency', 'client');
        $letters = GeneratedDocument::query()->where('documentable_type', Employee::class)->where('documentable_id', $employee->id)->latest()->get();
        $usage = \App\Services\Masters\EmployeeUsage::detail($employee);
        $sameName = Employee::query()->where('id', '!=', $employee->id)->where('agency_id', $employee->agency_id)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $employee->name))])->get(['id', 'emp_code', 'name', 'status']);

        return view('employees.show', compact('employee', 'letters', 'usage', 'sameName'));
    }

    public function edit(Employee $employee): View
    {
        Gate::authorize('manage-masters');

        return view('employees.form', ['employee' => $employee] + $this->formData());
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->update($employee, $this->validated($request, $employee), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['approval' => $e->getMessage()]);
        }

        return redirect()->route('employees.show', $employee)->with('status', $held
            ? 'Employee saved. Sent to the owner for approval (applied once approved): '.implode(', ', $held).'.' : 'Employee saved.');
    }

    /** Appointment letter in the SWACHHA format, numbered once per employee. */
    public function appointmentLetter(Employee $employee): Response
    {
        Gate::authorize('manage-masters');
        $employee->load('post.project.contract.agency', 'post.project.contract.client');
        abort_unless($employee->post, 422, 'Link this employee to a post before making the appointment letter.');

        $project = $employee->post->project;
        $contract = $project->contract;
        $doc = GeneratedDocument::query()->firstOrCreate(
            ['type' => 'appointment_letter', 'documentable_type' => Employee::class, 'documentable_id' => $employee->id],
            ['created_by' => auth()->id()],
        );
        if (! $doc->number) {
            $yy = ($employee->joining_date ?? now())->format('y');
            $prefix = implode('/', [$contract->agency->code, $contract->client->letter_code ?: $contract->client->short_code, $project->code]);
            $doc->update(['number' => sprintf('%s/%03d/%s', $prefix, DocumentSequence::next("appointment:{$prefix}:{$yy}"), $yy)]);
        }

        return \App\Support\Documents\Document::respond('pdf.appointment-letter', self::appointmentLetterData($employee, $doc->number), "appointment-".\App\Support\Codes::fileSafe($employee->emp_code).".pdf");
    }

    /** Everything the appointment letter prints. Deductions use the salary payout sheet's rules on a full month (owner, 21 Nov 2026). */
    public static function appointmentLetterData(Employee $employee, string $number): array
    {
        $project = $employee->post->project;
        $contract = $project->contract;
        $rate = $employee->rate();
        $daily = $contract->billing_type === 'daily' || $employee->post->man_day_rate;   // man-day posts are paid per day too
        $cuts = $daily ? null : app(\App\Services\Payroll\SalaryPayoutSheet::class)->deductions(\App\Support\Money::toPaise((string) $rate),
            (bool) $employee->pf_applicable, (bool) $employee->esic_applicable, (bool) ($employee->tds_applicable ?? true));

        return ['employee' => $employee, 'project' => $project, 'contract' => $contract, 'agency' => $contract->agency,
            'number' => $number, 'rate' => $rate, 'rateWords' => AmountInWords::rupees($rate), 'daily' => $daily, 'cuts' => $cuts];
    }

    /** Switch EPF, ESIC and TDS on or off from the employees list. */
    public function statutory(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->update($employee, ['pf_applicable' => $request->boolean('pf_applicable'),
                'esic_applicable' => $request->boolean('esic_applicable'), 'tds_applicable' => $request->boolean('tds_applicable')], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }
        if ($held) {
            return back()->with('status', "{$employee->name}: ".implode(', ', $held).' change sent to the owner for approval.');
        }

        return back()->with('status', "{$employee->name}: EPF ".($employee->pf_applicable ? 'on' : 'off').', ESIC '.($employee->esic_applicable ? 'on' : 'off')
            .', TDS '.($employee->tds_applicable ? 'on' : 'off').'.');
    }

    /** "Show" button: the full account number for those who may see bank details; each reveal is logged (owner, 4 Dec 2026). */
    public function accountNumber(Employee $employee): JsonResponse
    {
        Gate::authorize('view-bank-details');
        abort_unless(filled($employee->account_number), 404);
        Activity::log('viewed', $employee, [], 'Full bank account number shown', section: 'Employee', label: $employee->emp_code);

        return response()->json(['account_number' => $employee->account_number]);   // NoStoreWhenSignedIn already sends no-store
    }

    /**
     * Bank Letter page "NEFT" / "SBI" button (owner, 4 Dec 2026): marks an account whose IFSC starts with SBIN but is with
     * another bank to be paid by NEFT (or back to SBI). A bank detail, so it waits for the owner like other bank changes.
     */
    public function payByNeft(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $on = $request->boolean('pay_by_neft');
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->update($employee, ['pay_by_neft' => $on], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $held
            ? "{$employee->emp_code} {$employee->name}: pay by ".($on ? 'NEFT' : 'SBI').' sent to the owner for approval; the letter changes once approved.'
            : "{$employee->emp_code} {$employee->name}: now paid by ".($on ? 'NEFT (other bank)' : 'SBI').'.');
    }

    /** Bank Letter / employee page "By hand" ↔ "Bank" (owner, 21 Dec 2026): how the salary is paid; held for the owner like bank changes. */
    public function payByHand(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $on = $request->boolean('pay_by_hand');
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->update($employee, ['pay_by_hand' => $on], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $held
            ? "{$employee->emp_code} {$employee->name}: paid ".($on ? 'by hand' : 'through the bank').' sent to the owner for approval; the letter changes once approved.'
            : "{$employee->emp_code} {$employee->name}: now paid ".($on ? 'by hand (cash)' : 'through the bank ('.(\App\Services\Payroll\BankLetter::isSbi($employee) ? 'SBI' : 'NEFT').')').'.');
    }

    /** Admin charges changed straight from the Bank Letter row (owner, 21 Dec 2026); held for the owner like other pay changes. */
    public function adminCharges(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $request->validate(['admin_charges' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2']]);
        $value = number_format((float) ($data['admin_charges'] ?? 0), 2, '.', '');
        if ($value === number_format((float) $employee->admin_charges, 2, '.', '')) {
            return back()->with('status', "{$employee->emp_code} {$employee->name}: admin charges unchanged.");
        }
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->update($employee, ['admin_charges' => $value], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', "{$employee->emp_code} {$employee->name}: admin charges ₹".rtrim(rtrim($value, '0'), '.').' a month'
            .($held ? ' sent to the owner for approval; the letter changes once approved.' : ' saved; the net salary is worked out again.'));
    }

    private function formData(): array
    {
        return [
            'agencies' => Agency::query()->withCount(['contracts'])->orderBy('name')->get()
                ->each(fn ($a) => $a->posts_count = Post::query()->whereHas('project.contract', fn ($q) => $q->where('agency_id', $a->id))->count()),
            'clients' => Client::query()->with('agency')->orderBy('name')->get(),
            'nextCodes' => Agency::query()->get()->mapWithKeys(fn ($a) => [$a->id => Employee::nextCode($a)]),
            'posts' => Post::query()->with('project.contract')->withCount('activeEmployees')->get()
                ->sortBy(fn ($p) => $p->project->contract->bid_no.$p->project->name.$p->designation),
        ] + PostController::pickerData();   // own keys (agencies with post counts) win
    }

    /** Client must belong to the agency, and the post must be under that client (the post decides both if given). */
    private function checkPlacement(array &$data): void
    {
        $client = ! empty($data['client_id']) ? Client::query()->find($data['client_id']) : null;
        if ($client && (int) $client->agency_id !== (int) $data['agency_id']) {
            throw ValidationException::withMessages(['client_id' => 'This client belongs to a different agency. Choose a client of the selected agency.']);
        }
        if (! empty($data['post_id'])) {
            $contract = Post::query()->with('project.contract')->find($data['post_id'])->project->contract;
            if ((int) $contract->agency_id !== (int) $data['agency_id'] || ($client && (int) $contract->client_id !== (int) $client->id)) {
                throw ValidationException::withMessages(['post_id' => 'This post is under a different agency or client. Choose a post of the selected client.']);
            }
            $data['client_id'] = $contract->client_id;
        }
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $data = $request->validate([
            'emp_code' => [$employee ? 'required' : 'nullable', 'string', 'max:20', Rule::unique('employees')->ignore($employee)],
            'agency_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Agency::class)],
            'client_id' => ['nullable', new \App\Rules\ExistsInMyAgency(\App\Models\Client::class)],
            'post_id' => ['nullable', new \App\Rules\ExistsInMyAgency(\App\Models\Post::class)],
            'name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'dob' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'whatsapp' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string', 'max:1000'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'joining_date' => ['nullable', 'date'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'rate_override' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_holder' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'regex:/^\d{6,20}$/'],
            'ifsc' => ['nullable', fn ($a, $v, $fail) => Ifsc::isValid($v) || $fail('An IFSC has 11 characters: 4 letters, a zero, then 6 letters or digits.')],
            'pay_by_neft' => ['nullable', 'boolean'],
            'pay_by_hand' => ['nullable', 'boolean'],
            'is_reliever' => ['nullable', 'boolean'],
            'admin_charges' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
            'confirm_same_account' => ['nullable', 'boolean'],
            'upi_id' => ['nullable', 'regex:/^[\w.\-]{2,}@[a-zA-Z]{2,}$/'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'aadhaar' => ['nullable', 'regex:/^\d{12}$/'],
            'uan' => ['nullable', 'digits:12'],
            'esic_ip' => ['nullable', 'digits_between:10,17'],
        ], [
            'mobile.regex' => 'Enter a 10-digit mobile number.', 'whatsapp.regex' => 'Enter a 10-digit WhatsApp number.',
            'account_number.regex' => 'Enter the account number using digits only.', 'pan.regex' => 'Enter a 10-character PAN, e.g. ABCDE1234F.',
            'aadhaar.regex' => 'Enter the 12-digit Aadhaar number.', 'upi_id.regex' => 'Enter a UPI ID like name@bank.',
            'agency_id.required' => 'Choose the agency that employs this person.',
        ]);
        $this->checkPlacement($data);
        $agency = Agency::query()->find($data['agency_id']);
        // Reliever (Z Plus only; owner, 20 Dec 2026): works the others' off days, holds no place on the post, not paid or billed.
        $data['is_reliever'] = $agency?->isZplus() && $request->boolean('is_reliever');
        if ($request->has('pay_by_hand')) {
            $data['pay_by_hand'] = $request->boolean('pay_by_hand');   // payment: online (NEFT / SBI from the bank details) or by hand
        }
        if ($request->has('admin_charges')) {
            $data['admin_charges'] = number_format((float) ($data['admin_charges'] ?? 0), 2, '.', '');   // empty = 0 (owner, 21 Dec 2026)
        } else {
            unset($data['admin_charges']);
        }
        $this->checkSameAccount($request, $data, $employee);
        unset($data['confirm_same_account']);
        // No more staff on a post than sanctioned (owner, 22 Nov 2026); a reliever holds no place.
        if (! $data['is_reliever'] && \App\Services\Masters\PostCapacity::placing($employee, $data)) {
            app(\App\Services\Masters\PostCapacity::class)->assertRoom(Post::query()->findOrFail($data['post_id']), $employee,
                from: filled($data['joining_date'] ?? null) ? \Carbon\CarbonImmutable::parse($data['joining_date']) : null);
        }
        $data['ifsc'] = Ifsc::normalize($data['ifsc'] ?? null);
        if ($request->has('pay_by_neft')) {
            $data['pay_by_neft'] = $request->boolean('pay_by_neft');   // the employee form always sends it (hidden 0)
        }
        $data['pf_applicable'] = $request->boolean('pf_applicable');
        $data['esic_applicable'] = $request->boolean('esic_applicable');
        if ($request->has('statutory_form')) {
            $data['tds_applicable'] = $request->boolean('tds_applicable');   // the employee form always shows the TDS switch
        } elseif (! $employee) {
            $data['tds_applicable'] = false;                                  // new staff: TDS off unless switched on (owner, 22 Nov 2026)
        }

        // Sensitive numbers are never sent back to the browser; a blank field keeps what is stored.
        foreach (['account_number', 'aadhaar'] as $secret) {
            if (blank($data[$secret] ?? null)) {
                unset($data[$secret]);
            }
        }

        return $data;
    }

    /**
     * Same bank account on another employee of the agency (owner, 20 Dec 2026): one person may work on several projects
     * under different Employee IDs, only on security guard / sweeper (housekeeping) posts. There the user is warned with
     * where the account is used and must tick "Yes"; on other posts it is refused. The typed number is kept (encrypted, in
     * the session) so it need not be typed again after the warning.
     */
    private function checkSameAccount(Request $request, array &$data, ?Employee $employee): void
    {
        $key = 'same_account_pending';
        if (blank($data['account_number'] ?? null) && $request->boolean('confirm_same_account') && session()->has($key)) {
            $data['account_number'] = \Illuminate\Support\Facades\Crypt::decryptString(session()->pull($key));
        }
        $number = preg_replace('/\D/', '', (string) ($data['account_number'] ?? ''));
        if ($number === '') {
            return;
        }
        $others = \App\Services\Masters\SameAccount::find($number, (int) $data['agency_id'], $employee);
        if ($others->isEmpty()) {
            return;
        }
        $where = $others->map(fn (Employee $o) => $o->emp_code.' '.$o->name.' ('.($o->post?->designation ?? 'no post').', '.($o->post?->project?->code ?? 'no project').')')->implode('; ');
        $post = ! empty($data['post_id']) ? Post::query()->find($data['post_id']) : $employee?->post;
        if (! $post || ! \App\Services\Masters\SameAccount::allowedOn($post)) {
            throw ValidationException::withMessages(['account_number' => "This bank account is already used by {$where}. "
                .'The same account on two employees is allowed only on security guard and sweeper / housekeeping posts.']);
        }
        if (! $request->boolean('confirm_same_account')) {
            session()->put($key, \Illuminate\Support\Facades\Crypt::encryptString($number));
            throw ValidationException::withMessages(['same_account' => "Warning: this person is working in {$where} with the same bank account. "
                .'Do you want to add them for this project as well? Tick "Yes, add for this project too" and save again.']);
        }
        session()->forget($key);
    }

    /** "Send again" for a new employee that was returned or changed after sending. */
    public function sendForApproval(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        try {
            app(\App\Services\Approvals\StaffChanges::class)->sendNew($employee, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', 'Sent to the owner for approval.');
    }

    /** Super Admin: deletes an employee entered by mistake (no attendance, bills or letters) only when nothing depends on it (owner, 17 Nov 2026). */
    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('delete-masters');
        if ($why = \App\Support\SafeDelete::employee($employee)) {
            return back()->withErrors(['delete' => $why])->with('delete_fix', \App\Support\SafeDelete::fixes($employee));
        }
        $label = $employee->emp_code.' '.$employee->name;
        // A waiting approval of someone entered by mistake is closed, not left without its employee (owner, 23 Nov 2026).
        \App\Models\Approval::query()->where('employee_id', $employee->id)->where('status', 'pending')
            ->update(['status' => 'withdrawn', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'reason' => 'Employee deleted: entered by mistake']);
        foreach ($employee->documents as $doc) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($doc->path);
            $doc->delete();
        }
        // Letters made for this record go with it (owner, 8 Dec 2026); their numbers stay in the Activity log.
        $letters = \App\Models\GeneratedDocument::query()->where('documentable_type', Employee::class)->where('documentable_id', $employee->id);
        $letterNos = $letters->pluck('number')->filter()->implode(', ');
        $letters->delete();
        $employee->delete();
        \App\Support\Activity\Activity::log('deleted', null, [], "Employee deleted: {$label}".($letterNos !== '' ? " (letter(s) {$letterNos} removed with it)" : ''), section: 'Masters', label: $label);

        return redirect()->route($request->input('back') === 'approvals' ? 'approvals.index' : 'employees.index')->with('status', "Employee {$label} deleted.");
    }
}
