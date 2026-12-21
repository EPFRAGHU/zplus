<?php

namespace App\Services\Reports;

use App\Models\AttendanceSheet;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceiptLine;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\Approvals\Approvals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Month Tracker (owner, 7 Dec 2026): every project of every work order for one month, moving through
 * Attendance → Sub-bill → Tax invoice → Payment, with one "Next step" link each. Display only; the agency scope
 * applies to every query.
 *   Stage states: done (green), wait (amber), none (grey, not reached), late (red, stuck too long:
 *   attendance not locked by the 5th of the next month, payment not received 30 days after the tax invoice date).
 */
final class MonthTracker
{
    public const ATTENDANCE_BY_DAY = 5;

    public const PAYMENT_DAYS = 30;

    public function build(CarbonImmutable $month, array $filters, ?User $user): array
    {
        $month = $month->startOfMonth();
        $today = CarbonImmutable::today('Asia/Kolkata');
        // Project and Project In-charge / post (owner, 21 Dec 2026): 'projects' = ids allowed, null = all.
        $only = $filters['projects'] ?? null;
        $narrow = fn ($q) => $q->when($filters['project'] ?? null, fn ($q, $id) => $q->whereKey($id))->when($only !== null, fn ($q) => $q->whereKey($only));
        $contracts = GemContract::query()->with(['agency:id,code,name', 'client:id,name,short_code', 'projects' => fn ($q) => $narrow($q)->orderBy('code')])
            ->when($filters['agency'] ?? null, fn ($q, $id) => $q->where('agency_id', $id))
            ->when($filters['client'] ?? null, fn ($q, $id) => $q->where('client_id', $id))
            ->when($filters['contract'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when(($filters['project'] ?? null) || $only !== null, fn ($q) => $q->whereHas('projects', $narrow))
            ->orderBy('contract_no')->get();
        $projectIds = $contracts->flatMap->projects->pluck('id');
        $sheets = AttendanceSheet::query()->whereIn('project_id', $projectIds)->where('month', $month->toDateString())->get()->keyBy('project_id');
        $bills = Invoice::query()->whereIn('project_id', $projectIds)->where('month', $month->toDateString())->get()->keyBy('project_id');
        $taxes = TaxInvoice::query()->whereIn('id', $bills->pluck('tax_invoice_id')->filter())->get()->keyBy('id');
        $lines = PaymentReceiptLine::query()->with('receipt:id,status,credit_date')->whereIn('invoice_id', $bills->pluck('id'))->get()->groupBy('invoice_id');

        $canApprove = Approvals::canApprove($user);
        $billing = $user && Gate::forUser($user)->allows('billing');
        $groups = [];
        foreach ($contracts as $c) {
            $rows = [];
            foreach ($c->projects as $p) {
                $sheet = $sheets->get($p->id);
                $bill = $bills->get($p->id);
                if (! $sheet && ! $bill && ! $this->runs($c, $month)) {
                    continue;
                }
                $tax = $bill?->tax_invoice_id ? $taxes->get($bill->tax_invoice_id) : null;
                $rows[] = $this->row($p, $c, $month, $today, $sheet, $bill, $tax, $lines->get($bill?->id, collect()), $canApprove, $billing);
            }
            if ($rows) {
                $taxList = collect($rows)->pluck('tax')->filter()->unique('id')->values();
                $groups[] = ['contract' => $c, 'rows' => $rows, 'taxes' => $taxList, 'total' => $taxList->sum(fn ($t) => (float) $t->rounded_total)];
            }
        }

        return ['groups' => $groups, 'figures' => $this->figures($groups)];
    }

    /** One project's row (step bar on the Attendance, Sub-bill, Tax invoice and Payment pages). */
    public function forProject(\App\Models\Project $project, CarbonImmutable $month, ?User $user): ?array
    {
        $data = $this->build($month, ['contract' => $project->gem_contract_id], $user);

        return collect($data['groups'])->flatMap(fn ($g) => $g['rows'])->first(fn ($r) => $r['project']->id === $project->id);
    }

    private function row($p, $c, CarbonImmutable $month, CarbonImmutable $today, $sheet, $bill, $tax, $lines, bool $canApprove, bool $billing): array
    {
        $attLate = $today->gt($month->addMonth()->day(self::ATTENDANCE_BY_DAY)->endOfDay());
        // 1 Attendance
        $att = match (true) {
            ! $sheet => [$attLate ? 'late' : ($month->lt($today->startOfMonth()) ? 'wait' : 'none'), 'Not started'],
            $sheet->status === 'locked' => ['done', 'Approved'],
            $sheet->status === 'submitted' => [$attLate ? 'late' : 'wait', 'Waiting for owner'],
            default => [$attLate ? 'late' : 'wait', 'Being entered'],
        };
        // 2 Sub-bill
        $sub = match (true) {
            ! $bill => [$sheet?->status === 'locked' ? 'wait' : 'none', $sheet?->status === 'locked' ? 'Not made' : ''],
            in_array($bill->status, ['draft', 'approved'], true) => ['wait', 'Draft'],
            default => ['done', $bill->status === 'paid' ? 'Paid' : 'Submitted'],
        };
        // 3 Tax invoice (a direct bill of a Z Plus work order is its own tax invoice, owner 9 Dec 2026)
        $direct = (bool) $bill?->direct;
        $taxSt = $direct ? [$sub[0], $sub[1] !== '' ? 'Same as the bill' : ''] : match (true) {
            ! $tax => [$bill && $bill->status !== 'draft' ? 'wait' : 'none', $bill && $bill->status !== 'draft' ? 'Not made' : ''],
            $tax->status === 'draft' => ['wait', 'Draft'],
            default => ['done', $tax->status === 'paid' ? 'Paid' : 'Submitted'],
        };
        // 4 Payment
        $pending = $lines->first(fn ($l) => $l->receipt?->status === 'pending');
        $paidOn = $lines->filter(fn ($l) => $l->receipt?->status === 'approved')->max(fn ($l) => $l->receipt->credit_date?->toDateString());
        $from = $tax?->invoice_date ?? $bill?->invoice_date;
        $days = $from ? (int) CarbonImmutable::parse($from)->diffInDays($today, false) : null;
        $pay = match (true) {
            $bill?->status === 'paid' => ['done', 'Paid'.($paidOn ? ' '.CarbonImmutable::parse($paidOn)->format('d M') : '')],
            (bool) $pending => ['wait', 'Entered · waiting for approval'],
            $bill && $bill->status === 'submitted' && ($direct || ($tax && $tax->status !== 'draft')) => [$days !== null && $days > self::PAYMENT_DAYS ? 'late' : 'wait',
                'Due'.($days !== null ? ' · '.$days.' day'.($days === 1 ? '' : 's') : '')],
            default => ['none', ''],
        };

        // One next step, in flow order.
        $next = match (true) {
            ! $sheet => ['Start attendance', route('attendance.index', ['month' => $month->format('Y-m'), 'contract' => $c->id, 'project' => $p->id])],
            $sheet->status === 'draft' => ['Enter attendance', route('attendance.show', $sheet)],
            $sheet->status === 'submitted' => $canApprove ? ['Approve', route('approvals.index')] : ['Open attendance', route('attendance.show', $sheet)],
            ! $bill => ['Make sub-bill', route('attendance.show', $sheet)],
            in_array($bill->status, ['draft', 'approved'], true) => ['Submit bill', route('invoices.show', $bill)],
            ! $direct && ! $tax => ['Make tax invoice', route('tax-invoices.index', ['month' => $month->format('Y-m'), 'contract' => $c->id])],
            ! $direct && $tax->status === 'draft' => ['Submit tax invoice', route('tax-invoices.show', $tax)],
            $bill->status === 'paid' => null,
            (bool) $pending => $billing ? [$canApprove ? 'Approve payment' : 'Check payment', route('payments.show', $pending->payment_receipt_id)] : null,
            default => $billing ? ['Enter payment', route('payments.create', ['contract' => $c->id, 'bills' => [$bill->id]])] : null,
        };

        return ['project' => $p, 'sheet' => $sheet, 'bill' => $bill, 'tax' => $tax, 'next' => $next, 'due' => $pay[0] !== 'done' && $bill && ($direct ? $bill->status === 'submitted' : $tax && $tax->status !== 'draft') ? (float) $bill->rounded_total : 0.0,
            'stages' => ['Attendance' => $att, 'Sub-bill' => $sub, 'Tax invoice' => $taxSt, 'Payment' => $pay]];
    }

    private function figures(array $groups): array
    {
        $rows = collect($groups)->flatMap(fn ($g) => $g['rows']);

        return [
            'attendance' => $rows->filter(fn ($r) => $r['stages']['Attendance'][0] !== 'done' && $r['stages']['Attendance'][1] !== '')->count(),
            'bills' => $rows->filter(fn ($r) => $r['stages']['Sub-bill'][0] === 'wait')->count(),
            'taxes' => collect($groups)->flatMap(fn ($g) => $g['taxes'])->where('status', 'draft')->count()
                + collect($groups)->filter(fn ($g) => collect($g['rows'])->contains(fn ($r) => $r['stages']['Tax invoice'][1] === 'Not made'))->count(),
            'due' => $rows->sum('due'),
            'paid' => collect($groups)->filter(fn ($g) => collect($g['rows'])->every(fn ($r) => $r['stages']['Payment'][0] === 'done'))->count(),
            'late' => $rows->filter(fn ($r) => collect($r['stages'])->contains(fn ($s) => $s[0] === 'late'))->count(),
            'funnel' => [
                'Attendance' => $rows->filter(fn ($r) => $r['stages']['Attendance'][0] === 'done')->count(),
                'Sub-bill' => $rows->filter(fn ($r) => $r['stages']['Sub-bill'][0] === 'done')->count(),
                'Tax invoice' => $rows->filter(fn ($r) => $r['stages']['Tax invoice'][0] === 'done')->count(),
                'Payment' => $rows->filter(fn ($r) => $r['stages']['Payment'][0] === 'done')->count(),
            ],
            'projects' => $rows->count(),
        ];
    }

    private function runs(GemContract $c, CarbonImmutable $month): bool
    {
        return $c->status !== 'closed' && $c->start_date && $c->start_date->lte($month->endOfMonth())
            && (! $c->end_date || $c->end_date->gte($month));
    }
}
