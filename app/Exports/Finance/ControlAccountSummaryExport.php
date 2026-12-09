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

class ControlAccountSummaryExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    protected int $lastDataRow = 5;

    protected int $totalRow = 5;

    public function __construct(
        protected array $report,
        protected string $branchLabel = 'All Accessible Branches',
        protected string $baseCode = 'OMR',
    ) {}

    public function title(): string
    {
        return 'Control Account Summary';
    }

    public function generator(): Generator
    {
        yield ['Control Account Summary — GL vs. Sub-Ledger Reconciliation'];
        yield ["As of: {$this->report['as_of']} | Branch: {$this->branchLabel} | All amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Control Account',
            'Code',
            'Normal Side',
            "GL Balance ({$this->baseCode})",
            "Sub-Ledger Total ({$this->baseCode})",
            "Difference ({$this->baseCode})",
            'Status',
        ];

        $row = 4;
        $totalVariance = 0.0;

        foreach ($this->report['rows'] ?? [] as $item) {
            $row++;
            $diff = round((float) $item['difference'], 3);
            $totalVariance += abs($diff);

            yield [
                (string) $item['account_name'],
                (string) $item['account_code'],
                (string) ($item['normal_side'] ?? ''),
                round((float) $item['gl_balance'], 3),
                round((float) $item['subledger_total'], 3),
                $diff,
                ! empty($item['is_reconciled']) ? 'RECONCILED' : 'VARIANCE',
            ];
        }

        $this->lastDataRow = max(5, $row);

        $row++;
        $this->totalRow = $row;
        yield [
            'OVERALL RECONCILIATION STATUS',
            '',
            '',
            '',
            '',
            round($totalVariance, 3),
            ! empty($this->report['all_reconciled']) ? 'ALL RECONCILED' : 'VARIANCE DETECTED',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'D' => self::NUM_FORMAT_OMR,
            'E' => self::NUM_FORMAT_OMR,
            'F' => self::NUM_FORMAT_OMR,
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
                $sheet->getStyle('D4:F4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle('C4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $end = max(5, $this->lastDataRow);
                $sheet->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle("C5:C{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("D5:F{$this->totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("D5:F{$this->totalRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                $sheet->getStyle("A{$this->totalRow}:G{$this->totalRow}")->applyFromArray([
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
