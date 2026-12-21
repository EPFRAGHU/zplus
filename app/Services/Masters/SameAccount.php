<?php

namespace App\Services\Masters;

use App\Models\Employee;
use App\Models\Post;
use App\Support\Agency\AgencyContext;
use Illuminate\Support\Collection;

/**
 * One person on several projects with different Employee IDs (owner, 20 Dec 2026): found by the same bank account
 * number in the agency, allowed only on security guard and sweeper / housekeeping posts, after a warning.
 */
final class SameAccount
{
    /** Designations where the same person may hold posts on several projects. */
    public const POST_PATTERN = '/guard|security|sweeper|house\s*-?\s*keep|safai|cleaner|scavenger/i';

    public static function allowedOn(Post $post): bool
    {
        return preg_match(self::POST_PATTERN, (string) $post->designation) === 1;
    }

    /** Other employees of the agency with this account number (numbers are encrypted, so the last 4 digits narrow it first). */
    public static function find(string $number, int $agencyId, ?Employee $except = null): Collection
    {
        $digits = preg_replace('/\D/', '', $number);
        if ($digits === '') {
            return collect();
        }

        return AgencyContext::unscoped(fn () => Employee::query()->with('post.project')
            ->where('agency_id', $agencyId)->where('account_last4', substr($digits, -4))
            ->when($except?->id, fn ($q, $id) => $q->whereKeyNot($id))->get())
            ->filter(fn (Employee $e) => preg_replace('/\D/', '', (string) $e->account_number) === $digits)->values();
    }

    /**
     * Pop-ups (Fill vacancy, Replace) and imports: the same account on another employee of the agency is refused, except
     * on a guard / sweeper / housekeeping post where it needs the "Yes, same person" tick (owner, 21 Dec 2026).
     *
     * @throws \Illuminate\Validation\ValidationException  'same_account' (warning, tick needed) or $field (refused)
     */
    public static function assertAllowed(?string $number, int $agencyId, Post $post, bool $confirmed, ?Employee $except = null, string $field = 'account_number'): void
    {
        if (blank($number)) {
            return;
        }
        $others = self::find((string) $number, $agencyId, $except);
        if ($others->isEmpty()) {
            return;
        }
        $where = self::describe($others);
        if (! self::allowedOn($post)) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => "This bank account is already used by {$where}. The same account on two employees is allowed only on security guard and sweeper / housekeeping posts."]);
        }
        if (! $confirmed) {
            throw \Illuminate\Validation\ValidationException::withMessages(['same_account' => "Warning: this person is working in {$where} with the same bank account. Tick \"Yes, same person\" to add them for this project too."]);
        }
    }

    public static function describe(Collection $others): string
    {
        return $others->map(fn (Employee $o) => $o->emp_code.' '.$o->name.' ('.($o->post?->designation ?? 'no post').', '.($o->post?->project?->code ?? 'no project').')')->implode('; ');
    }

    /**
     * Employees sharing a bank account with someone else of their agency: [employee id => "ZP-1166 (ASI-US-II), …"]
     * (the "Same bank account" filter and badge). Only accounts with the same last 4 digits are opened (decrypted).
     *
     * @return array<int, string>
     */
    public static function sharedMap(): array
    {
        // light first pass (no decryption): agency + last 4 digits seen more than once
        $ids = Employee::query()->whereNotNull('account_last4')->get(['id', 'agency_id', 'account_last4'])
            ->groupBy(fn ($e) => $e->agency_id.'-'.$e->account_last4)->filter(fn ($g) => $g->count() > 1)->flatten()->pluck('id');
        $candidates = $ids->isEmpty() ? collect() : Employee::query()->whereIn('id', $ids)->with('post.project')
            ->get(['id', 'agency_id', 'emp_code', 'name', 'post_id', 'account_last4', 'account_number']);
        $map = [];
        foreach ($candidates->groupBy(fn (Employee $e) => $e->agency_id.'-'.preg_replace('/\D/', '', (string) $e->account_number)) as $group) {
            if ($group->count() < 2) {
                continue;
            }
            foreach ($group as $e) {
                $map[$e->id] = $group->reject(fn ($o) => $o->id === $e->id)->map(fn ($o) => $o->emp_code.' ('.($o->post?->project?->code ?? 'no project').')')->implode(', ');
            }
        }

        return $map;
    }
}
