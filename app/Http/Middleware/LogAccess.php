<?php

namespace App\Http\Middleware;

use App\Support\Activity\Activity;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Logs who opened sensitive pages and who downloaded documents (only when the request succeeded). */
class LogAccess
{
    /** route name => [action, what] */
    private const ROUTES = [
        'employees.show' => ['viewed', 'Employee details'],
        'attendance.payouts' => ['downloaded', 'Salary payout sheet (bank details)'],
        'attendance.bank-letter' => ['downloaded', 'Bank forwarding letter (bank details)'],
        'bank-letters.index' => ['viewed', 'Bank Letter (bank details of all employees)'],
        'bank-letters.pdf' => ['downloaded', 'Bank letter for the month (bank details)'],
        'signed-documents.show' => ['downloaded', 'Signed copy (DSC)'],
        'papers.show' => ['downloaded', 'Monthly paper (challan / salary proof / logbook)'],
        'staff.index' => ['viewed', 'Employee Management (details, payments)'],
        'attendance.certificate' => ['downloaded', 'Attendance certificate'],
        'client.staff' => ['viewed', 'Client view: staff on post (UAN, ESIC IP)'],
        'client.certificate' => ['downloaded', 'Client view: attendance certificate'],
        'client.signed' => ['downloaded', 'Client view: signed attendance certificate'],
        'client.tax-pdf' => ['downloaded', 'Client view: tax invoice PDF'],
        'client.payment-status' => ['downloaded', 'Client view: payment status'],
        'client.bill-pdf' => ['downloaded', 'Client view: sub-bill PDF'],
        'client.paper' => ['downloaded', 'Client view: monthly paper (challan / logbook / feedback)'],
        'attendance.scan' => ['downloaded', 'Signed attendance certificate'],
        'attendance.submitted-pdf' => ['downloaded', 'Attendance PDF as submitted by PI'],
        'invoices.pdf' => ['downloaded', 'Sub-bill PDF'],
        'invoices.covering-letter' => ['downloaded', 'Covering letter'],
        'tax-invoices.pdf' => ['downloaded', 'Tax invoice PDF'],
        'tax-invoices.excel' => ['downloaded', 'Tax invoice Excel'],
        'tax-invoices.payment-status' => ['downloaded', 'Tax invoice payment status'],
        'invoices.excel' => ['downloaded', 'Bill (tax invoice) Excel'],
        'employees.appointment-letter' => ['downloaded', 'Appointment letter'],
        'documents.show' => ['downloaded', 'Employee document'],
        'master-import.template' => ['downloaded', 'Excel template'],
        'pi.pdf' => ['downloaded', 'Attendance PDF (PI)'],
        'pi.signed.show' => ['downloaded', 'Signed attendance copy (PI)'],
        'pi.bills.pdf' => ['downloaded', 'Sub-bill PDF (PI)'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $name = $request->route()?->getName();
        if ($name && isset(self::ROUTES[$name]) && $request->user() && $response->getStatusCode() < 400) {
            [$action, $what] = self::ROUTES[$name];
            $subject = collect($request->route()->parameters())->first(fn ($p) => $p instanceof Model);
            if ($name === 'master-import.template') {
                $what = ($request->boolean('data') ? 'Data export with current records' : 'Blank template').': '.$request->route('type');
            }
            if ($name === 'employees.show' && $request->user()->can('view-bank-details')) {
                $what .= ' (bank details visible)';
            }
            Activity::log($action, $subject, [], $what);
        }

        return $response;
    }
}
