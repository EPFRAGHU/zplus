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
        'asi' => ['label' => 'ASI', 'bill_layout' => 'asi', 'day_cap' => true, 'epf_base' => 'wages', 'extra_hour_mode' => 'double',
            'bill_epf' => 'split', 'bill_esi' => 'percent', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'subtotal', 'bill_sc_incl_gst' => true],
        'tbpm_labour' => ['label' => 'TBPM Labour', 'bill_layout' => 'tbpm', 'day_cap' => true, 'epf_base' => 'wages', 'bill_calendar_days' => true,
            'bill_epf' => 'p13', 'bill_esi' => 'percent', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'wages', 'bill_sc_incl_gst' => false],
        'tbpm_sg' => ['label' => 'TBPM Security / Sweeper', 'bill_layout' => 'tbpm', 'day_cap' => true, 'epf_base' => 'wages', 'bill_calendar_days' => true,
            'bill_epf' => 'p13', 'bill_esi' => 'percent', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'statutory', 'bill_sc_incl_gst' => false],
        'cpwd_bbsr' => ['label' => 'CPWD BBSR', 'day_cap' => true, 'epf_base' => 'fixed', 'epf_fixed' => '15000', 'extra_hour_rate' => '114.75', 'extra_hours_max' => 50,
            'bill_epf' => 'none', 'bill_esi' => 'none', 'bill_sc_percent' => '3.26', 'bill_sc_base' => 'subtotal', 'bill_sc_incl_gst' => false, 'bill_cpoh_percent' => '7.5', 'bill_ref' => 'ZP/CPWD/BBSR/{n}'],
        'cpwd_berhampur' => ['label' => 'CPWD Berhampur', 'day_cap' => true, 'epf_base' => 'fixed', 'epf_fixed' => '15000',
            'bill_epf' => 'p12', 'bill_esi' => 'fixed', 'bill_esi_fixed' => '1200', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'subtotal', 'bill_sc_incl_gst' => true, 'bill_ref' => 'ZP/CPWD/BERM/{n}'],
        'crpf' => ['label' => 'CRPF', 'day_cap' => true, 'epf_base' => 'per_day', 'epf_per_day' => '500', 'bonus_per_day' => '57.72',
            'bill_epf' => 'split', 'bill_esi' => 'percent', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'subtotal', 'bill_sc_incl_gst' => true, 'bill_period_start' => 28, 'bill_ref' => 'ZP/{n}/CRPF'],
        'occ' => ['label' => 'OCC', 'day_cap' => false, 'epf_base' => 'wages', 'bill_extras_after_sc' => true,
            'bill_epf' => 'p13', 'bill_esi' => 'percent', 'bill_sc_percent' => '4', 'bill_sc_base' => 'wages', 'bill_sc_incl_gst' => false, 'bill_ref' => 'ZP/OCC/{n}'],
        'monthly' => ['label' => 'BJB College / Khurda Cook (monthly)', 'day_cap' => false, 'epf_base' => 'wages',
            'bill_epf' => 'p13', 'bill_esi' => 'percent', 'bill_sc_percent' => '3.85', 'bill_sc_base' => 'wages', 'bill_sc_incl_gst' => false],
    ];

    /** Every field a preset may set; the form's script clears the ones a preset leaves out. */
    public const FIELDS = ['epf_per_day', 'epf_fixed', 'extra_hour_rate', 'extra_hours_max', 'bonus_per_day', 'bill_sc_percent', 'bill_cpoh_percent', 'bill_esi_fixed', 'bill_period_start', 'bill_ref'];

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
            'epf_base' => ['required', 'in:wages,per_day,fixed'],
            'epf_per_day' => ['nullable', 'required_if:epf_base,per_day', 'numeric', 'min:0.01', 'max:100000'],
            'epf_fixed' => ['nullable', 'required_if:epf_base,fixed', 'numeric', 'min:1', 'max:1000000'],
            'extra_hour_mode' => ['required', 'in:fixed,double'],
            'extra_hour_rate' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'extra_hours_max' => ['nullable', 'integer', 'min:1', 'max:744'],
            'bonus_per_day' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'pay_paise' => ['nullable', 'boolean'],
            'tds' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'bill_sc_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'bill_layout' => ['nullable', 'in:'.implode(',', array_keys(WageRule::LAYOUTS))],
            'bill_intro' => ['nullable', 'string', 'max:2000'],
            'bill_sign_note' => ['nullable', 'string', 'max:200'],
            'bill_sc_base' => ['nullable', 'in:wages,statutory,subtotal,custom'],
            'sc_on_epf' => ['nullable', 'boolean'], 'sc_on_esi' => ['nullable', 'boolean'], 'sc_on_bonus' => ['nullable', 'boolean'],
            'bill_sc_incl_gst' => ['nullable', 'boolean'],
            'bill_cpoh_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'bill_epf' => ['required', 'in:split,p12,p13,none'],
            'bill_esi' => ['required', 'in:percent,fixed,none'],
            'bill_esi_fixed' => ['nullable', 'required_if:bill_esi,fixed', 'numeric', 'min:0', 'max:10000000'],
            'bill_extras_after_sc' => ['nullable', 'boolean'],
            'bill_calendar_days' => ['nullable', 'boolean'],
            'bill_period_start' => ['nullable', 'integer', 'min:2', 'max:28'],
            'bill_ref' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\/\-\.\(\)_{} ]+$/'],
            'posts' => ['array'],
            'posts.*.bonus_monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'posts.*.allowance_monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], ['epf_per_day.required_if' => 'Enter the ₹ a day the EPF is worked out on (CRPF: 500).', 'epf_fixed.required_if' => 'Enter the fixed EPF wage for 26 days (CPWD: 15000).',
            'bill_esi_fixed.required_if' => 'Enter the fixed ESI amount for the bill (CPWD Berhampur: 1200).', 'bill_ref.regex' => 'The reference may have letters, digits, / - . ( ) _ and {n} for the bill serial.']);
        $foreign = array_diff(array_map('intval', array_keys($data['posts'] ?? [])), $postIds);
        abort_if($foreign !== [], 404);
        $money = fn ($v) => $v === null || $v === '' ? null : number_format((float) $v, 2, '.', '');

        // Service charge base switches (owner, 20 Dec 2026); a form without them (older page) keeps sending bill_sc_base.
        $data['bill_sc_base'] = $request->has('sc_switches')
            ? WageRule::scBaseFromSwitches($request->boolean('sc_on_epf'), $request->boolean('sc_on_esi'), $request->boolean('sc_on_bonus'))
            : ($data['bill_sc_base'] ?? 'subtotal');

        DB::transaction(function () use ($request, $contract, $data, $money) {
            WageRule::query()->updateOrCreate(['gem_contract_id' => $contract->id], [
                'agency_id' => $contract->agency_id, 'day_cap' => $request->boolean('day_cap'), 'epf_base' => $data['epf_base'],
                'epf_per_day' => $data['epf_base'] === 'per_day' ? $money($data['epf_per_day'] ?? null) : null,
                'epf_fixed' => $data['epf_base'] === 'fixed' ? $money($data['epf_fixed'] ?? null) : null,
                'extra_hour_mode' => $data['extra_hour_mode'],
                'extra_hour_rate' => $data['extra_hour_mode'] === 'fixed' ? $money($data['extra_hour_rate'] ?? null) : null, 'extra_hours_max' => ($data['extra_hours_max'] ?? null) ?: null,
                'bonus_per_day' => $money($data['bonus_per_day'] ?? null), 'note' => $data['note'] ?? null, 'updated_by' => $request->user()->id,
                'pay_paise' => $request->boolean('pay_paise'), 'tds' => $request->boolean('tds'),
                'bill_sc_percent' => number_format((float) $data['bill_sc_percent'], 3, '.', ''), 'bill_sc_base' => $data['bill_sc_base'], 'bill_sc_incl_gst' => $request->boolean('bill_sc_incl_gst'),
                'bill_layout' => $data['bill_layout'] ?? 'standard', 'bill_intro' => trim((string) ($data['bill_intro'] ?? '')) ?: null,
                'bill_sign_note' => trim((string) ($data['bill_sign_note'] ?? '')) ?: null,
                'bill_sc_on_epf' => $request->boolean('sc_on_epf'), 'bill_sc_on_esi' => $request->boolean('sc_on_esi'), 'bill_sc_on_bonus' => $request->boolean('sc_on_bonus'),
                'bill_cpoh_percent' => ($data['bill_cpoh_percent'] ?? null) === null || (float) $data['bill_cpoh_percent'] == 0 ? null : number_format((float) $data['bill_cpoh_percent'], 3, '.', ''),
                'bill_epf' => $data['bill_epf'], 'bill_esi' => $data['bill_esi'], 'bill_esi_fixed' => $data['bill_esi'] === 'fixed' ? $money($data['bill_esi_fixed'] ?? null) : null,
                'bill_extras_after_sc' => $request->boolean('bill_extras_after_sc'), 'bill_calendar_days' => $request->boolean('bill_calendar_days'),
                'bill_period_start' => ($data['bill_period_start'] ?? null) ?: null, 'bill_ref' => trim((string) ($data['bill_ref'] ?? '')) ?: null,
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

        return redirect()->route('contracts.pay-rule', $contract)->with('status', 'Pay and bill rules saved. Salary payout, bank letter, register of wages and new bills of this work order follow them; press Recalculate on an open bill to bring it up to date.');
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
