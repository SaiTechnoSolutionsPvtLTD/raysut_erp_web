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

    /** @var array<int, string> */
    protected array $sectionRanges = [];

    /** @var array<int, string> */
    protected array $subtotalRanges = [];

    /** @var array<int, string> */
    protected array $grandTotalRanges = [];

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
        $liabFirst = (bool) config('finance.balance_sheet_liabilities_first', true);
        $leftBanner = $liabFirst ? 'LIABILITIES & EQUITY' : 'ASSETS';
        $rightBanner = $liabFirst ? 'ASSETS' : 'LIABILITIES & EQUITY';

        yield ["Balance Sheet — Statement of Financial Position ({$leftBanner} | {$rightBanner})"];
        yield ["As of: {$this->report['as_of']} | FY Start: {$this->report['fy_start']} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Section / Group',
            'Account Code',
            'Account Name',
            "Balance ({$this->baseCode})",
            '',
            'Section / Group',
            'Account Code',
            'Account Name',
            "Balance ({$this->baseCode})",
        ];

        $buildSectionRows = function (string $title, $groups): array {
            $lines = [['type' => 'section', 'cells' => [$title, '', '', '']]];

            foreach ($groups as $g) {
                foreach ($g['accounts'] as $acct) {
                    $lines[] = [
                        'type' => 'data',
                        'cells' => [
                            (string) $g['group_name'],
                            (string) $acct['account_code'],
                            (string) $acct['account_name'],
                            round((float) $acct['balance'], 3),
                        ],
                    ];
                }

                $lines[] = [
                    'type' => 'subtotal',
                    'cells' => [
                        'Subtotal — ' . $g['group_name'],
                        '',
                        '',
                        round((float) $g['subtotal'], 3),
                    ],
                ];
            }

            return $lines;
        };

        $t = $this->report['totals'];

        $liabEqLines = array_merge(
            $buildSectionRows('LIABILITIES', $this->report['liability_groups']),
            [['type' => 'subtotal', 'cells' => ['Total Liabilities', '', '', round((float) $t['liabilities'], 3)]]],
            [['type' => 'blank', 'cells' => ['', '', '', '']]],
            $buildSectionRows('EQUITY', $this->report['equity_groups']),
            [[
                'type' => 'data',
                'cells' => [
                    'Current Year Profit / (Loss)',
                    'CY-PNL',
                    "{$this->report['fy_start']} to {$this->report['as_of']}",
                    round((float) $t['current_year_profit'], 3),
                ],
            ]],
            [['type' => 'subtotal', 'cells' => ['Total Equity (incl. CY P&L)', '', '', round((float) $t['equity_total'], 3)]]]
        );

        $assetLines = $buildSectionRows('ASSETS', $this->report['asset_groups']);

        $leftSide = $liabFirst
            ? ['lines' => $liabEqLines, 'total' => ['TOTAL LIABILITIES & EQUITY', '', '', round((float) $t['liabilities_and_equity'], 3)]]
            : ['lines' => $assetLines, 'total' => ['TOTAL ASSETS', '', '', round((float) $t['assets'], 3)]];

        $rightSide = $liabFirst
            ? ['lines' => $assetLines, 'total' => ['TOTAL ASSETS', '', '', round((float) $t['assets'], 3)]]
            : ['lines' => $liabEqLines, 'total' => ['TOTAL LIABILITIES & EQUITY', '', '', round((float) $t['liabilities_and_equity'], 3)]];

        $maxLines = max(count($leftSide['lines']), count($rightSide['lines']));
        $row = 4;

        $trackStyle = function (?string $type, string $range): void {
            if ($type === 'section') {
                $this->sectionRanges[] = $range;
            } elseif ($type === 'subtotal') {
                $this->subtotalRanges[] = $range;
            }
        };

        for ($i = 0; $i < $maxLines; $i++) {
            $l = $leftSide['lines'][$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $r = $rightSide['lines'][$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $row++;

            $trackStyle($l['type'], "A{$row}:D{$row}");
            $trackStyle($r['type'], "F{$row}:I{$row}");

            yield array_merge($l['cells'], [''], $r['cells']);
        }

        // Aligned grand total row across both sides
        $row++;
        $this->grandTotalRanges[] = "A{$row}:D{$row}";
        $this->grandTotalRanges[] = "F{$row}:I{$row}";
        yield array_merge($leftSide['total'], [''], $rightSide['total']);

        // Reconciliation status row
        $row++;
        $this->subtotalRanges[] = "A{$row}:D{$row}";
        yield [
            'Difference (Assets - L&E)',
            '',
            $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED',
            round((float) $t['difference'], 3),
            '',
            '',
            '',
            '',
            '',
        ];

        $this->lastRow = $row;
    }

    public function columnFormats(): array
    {
        return [
            'D' => self::NUM_FORMAT_OMR,
            'I' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:I1');
                $sheet->mergeCells('A2:I2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $headerStyle = [
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ];
                $sheet->getStyle('A4:D4')->applyFromArray($headerStyle);
                $sheet->getStyle('F4:I4')->applyFromArray($headerStyle);
                $sheet->getStyle('D4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle('I4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getColumnDimension('E')->setAutoSize(false)->setWidth(3);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $end = max(5, $this->lastRow);
                $sheet->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle("G5:G{$end}")->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle("D5:D{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("D5:D{$end}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);
                $sheet->getStyle("I5:I{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("I5:I{$end}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                foreach ($this->sectionRanges as $range) {
                    $sheet->getStyle($range)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFE2E8F0'],
                        ],
                    ]);
                }

                foreach ($this->subtotalRanges as $range) {
                    $sheet->getStyle($range)->applyFromArray([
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

                foreach ($this->grandTotalRanges as $range) {
                    $sheet->getStyle($range)->applyFromArray([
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
