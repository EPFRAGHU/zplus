<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\GemContract;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client viewer portal (owner, 30 Dec 2026): read only, one client. Everything here is narrowed to the login's own client
 * (and, through AgencyScope, its agency). Step 1: who the login is for and the client's work orders and projects; staff,
 * attendance, bills and payments pages follow.
 */
class ClientPortalController extends Controller
{
    public function home(Request $request): View
    {
        $client = self::client($request);
        $contracts = GemContract::query()->where('client_id', $client->id)->with(['projects' => fn ($q) => $q->orderBy('name'), 'projects.incharge'])
            ->orderBy('contract_no')->get();

        return view('client.home', ['client' => $client, 'contracts' => $contracts]);
    }

    /**
     * Staff on post (owner, 30 Dec 2026): per work order, project and post the sanctioned places, filled and vacant, and
     * the people with Emp ID, designation, joining date, status, UAN and ESIC IP. Never bank, Aadhaar, PAN, phone,
     * address or pay. Tab "left": staff who left, with their last working day.
     */
    public function staff(Request $request): View
    {
        $client = self::client($request);
        $tab = $request->input('show') === 'left' ? 'left' : 'on_post';
        $contracts = GemContract::query()->where('client_id', $client->id)->orderBy('contract_no')
            ->with(['projects' => fn ($q) => $q->orderBy('name'), 'projects.posts' => fn ($q) => $q->orderBy('designation'),
                'projects.posts.employees' => fn ($q) => $q->select(self::STAFF_FIELDS)->orderBy('name')])->get();
        $today = now()->toDateString();
        $onPost = fn ($e) => in_array($e->status, ['active', 'notice'], true) && (! $e->exit_date || $e->exit_date->toDateString() >= $today);
        $left = fn ($e) => $e->exit_date !== null && ! $onPost($e);

        $posts = $contracts->flatMap(fn ($c) => $c->projects->flatMap(fn ($p) => $p->posts));
        $people = $posts->flatMap(fn ($post) => $post->employees);
        $kpis = ['posts' => $posts->count(), 'places' => $posts->sum(fn ($p) => $p->capacity()),
            'on_post' => $people->filter($onPost)->reject(fn ($e) => $e->is_reliever)->count(),
            'relievers' => $people->filter($onPost)->filter(fn ($e) => $e->is_reliever)->count(),
            'left' => $people->filter($left)->count()];
        $kpis['vacant'] = $posts->sum(fn ($p) => max(0, $p->capacity() - $p->employees->filter($onPost)->reject(fn ($e) => $e->is_reliever)->count()));

        return view('client.staff', ['client' => $client, 'contracts' => $contracts, 'tab' => $tab, 'kpis' => $kpis,
            'show' => $tab === 'left' ? $left : $onPost, 'onPost' => $onPost]);
    }

    /** Replacements on the client's posts: who left (last working day, reason) and who joined in their place. */
    public function replacements(Request $request): View
    {
        $client = self::client($request);
        $rows = \App\Models\PostReplacement::query()->whereHas('post.project.contract', fn ($q) => $q->where('client_id', $client->id))
            ->with(['post.project', 'oldEmployee' => fn ($q) => $q->select(self::STAFF_FIELDS), 'newEmployee' => fn ($q) => $q->select(self::STAFF_FIELDS)])
            ->orderByDesc('last_working_day')->get();

        return view('client.replacements', ['client' => $client, 'rows' => $rows]);
    }

    /** Approved (locked) attendance months of the client's projects. */
    public function attendance(Request $request): View
    {
        $client = self::client($request);
        $sheets = self::sheets($client)->with('project.contract')->withCount('entries')->withSum('entries', 'paid_days')->get()
            ->sortBy([fn ($a, $b) => strcmp($b->month->format('Y-m'), $a->month->format('Y-m')), fn ($a, $b) => strcmp($a->project->name, $b->project->name)])->values();

        return view('client.attendance', ['client' => $client, 'sheets' => $sheets, 'months' => $sheets->groupBy(fn ($s) => $s->month->format('Y-m'))]);
    }

    public function sheet(Request $request, int $sheet): View
    {
        $client = self::client($request);
        $sheet = self::sheets($client)->with(['project.contract', 'entries.employee' => fn ($q) => $q->select(self::STAFF_FIELDS)])->findOrFail($sheet);

        return view('client.sheet', ['client' => $client, 'sheet' => $sheet]);
    }

    /** The attendance certificate as the app makes it, without bank details. */
    public function certificate(Request $request, int $sheet): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $sheet = self::sheets($client)->with('entries.employee.post', 'project.contract.client', 'project.contract.agency')->findOrFail($sheet);

