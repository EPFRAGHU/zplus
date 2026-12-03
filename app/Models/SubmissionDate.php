<?php

namespace App\Models;

use App\Support\Agency\ScopedToAgency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** The date a month's bills of an agency go to the client (owner, 3 Dec 2026), printed on all that month's bill PDFs. */
#[Fillable(['agency_id', 'month', 'date', 'set_by'])]
class SubmissionDate extends Model
{
    use ScopedToAgency;

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    protected function month(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn ($v) => $v === null ? null : CarbonImmutable::parse($v)->startOfDay(),
            set: fn ($v) => $v === null ? null : CarbonImmutable::parse($v)->startOfMonth()->toDateString(),
        );
    }

    /** The date set for this agency and month, if any. */
    public static function for(int $agencyId, \Carbon\CarbonInterface $month): ?CarbonImmutable
    {
        $d = self::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('month', $month->format('Y-m-01'))->value('date');

        return $d ? CarbonImmutable::parse($d) : null;
    }
}
