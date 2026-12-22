<?php

namespace App\Http\Controllers;

use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Services\Approvals\Approvals;
use App\Services\Payments\PaymentReports;
use App\Services\Payments\Receipts;
use App\Support\Activity\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payments received from the client (owner, 22 Nov 2026): receipts (UTR / cheque, dates, account, advice) split over the
 * sub-bills they pay with the client's TDS / GST TDS / other deductions; outstanding and TDS registers with Excel and PDF.
 */
class PaymentReceiptController extends Controller
{
    public const TABS = ['clients' => 'Client-wise', 'workorder' => 'Work order-wise', 'receipts' => 'Receipts', 'month' => 'Paid / pending', 'outstanding' => 'Outstanding', 'tds' => 'TDS & GST TDS'];

    public function index(Request $request, PaymentReports $reports): View|RedirectResponse
    {
        Gate::authorize('billing');
        // The left menu opens the page as it was last left - tab, client, bill month, work order, dates (owner, 10 Dec 2026);
        // kept per company for this sign-in only. A plain /payments link still shows everything and keeps the last choice.
        $key = 'payments.last.'.\App\Support\Agency\AgencyContext::id();
        if ($request->boolean('last')) {
            $last = (array) $request->session()->get($key, []);

            return $last ? redirect()->route('payments.index', $last) : redirect()->route('payments.index');
        }
        $keep = array_filter($request->only(['tab', 'from', 'to', 'contract', 'client', 'month', 'status', 'pending', 'project', 'pi', 'post', 'q']), fn ($v) => $v !== null && $v !== '');
        if ($keep) {
            $request->session()->put($key, $keep);
        }
        $f = $this->filters($request);
        $reports->narrow($f['projects'], $f['ref']);
        $receipts = $reports->receipts($f['from'], $f['to'], $f['contract']?->id, $f['client']?->id, $f['month']);
        $approvedLines = $receipts->where('status', 'approved')->flatMap->lines;

        return view('payments.index', $f + [
            'allReceipts' => $receipts,
            'receipts' => $this->byStatus($receipts, $f, $reports),
            'outstanding' => $reports->outstanding($f['contract']?->id, $f['client']?->id, $f['month']),
            'byClient' => $f['tab'] === 'clients' ? $reports->clients($f['month'], $f['client']?->id ?? $f['contract']?->client_id, $f['contract']?->id) : null,
            'byWorkOrder' => $f['tab'] === 'workorder' ? $reports->workOrders($f['month'], $f['client']?->id, $f['contract']?->id) : null,
            'monthStatus' => $f['tab'] === 'month' ? $reports->monthStatus($f['month'], $f['client']?->id, $f['contract']?->id) : null,
            'clients' => \App\Models\Client::query()->with('agency:id,code')->orderBy('name')->get(['id', 'name', 'agency_id']),
            'months' => \App\Models\Invoice::query()->whereIn('status', ['approved', 'submitted', 'paid'])->distinct()->orderByDesc('month')->pluck('month')
                ->map(fn ($m) => \Carbon\CarbonImmutable::parse($m)->format('Y-m'))->unique()->values(),
            'tds' => $f['tab'] === 'tds' ? $reports->tds($f['from'], $f['to'], $f['contract']?->id, $request->boolean('pending')) : collect(),
            'kpi' => PaymentReports::lineTotals($approvedLines) + ['waiting' => PaymentReceipt::query()->where('status', 'pending')
                ->when($f['contract'], fn ($q, $c) => $q->where('gem_contract_id', $c->id))->count()],
            'contracts' => GemContract::query()->with('client:id,name,short_code', 'agency:id,code')->orderBy('contract_no')->get(['id', 'contract_no', 'agency_id', 'client_id']),
            'projectOptions' => \App\Models\Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name', 'pi_name']),
            'tabs' => self::TABS,
        ]);
    }

    public function create(Request $request, Receipts $receipts): View
    {
        Gate::authorize('billing');
        $contract = $request->integer('contract') ? GemContract::query()->with('agency', 'client')->findOrFail($request->integer('contract')) : null;

        return $this->form(new PaymentReceipt(['mode' => 'neft', 'credit_date' => now()->toDateString()]), $contract, $receipts, (array) $request->input('bills', []));
    }

