<?php

namespace App\Services\Billing;

final class BillLine
{
    public string $amount = '0.00';
    public string $epfAmount = '0.00';    // employer EPF for this person
    public string $esicAmount = '0.00';   // employer ESIC for this person

    /** Exact (unrounded) amount, as Excel carries it; $amount is this shown to 2 decimals. */
    public ?\Brick\Math\BigRational $exact = null;

    /** EPF wage ceiling for this line when it differs from the calculator's (a stored bill's own ceiling). */
    public ?\Brick\Math\BigRational $epfCeiling = null;

    /** Overtime of this person (owner, 21 Dec 2026): hours × ₹ an hour, added to the wages (EPF, ESIC, service charge on it). */
    public string $otHours = '0';

    public string $otRate = '0';

    public function withOvertime(?string $hours, ?string $rate): self
    {
        if ((float) $hours > 0 && (float) $rate > 0) {
            $this->otHours = (string) $hours;
            $this->otRate = (string) $rate;
        }

        return $this;
    }

    public function otAmount(): \Brick\Math\BigRational
    {
        return \App\Support\Exact::of($this->otHours)->multipliedBy($this->otRate);
    }

    private function __construct(
        public readonly string $label,
        public readonly string $rate,
        public readonly string $rateType,   // monthly | daily
        public readonly ?int $daysInMonth,
        public readonly string $paidDays,
        public readonly mixed $ref = null,  // e.g. the Employee model, carried through untouched
        public readonly bool $epf = false,  // EPF switched on for this employee
        public readonly bool $esic = false, // ESIC switched on for this employee
    ) {}

    public static function monthly(string $label, string $rate, int $daysInMonth, string $paidDays, mixed $ref = null, bool $epf = false, bool $esic = false): self
    {
        return new self($label, $rate, 'monthly', $daysInMonth, $paidDays, $ref, $epf, $esic);
    }

    public static function daily(string $label, string $rate, string $paidDays, mixed $ref = null, bool $epf = false, bool $esic = false): self
    {
        return new self($label, $rate, 'daily', null, $paidDays, $ref, $epf, $esic);
    }
}
