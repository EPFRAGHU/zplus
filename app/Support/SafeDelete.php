<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\AttendanceEntry;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\GeneratedDocument;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\ProjectIncharge;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Support\Agency\AgencyContext;

/**
 * Super Admin deletes (owner, 17 Nov 2026): a record may be deleted only when nothing depends on it, so real bills,
 * attendance and GST records can never disappear by accident. Each method returns why it cannot be deleted, or null.
 */
final class SafeDelete
{
    public static function agency(Agency $a): ?string
    {
        return AgencyContext::unscoped(fn () => self::first([
            [Client::query()->where('agency_id', $a->id)->count(), 'client'],
            [GemContract::query()->where('agency_id', $a->id)->count(), 'work order'],
            [Employee::query()->where('agency_id', $a->id)->count(), 'employee'],
            [ProjectIncharge::query()->where('agency_id', $a->id)->count(), 'Project In-charge'],
            [Invoice::query()->where('agency_id', $a->id)->count(), 'sub-bill'],
            [TaxInvoice::query()->where('agency_id', $a->id)->count(), 'tax invoice'],
            [User::query()->where('agency_id', $a->id)->count(), 'login'],
        ]));
    }

    public static function client(Client $c): ?string
    {
        return AgencyContext::unscoped(fn () => self::first([
            [GemContract::query()->where('client_id', $c->id)->count(), 'work order'],
            [Employee::query()->where('client_id', $c->id)->count(), 'employee'],
            [TaxInvoice::query()->where('client_id', $c->id)->count(), 'tax invoice'],
        ]));
    }

    public static function contract(GemContract $k): ?string
    {
        return AgencyContext::unscoped(fn () => self::first([
            [$k->projects()->count(), 'project'],
            [Invoice::query()->where('gem_contract_id', $k->id)->count(), 'sub-bill'],
            [TaxInvoice::query()->where('gem_contract_id', $k->id)->count(), 'tax invoice'],
        ]));
    }

    public static function incharge(ProjectIncharge $i): ?string
    {
        $n = $i->projects()->count();

        return $n ? "It is the In-charge of {$n} ".\Illuminate\Support\Str::plural('project', $n).'. Untick them under "Edit / allot projects" first.' : null;
    }

    /** Employees with attendance, bills or letters are kept (set them Inactive); only ones entered by mistake can go. */
    public static function employee(Employee $e): ?string
    {
        if (AttendanceEntry::query()->where('employee_id', $e->id)->exists() || InvoiceLine::query()->where('employee_id', $e->id)->exists()) {
            return 'This employee has attendance or bills, so the record is kept for the history. Set the status to Inactive instead.';
        }
        // A letter alone no longer keeps the record (owner, 8 Dec 2026: migration duplicates with only an appointment
        // letter must be deletable). The letter entries go with the employee; their numbers are kept in the Activity log.

        return null;
    }

    /**
     * Links that clear what blocks a delete (owner, 20 Dec 2026: "solutions as hyperlink so the delete is done at once").
     * Shown under the refusal as "To delete it: …". Paid / locked data is never opened up by these links.
     *
     * @return array<string, string> label => URL
     */
    public static function fixes(object $record): array
    {
        $links = match (true) {
            $record instanceof Employee => [
                'See where '.$record->name.' is used' => route('employees.show', $record).'#usage',
                'Set Inactive instead' => route('employees.edit', $record),
                'Same name entries' => route('employees.index', ['use' => 'duplicate', 'q' => $record->name]),
            ],
            $record instanceof Client => [
                'Work orders of this client' => route('contracts.index', ['client' => $record->id]),
                'Employees of this client' => route('employees.index', ['client' => $record->id]),
            ] + (\Illuminate\Support\Facades\Gate::allows('merge-clients') ? ['Merge into another client' => route('clients.merge')] : []),
            $record instanceof GemContract => ['Open the work order (projects, sub-bills)' => route('contracts.show', $record)],
            $record instanceof ProjectIncharge => ['Untick the projects' => route('incharges.edit', $record)],
            $record instanceof \App\Models\Project => [
                'Open the work order' => route('contracts.show', $record->gem_contract_id),
                'Attendance of this project' => route('attendance.index', ['project' => $record->id]),
                'Employees on this project' => route('employees.index', ['project' => $record->id]),
            ],
            $record instanceof \App\Models\Post => ['Employees on this post' => route('employees.index', ['project' => $record->project_id])],
            $record instanceof Invoice => self::billFixes($record),
            $record instanceof TaxInvoice => array_merge(...array_map(fn ($b) => self::billFixes($b, false), $record->subBills()->get()->all())) ?: [],
            default => [],
        };

        return array_filter($links);
    }

    /** @return array<string, string> */
    private static function billFixes(Invoice $bill, bool $withTax = true): array
    {
        $links = [];
        $receipts = \App\Models\PaymentReceiptLine::query()->withoutGlobalScopes()->where('invoice_id', $bill->id)->pluck('payment_receipt_id')->unique();
        foreach ($receipts as $id) {
            $links['Payment entry #'.$id.' (pull back / delete)'] = route('payments.show', $id);
        }
        if ($withTax && $bill->tax_invoice_id) {
            $links['Open its tax invoice'] = route('tax-invoices.show', $bill->tax_invoice_id);
        }

        return $links;
    }

    /** @param array<int, array{0: int, 1: string}> $checks */
    private static function first(array $checks): ?string
    {
        foreach ($checks as [$count, $what]) {
            if ($count > 0) {
                return "It still has {$count} ".\Illuminate\Support\Str::plural($what, $count).'. Delete or move '.($count === 1 ? 'it' : 'them').' first.';
            }
        }

        return null;
    }
}
