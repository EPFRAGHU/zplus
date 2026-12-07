<?php

namespace App\Services\Masters;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\GeneratedDocument;
use App\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Where an employee record is used (owner, 8 Dec 2026): attendance in any month, sub-bill lines and letters. The same
 * three things that keep an employee from being deleted (App\Support\SafeDelete::employee), so "Not used" on the
 * Employees list means the Delete button will work. Used to find duplicates left over from the data migration.
 */
final class EmployeeUsage
{
    /** Employees with no attendance, no sub-bill line and no letter (can be deleted). */
    public static function onlyUnused(Builder $q): Builder
    {
        return $q->whereNotIn('employees.id', self::attendanceIds())->whereNotIn('employees.id', self::lineIds())->whereNotIn('employees.id', self::letterIds());
    }

    /** Employees with any attendance, sub-bill line or letter (kept for the history; set Inactive instead). */
    public static function onlyUsed(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereIn('employees.id', self::attendanceIds())->orWhereIn('employees.id', self::lineIds())->orWhereIn('employees.id', self::letterIds()));
    }

    /** Employees whose name appears more than once in the same agency (spaces and capitals ignored). */
    public static function onlyDuplicateNames(Builder $q): Builder
    {
        $ids = (clone $q)->get(['id', 'agency_id', 'name'])
            ->groupBy(fn (Employee $e) => $e->agency_id.'|'.mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $e->name))))
            ->filter(fn (Collection $g) => $g->count() > 1)->flatten()->pluck('id')->all();

        return $q->whereIn('employees.id', $ids ?: [0]);
    }

    /**
     * Counts for a page of employees: months of attendance, sub-bill lines and letters.
     *
     * @param  int[]  $ids
     * @return array<int, array{months: int, lines: int, letters: int}>
     */
    public static function counts(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $months = AttendanceEntry::query()->whereIn('employee_id', $ids)->selectRaw('employee_id, count(*) as n')->groupBy('employee_id')->pluck('n', 'employee_id');
        $lines = InvoiceLine::query()->whereIn('employee_id', $ids)->selectRaw('employee_id, count(*) as n')->groupBy('employee_id')->pluck('n', 'employee_id');
        $letters = GeneratedDocument::query()->where('documentable_type', Employee::class)->whereIn('documentable_id', $ids)
            ->selectRaw('documentable_id, count(*) as n')->groupBy('documentable_id')->pluck('n', 'documentable_id');

        return collect($ids)->mapWithKeys(fn ($id) => [$id => ['months' => (int) ($months[$id] ?? 0), 'lines' => (int) ($lines[$id] ?? 0), 'letters' => (int) ($letters[$id] ?? 0)]])->all();
    }

    /**
     * Every use of one employee, newest month first: attendance sheets (project, month, status, paid days) and sub-bills.
     *
     * @return array{attendance: Collection<int, AttendanceEntry>, lines: Collection<int, InvoiceLine>}
     */
    public static function detail(Employee $e): array
    {
        $attendance = AttendanceEntry::query()->where('employee_id', $e->id)->with('sheet.project')->get()
            ->filter(fn ($en) => $en->sheet)->sortByDesc(fn ($en) => $en->sheet->month->format('Y-m'))->values();
        $lines = InvoiceLine::query()->where('employee_id', $e->id)->with('invoice')->get()
            ->filter(fn ($l) => $l->invoice)->sortByDesc(fn ($l) => $l->invoice->month?->format('Y-m'))->values();

        return ['attendance' => $attendance, 'lines' => $lines];
    }

    private static function attendanceIds()
    {
        return AttendanceEntry::query()->select('employee_id')->whereNotNull('employee_id');
    }

    private static function lineIds()
    {
        return InvoiceLine::query()->select('employee_id')->whereNotNull('employee_id');
    }

    private static function letterIds()
    {
        return GeneratedDocument::query()->select('documentable_id')->where('documentable_type', Employee::class)->whereNotNull('documentable_id');
    }
}
