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
}
