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

class DayBookExport implements FromGenerator, WithTitle, WithColumnFormatting, WithEvents, ShouldAutoSize
{
    public const NUM_FORMAT_OMR = '#,##0.000';

    /** @var array<int, int> */
    protected array $subtotalRowIndices = [];

    protected int $grandTotalRowIdx = 0;

    /**
     * @param  array{count: int, total_debit: float, total_credit: float}  $grandTotals
     */
    public function __construct(
        protected Builder $query,
        protected string $dateFrom,
        protected string $dateTo,
        protected array $grandTotals,
        protected string $filtersSummary = 'All Categories | All Sources | Posted Only'
    ) {}

    public function title(): string
    {
        return 'Day Book';
    }

    public function generator(): Generator
    {
        yield ['Day Book Report'];
        yield ["Period: {$this->dateFrom} to {$this->dateTo} | {$this->filtersSummary} | All amounts in OMR"];
        yield [''];
        yield [
            'Date',
            'Voucher No',
            'Type',
            'Status',
            'Narration',
            'Total Debit (OMR)',
            'Total Credit (OMR)',
        ];

        $this->subtotalRowIndices = [];
        $currentRow = 4;

        $activeDate = null;
        $dayDebit = 0.0;
        $dayCredit = 0.0;
        $dayCount = 0;

        $streamQuery = (clone $this->query)
            ->orderBy('journal_date')
            ->orderBy('journal_id');

        foreach ($streamQuery->lazy(500) as $entry) {
            $dateStr = $entry->journal_date?->toDateString() ?? '';

            if ($activeDate !== null && $dateStr !== $activeDate) {
                $currentRow++;
                $this->subtotalRowIndices[] = $currentRow;
                yield [
                    "Day Subtotal ({$activeDate})",
                    '',
                    '',
                    "{$dayCount} " . ($dayCount === 1 ? 'voucher' : 'vouchers'),
                    '',
                    round($dayDebit, 3),
                    round($dayCredit, 3),
                ];

                $dayDebit = 0.0;
                $dayCredit = 0.0;
                $dayCount = 0;
            }

            $activeDate = $dateStr;
            $src = strtoupper((string) ($entry->source_type ?: 'MANUAL'));
            $typeLabel = CashBankDayBookService::SOURCE_LABELS[$src] ?? $src;
            $statusFlag = $entry->reversed_of_journal_id !== null
                ? "{$entry->status} (REVERSAL)"
                : (string) $entry->status;
            $dr = round((float) $entry->total_debit, 3);
            $cr = round((float) $entry->total_credit, 3);

            $dayDebit += $dr;
            $dayCredit += $cr;
            $dayCount++;
            $currentRow++;

            yield [
                $dateStr,
                (string) ($entry->journal_number ?: ('JV #' . $entry->journal_id)),
                (string) $typeLabel,
                $statusFlag,
                trim((string) ($entry->narration ?? '')) ?: '—',
                $dr,
                $cr,
            ];
        }

        if ($activeDate !== null) {
            $currentRow++;
            $this->subtotalRowIndices[] = $currentRow;
            yield [
                "Day Subtotal ({$activeDate})",
                '',
                '',
                "{$dayCount} " . ($dayCount === 1 ? 'voucher' : 'vouchers'),
                '',
                round($dayDebit, 3),
                round($dayCredit, 3),
            ];
        }

        $currentRow++;
        $this->grandTotalRowIdx = $currentRow;
        $totalCount = (int) ($this->grandTotals['count'] ?? 0);
        yield [
            'Grand Total',
            '',
            '',
            "{$totalCount} " . ($totalCount === 1 ? 'voucher' : 'vouchers'),
            '',
            round((float) ($this->grandTotals['total_debit'] ?? 0), 3),
            round((float) ($this->grandTotals['total_credit'] ?? 0), 3),
        ];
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
