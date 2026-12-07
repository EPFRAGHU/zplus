<?php

namespace App\Http\Controllers;

use App\Models\BackupRun;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Database backups reported by the backup scripts (owner, 26 Nov 2026). Developer only. */
class BackupStatusController extends Controller
{
    public function index(): View
    {
        Gate::authorize('view-activity');

        return view('backups.index', ['runs' => BackupRun::query()->latest('finished_at')->latest('id')->limit(100)->get()]);
    }

    /** "Take backup now" (owner, 7 Dec 2026): developer only; the server job picks it up within a minute. */
    public function request(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        Gate::authorize('view-activity');
        abort_unless($request->user()->isDeveloper(), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $latest = \App\Models\BackupRequest::latestOne();
        if ($latest && $latest->pending()) {
            return back()->with('status', 'A backup is already '.($latest->status === 'running' ? 'running' : 'waiting for the server').'. The card shows when it is done.');
        }
        $req = \App\Models\BackupRequest::query()->create(['requested_by' => $request->user()->id, 'reason' => $data['reason'] ?? null]);
        \App\Support\Activity\Activity::log('created', null, [], 'Backup requested from the app (#'.$req->id.')'.(! empty($data['reason']) ? ': '.$data['reason'] : ''), section: 'Backups');

        return back()->with('status', 'Backup requested. The server starts it within a minute; this card turns green with "-- Dump completed" when it is done (usually 1–2 minutes).');
    }
}
