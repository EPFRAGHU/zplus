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
 * Salary paid lock (owner, 14 Dec 2026), project by project: every action that changes a project's attendance or bills
 * of a month is refused once that project's salary for the month is marked paid (a tax invoice is locked when any of its
 * sub-bills is). Payments received, sending a bill to the client (status), e-mail, signed copies and making a tax
 * invoice from the sub-bills stay open, as they change no figure. The submission date skips locked bills by itself.
 */
class RefuseInPaidSalaryMonth
{
    /** Route names that change attendance or bill figures, dates or numbers. */
    public const ROUTES = [
        'attendance.open', 'attendance.update', 'attendance.lock', 'attendance.unlock', 'attendance.reset', 'attendance.extras.update',
        'pi.start', 'pi.save', 'pi.submit',
        'invoices.store', 'invoices.undo-submit', 'invoices.number', 'invoices.recalculate', 'invoices.destroy',
        'invoices.extra-lines.store', 'invoices.extra-lines.destroy', 'invoices.bill-details',
        'tax-invoices.undo-submit', 'tax-invoices.number', 'tax-invoices.recalculate', 'tax-invoices.destroy',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && in_array($request->route()?->getName(), self::ROUTES, true)) {
            [$projectIds, $month] = $this->subject($request);
            foreach ($projectIds as $id) {
                if ($month && $id && SalaryLock::isProjectPaid((int) $id, $month)) {
                    return back()->withErrors(['salary_paid' => SalaryLock::message($month, Project::query()->withoutGlobalScopes()->whereKey($id)->value('code'))])->withInput();
                }
            }
        }

        return $next($request);
    }

    /** @return array{0: array<int, int|null>, 1: mixed} the projects and the month the request is about */
    private function subject(Request $request): array
    {
        $route = $request->route();
        $models = ['sheet' => AttendanceSheet::class, 'invoice' => Invoice::class, 'taxInvoice' => TaxInvoice::class];
        foreach ($models as $name => $class) {
            $model = $route->parameter($name);
            if (is_scalar($model)) {
                $model = $class::query()->find($model);
            }
            if ($model instanceof AttendanceSheet || $model instanceof Invoice) {
                return [[$model->project_id], $model->month];
            }
            if ($model instanceof TaxInvoice) {
                return [$model->subBills()->pluck('project_id')->all(), $model->month];
            }
        }
        if ($request->filled('attendance_sheet_id')) {
            $sheet = AttendanceSheet::query()->find($request->integer('attendance_sheet_id'));

            return [[$sheet?->project_id], $sheet?->month];
        }
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month').'-01' : null;
        $project = $route->parameter('project') ?? $request->input('project_id');
        $project = $project instanceof Project ? $project->id : (is_numeric($project) ? (int) $project : null);

        return [[$project], $month];
    }
}
