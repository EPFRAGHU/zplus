<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use App\Services\Masters\ClientMerge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Developer only: brings each agency down to the single NIHR client (see ClientMerge). */
class ClientMergeController extends Controller
{
    public function show(ClientMerge $merge): View
    {
        Gate::authorize('merge-clients');

        return view('clients.merge', [
            'rows' => Agency::query()->orderBy('name')->get()->map(fn (Agency $a) => [
                'agency' => $a, 'clients' => $merge->clients($a), 'suggested' => $merge->suggestedTarget($a),
            ])->filter(fn ($r) => $r['clients']->isNotEmpty())->values(),
            'name' => null,
            'labels' => ClientMerge::labels(),
        ]);
    }

    public function store(Request $request, ClientMerge $merge): RedirectResponse
    {
        Gate::authorize('merge-clients');
        $data = $request->validate([
            'agency_id' => ['required', new \App\Rules\ExistsInMyAgency(Agency::class)],
            'target_id' => ['required', new \App\Rules\ExistsInMyAgency(Client::class)],
            'name' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'in:MERGE'],
            'merge' => ['required', 'array', 'min:1'],
            'merge.*' => ['integer', new \App\Rules\ExistsInMyAgency(Client::class)],
        ], ['merge.required' => 'Tick the client(s) to merge into the one you keep.', 'merge.min' => 'Tick the client(s) to merge into the one you keep.', 'confirm.in' => 'Type MERGE in capitals to confirm.', 'confirm.required' => 'Type MERGE in capitals to confirm.']);
        $agency = Agency::query()->findOrFail($data['agency_id']);
        $target = Client::query()->where('agency_id', $agency->id)->findOrFail($data['target_id']);
        $only = array_values(array_diff(array_map('intval', $data['merge']), [(int) $target->id]));
        if ($only === []) {
            return back()->withErrors(['merge' => 'Tick at least one client other than the one you keep.'])->withInput();
        }
        $moved = $merge->merge($agency, $target, trim($data['name']), $only);

        return redirect()->route('clients.merge')->with('status', sprintf('%s: %d client(s) merged into %s. Moved %d work orders, %d employees, %d tax invoices and %d payments.',
            $agency->name, count($only), trim($data['name']), $moved['gem_contracts'], $moved['employees'], $moved['tax_invoices'], $moved['payment_receipts']));
    }
}
