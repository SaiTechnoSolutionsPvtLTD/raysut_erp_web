<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Order - {{ $order->so_no }}</title>
    <style>
        @page { size: A4; margin: 8mm; }
        html, body { margin: 0; padding: 0; }
        body { background: #F1F5F9; padding: 20px 0 40px; font-family: Arial, Helvetica, sans-serif; }

        .toolbar { max-width: 794px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; font-family: Arial, Helvetica, sans-serif; }
        .toolbar a { color: #64748B; text-decoration: none; font-size: 13px; }
        .toolbar button { background: #1E293B; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; font-family: inherit; }

        .sheet { position: relative; max-width: 794px; margin: 0 auto; background: #fff; box-shadow: 0 1px 8px rgba(15,23,42,.12); overflow: hidden; }
        .watermark { position: absolute; top: 42%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 90px; font-weight: 900; letter-spacing: 8px; color: rgba(227,30,36,.10); pointer-events: none; z-index: 0; white-space: nowrap; }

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
        .lnc-parties > tbody > tr > td { padding: 6px 8px; }
        .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
        .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 1px; }

        .lnc-items { border: 1px solid #000; border-top: 0; }
        .lnc-items th { border: 1px solid #000; padding: 4px 3px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: middle; }
        .lnc-items thead tr:first-child th { border-top: 0; }
        .lnc-items thead th:first-child { border-left: 0; }
        .lnc-items thead th:last-child  { border-right: 0; }
        .lnc-items tbody td { padding: 3.5px 4px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
        .lnc-items tbody td:first-child { border-left: 0; }
        .lnc-items tbody td:last-child  { border-right: 0; }
        .lnc-items tbody tr.fill td { height: 120px; }
        .lnc-items tfoot td { border-top: 1px solid #000; padding: 4px; font-weight: 700; font-size: 9px; }
        .lnc-items tr { page-break-inside: avoid; }
        .lnc-items .sub { font-size: 7.5px; color: #444; }

        .lnc-sum { border: 1px solid #000; border-top: 0; }
        .lnc-sum > tbody > tr > td { padding: 0; }
        .lnc-sum > tbody > tr > td.left  { width: 62%; border-right: 1px solid #000; padding: 6px 8px; }
        .lnc-sum > tbody > tr > td.right { width: 38%; }
        .lnc-words-hd { font-weight: 700; font-size: 8.5px; }
        .lnc-words { font-weight: 700; font-size: 9.5px; margin: 2px 0 10px; }
        .lnc-tax th, .lnc-tax td { border: 1px solid #000; padding: 3px 4px; font-size: 8.5px; text-align: center; }
        .lnc-tax th { font-weight: 700; }
        .lnc-tax td.r { text-align: right; }
        .lnc-tax tfoot td { font-weight: 700; }
        .lnc-tax-words { margin-top: 6px; font-size: 8.5px; font-weight: 700; }
        .lnc-credit { margin-top: 10px; }
        .lnc-credit .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 2px; }
        .lnc-credit td { padding: 1.5px 0; font-size: 8.5px; }
        .lnc-credit td.v { text-align: right; font-weight: 700; }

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
    $co = [
        'name'    => config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => \App\Models\Company::first()?->address
                        ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
        'vat_no'  => config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
        'phone'   => config('company.phone', ''),
        'email'   => config('company.email', ''),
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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['order' => $order])->render();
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

    /* ---------- Reference data ---------- */
    $statusRaw   = strtoupper($order->status ?? '');
    $statusLabel = str_replace('_', ' ', $order->status ?? '');
    $cust        = $order->customer;
    $orderDate   = $order->order_date ?? $order->created_at ?? now();
    $datedStr    = $orderDate->format('d/m/Y');
    $termsDays   = (int) ($order->payment_terms_days ?? 0);
    $termsLabel  = $termsDays > 0 ? ('Net ' . $termsDays . ' days') : 'Cash';
    $issuedBy    = $order->creator?->full_name ?? 'Authorized Officer';

    $custAddress = trim(implode(', ', array_filter([$cust?->address, $cust?->city, 'Sultanate of Oman'])));
    $billTo = [
        'name'    => $cust?->customer_name ?? 'N/A',
        'address' => $custAddress,
        'vat_no'  => $cust?->vat_number ?? 'NOT REGISTERED',
        'phone'   => $cust?->phone ?? 'N/A',
        'code'    => $cust?->customer_code ?? 'N/A',
    ];

    $customerOutstanding = $cust ? (float) app(\App\Services\CreditService::class)->getOutstandingBalance($cust) : 0.0;
    $creditLimit         = (float) ($cust?->getEffectiveCreditLimit() ?? 0);

    /* ---------- Tax groups + totals ---------- */
    $taxGroups = [];
    $calcSubtotal = 0.0;
    $totalQty = 0.0;
    foreach ($order->items as $it) {
        $q  = (float) ($it->quantity ?? 0.0);
        $up = (float) ($it->unit_price ?? 0.0);
        $lt = $q * $up;
        $calcSubtotal += $lt;
        $totalQty     += $q;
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
    $taxTotalVat = array_sum(array_column($taxGroups, 'vat_amount'));

    $subtotal         = (float) ($order->subtotal ?? $calcSubtotal);
    $packingCharge    = (float) ($order->packing_charge ?? 0.0);
    $packingVatRate   = (float) ($order->packing_vat_rate ?? 5.0);
    $packingVatAmount = (float) ($order->packing_vat_amount ?? 0.0);
    $vatTotal         = (float) ($order->vat_total ?? 0.0);
    $grandTotal       = (float) ($order->grand_total ?? 0.0);
    $itemsVat         = max(0.0, $vatTotal - $packingVatAmount);
    $totalTaxable     = $subtotal + $packingCharge;

    /* ---------- Amount in words ---------- */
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
    $moneyWords = function (float $amt) use ($toWords): string {
        $rials = (int) floor($amt);
        $baisa = (int) round(($amt - $rials) * 1000);
        if ($baisa >= 1000) { $rials++; $baisa -= 1000; }
        return 'OMR ' . ($rials > 0 ? $toWords($rials) : 'Zero')
            . ($baisa > 0 ? ' and ' . $toWords($baisa) . ' Baisa' : '') . ' Only';
    };
    $amountInWords = $moneyWords($grandTotal);
    $taxInWords    = $moneyWords($taxTotalVat + $packingVatAmount);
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

        <div class="lnc">

            {{-- ===== Header ===== --}}
            <table class="lnc-head box">
                <tr>
                    <td>
                        <div class="lnc-co-name">{{ $co['name'] }}</div>
                        <div class="lnc-co-line">{{ $co['address'] }}</div>
                      
                        @if($co['phone'])<div class="lnc-co-line">Phone: {{ $co['phone'] }}</div>@endif
                        @if($co['email'])<div class="lnc-co-line">Email: {{ $co['email'] }}</div>@endif
                    </td>
                    <td class="lnc-logo" style="width: 190px;">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                        @endif
                    </td>
                </tr>
            </table>

            <div class="lnc-title">SALES ORDER</div>

            {{-- ===== Meta grid ===== --}}
            <table class="lnc-meta">
                <tr>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Sales Order No.</td><td class="v">{{ $order->so_no }}</td></tr>
                            <tr><td class="k">Branch</td><td class="v">{{ $order->branch?->branch_name ?? 'Salalah HQ' }}</td></tr>
                            <tr><td class="k">Fulfillment Hub</td><td class="v">{{ $order->warehouse?->warehouse_name ?? 'Domestic Depot' }}</td></tr>
                            <tr><td class="k">Issued by</td><td class="v">{{ $issuedBy }}</td></tr>
                        </table>
                    </td>
                    <td>
                        <table class="lnc-kv">
                            <tr><td class="k">Dated</td><td class="v num">{{ $datedStr }}</td></tr>
                            <tr><td class="k">Mode/Terms of Payment</td><td class="v">{{ $termsLabel }}</td></tr>
                            <tr><td class="k">Other References</td><td class="v">-</td></tr>
                            <tr><td class="k">Status</td><td class="v">{{ strtoupper($statusLabel ?: '-') }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Buyer ===== --}}
            <table class="lnc-parties">
                <tr>
                    <td>
                        <div class="hd">Buyer (Customer)</div>
                        <div class="nm">{{ $billTo['name'] }}</div>
                        <div>{{ $billTo['address'] }}</div>
                        <div>VAT No: {{ $billTo['vat_no'] }}</div>
                        <div>Phone: {{ $billTo['phone'] }}</div>
                        <div>Customer Code: {{ $billTo['code'] }}</div>
                    </td>
                </tr>
            </table>

            {{-- ===== Items ===== --}}
            <table class="lnc-items">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 26px;">Sl<br>No.</th>
                        <th rowspan="2">Description of Goods</th>
                        <th rowspan="2" style="width: 62px;">HSN/SAC</th>
                        <th colspan="2">Rates</th>
                        <th rowspan="2" style="width: 36px;">per</th>
                        <th rowspan="2" style="width: 52px;">Quantity</th>
                        <th rowspan="2" style="width: 70px;">Amount</th>
                    </tr>
                    <tr>
                        <th style="width: 60px;">Rate<br>(incl. of Tax)</th>
                        <th style="width: 52px;">Rate</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($order->items as $i => $item)
                        @php
                            $qty         = (float) ($item->quantity ?? 0.0);
                            $unitPrice   = (float) ($item->unit_price ?? 0.0);
                            $vatRate     = (float) ($item->vat_rate ?? 0.0);
                            $lineTaxable = $qty * $unitPrice;
                            $rateIncl    = $unitPrice * (1 + $vatRate / 100);
                            $hsn         = $item->product?->hs_code ?? ($item->product?->sku_code ?? '-');
                            $uom         = strtolower($item->uom?->uom_code ?? ($item->product?->uom?->uom_code ?? 'pcs'));
                        @endphp
                        <tr>
                            <td class="num">{{ $i + 1 }}</td>
                            <td>
                                {{ $item->product?->product_name ?? 'N/A' }}
                            </td>
                            <td class="c" style="word-break: break-all;">{{ $hsn }}</td>
                            <td class="r num">{{ number_format($rateIncl, 3) }}</td>
                            <td class="r num">{{ number_format($unitPrice, 3) }}</td>
                            <td class="c">{{ $uom }}</td>
                            <td class="r num">{{ number_format((int)round($qty), 0) }}</td>
                            <td class="r num">{{ number_format($lineTaxable, 3) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="c" style="padding: 16px;">No order items recorded.</td></tr>
                    @endforelse
                    <tr class="fill"><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="r">Total</td>
                        <td class="r num">{{ number_format((int)round($totalQty), 0) }}</td>
                        <td class="r num">{{ number_format($calcSubtotal, 3) }}</td>
                    </tr>
                </tfoot>
            </table>

            {{-- ===== Other Charges (directly after items) ===== --}}
            @if($packingCharge > 0)
            <table class="lnc-items" style="border-top: 0; margin-top: -1px;">
                <thead>
                    <tr>
                        <th colspan="5" style="text-align: left; background: #E5E5E5; padding: 3px 6px;">Other Charges</th>
                        <th style="width: 36px;">per</th>
                        <th style="width: 52px;">VAT Rate</th>
                        <th style="width: 70px;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="5" class="b">Packing charge</td>
                        <td class="c">LS</td>
                        <td class="c num">{{ number_format($packingVatRate, 1) }}%</td>
                        <td class="r num">{{ number_format($packingCharge, 3) }}</td>
                    </tr>
                </tbody>
            </table>
            @endif

            {{-- ===== Words + tax summary + credit | totals ===== --}}
            <table class="lnc-sum">
                <tr>
                    <td class="left">
                        <div class="lnc-words-hd">Amount Chargeable (in words)</div>
                        <div class="lnc-words">{{ $amountInWords }}</div>

                        <table class="lnc-tax">
                            <thead>
                                <tr><th>HSN/SAC</th><th>Taxable Value</th><th>VAT Rate</th><th>VAT Amount</th></tr>
                            </thead>
                            <tbody>
                                @foreach($taxGroups as $g)
                                    <tr>
                                        <td style="word-break: break-all;">{{ $g['hsn'] }}</td>
                                        <td class="r num">{{ number_format($g['taxable'], 3) }}</td>
                                        <td class="num">{{ number_format($g['rate'], 1) }}%</td>
                                        <td class="r num">{{ number_format($g['vat_amount'], 3) }}</td>
                                    </tr>
                                @endforeach
                                @if($packingCharge > 0)
                                    <tr>
                                        <td>Packing</td>
                                        <td class="r num">{{ number_format($packingCharge, 3) }}</td>
                                        <td class="num">{{ number_format($packingVatRate, 1) }}%</td>
                                        <td class="r num">{{ number_format($packingVatAmount, 3) }}</td>
                                    </tr>
                                @endif
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td class="r num">{{ number_format($totalTaxable, 3) }}</td>
                                    <td></td>
                                    <td class="r num">{{ number_format($vatTotal, 3) }}</td>
                                </tr>
                            </tfoot>
                        </table>

                        <div class="lnc-tax-words">Total VAT amount (in words): {{ $taxInWords }}</div>

                        <div class="lnc-credit">
                            <div class="hd">Credit Position</div>
                            <table>
                                <tr><td>Credit Limit</td><td class="v num">OMR {{ number_format($creditLimit, 3) }}</td></tr>
                                <tr><td>Outstanding</td><td class="v num">OMR {{ number_format($customerOutstanding, 3) }}</td></tr>
                            </table>
                        </div>
                    </td>
                    <td class="right">
                        <table class="lnc-tot">
                            <tr><td class="k">Subtotal (products)</td><td class="v num">{{ number_format($subtotal, 3) }}</td></tr>
                            @if($packingCharge > 0)
                                <tr><td class="k">Other Charges (Packing)</td><td class="v num">{{ number_format($packingCharge, 3) }}</td></tr>
                            @endif
                            <tr><td class="k">Total Taxable Value</td><td class="v num">{{ number_format($totalTaxable, 3) }}</td></tr>
                            <tr><td class="k">Output VAT (Items)</td><td class="v num">{{ number_format($itemsVat, 3) }}</td></tr>
                            @if($packingVatAmount > 0)
                                <tr><td class="k">Output VAT (Packing {{ number_format($packingVatRate, 1) }}%)</td><td class="v num">{{ number_format($packingVatAmount, 3) }}</td></tr>
                            @endif
                            <tr><td class="k">VAT</td><td class="v num">{{ number_format($vatTotal, 3) }}</td></tr>
                            <tr class="grand"><td class="k">Grand Total</td><td class="v num">OMR {{ number_format($grandTotal, 3) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- ===== Terms ===== --}}
            <div class="lnc-terms">
                <div class="hd">TERMS &amp; CONDITIONS:</div>
                <ul>
                    <li>Payment terms: <strong>{{ $termsDays }} days</strong> from the invoice date.</li>
                    <li>All amounts are in Omani Rial (OMR); VAT is shown per line.</li>
                    <li>This sales order is not a tax invoice; the invoice is issued on dispatch.</li>
                </ul>
                @if(!empty($order->notes))
                    <div style="margin-top: 4px; white-space: pre-line;"><strong>Order Instructions / Notes:</strong> {{ $order->notes }}</div>
                @endif
            </div>

            {{-- ===== Signatures ===== --}}
            <table class="lnc-decl">
                <tr>
                    <td>
                        <div class="for">For {{ $co['name'] }}</div>
                        <div class="ln">Issued By<span>{{ $issuedBy }}</span></div>
                    </td>
                    <td>
                        <div class="for">&nbsp;</div>
                        <div class="ln">Customer Confirmation &amp; Stamp<span>Date:</span></div>
                    </td>
                </tr>
            </table>

            <div class="lnc-foot">This is a Computer Generated Sales Order &bull; {{ $order->so_no }} &bull; Printed {{ now()->format('d M Y, H:i') }}</div>

        </div>
    </div>
</body>
</html>