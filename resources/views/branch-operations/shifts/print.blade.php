<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Summary #{{ $shift->shift_id }} - RMSC ERP</title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; font-size: 13px; color: #000; width: 320px; margin: 0 auto; padding: 15px; }
        .header { text-align: center; border-bottom: 1px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
        .header h2 { font-size: 16px; margin: 0 0 5px 0; text-transform: uppercase; }
        .row { display: flex; justify-content: space-between; margin-bottom: 4px; }
        .bold { font-weight: bold; }
        .border-top { border-top: 1px dashed #000; padding-top: 8px; margin-top: 8px; }
        .footer { text-align: center; margin-top: 15px; border-top: 1px dashed #000; padding-top: 10px; font-size: 11px; }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    @php
        $report = $shift->report_snapshot ?? app(\App\Services\ShiftService::class)->buildReport($shift);
        $shiftInfo = $report['shift'] ?? [];
        $counterInfo = $report['counter'] ?? [];
        $cashierInfo = $report['cashier'] ?? [];
        $salesSummary = $report['sales_summary'] ?? [];
        $paymentModes = $report['payment_modes'] ?? [];
        $reconciliation = $report['reconciliation'] ?? [];
        $topItems = $report['top_selling_items'] ?? [];
        $seqLabel = $shiftInfo['sequence_label'] ?? $shift->shift_sequence_label;

        $cashSales = (float)($paymentModes['cash'] ?? max(0, (float) $shift->expected_cash - (float) $shift->opening_float));
        $cardSales = (float)($paymentModes['card'] ?? (float) $shift->card_total);
        $totalSales = (float)($salesSummary['gross_sales'] ?? ($cashSales + $cardSales));
    @endphp

    <div class="no-print" style="margin-bottom: 15px; text-align: center;">
        <button onclick="window.print()" style="padding: 6px 12px; background: #000; color: #fff; border: none; border-radius: 4px; cursor: pointer;">🖨️ Print Summary Slip</button>
    </div>

    <div class="header">
        <h2>RMSC ERP - SHIFT SUMMARY</h2>
        <div>{{ $counterInfo['branch_name'] ?? $shift->branch?->branch_name ?? 'Branch' }}</div>
        <div>Terminal: {{ $counterInfo['counter_code'] ?? $shift->counter?->counter_code ?? 'CNT' }}</div>
    </div>

    <div class="row"><span class="bold">Shift:</span> <span>{{ $seqLabel }} (#{{ $shift->shift_id }})</span></div>
    <div class="row"><span class="bold">Cashier:</span> <span>{{ $cashierInfo['full_name'] ?? $shift->user?->full_name }}</span></div>
    <div class="row"><span class="bold">Opened:</span> <span>{{ $shift->opened_at ? $shift->opened_at->format('Y-m-d H:i') : '-' }}</span></div>
    <div class="row"><span class="bold">Closed:</span> <span>{{ $shift->closed_at ? $shift->closed_at->format('Y-m-d H:i') : 'OPEN' }}</span></div>

    <div class="border-top"></div>
    <div class="row bold"><span>SALES SUMMARY</span></div>
    <div class="row"><span>Sales Count:</span> <span>{{ $salesSummary['sales_count'] ?? 0 }}</span></div>
    <div class="row"><span>Voids Count:</span> <span>{{ $salesSummary['voids_count'] ?? 0 }}</span></div>
    <div class="row"><span class="bold">Total Sales:</span> <span>OMR {{ number_format($totalSales, 3) }}</span></div>
    <div class="row"><span class="bold">Cash / Card Split:</span> <span>Cash: {{ number_format($cashSales, 3) }} | Card: {{ number_format($cardSales, 3) }}</span></div>
    <div class="row"><span>Gross Sales:</span> <span>OMR {{ number_format($salesSummary['gross_sales'] ?? $totalSales, 3) }}</span></div>
    <div class="row"><span>VAT:</span> <span>OMR {{ number_format($salesSummary['vat'] ?? 0, 3) }}</span></div>
    <div class="row bold"><span>Net Sales:</span> <span>OMR {{ number_format($salesSummary['net_sales'] ?? 0, 3) }}</span></div>

    <div class="border-top"></div>
    <div class="row bold"><span>PAYMENT MODES</span></div>
    <div class="row"><span>Cash:</span> <span>OMR {{ number_format($cashSales, 3) }}</span></div>
    <div class="row"><span>Card:</span> <span>OMR {{ number_format($cardSales, 3) }}</span></div>

    <div class="border-top"></div>
    <div class="row bold"><span>CASH RECONCILIATION</span></div>
    <div class="row"><span class="bold">Opening Float:</span> <span>OMR {{ number_format($reconciliation['opening_float'] ?? (float)$shift->opening_float, 3) }}</span></div>
    <div class="row"><span class="bold">Expected Cash:</span> <span>OMR {{ number_format($reconciliation['expected_cash'] ?? (float)$shift->expected_cash, 3) }}</span></div>
    <div class="row"><span class="bold">Counted Cash:</span> <span>OMR {{ number_format($reconciliation['counted_cash'] ?? (float)($shift->counted_cash ?? 0), 3) }}</span></div>
    <div class="row"><span class="bold">Card Slips Total:</span> <span>OMR {{ number_format($reconciliation['card_slips_total'] ?? (float)($shift->card_total ?? 0), 3) }}</span></div>

    <div class="border-top"></div>
    <div class="row bold">
        <span>Variance:</span>
        <span>OMR {{ number_format($reconciliation['variance'] ?? (float)($shift->variance ?? 0), 3) }}</span>
    </div>
    <div class="row">
        <span>Shift Status:</span>
        <span class="bold">{{ $shift->status }}</span>
    </div>
    <div class="row">
        <span>Variance Status:</span>
        <span class="bold">{{ $shift->variance_status }}</span>
    </div>

    @if(!empty($topItems))
        <div class="border-top"></div>
        <div class="row bold"><span>TOP SELLING ITEMS</span></div>
        @foreach($topItems as $item)
            <div class="row" style="font-size: 11px;">
                <span>{{ $item['product_name'] }} (x{{ $item['quantity'] }})</span>
                <span>OMR {{ number_format($item['amount'], 3) }}</span>
            </div>
        @endforeach
    @endif

    @if($shift->approved_by)
        <div class="border-top"></div>
        <div class="row"><span>Approved By:</span> <span>{{ $shift->approver?->full_name ?? ($shiftInfo['approved_by_name'] ?? 'Supervisor') }}</span></div>
        <div class="row"><span>Approved At:</span> <span>{{ $shift->approved_at ? $shift->approved_at->format('Y-m-d H:i') : '' }}</span></div>
    @endif

    @if($shift->notes)
        <div class="border-top"></div>
        <div class="bold">Notes:</div>
        <div>{{ $shift->notes }}</div>
    @endif

    <div class="footer">
        <div>Printed: {{ now()->format('Y-m-d H:i:s') }}</div>
        <div>End of Shift Report - Cashier Sign: ____________</div>
    </div>
</body>
</html>
