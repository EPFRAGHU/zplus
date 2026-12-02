<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\InvoiceGenerator;
use App\Support\Activity\Activity;
use App\Support\Statutory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * One-off after the EPF wage ceiling change (owner, 2 Dec 2026: Rs 25,000 from 17.09.2026): works out again every
 * unpaid sub-bill from September 2026 that was made with another ceiling, and its unpaid tax invoice. Bill and tax
 * invoice numbers are kept. Paid bills, and bills in a paid tax invoice, never change. Without --apply it only shows
 * what would change (nothing is saved). Take a database backup before --apply.
 */
class ApplyEpfCeiling extends Command
{
    protected $signature = 'bills:apply-epf-ceiling {--from=2026-09 : first month (YYYY-MM)} {--apply : save the changes (otherwise a preview only)}';

    protected $description = 'Recalculate unpaid sub-bills and tax invoices with the new EPF wage ceiling (preview unless --apply)';

    public function handle(InvoiceGenerator $generator): int
    {
        $from = $this->option('from').'-01';
        $apply = (bool) $this->option('apply');
        $user = User::query()->where('is_developer', true)->first() ?? User::query()->orderBy('id')->first();
        if (! $user) {
            $this->error('No user to record the change against.');

            return self::FAILURE;
        }

        $bills = Invoice::query()->withoutGlobalScopes()->with('taxInvoice', 'sheet')->where('month', '>=', $from)->orderBy('month')->orderBy('id')->get();
        $rows = [];
        $changed = 0;
        foreach ($bills as $bill) {
            $new = (string) Statutory::epfCeiling($bill->month);
            $old = (string) Statutory::storedCeiling($bill->epf_ceiling);
            $what = null;
            if ($bill->status === 'paid' || $bill->taxInvoice?->status === 'paid') {
                $what = 'kept: paid';
            } elseif ($old === $new) {
                $what = 'already up to date';
            }
            if ($what) {
                $rows[] = [$bill->invoice_no, $bill->month->format('M Y'), $bill->status, $this->rs($bill->rounded_total), '', $what];

                continue;
            }

            DB::beginTransaction();
            try {
                [$before, $after] = $generator->recalculate($bill, $user, keepNumbers: true);
                $tax = $bill->fresh('taxInvoice')->taxInvoice;
                $rows[] = [$bill->invoice_no, $bill->month->format('M Y'), $bill->status, $this->rs($before), $this->rs($after),
                    ($apply ? 'recalculated' : 'would change').($tax ? " (tax invoice {$tax->number} too)" : '')];
                if ($apply) {
                    Activity::log('updated', $bill, [], 'EPF wage ceiling '.Statutory::ceilingLabel(Statutory::epfCeiling($bill->month), $bill->month)
                        ." applied (was ₹".number_format((float) $old).'): ₹'.$before.' → ₹'.$after, section: 'Sub-bills', label: $bill->invoice_no);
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
        if ($apply) {
            $this->info("{$changed} sub-bill(s) recalculated with the new EPF ceiling. Bills approved by the owner need approval again.");
        } else {
            $this->warn('Preview only: nothing was saved. Take a database backup, then run again with --apply.');
        }

        return self::SUCCESS;
    }

    private function rs(mixed $v): string
    {
        return '₹'.number_format((float) $v, 2);
    }
}
