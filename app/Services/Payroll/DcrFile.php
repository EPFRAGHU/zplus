<?php

namespace App\Services\Payroll;

use App\Models\Agency;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;

/**
 * DCR file (direct credit to SBI accounts) for the bank's bulk salary upload (owner, 4 Dec 2026), in the layout of the
 * owner's SWACHHA sheet "DCR": sn, corp acct no, product code, benf name, benf acct no, Amount, remarks; a total under
 * Amount. Only the SBI accounts of the bank letter (the NEFT accounts are in the NEFT file), same net pay in whole rupees.
 */
final class DcrFile
{
    public const HEAD = ['sn', 'corp acct no', 'product code', 'benf name', 'benf acct no', 'Amount', 'remarks'];

    /** Column widths of the owner's sheet. */
    private const WIDTHS = ['A' => 4, 'B' => 12, 'C' => 12.57, 'D' => 25, 'E' => 20.14, 'F' => 14.57, 'G' => 14.14];

    /** @return list<array<string, mixed>> SBI staff of a built bank letter (BankLetter::build), in Emp ID order. */
    public function rows(array $letter): array
    {
        $remarks = 'SAL '.strtoupper($letter['month']->format('M Y'));
        $rows = [];
        foreach ($letter['sbi']->sortBy(fn ($l) => $l['employee']->emp_code, SORT_NATURAL)->values() as $i => $l) {
            $e = $l['employee'];
            $rows[] = [
                'sn' => $i + 1,
                'corp_acct' => preg_replace('/\s+/', '', (string) $letter['agency']->bank_account_no),
                'product' => 'DCR',
                'name' => trim(preg_replace('/\s+/', ' ', (string) ($e->account_holder ?: $e->name))),
                'account' => preg_replace('/\s+/', '', (string) $e->account_number),
                'amount' => $l['net'] % 100 === 0 ? intdiv($l['net'], 100) : $l['net'] / 100,   // whole rupees, or to the paisa under a Z Plus pay rule
                'remarks' => $remarks,
            ];
        }

        return $rows;
    }

    /** The upload sheet as an .xlsx file (temporary path). Text cells are written as text, never as formulas. */
    public function xlsx(array $rows): string
    {
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle('DCR');
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        foreach (self::WIDTHS as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        foreach (self::HEAD as $c => $h) {
            $ws->setCellValueExplicit([$c + 1, 1], $h, DataType::TYPE_STRING);
        }
        $ws->getStyle('A1:G1')->getFont()->setBold(true);
        $ws->getStyle('E1:F1')->getFont()->setName('Times New Roman');
        $ws->getStyle('E1')->getNumberFormat()->setFormatCode('@');

        $r = 2;
        foreach ($rows as $row) {
            $ws->setCellValue([1, $r], $row['sn']);
            $ws->setCellValueExplicit([2, $r], $row['corp_acct'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit([3, $r], $row['product'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit([4, $r], $row['name'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit([5, $r], $row['account'], DataType::TYPE_STRING);   // exact, leading zeros kept
            $ws->setCellValue([6, $r], $row['amount']);
            $ws->setCellValueExplicit([7, $r], $row['remarks'], DataType::TYPE_STRING);
            $r++;
        }
        $last = $r - 1;
        if ($rows) {
            $ws->getStyle("A2:A{$last}")->getNumberFormat()->setFormatCode('0');
            $ws->getStyle("D2:E{$last}")->getFont()->setSize(10);
            $ws->getStyle("E2:E{$last}")->getNumberFormat()->setFormatCode('0');
        }
        // Total under Amount, as in the owner's sheet (a number, not a formula).
        $ws->setCellValue([6, $r], self::total($rows));
        $ws->getStyle("F{$r}")->getFont()->setBold(true);
        $ws->getStyle('A1:G'.max(1, $last))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $file = tempnam(sys_get_temp_dir(), 'dcr');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);

        return $file;
    }

    public function fileName(Agency $agency, CarbonImmutable $month): string
    {
        return 'dcr-file-'.$agency->numberPrefix().'-'.$month->format('Y-m').'.xlsx';
    }

    /** Total of the amounts: whole rupees stay a whole number, paise (Z Plus pay rules) to 2 decimals. */
    private static function total(array $rows): int|float
    {
        $paise = array_sum(array_map(fn ($a) => (int) round($a * 100), array_column($rows, 'amount')));

        return $paise % 100 === 0 ? intdiv($paise, 100) : $paise / 100;
    }
}
