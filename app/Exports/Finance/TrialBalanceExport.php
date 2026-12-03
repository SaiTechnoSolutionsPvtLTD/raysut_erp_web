<?php

namespace App\Exports\Finance;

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

class TrialBalanceExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /** @var array<int, int> */
    protected array $groupRowIndices = [];

    protected int $grandTotalRowIdx = 0;

    public function __construct(
        protected array $report,
        protected string $branchLabel = 'All Accessible Branches',
        protected string $baseCode = 'OMR',
    ) {}

    public function title(): string
    {
        return 'Trial Balance';
    }

    public function generator(): Generator
    {
        $levelLabel = $this->report['level'] === 'summary' ? 'Group Summary Only' : 'Detailed (All Levels)';

        yield ['Trial Balance Report'];
        yield ["Period: {$this->report['date_from']} to {$this->report['date_to']} | Level: {$levelLabel} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Account Code',
            'Account Name',
            'Type',
            'Is Group',
            "Opening Dr ({$this->baseCode})",
            "Opening Cr ({$this->baseCode})",
            "Period Dr ({$this->baseCode})",
            "Period Cr ({$this->baseCode})",
            "Closing Dr ({$this->baseCode})",
            "Closing Cr ({$this->baseCode})",
        ];

        $currentRow = 4;

        /** @var Collection<int, array> $rows */
        $rows = $this->report['rows'];
        foreach ($rows as $row) {
            $currentRow++;
            if (! empty($row['is_group'])) {
                $this->groupRowIndices[] = $currentRow;
            }

            $prefix = str_repeat('  ', (int) ($row['depth'] ?? 0));
            yield [
                (string) $row['account_code'],
                $prefix . (string) $row['account_name'],
                (string) $row['type_code'],
                ! empty($row['is_group']) ? 'YES' : 'NO',
                round((float) $row['opening_debit'], 3),
                round((float) $row['opening_credit'], 3),
                round((float) $row['period_debit'], 3),
                round((float) $row['period_credit'], 3),
                round((float) $row['closing_debit'], 3),
                round((float) $row['closing_credit'], 3),
            ];
        }

        $t = $this->report['totals'];
        $currentRow++;
        $this->grandTotalRowIdx = $currentRow;

        yield [
            'GRAND TOTALS',
            $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED (Diff: ' . number_format((float) $t['closing_diff'], 3, '.', '') . ')',
            '',
            '',
            '',
            '',
            round((float) $t['period_debit'], 3),
            round((float) $t['period_credit'], 3),
            round((float) $t['closing_debit'], 3),
            round((float) $t['closing_credit'], 3),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'E' => self::NUM_FORMAT_OMR,
            'F' => self::NUM_FORMAT_OMR,
            'G' => self::NUM_FORMAT_OMR,
            'H' => self::NUM_FORMAT_OMR,
            'I' => self::NUM_FORMAT_OMR,
            'J' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:J1');
                $sheet->mergeCells('A2:J2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:J4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('E4:J4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $endRow = max(5, $this->grandTotalRowIdx);
                $sheet->getStyle("E5:J{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("E5:J{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                foreach ($this->groupRowIndices as $grpRow) {
                    $sheet->getStyle("A{$grpRow}:J{$grpRow}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFF8FAFC'],
                        ],
                    ]);
                }

                if ($this->grandTotalRowIdx >= 5) {
                    $sheet->getStyle("A{$this->grandTotalRowIdx}:J{$this->grandTotalRowIdx}")->applyFromArray([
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
