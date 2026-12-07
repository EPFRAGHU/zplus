<?php

namespace App\Services\Reports;

use App\Models\ActivityLog;
use App\Models\Approval;
use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\Post;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\Approvals\Approvals;
use App\Services\Payments\PaymentReports;
use App\Support\Release;
use Illuminate\Support\Facades\Gate;

/**
 * Dashboard lists (owner, 7 Dec 2026), display only, agency-scoped:
 *   tasks()   "My tasks" for the signed-in user by role (each a count + link; zero counts left out)
 *   checks()  developer data checks (red when something needs fixing, green when clean)
 *   health()  developer health tiles: version, backup, errors today, sign-ins today, activity today
 */
final class Checklist
{
    /** @return list<array{label:string,count:int,url:string,tone:string}> */
    public function tasks(User $user): array
    {
        $t = [];
        $add = function (string $label, int $count, string $url, string $tone = 'amber') use (&$t) {
            if ($count > 0) {
                $t[] = compact('label', 'count', 'url', 'tone');
            }
        };
        if (Approvals::canApprove($user)) {
            $add('approvals waiting for you', Approval::query()->where('status', 'pending')->whereIn('type', Approvals::activeTypes())
                ->where('submitted_by', '<>', $user->id)->count(), route('approvals.index'), 'red');
            if (Gate::forUser($user)->allows('billing')) {
                $add('payments waiting for your approval', PaymentReceipt::query()->where('status', 'pending')->where('entered_by', '<>', $user->id)->count(),
                    route('payments.index', ['status' => 'pending']), 'red');
            }
        } else {
            $add('items returned to you', Approval::openReturnsFor($user)->count(), route('approvals.index'), 'red');
        }
        $add('attendance sheets being entered', AttendanceSheet::query()->where('status', 'draft')->count(), route('attendance.index'));
        $add('attendance sheets waiting for the owner', AttendanceSheet::query()->where('status', 'submitted')->count(), route('attendance.index'), 'blue');
        $add('approved attendance without a sub-bill', AttendanceSheet::query()->where('status', 'locked')->doesntHave('invoice')->count(), route('invoices.index', ['month' => '']));
        if (Gate::forUser($user)->allows('billing')) {
            $add('sub-bills to submit', Invoice::query()->whereIn('status', ['draft', 'approved'])->count(), route('invoices.index', ['month' => '', 'status' => 'draft']));
            $add('tax invoices to submit', TaxInvoice::query()->where('status', 'draft')->count(), route('tax-invoices.index', ['month' => '', 'status' => 'draft']));
            $add('submitted sub-bills not in a tax invoice', Invoice::query()->where('status', 'submitted')->whereNull('tax_invoice_id')->count(), route('tax-invoices.index', ['month' => '']));
            $toEnter = app(PaymentReports::class)->outstanding(null)['rows']->reject(fn ($r) => $r['fully_entered'])->count();
            $add('payments to enter', $toEnter, route('payments.index', ['tab' => 'outstanding']), 'blue');
            $add('payments returned to you to correct', PaymentReceipt::query()->where('status', 'returned')->where('entered_by', $user->id)->count(),
                route('payments.index', ['status' => 'returned']), 'red');
        }

        return $t;
    }

    /** @return list<array{label:string,count:int,url:string,hint:string}> */
    public function checks(): array
    {
        $staff = Employee::query()->whereIn('status', ['active', 'notice'])->get(['id', 'account_last4', 'ifsc', 'bank_name', 'pay_by_neft']);
        $posts = Post::query()->withCount('activeEmployees')->get();

        return [
            ['label' => 'Staff without bank details', 'count' => $staff->reject(fn ($e) => $e->bankComplete())->count(),
                'url' => route('employees.index', ['bank' => 'problem']), 'hint' => 'Active staff whose account / IFSC is missing'],
            ['label' => 'Over-filled posts', 'count' => $posts->filter(fn ($p) => $p->active_employees_count > $p->capacity())->count(),
                'url' => route('posts.index', ['tab' => 'over']), 'hint' => 'More active staff than sanctioned (often duplicates)'],
            ['label' => 'Months locked without a bill', 'count' => AttendanceSheet::query()->where('status', 'locked')->doesntHave('invoice')->count(),
                'url' => route('invoices.index', ['month' => '']), 'hint' => 'Approved attendance with no sub-bill'],
            ['label' => 'Bills without a tax invoice', 'count' => Invoice::query()->whereIn('status', ['submitted', 'paid'])->whereNull('tax_invoice_id')->count(),
                'url' => route('tax-invoices.index', ['month' => '']), 'hint' => 'Submitted / paid sub-bills not in any tax invoice'],
            ['label' => 'Payments waiting over 3 days', 'count' => PaymentReceipt::query()->where('status', 'pending')->where('created_at', '<', now()->subDays(3))->count(),
                'url' => route('payments.index', ['status' => 'pending']), 'hint' => 'Entered but not approved for more than 3 days'],
        ];
    }

    public function health(): array
    {
        $release = Release::current();
        $today = now('Asia/Kolkata')->startOfDay()->utc();

        return [
            'version' => Release::version(), 'released' => $release['date'] ?? null,
            'errors' => $this->errorsToday(),
            'signedIn' => User::query()->where('last_login_at', '>=', $today)->count(),
            'activity' => ActivityLog::query()->where('created_at', '>=', $today)->whereNotIn('action', ['viewed'])->count(),
            'timeline' => ActivityLog::query()->where('created_at', '>=', $today)->whereNotIn('action', ['viewed', 'downloaded'])
                ->latest('created_at')->latest('id')->limit(10)->get(['action', 'section', 'subject_label', 'user_name', 'created_at']),
        ];
    }

    /** ERROR lines with today's date in the last 2 MB of the Laravel log (null when there is no log file). */
    private function errorsToday(): ?int
    {
        $file = collect(glob(storage_path('logs/laravel*.log')) ?: [])->sortByDesc(fn ($f) => filemtime($f))->first();
        if (! $file || ! is_readable($file)) {
            return null;
        }
        $size = filesize($file);
        $h = fopen($file, 'r');
        fseek($h, max(0, $size - 2 * 1024 * 1024));
        $text = (string) stream_get_contents($h);
        fclose($h);

        return preg_match_all('/^\['.preg_quote(now()->format('Y-m-d'), '/').'[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/m', $text);
    }
}
