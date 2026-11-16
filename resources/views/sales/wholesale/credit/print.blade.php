<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Credit Statement - {{ $customer->customer_name }}</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400&display=swap');

        @page { size: A4; margin: 8mm; }
        html, body { margin: 0; padding: 0; }
        body { background: #F1F5F9; padding: 20px 0 40px; font-family: 'Poppins', 'Tahoma', sans-serif; }

        .toolbar { max-width: 794px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; font-family: 'Poppins', sans-serif; }
        .toolbar a { color: #64748B; text-decoration: none; font-size: 13px; }
        .toolbar button { background: #1E293B; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; font-family: inherit; }

        .sheet { position: relative; max-width: 794px; margin: 0 auto; background: #fff; box-shadow: 0 1px 8px rgba(15,23,42,.12); overflow: hidden; }

        .wq, .wq * { box-sizing: border-box; font-family: 'Poppins', 'Tahoma', sans-serif; }
        .wq {
            --ink:     #1E293B;
            --soft:    #F8FAFC;
            --line:    #E2E8F0;
            --line-2:  #CBD5E1;
            --muted:   #64748B;
            --muted-2: #94A3B8;
            --accent:  #E31E24;
            --good:    #047857;

            position: relative; z-index: 1;
            font-size: 9.5px; line-height: 1.5; color: var(--ink);
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
            padding: 18px 24px 16px;
            background: transparent;
        }
        .wq table { width: 100%; border-collapse: collapse; }
        .wq td, .wq th { vertical-align: top; }
        .wq .r { text-align: right; }
        .wq .c { text-align: center; }
        .wq .b { font-weight: 600; }
        .wq .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .wq .lbl { font-size: 8.5px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; color: var(--ink); }
        .wq .muted { color: var(--muted); }

        /* ================= HEADER ================= */
        .wq-head td { vertical-align: top; }
        .wq-title-bar { width: 34px; height: 5px; background: var(--accent); margin-bottom: 8px; }
        .wq-title { font-size: 34px; font-weight: 900; letter-spacing: 3px; line-height: 1; text-transform: uppercase; color: var(--ink); }
        .wq-title-tag { margin-top: 5px; font-size: 7.5px; font-weight: 600; letter-spacing: 2.4px; text-transform: uppercase; color: var(--muted); }
        .wq-biz-name { margin-top: 16px; font-size: 13px; font-weight: 700; letter-spacing: .2px; line-height: 1.3; }
        .wq-biz-addr { font-size: 9.5px; color: #334155; margin-top: 2px; max-width: 320px; }

        .wq-logo { text-align: right; min-height: 10px; }
        .wq-logo img { max-width: 170px; max-height: 76px; display: inline-block; }

        .wq-sumbox { margin-top: 8px; text-align: right; }
        .wq-sumbox .k { font-size: 8px; font-weight: 600; letter-spacing: 1.2px; text-transform: uppercase; color: var(--muted); }
        .wq-sumbox .qno { font-size: 12.5px; font-weight: 700; color: var(--ink); white-space: nowrap; }
        .wq-sumbox .tot { margin-top: 4px; font-size: 8px; font-weight: 600; letter-spacing: 1.2px; text-transform: uppercase; color: var(--muted); }
        .wq-sumbox .amt { font-size: 15px; font-weight: 700; color: var(--ink); white-space: nowrap; border-bottom: 2px solid var(--accent); display: inline-block; padding-bottom: 1px; }
        .wq-sumbox .amt small { font-size: 8.5px; font-weight: 600; letter-spacing: 1px; margin-right: 3px; }

        .wq-pill { display: inline-block; margin-top: 5px; padding: 1px 10px; border-radius: 10px; font-size: 8px; font-weight: 700; letter-spacing: .9px; text-transform: uppercase; }
        .wq-pill.ok   { background: #DCFCE7; color: #166534; }
        .wq-pill.warn { background: #FEF3C7; color: #92400E; }
        .wq-pill.bad  { background: #FEE2E2; color: #991B1B; }
        .wq-pill.info { background: #E0E7FF; color: #3730A3; }

        .wq-rule { height: 1.5px; background: var(--ink); margin: 14px 0 14px; }

        /* ================= PARTIES / META ================= */
        .wq-two td.col { width: 50%; padding-right: 14px; }
        .wq-two td.col:last-child { padding-right: 0; }
        .wq-party-name { font-style: italic; font-size: 10.5px; font-weight: 600; margin-top: 3px; }
        .wq-party-line { font-style: italic; font-size: 9.5px; color: #334155; }
        .wq-meta td { padding: 1.5px 0; font-size: 9.5px; }
        .wq-meta td.k { width: 118px; color: #334155; font-style: italic; }
        .wq-meta td.v { font-weight: 600; }

        /* ================= ITEMS ================= */
        .wq-items thead th { padding: 6px 4px 7px; font-size: 8.5px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; border-bottom: 1px solid var(--ink); }
        .wq-items tbody td { padding: 6px 4px; font-size: 9.5px; border-bottom: 1px solid var(--line); }
        .wq-items tbody tr:last-child td { border-bottom: 0; }
        .wq-items tr { page-break-inside: avoid; }
        .wq-items tfoot td { padding: 7px 4px; font-size: 9.5px; font-weight: 700; border-top: 1px solid var(--ink); }
        .wq-items .invno { font-weight: 600; }
        .wq-items .due { color: #991B1B; font-weight: 600; }

        /* ================= TOTALS ================= */
        .wq-sum td.left { width: 50%; padding-right: 16px; }
        .wq-sum td.right { width: 50%; }
        .wq-note { font-style: italic; font-size: 9px; color: #334155; margin-top: 2px; }
        .wq-bar { margin-top: 8px; height: 7px; background: var(--line); border-radius: 4px; overflow: hidden; }
        .wq-bar > div { height: 100%; background: var(--accent); }
        .wq-bar-cap { margin-top: 3px; font-size: 8.5px; color: var(--muted); }

        .wq-tot td { padding: 2.5px 0; font-size: 9.5px; }
        .wq-tot td.k { text-align: right; color: #334155; padding-right: 20px; }
        .wq-tot td.v { text-align: right; width: 38%; }
        .wq-tot tr.rule-top td { border-top: 1px solid var(--ink); padding-top: 6px; }
        .wq-tot tr.out td.v { font-weight: 600; color: #991B1B; }
        .wq-tot tr.total td { border-top: 1px solid var(--ink); padding-top: 9px; }
        .wq-tot tr.total td.k { font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--ink); }
        .wq-tot tr.total td.v { font-size: 15px; font-weight: 600; color: var(--good); }
        .wq-tot tr.total .cur { font-size: 8.5px; font-weight: 700; letter-spacing: 1px; margin-right: 4px; color: var(--accent); }

        /* ================= BOTTOM ================= */
        .wq-bottom { padding-top: 18px; }
        .wq-terms ul { margin: 3px 0 0; padding-left: 13px; font-size: 9px; font-style: italic; }
        .wq-terms li { margin-bottom: 1.5px; }
        .wq-thanks { text-align: center; }
        .wq-thanks .script { font-family: "Segoe Script", "Brush Script MT", "Lucida Handwriting", "Apple Chancery", cursive; font-size: 30px; line-height: 1.1; color: var(--ink); }
        .wq-thanks .sub { font-size: 7.5px; font-weight: 500; letter-spacing: 1.2px; text-transform: uppercase; margin-top: 4px; color: var(--muted); }

        .wq-sign { margin-top: 16px; page-break-inside: avoid; }
        .wq-sign td { width: 50%; padding-right: 26px; vertical-align: bottom; }
        .wq-sign td:last-child { padding-right: 0; }
        .wq-sign .for { font-size: 8px; color: var(--muted); height: 12px; }
        .wq-sign .space { height: 40px; }
        .wq-sign .ln { border-top: 1px solid var(--ink); padding-top: 3px; font-size: 8px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .wq-sign .ln span { display: block; font-weight: 400; letter-spacing: 0; text-transform: none; color: var(--muted); }

        .wq-end { margin-top: 10px; font-size: 7.5px; color: var(--muted-2); letter-spacing: .3px; }

        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; max-width: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

@php
    /* =========================================================
       COMPANY — edit here (or define config/company.php)
       NOTE: this statement originally used the name below, which
       differs from the one on the other documents.
       ========================================================= */
    $co = [
        'name'    => config('company.name', 'RAYSUT MARINE SUPPLY & SERVICES CO. SAOG'),
        'dept'    => 'Credit & Accounts Receivable Department',
        'vat_no'  => config('rmsc.company_vat_no', 'OM1100000001'),
    ];

    /* =========================================================
       LOGO — config('company.logo') → letterhead partial → /public files
       ========================================================= */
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
        } catch (\Throwable $e) {
            $logoUrl = null;
        }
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

    /* ---------- Status pills ---------- */
    $creditStatus = strtoupper($customer->credit_status ?? 'ACTIVE');
    $statusClass  = match (true) {
        in_array($creditStatus, ['ACTIVE', 'GOOD', 'APPROVED'])            => 'ok',
        in_array($creditStatus, ['BLOCKED', 'SUSPENDED', 'ON_HOLD', 'HOLD']) => 'bad',
        in_array($creditStatus, ['REVIEW', 'WATCH', 'PENDING'])            => 'warn',
        default                                                            => 'info',
    };

    /* ---------- Customer ---------- */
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
        <div class="wq">

            {{-- Header: title + company | logo + summary --}}
            <table class="wq-head">
                <tr>
                    <td>
                        <div class="wq-title-bar"></div>
                        <div class="wq-title">Credit Statement</div>
                        <div class="wq-title-tag">Accounts Receivable &middot; Customer Account Statement</div>

                        <div class="wq-biz-name">{{ $co['name'] }}</div>
                        <div class="wq-biz-addr">{{ $co['dept'] }}</div>
                        <div class="wq-biz-addr">Company VAT Identification: {{ $co['vat_no'] }}</div>
                    </td>
                    <td style="width: 200px;">
                        <div class="wq-logo">
                            @if($logoUrl)
                                <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div class="wq-sumbox">
                            <div class="k">Customer Code</div>
                            <div class="qno num">{{ $customer->customer_code }}</div>
                            <div class="tot">Total Outstanding</div>
                            <div class="amt num"><small>OMR</small>{{ number_format($outstandingV, 3) }}</div>
                            <div><span class="wq-pill {{ $statusClass }}">{{ str_replace('_', ' ', $creditStatus) }}</span></div>
                        </div>
                    </td>
                </tr>
            </table>

            <div class="wq-rule"></div>

            {{-- Customer + Credit terms --}}
            <table class="wq-two">
                <tr>
                    <td class="col">
                        <div class="lbl">Customer Master Account:</div>
                        <div class="wq-party-name">{{ $customer->customer_name }}</div>
                        @if($custAddress)
                            <div class="wq-party-line">{{ $custAddress }}</div>
                        @endif
                        <div class="wq-party-line">VAT No: <strong>{{ $customer->vat_number ?? 'N/A' }}</strong></div>
                        <div class="wq-party-line">Phone: {{ $customer->phone ?? 'N/A' }}</div>
                        <div class="wq-party-line">Customer Code: {{ $customer->customer_code }}</div>
                    </td>
                    <td class="col">
                        <div class="lbl">Credit Terms &amp; Limits</div>
                        <table class="wq-meta" style="margin-top: 3px;">
                            <tr><td class="k">Statement Date:</td><td class="v num">{{ now()->format('d-M-Y') }}</td></tr>
                            <tr><td class="k">Credit Limit:</td><td class="v num">OMR {{ number_format($creditLimit, 3) }}</td></tr>
                            <tr><td class="k">Payment Terms:</td><td class="v">Net {{ $termsDays }} ({{ $termsDays }} days)</td></tr>
                            <tr><td class="k">Credit Status:</td><td class="v">{{ str_replace('_', ' ', $creditStatus) }}</td></tr>
                            <tr>
                                <td class="k">Aging Status:</td>
                                <td class="v"><span class="wq-pill {{ $isOverdue ? 'bad' : 'ok' }}" style="margin-top: 0;">{{ $isOverdue ? 'Overdue' : 'Current' }}</span></td>
                            </tr>
                            <tr><td class="k">Open Invoices:</td><td class="v num">{{ $invoiceCount }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            <div style="height: 20px;"></div>

            {{-- Open invoices --}}
            <table class="wq-items">
                <thead>
                    <tr>
                        <th style="width: 22px; text-align:left;">No</th>
                        <th style="text-align:left;">Invoice No</th>
                        <th style="width: 70px;" class="c">Invoice Date</th>
                        <th style="width: 70px;" class="c">Due Date</th>
                        <th style="width: 70px; text-align:left;">Status</th>
                        <th style="width: 80px;" class="r">Total (OMR)</th>
                        <th style="width: 90px;" class="r">Balance Due (OMR)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $i => $inv)
                        <tr>
                            <td class="num">{{ $i + 1 }}</td>
                            <td class="invno">{{ $inv->invoice_no }}</td>
                            <td class="c num">{{ $inv->invoice_date ? $inv->invoice_date->format('d-M-Y') : 'N/A' }}</td>
                            <td class="c num">{{ $inv->due_date ? $inv->due_date->format('d-M-Y') : 'N/A' }}</td>
                            <td>{{ str_replace('_', ' ', $inv->status) }}</td>
                            <td class="r num">{{ number_format((float) ($inv->grand_total ?? 0), 3) }}</td>
                            <td class="r num due">{{ number_format((float) ($inv->balance_due ?? 0), 3) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="c muted" style="padding: 18px;">No open invoices for this customer.</td></tr>
                    @endforelse
                </tbody>
                @if($invoiceCount > 0)
                    <tfoot>
                        <tr>
                            <td colspan="5" class="r">Total</td>
                            <td class="r num">{{ number_format($sumTotal, 3) }}</td>
                            <td class="r num due">{{ number_format($sumDue, 3) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>

            <div style="height: 14px;"></div>

            {{-- Utilisation | totals --}}
            <table class="wq-sum">
                <tr>
                    <td class="left">
                        <div class="lbl">Credit Utilisation</div>
                        <div class="wq-bar"><div style="width: {{ number_format($utilPct, 1, '.', '') }}%;"></div></div>
                        <div class="wq-bar-cap">{{ number_format($utilPct, 1) }}% of the credit limit is currently in use.</div>
                    </td>
                    <td class="right">
                        <table class="wq-tot">
                            <tr class="rule-top"><td class="k">Credit Limit:</td><td class="v num">{{ number_format($creditLimit, 3) }}</td></tr>
                            <tr class="out"><td class="k">Total Outstanding:</td><td class="v num">{{ number_format($outstandingV, 3) }}</td></tr>
                            <tr class="total">
                                <td class="k">Available Credit:</td>
                                <td class="v num"><span class="cur">OMR</span>{{ number_format($availableV, 3) }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- Bottom: notes + thank you + signatures --}}
            <div class="wq-bottom">
                <table>
                    <tr>
                        <td style="width: 56%; padding-right: 16px;" class="wq-terms">
                            <div class="lbl">Notes</div>
                            <ul>
                                <li>All amounts are in Omani Rial (OMR).</li>
                                <li>Payment terms: <strong>{{ $termsDays }} days</strong> from the invoice date.</li>
                                @if($isOverdue)
                                    <li>One or more invoices are overdue; please arrange settlement at the earliest.</li>
                                @endif
                                <li>Please quote the invoice number with every payment.</li>
                            </ul>
                        </td>
                        <td style="width: 44%;" class="wq-thanks">
                            <div class="script">Thank you!</div>
                            <div class="sub">We appreciate your business.</div>
                        </td>
                    </tr>
                </table>

                <table class="wq-sign">
                    <tr>
                        <td>
                            <div class="for">For {{ $co['name'] }}</div>
                            <div class="space"></div>
                            <div class="ln">Credit Control Officer</div>
                        </td>
                        <td>
                            <div class="for">&nbsp;</div>
                            <div class="space"></div>
                            <div class="ln">Finance Director</div>
                        </td>
                    </tr>
                </table>

                <div class="wq-end">
                    This is a computer generated document &bull; System-generated Credit Statement {{ $customer->customer_code }} &bull; Printed {{ now()->format('d M Y, H:i') }}
                </div>
            </div>

        </div>
    </div>
</body>
</html>