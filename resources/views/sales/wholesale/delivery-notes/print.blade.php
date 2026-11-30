@extends('sales.wholesale.print.layout')

@section('title', 'Delivery Note - ' . $deliveryNote->dn_no)

@section('back_button')
    @if(Route::has('wholesale.delivery-notes.show'))
        <a href="{{ route('wholesale.delivery-notes.show', $deliveryNote->delivery_note_id) }}">&larr; Back to Delivery Note Details</a>
    @endif
@endsection

@section('watermark')
    @if(in_array(strtoupper($deliveryNote->status ?? ''), ['DRAFT', 'CANCELLED']))
        <div class="watermark">{{ strtoupper($deliveryNote->status) }}</div>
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
    .lnc-parties > tbody > tr > td { width: 50%; padding: 6px 8px; }
    .lnc-parties > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
    .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 1px; }

    /* Items */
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
    .lnc-items .sub { font-size: 7.5px; color: #444; }

    /* Summary */
    .lnc-sum { border: 1px solid #000; border-top: 0; }
    .lnc-sum > tbody > tr > td { padding: 0; }
    .lnc-sum > tbody > tr > td.left  { width: 62%; border-right: 1px solid #000; padding: 6px 8px; }
    .lnc-sum > tbody > tr > td.right { width: 38%; }
    .lnc-sum-hd { font-weight: 700; font-size: 8.5px; margin-bottom: 3px; }
    .lnc-sum-note { font-size: 8.5px; }
    .lnc-tot td { padding: 2.5px 8px; font-size: 8.5px; }
    .lnc-tot td.k { text-align: left; }
    .lnc-tot td.v { text-align: right; }
    .lnc-tot tr.grand td { border-top: 1px solid #000; font-weight: 700; font-size: 10.5px; padding-top: 6px; padding-bottom: 6px; }

    /* Terms / declaration */
    .lnc-terms { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
    .lnc-terms .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 3px; }
    .lnc-terms ul { margin: 0; padding-left: 13px; font-size: 8.5px; }
    .lnc-terms li { margin-bottom: 1.5px; }
    .lnc-decl { border: 1px solid #000; border-top: 0; }
    .lnc-decl td { padding: 6px 8px; font-size: 8px; width: 33.33%; vertical-align: bottom; }
    .lnc-decl td + td { border-left: 1px solid #000; }
    .lnc-decl .for { font-size: 8px; margin-bottom: 30px; min-height: 10px; }
    .lnc-decl .ln { font-weight: 700; font-size: 9px; }
    .lnc-decl .ln span { display: block; font-weight: 400; font-size: 8px; }
    .lnc-foot { text-align: center; font-size: 8px; margin-top: 6px; }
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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['deliveryNote' => $deliveryNote])->render();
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
    $dispatchedByName = ($deliveryNote->dispatcher && !in_array($deliveryNote->dispatcher->full_name, ['RMSC Super Admin', 'Super Admin']))
        ? $deliveryNote->dispatcher->full_name
        : 'Warehouse Operations';

    $datedStr    = $deliveryNote->dispatched_at ? $deliveryNote->dispatched_at->format('d/m/Y') : now()->format('d/m/Y');
    $cust        = $deliveryNote->salesOrder?->customer;
    $destination = $cust?->city ?? ($deliveryNote->branch?->branch_name ?? '-');

    /* ---------- Customer ---------- */
    $custAddress = trim(implode(', ', array_filter([$cust?->address, $cust?->city, 'Sultanate of Oman'])));
    $consignee = [
        'name'    => $cust?->customer_name ?? 'N/A',
        'address' => $custAddress,
        'vat_no'  => $cust?->vat_number ?? 'NOT REGISTERED',
        'phone'   => $cust?->phone ?? 'N/A',
        'code'    => $cust?->customer_code ?? 'N/A',
    ];
    $buyer = $consignee;

    /* ---------- Totals ---------- */
    $totalDispatched = 0.0;
    foreach ($deliveryNote->items as $it) {
        $totalDispatched += (float) ($it->quantity_dispatched ?? $it->quantity ?? 0.0);
    }
    $lineCount = $deliveryNote->items->count();
@endphp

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

    <div class="lnc-title">DELIVERY NOTE <span style="font-weight:400;">&middot; مذكرة تسليم</span></div>

    {{-- ===== Meta grid ===== --}}
    <table class="lnc-meta">
        <tr>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Delivery Note No.</td><td class="v">{{ $deliveryNote->dn_no }}</td></tr>
                    <tr><td class="k">Sales Order Ref.</td><td class="v">{{ $deliveryNote->salesOrder?->so_no ?? '-' }}</td></tr>
                    <tr><td class="k">Buyer's Order No.</td><td class="v">-</td></tr>
                    <tr><td class="k">Dispatch Doc No.</td><td class="v">{{ $deliveryNote->dn_no }}</td></tr>
                    <tr><td class="k">Dispatched through</td><td class="v">{{ $deliveryNote->driver_name ?? 'Customer Direct Pickup' }}</td></tr>
                    <tr><td class="k">Dispatched By</td><td class="v">{{ $dispatchedByName }}</td></tr>
                </table>
            </td>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Dated</td><td class="v num">{{ $datedStr }}</td></tr>
                    <tr><td class="k">Destination</td><td class="v">{{ $destination }}</td></tr>
                    <tr><td class="k">Motor vehicle No.</td><td class="v">{{ $deliveryNote->vehicle_no ?? '-' }}</td></tr>
                    <tr><td class="k">Other References</td><td class="v">-</td></tr>
                    <tr><td class="k">Terms of Delivery</td><td class="v">E &amp; O.E</td></tr>
                    <tr><td class="k">Status</td><td class="v">{{ strtoupper($deliveryNote->status ?? '-') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Consignee / Buyer ===== --}}
    <table class="lnc-parties">
        <tr>
            <td>
                <div class="hd">Consignee (Ship to)</div>
                <div class="nm">{{ $consignee['name'] }}</div>
                <div>{{ $consignee['address'] }}</div>
                <div>VAT No: {{ $consignee['vat_no'] }}</div>
                <div>Phone: {{ $consignee['phone'] }}</div>
                <div>Customer Code: {{ $consignee['code'] }}</div>
            </td>
            <td>
                <div class="hd">Buyer (Bill to)</div>
                <div class="nm">{{ $buyer['name'] }}</div>
                <div>{{ $buyer['address'] }}</div>
                <div>VAT No: {{ $buyer['vat_no'] }}</div>
                <div>Phone: {{ $buyer['phone'] }}</div>
                <div>Customer Code: {{ $buyer['code'] }}</div>
            </td>
        </tr>
    </table>

    {{-- ===== Items (no prices) ===== --}}
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 26px;">Sl<br>No.</th>
                <th>Description of Goods</th>
                <th style="width: 66px;">HSN/SAC</th>
                <th style="width: 110px;">Batch / Lot No.</th>
                <th style="width: 66px;">Duty Status</th>
                <th style="width: 36px;">per</th>
                <th style="width: 76px;">Qty Dispatched</th>
            </tr>
        </thead>
        <tbody>
            @forelse($deliveryNote->items as $i => $item)
                @php
                    $qty        = (float) ($item->quantity_dispatched ?? $item->quantity ?? 0.0);
                    $batchNo    = $item->batch?->batch_no ?? $item->batch?->batch_number ?? ($item->batch_id ? "#{$item->batch_id}" : null);
                    $dutyStatus = strtoupper($item->batch?->duty_status ?? 'DUTY_PAID');
                    $hsn        = $item->product?->hs_code ?? ($item->product?->sku_code ?? '-');
                    $uom        = strtolower($item->product?->uom?->uom_code ?? ($item->uom?->uom_code ?? 'pcs'));
                @endphp
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td>
                        {{ $item->product?->product_name ?? 'N/A' }}
                    </td>
                    <td class="c" style="word-break: break-all;">{{ $hsn }}</td>
                    <td style="word-break: break-all;">{{ $batchNo ?? 'UNBATCHED' }}</td>
                    <td class="c">{{ str_replace('_', ' ', $dutyStatus) }}</td>
                    <td class="c">{{ $uom }}</td>
                    <td class="r num">{{ number_format((int)round($qty), 0) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c" style="padding: 16px;">No line items on this delivery note.</td></tr>
            @endforelse
            <tr class="fill"><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" class="r">Total</td>
                <td class="r num">{{ number_format((int)round($totalDispatched), 0) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- ===== Other Charges (directly after items) ===== --}}
    @php
        $packingCharge = (float) ($deliveryNote->salesOrder?->packing_charge ?? 0);
    @endphp
    @if($packingCharge > 0)
    <table class="lnc-items" style="border-top: 0; margin-top: -1px;">
        <thead>
            <tr>
                <th colspan="5" style="text-align: left; background: #E5E5E5; padding: 4px 6px;">Other Charges</th>
                <th style="width: 100px;">Details</th>
                <th style="width: 76px;">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="5" class="b">Packing charge</td>
                <td class="c">Included in sales order</td>
                <td class="c b">VERIFIED</td>
            </tr>
        </tbody>
    </table>
    @endif

    {{-- ===== Dispatch summary ===== --}}
    <table class="lnc-sum">
        <tr>
            <td class="left">
                <div class="lnc-sum-hd">Dispatch Summary</div>
                <div class="lnc-sum-note">This document records the goods dispatched only and carries no pricing. Please check quantity and condition on receipt.</div>
            </td>
            <td class="right">
                <table class="lnc-tot">
                    <tr><td class="k">Line Items</td><td class="v num">{{ $lineCount }}</td></tr>
                    <tr class="grand"><td class="k">Total Dispatched</td><td class="v num">{{ number_format((int)round($totalDispatched), 0) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Terms ===== --}}
    <div class="lnc-terms">
        <div class="hd">TERMS &amp; CONDITIONS:</div>
        <ul>
            <li>Goods are to be inspected on delivery; any shortage or damage must be reported at the time of receipt.</li>
            <li>This delivery note is not a tax invoice; the invoice will be issued separately.</li>
            <li>Please sign and stamp the receiver's copy and return it to the driver.</li>
        </ul>
        @if(!empty($deliveryNote->notes))
            <div style="margin-top: 4px; white-space: pre-line;"><strong>Notes:</strong> {{ $deliveryNote->notes }}</div>
        @endif
    </div>

    {{-- ===== Signatures ===== --}}
    <table class="lnc-decl">
        <tr>
            <td>
                <div class="for">For {{ $co['name'] }}</div>
                <div class="ln">Prepared / Dispatched By<span>{{ $dispatchedByName }}</span></div>
            </td>
            <td>
                <div class="for">&nbsp;</div>
                <div class="ln">Driver's Signature<span>{{ $deliveryNote->driver_name ?? '' }}</span></div>
            </td>
            <td>
                <div class="for">&nbsp;</div>
                <div class="ln">Receiver's Signature &amp; Stamp<span>Date:</span></div>
            </td>
        </tr>
    </table>

    <div class="lnc-foot">This is a Computer Generated Delivery Note &bull; {{ $deliveryNote->dn_no }} &bull; Printed {{ now()->format('d M Y, H:i') }}</div>

</div>
@endsection