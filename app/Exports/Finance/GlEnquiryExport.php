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

class GlEnquiryExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    protected int $monthlyHeaderRow = 0;

    protected int $monthlyStartRow = 0;

    protected int $monthlyEndRow = 0;

    protected int $detailSectionRow = 0;

    protected int $detailHeaderRow = 0;

    protected int $detailStartRow = 0;

    protected int $detailEndRow = 0;

    public function __construct(
        protected array $enquiry,
        protected string $branchLabel = 'All Accessible Branches',
        protected string $baseCode = 'OMR',
    ) {}

    public function title(): string
    {
        return 'GL Enquiry';
    }

    public function generator(): Generator
    {
        $acct = $this->enquiry['account'];
        $groupSuffix = ! empty($this->enquiry['is_group_account']) ? ' [Group]' : '';
        $openingStr = number_format((float) $this->enquiry['opening_balance'], 3, '.', '') . ' ' . $this->enquiry['opening_side'];

        yield ["GL Enquiry — {$acct->account_code} {$acct->account_name}{$groupSuffix}"];
        yield ["Period: {$this->enquiry['date_from']} to {$this->enquiry['date_to']} | Branch: {$this->branchLabel} | Opening: {$openingStr} {$this->baseCode} | All amounts in {$this->baseCode}"];
        yield [''];

        $rowIdx = 4;
        yield ['MONTHLY BREAKUP'];

        $rowIdx++;
        $this->monthlyHeaderRow = $rowIdx;
        yield [
            'Month',
            "Opening ({$this->baseCode})",
            "Debit ({$this->baseCode})",
            "Credit ({$this->baseCode})",
            "Net Movement ({$this->baseCode})",
            "Closing ({$this->baseCode})",
            'Side',
            'Vouchers',
        ];

        $this->monthlyStartRow = $rowIdx + 1;
        foreach ($this->enquiry['months'] as $m) {
            $rowIdx++;
            yield [
                (string) $m['month_label'],
                round((float) $m['opening_balance'], 3),
                round((float) $m['debit'], 3),
                round((float) $m['credit'], 3),
                round((float) $m['net'], 3),
                round((float) $m['closing_balance'], 3),
                (string) $m['closing_side'],
                (int) $m['doc_count'],
            ];
        }
        $this->monthlyEndRow = $rowIdx;

        $rowIdx++;
        yield [''];

        $rowIdx++;
        $this->detailSectionRow = $rowIdx;
        $monthSuffix = $this->enquiry['selected_month'] ? " ({$this->enquiry['selected_month']})" : ' (ALL MONTHS)';
        yield ['VOUCHER DETAILS' . $monthSuffix];

        $rowIdx++;
        $this->detailHeaderRow = $rowIdx;
        yield [
            'Date',
            'Voucher No',
            'Source Type',
            'Account',
            'Narration',
            'Party',
            'Status',
            "Debit ({$this->baseCode})",
            "Credit ({$this->baseCode})",
            "Running Balance ({$this->baseCode})",
            'Side',
        ];

        $this->detailStartRow = $rowIdx + 1;
        foreach ($this->enquiry['entries'] as $entry) {
            $rowIdx++;
            yield [
                (string) $entry['date'],
                (string) $entry['voucher_no'],
                (string) $entry['source_type'],
                trim((string) $entry['account_code'] . ' ' . (string) $entry['account_name']),
                (string) $entry['narration'],
                (string) ($entry['party'] ?: '—'),
                (string) $entry['status'],
                round((float) $entry['debit'], 3),
                round((float) $entry['credit'], 3),
                round((float) $entry['running_balance'], 3),
                (string) $entry['running_side'],
            ];
        }

        $t = $this->enquiry['totals'];
        $rowIdx++;
        $this->detailEndRow = $rowIdx;
        yield [
            'PERIOD TOTALS',
            '',
            '',
            '',
            '',
            '',
            '',
            round((float) $t['debit'], 3),
            round((float) $t['credit'], 3),
            round((float) $t['closing_balance'], 3),
            (string) $t['closing_side'],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => self::NUM_FORMAT_OMR,
            'C' => self::NUM_FORMAT_OMR,
            'D' => self::NUM_FORMAT_OMR,
            'E' => self::NUM_FORMAT_OMR,
            'F' => self::NUM_FORMAT_OMR,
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

                $sheet->mergeCells('A1:K1');
                $sheet->mergeCells('A2:K2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);
                $sheet->getStyle('A4')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF0F172A']],
                ]);

                if ($this->monthlyHeaderRow > 0) {
                    $mh = $this->monthlyHeaderRow;
                    $sheet->getStyle("A{$mh}:H{$mh}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FF1E293B'],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getStyle("B{$mh}:F{$mh}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("H{$mh}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getRowDimension($mh)->setRowHeight(21);

                    if ($this->monthlyEndRow >= $this->monthlyStartRow) {
                        $ms = $this->monthlyStartRow;
                        $me = $this->monthlyEndRow;
                        $sheet->getStyle("B{$ms}:F{$me}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        $sheet->getStyle("B{$ms}:F{$me}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);
                        $sheet->getStyle("H{$ms}:H{$me}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        $sheet->getStyle("H{$ms}:H{$me}")->getNumberFormat()->setFormatCode('#,##0');
                    }
                }

                if ($this->detailSectionRow > 0) {
                    $sheet->getStyle("A{$this->detailSectionRow}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF0F172A']],
                    ]);
                }

                if ($this->detailHeaderRow > 0) {
                    $dh = $this->detailHeaderRow;
                    $sheet->getStyle("A{$dh}:K{$dh}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FF1E293B'],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getStyle("H{$dh}:J{$dh}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getRowDimension($dh)->setRowHeight(21);

                    if ($this->detailEndRow >= $this->detailStartRow) {
                        $ds = $this->detailStartRow;
                        $de = $this->detailEndRow;
                        $sheet->getStyle("B{$ds}:F{$de}")->getNumberFormat()->setFormatCode('@');
                        $sheet->getStyle("H{$ds}:J{$de}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        $sheet->getStyle("H{$ds}:J{$de}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                        $sheet->getStyle("A{$de}:K{$de}")->applyFromArray([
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
                }
            },
        ];
    }
}
