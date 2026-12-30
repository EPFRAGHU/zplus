<?php

namespace App\Http\Middleware;

use App\Models\Client;
use App\Models\GemContract;
use App\Support\Agency\AgencyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The last client chosen in any filter is remembered (owner, 21 Dec 2026: "I select once and it is kept
 * in every module"). Choosing one on any list page remembers it for the working company; "All" forgets it; a list page
 * opened without its own choice gets the remembered one. Kept in the session per company, nothing is saved elsewhere.
 */
class RememberClientFilter
{
    /** List / report pages with Client and Work order filters. */
    public const ROUTES = ['dashboard', 'attendance.index', 'bank-letters.index', 'clients.index', 'contracts.index', 'employees.index', 'invoices.index',
        'month-check.index', 'month-tracker.index', 'payments.index', 'post-summary.show', 'posts.index', 'staff.index', 'staff.payments',
        'statutory.show', 'tax-invoices.index', 'wage-register.show', 'incharges.index', 'replacements.index'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->isPortal() || ! $request->isMethod('GET') || ! in_array($request->route()?->getName(), self::ROUTES, true)) {
            return $next($request);
        }
        $key = 'remember.filters.'.(AgencyContext::id() ?? 'all');
        $mem = (array) session($key, []);

        // Only the client is carried to other pages. A work order chosen on one page stays on that page (owner,
        // 22 Dec 2026: after a payment the work order stayed chosen on Sub-bills / Tax invoices and hid the others);
        // it still remembers its client.
        unset($mem['contract']);

        // 1. What this page was asked for becomes the remembered choice ("All" = empty = forget).
        if ($request->query->has('client')) {
            $c = $request->integer('client');
            if ($c) {
                $mem['client'] = $c;
            } else {
                unset($mem['client']);
            }
        } elseif ($request->integer('contract') && ($contract = GemContract::query()->find($request->integer('contract')))) {
            $mem['client'] = (int) $contract->client_id;   // a work order belongs to one client
        }

        // 2. Not chosen on this page: the remembered client (only while it still exists in this company).
        if (! $request->query->has('client') && isset($mem['client'])) {
            Client::query()->whereKey($mem['client'])->exists() ? $request->query->set('client', (string) $mem['client']) : $mem = [];
        }
        session([$key => $mem]);

        return $next($request);
    }
}