        return \App\Support\Documents\Document::respond('pdf.attendance-certificate', ['sheet' => $sheet, 'showBank' => false],
            'attendance-'.\App\Support\Codes::fileSafe($sheet->project->code).'-'.$sheet->month->format('Y-m').'.pdf', 'landscape');
    }

    /** The copy signed by the Project In-charge, when one was uploaded. */
    public function signed(Request $request, int $sheet): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $sheet = self::sheets($client)->findOrFail($sheet);
        abort_unless($sheet->certificate_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($sheet->certificate_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($sheet->certificate_path,
            'attendance-'.\App\Support\Codes::fileSafe($sheet->project->code).'-'.$sheet->month->format('Y-m').'-signed.'.pathinfo($sheet->certificate_path, PATHINFO_EXTENSION));
    }

    /**
     * Bills sent to the client (owner, 30 Dec 2026, step 3): tax invoices with their sub-bills, and direct bills (a bill that
     * is the tax invoice itself), each with what was received (approved payments) and what is still due. Drafts never.
     */
    public function bills(Request $request): View
    {
        $client = self::client($request);
        $taxes = \App\Models\TaxInvoice::query()->where('client_id', $client->id)->where('status', '!=', 'draft')
            ->with(['contract', 'subBills' => fn ($q) => $q->with('project:id,code,name,title')->orderBy('invoice_no')])->orderByDesc('month')->orderBy('number')->get();
        $status = $taxes->mapWithKeys(fn ($t) => [$t->id => \App\Services\Payments\TaxPaymentStatus::for($t, approvedOnly: true)]);
        $direct = self::sentBills($client)->where('direct', true)->with('project:id,code,name,title', 'contract')->orderByDesc('month')->orderBy('invoice_no')->get();
        $receipts = app(\App\Services\Payments\Receipts::class);
        $directDue = $direct->mapWithKeys(function ($b) use ($receipts) {
            $due = $b->status === 'paid' ? 0.0 : max(0.0, (float) \App\Support\Exact::money($receipts->outstanding($b)));

            return [$b->id => ['due' => $due, 'got' => (float) \App\Support\Exact::money($receipts->settled($b))]];
        });
        $months = $taxes->map(fn ($t) => $t->month->format('Y-m'))->merge($direct->map(fn ($b) => $b->month->format('Y-m')))->unique()->sortDesc()->values();
        $kpis = ['billed' => $taxes->sum(fn ($t) => (float) $t->rounded_total) + $direct->sum(fn ($b) => (float) $b->rounded_total),
            'received' => $status->sum('got') + $status->sum('deducted') + $directDue->sum('got'),
            'due' => $status->sum('due') + $directDue->sum('due'),
            'count' => $taxes->count() + $direct->count()];

        return view('client.bills', compact('client', 'taxes', 'status', 'direct', 'directDue', 'months', 'kpis'));
    }

    /** A sent tax invoice's PDF: the DSC-signed copy when one was uploaded after its last change, else made now. */
    public function taxPdf(Request $request, int $tax): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $t = \App\Models\TaxInvoice::query()->where('client_id', $client->id)->where('status', '!=', 'draft')->findOrFail($tax);

        return self::file(app(\App\Services\Billing\DocumentFiles::class)->taxInvoice($t));
    }

    public function paymentStatus(Request $request, int $tax): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $t = \App\Models\TaxInvoice::query()->where('client_id', $client->id)->where('status', '!=', 'draft')->with('agency', 'client', 'contract', 'subBills.project')->findOrFail($tax);
        $t->setRelation('subBills', $t->subBills->sortBy('id')->values());

        return \App\Support\Documents\Document::respond('pdf.tax-payment-status', ['tax' => $t, 'agency' => $t->agency, 'client' => $t->client,
            's' => \App\Services\Payments\TaxPaymentStatus::for($t, approvedOnly: true)], 'payment-status-'.str_replace('/', '-', $t->number).'.pdf', 'landscape');
    }

    /** A sent sub-bill's (or direct bill's) PDF: the DSC-signed copy when uploaded after its last change, else made now. */
    public function billPdf(Request $request, int $bill): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $b = self::sentBills($client)->findOrFail($bill);
        if ($b->direct) {
            $signed = \App\Models\SignedDocument::latestFor('sub_bill', invoiceId: $b->id);
            $files = app(\App\Services\Billing\DocumentFiles::class);

            return self::file($files->isSigned($signed, $b->updated_at)
                ? ['name' => \App\Support\Codes::fileSafe($b->invoice_no).'.pdf', 'data' => \Illuminate\Support\Facades\Storage::disk('local')->get($signed->path)]
                : ['name' => \App\Support\Codes::fileSafe($b->invoice_no).'.pdf', 'data' => \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.direct-bill', InvoiceController::pdfData($b))->setPaper('a4')->output()]);
        }

        return self::file(app(\App\Services\Billing\DocumentFiles::class)->subBill($b));
    }

    /** Monthly papers the client may see (owner, 30 Dec 2026, step 4): never the salary proof (bank details) or "other". */
    public const PAPER_KINDS = ['epf_challan', 'esi_challan', 'logbook', 'feedback'];

    /** EPF / ESIC challans, logbooks and feedback forms of the client's work orders, month by month. */
    public function papers(Request $request): View
    {
        $client = self::client($request);
        $papers = self::papersOf($client)->with('contract:id,contract_no,contract_type')->orderByDesc('month')->orderBy('gem_contract_id')->orderBy('kind')->get();

        return view('client.papers', ['client' => $client, 'months' => $papers->groupBy(fn ($p) => $p->month->format('Y-m'))]);
    }

    public function paper(Request $request, int $paper): \Symfony\Component\HttpFoundation\Response
    {
        $client = self::client($request);
        $p = self::papersOf($client)->findOrFail($paper);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($p->path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($p->path, $p->original_name);
    }

    private static function papersOf(Client $client): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\MonthlyPaper::query()->whereIn('kind', self::PAPER_KINDS)
            ->whereHas('contract', fn ($q) => $q->where('client_id', $client->id));
    }

    /** Sub-bills sent to the client (never drafts). */
    private static function sentBills(Client $client): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Invoice::query()->whereIn('status', ['approved', 'submitted', 'paid'])
            ->whereHas('contract', fn ($q) => $q->where('client_id', $client->id));
    }

    private static function file(array $f): \Symfony\Component\HttpFoundation\Response
    {
        return response($f['data'], 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$f['name'].'"']);
    }

    /** Only these employee fields ever leave the database for a client viewer: no bank, Aadhaar, PAN, phone, address or pay. */
    public const STAFF_FIELDS = ['id', 'agency_id', 'client_id', 'post_id', 'emp_code', 'name', 'joining_date', 'exit_date', 'status', 'uan', 'esic_ip', 'is_reliever'];

    /** Approved (locked) attendance sheets of the client's projects. */
    private static function sheets(Client $client): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\AttendanceSheet::query()->where('status', 'locked')
            ->whereHas('project.contract', fn ($q) => $q->where('client_id', $client->id));
    }

    /**
     * The client this login is looking at now: one of its linked client records (users.client_id); a login with no
     * linked client left sees nothing.
     */
    public static function client(Request $request): Client
    {
        $user = $request->user();
        $links = self::links($user);
        if (! in_array((int) $user->client_id, $links, true)) {
            abort_if($links === [], 403, 'This login is not linked to a client. Ask the agency to check it.');
            self::look($user, $links[0]);   // its client was removed: move to the next one it may see
        }
        $client = Client::query()->with('agency')->find($user->client_id);
        abort_unless($client, 403, 'This login is not linked to a client. Ask the agency to check it.');

        return $client;
    }

    /** Switch to another linked client record, e.g. from SWACHHA's ICMR to Z Plus's ICMR (owner, 30 Dec 2026). */
    public function switch(Request $request): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        $to = $request->integer('client');
        abort_unless(in_array($to, self::links($user), true), 404);
        self::look($user, $to);
        $name = \App\Support\Agency\AgencyContext::unscoped(fn () => Client::query()->with('agency')->find($to));
        \App\Support\Activity\Activity::log('viewed', $user, [], 'Client view: switched to '.$name?->name.' ('.$name?->agency?->name.')', section: 'Client view', label: $user->email);

        return redirect()->route('client.home')->with('status', 'Now showing '.$name?->name.' · staff supplied by '.$name?->agency?->name.'.');
    }

    /** Ids of the client records this login is linked to, across both companies. */
    public static function links(\App\Models\User $user): array
    {
        return \App\Support\Agency\AgencyContext::unscoped(fn () => $user->clients()->orderBy('clients.id')->pluck('clients.id')->map(fn ($i) => (int) $i)->all());
    }

    /** The linked clients with their company, for the switcher. */
    public static function linkedClients(\App\Models\User $user): \Illuminate\Support\Collection
    {
        return \App\Support\Agency\AgencyContext::unscoped(fn () => $user->clients()->with('agency')->orderBy('name')->get());
    }

    private static function look(\App\Models\User $user, int $clientId): void
    {
        $agency = \App\Support\Agency\AgencyContext::unscoped(fn () => Client::query()->whereKey($clientId)->value('agency_id'));
        $user->forceFill(['client_id' => $clientId, 'agency_id' => $agency])->saveQuietly();
    }

}