    public function store(Request $request, Receipts $receipts): RedirectResponse
    {
        Gate::authorize('billing');
        $contract = GemContract::query()->findOrFail($request->integer('gem_contract_id'));
        $lines = $this->lines($request);
        $request->validate(['advice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);
        // Each ticked row has its own mode, UTR / cheque and dates (owner, 22 Dec 2026: different NEFTs and RTGSs with
        // different dates for one tax invoice); rows with the same reference make one payment = one bank credit.
        $groups = $this->groups($request, $lines);
        if (is_string($groups)) {
            return back()->withInput()->withErrors(['receipt' => $groups]);
        }
        try {
            $saved = DB::transaction(fn () => array_map(fn (array $g) => $receipts->save(null, $contract, $g['data'], $g['lines'], $request->user(), $request->file('advice')), $groups));
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['receipt' => (count($groups) > 1 ? 'Nothing was saved. ' : '').$e->getMessage()]);
        }
        $refs = collect($saved)->map(fn (PaymentReceipt $r) => $r->utr_no ? 'UTR '.$r->utr_no : ($r->cheque_no ? 'cheque '.$r->cheque_no : null))->filter()->implode(', ');

        if ($request->boolean('next')) {
            // Next NEFT: tick the sub-bills of this work order that still have something due (pending entries counted).
            $still = $receipts->openBills($contract)->filter(fn (Invoice $b) => $receipts->outstanding($b, true)->isGreaterThan(\App\Support\Exact::of(Receipts::TOLERANCE)))
                ->pluck('id')->values()->all();

            return redirect()->route('payments.create', ['contract' => $contract->id, 'bills' => $still])
                ->with('status', (count($saved) > 1 ? count($saved).' payments saved' : 'Payment saved').($refs ? ' ('.$refs.')' : '').'. Now enter the next NEFT: its own UTR, dates and amount.');
        }
        if (count($saved) > 1) {
            return redirect()->route('payments.index', ['status' => 'pending', 'contract' => $contract->id])
                ->with('status', count($saved).' payments saved ('.$refs.'), one per bank credit. Each waits for a Super Admin (not you) to approve it; then the sub-bills it settles in full turn Paid.');
        }

        return redirect()->route('payments.show', $saved[0])->with('status', 'Payment saved. A Super Admin (not you) approves it; then the sub-bills it settles in full turn Paid.');
    }

    /**
     * Ticked rows grouped into payments by mode + UTR / cheque number (spaces and capitals ignored). A row's own bank
     * fields win; empty ones take the boxes at the top ("Fill all ticked rows"). Each group is checked with the same
     * rules as one payment; its amount = what its rows received (or the amount typed, when there is one payment).
     *
     * @return list<array{data: array, lines: array}>|string  the groups, or an error message
     */
    private function groups(Request $request, array $lines): array|string
    {
        $request->validate(['lines.*.mode' => ['nullable', Rule::in(array_keys(PaymentReceipt::MODES))], 'lines.*.ref' => ['nullable', 'string', 'max:40'],
            'lines.*.ref_date' => ['nullable', 'date'], 'lines.*.credit_date' => ['nullable', 'date']]);
        $top = fn (string $k) => trim((string) $request->input($k)) ?: null;
        $cheque = fn (string $mode) => in_array($mode, ['cheque', 'dd'], true);
        $names = Invoice::query()->whereIn('id', array_keys($lines))->pluck('invoice_no', 'id');
        $groups = [];
        foreach ($lines as $id => $l) {
            $mode = trim((string) ($l['mode'] ?? '')) ?: ($top('mode') ?? 'neft');
            $ref = trim((string) ($l['ref'] ?? '')) ?: $top($cheque($mode) ? 'cheque_no' : 'utr_no');
            $refDate = trim((string) ($l['ref_date'] ?? '')) ?: $top($cheque($mode) ? 'cheque_date' : 'transfer_date');
            $credit = trim((string) ($l['credit_date'] ?? '')) ?: $top('credit_date');
            $key = $mode.'|'.strtoupper((string) preg_replace('/\s+/', '', (string) $ref));
            $bank = $cheque($mode) ? ['mode' => $mode, 'cheque_no' => $ref, 'cheque_date' => $refDate, 'cheque_bank' => $top('cheque_bank')]
                : ['mode' => $mode, 'utr_no' => $ref, 'transfer_date' => $refDate];
            $bank['credit_date'] = $credit;
            $bill = $names[$id] ?? 'a sub-bill';
            if (isset($groups[$key])) {
                $was = $groups[$key]['data'];
                foreach (['transfer_date' => ($cheque($mode) ? 'cheque' : strtoupper($mode)).' date', 'cheque_date' => 'cheque date', 'credit_date' => 'credit date'] as $f => $label) {
                    if (array_key_exists($f, $bank) && (string) $was[$f] !== (string) $bank[$f]) {
                        return "{$ref} has two different {$label}s ({$groups[$key]['bills'][0]} and {$bill}). One UTR / cheque is one bank credit with one date: correct the row.";
                    }
                }
                $groups[$key]['lines'][$id] = $l;
                $groups[$key]['bills'][] = $bill;
            } else {
                $groups[$key] = ['data' => $bank, 'lines' => [$id => $l], 'bills' => [$bill]];
            }
        }
        $typed = $top('amount');
        $out = [];
        foreach (array_values($groups) as $g) {
            $sum = array_reduce($g['lines'], fn ($c, $l) => $c->plus(\App\Support\Exact::of(number_format((float) ($l['received'] ?? 0), 2, '.', ''))), \App\Support\Exact::zero());
            $data = $g['data'] + ['bank_account' => $top('bank_account'), 'remarks' => $top('remarks'),
                'amount' => count($groups) === 1 && $typed !== null ? $typed : \App\Support\Exact::money($sum)];
            [$rules, $messages] = $this->rules();
            $check = \Illuminate\Support\Facades\Validator::make($data, $rules, $messages);
            if ($check->fails()) {
                $prefix = count($groups) > 1 ? implode(', ', $g['bills']).': ' : '';
                throw \Illuminate\Validation\ValidationException::withMessages(collect($check->errors()->messages())->map(fn ($m) => $prefix.$m[0])->all());
            }
            $out[] = ['data' => $check->validated(), 'lines' => $g['lines']];
        }

        return $out === [] ? 'Tick at least one sub-bill and enter what was received for it.' : $out;
    }

    public function show(PaymentReceipt $receipt, Receipts $receipts): View
    {
        Gate::authorize('billing');
        $receipt->load('lines.invoice.project', 'lines.invoice.taxInvoice', 'contract', 'agency', 'client', 'enteredBy', 'approvedBy');

        return view('payments.show', ['receipt' => $receipt, 'receipts' => $receipts, 'canApprove' => Approvals::canApprove(request()->user()) && $receipt->entered_by !== request()->user()->id,
            'totals' => PaymentReports::lineTotals($receipt->lines)]);
    }

    public function edit(PaymentReceipt $receipt, Receipts $receipts): View|RedirectResponse
    {
        Gate::authorize('billing');
        if ($receipt->status === 'approved') {
            return redirect()->route('payments.show', $receipt)->withErrors(['receipt' => 'This receipt is approved, so it cannot be changed. A Super Admin can delete it, then enter it again.']);
        }

        return $this->form($receipt->load('lines'), $receipt->contract()->with('agency', 'client')->first(), $receipts, []);
    }

    public function update(Request $request, PaymentReceipt $receipt, Receipts $receipts): RedirectResponse
    {
        Gate::authorize('billing');
        try {
            $receipts->save($receipt, $receipt->contract, $this->validated($request), $this->lines($request), $request->user(), $request->file('advice'));
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['receipt' => $e->getMessage()]);
        }

        return redirect()->route('payments.show', $receipt)->with('status', 'Payment changed. It waits for a Super Admin\'s approval again.');
    }

