<?php

namespace App\Exports\Finance;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ApAgeingExport implements FromArray, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /**
     * @param array{
     *   as_of_date: string,
     *   rows: \Illuminate\Support\Collection<int, array{supplier_id: int, supplier_code: string, supplier_name: string, current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, bill_count: int}>|array<int, array<string, mixed>>,
     *   totals: array{current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, bill_count: int}
     * } $report
     */
    public function __construct(
        protected array $report,
        protected string $filtersSummary = 'Supplier: All Suppliers | Branch: All Accessible Branches',
        protected bool $isDetail = false
    ) {}

    public function title(): string
    {
        return $this->isDetail ? 'AP Ageing Detail' : 'AP Ageing';
    }

    public function array(): array
    {
        if ($this->isDetail) {
            $rows = [
                ['AP Ageing Detail Report'],
                ['As of Date: ' . ($this->report['as_of_date'] ?? now()->toDateString())],
                ['Filters: ' . $this->filtersSummary . ' | All amounts in OMR'],
                [''],
                [
                    'Bill No',
                    'Vendor Ref',
                    'Supplier Code',
                    'Supplier Name',
                    'Bill Date',
                    'Due Date',
                    'Days Overdue',
                    'Current (OMR)',
                    '1-30 Days (OMR)',
                    '31-60 Days (OMR)',
                    '60+ Days (OMR)',
                    'Balance (OMR)',
                ],
            ];

            foreach ($this->report['rows'] as $row) {
                $rows[] = [
                    (string) $row['bill_no'],
                    (string) ($row['supplier_bill_ref'] ?? ''),
                    (string) $row['supplier_code'],
                    (string) $row['supplier_name'],
                    (string) ($row['bill_date'] ?? ''),
                    (string) ($row['due_date'] ?? ''),
                    (int) ($row['days_overdue'] ?? 0),
                    round((float) $row['current'], 3),
                    round((float) $row['days_1_30'], 3),
                    round((float) $row['days_31_60'], 3),
                    round((float) $row['days_60_plus'], 3),
                    round((float) $row['balance'], 3),
                ];
            }

            $totals = $this->report['totals'];
            $rows[] = [
                'Totals',
                '',
                '',
                (int) $totals['bill_count'] . ' bills',
                '',
                '',
                '',
                round((float) $totals['current'], 3),
                round((float) $totals['days_1_30'], 3),
                round((float) $totals['days_31_60'], 3),
                round((float) $totals['days_60_plus'], 3),
                round((float) $totals['total'], 3),
            ];

            return $rows;
        }

        $rows = [
            ['AP Ageing Report'],
            ['As of Date: ' . ($this->report['as_of_date'] ?? now()->toDateString())],
            ['Filters: ' . $this->filtersSummary . ' | All amounts in OMR'],
            [''],
            [
                'Supplier Code',
                'Supplier Name',
                'Bills',
                'Current (OMR)',
                '1-30 Days (OMR)',
                '31-60 Days (OMR)',
                '60+ Days (OMR)',
                'Total (OMR)',
            ],
        ];

        foreach ($this->report['rows'] as $row) {
            $rows[] = [
                (string) $row['supplier_code'],
                (string) $row['supplier_name'],
                (int) $row['bill_count'],
                round((float) $row['current'], 3),
                round((float) $row['days_1_30'], 3),
                round((float) $row['days_31_60'], 3),
                round((float) $row['days_60_plus'], 3),
                round((float) $row['total'], 3),
            ];
        }

        $totals = $this->report['totals'];
        $rows[] = [
            'Totals',
            '',
            (int) $totals['bill_count'],
            round((float) $totals['current'], 3),
            round((float) $totals['days_1_30'], 3),
            round((float) $totals['days_31_60'], 3),
            round((float) $totals['days_60_plus'], 3),
            round((float) $totals['total'], 3),
        ];

        return $rows;
    }

    public function columnFormats(): array
    {
        if ($this->isDetail) {
            return [
                'G' => '#,##0',
                'H' => self::NUM_FORMAT_OMR,
                'I' => self::NUM_FORMAT_OMR,
                'J' => self::NUM_FORMAT_OMR,
                'K' => self::NUM_FORMAT_OMR,
                'L' => self::NUM_FORMAT_OMR,
            ];
        }

        return [
            'C' => '#,##0',
            'D' => self::NUM_FORMAT_OMR,
            'E' => self::NUM_FORMAT_OMR,
            'F' => self::NUM_FORMAT_OMR,
            'G' => self::NUM_FORMAT_OMR,
            'H' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $totalRowIdx = 6 + count($this->report['rows']);
                $lastCol = $this->isDetail ? 'L' : 'H';

                // Header block styling (Rows 1-3)
                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->mergeCells("A3:{$lastCol}3");
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2:A3')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                // Column header styling (Row 5)
                $sheet->getStyle("A5:{$lastCol}5")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $numAlignStart = $this->isDetail ? 'G' : 'C';
                $fmtStart = $this->isDetail ? 'H' : 'D';
                $sheet->getStyle("{$numAlignStart}5:{$lastCol}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(5)->setRowHeight(22);

                // Freeze header block and table column headers (Rows 1-5)
                $sheet->freezePane('A6');

                // Number alignment & formats across data + totals rows
                if ($totalRowIdx >= 6) {
                    $sheet->getStyle("{$numAlignStart}6:{$lastCol}{$totalRowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("{$fmtStart}6:{$lastCol}{$totalRowIdx}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);
                }

                // Totals row styling
                $sheet->getStyle("A{$totalRowIdx}:{$lastCol}{$totalRowIdx}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF1F5F9'],
                    ],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF94A3B8']],
                        'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['argb' => 'FF64748B']],
                    ],
                ]);
            },
        ];
    }
}
