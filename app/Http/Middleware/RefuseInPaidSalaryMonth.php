<?php

namespace App\Http\Middleware;

use App\Models\AttendanceSheet;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TaxInvoice;
use App\Services\Payroll\SalaryLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Salary paid lock (owner, 14 Dec 2026): every action that changes a month's attendance or bills is refused once the
 * company's salary for that month is marked paid. Payments received, sending a bill to the client (status), e-mail,
 * signed copies and making a tax invoice from the sub-bills stay open, as they do not change any figure.
 */
class RefuseInPaidSalaryMonth
{
    /** Route names that change attendance or bill figures, dates or numbers. */
    public const ROUTES = [
        'attendance.open', 'attendance.update', 'attendance.lock', 'attendance.unlock', 'attendance.reset', 'attendance.extras.update',
        'pi.start', 'pi.save', 'pi.submit',
        'invoices.store', 'invoices.undo-submit', 'invoices.number', 'invoices.recalculate', 'invoices.destroy',
        'invoices.extra-lines.store', 'invoices.extra-lines.destroy', 'invoices.bill-details', 'submission-date',
        'tax-invoices.undo-submit', 'tax-invoices.number', 'tax-invoices.recalculate', 'tax-invoices.destroy',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && in_array($request->route()?->getName(), self::ROUTES, true)) {
            [$agencyId, $month] = $this->subject($request);
            if ($month && SalaryLock::isPaid($agencyId, $month)) {
                return back()->withErrors(['salary_paid' => SalaryLock::message($month)])->withInput();
            }
        }

        return $next($request);
    }

    /** @return array{0: ?int, 1: mixed} company and month the request is about */
    private function subject(Request $request): array
    {
        $route = $request->route();
        foreach (['sheet', 'invoice', 'taxInvoice'] as $name) {
            $model = $route->parameter($name);
            if (is_scalar($model)) {
                $model = ['sheet' => AttendanceSheet::class, 'invoice' => Invoice::class, 'taxInvoice' => TaxInvoice::class][$name]::query()->find($model);
            }
            if ($model instanceof AttendanceSheet) {
                return [$model->project?->contract?->agency_id, $model->month];
            }
            if ($model instanceof Invoice || $model instanceof TaxInvoice) {
                return [$model->agency_id, $model->month];
            }
        }
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month').'-01' : null;
        if ($request->filled('attendance_sheet_id')) {
            $sheet = AttendanceSheet::query()->find($request->integer('attendance_sheet_id'));

            return [$sheet?->project?->contract?->agency_id, $sheet?->month];
        }
        $project = $route->parameter('project') ?? ($request->filled('project_id') ? Project::query()->find($request->integer('project_id')) : null);
        if (is_scalar($project)) {
            $project = Project::query()->find($project);
        }
        if ($project instanceof Project) {
            return [$project->contract?->agency_id, $month];
        }

        return [$request->integer('agency') ?: null, $month];
    }
}
