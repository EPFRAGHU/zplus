<?php

namespace App\Services\Billing;

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TaxInvoiceController;
use App\Models\Invoice;
use App\Models\TaxInvoice;
use App\Support\AgencyDetails;
use App\Support\AmountInWords;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tax invoice as an Excel file (owner, 9 Dec 2026), for both agencies: the regular tax invoice (SWACHHA / Z Plus ICMR,
 * sub-bills combined) and the direct bill of a Z Plus work order (the bill is the tax invoice). Same rows and figures
 * as the PDF, laid out in columns A–G: Sl · HSN · Description · Manpower · Days · Rate · Amount. Amounts are numbers
 * (2 decimals) so the sheet can be added to or checked, but every figure is the bill's own exact figure, not a formula.
 */
class InvoiceExcel
{
    private const LAST = 'G';

    /** Indian grouping, as on the bills: 1,46,561.43 */
    private const INR = '[>=10000000]##\\,##\\,##\\,##0.00;[>=100000]##\\,##\\,##0.00;##,##0.00';

    public static function taxInvoice(TaxInvoice $tax): Spreadsheet
    {
        $d = TaxInvoiceController::pdfData($tax);
        $t = $d['t'];
        $p = $d['p'];
        $k = $tax->contract ?? $tax->subBills->first()?->contract;
        $first = $tax->subBills->first();
        $pc = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');

        $posts = array_map(fn ($r) => [
            'designation' => mb_strtoupper($r['designation']),
            'qty' => ($r['persons'] ?? $r['manpower']) > $r['manpower'] ? "{$r['manpower']} ({$r['persons']} persons, replacement)" : $r['manpower'],
            'days' => $r['days'], 'rate' => $r['perDay'], 'amount' => $r['amount'],
        ], $p['rows']);

        $rows = [['Total wages', $t->wages, true]];
        if ($p['epfSplit']) {
            $rows[] = ['EPF @ 12%', $p['epfSplit']['epf']];
            $rows[] = ['EDLI @ 0.5%', $p['epfSplit']['edli']];
            $rows[] = ['PF Administrative Charges @ 0.5%', $p['epfSplit']['admin']];
        } else {
            $rows[] = ['EPF @ '.$pc($k?->epf_percent).'%', $t->epf];
        }
        $rows[] = ['ESI @ '.$pc($k?->esic_percent).'%', $t->esic];
        $rows[] = ['Sub Total', $t->subtotal, true];
        $rows[] = ['Add: Service Charge @ '.$pc($first?->service_charge_percent).'% on '
            .($tax->subBills->every(fn ($b) => $b->service_charge_on_wages) ? 'wages' : 'sub total')
            .($first?->service_charge_includes_gst ? ' (Excluding GST)' : ''), $t->serviceCharge];
        $rows[] = ['Total', $t->taxable, true];
        $gst = $pc($first?->gst_percent);
        if ((float) $t->igst > 0) {
            $rows[] = ["GST @ {$gst}% (IGST)", $t->igst];
        } else {
            $half = $pc(number_format((float) $first?->gst_percent / 2, 2, '.', ''));
            $rows[] = ["CGST @ {$half}%", $t->cgst];
            $rows[] = ["SGST @ {$half}%", $t->sgst];
        }

        return self::write([
            'agency' => $d['agency'], 'client' => $d['client'], 'number' => $tax->number, 'ref' => null,
            'date' => $tax->invoice_date, 'month' => $tax->month, 'period' => null, 'contract' => $k,
            'sac' => $k?->sac_code ?: '998514', 'posts' => $posts, 'postsTotal' => ['qty' => $p['manpower'], 'days' => $p['days']],
            'rows' => $rows, 'total' => $t->total, 'rounded' => $t->roundedTotal,
            'words' => AmountInWords::rupees($t->roundedTotal), 'sheet' => 'Tax invoice',
        ]);
    }

    public static function directBill(Invoice $invoice): Spreadsheet
    {
        $d = InvoiceController::pdfData($invoice);
        $from = $invoice->period_from ?? $invoice->month->startOfMonth();
        $to = $invoice->period_to ?? $invoice->month->endOfMonth();
        $whole = $from->toDateString() === $invoice->month->startOfMonth()->toDateString() && $to->toDateString() === $invoice->month->endOfMonth()->toDateString();
        $posts = array_map(fn ($p) => ['designation' => $p['designation'], 'qty' => $p['qty'], 'days' => $p['days'],
            'rate' => $p['rate'].($p['daily'] ? ' /day' : ' /month'), 'amount' => $p['amount']], $invoice->bill_rows['posts'] ?? []);
        $rows = array_map(fn ($r) => [$r['label'].($r['basis'] ? " ({$r['basis']})" : ''), $r['amount'], $r['kind'] === 'sum'], $invoice->bill_rows['rows'] ?? []);
        if ($posts !== []) {
            array_unshift($rows, ['Total wages', number_format(collect($posts)->sum(fn ($p) => (float) $p['amount']), 2, '.', ''), true]);
        }

        return self::write([
            'agency' => $d['agency'], 'client' => $d['client'], 'number' => $invoice->invoice_no, 'ref' => $invoice->ref_no,
            'date' => $invoice->invoice_date, 'month' => $invoice->month, 'period' => $whole ? null : [$from, $to], 'contract' => $d['contract'],
            'sac' => $d['contract']->sac_code ?: '998514', 'posts' => $posts,
            'postsTotal' => ['qty' => collect($posts)->sum('qty'), 'days' => rtrim(rtrim(number_format(collect($posts)->sum(fn ($p) => (float) $p['days']), 2, '.', ''), '0'), '.')],
            'rows' => $rows, 'total' => (string) $invoice->total, 'rounded' => (string) $invoice->rounded_total,
            'words' => $invoice->amountInWords(), 'sheet' => 'Bill',
        ]);
    }

