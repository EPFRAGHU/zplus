<?php

namespace App\Http\Controllers;

use App\Models\GemContract;
use App\Models\WageRule;
use App\Models\WageRulePost;
use App\Support\Activity\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Z Plus pay rules of one work order (owner, 9 Dec 2026): day cap 26 / 27, EPF on wages or on ₹ a day (CRPF),
 * extra hours (CPWD BBSR), bonus a day (CRPF), monthly bonus / allowance per post (OCC). Everyone with billing may look;
 * only the owner (Super Admins) may change or remove them. Every change is in the Activity log.
 */
class WageRuleController extends Controller
{
    /** Ready-made settings from the owner's own sheets (Oct 2026), filled into the form by the buttons; nothing is saved until Save. */
    public const PRESETS = [
        'standard' => ['label' => 'Standard (ASI, TBPM)', 'day_cap' => true, 'epf_base' => 'wages'],
        'cpwd_bbsr' => ['label' => 'CPWD BBSR (extra hours ₹114.75, max 50)', 'day_cap' => true, 'epf_base' => 'wages', 'extra_hour_rate' => '114.75', 'extra_hours_max' => 50],
        'crpf' => ['label' => 'CRPF (EPF on days × ₹500, bonus ₹57.72 a day)', 'day_cap' => true, 'epf_base' => 'per_day', 'epf_per_day' => '500', 'bonus_per_day' => '57.72'],
        'occ' => ['label' => 'OCC (double duty, bonus + allowance per post)', 'day_cap' => false, 'epf_base' => 'wages'],
        'monthly' => ['label' => 'Fixed monthly (BJB College, Khurda Cook)', 'day_cap' => false, 'epf_base' => 'wages'],
    ];

    public function edit(GemContract $contract): View
    {
        Gate::authorize('billing');
        $contract->load('client', 'wageRule', 'projects.posts');
        $posts = $contract->projects->flatMap->posts;

        return view('wage-rules.edit', [
            'contract' => $contract, 'rule' => $contract->wageRule, 'posts' => $posts,
            'postRules' => WageRulePost::query()->whereIn('post_id', $posts->pluck('id'))->get()->keyBy('post_id'),
            'canEdit' => Gate::allows('pay-rules'),
        ]);
    }

    public function update(Request $request, GemContract $contract): RedirectResponse
    {
        Gate::authorize('pay-rules');
        $contract->load('projects.posts');
        $postIds = $contract->projects->flatMap->posts->pluck('id')->all();
        $data = $request->validate([
            'day_cap' => ['nullable', 'boolean'],
            'epf_base' => ['required', 'in:wages,per_day'],
            'epf_per_day' => ['nullable', 'required_if:epf_base,per_day', 'numeric', 'min:0.01', 'max:100000'],
            'extra_hour_rate' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'extra_hours_max' => ['nullable', 'integer', 'min:1', 'max:744'],
            'bonus_per_day' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
            'posts' => ['array'],
            'posts.*.bonus_monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'posts.*.allowance_monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], ['epf_per_day.required_if' => 'Enter the ₹ a day the EPF is worked out on (CRPF: 500).']);
        $foreign = array_diff(array_map('intval', array_keys($data['posts'] ?? [])), $postIds);
        abort_if($foreign !== [], 404);
        $money = fn ($v) => $v === null || $v === '' ? null : number_format((float) $v, 2, '.', '');

        DB::transaction(function () use ($request, $contract, $data, $money) {
            WageRule::query()->updateOrCreate(['gem_contract_id' => $contract->id], [
                'agency_id' => $contract->agency_id, 'day_cap' => $request->boolean('day_cap'), 'epf_base' => $data['epf_base'],
                'epf_per_day' => $data['epf_base'] === 'per_day' ? $money($data['epf_per_day'] ?? null) : null,
                'extra_hour_rate' => $money($data['extra_hour_rate'] ?? null), 'extra_hours_max' => ($data['extra_hours_max'] ?? null) ?: null,
                'bonus_per_day' => $money($data['bonus_per_day'] ?? null), 'note' => $data['note'] ?? null, 'updated_by' => $request->user()->id,
            ]);
            foreach ($data['posts'] ?? [] as $postId => $p) {
                $bonus = $money($p['bonus_monthly'] ?? null);
                $allow = $money($p['allowance_monthly'] ?? null);
                $row = WageRulePost::query()->where('post_id', $postId)->first();
                if ($bonus === null && $allow === null) {
                    $row?->delete();

                    continue;
                }
                WageRulePost::query()->updateOrCreate(['post_id' => (int) $postId], ['agency_id' => $contract->agency_id, 'bonus_monthly' => $bonus, 'allowance_monthly' => $allow]);
            }
        });

        return redirect()->route('contracts.pay-rule', $contract)->with('status', 'Pay rules saved. Salary payout, bank letter and register of wages of this work order now follow them.');
    }

    public function destroy(Request $request, GemContract $contract): RedirectResponse
    {
        Gate::authorize('pay-rules');
        $rule = $contract->wageRule ?? abort(404);
        DB::transaction(function () use ($contract, $rule) {
            $postIds = $contract->projects()->with('posts')->get()->flatMap->posts->pluck('id');
            WageRulePost::query()->whereIn('post_id', $postIds)->get()->each->delete();
            $rule->delete();
        });
        Activity::log('updated', $contract, [], 'Z Plus pay rules removed: paid as before (rate × days)', $request->user(), section: 'Work orders');

        return redirect()->route('contracts.pay-rule', $contract)->with('status', 'Pay rules removed. This work order is paid as before.');
    }
}
