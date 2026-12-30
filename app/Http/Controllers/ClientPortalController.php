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

    /** Only these employee fields ever leave the database for a client viewer: no bank, Aadhaar, PAN, phone, address or pay. */
    public const STAFF_FIELDS = ['id', 'agency_id', 'client_id', 'post_id', 'emp_code', 'name', 'joining_date', 'exit_date', 'status', 'uan', 'esic_ip', 'is_reliever'];

    /** Approved (locked) attendance sheets of the client's projects. */
    private static function sheets(Client $client): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\AttendanceSheet::query()->where('status', 'locked')
            ->whereHas('project.contract', fn ($q) => $q->where('client_id', $client->id));
    }

    /** The login's own client; a login whose client is gone sees nothing. */
    public static function client(Request $request): Client
    {
        $id = $request->user()->client_id;
        $client = $id ? Client::query()->with('agency')->find($id) : null;
        abort_unless($client, 403, 'This login is not linked to a client. Ask the agency to check it.');

        return $client;
    }
}
