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

class CashBankBookExport implements FromArray, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    public function __construct(
        protected string $tab,
        protected string $dateFrom,
        protected string $dateTo,
        protected ?array $book = null,
        protected ?array $summary = null,
    ) {}

    public function title(): string
    {
        return match ($this->tab) {
            'summary' => 'Cash & Bank Summary',
            'bank' => 'Bank Book',
            default => 'Cash Book',
        };
    }

    public function array(): array
    {
        if ($this->tab === 'summary' && $this->summary) {
            $rows = [
                ['Cash & Bank Summary'],
                ["Period: {$this->dateFrom} to {$this->dateTo} | All amounts in OMR"],
                [''],
                [
                    'Type',
                    'Account Code',
                    'Account Name',
                    'Opening (OMR)',
                    'Receipts (OMR)',
                    'Payments (OMR)',
                    'Closing (OMR)',
                ],
            ];

            foreach ($this->summary['rows'] as $row) {
                $rows[] = [
                    (string) $row['kind'],
                    (string) $row['account_code'],
                    (string) $row['account_name'],
                    round((float) $row['opening'], 3),
                    round((float) $row['receipts'], 3),
                    round((float) $row['payments'], 3),
                    round((float) $row['closing'], 3),
                ];
            }

            $tot = $this->summary['totals'];
            $rows[] = [
                'Grand Total',
                '',
                '',
                round((float) $tot['opening'], 3),
                round((float) $tot['receipts'], 3),
                round((float) $tot['payments'], 3),
                round((float) $tot['closing'], 3),
            ];

            return $rows;
        }

        $title = $this->tab === 'bank' ? 'Bank Book' : 'Cash Book';
        $accountLabel = $this->book
            ? "{$this->book['account']->account_code} - {$this->book['account']->account_name}"
            : 'No Account Selected';

        $rows = [
            ["{$title} - {$accountLabel}"],
            ["Period: {$this->dateFrom} to {$this->dateTo} | All amounts in OMR"],
            [''],
            [
                'Date',
                'Voucher No',
                'Type',
                'Narration',
                'Party',
                'Receipt (Dr)',
                'Payment (Cr)',
                'Balance (OMR)',
            ],
        ];

        if ($this->book) {
            $rows[] = [
                (string) $this->book['date_from'],
                '',
                'OPENING',
                'Opening Balance (before range)',
                '',
                0.0,
                0.0,
                round((float) $this->book['opening_balance'], 3),
            ];

            foreach ($this->book['rows'] as $row) {
                $rows[] = [
                    (string) $row['date'],
                    (string) $row['voucher_no'],
                    (string) $row['type_label'],
                    (string) $row['narration'],
                    (string) $row['party'],
                    round((float) $row['receipt'], 3),
                    round((float) $row['payment'], 3),
                    round((float) $row['running_balance'], 3),
                ];
            }

            $rows[] = [
                'Totals & Closing Balance',
                '',
                '',
                '',
                '',
                round((float) $this->book['total_receipts'], 3),
                round((float) $this->book['total_payments'], 3),
                round((float) $this->book['closing_balance'], 3),
            ];
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        if ($this->tab === 'summary') {
            return [
                'D' => self::NUM_FORMAT_OMR,
                'E' => self::NUM_FORMAT_OMR,
                'F' => self::NUM_FORMAT_OMR,
                'G' => self::NUM_FORMAT_OMR,
            ];
        }

        return [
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

                if ($this->tab === 'summary') {
                    $lastCol = 'G';
                    $firstNumCol = 'D';
                    $dataCount = $this->summary ? count($this->summary['rows']) : 0;
                    $totalRowIdx = 5 + $dataCount;
                } else {
                    $lastCol = 'H';
                    $firstNumCol = 'F';
                    $dataCount = $this->book ? (count($this->book['rows']) + 1) : 0;
                    $totalRowIdx = 5 + $dataCount;
                }

                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("{$firstNumCol}4:{$lastCol}4")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                if ($totalRowIdx >= 5) {
                    $sheet->getStyle("{$firstNumCol}5:{$lastCol}{$totalRowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("{$firstNumCol}5:{$lastCol}{$totalRowIdx}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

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
}
