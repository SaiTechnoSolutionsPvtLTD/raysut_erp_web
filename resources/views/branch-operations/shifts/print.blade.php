<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Summary #{{ $shift->shift_id }} - RMSC ERP</title>
    <style>
        @page { size: A4; margin: 8mm; }
        html, body { margin: 0; padding: 0; }
        body { background: #F1F5F9; padding: 20px 0 40px; font-family: Arial, Helvetica, sans-serif; }

        .toolbar { max-width: 794px; margin: 0 auto 14px; display: flex; justify-content: flex-end; align-items: center; }
        .toolbar button { background: #1E293B; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; font-family: inherit; }

        .sheet { position: relative; max-width: 794px; margin: 0 auto; background: #fff; box-shadow: 0 1px 8px rgba(15,23,42,.12); overflow: hidden; }

        .lnc, .lnc * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
        .lnc { font-size: 9px; line-height: 1.35; color: #000; padding: 10px 14px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lnc table { width: 100%; border-collapse: collapse; }
        .lnc td, .lnc th { vertical-align: top; }
        .lnc .r { text-align: right; }
        .lnc .c { text-align: center; }
        .lnc .b { font-weight: 700; }
        .lnc .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .lnc .box { border: 1px solid #000; }

        .lnc-head td { padding: 8px 10px; }
        .lnc-co-name { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
        .lnc-co-line { font-size: 8.5px; line-height: 1.45; }
        .lnc-logo { text-align: right; vertical-align: middle; }
        .lnc-logo img { max-width: 150px; max-height: 70px; }

        .lnc-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center; font-size: 13px; font-weight: 700; padding: 6px 0; }

        .lnc-meta { border: 1px solid #000; border-top: 0; }
        .lnc-meta > tbody > tr > td { width: 50%; padding: 0; }
        .lnc-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
        .lnc-kv td { padding: 2.2px 8px; font-size: 8.5px; }
        .lnc-kv td.k { width: 48%; }
        .lnc-kv td.v { font-weight: 700; }

        .lnc-sec { border: 1px solid #000; border-top: 0; }
        .lnc-sec > tbody > tr > td { width: 50%; padding: 0; vertical-align: top; }
        .lnc-sec > tbody > tr > td + td { border-left: 1px solid #000; }
        .lnc-sec .hd { font-weight: 700; font-size: 8.5px; padding: 5px 8px; border-bottom: 1px solid #000; background: #F2F2F2; }
        .lnc-kv.lines td { border-bottom: 1px solid #DDD; padding: 3px 8px; }
        .lnc-kv.lines tr:last-child td { border-bottom: 0; }
        .lnc-kv.lines td.v { text-align: right; }
        .lnc-kv.lines tr.strong td { font-weight: 700; border-top: 1px solid #000; }

        .lnc-items { border: 1px solid #000; border-top: 0; }
        .lnc-items th { border: 1px solid #000; padding: 5px 3px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: middle; }
        .lnc-items thead th { border-top: 0; }
        .lnc-items thead th:first-child { border-left: 0; }
        .lnc-items thead th:last-child  { border-right: 0; }
        .lnc-items tbody td { padding: 3.5px 4px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
        .lnc-items tbody td:first-child { border-left: 0; }
        .lnc-items tbody td:last-child  { border-right: 0; }
        .lnc-items tbody tr.fill td { height: 40px; }
        .lnc-items tfoot td { border-top: 1px solid #000; padding: 4px; font-weight: 700; font-size: 9px; }
        .lnc-items tr { page-break-inside: avoid; }

        .lnc-var { border: 1px solid #000; border-top: 0; }
        .lnc-var td { padding: 6px 8px; font-size: 10px; font-weight: 700; }
        .lnc-var td + td { border-left: 1px solid #000; }

        .lnc-terms { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
        .lnc-terms .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 3px; }

        .lnc-decl { border: 1px solid #000; border-top: 0; }
        .lnc-decl td { padding: 6px 8px; font-size: 8px; width: 33.33%; vertical-align: bottom; }
        .lnc-decl td + td { border-left: 1px solid #000; }
        .lnc-decl .for { margin-bottom: 30px; min-height: 10px; }
        .lnc-decl .ln { font-weight: 700; font-size: 9px; }
        .lnc-decl .ln span { display: block; font-weight: 400; font-size: 8px; }
        .lnc-foot { text-align: center; font-size: 8px; margin-top: 6px; }

        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; max-width: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    @php
        $report = $shift->report_snapshot ?? app(\App\Services\ShiftService::class)->buildReport($shift);
        $shiftInfo      = $report['shift'] ?? [];
        $counterInfo    = $report['counter'] ?? [];
        $cashierInfo    = $report['cashier'] ?? [];
        $salesSummary   = $report['sales_summary'] ?? [];
        $paymentModes   = $report['payment_modes'] ?? [];
        $reconciliation = $report['reconciliation'] ?? [];
        $topItems       = $report['top_selling_items'] ?? [];
        $seqLabel       = $shiftInfo['sequence_label'] ?? $shift->shift_sequence_label;

        $cashSales  = (float)($paymentModes['cash'] ?? max(0, (float) $shift->expected_cash - (float) $shift->opening_float));
        $cardSales  = (float)($paymentModes['card'] ?? (float) $shift->card_total);
        $totalSales = (float)($salesSummary['gross_sales'] ?? ($cashSales + $cardSales));

        $branchName  = $counterInfo['branch_name'] ?? $shift->branch?->branch_name ?? 'Branch';
        $counterCode = $counterInfo['counter_code'] ?? $shift->counter?->counter_code ?? 'CNT';
        $cashierName = $cashierInfo['full_name'] ?? $shift->user?->full_name;
        $variance    = (float) ($reconciliation['variance'] ?? ($shift->variance ?? 0));

        $co = [
            'name'    => config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
            'address' => config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
            'vat_no'  => config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
        ];

        /* ---------- Logo ---------- */
        $logoUrl = null;
        $cfgLogo = config('company.logo');
        if ($cfgLogo) {
            if (preg_match('#^(https?:)?//#', $cfgLogo) || str_starts_with($cfgLogo, 'data:')) {
                $logoUrl = $cfgLogo;
            } elseif (file_exists(public_path(ltrim($cfgLogo, '/')))) {
                $logoUrl = asset(ltrim($cfgLogo, '/'));
            }
        }
        if (!$logoUrl) {
            try {
                $lhHtml = view('sales.wholesale.print.partials.letterhead', ['shift' => $shift])->render();
                if (preg_match('/<img[^>]+src\s*=\s*["\']([^"\']+)["\']/i', $lhHtml, $lm)) {
                    $logoUrl = html_entity_decode($lm[1]);
                } elseif (preg_match('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $lhHtml, $lm)) {
                    $logoUrl = html_entity_decode($lm[1]);
                }
            } catch (\Throwable $e) { $logoUrl = null; }
        }
        if (!$logoUrl) {
            foreach ([
                'images/rmsc-logo.png', 'images/rmsc-logo.jpg', 'images/rmsc-logo.svg',
                'images/logo.png', 'images/logo.jpg', 'images/logo.svg',
                'img/logo.png', 'assets/images/logo.png', 'assets/img/logo.png', 'logo.png',
            ] as $cand) {
                if (file_exists(public_path($cand))) { $logoUrl = asset($cand); break; }
            }
        }

        $totalTopQty = 0.0; $totalTopAmt = 0.0;
        foreach ($topItems as $ti) {
            $totalTopQty += (float) ($ti['quantity'] ?? 0);
            $totalTopAmt += (float) ($ti['amount'] ?? 0);
        }
    @endphp

    <div class="no-print toolbar">
        <button onclick="window.print()">Print Summary</button>
    </div>

    <div class="sheet">
        <div class="lnc">

            {{-- ===== Header ===== --}}
            <table class="lnc-head box">
                <tr>
                    <td>
                        <div class="lnc-co-name">{{ $co['name'] }}</div>
                        <div class="lnc-co-line">{{ $co['address'] }}</div>
                        <div class="lnc-co-line">{{ $branchName }} &bull; Terminal: {{ $counterCode }}</div>
                    </td>
                    <td class="lnc-logo" style="width: 190px;">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                        @endif
                    </td>
                </tr>
            </table>

            <div class="lnc-title">RMSC ERP - SHIFT SUMMARY</div>

            {{-- ===== Meta grid ===== --}}
            <table class="lnc-meta">
                <tr>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Shift</td><td class="v">{{ $seqLabel }} (#{{ $shift->shift_id }})</td></tr>
                            <tr><td class="k">Cashier</td><td class="v">{{ $cashierName }}</td></tr>
                            <tr><td class="k">Branch</td><td class="v">{{ $branchName }}</td></tr>
                            <tr><td class="k">Terminal</td><td class="v">{{ $counterCode }}</td></tr>
                        </table>
                    </td>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Opened</td><td class="v num">{{ $shift->opened_at ? $shift->opened_at->format('d/m/Y H:i') : '-' }}</td></tr>
                            <tr><td class="k">Closed</td><td class="v num">{{ $shift->closed_at ? $shift->closed_at->format('d/m/Y H:i') : 'OPEN' }}</td></tr>
                            <tr><td class="k">Shift Status</td><td class="v">{{ $shift->status }}</td></tr>
                            <tr><td class="k">Variance Status</td><td class="v">{{ $shift->variance_status }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Sales summary | Payment modes ===== --}}
            <table class="lnc-sec">
                <tr>
                    <td>
                        <div class="hd">SALES SUMMARY</div>
                        <table class="lnc-kv lines">
                            <tr><td class="k">Sales Count</td><td class="v num">{{ $salesSummary['sales_count'] ?? 0 }}</td></tr>
                            <tr><td class="k">Voids Count</td><td class="v num">{{ $salesSummary['voids_count'] ?? 0 }}</td></tr>
                            <tr><td class="k">Gross Sales</td><td class="v num">OMR {{ number_format($salesSummary['gross_sales'] ?? $totalSales, 3) }}</td></tr>
                            <tr><td class="k">VAT</td><td class="v num">OMR {{ number_format($salesSummary['vat'] ?? 0, 3) }}</td></tr>
                            <tr class="strong"><td class="k">Net Sales</td><td class="v num">OMR {{ number_format($salesSummary['net_sales'] ?? 0, 3) }}</td></tr>
                        </table>
                    </td>
                    <td>
                        <div class="hd">PAYMENT MODES (Cash / Card Split)</div>
                        <table class="lnc-kv lines">
                            <tr><td class="k">Cash</td><td class="v num">OMR {{ number_format($cashSales, 3) }}</td></tr>
                            <tr><td class="k">Card</td><td class="v num">OMR {{ number_format($cardSales, 3) }}</td></tr>
                            <tr class="strong"><td class="k">Total Sales</td><td class="v num">OMR {{ number_format($totalSales, 3) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Cash reconciliation ===== --}}
            <table class="lnc-sec">
                <tr>
                    <td>
                        <div class="hd">CASH RECONCILIATION</div>
                        <table class="lnc-kv lines">
                            <tr><td class="k">Opening Float</td><td class="v num">OMR {{ number_format($reconciliation['opening_float'] ?? (float) $shift->opening_float, 3) }}</td></tr>
                            <tr><td class="k">Expected Cash</td><td class="v num">OMR {{ number_format($reconciliation['expected_cash'] ?? (float) $shift->expected_cash, 3) }}</td></tr>
                            <tr><td class="k">Counted Cash</td><td class="v num">OMR {{ number_format($reconciliation['counted_cash'] ?? (float) ($shift->counted_cash ?? 0), 3) }}</td></tr>
                            <tr><td class="k">Card Slips Total</td><td class="v num">OMR {{ number_format($reconciliation['card_slips_total'] ?? (float) ($shift->card_total ?? 0), 3) }}</td></tr>
                        </table>
                    </td>
                    <td>
                        <div class="hd">VARIANCE</div>
                        <table class="lnc-kv lines">
                            <tr class="strong"><td class="k">Variance</td><td class="v num">OMR {{ number_format($variance, 3) }}</td></tr>
                            <tr><td class="k">Shift Status</td><td class="v">{{ $shift->status }}</td></tr>
                            <tr><td class="k">Variance Status</td><td class="v">{{ $shift->variance_status }}</td></tr>
                            @if($shift->approved_by)
                                <tr><td class="k">Approved By</td><td class="v">{{ $shift->approver?->full_name ?? ($shiftInfo['approved_by_name'] ?? 'Supervisor') }}</td></tr>
                                <tr><td class="k">Approved At</td><td class="v num">{{ $shift->approved_at ? $shift->approved_at->format('d/m/Y H:i') : '' }}</td></tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Top selling items ===== --}}
            @if(!empty($topItems))
                <table class="lnc-items">
                    <thead>
                        <tr>
                            <th style="width: 26px;">Sl<br>No.</th>
                            <th>Top Selling Items</th>
                            <th style="width: 70px;">Quantity</th>
                            <th style="width: 90px;">Amount (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($topItems as $i => $item)
                            <tr>
                                <td class="num">{{ $i + 1 }}</td>
                                <td>{{ $item['product_name'] }}</td>
                                <td class="r num">{{ number_format((float) $item['quantity'], 2) }}</td>
                                <td class="r num">{{ number_format((float) $item['amount'], 3) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" class="r">Total</td>
                            <td class="r num">{{ number_format((int)round($totalTopQty), 0) }}</td>
                            <td class="r num">{{ number_format($totalTopAmt, 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            @endif

            {{-- ===== Notes ===== --}}
            @if($shift->notes)
                <div class="lnc-terms">
                    <div class="hd">NOTES:</div>
                    <div style="white-space: pre-line;">{{ $shift->notes }}</div>
                </div>
            @endif

            {{-- ===== Signatures ===== --}}
            <table class="lnc-decl">
                <tr>
                    <td>
                        <div class="for">For {{ $co['name'] }}</div>
                        <div class="ln">Cashier's Signature<span>{{ $cashierName }}</span></div>
                    </td>
                    <td>
                        <div class="for">&nbsp;</div>
                        <div class="ln">Supervisor's Signature<span>{{ $shift->approver?->full_name ?? '' }}</span></div>
                    </td>
                    <td>
                        <div class="for">&nbsp;</div>
                        <div class="ln">Accounts / Verified By<span>Date:</span></div>
                    </td>
                </tr>
            </table>

            <div class="lnc-foot">End of Shift Report &bull; Shift #{{ $shift->shift_id }} &bull; Printed {{ now()->format('d M Y, H:i:s') }}</div>

        </div>
    </div>
</body>
</html>