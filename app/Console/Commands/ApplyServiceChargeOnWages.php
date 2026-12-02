<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\InvoiceGenerator;
use App\Support\Activity\Activity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * One-off after the service charge rule change (owner, 2 Dec 2026: service charge on wages only, not on EPF / ESIC,
 * for every sub-bill: draft, approved, submitted). Works out again every unpaid sub-bill still on the old rule, and its
 * unpaid tax invoice, keeping their numbers. Paid bills, and bills in a paid tax invoice, never change. Without --apply
 * it only shows what would change. Take a database backup before --apply.
 */
class ApplyServiceChargeOnWages extends Command
{
    protected $signature = 'bills:apply-service-charge-on-wages {--apply : save the changes (otherwise a preview only)}';

    protected $description = 'Recalculate unpaid sub-bills and tax invoices with service charge on wages only (preview unless --apply)';

    public function handle(InvoiceGenerator $generator): int
    {
        $apply = (bool) $this->option('apply');
        $user = User::query()->where('is_developer', true)->first() ?? User::query()->orderBy('id')->first();
        if (! $user) {
            $this->error('No user to record the change against.');

            return self::FAILURE;
        }

        $rows = [];
        $changed = 0;
        foreach (Invoice::query()->withoutGlobalScopes()->with('taxInvoice', 'sheet')->orderBy('month')->orderBy('id')->get() as $bill) {
            $what = match (true) {
                $bill->status === 'paid' || $bill->taxInvoice?->status === 'paid' => 'kept: paid',
                (bool) $bill->service_charge_on_wages => 'already on wages',
                default => null,
            };
            if ($what) {
                $rows[] = [$bill->invoice_no, $bill->month->format('M Y'), $bill->status, $this->rs($bill->rounded_total), '', $what];

                continue;
            }
            DB::beginTransaction();
            try {
                [$before, $after] = $generator->recalculate($bill, $user, keepNumbers: true);
                $tax = $bill->fresh('taxInvoice')->taxInvoice;
                $same = (string) $before === (string) $after;
                $rows[] = [$bill->invoice_no, $bill->month->format('M Y'), $bill->status, $this->rs($before), $this->rs($after),
                    ($apply ? 'recalculated' : 'would change').($same ? ' (amount unchanged)' : '').($tax ? " (tax invoice {$tax->number} too)" : '')];
                if ($apply) {
                    Activity::log('updated', $bill, [], "Service charge on wages only applied: ₹{$before} → ₹{$after}", section: 'Sub-bills', label: $bill->invoice_no);
                    DB::commit();
                    $changed++;
                } else {
                    DB::rollBack();
                }
            } catch (RuntimeException $e) {
                DB::rollBack();
                $rows[] = [$bill->invoice_no, $bill->month->format('M Y'), $bill->status, $this->rs($bill->rounded_total), '', 'skipped: '.$e->getMessage()];
            }
        }

        $this->table(['Sub-bill', 'Month', 'Status', 'Bill amount now', 'New amount', 'Result'], $rows);
        $this->line($apply ? "{$changed} sub-bill(s) recalculated with service charge on wages only. Bills whose amount changed need the owner's approval again."
            : 'Preview only: nothing was saved. Take a database backup, then run again with --apply.');

        return self::SUCCESS;
    }

    private function rs(mixed $v): string
    {
        return '₹'.number_format((float) $v, 2);
    }
}
