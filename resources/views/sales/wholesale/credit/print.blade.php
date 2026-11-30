<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Credit Statement - {{ $customer->customer_name }}</title>
    <style>
        @page { size: A4; margin: 8mm; }
        html, body { margin: 0; padding: 0; }
        body { background: #F1F5F9; padding: 20px 0 40px; font-family: Arial, Helvetica, sans-serif; }

        .toolbar { max-width: 794px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; font-family: Arial, Helvetica, sans-serif; }
        .toolbar a { color: #64748B; text-decoration: none; font-size: 13px; }
        .toolbar button { background: #1E293B; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; font-family: inherit; }

        .sheet { position: relative; max-width: 794px; margin: 0 auto; background: #fff; box-shadow: 0 1px 8px rgba(15,23,42,.12); overflow: hidden; }

        .lnc, .lnc * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
        .lnc {
            position: relative; z-index: 1;
            font-size: 9px; line-height: 1.35; color: #000; background: transparent;
            padding: 10px 14px;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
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

        .lnc-parties { border: 1px solid #000; border-top: 0; }
        .lnc-parties > tbody > tr > td { width: 50%; padding: 6px 8px; }
        .lnc-parties > tbody > tr > td:first-child { border-right: 1px solid #000; }
        .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
        .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 1px; }

        .lnc-items { border: 1px solid #000; border-top: 0; }
        .lnc-items th { border: 1px solid #000; padding: 5px 3px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: middle; }
        .lnc-items thead th { border-top: 0; }
        .lnc-items thead th:first-child { border-left: 0; }
        .lnc-items thead th:last-child  { border-right: 0; }
        .lnc-items tbody td { padding: 3.5px 4px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
        .lnc-items tbody td:first-child { border-left: 0; }
        .lnc-items tbody td:last-child  { border-right: 0; }
        .lnc-items tbody tr.fill td { height: 120px; }
        .lnc-items tfoot td { border-top: 1px solid #000; padding: 4px; font-weight: 700; font-size: 9px; }
        .lnc-items tr { page-break-inside: avoid; }

        .lnc-sum { border: 1px solid #000; border-top: 0; }
        .lnc-sum > tbody > tr > td { padding: 0; }
        .lnc-sum > tbody > tr > td.left  { width: 62%; border-right: 1px solid #000; padding: 6px 8px; }
        .lnc-sum > tbody > tr > td.right { width: 38%; }
        .lnc-sum-hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
        .lnc-bar { height: 8px; border: 1px solid #000; }
        .lnc-bar > div { height: 100%; background: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lnc-bar-cap { margin-top: 3px; font-size: 8.5px; }

        .lnc-tot td { padding: 2.5px 8px; font-size: 8.5px; }
        .lnc-tot td.k { text-align: left; }
        .lnc-tot td.v { text-align: right; }
        .lnc-tot tr.grand td { border-top: 1px solid #000; font-weight: 700; font-size: 10.5px; padding-top: 6px; padding-bottom: 6px; }

        .lnc-terms { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
        .lnc-terms .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 3px; }
        .lnc-terms ul { margin: 0; padding-left: 13px; font-size: 8.5px; }
        .lnc-terms li { margin-bottom: 1.5px; }
        .lnc-decl { border: 1px solid #000; border-top: 0; }
        .lnc-decl td { padding: 6px 8px; font-size: 8px; width: 50%; vertical-align: bottom; }
        .lnc-decl td + td { border-left: 1px solid #000; }
        .lnc-decl .for { font-size: 8px; margin-bottom: 30px; min-height: 10px; }
        .lnc-decl .ln { font-weight: 700; font-size: 9px; }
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
    /* NOTE: this statement originally used the name below, which differs from the one on the other documents. */
    $co = [
        'name'   => config('company.name', 'RAYSUT MARINE SUPPLY & SERVICES CO. SAOG'),
        'dept'   => 'Credit & Accounts Receivable Department',
        'vat_no' => config('rmsc.company_vat_no', 'OM1100000001'),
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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['customer' => $customer])->render();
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

    /* ---------- Credit figures ---------- */
    $creditLimit  = (float) ($limit ?? $customer->getEffectiveCreditLimit() ?? 0);
    $outstandingV = (float) ($outstanding ?? 0);
    $availableV   = (float) ($available ?? 0);
    $isOverdue    = !empty($hasOverdue);
    $utilPct      = $creditLimit > 0 ? min(100, max(0, ($outstandingV / $creditLimit) * 100)) : 0;
    $termsDays    = (int) ($customer->payment_terms_days ?? 30);
    $creditStatus = strtoupper($customer->credit_status ?? 'ACTIVE');

    $custAddress = trim(implode(', ', array_filter([
        $customer->address ?? null,
        $customer->city ?? null,
        'Sultanate of Oman',
    ])));

    /* ---------- Invoice totals ---------- */
    $sumTotal = 0.0;
    $sumDue   = 0.0;
    foreach ($invoices as $inv) {
        $sumTotal += (float) ($inv->grand_total ?? 0);
        $sumDue   += (float) ($inv->balance_due ?? 0);
    }
    $invoiceCount = count($invoices);
@endphp

    <div class="no-print toolbar">
        @if(Route::has('wholesale.credit.show'))
            <a href="{{ route('wholesale.credit.show', $customer) }}">&larr; Back to Credit Details</a>
        @else
            <span></span>
        @endif
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="sheet">
        <div class="lnc">

            {{-- ===== Header ===== --}}
            <table class="lnc-head box">
                <tr>
                    <td>
                        <div class="lnc-co-name">{{ $co['name'] }}</div>
                        <div class="lnc-co-line">{{ $co['dept'] }}</div>
                        <div class="lnc-co-line">Company VAT Identification: {{ $co['vat_no'] }}</div>
                    </td>
                    <td class="lnc-logo" style="width: 190px;">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                        @endif
                    </td>
                </tr>
            </table>

            <div class="lnc-title">CREDIT STATEMENT</div>

            {{-- ===== Meta grid ===== --}}
            <table class="lnc-meta">
                <tr>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Customer Code</td><td class="v">{{ $customer->customer_code }}</td></tr>
                            <tr><td class="k">Credit Limit</td><td class="v num">OMR {{ number_format($creditLimit, 3) }}</td></tr>
                            <tr><td class="k">Total Outstanding</td><td class="v num">OMR {{ number_format($outstandingV, 3) }}</td></tr>
                            <tr><td class="k">Available Credit</td><td class="v num">OMR {{ number_format($availableV, 3) }}</td></tr>
                        </table>
                    </td>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Statement Date</td><td class="v num">{{ now()->format('d/m/Y') }}</td></tr>
                            <tr><td class="k">Mode/Terms of Payment</td><td class="v">Net {{ $termsDays }} days</td></tr>
                            <tr><td class="k">Credit Status</td><td class="v">{{ str_replace('_', ' ', $creditStatus) }}</td></tr>
                            <tr><td class="k">Aging Status</td><td class="v">{{ $isOverdue ? 'OVERDUE' : 'CURRENT' }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Customer ===== --}}
            <table class="lnc-parties">
                <tr>
                    <td>
                        <div class="hd">Customer Master Account</div>
                        <div class="nm">{{ $customer->customer_name }}</div>
                        @if($custAddress)<div>{{ $custAddress }}</div>@endif
                        <div>VAT No: {{ $customer->vat_number ?? 'N/A' }}</div>
                        <div>Phone: {{ $customer->phone ?? 'N/A' }}</div>
                        <div>Customer Code: {{ $customer->customer_code }}</div>
                    </td>
                    <td>
                        <div class="hd">Account Summary</div>
                        <div>Open Invoices: <strong>{{ $invoiceCount }}</strong></div>
                        <div>Total Invoiced: <strong>OMR {{ number_format($sumTotal, 3) }}</strong></div>
                        <div>Total Balance Due: <strong>OMR {{ number_format($sumDue, 3) }}</strong></div>
                        <div>Credit Utilisation: <strong>{{ number_format($utilPct, 1) }}%</strong></div>
                    </td>
                </tr>
            </table>

            {{-- ===== Open invoices ===== --}}
            <table class="lnc-items">
                <thead>
                    <tr>
                        <th style="width: 26px;">Sl<br>No.</th>
                        <th>Invoice No</th>
                        <th style="width: 72px;">Invoice Date</th>
                        <th style="width: 72px;">Due Date</th>
                        <th style="width: 80px;">Status</th>
                        <th style="width: 84px;">Total (OMR)</th>
                        <th style="width: 94px;">Balance Due (OMR)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $i => $inv)
                        <tr>
                            <td class="num">{{ $i + 1 }}</td>
                            <td class="b">{{ $inv->invoice_no }}</td>
                            <td class="c num">{{ $inv->invoice_date ? $inv->invoice_date->format('d/m/Y') : 'N/A' }}</td>
                            <td class="c num">{{ $inv->due_date ? $inv->due_date->format('d/m/Y') : 'N/A' }}</td>
                            <td>{{ str_replace('_', ' ', $inv->status) }}</td>
                            <td class="r num">{{ number_format((float) ($inv->grand_total ?? 0), 3) }}</td>
                            <td class="r num b">{{ number_format((float) ($inv->balance_due ?? 0), 3) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="c" style="padding: 16px;">No open invoices for this customer.</td></tr>
                    @endforelse
                    <tr class="fill"><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                </tbody>
                @if($invoiceCount > 0)
                    <tfoot>
                        <tr>
                            <td colspan="5" class="r">Total</td>
                            <td class="r num">{{ number_format($sumTotal, 3) }}</td>
                            <td class="r num">{{ number_format($sumDue, 3) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>

            {{-- ===== Utilisation | totals ===== --}}
            <table class="lnc-sum">
                <tr>
                    <td class="left">
                        <div class="lnc-sum-hd">Credit Utilisation</div>
                        <div class="lnc-bar"><div style="width: {{ number_format($utilPct, 1, '.', '') }}%;"></div></div>
                        <div class="lnc-bar-cap">{{ number_format($utilPct, 1) }}% of the credit limit is currently in use.</div>
                    </td>
                    <td class="right">
                        <table class="lnc-tot">
                            <tr><td class="k">Credit Limit</td><td class="v num">{{ number_format($creditLimit, 3) }}</td></tr>
                            <tr><td class="k">Total Outstanding</td><td class="v num">{{ number_format($outstandingV, 3) }}</td></tr>
                            <tr class="grand"><td class="k">Available Credit</td><td class="v num">OMR {{ number_format($availableV, 3) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Notes ===== --}}
            <div class="lnc-terms">
                <div class="hd">NOTES:</div>
                <ul>
                    <li>All amounts are in Omani Rial (OMR).</li>
                    <li>Payment terms: <strong>{{ $termsDays }} days</strong> from the invoice date.</li>
                    @if($isOverdue)
                        <li>One or more invoices are overdue; please arrange settlement at the earliest.</li>
                    @endif
                    <li>Please quote the invoice number with every payment.</li>
                </ul>
            </div>

            {{-- ===== Signatures ===== --}}
            <table class="lnc-decl">
                <tr>
                    <td>
                        <div class="for">For {{ $co['name'] }}</div>
                        <div class="ln">Credit Control Officer</div>
                    </td>
                    <td>
                        <div class="for">&nbsp;</div>
                        <div class="ln">Finance Director</div>
                    </td>
                </tr>
            </table>

            <div class="lnc-foot">This is a Computer Generated Credit Statement &bull; {{ $customer->customer_code }} &bull; Printed {{ now()->format('d M Y, H:i') }}</div>

        </div>
    </div>
</body>
</html>