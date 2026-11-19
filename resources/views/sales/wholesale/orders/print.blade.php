<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Order - {{ $order->so_no }}</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400&display=swap');

        @page { size: A4; margin: 8mm; }
        html, body { margin: 0; padding: 0; }
        body { background: #F1F5F9; padding: 20px 0 40px; font-family: 'Poppins', 'Tahoma', sans-serif; }

        .toolbar { max-width: 794px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; font-family: 'Poppins', sans-serif; }
        .toolbar a { color: #64748B; text-decoration: none; font-size: 13px; }
        .toolbar button { background: #1E293B; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; font-family: inherit; }

        .sheet { position: relative; max-width: 794px; margin: 0 auto; background: #fff; box-shadow: 0 1px 8px rgba(15,23,42,.12); overflow: hidden; }
        .watermark { position: absolute; top: 42%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 90px; font-weight: 900; letter-spacing: 8px; color: rgba(227,30,36,.10); pointer-events: none; z-index: 0; white-space: nowrap; }

        .wq, .wq * { box-sizing: border-box; font-family: 'Poppins', 'Tahoma', sans-serif; }
        .wq {
            --ink:     #1E293B;
            --soft:    #F8FAFC;
            --line:    #E2E8F0;
            --line-2:  #CBD5E1;
            --muted:   #64748B;
            --muted-2: #94A3B8;
            --accent:  #E31E24;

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
        .wq-biz-addr { font-size: 9.5px; color: #334155; margin-top: 2px; max-width: 300px; }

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
        .wq-items .desc { font-style: italic; font-size: 10px; }
        .wq-items .sku { font-size: 8px; color: var(--muted-2); letter-spacing: .3px; }
        .wq-items .hsn { font-size: 8.5px; word-break: break-all; color: #334155; }
        .wq-items .unit { font-size: 7.5px; color: var(--muted-2); margin-left: 2px; }

        /* ================= TOTALS ================= */
        .wq-sum td.left { width: 50%; padding-right: 16px; }
        .wq-sum td.right { width: 50%; }
        .wq-words { font-style: italic; font-weight: 600; font-size: 9.5px; margin-top: 2px; }
        .wq-tax { margin-top: 10px; }
        .wq-tax th { text-align: left; font-size: 7.5px; font-weight: 700; letter-spacing: .7px; text-transform: uppercase; color: var(--muted-2); padding: 3px; border-bottom: 1px solid var(--line-2); }
        .wq-tax th.r { text-align: right; }
        .wq-tax td { padding: 3px; font-size: 8.5px; border-bottom: 1px solid var(--line); }
        .wq-tax tfoot td { font-weight: 600; border-bottom: 0; border-top: 1px solid var(--line-2); }

        .wq-credit { margin-top: 12px; }
        .wq-credit td { padding: 1.5px 0; font-size: 9px; }
        .wq-credit td.k { color: #334155; font-style: italic; }
        .wq-credit td.v { text-align: right; font-weight: 600; }

        .wq-tot td { padding: 2.5px 0; font-size: 9.5px; }
        .wq-tot td.k { text-align: right; color: #334155; padding-right: 20px; }
        .wq-tot td.v { text-align: right; width: 38%; }
        .wq-tot tr.rule-top td { border-top: 1px solid var(--ink); padding-top: 6px; }
        .wq-tot tr.total td { border-top: 1px solid var(--ink); padding-top: 9px; }
        .wq-tot tr.total td.k { font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--ink); }
        .wq-tot tr.total td.v { font-size: 15px; font-weight: 600; }
        .wq-tot tr.total .cur { font-size: 8.5px; font-weight: 700; letter-spacing: 1px; margin-right: 4px; color: var(--accent); }
        .wq-tot .sm { font-size: 8px; color: var(--muted-2); }

        /* ================= BOTTOM ================= */
        .wq-bottom { padding-top: 18px; }
        .wq-terms ul { margin: 3px 0 0; padding-left: 13px; font-size: 9px; font-style: italic; }
        .wq-terms li { margin-bottom: 1.5px; }
        .wq-notes { white-space: pre-line; font-size: 9px; font-style: italic; margin-top: 4px; }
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
       ========================================================= */
    $co = [
        'name'    => config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => \App\Models\Company::first()?->address
                        ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['order' => $order])->render();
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

    /* ---------- Status pill ---------- */
    $statusRaw   = strtoupper($order->status ?? '');
    $statusLabel = str_replace('_', ' ', $order->status ?? '');
    $statusClass = match (true) {
        in_array($statusRaw, ['APPROVED', 'CONFIRMED', 'DELIVERED', 'COMPLETED', 'INVOICED', 'DISPATCHED']) => 'ok',
        in_array($statusRaw, ['CANCELLED', 'REJECTED', 'VOID'])                                            => 'bad',
        in_array($statusRaw, ['DRAFT', 'PENDING', 'PENDING_APPROVAL', 'PARTIAL'])                          => 'warn',
        default                                                                                            => 'info',
    };

    /* ---------- Reference data ---------- */
    $cust      = $order->customer;
    $orderDate = $order->order_date ?? $order->created_at ?? now();
    $datedStr  = $orderDate->format('d-M-Y');
    $termsDays = (int) ($order->payment_terms_days ?? 0);

    $custAddress = trim(implode(', ', array_filter([
        $cust?->address,
        $cust?->city,
        'Sultanate of Oman',
    ])));
    $billTo = [
        'name'    => $cust?->customer_name ?? 'N/A',
        'address' => $custAddress,
        'vat_no'  => $cust?->vat_number ?? 'NOT REGISTERED',
        'phone'   => $cust?->phone ?? 'N/A',
        'code'    => $cust?->customer_code ?? 'N/A',
    ];

    $customerOutstanding = $cust ? (float) app(\App\Services\CreditService::class)->getOutstandingBalance($cust) : 0.0;
    $creditLimit         = (float) ($cust?->getEffectiveCreditLimit() ?? 0);

    /* ---------- Tax groups + calculated subtotal ---------- */
    $taxGroups = [];
    $calcSubtotal = 0.0;
    foreach ($order->items as $it) {
        $q  = (float) ($it->quantity ?? 0.0);
        $up = (float) ($it->unit_price ?? 0.0);
        $lt = $q * $up;
        $calcSubtotal += $lt;
        $vr = (float) ($it->vat_rate ?? 0.0);
        $va = (float) ($it->vat_amount ?? 0.0);
        $hs = $it->product?->hs_code ?? ($it->product?->sku_code ?? '-');
        $key = $hs . '_' . $vr;
        if (!isset($taxGroups[$key])) {
            $taxGroups[$key] = ['hsn' => $hs, 'rate' => $vr, 'taxable' => 0.0, 'vat_amount' => 0.0];
        }
        $taxGroups[$key]['taxable']    += $lt;
        $taxGroups[$key]['vat_amount'] += $va;
    }
    $taxTotalTaxable = array_sum(array_column($taxGroups, 'taxable'));
    $taxTotalVat     = array_sum(array_column($taxGroups, 'vat_amount'));

    /* ---------- Totals ---------- */
    $subtotal         = (float) ($order->subtotal ?? $calcSubtotal);
    $packingCharge    = (float) ($order->packing_charge ?? 0.0);
    $packingVatRate   = (float) ($order->packing_vat_rate ?? 5.0);
    $packingVatAmount = (float) ($order->packing_vat_amount ?? 0.0);
    $vatTotal         = (float) ($order->vat_total ?? 0.0);
    $grandTotal       = (float) ($order->grand_total ?? 0.0);
    $itemsVat         = max(0.0, $vatTotal - $packingVatAmount);

    /* ---------- Total in words (pure PHP, no intl) ---------- */
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
             'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $toWords = function (int $n) use (&$toWords, $ones, $tens): string {
        if ($n < 20)   return $ones[$n];
        if ($n < 100)  return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        if ($n < 1000) return trim($ones[intdiv($n, 100)] . ' Hundred ' . ($n % 100 ? $toWords($n % 100) : ''));
        foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand'] as $v => $name) {
            if ($n >= $v) {
                return trim($toWords(intdiv($n, $v)) . ' ' . $name . ' ' . ($n % $v ? $toWords($n % $v) : ''));
            }
        }
        return '';
    };
    $rials = (int) floor($grandTotal);
    $baisa = (int) round(($grandTotal - $rials) * 1000);
    if ($baisa >= 1000) { $rials++; $baisa -= 1000; }
    $amountInWords = 'Omani Rial ' . ($rials > 0 ? $toWords($rials) : 'Zero')
        . ($baisa > 0 ? ' and ' . $toWords($baisa) . ' Baisa' : '') . ' Only';
@endphp

    <div class="no-print toolbar">
        @if(Route::has('wholesale.orders.show'))
            <a href="{{ route('wholesale.orders.show', $order->order_id) }}">&larr; Back to Order Details</a>
        @else
            <span></span>
        @endif
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="sheet">
        @if(in_array($statusRaw, ['DRAFT', 'CANCELLED', 'REJECTED', 'VOID']))
            <div class="watermark">{{ $statusLabel }}</div>
        @endif

        <div class="wq">

            {{-- Header: title + company name/address | logo + summary --}}
            <table class="wq-head">
                <tr>
                    <td>
                        <div class="wq-title-bar"></div>
                        <div class="wq-title">SALES ORDER</div>
                        <div class="wq-title-tag">Wholesale &middot; Order Confirmation</div>

                        <div class="wq-biz-name">{{ $co['name'] }}</div>
                        <div class="wq-biz-addr">{{ $co['address'] }}</div>
                    </td>
                    <td style="width: 200px;">
                        <div class="wq-logo">
                            @if($logoUrl)
                                <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div class="wq-sumbox">
                            <div class="k">Sales Order No.</div>
                            <div class="qno num">{{ $order->so_no }}</div>
                            <div class="tot">Total Amount</div>
                            <div class="amt num"><small>OMR</small>{{ number_format($grandTotal, 3) }}</div>
                            <div><span class="wq-pill {{ $statusClass }}">{{ $statusLabel }}</span></div>
                        </div>
                    </td>
                </tr>
            </table>

            <div class="wq-rule"></div>

            {{-- Customer + Order meta --}}
            <table class="wq-two">
                <tr>
                    <td class="col">
                        <div class="lbl">Customer:</div>
                        <div class="wq-party-name">{{ $billTo['name'] }}</div>
                        <div class="wq-party-line">{{ $billTo['address'] }}</div>
                        <div class="wq-party-line">VAT No: <strong>{{ $billTo['vat_no'] }}</strong></div>
                        <div class="wq-party-line">Phone: {{ $billTo['phone'] }}</div>
                        <div class="wq-party-line">Customer Code: {{ $billTo['code'] }}</div>
                    </td>
                    <td class="col">
                        <div class="lbl">Sales Order #{{ $order->so_no }}</div>
                        <table class="wq-meta" style="margin-top: 3px;">
                            <tr><td class="k">Order Date:</td><td class="v num">{{ $datedStr }}</td></tr>
                            <tr><td class="k">Payment Terms:</td><td class="v">Net {{ $termsDays }} ({{ $termsDays }} days)</td></tr>
                            <tr><td class="k">Fulfillment Hub:</td><td class="v">{{ $order->warehouse?->warehouse_name ?? 'Domestic Depot' }}</td></tr>
                            <tr><td class="k">Branch:</td><td class="v">{{ $order->branch?->branch_name ?? 'Salalah HQ' }}</td></tr>
                            <tr><td class="k">Issued by:</td><td class="v">{{ $order->creator?->full_name ?? 'Authorized Officer' }}</td></tr>
                            <tr><td class="k">Status:</td><td class="v">{{ $statusLabel }}</td></tr>
                            <tr><td class="k">Other References:</td><td class="v">-</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            <div style="height: 20px;"></div>

            {{-- Items --}}
            <table class="wq-items">
                <thead>
                    <tr>
                        <th style="width: 22px; text-align:left;">No</th>
                        <th style="text-align:left;">Description</th>
                        <th style="width: 66px;" class="c">HSN/SAC</th>
                        <th style="width: 62px;" class="r">Qty</th>
                        <th style="width: 54px;" class="r">Rate</th>
                        <th style="width: 40px;" class="r">VAT %</th>
                        <th style="width: 52px;" class="r">VAT Amt</th>
                        <th style="width: 64px;" class="r">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($order->items as $i => $item)
                        @php
                            $qty         = (float) ($item->quantity ?? 0.0);
                            $unitPrice   = (float) ($item->unit_price ?? 0.0);
                            $lineTaxable = $qty * $unitPrice;
                            $vatRate     = (float) ($item->vat_rate ?? 0.0);
                            $vatAmount   = (float) ($item->vat_amount ?? 0.0);
                            $hsn         = $item->product?->hs_code ?? ($item->product?->sku_code ?? '-');
                            $uom         = $item->uom?->uom_code ?? ($item->product?->uom?->uom_code ?? 'PCS');
                        @endphp
                        <tr>
                            <td class="num">{{ $i + 1 }}</td>
                            <td>
                                <div class="desc">{{ $item->product?->product_name ?? 'N/A' }}</div>
                                <div class="sku">SKU: {{ $item->product?->sku_code ?? '-' }}</div>
                            </td>
                            <td class="c hsn">{{ $hsn }}</td>
                            <td class="r num">{{ number_format($qty, 2) }}<span class="unit">{{ $uom }}</span></td>
                            <td class="r num">{{ number_format($unitPrice, 3) }}</td>
                            <td class="r num">{{ number_format($vatRate, 1) }}%</td>
                            <td class="r num">{{ number_format($vatAmount, 3) }}</td>
                            <td class="r num b">{{ number_format($lineTaxable, 3) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="c muted" style="padding: 18px;">No order items recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <div style="height: 14px;"></div>

            {{-- Words + tax summary + credit | totals --}}
            <table class="wq-sum">
                <tr>
                    <td class="left">
                        <div class="lbl">Total In Words</div>
                        <div class="wq-words">{{ $amountInWords }}</div>

                        <table class="wq-tax">
                            <thead>
                                <tr>
                                    <th>HSN/SAC</th>
                                    <th class="r">Taxable</th>
                                    <th class="r">VAT %</th>
                                    <th class="r">VAT</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($taxGroups as $g)
                                    <tr>
                                        <td style="word-break: break-all;">{{ $g['hsn'] }}</td>
                                        <td class="r num">{{ number_format($g['taxable'], 3) }}</td>
                                        <td class="r num">{{ number_format($g['rate'], 1) }}%</td>
                                        <td class="r num">{{ number_format($g['vat_amount'], 3) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td class="r num">{{ number_format($taxTotalTaxable, 3) }}</td>
                                    <td></td>
                                    <td class="r num">{{ number_format($taxTotalVat, 3) }}</td>
                                </tr>
                            </tfoot>
                        </table>

                        <div class="wq-credit">
                            <div class="lbl">Credit Position</div>
                            <table style="margin-top: 2px;">
                                <tr><td class="k">Credit Limit:</td><td class="v num">OMR {{ number_format($creditLimit, 3) }}</td></tr>
                                <tr><td class="k">Outstanding:</td><td class="v num">OMR {{ number_format($customerOutstanding, 3) }}</td></tr>
                            </table>
                        </div>
                    </td>
                    <td class="right">
                        <table class="wq-tot">
                            <tr class="rule-top"><td class="k">Sub Total:</td><td class="v num">{{ number_format($subtotal, 3) }}</td></tr>
                            <tr><td class="k">Packing Charge:</td><td class="v num">{{ number_format($packingCharge, 3) }}</td></tr>
                            <tr><td class="k">VAT on Items:</td><td class="v num">{{ number_format($itemsVat, 3) }}</td></tr>
                            <tr>
                                <td class="k">VAT on Packing <span class="sm">({{ number_format($packingVatRate, 1) }}%)</span>:</td>
                                <td class="v num">{{ number_format($packingVatAmount, 3) }}</td>
                            </tr>
                            <tr><td class="k b">Total VAT:</td><td class="v num b">{{ number_format($vatTotal, 3) }}</td></tr>
                            <tr class="total">
                                <td class="k">Total:</td>
                                <td class="v num"><span class="cur">OMR</span>{{ number_format($grandTotal, 3) }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- Bottom: terms + thank you + signatures --}}
            <div class="wq-bottom">
                <table>
                    <tr>
                        <td style="width: 56%; padding-right: 16px;" class="wq-terms">
                            <div class="lbl">Terms &amp; Conditions</div>
                            <ul>
                                <li>Payment terms: <strong>{{ $termsDays }} days</strong> from the invoice date.</li>
                                <li>All amounts are in Omani Rial (OMR); VAT is shown per line.</li>
                                <li>This sales order is not a tax invoice; the invoice is issued on dispatch.</li>
                            </ul>
                            @if(!empty($order->notes))
                                <div class="wq-notes"><strong>Order Instructions / Notes:</strong> {{ $order->notes }}</div>
                            @endif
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
                            <div class="ln">Issued By<span>{{ $order->creator?->full_name ?? 'Authorized Officer' }}</span></div>
                        </td>
                        <td>
                            <div class="for">&nbsp;</div>
                            <div class="space"></div>
                            <div class="ln">Customer Confirmation &amp; Stamp<span>Date:</span></div>
                        </td>
                    </tr>
                </table>

                <div class="wq-end">
                    This is a computer generated document &bull; System-generated Sales Order {{ $order->so_no }} &bull; Printed {{ now()->format('d M Y, H:i') }}
                </div>
            </div>

        </div>
    </div>
</body>
</html>