<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Admin: everything. Accounts: masters, billing. Supervisor (Operator): attendance and read-only views.
        // PI: only the PI portal (routes/web.php, role:pi), never these.
        Gate::define('manage-masters', fn (User $u) => $u->hasRole('admin', 'accounts'));
        Gate::define('billing', fn (User $u) => $u->hasRole('admin', 'accounts'));
        // Z Plus pay rules per work order and recoveries from salary: the owner (Super Admins) only; extra hours: billing staff (9 Dec 2026)
        Gate::define('pay-rules', fn (User $u) => $u->isSuperAdmin());
        // Accounts may change pay rules too; held for a Super Admin's approval (owner, 21 Dec 2026).
        Gate::define('pay-rules-edit', fn (User $u) => $u->isSuperAdmin() || $u->hasRole('accounts'));
        Gate::define('wage-recovery', fn (User $u) => $u->isSuperAdmin());
        Gate::define('approve-invoice', fn (User $u) => $u->hasRole('admin', 'accounts'));
        // Makers (Accounts) may also unlock an approved month and reset a month, with remarks (owner, 7 Dec 2026; never paid).
        Gate::define('unlock-attendance', fn (User $u) => $u->hasRole('admin', 'accounts'));
        Gate::define('reset-month', fn (User $u) => $u->hasRole('admin', 'accounts'));
        Gate::define('remove-papers', fn (User $u) => $u->hasRole('admin'));   // monthly papers uploaded by mistake (unchanged)
        // Maker changes (owner, 7 Dec 2026): Accounts and Super Admins undo a submit, delete any sub-bill / tax invoice not paid
        // and delete a payment not yet approved, each with remarks and in the Activity log.
        Gate::define('maker-change', fn (User $u) => $u->hasRole('accounts') || $u->isSuperAdmin());
        // Only the Super Admin (the owner) may delete a project, and only an empty one (no attendance, bills or staff). Owner, 17 Nov 2026.
        // Unused records (work orders, projects, posts, clients, PIs, employees): Super Admins and the Accounts makers (owner, 22 Nov 2026).
        Gate::define('delete-masters', fn (User $u) => $u->isSuperAdmin() || $u->hasRole('accounts'));
        Gate::define('delete-project', fn (User $u) => Gate::forUser($u)->allows('delete-masters'));
        // Super Admin deletes of unused records and of bills (except paid); the buttons show only with "Show delete options" on.
        Gate::define('edit-bill-number', fn (User $u) => $u->hasRole('accounts') || $u->isSuperAdmin());   // owner, 1 Dec 2026
        Gate::define('delete-records', fn (User $u) => $u->isSuperAdmin());
        Gate::define('move-projects', fn (User $u) => $u->isSuperAdmin());   // project to another work order (owner, 23 Nov 2026)
        Gate::define('show-delete', fn (User $u) => Gate::forUser($u)->allows('delete-masters') && \App\Support\DeleteMode::on());
        // Agencies stay with the Super Admins; unpaid bills and tax invoices: makers too (owner, 7 Dec 2026).
        Gate::define('show-delete-bills', fn (User $u) => $u->isSuperAdmin() && \App\Support\DeleteMode::on());
        Gate::define('show-delete-unpaid', fn (User $u) => Gate::forUser($u)->allows('maker-change') && \App\Support\DeleteMode::on());
        // Developer only (owner, 19 Nov 2026): Data Upload, GeM import, Users, Activity log. Super Admins approve and delete.
        Gate::define('import', fn (User $u) => $u->isDeveloper());   // Data Upload (each agency's own data)
        Gate::define('gem-import', fn (User $u) => $u->isDeveloper() && $u->worksForBothAgencies() && \App\Support\Agency\AgencyContext::id() === null);   // GeM workbook covers both agencies
        Gate::define('add-agency', fn (User $u) => $u->hasRole('admin', 'accounts') && $u->worksForBothAgencies() && \App\Support\Agency\AgencyContext::id() === null);
        Gate::define('view-bank-details', fn (User $u) => $u->hasRole('admin', 'accounts'));
        Gate::define('manage-users', fn (User $u) => $u->isDeveloper());
        // Client viewer logins (read-only, one client): Super Admins and the Accounts makers, for their own agency's clients (owner, 30 Dec 2026).
        Gate::define('manage-client-logins', fn (User $u) => $u->isSuperAdmin() || $u->hasRole('accounts'));
        Gate::define('merge-clients', fn (User $u) => $u->isDeveloper());   // one-off data clean-up (owner, 21 Nov 2026)
        Gate::define('view-activity', fn (User $u) => $u->isDeveloper());
    }
}
