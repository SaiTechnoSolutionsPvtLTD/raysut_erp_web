@extends('sales.wholesale.print.layout')

@section('title', 'Tax Invoice - ' . $invoice->invoice_no)

@section('back_button')
    @if(Route::has('wholesale.invoices.show'))
        <a href="{{ route('wholesale.invoices.show', $invoice->invoice_id) }}">&larr; Back to Invoice Details</a>
    @endif
@endsection

@section('watermark')
    @if(in_array(strtoupper($invoice->status ?? ''), ['DRAFT', 'CANCELLED', 'VOID']))
        <div class="watermark">{{ strtoupper($invoice->status) }}</div>
    @endif
@endsection

@section('content')

<style>
    /* Remove layout's grey/blue backdrop around the sheet */
    html, body, *:has(.lnc) { background: #fff !important; min-height: 0 !important; height: auto !important; }
    @media print { html, body, *:has(.lnc) { background: #fff !important; } }
    .lnc, .lnc * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    .lnc {
        font-size: 9px; line-height: 1.35; color: #000; background: #fff;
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
    .lnc .nb-top { border-top: 0; }

    /* Header */
    .lnc-head td { padding: 8px 10px; }
    .lnc-co-name { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
    .lnc-co-line { font-size: 8.5px; line-height: 1.45; }
    .lnc-logo { text-align: right; vertical-align: middle; }
    .lnc-logo img { max-width: 150px; max-height: 70px; }

    /* Title */
    .lnc-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center;
                 font-size: 13px; font-weight: 700; padding: 6px 0; }

    /* Meta grid */
    .lnc-meta { border: 1px solid #000; border-top: 0; }
    .lnc-meta > tbody > tr > td { width: 50%; padding: 0; }
    .lnc-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-kv td { padding: 2.2px 8px; font-size: 8.5px; }
    .lnc-kv td.k { width: 48%; }
    .lnc-kv td.v { font-weight: 700; }

    /* Parties */
    .lnc-parties { border: 1px solid #000; border-top: 0; }
    .lnc-parties > tbody > tr > td { width: 50%; padding: 6px 8px; min-height: 80px; }
    .lnc-parties > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
    .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 1px; }

    /* Items */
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

    /* Words + tax + totals */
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

    .lnc-tot td { padding: 2.5px 8px; font-size: 8.5px; }
    .lnc-tot td.k { text-align: left; }
    .lnc-tot td.v { text-align: right; }
    .lnc-tot tr.grand td { border-top: 1px solid #000; font-weight: 700; font-size: 10.5px; padding-top: 6px; padding-bottom: 6px; }
    .lnc-tot tr.paid td { color: #166534; }
    .lnc-tot tr.due td { font-weight: 700; border-top: 1px solid #000; }
    .lnc-tot tr.outs td { font-size: 8px; }

    /* Bottom */
    .lnc-bank { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
    .lnc-bank .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
    .lnc-bank td { font-size: 8.5px; padding: 1px 0; }
    .lnc-decl { border: 1px solid #000; border-top: 0; }
    .lnc-decl td { padding: 6px 8px; font-size: 8px; }
    .lnc-decl td.sig { text-align: right; vertical-align: bottom; width: 34%; font-weight: 700; font-size: 9px; padding-top: 34px; }
    .lnc-decl .hd { font-weight: 700; font-size: 8.5px; }
    .lnc-foot { text-align: center; font-size: 8px; margin-top: 6px; }

    .lnc-pill { display: inline-block; padding: 0 8px; border: 1px solid #000; font-size: 8px; font-weight: 700; text-transform: uppercase; margin-top: 4px; }
</style>

@php
    /* ---------- Company ---------- */
    $co = [
        'name'    => config('company.name',    'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
        'vat_no'  => config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
        'phone'   => config('company.phone', ''),
        'email'   => config('company.email', ''),
    ];
    $bank = [
        'name'    => config('company.bank.name',    ''),
        'branch'  => config('company.bank.branch',  ''),
        'account' => config('company.bank.account', ''),
        'iban'    => config('company.bank.iban',    ''),
        'swift'   => config('company.bank.swift',   ''),
    ];
    $hasBank = collect($bank)->filter()->isNotEmpty();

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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['invoice' => $invoice])->render();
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

    /* ---------- Dates / terms ---------- */
    $datedStr   = $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : now()->format('d/m/Y');
    $dueStr     = $invoice->due_date ? $invoice->due_date->format('d/m/Y') : '-';
    $dnDateStr  = $invoice->deliveryNote?->dispatched_at ? $invoice->deliveryNote->dispatched_at->format('d/m/Y') : '-';
    $soDateStr  = $invoice->salesOrder?->order_date ?? null;
    $soDateStr  = $soDateStr ? \Carbon\Carbon::parse($soDateStr)->format('d/m/Y') : '-';
    $termsDays  = (int) ($invoice->payment_terms_days ?? 0);
    $termsLabel = $termsDays > 0 ? ('Net ' . $termsDays . ' days') : 'Cash';

    /* ---------- Customer ---------- */
    $cust = $invoice->customer;
    $custAddress = trim(implode(', ', array_filter([$cust?->address, $cust?->city, 'Sultanate of Oman'])));
    $billTo = [
        'name'    => $cust?->customer_name ?? 'N/A',
        'address' => $custAddress,
        'vat_no'  => $cust?->vat_number ?? 'NOT REGISTERED',
        'phone'   => $cust?->phone ?? 'N/A',
        'code'    => $cust?->customer_code ?? 'N/A',
    ];
    $shipTo = $billTo;

    /* ---------- Tax groups + totals ---------- */
    $taxGroups = [];
    $calcSubtotal = 0.0;
    $totalQty = 0.0;
    foreach ($invoice->items as $it) {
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
    $taxTotalTaxable = array_sum(array_column($taxGroups, 'taxable'));
    $taxTotalVat     = array_sum(array_column($taxGroups, 'vat_amount'));

    $subtotal         = (float) ($invoice->subtotal ?? $calcSubtotal);
    $packingCharge    = (float) ($invoice->packing_charge ?? 0.0);
    $packingVatRate   = (float) ($invoice->packing_vat_rate ?? 5.0);
    $packingVatAmount = (float) ($invoice->packing_vat_amount ?? 0.0);
    $vatTotal         = (float) ($invoice->vat_total ?? 0.0);
    $grandTotal       = (float) ($invoice->grand_total ?? 0.0);
    $amountPaid       = (float) ($invoice->amount_paid ?? 0.0);
    $creditedAmount   = (float) ($invoice->credited_amount ?? 0.0);
    $balanceDue       = max(0.0, $grandTotal - $amountPaid - $creditedAmount);
    $itemsVat         = max(0.0, $vatTotal - $packingVatAmount);
    $totalTaxable     = $subtotal + $packingCharge;
    $customerOutstanding = $invoice->customer
        ? (float) app(\App\Services\CreditService::class)->getOutstandingBalance($invoice->customer)
        : 0.0;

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

<div class="lnc">

    {{-- ===== Header ===== --}}
    <table class="lnc-head box">
        <tr>
            <td>
                <div class="lnc-co-name">{{ $co['name'] }}</div>
                <div class="lnc-co-line">{{ $co['address'] }}</div>
                <div class="lnc-co-line">VAT No: {{ $co['vat_no'] }}</div>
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

    <div class="lnc-title">TAX INVOICE <span style="font-weight:400;">&middot; فاتورة ضريبية</span></div>

    {{-- ===== Meta grid ===== --}}
    <table class="lnc-meta">
        <tr>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Invoice No.</td><td class="v">{{ $invoice->invoice_no }}</td></tr>
                    <tr><td class="k">Delivery Note</td><td class="v">{{ $invoice->deliveryNote?->dn_no ?? '-' }}</td></tr>
                    <tr><td class="k">Reference No. &amp; Date</td><td class="v">{{ $invoice->salesOrder?->so_no ?? '-' }}</td></tr>
                    <tr><td class="k">Buyer's Order No.</td><td class="v">-</td></tr>
                    <tr><td class="k">Dispatch Doc No.</td><td class="v">{{ $invoice->deliveryNote?->dn_no ?? '-' }}</td></tr>
                    <tr><td class="k">Dispatched through</td><td class="v">{{ $invoice->deliveryNote?->driver_name ?? '-' }}</td></tr>
                    <tr><td class="k">Bill of lading/LR-RR No.</td><td class="v">-</td></tr>
                    <tr><td class="k">Terms of Delivery</td><td class="v">E &amp; O.E</td></tr>
                </table>
            </td>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Dated</td><td class="v num">{{ $datedStr }}</td></tr>
                    <tr><td class="k">Mode/Terms of Payment</td><td class="v">{{ $termsLabel }}</td></tr>
                    <tr><td class="k">Other References</td><td class="v">-</td></tr>
                    <tr><td class="k">Due Date</td><td class="v num">{{ $dueStr }}</td></tr>
                    <tr><td class="k">Delivery Note Date</td><td class="v num">{{ $dnDateStr }}</td></tr>
                    <tr><td class="k">Destination</td><td class="v">{{ $invoice->branch?->branch_name ?? '-' }}</td></tr>
                    <tr><td class="k">Motor vehicle No.</td><td class="v">{{ $invoice->deliveryNote?->vehicle_no ?? '-' }}</td></tr>
                    <tr><td class="k">Status</td><td class="v">{{ strtoupper($invoice->status ?? '-') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Consignee / Buyer ===== --}}
    <table class="lnc-parties">
        <tr>
            <td>
                <div class="hd">Consignee (Ship to)</div>
                <div class="nm">{{ $shipTo['name'] }}</div>
                <div>{{ $shipTo['address'] }}</div>
                <div>VAT No: {{ $shipTo['vat_no'] }}</div>
                <div>Phone: {{ $shipTo['phone'] }}</div>
                <div>Customer Code: {{ $shipTo['code'] }}</div>
            </td>
            <td>
                <div class="hd">Buyer (Bill to)</div>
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
            @forelse($invoice->items as $i => $item)
                @php
                    $qty         = (float) ($item->quantity ?? 0.0);
                    $unitPrice   = (float) ($item->unit_price ?? 0.0);
                    $vatRate     = (float) ($item->vat_rate ?? 0.0);
                    $lineTaxable = $qty * $unitPrice;
                    $rateIncl    = $unitPrice * (1 + $vatRate / 100);
                    $hsn         = $item->product?->hs_code ?? ($item->product?->sku_code ?? '-');
                    $uom         = strtolower($item->uom?->uom_code ?? ($item->product?->uom?->uom_code ?? 'pcs'));
                    $batchNo     = $item->batch?->batch_no ?? $item->batch?->batch_number ?? ($item->batch_id ? "#{$item->batch_id}" : null);
                @endphp
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td>
                        {{ $item->product?->product_name ?? 'N/A' }}
                        @if($batchNo)<div class="sub">Batch: {{ $batchNo }}</div>@endif
                    </td>
                    <td class="c" style="word-break: break-all;">{{ $hsn }}</td>
                    <td class="r num">{{ number_format($rateIncl, 3) }}</td>
                    <td class="r num">{{ number_format($unitPrice, 3) }}</td>
                    <td class="c">{{ $uom }}</td>
                    <td class="r num">{{ number_format((int)round($qty), 0) }}</td>
                    <td class="r num">{{ number_format($lineTaxable, 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="c" style="padding: 16px;">No items found on this invoice.</td></tr>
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

    {{-- ===== Words + tax summary | totals ===== --}}
    <table class="lnc-sum">
        <tr>
            <td class="left">
                <div class="lnc-words-hd">Amount Chargeable (in words)</div>
                <div class="lnc-words">{{ $amountInWords }}</div>

                <table class="lnc-tax">
                    <thead>
                        <tr>
                            <th>HSN/SAC</th>
                            <th>Taxable Value</th>
                            <th>VAT Rate</th>
                            <th>VAT Amount</th>
                        </tr>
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
                    @if($amountPaid > 0)
                        <tr class="paid"><td class="k">Amount Paid</td><td class="v num">- {{ number_format($amountPaid, 3) }}</td></tr>
                    @endif
                    <tr class="due"><td class="k">Balance Due</td><td class="v num">OMR {{ number_format($balanceDue, 3) }}</td></tr>
                    @if($customerOutstanding > 0)
                        <tr class="outs"><td class="k">Customer Total Outstanding</td><td class="v num">OMR {{ number_format($customerOutstanding, 3) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Bank details ===== --}}
    @if($hasBank)
        <div class="lnc-bank">
            <div class="hd">BANK DETAILS:</div>
            <table>
                <tr>
                    <td style="width: 55%;">Bank Name: {{ $bank['name'] }}</td>
                    <td>Account No: {{ $bank['account'] }}</td>
                </tr>
                <tr>
                    <td>Branch: {{ $bank['branch'] }}</td>
                    <td>@if($bank['iban'])IBAN: {{ $bank['iban'] }}@endif @if($bank['swift']) &nbsp; SWIFT: {{ $bank['swift'] }}@endif</td>
                </tr>
            </table>
        </div>
    @endif

    {{-- ===== Declaration + signatory ===== --}}
    <table class="lnc-decl">
        <tr>
            <td>
                <div class="hd">Declaration</div>
                We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.
                @if(!empty($invoice->notes))
                    <div style="margin-top: 5px; white-space: pre-line;"><strong>Notes:</strong> {{ $invoice->notes }}</div>
                @endif
            </td>
            <td class="sig">
                <div style="font-weight:400; font-size:8px; margin-bottom: 26px;">For {{ $co['name'] }}</div>
                Authorised Signatory
            </td>
        </tr>
    </table>

    <div class="lnc-foot">This is a Computer Generated Invoice &bull; {{ $invoice->invoice_no }} &bull; Printed {{ now()->format('d M Y, H:i') }}</div>

</div>
@endsection