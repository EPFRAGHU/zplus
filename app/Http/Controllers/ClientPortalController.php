<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\GemContract;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client viewer portal (owner, 30 Dec 2026): read only, one client. Everything here is narrowed to the login's own client
 * (and, through AgencyScope, its agency). Step 1: who the login is for and the client's work orders and projects; staff,
 * attendance, bills and payments pages follow.
 */
class ClientPortalController extends Controller
{
    public function home(Request $request): View
    {
        $client = self::client($request);
        $contracts = GemContract::query()->where('client_id', $client->id)->with(['projects' => fn ($q) => $q->orderBy('name'), 'projects.incharge'])
            ->orderBy('contract_no')->get();

        return view('client.home', ['client' => $client, 'contracts' => $contracts]);
    }

    /** The login's own client; a login whose client is gone sees nothing. */
    public static function client(Request $request): Client
    {
        $id = $request->user()->client_id;
        $client = $id ? Client::query()->with('agency')->find($id) : null;
        abort_unless($client, 403, 'This login is not linked to a client. Ask the agency to check it.');

        return $client;
    }
}
