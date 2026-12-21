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
 * Super Admins change them at once; Accounts may change them too, held for a Super Admin's approval (owner, 21 Dec 2026).
 * Only Super Admins remove them. Every change is in the Activity log.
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
            'canEdit' => Gate::allows('pay-rules-edit'), 'canSaveNow' => Gate::allows('pay-rules'),
            'pending' => self::pendingFor($contract),
        ]);
    }

    public function update(Request $request, GemContract $contract): RedirectResponse
    {
        Gate::authorize('pay-rules-edit');
        $payload = $request->except(['_token', '_method']);
        self::validated($contract, $payload);   // mistakes shown on the form before anything is sent
        if (Gate::allows('pay-rules')) {
            self::persist($contract, $payload, $request->user());

            return redirect()->route('contracts.pay-rule', $contract)->with('status', 'Pay and bill rules saved. Salary payout, bank letter, register of wages and new bills of this work order follow them; press Recalculate on an open bill to bring it up to date.');
        }
        // Accounts (owner, 21 Dec 2026): the change waits for a Super Admin; the rules in force stay until approved.
        try {
            $approval = self::sendForApproval($contract, $payload, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()])->withInput();
        }

        return redirect()->route('contracts.pay-rule', $contract)->with('status', $approval
            ? 'Sent to the Super Admin for approval ('.count($approval->changes).' '.\Illuminate\Support\Str::plural('change', count($approval->changes)).'). The rules in force stay until it is approved.'
            : 'Nothing was changed.');
    }

    /** @return array the validated data (throws ValidationException with the form's messages) */
    private static function validated(GemContract $contract, array $payload): array
    {
        $contract->loadMissing('projects.posts');
        $postIds = $contract->projects->flatMap->posts->pluck('id')->all();
        $data = \Illuminate\Support\Facades\Validator::make($payload, [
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
            'bill_esi_fixed.required_if' => 'Enter the fixed ESI amount for the bill (CPWD Berhampur: 1200).', 'bill_ref.regex' => 'The reference may have letters, digits, / - . ( ) _ and {n} for the bill serial.'])->validate();
        $foreign = array_diff(array_map('intval', array_keys($data['posts'] ?? [])), $postIds);
        abort_if($foreign !== [], 404);

        return $data;
    }

    /**
     * Saves the pay and bill rules from the form's values: straight away for a Super Admin, or when a Super Admin
     * approves what Accounts sent (StaffChanges::apply, type pay_rule).
     */
    public static function persist(GemContract $contract, array $payload, \App\Models\User $user): void
    {
        $data = self::validated($contract, $payload);
        $r = new Request($payload);
        $money = fn ($v) => $v === null || $v === '' ? null : number_format((float) $v, 2, '.', '');

        // Service charge base switches (owner, 20 Dec 2026); a form without them (older page) keeps sending bill_sc_base.
        $data['bill_sc_base'] = $r->has('sc_switches')
            ? WageRule::scBaseFromSwitches($r->boolean('sc_on_epf'), $r->boolean('sc_on_esi'), $r->boolean('sc_on_bonus'))
            : ($data['bill_sc_base'] ?? 'subtotal');

        DB::transaction(function () use ($r, $contract, $data, $money, $user) {
            WageRule::query()->updateOrCreate(['gem_contract_id' => $contract->id], [
                'agency_id' => $contract->agency_id, 'day_cap' => $r->boolean('day_cap'), 'epf_base' => $data['epf_base'],
                'epf_per_day' => $data['epf_base'] === 'per_day' ? $money($data['epf_per_day'] ?? null) : null,
                'epf_fixed' => $data['epf_base'] === 'fixed' ? $money($data['epf_fixed'] ?? null) : null,
                'extra_hour_mode' => $data['extra_hour_mode'],
                'extra_hour_rate' => $data['extra_hour_mode'] === 'fixed' ? $money($data['extra_hour_rate'] ?? null) : null, 'extra_hours_max' => ($data['extra_hours_max'] ?? null) ?: null,
                'bonus_per_day' => $money($data['bonus_per_day'] ?? null), 'note' => $data['note'] ?? null, 'updated_by' => $user->id,
                'pay_paise' => $r->boolean('pay_paise'), 'tds' => $r->boolean('tds'),
                'bill_sc_percent' => number_format((float) $data['bill_sc_percent'], 3, '.', ''), 'bill_sc_base' => $data['bill_sc_base'], 'bill_sc_incl_gst' => $r->boolean('bill_sc_incl_gst'),
                'bill_layout' => $data['bill_layout'] ?? 'standard', 'bill_intro' => trim((string) ($data['bill_intro'] ?? '')) ?: null,
                'bill_sign_note' => trim((string) ($data['bill_sign_note'] ?? '')) ?: null,
                'bill_sc_on_epf' => $r->boolean('sc_on_epf'), 'bill_sc_on_esi' => $r->boolean('sc_on_esi'), 'bill_sc_on_bonus' => $r->boolean('sc_on_bonus'),
                'bill_cpoh_percent' => ($data['bill_cpoh_percent'] ?? null) === null || (float) $data['bill_cpoh_percent'] == 0 ? null : number_format((float) $data['bill_cpoh_percent'], 3, '.', ''),
                'bill_epf' => $data['bill_epf'], 'bill_esi' => $data['bill_esi'], 'bill_esi_fixed' => $data['bill_esi'] === 'fixed' ? $money($data['bill_esi_fixed'] ?? null) : null,
                'bill_extras_after_sc' => $r->boolean('bill_extras_after_sc'), 'bill_calendar_days' => $r->boolean('bill_calendar_days'),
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

    }

    /** What the form would change, as [label => [now, changed to]] (shown on the Approvals page). */
    public static function differences(GemContract $contract, array $payload): array
    {
        $before = self::snapshot($contract);
        DB::beginTransaction();   // a dry run: saved, read back, then undone - nothing is kept
        try {
            self::persist($contract, $payload, auth()->user());
            $after = self::snapshot($contract->fresh());
        } finally {
            DB::rollBack();
        }
        $out = [];
        foreach ($after as $label => $v) {
            if (($before[$label] ?? null) !== $v) {
                $out[$label] = [$before[$label] ?? null, $v];
            }
        }

        return $out;
    }

    /** @return array<string, ?string> readable values of the rule and the per-post bonus / allowance */
    private static function snapshot(GemContract $contract): array
    {
        $rule = WageRule::query()->where('gem_contract_id', $contract->id)->first();
        $yes = fn ($v) => $v ? 'On' : 'Off';
        $out = [];
        if ($rule) {
            $sw = $rule->scSwitches();
            $out = [
                'Day limit 26 / 27' => $yes($rule->day_cap), 'EPF worked out on' => $rule->epf_base, 'EPF ₹ a day' => $rule->epf_per_day, 'EPF fixed wage' => $rule->epf_fixed,
                'Extra hours paid' => $rule->extra_hour_mode, 'Extra hours ₹ an hour' => $rule->extra_hour_rate, 'Extra hours at most' => $rule->extra_hours_max === null ? null : (string) $rule->extra_hours_max,
                'Bonus ₹ a day' => $rule->bonus_per_day, 'Pay to the paisa' => $yes($rule->pay_paise), 'TDS' => $yes($rule->tds), 'Note' => $rule->note,
                'Service charge %' => (string) $rule->bill_sc_percent, 'Service charge on EPF' => $yes($sw[0]), 'Service charge on ESI' => $yes($sw[1]), 'Service charge on bonus / allowance' => $yes($sw[2]),
                'Service charge includes GST' => $yes($rule->bill_sc_incl_gst), 'CPOH %' => $rule->bill_cpoh_percent === null ? null : (string) $rule->bill_cpoh_percent,
                'EPF on the bill' => $rule->bill_epf, 'ESI on the bill' => $rule->bill_esi, 'Fixed ESI' => $rule->bill_esi_fixed,
                'Bonus and allowance after service charge' => $yes($rule->bill_extras_after_sc), 'Bill every day of the month' => $yes($rule->bill_calendar_days),
                'Bill period starts on day' => $rule->bill_period_start === null ? null : (string) $rule->bill_period_start, 'Reference no.' => $rule->bill_ref,
                'Bill layout' => WageRule::LAYOUTS[$rule->bill_layout] ?? $rule->bill_layout, 'Description paragraph' => $rule->bill_intro, 'Line under the signature' => $rule->bill_sign_note,
            ];
        }
        $contract->loadMissing('projects.posts');
        foreach (WageRulePost::query()->with('post')->whereIn('post_id', $contract->projects->flatMap->posts->pluck('id'))->get() as $pr) {
            $out['Bonus a month – '.$pr->post?->designation] = $pr->bonus_monthly === null ? null : (string) $pr->bonus_monthly;
            $out['Allowance a month – '.$pr->post?->designation] = $pr->allowance_monthly === null ? null : (string) $pr->allowance_monthly;
        }

        return array_map(fn ($v) => $v === null || $v === '' ? null : (string) $v, $out);
    }

    /** Accounts' change sent to a Super Admin; an earlier waiting one for the same work order is replaced. */
    private static function sendForApproval(GemContract $contract, array $payload, \App\Models\User $user): ?\App\Models\Approval
    {
        $changes = self::differences($contract, $payload);
        if ($changes === []) {
            return null;
        }

        return DB::transaction(function () use ($contract, $payload, $user, $changes) {
            foreach (self::pendingFor($contract) as $old) {
                $old->update(['status' => 'superseded', 'decided_at' => now(), 'reason' => 'Sent again with new values']);
            }
            $approval = \App\Models\Approval::query()->create(['agency_id' => $contract->agency_id, 'type' => 'pay_rule', 'month' => now()->startOfMonth()->toDateString(),
                'label' => 'Pay rules: '.$contract->contract_no.($contract->client ? ' ('.$contract->client->name.')' : ''),
                'changes' => $changes, 'details' => ['gem_contract_id' => $contract->id, 'payload' => $payload],
                'fingerprint' => hash('sha256', json_encode(self::snapshot($contract))), 'status' => 'pending', 'submitted_by' => $user->id, 'submitted_at' => now()]);
            Activity::log('status', $contract, [], 'Pay rules change sent for approval ('.count($changes).' changes)', $user, section: 'Work orders');

            return $approval;
        });
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Approval> waiting pay rule changes of this work order */
    public static function pendingFor(GemContract $contract): \Illuminate\Support\Collection
    {
        return \App\Models\Approval::query()->where('type', 'pay_rule')->where('status', 'pending')->where('agency_id', $contract->agency_id)->get()
            ->filter(fn ($a) => (int) ($a->details['gem_contract_id'] ?? 0) === (int) $contract->id)->values();
    }

    /** At approval: nothing else changed the rules since sending (else send again). */
    public static function applyApproved(\App\Models\Approval $approval): string
    {
        $contract = GemContract::query()->find($approval->details['gem_contract_id'] ?? 0) ?? throw new \RuntimeException('The work order no longer exists.');
        if (hash('sha256', json_encode(self::snapshot($contract))) !== $approval->fingerprint) {
            throw new \RuntimeException('The pay rules were changed in another way after sending. Return this and ask for it to be sent again.');
        }
        self::persist($contract, $approval->details['payload'] ?? [], $approval->submitter ?? auth()->user());

        return 'Pay rules of '.$contract->contract_no.' saved. Press Recalculate on an open bill to bring it up to date.';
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
