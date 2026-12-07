<?php

namespace App\Http\Controllers;

use App\Services\Reports\MonthStatus;
use App\Support\Activity\Activity;
use App\Support\WorkingMonth;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pin-month bar (owner, 7 Dec 2026): per user, kept across sign-in/sign-out; a new pin replaces the old one. */
class PinnedMonthController extends Controller
{
    public function pin(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m', 'after_or_equal:2020-01', 'before_or_equal:2040-12']]);
        $user = $request->user();
        $old = $user->pinned_month?->format('M Y');
        $new = ! empty($data['month']) ? CarbonImmutable::createFromFormat('!Y-m', $data['month']) : null;
        $user->forceFill(['pinned_month' => $new?->toDateString()])->saveQuietly();
        Activity::log('updated', $user, ['pinned_month' => [$old, $new?->format('M Y')]],
            $new ? 'Pinned month '.$new->format('F Y') : 'Month unpinned', section: 'Pin month', label: $user->name);

        return back()->with('status', $new ? 'Month pinned: '.$new->format('F Y').'. Every month page now opens on it.' : 'Month unpinned: pages open on last month again.');
    }

    public function statuses(Request $request, MonthStatus $status): JsonResponse
    {
        $year = $request->integer('fy') ?: WorkingMonth::fyStart(WorkingMonth::current())->year;
        abort_unless($year >= 2020 && $year <= 2040, 404);

        return response()->json(['fy' => $year, 'label' => 'FY '.$year.'-'.substr((string) ($year + 1), 2),
            'months' => $status->year(CarbonImmutable::create($year, 4, 1))]);
    }

    public function panel(Request $request, MonthStatus $status): View
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->input('month'));

        return view('partials.month-panel', ['d' => $status->detail($month), 'pinned' => WorkingMonth::pinned()]);
    }
}
