<?php

namespace App\Exports\Finance;

use App\Services\CashBankDayBookService;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class AccVouchersExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    public const NUM_FORMAT_RATE = '0.000000';

    protected int $grandTotalRowIdx = 0;

    public function __construct(
        protected Builder $query,
        protected string $dateFrom,
        protected string $dateTo,
        protected string $baseCode = 'OMR',
        protected string $filtersSummary = 'All Types | All Statuses',
    ) {}

    public function title(): string
    {
        return 'Accounting Vouchers';
    }

    public function generator(): Generator
    {
        yield ['Accounting Vouchers Report'];
        yield ["Period: {$this->dateFrom} to {$this->dateTo} | {$this->filtersSummary} | All base amounts in {$this->baseCode}"];
        yield [''];
        yield [
            'Date',
            'Voucher No',
            'Type',
            'Status',
            'Created By',
            'Voucher Narration',
            'Account Code',
            'Account Name',
            'Currency',
            'Foreign Amount',
            'Exchange Rate',
            "Debit ({$this->baseCode})",
            "Credit ({$this->baseCode})",
            'Line Narration',
        ];

        $currentRow = 4;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $voucherCount = 0;

        foreach ((clone $this->query)->lazy(500) as $voucher) {
            $voucherCount++;
            $src = strtoupper((string) ($voucher->source_type ?: 'MANUAL'));
            $typeLabel = CashBankDayBookService::SOURCE_LABELS[$src] ?? $src;
            $voucherNo = $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id);
            $creator = $voucher->creator?->full_name ?: $voucher->creator?->username ?: 'System';
            $dateStr = $voucher->journal_date?->toDateString() ?? '';

            foreach ($voucher->lines as $line) {
                $code = strtoupper((string) ($line->currency_code ?: $this->baseCode));
                $isForeign = $code !== $this->baseCode;
                $fAmt = (float) ($line->foreign_debit ?? 0) > 0
                    ? (float) $line->foreign_debit
                    : (float) ($line->foreign_credit ?? 0);
                $dr = round((float) $line->debit, 3);
                $cr = round((float) $line->credit, 3);
                $totalDebit += $dr;
                $totalCredit += $cr;

                $currentRow++;
                yield [
                    $dateStr,
                    (string) $voucherNo,
                    (string) $typeLabel,
                    (string) $voucher->status,
                    (string) $creator,
                    (string) ($voucher->narration ?? ''),
                    (string) ($line->account?->account_code ?? ''),
                    (string) ($line->account?->account_name ?? ''),
                    $code,
                    $isForeign ? round($fAmt, 3) : '',
                    round((float) ($line->exchange_rate ?? 1), 6),
                    $dr,
                    $cr,
                    (string) ($line->narration ?? ''),
                ];
            }
        }

        $currentRow++;
        $this->grandTotalRowIdx = $currentRow;
        yield [
            'Grand Total',
            "{$voucherCount} " . ($voucherCount === 1 ? 'voucher' : 'vouchers'),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            round($totalDebit, 3),
            round($totalCredit, 3),
            '',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'J' => self::NUM_FORMAT_OMR,
            'K' => self::NUM_FORMAT_RATE,
            'L' => self::NUM_FORMAT_OMR,
            'M' => self::NUM_FORMAT_OMR,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:N1');
                $sheet->mergeCells('A2:N2');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F172A']],
                ]);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['argb' => 'FF475569']],
                ]);

                $sheet->getStyle('A4:N4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E293B'],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('J4:M4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->freezePane('A5');

                $endRow = max(5, $this->grandTotalRowIdx);
                $sheet->getStyle("J5:M{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("J5:J{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);
                $sheet->getStyle("K5:K{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_RATE);
                $sheet->getStyle("L5:M{$endRow}")->getNumberFormat()->setFormatCode(self::NUM_FORMAT_OMR);

                if ($this->grandTotalRowIdx >= 5) {
                    $sheet->getStyle("A{$this->grandTotalRowIdx}:N{$this->grandTotalRowIdx}")->applyFromArray([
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
