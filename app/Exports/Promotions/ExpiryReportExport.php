<?php

namespace App\Exports\Promotions;

use Carbon\Carbon;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ExpiryReportExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_QTY = '#,##0';
    public const NUM_FORMAT_OMR = '#,##0.000';

    protected int $totalRowIdx = 0;

    public function __construct(
        protected Collection $rows,
        protected string $filtersSummary,
        protected string $generatedAt
    ) {}

    public function title(): string
    {
        return 'Near-Expiry Report';
    }

    public function generator(): Generator
    {
        yield ['Near-Expiry Alerts & Expiry Management Report'];
        yield ["Generated: {$this->generatedAt} | {$this->filtersSummary} | All amounts in OMR"];
        yield [''];
        yield [
            'Batch Number',
            'Product SKU',
            'Product Name',
            'Category',
            'Brand',
            'Branch',
            'Warehouse',
            'On Hand Quantity',
            'Cost Per Unit (OMR)',
            'Value at Risk (OMR)',
            'Expiry Date',
            'Days Left',
            'Status',
            'Action Planned',
            'Action Note',
        ];

        $currentRow = 4;
        $totalQty = 0.0;
        $totalValue = 0.0;

        foreach ($this->rows as $row) {
            $currentRow++;
            $qty = (float) ($row->quantity_on_hand ?? 0);
            $cost = (float) ($row->cost_per_unit ?? 0);
            $value = (float) ($row->value ?? 0);
            $totalQty += $qty;
            $totalValue += $value;

            yield [
                (string) $row->batch_number,
                (string) ($row->product?->sku_code ?? ''),
                (string) ($row->product?->product_name ?? ''),
                (string) ($row->category?->category_name ?? ''),
                (string) ($row->brand?->brand_name ?? ''),
                (string) ($row->branch?->branch_name ?? ''),
                (string) ($row->warehouse?->warehouse_name ?? ''),
                round($qty, 0),
                round($cost, 3),
                round($value, 3),
                $row->expiry_date ? Carbon::parse($row->expiry_date)->format('Y-m-d') : 'N/A',
                $row->days_left !== null ? (int) $row->days_left : 'N/A',
                (string) ($row->status ?? ''),
                (string) ($row->action ?? 'None'),
                (string) ($row->action_note ?? ''),
            ];
        }

        $currentRow++;
        $this->totalRowIdx = $currentRow;
        $count = $this->rows->count();

        yield [
            'Total (' . $count . ' ' . ($count === 1 ? 'batch' : 'batches') . ')',
            '',
            '',
            '',
            '',
            '',
            '',
            round($totalQty, 0),
            '',
            round($totalValue, 3),
            '',
            '',
            '',
            '',
            '',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'H' => self::NUM_FORMAT_QTY,
            'I' => self::NUM_FORMAT_OMR,
            'J' => self::NUM_FORMAT_OMR,
            'L' => self::NUM_FORMAT_QTY,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:O1');
                $sheet->mergeCells('A2:O2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:O4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('H4:J4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle('L4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $endRow = max(5, $this->totalRowIdx);
                $sheet->getStyle("H5:J{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("L5:L{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("H5:H{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_QTY);
                $sheet->getStyle("I5:J{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                if ($this->totalRowIdx >= 5) {
                    $sheet->getStyle("A{$this->totalRowIdx}:O{$this->totalRowIdx}")->applyFromArray([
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
}
