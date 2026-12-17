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

class ProfitAndLossExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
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
        return 'Profit & Loss';
    }

    public function generator(): Generator
    {
        yield ['Profit & Loss Statement — T-Format (EXPENSES (Debit) | INCOME (Credit))'];
        yield ["Period: {$this->report['date_from']} to {$this->report['date_to']} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Section / Group',
            'Account Code',
            'Account Name',
            "Amount ({$this->baseCode})",
            '',
            'Section / Group',
            'Account Code',
            'Account Name',
            "Amount ({$this->baseCode})",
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
                            round((float) $acct['amount'], 3),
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
        $gp = round((float) $t['gross_profit'], 3);
        $net = round((float) $t['net_profit'], 3);

        // Tier 1: Direct Costs + Gross Profit c/d (LEFT) vs Sales & Operating Income + Gross Loss c/d (RIGHT)
        $leftTier1 = array_merge(
            $buildSectionRows('DIRECT COSTS (Cost of Sales)', $this->report['direct_costs']['groups']),
            [['type' => 'subtotal', 'cells' => ['Total Direct Costs', '', '', round((float) $t['direct_costs'], 3)]]],
            $gp >= 0
                ? [['type' => 'subtotal', 'cells' => ['Gross Profit c/d', '', '', $gp]]]
                : [],
            [['type' => 'subtotal', 'cells' => ['Trading Total', '', '', round((float) $t['trading_side_total'], 3)]]]
        );

        $rightTier1 = array_merge(
            $buildSectionRows('SALES & OPERATING INCOME', $this->report['income']['operating_groups']),
            [['type' => 'subtotal', 'cells' => ['Total Sales & Operating Income', '', '', round((float) $t['income'], 3)]]],
            $gp < 0
                ? [['type' => 'subtotal', 'cells' => ['Gross Loss c/d', '', '', abs($gp)]]]
                : [],
            [['type' => 'subtotal', 'cells' => ['Trading Total', '', '', round((float) $t['trading_side_total'], 3)]]]
        );

        // Tier 2: Indirect Costs + Net Profit (LEFT) vs Gross Profit b/d + Other Income + Net Loss (RIGHT)
        $leftTier2 = array_merge(
            $gp < 0
                ? [['type' => 'subtotal', 'cells' => ['Gross Loss b/d', '', '', abs($gp)]]]
                : [],
            $buildSectionRows('INDIRECT COSTS (Operating & Overheads)', $this->report['indirect_costs']['groups']),
            [['type' => 'subtotal', 'cells' => ['Total Indirect Costs', '', '', round((float) $t['indirect_costs'], 3)]]],
            $net >= 0
                ? [['type' => 'subtotal', 'cells' => ['Net Profit', '', '', $net]]]
                : [],
            [['type' => 'subtotal', 'cells' => ['Profit & Loss Total', '', '', round((float) $t['pnl_side_total'], 3)]]]
        );

        $rightTier2 = array_merge(
            $gp >= 0
                ? [['type' => 'subtotal', 'cells' => ['Gross Profit b/d', '', '', $gp]]]
                : [],
            $buildSectionRows('OTHER INCOME / GAINS', $this->report['income']['other_groups']),
            [['type' => 'subtotal', 'cells' => ['Total Other Income', '', '', round((float) $t['other'], 3)]]],
            $net < 0
                ? [['type' => 'subtotal', 'cells' => ['Net Loss', '', '', abs($net)]]]
                : [],
            [['type' => 'subtotal', 'cells' => ['Profit & Loss Total', '', '', round((float) $t['pnl_side_total'], 3)]]]
        );

        $row = 4;
        $trackStyle = function (?string $type, string $range): void {
            if ($type === 'section') {
                $this->sectionRanges[] = $range;
            } elseif ($type === 'subtotal') {
                $this->subtotalRanges[] = $range;
            }
        };

        $tier1Max = max(count($leftTier1), count($rightTier1));
        for ($i = 0; $i < $tier1Max; $i++) {
            $l = $leftTier1[$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $r = $rightTier1[$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $row++;
            $trackStyle($l['type'], "A{$row}:D{$row}");
            $trackStyle($r['type'], "F{$row}:I{$row}");
            yield array_merge($l['cells'], [''], $r['cells']);
        }

        $row++;
        yield ['', '', '', '', '', '', '', '', ''];

        $tier2Max = max(count($leftTier2), count($rightTier2));
        for ($i = 0; $i < $tier2Max; $i++) {
            $l = $leftTier2[$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $r = $rightTier2[$i] ?? ['type' => 'blank', 'cells' => ['', '', '', '']];
            $row++;
            $trackStyle($l['type'], "A{$row}:D{$row}");
            $trackStyle($r['type'], "F{$row}:I{$row}");
            yield array_merge($l['cells'], [''], $r['cells']);
        }

        // Aligned balancing grand total row
        $row++;
        $this->grandTotalRanges[] = "A{$row}:D{$row}";
        $this->grandTotalRanges[] = "F{$row}:I{$row}";
        yield [
            $net >= 0 ? 'TOTAL EXPENSES + NET PROFIT' : 'TOTAL EXPENSES',
            '',
            '',
            round((float) $t['t_left_total'], 3),
            '',
            $net < 0 ? 'TOTAL INCOME + NET LOSS' : 'TOTAL INCOME',
            '',
            '',
            round((float) $t['t_right_total'], 3),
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
