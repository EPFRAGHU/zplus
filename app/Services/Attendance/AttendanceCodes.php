<?php

namespace App\Services\Attendance;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Codes used on the PI's Monthly Attendance and Working Certificate.
 */
final class AttendanceCodes
{
    public const LABELS = [
        'P' => 'Present',
        'CL' => 'Casual leave',
        'EL' => 'Earned leave',
        'RH' => 'Restricted holiday',
        'CH' => 'Compensatory leave / holiday',
        'T' => 'Tour / training',
        'H' => 'Holiday',
        'SAT' => 'Saturday',
        'SUN' => 'Sunday',
        'HD' => 'Half day',
        'A' => 'Absent (leave without pay)',
        'L' => 'Leave without pay / leave exhausted',
        // Z Plus (owner, 20 Dec 2026): weekly off, leave period, and more than one duty a day (paid and billed per duty)
        'OFF' => 'Off (not paid)',
        'LV' => 'On leave (not paid)',
        '1' => '1 duty',
        '2' => '2 duties',
        '3' => '3 duties',
    ];

    /** Codes that count as a full paid day. HD counts half; 2 and 3 count two and three duties. A, L, OFF and LV are unpaid. */
    private const PAID = ['P', 'CL', 'EL', 'RH', 'CH', 'T', 'H', 'SAT', 'SUN'];

    /** Duties a day for the duty codes. */
    private const DUTIES = ['1' => 1, '2' => 2, '3' => 3];

    /** Codes of a day actually worked: only these may have overtime hours (owner, 21 Dec 2026). */
    public const OT_CODES = ['P', '1', '2', '3', 'HD'];

    public static function allowsOvertime(?string $code): bool
    {
        return in_array(strtoupper((string) $code), self::OT_CODES, true);
    }

    /** Codes only Z Plus uses; LV is set by the app from the employee's leave, never chosen. */
    public const ZPLUS_ONLY = ['OFF', '1', '2', '3'];

    /**
     * Codes offered in a row's drop-down: everything except LV, and the Z Plus codes only for Z Plus; 2 / 3 duties only
     * up to the post's most duties a day (2 DEO / MTS, 3 guard, housekeeping, labour).
     *
     * @return array<string, string>
     */
    public static function choices(bool $zplus, int $maxDuties = 1): array
    {
        return array_filter(self::LABELS, fn ($label, $code) => (string) $code !== 'LV'
            && ($zplus || ! in_array((string) $code, self::ZPLUS_ONLY, true))
            && (! isset(self::DUTIES[$code]) || ($maxDuties > 1 && self::DUTIES[$code] <= $maxDuties)), ARRAY_FILTER_USE_BOTH);   // 1 / 2 / 3 only on posts with more than one duty
    }

    /**
     * Days worked (in halves) and the duties above one a day, for the 26 / 27 day cap: the cap is on days, the extra
     * duties are paid on top (owner: "26 days, say 45 duties, paid for 45").
     *
     * @param  array<int,string>  $codes
     * @return array{days_halves: int, extra: int}
     */
    public static function duties(array $codes): array
    {
        $halves = 0;
        $extra = 0;
        foreach ($codes as $code) {
            $code = strtoupper((string) $code);
            if (isset(self::DUTIES[$code])) {
                $halves += 2;
                $extra += self::DUTIES[$code] - 1;
            } elseif (in_array($code, self::PAID, true)) {
                $halves += 2;
            } elseif ($code === 'HD') {
                $halves += 1;
            }
        }

        return ['days_halves' => $halves, 'extra' => $extra];
    }

    /**
     * @param  int[]  $holidays  day numbers that are holidays
     * @return array<int,string> day => code
     */
    public static function defaultMonth(CarbonImmutable $month, array $holidays = [], bool $saturdayOff = true): array
    {
        $codes = [];
        $start = $month->startOfMonth();
        for ($d = 1; $d <= $start->daysInMonth; $d++) {
            $date = $start->setDay($d);
            $codes[$d] = match (true) {
                in_array($d, $holidays, true) => 'H',
                $date->isSunday() => 'SUN',
                $saturdayOff && $date->isSaturday() => 'SAT',
                default => 'P',
            };
        }

        return $codes;
    }

    /**
     * Duties worked in the month (owner, 21 Dec 2026): P and 1 = one duty, 2 = two, 3 = three, HD = half; leave, holidays,
     * Sundays, OFF and absence are not duties. Shown next to "Paid days / duties" in the Z Plus attendance grid.
     *
     * @param  array<int,string>  $codes  returns e.g. "45" or "44.5"
     */
    public static function workedDuties(array $codes): string
    {
        $halves = 0;
        foreach ($codes as $code) {
            $code = strtoupper((string) $code);
            $halves += match (true) {
                $code === 'P' => 2,
                isset(self::DUTIES[$code]) => 2 * self::DUTIES[$code],
                $code === 'HD' => 1,
                default => 0,
            };
        }

        return intdiv($halves, 2).($halves % 2 ? '.5' : '');
    }

    /** @param array<int,string> $codes  returns e.g. "29.5" */
    public static function paidDays(array $codes): string
    {
        $halves = 0;
        foreach ($codes as $code) {
            $code = strtoupper((string) $code);
            if (! array_key_exists($code, self::LABELS)) {
                throw new InvalidArgumentException("Unknown attendance code: {$code}");
            }
            $halves += isset(self::DUTIES[$code]) ? 2 * self::DUTIES[$code] : (in_array($code, self::PAID, true) ? 2 : ($code === 'HD' ? 1 : 0));
        }

        return intdiv($halves, 2).'.'.($halves % 2 ? '5' : '0');
    }
}
