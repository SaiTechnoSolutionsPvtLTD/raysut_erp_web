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

class ArAgeingExport implements FromArray, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /**
     * @param array{
     *   as_of: string,
     *   rows: array<int, array{customer_id: int, customer_code: string, customer_name: string, current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int}>,
     *   totals: array{current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int}
     * } $report
     */
    public function __construct(
        protected array $report,
        protected string $filtersSummary = 'Customer: All Customers | Branch: All Accessible Branches',
        protected bool $hasCustomerFilter = false
    ) {}

    public function title(): string
    {
        return 'AR Ageing';
    }

    public function array(): array
    {
        $rows = [
            ['AR Ageing Report'],
            ['As of Date: ' . ($this->report['as_of'] ?? now()->toDateString())],
            ['Filters: ' . $this->filtersSummary . ' | All amounts in OMR'],
            [''],
            [
                'Customer Code',
                'Customer Name',
                'Invoices',
                'Current (OMR)',
                '1-30 Days (OMR)',
                '31-60 Days (OMR)',
                '60+ Days (OMR)',
                'Total (OMR)',
            ],
        ];

        foreach ($this->report['rows'] as $row) {
            $rows[] = [
                (string) $row['customer_code'],
                (string) $row['customer_name'],
                (int) $row['invoice_count'],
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
            (int) $totals['invoice_count'],
            round((float) $totals['current'], 3),
            round((float) $totals['days_1_30'], 3),
            round((float) $totals['days_31_60'], 3),
            round((float) $totals['days_60_plus'], 3),
            round((float) $totals['total'], 3),
        ];

        $channel = strtoupper((string) ($this->report['channel'] ?? 'ALL'));
        if ($channel === 'ALL' && ! $this->hasCustomerFilter && ! empty($this->report['channels'])) {
            $rows[] = [''];
            $rows[] = ['Channel Split Breakdown'];

            foreach (['WHOLESALE', 'RETAIL'] as $secKey) {
                $sec = $this->report['channels'][$secKey] ?? null;
                if (! $sec) {
                    continue;
                }
                $rows[] = [$sec['label'] . ' Receivables'];
                foreach ($sec['rows'] as $row) {
                    $rows[] = [
                        (string) $row['customer_code'],
                        (string) $row['customer_name'],
                        (int) $row['invoice_count'],
                        round((float) $row['current'], 3),
                        round((float) $row['days_1_30'], 3),
                        round((float) $row['days_31_60'], 3),
                        round((float) $row['days_60_plus'], 3),
                        round((float) $row['total'], 3),
                    ];
                }
                $st = $sec['totals'];
                $rows[] = [
                    $sec['label'] . ' Subtotal',
                    '',
                    (int) $st['invoice_count'],
                    round((float) $st['current'], 3),
                    round((float) $st['days_1_30'], 3),
                    round((float) $st['days_31_60'], 3),
                    round((float) $st['days_60_plus'], 3),
                    round((float) $st['total'], 3),
                ];
            }

            $rows[] = [
                'Grand Total',
                '',
                (int) $totals['invoice_count'],
                round((float) $totals['current'], 3),
                round((float) $totals['days_1_30'], 3),
                round((float) $totals['days_31_60'], 3),
                round((float) $totals['days_60_plus'], 3),
                round((float) $totals['total'], 3),
            ];
        }

        return $rows;
    }

    public function columnFormats(): array
    {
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
                $lastRowIdx = count($this->array());

                // Header block styling (Rows 1-3)
                $sheet->mergeCells('A1:H1');
                $sheet->mergeCells('A2:H2');
                $sheet->mergeCells('A3:H3');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2:A3')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                // Column header styling (Row 5)
                $sheet->getStyle('A5:H5')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('C5:H5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(5)->setRowHeight(22);

                // Freeze header block and table column headers (Rows 1-5)
                $sheet->freezePane('A6');

                // Number alignment & formats across data + totals + split summary rows
                if ($lastRowIdx >= 6) {
                    $sheet->getStyle("C6:H{$lastRowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("D6:H{$lastRowIdx}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);
                }

                // Totals row styling
                $sheet->getStyle("A{$totalRowIdx}:H{$totalRowIdx}")->applyFromArray([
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