    public static function fileName(string $number, string $prefix): string
    {
        return $prefix.'-'.preg_replace('/[^A-Za-z0-9\-_.()]+/', '-', $number).'.xlsx';
    }

    private static function write(array $b): Spreadsheet
    {
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet();
        $ws->setTitle($b['sheet']);
        $agency = $b['agency'];
        $client = $b['client'];
        $k = $b['contract'];
        $L = self::LAST;
        $r = 1;

        $line = function (string $text, bool $bold = false, bool $centre = true, int $size = 10) use ($ws, &$r, $L) {
            $ws->mergeCells("A{$r}:{$L}{$r}");
            $ws->setCellValueExplicit("A{$r}", $text, DataType::TYPE_STRING);
            $ws->getStyle("A{$r}")->getFont()->setBold($bold)->setSize($size);
            $ws->getStyle("A{$r}")->getAlignment()->setHorizontal($centre ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            $r++;
        };

        // Heading: agency, address, registrations
        $line(mb_strtoupper($agency->name), true, true, 14);
        $line(AgencyDetails::address($agency));
        $regs = collect([$agency->gstin ? 'GSTIN: '.$agency->gstin : null, $agency->pan ? 'PAN: '.$agency->pan : null,
            ($e = AgencyDetails::epf($agency)) ? 'EPF: '.$e : null, ($e = AgencyDetails::esic($agency)) ? 'ESIC: '.$e : null])->filter()->implode('  ·  ');
        if ($regs !== '') {
            $line($regs);
        }
        if ($phone = $agency->phones ?: $agency->phone) {
            $line('Mob: '.$phone.(($m = $agency->letterhead_emails ?: $agency->email) ? '  ·  Email: '.$m : ''));
        }
        $line('TAX INVOICE', true, true, 13);
        $top = $r;

        $pair = function (string $left, string $right = '') use ($ws, &$r) {
            $ws->mergeCells("A{$r}:D{$r}");
            $ws->mergeCells("E{$r}:G{$r}");
            $ws->setCellValueExplicit("A{$r}", $left, DataType::TYPE_STRING);
            $ws->setCellValueExplicit("E{$r}", $right, DataType::TYPE_STRING);
            $ws->getStyle("A{$r}:G{$r}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $r++;
        };
        $pair('Invoice No: '.$b['number'], 'Date: '.$b['date']->format('d.m.Y'));
        if ($b['ref']) {
            $pair('Ref No: '.$b['ref']);
        }
        $pair((($k?->contract_type === 'offline') ? 'Work order no: ' : 'GeM contract no: ').($k?->contract_no ?? '').($k?->contract_date ? ', dated '.$k->contract_date->format('d.m.Y') : ''),
            $b['period'] ? 'Bill for the period: '.$b['period'][0]->format('d.m.Y').' to '.$b['period'][1]->format('d.m.Y') : 'Month: '.strtoupper($b['month']->format('M-Y')));
        $pair("FROM\n".mb_strtoupper($agency->name)."\n".trim((string) $agency->address).($agency->gstin ? "\nGSTIN: ".$agency->gstin : ''),
            "TO\n".($client->addressee ?: 'The Administrative Officer')."\n".trim((string) ($client->billing_address ?: $client->name)).($client->gstin ? "\nGSTIN: ".$client->gstin : ''));
        // Row tall enough for the longer of FROM / TO, long address lines wrapping at about 50 / 40 characters.
        $tall = fn (string $text, int $width) => collect(explode("\n", $text))->sum(fn ($l) => max(1, (int) ceil(mb_strlen($l) / $width)));
        $ws->getRowDimension($r - 1)->setRowHeight(14 * max($tall($ws->getCell('A'.($r - 1))->getValue(), 50), $tall($ws->getCell('E'.($r - 1))->getValue(), 40)) + 4);
        $ws->getStyle('A'.($r - 1).':G'.($r - 1))->getFont()->setBold(true);
        $line('Category of Service: Manpower Service (SAC '.$b['sac'].')', true);
        $ws->getStyle("A{$top}:{$L}".($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Particulars
        $head = $r;
        foreach (['Sl No', 'HSN / SAC', 'Description', 'No of Manpower', 'Working Days', 'Rate (Rs.)', 'Amount (Rs.)'] as $i => $h) {
            $ws->setCellValue([$i + 1, $r], $h);
        }
        $ws->getStyle("A{$r}:{$L}{$r}")->getFont()->setBold(true);
        $ws->getStyle("A{$r}:{$L}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $ws->getStyle("A{$r}:{$L}{$r}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
        $r++;
        $money = function (string $cell, $v) use ($ws) {
            $ws->setCellValueExplicit($cell, (float) str_replace(',', '', (string) $v), DataType::TYPE_NUMERIC);
            $ws->getStyle($cell)->getNumberFormat()->setFormatCode(self::INR);
        };
        foreach ($b['posts'] as $i => $p) {
            $ws->setCellValue("A{$r}", $i + 1);
            $ws->setCellValueExplicit("B{$r}", $i === 0 ? (string) $b['sac'] : '', DataType::TYPE_STRING);
            $ws->setCellValueExplicit("C{$r}", (string) $p['designation'], DataType::TYPE_STRING);
            is_numeric($p['qty']) ? $ws->setCellValue("D{$r}", (int) $p['qty']) : $ws->setCellValueExplicit("D{$r}", (string) $p['qty'], DataType::TYPE_STRING);
            $ws->setCellValue("E{$r}", (float) $p['days']);
            is_numeric(str_replace(',', '', (string) $p['rate'])) ? $money("F{$r}", $p['rate']) : $ws->setCellValueExplicit("F{$r}", (string) $p['rate'], DataType::TYPE_STRING);
            $money("G{$r}", $p['amount']);
            $r++;
        }
        $ws->setCellValue("D{$r}", $b['postsTotal']['qty']);
        $ws->setCellValue("E{$r}", (float) $b['postsTotal']['days']);
        $ws->getStyle("D{$r}:E{$r}")->getFont()->setBold(true);
        $postsTotalRow = $r;
        foreach ($b['rows'] as $i => $row) {
            if ($i > 0 || $row[0] !== 'Total wages') {
                $r++;
            }
            if ($r !== $postsTotalRow) {
                $ws->mergeCells("B{$r}:F{$r}");
            } else {
                $ws->mergeCells("B{$r}:C{$r}");
            }
            $ws->setCellValueExplicit("B{$r}", (string) $row[0], DataType::TYPE_STRING);
            $money("G{$r}", $row[1]);
            if ($row[2] ?? false) {
                $ws->getStyle("A{$r}:{$L}{$r}")->getFont()->setBold(true);
            }
        }
        $r++;
        $ws->mergeCells("B{$r}:F{$r}");
        $ws->setCellValue("B{$r}", 'GRAND TOTAL');
        $money("G{$r}", $b['total']);
        $ws->getStyle("A{$r}:{$L}{$r}")->getFont()->setBold(true);
        $r++;
        $ws->mergeCells("B{$r}:F{$r}");
        $diff = round((float) $b['rounded'] - (float) $b['total'], 2);
        $ws->setCellValue("B{$r}", 'Rounding off ('.($diff >= 0 ? '+' : '').number_format($diff, 2).')');
        $money("G{$r}", $b['rounded']);
        $ws->getStyle("A{$r}:{$L}{$r}")->getFont()->setBold(true);
        $r++;
        $ws->mergeCells("A{$r}:{$L}{$r}");
        $ws->setCellValueExplicit("A{$r}", 'In Words: '.$b['words'], DataType::TYPE_STRING);
        $ws->getStyle("A{$r}")->getFont()->setBold(true);
        $ws->getStyle("A{$head}:{$L}{$r}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle("A".($head + 1).":E{$r}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $ws->getStyle("A".($head + 1).":B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle("D".($head + 1).":E{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle("C".($head + 1).":C{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $ws->getStyle("B".($postsTotalRow).":B".($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $ws->getStyle("F".($head + 1).":G{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $r += 2;

        // Bank details and signature
        $line('Bank details: '.mb_strtoupper($agency->name).'  ·  A/C No: '.($agency->bank_account_no ?: '____________').'  ·  IFSC: '.($agency->bank_ifsc ?: '________')
            .($agency->bank_name ? '  ·  '.$agency->bank_name.($agency->bank_branch ? ' ('.$agency->bank_branch.')' : '') : ''), false, false);
        $r += 2;
        $ws->mergeCells("E{$r}:G{$r}");
        $ws->setCellValueExplicit("E{$r}", 'For '.mb_strtoupper($agency->name), DataType::TYPE_STRING);
        $ws->getStyle("E{$r}")->getFont()->setBold(true);
        $r += 3;
        $ws->mergeCells("E{$r}:G{$r}");
        $ws->setCellValue("E{$r}", 'Authorized Signatory');
        $ws->getStyle("E".($r - 3).":G{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        foreach (['A' => 7, 'B' => 11, 'C' => 34, 'D' => 14, 'E' => 12, 'F' => 15, 'G' => 18] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        $ws->getPageSetup()->setFitToWidth(1)->setFitToHeight(0)->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $ws->getDefaultRowDimension()->setRowHeight(-1);
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        return $book;
    }
}
