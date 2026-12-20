<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Support\Ifsc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AgencyController extends Controller
{
    public function index(): View
    {
        return view('agencies.index', ['agencies' => Agency::query()
            ->withCount(['contracts', 'employees' => fn ($q) => $q->whereIn('status', ['active', 'notice'])])
            ->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('manage-masters');

        Gate::authorize('add-agency');

        return view('agencies.form', ['agency' => new Agency]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-masters');
        Gate::authorize('add-agency');
        $agency = Agency::query()->create(Arr::except($this->guardBank($request, $this->validated($request)), ['logo']));
        $this->saveLogo($request, $agency);

        return redirect()->route('agencies.index')->with('status', 'Agency added.');
    }

    public function edit(Agency $agency): View
    {
        Gate::authorize('manage-masters');

        return view('agencies.form', compact('agency'));
    }

    public function update(Request $request, Agency $agency): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $agency->update(Arr::except($this->guardBank($request, $this->validated($request, $agency), $agency), ['logo']));
        $this->saveLogo($request, $agency);

        return redirect()->route('agencies.index')->with('status', 'Agency saved.');
    }

    /** The agency's bank account (printed on tax invoices, where the client pays) and its NEFT upload codes. */
    public const BANK_FIELDS = ['bank_name', 'bank_account_no', 'bank_ifsc', 'bank_branch', 'bank_corp_id', 'bank_corp_name', 'bank_address_code'];

    /**
     * Security audit M2 (owner, 26 Nov 2026): only a Super Admin changes the bank details. For anyone else they stay as
     * they are (the form shows them read-only); a request that tries to change them is refused.
     */
    private function guardBank(Request $request, array $data, ?Agency $agency = null): array
    {
        if (\App\Services\Approvals\Approvals::canApprove($request->user())) {
            return $data;
        }
        foreach (self::BANK_FIELDS as $f) {
            $sent = $request->exists($f) ? trim((string) $request->input($f)) : null;
            $now = (string) ($agency?->{$f} ?? '');
            if ($sent !== null && $sent !== '' && strcasecmp($sent, $now) !== 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([$f => 'Only a Super Admin can change the bank details. Ask a Super Admin to make this change.']);
            }
            unset($data[$f]);
        }

        return $data;
    }

    private function validated(Request $request, ?Agency $agency = null): array
    {
        $data = $this->rules($request, $agency);
        if (array_key_exists('hra_percent', $data) && $data['hra_percent'] === null) {
            $data['hra_percent'] = 0;   // left empty = no HRA split on the wage slip
        }

        return $data;
    }

    private function rules(Request $request, ?Agency $agency = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', \App\Support\Codes::PATTERN, 'max:10', Rule::unique('agencies')->ignore($agency)],
            'number_prefix' => ['nullable', 'alpha_num', 'max:6', Rule::unique('agencies')->ignore($agency)],
            'address' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
            'hra_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'registrations' => ['nullable', 'string', 'max:1000'],
            'letterhead_style' => ['sometimes', Rule::in(['classic', 'banner'])],
            'website' => ['nullable', 'string', 'max:255'],
            'letterhead_emails' => ['nullable', 'string', 'max:255'],
            'phones' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_no' => ['nullable', 'regex:/^\d{6,20}$/'],
            'bank_ifsc' => ['nullable', fn ($a, $v, $fail) => Ifsc::isValid($v) || $fail('An IFSC has 11 characters: 4 letters, a zero, then 6 letters or digits.')],
            'bank_branch' => ['nullable', 'string', 'max:255'],
            'bank_corp_id' => ['nullable', 'regex:/^[A-Za-z0-9]{1,20}$/'],
            'bank_corp_name' => ['nullable', 'regex:/^[A-Za-z0-9 .&-]{1,40}$/'],
            'bank_address_code' => ['nullable', 'regex:/^[A-Za-z0-9 .,-]{1,40}$/'],
        ], [
            'bank_corp_id.regex' => 'Enter the corporate ID with letters and digits only.',
            'bank_corp_name.regex' => 'Enter the corporate name as the bank has it (letters, digits, spaces).',
            'bank_address_code.regex' => 'Enter the address code (e.g. BBSR) with letters, digits and spaces.',
            'gstin.regex' => 'Enter a 15-character GSTIN, e.g. 21AAAGO1234F1Z5.', 'pan.regex' => 'Enter a 10-character PAN, e.g. ABCDE1234F.',
            'bank_account_no.regex' => 'Enter the account number using digits only.',
            'logo.max' => 'The logo must be 1 MB or smaller.', 'logo.image' => 'Upload the logo as a PNG or JPG image.',
        ]);
    }

    /** Store an uploaded logo on the private disk and drop the old one. */
    private function saveLogo(Request $request, Agency $agency): void
    {
        if ($request->boolean('remove_logo') && $agency->logo_path) {
            Storage::disk('local')->delete($agency->logo_path);
            $agency->update(['logo_path' => null]);
        }
        if ($file = $request->file('logo')) {
            if ($agency->logo_path) {
                Storage::disk('local')->delete($agency->logo_path);
            }
            $agency->update(['logo_path' => $file->storeAs('letterheads', 'agency-'.$agency->id.'-'.time().'.'.$file->extension(), 'local')]);
        }
    }

    /** Shows the logo on the agency form (the file sits on the private disk). */
    public function logo(Agency $agency): Response
    {
        abort_unless($agency->logo_path && Storage::disk('local')->exists($agency->logo_path), 404);

        return Storage::disk('local')->response($agency->logo_path);
    }

    /** Super Admin: deletes this agency only when nothing depends on it (owner, 17 Nov 2026). */
    public function destroy(Agency $agency): RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('delete-records');
        if ($why = \App\Support\SafeDelete::agency($agency)) {
            return back()->withErrors(['delete' => $why])->with('delete_fix', \App\Support\SafeDelete::fixes($agency));
        }
        $label = $agency->name.' ('.$agency->code.')';
        if ($agency->logo_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($agency->logo_path);
        }
        $agency->delete();
        \App\Support\Activity\Activity::log('deleted', null, [], "Agency deleted: {$label}", section: 'Masters', label: $label);

        return redirect()->route('agencies.index')->with('status', "Agency {$label} deleted.");
    }
}
