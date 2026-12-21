<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Employee on leave (owner, 20 Dec 2026): from a date to a date and the rejoining date. Leave days are LV in attendance
 * (not shown, not paid); from the rejoining date the attendance shows again. Months already locked are never changed.
 */
class EmployeeLeaveController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function store(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);
        $from = CarbonImmutable::parse($data['from_date']);
        $to = filled($data['to_date'] ?? null) ? CarbonImmutable::parse($data['to_date']) : null;
        if ($why = $this->lockedWhy($employee, $from, $to)) {
            return back()->withErrors(['leave' => $why]);
        }
        $employee->leaves()->create($data + ['agency_id' => $employee->agency_id, 'created_by' => $request->user()->id]);
        $n = $this->attendance->applyLeaves($employee);

        return ($request->boolean('from_attendance') ? back() : redirect()->to(route('employees.show', $employee).'#leave'))->with('status', 'Leave saved'.($n ? "; attendance of {$n} open month(s) updated (leave days not shown, not paid)." : '.'));
    }

    public function rejoin(Request $request, EmployeeLeave $leave): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $request->validate(['rejoin_date' => ['required', 'date', 'after:'.$leave->from_date->toDateString()]]);
        $rejoin = CarbonImmutable::parse($data['rejoin_date']);
        $old = $leave->lastDay();
        // Days that change: between the earlier of the two ends and the later one (an open leave runs to the rejoining date).
        $a = $old && $old->lt($rejoin) ? CarbonImmutable::parse($old)->addDay() : $rejoin;
        $b = $old && $old->gte($rejoin) ? CarbonImmutable::parse($old) : $rejoin->subDay();
        if ($old !== null && $a->lte($b) && ($why = $this->lockedWhy($leave->employee, $a, $b))) {
            return back()->withErrors(['leave' => $why]);
        }
        $leave->update(['rejoin_date' => $rejoin->toDateString()]);
        $this->attendance->applyLeaves($leave->employee);

        return ($request->boolean('from_attendance') ? back() : redirect()->to(route('employees.show', $leave->employee_id).'#leave'))->with('status', 'Rejoined on '.$rejoin->format('d.m.Y').': attendance shows again from that day.');
    }

    public function destroy(EmployeeLeave $leave): RedirectResponse
    {
        Gate::authorize('manage-masters');
        if ($why = $this->lockedWhy($leave->employee, CarbonImmutable::parse($leave->from_date), $leave->lastDay() ? CarbonImmutable::parse($leave->lastDay()) : null)) {
            return back()->withErrors(['leave' => $why]);
        }
        $employee = $leave->employee;
        $leave->delete();
        $this->attendance->applyLeaves($employee);

        return redirect()->to(route('employees.show', $employee).'#leave')->with('status', 'Leave removed. The days are shown again in attendance as A (absent) to be entered.');
    }

    private function lockedWhy(Employee $employee, CarbonImmutable $from, ?CarbonImmutable $to): ?string
    {
        $locked = AttendanceService::lockedMonthsFor($employee, $from, $to);

        return $locked ? 'Attendance of '.implode(', ', $locked).' is already locked for '.$employee->name.'. Unlock that month first (Attendance → Unlock to correct), then change the leave.' : null;
    }
}
