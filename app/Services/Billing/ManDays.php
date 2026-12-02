<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Support\Exact;

/**
 * Man-days of a sub-bill's shift posts (owner, 2 Dec 2026): security guards, sweepers and other posts worked in shifts
 * or billed per man-day. A 24-hour point is 1 post x 3 shifts = 3 man-days a day; in a 30-day month 90 man-days are
 * sanctioned. Worked man-days = the days worked by everyone on the post. Display only: the amounts are the bill's own.
 */
final class ManDays
{
    /** @return list<array{designation: string, posts: int, shifts: int, people: int, sanctioned: int, worked: string, rate: string, perManDay: bool, amount: string, over: bool}> */
    public static function forInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing('lines.employee.post');
        $days = $invoice->month->daysInMonth;
        $rows = [];
        foreach ($invoice->lines->groupBy(fn ($l) => $l->employee?->post_id ?? 0) as $lines) {
            $post = $lines->first()->employee?->post;
            if (! $post || (! $post->hasShifts() && ! $post->man_day_rate)) {
                continue;
            }
            $worked = $lines->reduce(fn ($c, $l) => $c->plus(Exact::of((string) $l->paid_days)), Exact::zero());
            $amount = $lines->reduce(fn ($c, $l) => $c->plus(Exact::of((string) $l->amount)), Exact::zero());
            $rows[] = [
                'designation' => $post->designation, 'posts' => (int) $post->sanctioned_qty, 'shifts' => max(1, (int) $post->shifts_per_day),
                'people' => $post->capacity(), 'sanctioned' => $post->manDays($days),
                'worked' => rtrim(rtrim((string) $worked->toScale(1, \Brick\Math\RoundingMode::HalfUp), '0'), '.'),
                'rate' => Exact::money(Exact::of((string) $lines->first()->rate)), 'perManDay' => (bool) $post->man_day_rate,
                'amount' => Exact::money($amount), 'over' => $worked->compareTo($post->manDays($days)) > 0,
            ];
        }

        return $rows;
    }
}
