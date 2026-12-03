<?php

namespace App\Exports\Finance;

use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class BalanceSheetExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /** @var array<int, int> */
    protected array $sectionRows = [];

    /** @var array<int, int> */
    protected array $subtotalRows = [];

    /** @var array<int, int> */
    protected array $grandTotalRows = [];

    protected int $lastRow = 4;

    public function __construct(
        protected array $report,
        protected string $branchLabel = 'All Accessible Branches',
        protected string $baseCode = 'OMR',
    ) {}

    public function title(): string
    {
        return 'Balance Sheet';
    }

    public function generator(): Generator
    {
        yield ['Balance Sheet — Statement of Financial Position'];
        yield ["As of: {$this->report['as_of']} | FY Start: {$this->report['fy_start']} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield ['Section / Group', 'Account Code', 'Account Name', "Balance ({$this->baseCode})"];

        $row = 4;

        $emitSection = function (string $title, $groups) use (&$row) {
            $row++;
            $this->sectionRows[] = $row;
            yield [$title, '', '', ''];

            foreach ($groups as $g) {
                foreach ($g['accounts'] as $acct) {
                    $row++;
                    yield [
                        (string) $g['group_name'],
                        (string) $acct['account_code'],
                        (string) $acct['account_name'],
                        round((float) $acct['balance'], 3),
                    ];
                }

                $row++;
                $this->subtotalRows[] = $row;
                yield [
                    'Subtotal — ' . $g['group_name'],
                    '',
                    '',
                    round((float) $g['subtotal'], 3),
                ];
            }
        };

        $t = $this->report['totals'];

        yield from $emitSection('ASSETS', $this->report['asset_groups']);
        $row++;
        $this->grandTotalRows[] = $row;
        yield ['TOTAL ASSETS', '', '', round((float) $t['assets'], 3)];

        $row++;
        yield [''];

        yield from $emitSection('LIABILITIES', $this->report['liability_groups']);
        $row++;
        $this->subtotalRows[] = $row;
        yield ['Total Liabilities', '', '', round((float) $t['liabilities'], 3)];

        $row++;
        yield [''];

        yield from $emitSection('EQUITY', $this->report['equity_groups']);
        $row++;
        yield [
            'Current Year Profit / (Loss)',
            'CY-PNL',
            "{$this->report['fy_start']} to {$this->report['as_of']}",
            round((float) $t['current_year_profit'], 3),
        ];

        $row++;
        $this->subtotalRows[] = $row;
        yield ['Total Equity (incl. CY P&L)', '', '', round((float) $t['equity_total'], 3)];

        $row++;
        yield [''];

        $row++;
        $this->grandTotalRows[] = $row;
        yield ['TOTAL LIABILITIES & EQUITY', '', '', round((float) $t['liabilities_and_equity'], 3)];

        $row++;
        $this->subtotalRows[] = $row;
        yield [
            'Difference (Assets - L&E)',
            '',
            $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED',
            round((float) $t['difference'], 3),
        ];

        $this->lastRow = $row;
    }

    public function columnFormats(): array
    {
        return [
            'D' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:D1');
                $sheet->mergeCells('A2:D2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:D4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('D4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $end = max(5, $this->lastRow);
                $sheet->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle("D5:D{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("D5:D{$end}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                foreach ($this->sectionRows as $r) {
                    $sheet->getStyle("A{$r}:D{$r}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFE2E8F0'],
                        ],
                    ]);
                }

                foreach ($this->subtotalRows as $r) {
                    $sheet->getStyle("A{$r}:D{$r}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFF8FAFC'],
                        ],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']],
                        ],
                    ]);
                }

                foreach ($this->grandTotalRows as $r) {
                    $sheet->getStyle("A{$r}:D{$r}")->applyFromArray([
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
