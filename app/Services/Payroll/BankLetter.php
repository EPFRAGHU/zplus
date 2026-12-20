<?php

namespace App\Services\Payroll;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Services\Billing\BillNumbers;
use App\Support\AmountInWords;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Salary transfer letter to the agency's bank for a month: every employee of the agency's projects whose month is
 * locked, with net pay (as on the salary payout sheet). SBI accounts: Emp ID, name, amount; other banks (NEFT):
 * bank, account no., IFSC, amount. Staff without bank details are listed apart and not included in the total.
 */
final class BankLetter
{
    public function __construct(private readonly SalaryPayoutSheet $payouts) {}

    /** Locked and not-yet-locked sheets of the agency for the month (optionally only some projects). */
    public function sheets(Agency $agency, CarbonImmutable $month, ?array $projectIds = null): array
    {
        $all = AttendanceSheet::query()->with('project.contract', 'entries')
            ->where('month', $month->startOfMonth()->toDateString())
            ->whereHas('project.contract', fn ($q) => $q->where('agency_id', $agency->id))
            ->when($projectIds, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->get()->sortBy(fn ($s) => $s->project->contract->contract_no.'|'.$s->project->code)->values();

        return [$all->filter->isLocked()->values(), $all->reject->isLocked()->values()];
    }

    /** @param Collection<int, AttendanceSheet> $sheets locked sheets */
    /**
     * SBI account (the agencies' own bank, paid by direct credit): an SBIN… IFSC, or no IFSC with the bank given as State
     * Bank of India / SBI or left blank (owner, 3 Dec 2026: SBI staff are entered with the account number only).
     */
    public static function isSbi($employee): bool
    {
        if ($employee->pay_by_neft ?? false) {
            return false;   // marked "Pay by NEFT": IFSC starts with SBIN but the account is with another bank (owner, 4 Dec 2026)
        }
        $ifsc = strtoupper(trim((string) $employee->ifsc));
        if ($ifsc !== '') {
            return str_starts_with($ifsc, 'SBIN') && ! self::isSbiSponsored($ifsc);
        }
        $bank = strtoupper(trim((string) $employee->bank_name));

        return $bank === '' || str_contains($bank, 'STATE BANK OF INDIA') || preg_match('/\bSBI\b/', $bank) === 1;
    }

    /**
     * SBIN0RR…: IFSC of a regional rural (Grameen) bank sponsored by SBI, e.g. SBIN0RRVCGB. Not an SBI account, so it is
     * paid by NEFT with its IFSC (owner, 4 Dec 2026).
     */
    public static function isSbiSponsored(?string $ifsc): bool
    {
        return str_starts_with(strtoupper(trim((string) $ifsc)), 'SBIN0RR');
    }

    /** IFSC starts with SBIN: the row where "Pay by NEFT" may be needed (another bank using an SBIN code). */
    public static function hasSbinIfsc($employee): bool
    {
        return str_starts_with(strtoupper(trim((string) $employee->ifsc)), 'SBIN');
    }

    /** Can be paid: an account number, and an IFSC unless it is an SBI account (another bank cannot be paid without one). */
    public static function canPay($employee): bool
    {
        return filled($employee->account_number) && (filled($employee->ifsc) || self::isSbi($employee));
    }

    public function build(Agency $agency, CarbonImmutable $month, Collection $sheets, ?string $projectCode = null): array
    {
        $lines = $sheets->flatMap(fn ($sheet) => $this->payouts->lines($sheet->loadMissing('project'))
            ->map(fn ($l) => $l + ['project' => $sheet->project]))
            ->filter(fn ($l) => $l['net'] > 0)
            ->sortBy(fn ($l) => $l['employee']->emp_code, SORT_NATURAL)->values();
        // Paid by hand (cash; owner, 20 Dec 2026): listed apart, not in the SBI / NEFT lists, files or the letter total.
        [$hand, $lines] = $lines->partition(fn ($l) => (bool) ($l['employee']->pay_by_hand ?? false));
        [$withBank, $missing] = $lines->partition(fn ($l) => self::canPay($l['employee']));
        [$sbi, $neft] = $withBank->partition(fn ($l) => self::isSbi($l['employee']));
        $total = (int) $withBank->sum('net');
        $fy = BillNumbers::financialYear($month);

        return [
            'agency' => $agency, 'month' => $month, 'sheets' => $sheets,
            'sbi' => $sbi->values(), 'neft' => $neft->values(), 'missing' => $missing->values(),
            'hand' => $hand->values(), 'handTotal' => (int) $hand->sum('net'),
            'total' => $total, 'totalWords' => AmountInWords::rupees(Money::format($total)),
            'reference' => $agency->numberPrefix().'/BANK/'.($projectCode ? $projectCode.'/' : '').$month->format('m').'/'.$fy,
        ];
    }
}
