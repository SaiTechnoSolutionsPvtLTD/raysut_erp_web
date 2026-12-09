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

class VatReturnExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /** @var array<int, int> */
    protected array $sectionRows = [];

    /** @var array<int, int> */
    protected array $subtotalRows = [];

    /** @var array<int, int> */
    protected array $grandTotalRows = [];

    protected int $lastRow = 5;

    public function __construct(
        protected array $report,
        protected string $branchLabel = 'All Accessible Branches',
        protected string $baseCode = 'OMR',
    ) {}

    public function title(): string
    {
        return 'VAT Return';
    }

    public function generator(): Generator
    {
        $t = $this->report['totals'];
        $rec = $this->report['reconciliation'];

        yield ['VAT Return Report — Output & Input VAT Summary'];
        yield ["Period: {$this->report['date_from']} to {$this->report['date_to']} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Tax Rate / Component',
            'Code',
            'Rate %',
            'Documents',
            "Taxable Value ({$this->baseCode})",
            "VAT Amount ({$this->baseCode})",
        ];

        $row = 4;

        // Section 1: Sales (Output VAT)
        $row++;
        $this->sectionRows[] = $row;
        yield ['1. SALES (OUTPUT VAT)', '', '', '', '', ''];

        foreach ($this->report['sales_rows'] ?? [] as $s) {
            $row++;
            yield [
                (string) $s['tax_name'],
                (string) $s['tax_code'],
                number_format((float) $s['rate_percent'], 2, '.', ''),
                (int) $s['doc_count'],
                round((float) $s['taxable_value'], 3),
                round((float) $s['vat_amount'], 3),
            ];
        }

        $row++;
        $this->subtotalRows[] = $row;
        yield [
            'Total Output VAT',
            '',
            '',
            (int) $t['sales_doc_count'],
            round((float) $t['sales_taxable'], 3),
            round((float) $t['output_vat'], 3),
        ];

        $row++;
        yield [''];

        // Section 2: Purchases (Input VAT)
        $row++;
        $this->sectionRows[] = $row;
        yield ['2. PURCHASES (INPUT VAT)', '', '', '', '', ''];

        foreach ($this->report['purchase_rows'] ?? [] as $p) {
            $row++;
            yield [
                (string) $p['tax_name'],
                (string) $p['tax_code'],
                number_format((float) $p['rate_percent'], 2, '.', ''),
                (int) $p['doc_count'],
                round((float) $p['taxable_value'], 3),
                round((float) $p['vat_amount'], 3),
            ];
        }

        $row++;
        $this->subtotalRows[] = $row;
        yield [
            'Total Input VAT',
            '',
            '',
            (int) $t['purchases_doc_count'],
            round((float) $t['purchases_taxable'], 3),
            round((float) $t['input_vat'], 3),
        ];

        $row++;
        yield [''];

        // Section 3: Net VAT
        $row++;
        $this->grandTotalRows[] = $row;
        yield [
            'NET VAT (' . ($t['net_position'] ?? 'PAYABLE') . ')',
            '',
            '',
            '',
            '',
            round((float) $t['net_vat'], 3),
        ];

        $row++;
        yield [''];

        // Section 4: Ledger Reconciliation
        $row++;
        $this->sectionRows[] = $row;
        yield [
            '3. LEDGER RECONCILIATION',
            '',
            '',
            "Return Report ({$this->baseCode})",
            "VAT Ledger Accounts ({$this->baseCode})",
            "Difference ({$this->baseCode})",
        ];

        $row++;
        yield [
            'Output VAT',
            '',
            '',
            round((float) $t['output_vat'], 3),
            round((float) $rec['ledger_output_vat'], 3),
            round((float) $rec['output_diff'], 3),
        ];

        $row++;
        yield [
            'Input VAT',
            '',
            '',
            round((float) $t['input_vat'], 3),
            round((float) $rec['ledger_input_vat'], 3),
            round((float) $rec['input_diff'], 3),
        ];

        $row++;
        $this->subtotalRows[] = $row;
        yield [
            'Net VAT Reconciliation (' . (! empty($rec['is_reconciled']) ? 'RECONCILED' : 'VARIANCE') . ')',
            '',
            '',
            round((float) $t['net_vat'], 3),
            round((float) $rec['ledger_net_vat'], 3),
            round((float) $rec['net_diff'], 3),
        ];

        $this->lastRow = $row;
    }

    public function columnFormats(): array
    {
        return [
            'E' => self::NUM_FORMAT_OMR,
            'F' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:F1');
                $sheet->mergeCells('A2:F2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:F4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('C4:F4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $end = max(5, $this->lastRow);
                $sheet->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle("C5:F{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("E5:F{$end}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                foreach ($this->sectionRows as $r) {
                    $sheet->getStyle("A{$r}:F{$r}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFE2E8F0'],
                        ],
                    ]);
                }

                foreach ($this->subtotalRows as $r) {
                    $sheet->getStyle("A{$r}:F{$r}")->applyFromArray([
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
                    $sheet->getStyle("A{$r}:F{$r}")->applyFromArray([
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
