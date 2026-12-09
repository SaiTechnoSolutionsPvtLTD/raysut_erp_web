<?php

namespace App\Exports\Finance;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class SupplierLedgerExport implements FromArray, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    public const NUM_FORMAT_RATE = '0.000000';

    /**
     * @param  'balance-summary'|'bills'|'statement'  $mode
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        protected string $mode,
        protected array $payload,
        protected string $filtersSummary = 'Branch: All Accessible Branches'
    ) {}

    public function title(): string
    {
        return match ($this->mode) {
            'balance-summary' => 'Supplier Balance Summary',
            'bills' => 'Outstanding Bills',
            default => 'Supplier Statement',
        };
    }

    public function array(): array
    {
        return match ($this->mode) {
            'balance-summary' => $this->buildBalanceSummaryRows(),
            'bills' => $this->buildBillsRows(),
            default => $this->buildStatementRows(),
        };
    }

    public function columnFormats(): array
    {
        return match ($this->mode) {
            'balance-summary' => [
                'D' => '#,##0',
                'E' => self::NUM_FORMAT_OMR,
                'F' => self::NUM_FORMAT_OMR,
                'G' => self::NUM_FORMAT_OMR,
                'H' => self::NUM_FORMAT_OMR,
            ],
            'bills' => [
                'E' => '#,##0',
                'G' => self::NUM_FORMAT_OMR,
                'H' => self::NUM_FORMAT_RATE,
                'I' => self::NUM_FORMAT_OMR,
                'J' => self::NUM_FORMAT_OMR,
                'K' => self::NUM_FORMAT_OMR,
            ],
            default => [
                'G' => self::NUM_FORMAT_OMR,
                'H' => self::NUM_FORMAT_OMR,
                'I' => self::NUM_FORMAT_OMR,
            ],
        };
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $rows = $this->array();
                $totalRowIdx = count($rows);
                $lastColIndex = match ($this->mode) {
                    'balance-summary' => 8,
                    'bills' => 12,
                    default => 9,
                };
                $lastCol = Coordinate::stringFromColumnIndex($lastColIndex);

                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->mergeCells("A3:{$lastCol}3");
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2:A3')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle("A5:{$lastCol}5")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(5)->setRowHeight(22);
                $sheet->freezePane('A6');

                $rightStartCol = match ($this->mode) {
                    'balance-summary' => 'D',
                    'bills' => 'E',
                    default => 'G',
                };
                $rightEndCol = match ($this->mode) {
                    'balance-summary' => 'H',
                    'bills' => 'K',
                    default => 'I',
                };

                if ($totalRowIdx >= 5) {
                    $sheet->getStyle("{$rightStartCol}5:{$rightEndCol}{$totalRowIdx}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }

                if ($totalRowIdx >= 6) {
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
                }
            },
        ];
    }

    protected function buildBalanceSummaryRows(): array
    {
        $summary = $this->payload['summary'];
        $rows = [
            ['Supplier Balance Summary (AP)'],
            ['As of Date: ' . ($summary['as_of_date'] ?? now()->toDateString())],
            ['Filters: ' . $this->filtersSummary . ' | All base amounts in OMR'],
            [''],
            [
                'Supplier Code',
                'Supplier Name',
                'Currency',
                'Bills',
                'Total Billed (OMR)',
                'Total Paid (OMR)',
                'Overdue (OMR)',
                'Balance (OMR)',
            ],
        ];

        foreach ($summary['rows'] as $row) {
            $rows[] = [
                (string) $row['supplier_code'],
                (string) $row['supplier_name'],
                (string) $row['currency_code'],
                (int) $row['bill_count'],
                round((float) $row['billed'], 3),
                round((float) $row['paid'], 3),
                round((float) $row['overdue'], 3),
                round((float) $row['balance'], 3),
            ];
        }

        $t = $summary['totals'];
        $rows[] = [
            'Totals',
            '',
            '',
            (int) $t['bill_count'],
            round((float) $t['billed'], 3),
            round((float) $t['paid'], 3),
            round((float) $t['overdue'], 3),
            round((float) $t['balance'], 3),
        ];

        return $rows;
    }

    protected function buildBillsRows(): array
    {
        $supplier = $this->payload['supplier'];
        $bills = $this->payload['bills'];
        $totals = $this->payload['totals'];
        $asOfDate = $this->payload['asOfDate'] ?? now()->toDateString();

        $rows = [
            ['Outstanding Supplier Bills — ' . $supplier->supplier_name],
            ['Supplier: ' . $supplier->supplier_code . ' — ' . $supplier->supplier_name . ' | As of Date: ' . $asOfDate],
            ['Filters: ' . $this->filtersSummary . ' | Base amounts in OMR'],
            [''],
            [
                'Bill No',
                'Vendor Ref',
                'Bill Date',
                'Due Date',
                'Days Overdue',
                'Currency',
                'Foreign Balance',
                'Exchange Rate',
                'Total (OMR)',
                'Paid (OMR)',
                'Balance (OMR)',
                'Status',
            ],
        ];

        foreach ($bills as $b) {
            $rows[] = [
                (string) $b['bill_no'],
                (string) ($b['supplier_bill_ref'] ?: ''),
                (string) $b['bill_date'],
                (string) $b['due_date'],
                (int) $b['days_overdue'],
                (string) $b['currency_code'],
                round((float) $b['foreign_balance'], 3),
                round((float) $b['exchange_rate'], 6),
                round((float) $b['base_amount'], 3),
                round((float) $b['paid_amount'], 3),
                round((float) $b['balance'], 3),
                str_replace('_', ' ', (string) $b['status']),
            ];
        }

        $rows[] = [
            'Totals',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            round((float) $totals['base_amount'], 3),
            round((float) $totals['paid_amount'], 3),
            round((float) $totals['balance'], 3),
            '',
        ];

        return $rows;
    }

    protected function buildStatementRows(): array
    {
        $supplier = $this->payload['supplier'];
        $statement = $this->payload['statement'];
        $asOfDate = $this->payload['asOfDate'] ?? now()->toDateString();

        $rows = [
            ['Supplier Account Statement — ' . $supplier->supplier_name],
            ['Supplier: ' . $supplier->supplier_code . ' — ' . $supplier->supplier_name . ' | As of Date: ' . $asOfDate],
            ['Filters: ' . $this->filtersSummary . ' | Base amounts in OMR'],
            [''],
            [
                'Date',
                'Type',
                'Reference',
                'Description',
                'Branch',
                'Foreign Amount',
                'Debit (OMR)',
                'Credit (OMR)',
                'Running Balance (OMR)',
            ],
        ];

        foreach ($statement['rows'] as $r) {
            $foreignLabel = (string) $r['currency_code'] . ' ' . number_format((float) $r['foreign_amount'], 3, '.', '');
            $rows[] = [
                (string) $r['date'],
                (string) $r['type'],
                (string) $r['reference'],
                (string) $r['description'],
                (string) $r['branch_name'],
                $foreignLabel,
                round((float) $r['debit'], 3),
                round((float) $r['credit'], 3),
                round((float) $r['running_balance'], 3),
            ];
        }

        $rows[] = [
            'Statement Totals',
            '',
            '',
            '',
            '',
            '',
            round((float) $statement['total_debit'], 3),
            round((float) $statement['total_credit'], 3),
            round((float) $statement['closing_balance'], 3),
        ];

        return $rows;
    }
}
