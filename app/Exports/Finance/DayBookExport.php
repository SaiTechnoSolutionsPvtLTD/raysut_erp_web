<?php

namespace App\Exports\Finance;

use App\Services\CashBankDayBookService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class DayBookExport implements FromArray, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /** @var array<int, int> */
    protected array $subtotalRowIndices = [];

    protected int $grandTotalRowIdx = 0;

    public function __construct(
        protected array $report,
        protected string $filtersSummary = 'All Categories | All Sources | Posted Only'
    ) {}

    public function title(): string
    {
        return 'Day Book';
    }

    public function array(): array
    {
        $rows = [
            ['Day Book Report'],
            ["Period: {$this->report['date_from']} to {$this->report['date_to']} | {$this->filtersSummary} | All amounts in OMR"],
            [''],
            [
                'Date',
                'Voucher No',
                'Type',
                'Status',
                'Narration',
                'Total Debit (OMR)',
                'Total Credit (OMR)',
            ],
        ];

        $this->subtotalRowIndices = [];
        $currentRow = 4;

        foreach ($this->report['days'] as $day) {
            foreach ($day['entries'] as $entry) {
                $currentRow++;
                $rows[] = [
                    (string) ($entry['date'] ?? ''),
                    (string) $entry['voucher_no'],
                    (string) $entry['type_label'],
                    (string) $entry['status'],
                    (string) $entry['narration'],
                    round((float) $entry['total_debit'], 3),
                    round((float) $entry['total_credit'], 3),
                ];
            }

            $currentRow++;
            $this->subtotalRowIndices[] = $currentRow;
            $rows[] = [
                "Day Subtotal ({$day['date']})",
                '',
                '',
                "{$day['count']} " . ($day['count'] === 1 ? 'voucher' : 'vouchers'),
                '',
                round((float) $day['subtotal_debit'], 3),
                round((float) $day['subtotal_credit'], 3),
            ];
        }

        $currentRow++;
        $this->grandTotalRowIdx = $currentRow;
        $g = $this->report['grand'];
        $rows[] = [
            'Grand Total',
            '',
            '',
            "{$g['count']} " . ($g['count'] === 1 ? 'voucher' : 'vouchers'),
            '',
            round((float) $g['total_debit'], 3),
            round((float) $g['total_credit'], 3),
        ];

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'F' => self::NUM_FORMAT_OMR,
            'G' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:G1');
                $sheet->mergeCells('A2:G2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:G4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('F4:G4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $endRow = max(5, $this->grandTotalRowIdx);
                $sheet->getStyle("F5:G{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("F5:G{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                foreach ($this->subtotalRowIndices as $subIdx) {
                    $sheet->getStyle("A{$subIdx}:G{$subIdx}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFF8FAFC'],
                        ],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']],
                            'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']],
                        ],
                    ]);
                }

                if ($this->grandTotalRowIdx >= 5) {
                    $sheet->getStyle("A{$this->grandTotalRowIdx}:G{$this->grandTotalRowIdx}")->applyFromArray([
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