    public function approve(Request $request, PaymentReceipt $receipt, Receipts $receipts): RedirectResponse
    {
        Gate::authorize('billing');
        try {
            $notes = $receipts->approve($receipt, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment approved.'.($notes ? ' '.ucfirst(implode('; ', $notes)).'.' : ' No sub-bill is paid in full yet.'));
    }

    public function sendBack(Request $request, PaymentReceipt $receipt, Receipts $receipts): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Write why it is returned.']);
        try {
            $receipts->sendBack($receipt, $request->user(), $data['note']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment returned to Accounts to correct.');
    }

    /**
     * Super Admin: any receipt. Accounts makers (owner, 7 Dec 2026): a receipt not yet approved (waiting or returned),
     * with remarks; an approved one stays with the Super Admins.
     */
    public function destroy(Request $request, PaymentReceipt $receipt, Receipts $receipts): RedirectResponse
    {
        $superAdmin = Gate::allows('delete-records');
        abort_unless($superAdmin || (Gate::allows('maker-change') && $receipt->status !== 'approved'), 403);
        $reason = trim((string) $request->input('reason'));
        if (! $superAdmin && mb_strlen($reason) < 5) {
            return back()->withErrors(['receipt' => 'Write why the payment entry is deleted (at least 5 letters).']);
        }
        $label = $receipt->label();
        $notes = $receipts->delete($receipt);
        if ($reason !== '') {
            \App\Support\Activity\Activity::log('deleted', null, [], "Payment deleted: {$label}. Reason: ".mb_substr($reason, 0, 300), section: 'Payments received', label: $label);
        }

        return redirect()->route('payments.index')->with('status', "Payment deleted: {$label}.".($notes ? ' '.ucfirst(implode('; ', $notes)).'.' : ''));
    }

    /** Maker: takes back a payment waiting for approval, with remarks, to correct it (owner, 7 Dec 2026). */
    public function pullBack(Request $request, PaymentReceipt $receipt, Receipts $receipts): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate(['remarks' => ['required', 'string', 'min:5', 'max:450']],
            ['remarks.required' => 'Write why it is pulled back.', 'remarks.min' => 'Write why it is pulled back.']);
        try {
            $receipts->pullBack($receipt, $request->user(), trim($data['remarks']));
        } catch (RuntimeException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment pulled back. Correct it with Edit and save: it then waits for a Super Admin\'s approval again.');
    }

    public function advice(PaymentReceipt $receipt): Response
    {
        Gate::authorize('billing');
        abort_unless($receipt->advice_path && Storage::disk('local')->exists($receipt->advice_path), 404);

        return Storage::disk('local')->response($receipt->advice_path, $receipt->advice_name);
    }

    /** Ticks: TDS seen in Form 16A / 26AS, GST TDS accepted in GSTR-7A (approved receipts). */
    public function checks(Request $request, PaymentReceipt $receipt): RedirectResponse
    {
        Gate::authorize('billing');
        abort_unless($receipt->status === 'approved', 404);
        $data = $request->validate(['form16a' => ['array'], 'form16a.*' => ['integer'], 'gstr7a' => ['array'], 'gstr7a.*' => ['integer']]);
        foreach ($receipt->lines as $line) {
            $line->update(['form16a_seen' => in_array($line->id, $data['form16a'] ?? [], false), 'gstr7a_accepted' => in_array($line->id, $data['gstr7a'] ?? [], false)]);
        }

        return back()->with('status', 'TDS ticks saved.');
    }

    public function export(Request $request, string $tab, string $format, PaymentReports $reports): Response
    {
        Gate::authorize('billing');
        abort_unless(isset(self::TABS[$tab]) && in_array($format, ['xlsx', 'pdf'], true), 404);
        $f = $this->filters($request);
        $reports->narrow($f['projects'], $f['ref']);
        $data = match ($tab) {
            'clients' => $reports->clients($f['month'], $f['client']?->id ?? $f['contract']?->client_id, $f['contract']?->id),
            'workorder' => $reports->workOrders($f['month'], $f['client']?->id, $f['contract']?->id),
            'receipts' => $this->byStatus($reports->receipts($f['from'], $f['to'], $f['contract']?->id, $f['client']?->id, $f['month']), $f, $reports),
            'month' => $reports->monthStatus($f['month'], $f['client']?->id, $f['contract']?->id),
            'outstanding' => $reports->outstanding($f['contract']?->id, $f['client']?->id, $f['month']),
            'tds' => $reports->tds($f['from'], $f['to'], $f['contract']?->id, $request->boolean('pending')),
        };
        $period = in_array($tab, ['month', 'workorder', 'clients'], true) ? ($f['month'] ? 'bills of '.CarbonImmutable::parse($f['month'].'-01')->format('F Y') : 'all months').($f['client'] ? ' – '.$f['client']->name : '')
            : ($tab === 'outstanding' ? 'as on '.now()->timezone('Asia/Kolkata')->format('d.m.Y') : $f['from']->format('d.m.Y').' to '.$f['to']->format('d.m.Y'));
        $title = ['clients' => 'Payments client-wise', 'workorder' => 'Payments work order-wise', 'receipts' => 'Payments received', 'month' => 'Paid and pending sub-bills', 'outstanding' => 'Outstanding sub-bills', 'tds' => 'TDS and GST TDS deducted'][$tab];
        $file = \Illuminate\Support\Str::slug($title).'-'.(in_array($tab, ['month', 'workorder', 'clients'], true) ? ($f['month'] ?? 'all-months') : ($tab === 'outstanding' ? now()->format('Y-m-d') : $f['from']->format('Y-m-d').'-to-'.$f['to']->format('Y-m-d')));
        Activity::log('downloaded', null, [], "{$title} {$period} (".strtoupper($format).')', section: 'Payments received');
        [$head, $rows, $foot] = $this->table($tab, $data);

        if ($format === 'pdf') {
            return \App\Support\Documents\Document::respond('pdf.payments-register', ['title' => $title, 'period' => $period, 'contract' => $f['contract'], 'head' => $head, 'rows' => $rows, 'foot' => $foot,
                'agency' => $f['contract']?->agency ?? \App\Support\Agency\AgencyContext::agency()], $file.'.pdf', 'landscape');
        }
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle(mb_substr($title, 0, 31));
        $text = fn (int $c, int $r, $v) => $ws->setCellValueExplicit([$c, $r], (string) $v, DataType::TYPE_STRING);
        $text(1, 1, $title.' – '.$period.($f['contract'] ? ' – work order '.$f['contract']->contract_no : ''));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        foreach (array_keys($head) as $i => $h) {
            $text($i + 1, 3, $h);
        }
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($head));
        $ws->getStyle("A3:{$last}3")->getFont()->setBold(true);
        $ws->getStyle("A3:{$last}3")->getFill()->setFillType('solid')->getStartColor()->setRGB('DCE6F5');
        $r = 4;
        foreach (array_merge($rows, $foot ? [$foot] : []) as $row) {
            foreach (array_values($row) as $i => $v) {
                $kind = array_values($head)[$i];
                $kind === 'money' && $v !== '' ? $ws->setCellValueExplicit([$i + 1, $r], $v, DataType::TYPE_NUMERIC) : $text($i + 1, $r, $v);
                if ($kind === 'money') {
                    $ws->getStyle([$i + 1, $r])->getNumberFormat()->setFormatCode('#,##0.00');
                }
            }
            $r++;
        }
        if ($foot) {
            $ws->getStyle('A'.($r - 1).":{$last}".($r - 1))->getFont()->setBold(true);
        }
        foreach (range(1, count($head)) as $i) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $file.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Heading => kind ('text' | 'money'), rows and the total row of a register. */
    private function table(string $tab, $data): array
    {
        $m = fn ($v) => number_format((float) $v, 2, '.', '');
        if ($tab === 'receipts') {
            $head = ['Credit date' => 'text', 'Agency' => 'text', 'Work order' => 'text', 'Mode' => 'text', 'UTR / cheque no.' => 'text', 'Transfer / cheque date' => 'text',
                'Account credited' => 'text', 'Sub-bills' => 'text', 'Bill amount' => 'money', 'TDS' => 'money', 'GST TDS' => 'money', 'Other deduction' => 'money', 'Received' => 'money', 'Status' => 'text'];
            $rows = [];
            foreach ($data as $r) {
                $t = PaymentReports::lineTotals($r->lines);
                $rows[] = [$r->credit_date->format('d.m.Y'), $r->agency?->code, $r->contract?->contract_no, PaymentReceipt::MODES[$r->mode] ?? $r->mode, $r->reference(),
                    ($r->transfer_date ?? $r->cheque_date)?->format('d.m.Y') ?? '', (string) $r->bank_account, $r->lines->map(fn ($l) => $l->invoice?->invoice_no)->implode(', '),
                    $t['bill_amount'], $t['tds_it'], $m((float) $t['tds_cgst'] + (float) $t['tds_sgst'] + (float) $t['tds_igst']), $t['other_deduction'], $t['received'], PaymentReceipt::STATUSES[$r->status] ?? $r->status];
            }
            $ok = $data->where('status', 'approved');
            $t = PaymentReports::lineTotals($ok->flatMap->lines);
            $foot = ['Total of approved ('.$ok->count().')', '', '', '', '', '', '', '', $t['bill_amount'], $t['tds_it'], $m((float) $t['tds_cgst'] + (float) $t['tds_sgst'] + (float) $t['tds_igst']), $t['other_deduction'], $t['received'], ''];

            return [$head, $rows, $foot];
        }
        if ($tab === 'clients') {
            $head = ['Client' => 'text', 'Work orders' => 'text', 'Sub-bills' => 'text', 'Billed (due)' => 'money', 'Received' => 'money', 'TDS' => 'money',
                'GST TDS' => 'money', 'Other deduction' => 'money', 'Pending' => 'money', 'Waiting for approval' => 'money', 'Paid / not paid' => 'text', '% settled' => 'text'];
            $row = fn ($c, string $name) => [$name, (string) $c['work_orders'], (string) $c['sub_bills'], $c['billed'], $c['received'], $c['tds'], $c['gst_tds'], $c['other'],
                $c['due'], $c['waiting'], $c['paid'].' / '.$c['open'], $c['percent'].'%'];
            $name = fn ($c) => match ($data['level']) {
                'clients' => (string) $c['client']?->name,
                'workorders' => (string) $c['contract']?->contract_no,
                default => $c['bill']->invoice_no.' ('.$c['bill']->month->format('M Y').')',
            };
            $head = array_merge([['clients' => 'Client', 'workorders' => 'Work order', 'subbills' => 'Sub-bill'][$data['level']] => 'text'], array_slice($head, 1, null, true));
            $rows = $data['items']->map(fn ($c) => $row($c + ['work_orders' => $c['work_orders'] ?? 1, 'sub_bills' => $c['sub_bills'] ?? 1], $name($c)))->all();

            return [$head, $rows, $row($data['total'], 'Total')];
        }
        if ($tab === 'workorder') {
            $head = ['Agency' => 'text', 'Client' => 'text', 'Work order' => 'text', 'Sub-bill no.' => 'text', 'Project' => 'text', 'Month' => 'text', 'Bill date' => 'text',
                'Bill amount' => 'money', 'TDS' => 'money', 'GST TDS' => 'money', 'Other deduction' => 'money', 'Received' => 'money', 'Still due' => 'money', 'Status' => 'text', 'Payments (date · UTR / cheque · amount)' => 'text'];
            $rows = [];
            foreach ($data['groups'] as $g) {
                foreach ($g['rows'] as $r) {
                    $b = $r['bill'];
                    $rows[] = [$b->contract?->agency?->code, $b->contract?->client?->name, $b->contract?->contract_no, $b->invoice_no, $b->project?->code, $b->month->format('M Y'),
                        $b->invoice_date?->format('d.m.Y') ?? '', $r['billed'], $r['tds'], $r['gst_tds'], $r['other'], $r['received'], $r['due'], PaymentReports::STATES[$r['state']],
                        $r['payments']->map(fn ($p) => $p['date']?->format('d.m.Y').' · '.$p['ref'].' · '.$m($p['received']).($p['approved'] ? '' : ' (waiting)'))->implode('; ')];
                }
                $t = $g['total'];
                $rows[] = ['', '', 'Total '.$g['contract']?->contract_no.' ('.$g['rows']->count().' sub-bills)', '', '', '', '', $t['billed'], $t['tds'], $t['gst_tds'], $t['other'], $t['received'], $t['due'], '', ''];
            }
            $t = $data['total'];

            return [$head, $rows, ['Grand total', '', '', '', '', '', '', $t['billed'], $t['tds'], $t['gst_tds'], $t['other'], $t['received'], $t['due'], '', '']];
        }
        if ($tab === 'month') {
            $head = ['Client' => 'text', 'Agency' => 'text', 'Work order' => 'text', 'Sub-bill no.' => 'text', 'Month' => 'text', 'Bill date' => 'text', 'Tax invoice' => 'text',
                'Bill amount' => 'money', 'Received + deducted' => 'money', 'Still due' => 'money', 'Status' => 'text', 'Last credit' => 'text'];
            $rows = $data['rows']->map(fn ($r) => [$r['bill']->contract?->client?->name, $r['bill']->contract?->agency?->code, $r['bill']->contract?->contract_no, $r['bill']->invoice_no,
                $r['bill']->month->format('M Y'), $r['bill']->invoice_date?->format('d.m.Y') ?? '', (string) $r['bill']->taxInvoice?->number, $r['billed'], $r['settled'], $r['due'],
                PaymentReports::STATES[$r['state']], $r['last_credit'] ? CarbonImmutable::parse($r['last_credit'])->format('d.m.Y') : ''])->all();

            return [$head, $rows, ['Total ('.count($rows).' sub-bills)', '', '', '', '', '', '', $data['total']['billed'], $data['total']['settled'], $data['total']['due'], '', '']];
        }
        if ($tab === 'outstanding') {
            $head = ['Agency' => 'text', 'Work order' => 'text', 'Sub-bill no.' => 'text', 'Month' => 'text', 'Bill date' => 'text', 'Days' => 'text', 'Age' => 'text',
                'Bill amount' => 'money', 'Received + deducted' => 'money', 'Still due' => 'money'];
            $rows = $data['rows']->map(fn ($r) => [$r['bill']->contract?->agency?->code, $r['bill']->contract?->contract_no, $r['bill']->invoice_no, $r['bill']->month->format('M Y'),
                $r['bill']->invoice_date?->format('d.m.Y') ?? '', (string) $r['days'], PaymentReports::AGES[$r['age']], $r['billed'], $r['settled'], $r['due']])->all();

            return [$head, $rows, ['Total ('.count($rows).' sub-bills)', '', '', '', '', '', '', $data['total']['billed'], $data['total']['settled'], $data['total']['due']]];
        }
        $head = ['Credit date' => 'text', 'Agency' => 'text', 'Work order' => 'text', 'UTR / cheque no.' => 'text', 'Sub-bill no.' => 'text', 'Before GST' => 'money',
            'TDS (income tax)' => 'money', 'CGST TDS' => 'money', 'SGST TDS' => 'money', 'IGST TDS' => 'money', 'Form 16A / 26AS seen' => 'text', 'GSTR-7A accepted' => 'text'];
        $rows = $data->map(fn ($l) => [$l->receipt->credit_date->format('d.m.Y'), $l->receipt->agency?->code, $l->receipt->contract?->contract_no, $l->receipt->reference(), $l->invoice?->invoice_no,
            (string) $l->taxable, (string) $l->tds_it, (string) $l->tds_cgst, (string) $l->tds_sgst, (string) $l->tds_igst, $l->form16a_seen ? 'Yes' : 'No', $l->gstr7a_accepted ? 'Yes' : 'No'])->all();
        $t = PaymentReports::lineTotals($data);

        return [$head, $rows, ['Total ('.count($rows).')', '', '', '', '', $t['taxable'], $t['tds_it'], $t['tds_cgst'], $t['tds_sgst'], $t['tds_igst'], '', '']];
    }

    private function form(PaymentReceipt $receipt, ?GemContract $contract, Receipts $receipts, array $preselect): View
    {
        $bills = $contract ? $receipts->openBills($contract, $receipt->exists ? $receipt : null) : collect();
        $lines = $receipt->exists ? $receipt->lines->keyBy('invoice_id') : collect();
        $rows = $bills->map(function (Invoice $b) use ($receipts, $receipt, $lines) {
            $line = $lines->get($b->id);

            return ['bill' => $b, 'due' => \App\Support\Exact::money($receipts->outstanding($b, true, $receipt->id)), 'line' => $line,
                'values' => $line ? $line->only(['tds_it', 'tds_cgst', 'tds_sgst', 'tds_igst', 'other_deduction', 'received', 'other_reason']) : $receipts->expected($b, $receipt->id)];
        });
        // Sub-bills of the same months already paid in full (or fully entered, waiting for approval) are shown locked,
        // with the payments that settled them, and earlier payments are listed under part-paid rows (owner, 22 Dec 2026).
        $settled = collect();
        if ($contract && $bills->isNotEmpty()) {
            $settled = Invoice::query()->where('gem_contract_id', $contract->id)->with('project:id,code,name')
                ->whereIn('month', $bills->pluck('month')->map(fn ($m) => $m->format('Y-m-d'))->unique()->all())
                ->whereIn('status', ['approved', 'submitted', 'paid'])->whereNotIn('id', $bills->pluck('id')->all())
                ->orderBy('month')->orderBy('invoice_no')->get();
        }
        $earlier = \App\Models\PaymentReceiptLine::query()->whereIn('invoice_id', $bills->pluck('id')->merge($settled->pluck('id'))->all())
            ->whereHas('receipt', fn ($q) => $q->whereIn('status', ['approved', 'pending'])->when($receipt->exists, fn ($r) => $r->whereKeyNot($receipt->id)))
            ->with('receipt:id,mode,utr_no,cheque_no,transfer_date,cheque_date,credit_date,status')->get()
            ->sortBy(fn ($l) => $l->receipt->credit_date?->format('Y-m-d'))->groupBy('invoice_id');
        $done = $settled->map(fn (Invoice $b) => ['bill' => $b, 'locked' => true, 'payments' => $earlier->get($b->id, collect())]);
        $rows = $rows->map(fn ($r) => $r + ['payments' => $earlier->get($r['bill']->id, collect())])
            ->concat($done)->sortBy(fn ($r) => $r['bill']->month->format('Y-m-d').' '.$r['bill']->invoice_no)->values();
        $agency = $contract?->agency;

        return view('payments.form', ['receipt' => $receipt, 'contract' => $contract, 'rows' => $rows, 'preselect' => array_map('intval', $preselect),
            'contracts' => GemContract::query()->with('client:id,name,short_code', 'agency:id,code')->orderBy('contract_no')->get(['id', 'contract_no', 'agency_id', 'client_id']),
            'account' => $agency && $agency->bank_account_no ? trim($agency->bank_name.' A/c ****'.substr((string) $agency->bank_account_no, -4)) : null]);
    }

    private function validated(Request $request): array
    {
        [$rules, $messages] = $this->rules();
        $data = $request->validate($rules + ['advice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], $messages);
        unset($data['advice']);

        return $data;
    }

    /** Rules for one payment (one bank credit). */
    private function rules(): array
    {
        return [[
            'mode' => ['required', Rule::in(array_keys(PaymentReceipt::MODES))],
            'utr_no' => ['nullable', 'string', 'max:40', 'required_if:mode,neft,rtgs'],
            'transfer_date' => ['nullable', 'date'],
            'cheque_no' => ['nullable', 'string', 'max:20', 'required_if:mode,cheque,dd'],
            'cheque_date' => ['nullable', 'date', 'required_if:mode,cheque,dd'],
            'cheque_bank' => ['nullable', 'string', 'max:120'],
            'credit_date' => ['required', 'date', 'before_or_equal:today'],
            'bank_account' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999', 'decimal:0,2'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], ['utr_no.required_if' => 'Enter the UTR number of the NEFT / RTGS.', 'cheque_no.required_if' => 'Enter the cheque / DD number.',
            'cheque_date.required_if' => 'Enter the cheque / DD date.', 'credit_date.required' => 'Enter the credit date (bank statement).',
            'credit_date.before_or_equal' => 'The credit date cannot be in the future.']];
    }

    /** Ticked sub-bills only: invoice_id => figures. */
    private function lines(Request $request): array
    {
        $request->validate(['lines' => ['array'], 'lines.*.pick' => ['nullable'], 'lines.*.other_reason' => ['nullable', 'string', 'max:200']]
            + array_fill_keys(array_map(fn ($f) => "lines.*.{$f}", ['tds_it', 'tds_cgst', 'tds_sgst', 'tds_igst', 'other_deduction', 'received']), ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2']));

        return collect((array) $request->input('lines', []))->filter(fn ($l) => ! empty($l['pick']))->all();
    }

    /** Tab, period (default: this financial year) and work order (own agency only). */
    private function filters(Request $request): array
    {
        [$fyFrom, $fyTo] = PaymentReports::financialYear(CarbonImmutable::today());
        $date = fn (string $k, CarbonImmutable $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input($k)) ? CarbonImmutable::parse($request->input($k)) : $d;
        // Client-wise dashboard first (owner, 15 Dec 2026), then work order-wise (10 Dec 2026): paid and pending in one place.
        $tab = isset(self::TABS[$request->input('tab')]) ? $request->input('tab') : (isset(PaymentReceipt::STATUSES[$request->input('status')]) ? 'receipts' : 'clients');

        // Project, Project In-charge / post and UTR / cheque search (owner, 21 Dec 2026).
        $project = $request->integer('project') ? \App\Models\Project::query()->findOrFail($request->integer('project')) : null;
        $extra = \App\Support\Filters\ExtraFilters::projectIds($request);
        $projects = $project ? ($extra === null || in_array($project->id, $extra, true) ? [$project->id] : []) : $extra;

        return ['tab' => $tab, 'from' => $date('from', $fyFrom), 'to' => $date('to', $fyTo), 'project' => $project, 'projects' => $projects,
            'ref' => $request->string('q')->trim()->value() ?: null,
            'contract' => $request->integer('contract') ? GemContract::query()->findOrFail($request->integer('contract')) : null,
            'status' => isset(PaymentReceipt::STATUSES[$request->input('status')]) ? $request->input('status') : null,
            // Client and bill month (owner, 8 Dec 2026). The Paid / pending tab opens on the working month; "All months" sends month=all.
            'client' => $request->integer('client') ? \App\Models\Client::query()->findOrFail($request->integer('client')) : null,
            'month' => preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month')
                : ($tab === 'month' && ! $request->has('month') ? \App\Support\WorkingMonth::key() : null)];
    }

    /**
     * Receipts tab narrowed by status (figure boxes, owner 4 Dec 2026). "Waiting for approval" lists every
     * waiting payment whatever its credit date, so the list matches the figure box.
     */
    private function byStatus(\Illuminate\Support\Collection $receipts, array $f, PaymentReports $reports): \Illuminate\Support\Collection
    {
        if ($f['status'] === 'pending') {
            return $reports->receipts(CarbonImmutable::create(2000), CarbonImmutable::today()->addYears(5), $f['contract']?->id, $f['client']?->id, $f['month'])->where('status', 'pending')->values();
        }

        return $f['status'] ? $receipts->where('status', $f['status'])->values() : $receipts;
    }
}
