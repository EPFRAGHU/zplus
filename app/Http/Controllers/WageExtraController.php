<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSheet;
use App\Models\WageExtra;
use App\Services\Payroll\ZplusPay;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Monthly extras of one project's staff under a Z Plus pay rule (owner, 9 Dec 2026): extra hours (billing staff) and
 * a recovery with reason (owner only), taken from the salary and kept by the agency; the bill is not changed.
 * Not once the month's sub-bill is paid.
 */
class WageExtraController extends Controller
{
    public function edit(AttendanceSheet $sheet, ZplusPay $pay): View
    {
        Gate::authorize('billing');
        $sheet->load('project.contract.client', 'project.contract.wageRule', 'entries.employee.post', 'invoice');
        $rule = $sheet->project->contract->wageRule ?? abort(404, 'This work order has no Z Plus pay rules.');

        return view('wage-extras.edit', [
            'sheet' => $sheet, 'rule' => $rule, 'lines' => $pay->lines($sheet, $rule),
            'extras' => WageExtra::query()->where('attendance_sheet_id', $sheet->id)->get()->keyBy('employee_id'),
            'closed' => $sheet->invoice?->status === 'paid', 'canRecover' => Gate::allows('wage-recovery'),
        ]);
    }

    public function update(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        Gate::authorize('billing');
        $sheet->load('project.contract.wageRule', 'entries', 'invoice');
        $rule = $sheet->project->contract->wageRule ?? abort(404);
        abort_if($sheet->invoice?->status === 'paid', 422, 'The sub-bill of this month is paid; extras can no longer be changed.');
        $canRecover = Gate::allows('wage-recovery');
        $data = $request->validate([
            'rows' => ['array'],
            'rows.*.extra_hours' => ['nullable', 'numeric', 'min:0', 'max:744'],
            'rows.*.recovery' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'rows.*.recovery_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $staff = $sheet->entries->pluck('employee_id')->all();
        abort_if(array_diff(array_map('intval', array_keys($data['rows'] ?? [])), $staff) !== [], 404);

        if ($canRecover) {
            $missing = [];
            foreach ($data['rows'] ?? [] as $employeeId => $r) {
                if ((float) ($r['recovery'] ?? 0) > 0 && trim((string) ($r['recovery_reason'] ?? '')) === '') {
                    $missing["rows.{$employeeId}.recovery_reason"] = 'Write what the recovery is for.';
                }
            }
            if ($missing) {
                return back()->withErrors($missing)->withInput();
            }
        }
        DB::transaction(function () use ($data, $sheet, $rule, $canRecover, $request) {
            foreach ($data['rows'] ?? [] as $employeeId => $r) {
                $row = WageExtra::query()->firstOrNew(['attendance_sheet_id' => $sheet->id, 'employee_id' => (int) $employeeId]);
                $hours = $rule->extra_hour_rate !== null ? number_format((float) ($r['extra_hours'] ?? 0), 2, '.', '') : ($row->extra_hours ?? '0.00');
                $recovery = $row->recovery ?? 0;
                $reason = $row->recovery_reason;
                if ($canRecover) {
                    $recovery = Money::toPaise(number_format((float) ($r['recovery'] ?? 0), 2, '.', ''));
                    $reason = trim((string) ($r['recovery_reason'] ?? '')) ?: null;
                }
                if ((float) $hours === 0.0 && $recovery === 0 && ! $row->exists) {
                    continue;
                }
                $row->fill(['agency_id' => $sheet->project->contract->agency_id, 'extra_hours' => $hours, 'recovery' => $recovery,
                    'recovery_reason' => $recovery > 0 ? $reason : null, 'updated_by' => $request->user()->id])->save();
            }
        });

        return redirect()->route('attendance.extras', $sheet)->with('status', 'Saved. The salary payout, bank letter and register of wages show the new figures.');
    }
}
