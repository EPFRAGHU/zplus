<?php

namespace App\Services\Masters;

use App\Models\Approval;
use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Post;
use App\Models\PostReplacement;
use App\Models\User;
use App\Services\Approvals\StaffChanges;
use App\Services\Attendance\AttendanceCodes;
use App\Services\Attendance\AttendanceService;
use App\Support\Activity\Activity;
use App\Support\Ifsc;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replace staff on a post in one step (owner, 3 Dec 2026): A's last working day and B's basic details are saved
 * together. A stays Active until the month of the last day is locked (then Inactive by itself; entered after last month
 * was locked: Inactive at once, bill unchanged); B is added on the same
 * post and, as any new employee, waits for the owner's approval, marked "replacement for A". The pair is recorded in
 * post_replacements and shown on the post history, both employees, the attendance sheet and the bill PDFs.
 */
final class Replacements
{
    public function __construct(private AttendanceService $attendance, private StaffChanges $staff, private PostCapacity $capacity) {}

    /**
     * "Fill vacancy" pop-up (owner, 3 Dec 2026): a new person on a post with a free place, basic details only. Added as
     * any new employee (Employee ID given automatically, waits for the owner's approval); refused when the post is full,
     * counting staff already waiting for approval.
     */
    public function fill(Post $post, array $data, User $user): Employee
    {
        $post->loadMissing('project.contract');
        if (Employee::query()->where('post_id', $post->id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->exists()) {
            throw ValidationException::withMessages(['name' => 'Someone with this name is already on this post. Is it the same person?']);
        }
        $join = filled($data['joining_date'] ?? null) ? CarbonImmutable::parse($data['joining_date'])->startOfDay() : null;
        $this->capacity->assertRoom($post, null, from: $join, field: 'name');
        // Same bank account on another employee: guard / sweeper posts after "Yes, same person"; others refused (owner, 21 Dec 2026).
        SameAccount::assertAllowed($data['account_number'] ?? null, (int) $post->project->contract->agency_id, $post, (bool) ($data['confirm_same_account'] ?? false));

        return DB::transaction(function () use ($post, $data, $user, $join) {
            $b = $this->staff->create($this->basics($post, $data, $join), $user);
            Activity::log('created', $b, [], "Vacancy filled on {$post->designation} ({$post->project->code}): {$b->emp_code} {$b->name}".($join ? ' from '.$join->format('d.m.Y') : ''),
                $user, section: 'Employees', label: $b->emp_code);

            return $b;
        });
    }

    /** A new person's basic details on this post (pop-ups). */
    private function basics(Post $post, array $data, ?CarbonImmutable $join): array
    {
        $contract = $post->project->contract;

        return array_filter([
            'emp_code' => Employee::nextCode((int) $contract->agency_id),
            'agency_id' => $contract->agency_id, 'client_id' => $contract->client_id, 'post_id' => $post->id,
            'name' => trim($data['name']), 'mobile' => $data['mobile'] ?? null, 'joining_date' => $join?->toDateString(), 'status' => 'active',
            'bank_name' => $data['bank_name'] ?? null, 'account_holder' => filled($data['account_number'] ?? null) ? trim($data['name']) : null,
            'account_number' => $data['account_number'] ?? null, 'ifsc' => Ifsc::normalize($data['ifsc'] ?? null),
        ], fn ($v) => $v !== null && $v !== '') + [
            'pf_applicable' => (bool) ($data['pf_applicable'] ?? false), 'esic_applicable' => (bool) ($data['esic_applicable'] ?? false),
            'tds_applicable' => (bool) ($data['tds_applicable'] ?? false),
        ];
    }

    /**
     * @param  array{old_employee_id: int, last_working_day: string, reason: string, note?: ?string, name: string, mobile?: ?string,
     *               joining_date: string, bank_name?: ?string, account_number?: ?string, ifsc?: ?string,
     *               pf_applicable?: bool, esic_applicable?: bool, tds_applicable?: bool}  $data  validated input
     */
    public function replace(Post $post, array $data, User $user): PostReplacement
    {
        $post->loadMissing('project.contract');
        $a = Employee::query()->whereKey($data['old_employee_id'])->where('post_id', $post->id)->whereIn('status', PostCapacity::ON_POST)->first();
        if (! $a) {
            throw ValidationException::withMessages(['old_employee_id' => 'Choose a person who is on this post now.']);
        }
        if (PostReplacement::query()->where('old_employee_id', $a->id)->exists()) {
            throw ValidationException::withMessages(['old_employee_id' => "{$a->name} has already been replaced. See the post's History."]);
        }
        $last = CarbonImmutable::parse($data['last_working_day'])->startOfDay();
        $join = CarbonImmutable::parse($data['joining_date'])->startOfDay();
        if ($a->joining_date && $last->lt($a->joining_date)) {
            throw ValidationException::withMessages(['last_working_day' => "The last working day is before {$a->name}'s joining date ({$a->joining_date->format('d.m.Y')})."]);
        }
        if ($join->lte($last)) {
            throw ValidationException::withMessages(['joining_date' => 'The new person must join after the last working day ('.$last->format('d.m.Y').').']);
        }
        $sheet = AttendanceSheet::query()->where('project_id', $post->project_id)->where('month', $last->startOfMonth()->toDateString())->first();
        $afterLock = (bool) $sheet?->isLocked();
        if ($afterLock) {
            $this->assertLockedMonthAllowed($sheet, $a, $last, $user);
        }
        $joinSheet = AttendanceSheet::query()->where('project_id', $post->project_id)->where('month', $join->startOfMonth()->toDateString())->first();
        if ($joinSheet?->isLocked()) {
            throw ValidationException::withMessages(['joining_date' => "{$join->format('F Y')} attendance of this project is already locked, so the new person's days in {$join->format('F')} can't be paid. "
                .'Choose a joining date from '.$join->startOfMonth()->addMonth()->format('d.m.Y').", or unlock {$join->format('F')} first."]);
        }
        if (Employee::query()->where('post_id', $post->id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->exists()) {
            throw ValidationException::withMessages(['name' => 'Someone with this name is already on this post. Is it the same person?']);
        }

        SameAccount::assertAllowed($data['account_number'] ?? null, (int) $post->project->contract->agency_id, $post, (bool) ($data['confirm_same_account'] ?? false));

        return DB::transaction(function () use ($post, $data, $user, $a, $last, $join, $sheet, $afterLock) {
            // 1. A's last working day; on an open sheet the days after it are cleared at once. When that month is
            //    already locked (last month only, nothing paid after the day) A turns Inactive now, as locking would have.
            $a->update(['exit_date' => $last->toDateString()] + ($afterLock ? ['status' => 'inactive'] : []));
            if (! $afterLock && $sheet && ($entry = $sheet->entries()->where('employee_id', $a->id)->first())) {
                $this->attendance->save($sheet, [$entry->id => $entry->codes], $user);
            }

            // 2. B on the same post (the place is free from the day after A's last day).
            $this->capacity->assertRoom($post, null, from: $join, field: 'joining_date');
            $contract = $post->project->contract;
            $b = $this->staff->create($this->basics($post, $data, $join), $user);

            $replacement = PostReplacement::query()->create(['agency_id' => $contract->agency_id, 'post_id' => $post->id,
                'old_employee_id' => $a->id, 'new_employee_id' => $b->id, 'last_working_day' => $last->toDateString(),
                'joining_date' => $join->toDateString(), 'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'created_by' => $user->id]);

            // The owner sees on the approval card whose place B takes.
            Approval::query()->where('type', 'new_employee')->where('employee_id', $b->id)->where('status', 'pending')->get()
                ->each(fn (Approval $ap) => $ap->update(['label' => Approval::fit("{$ap->label} – replacement for {$a->emp_code} {$a->name} (last day {$last->format('d.m.Y')})")]));

            Activity::log('created', $replacement, [], "Replacement on {$post->designation} ({$post->project->code}): {$a->emp_code} {$a->name} last working day {$last->format('d.m.Y')} ("
                .$replacement->reasonLabel()."), replaced by {$b->emp_code} {$b->name} from {$join->format('d.m.Y')}"
                .($afterLock ? " (entered after {$last->format('F Y')} attendance was locked; bill unchanged)" : ''), $user, section: 'Employees', label: $a->emp_code.' → '.$b->emp_code);

            return $replacement;
        });
    }

    /**
     * Replacement after the month is locked (owner, 7 Dec 2026): allowed only for LAST month, and only when the locked
     * attendance already pays A nothing after the last working day, so the sub-bill and tax invoice stay as they are.
     * Anything else needs "Unlock to correct" first.
     */
    /**
     * Months a replacement may still go into after locking (owner, 7–8 Dec 2026): last calendar month, and the month
     * before the user's pinned month (so a user working on November can still enter an October leaver).
     *
     * @return array<string, CarbonImmutable> keyed Y-m
     */
    public static function lockedMonthsAllowed(?User $user): array
    {
        $months = [];
        $previous = CarbonImmutable::now('Asia/Kolkata')->startOfMonth()->subMonthNoOverflow();
        $months[$previous->format('Y-m')] = $previous;
        if ($user?->pinned_month) {
            $beforePin = CarbonImmutable::parse($user->pinned_month)->startOfMonth()->subMonthNoOverflow();
            $months[$beforePin->format('Y-m')] = $beforePin;
        }
        ksort($months);

        return $months;
    }

    private function assertLockedMonthAllowed(AttendanceSheet $sheet, Employee $a, CarbonImmutable $last, User $user): void
    {
        $month = $last->format('F Y');
        $allowed = self::lockedMonthsAllowed($user);
        if (! isset($allowed[$last->format('Y-m')])) {
            $names = implode(' or ', array_map(fn (CarbonImmutable $m) => $m->format('F Y'), array_values($allowed)));
            $hint = $user->pinned_month ? '' : ' (pin a month on the month bar to allow the month before it)';
            throw ValidationException::withMessages(['last_working_day' => "{$month} attendance of this project is already locked. A replacement after locking is allowed for {$names} only{$hint}. "
                .'Unlock it first, or choose a later last working day.']);
        }
        $entry = $sheet->entries()->where('employee_id', $a->id)->first();
        $paidAfter = [];
        foreach ((array) ($entry?->codes ?? []) as $day => $code) {
            if ((int) $day > $last->day && filled($code) && (float) AttendanceCodes::paidDays([$code]) > 0) {
                $paidAfter[] = (int) $day;
            }
        }
        if ($paidAfter) {
            sort($paidAfter);
            throw ValidationException::withMessages(['last_working_day' => "{$a->name} is paid for ".count($paidAfter).' day(s) after '.$last->format('d.m.Y')
                ." in the locked {$month} attendance (from day {$paidAfter[0]}). Choose the last working day as per that attendance, or use \"Unlock to correct\" on {$month} first."]);
        }
    }
}
