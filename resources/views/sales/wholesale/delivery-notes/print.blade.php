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
    @import url('https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400&display=swap');

    .wq, .wq * { box-sizing: border-box; font-family: 'Poppins', 'Tahoma', sans-serif; }
    .wq {
        --ink:     #1E293B;
        --soft:    #F8FAFC;
        --line:    #E2E8F0;
        --line-2:  #CBD5E1;
        --muted:   #64748B;
        --muted-2: #94A3B8;
        --accent:  #E31E24;

        font-size: 9.5px; line-height: 1.5; color: var(--ink);
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
        padding: 18px 24px 16px;
        background: #fff;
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
    .wq-sumbox .amt small { font-size: 8.5px; font-weight: 600; letter-spacing: 1px; margin-left: 3px; }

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
    .wq-ship { margin-top: 8px; }

    /* ================= ITEMS ================= */
    .wq-items thead th { padding: 6px 4px 7px; font-size: 8.5px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; border-bottom: 1px solid var(--ink); }
    .wq-items tbody td { padding: 6px 4px; font-size: 9.5px; border-bottom: 1px solid var(--line); }
    .wq-items tbody tr:last-child td { border-bottom: 0; }
    .wq-items tr { page-break-inside: avoid; }
    .wq-items .desc { font-style: italic; font-size: 10px; }
    .wq-items .sku { font-size: 8px; color: var(--muted-2); letter-spacing: .3px; }
    .wq-items .hsn { font-size: 8.5px; word-break: break-all; color: #334155; }
    .wq-items .unit { font-size: 7.5px; color: var(--muted-2); margin-left: 2px; }
    .wq-items .batch { font-size: 8.5px; color: #334155; word-break: break-all; }
    .wq-duty { display: inline-block; padding: 0 7px; border-radius: 8px; font-size: 7.5px; font-weight: 700; letter-spacing: .6px; background: var(--soft); border: 1px solid var(--line-2); color: #334155; }

    /* ================= TOTALS ================= */
    .wq-sum td.left { width: 50%; padding-right: 16px; }
    .wq-sum td.right { width: 50%; }
    .wq-note { font-style: italic; font-size: 9px; color: #334155; margin-top: 2px; }
    .wq-tot td { padding: 2.5px 0; font-size: 9.5px; }
    .wq-tot td.k { text-align: right; color: #334155; padding-right: 20px; }
    .wq-tot td.v { text-align: right; width: 38%; }
    .wq-tot tr.rule-top td { border-top: 1px solid var(--ink); padding-top: 6px; }
    .wq-tot tr.total td { border-top: 1px solid var(--ink); padding-top: 9px; }
    .wq-tot tr.total td.k { font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--ink); }
    .wq-tot tr.total td.v { font-size: 15px; font-weight: 600; }

    /* ================= BOTTOM ================= */
    .wq-bottom { padding-top: 18px; }
    .wq-terms ul { margin: 3px 0 0; padding-left: 13px; font-size: 9px; font-style: italic; }
    .wq-terms li { margin-bottom: 1.5px; }
    .wq-notes { white-space: pre-line; font-size: 9px; font-style: italic; margin-top: 4px; }
    .wq-thanks { text-align: center; }
    .wq-thanks .script { font-family: "Segoe Script", "Brush Script MT", "Lucida Handwriting", "Apple Chancery", cursive; font-size: 30px; line-height: 1.1; color: var(--ink); }
    .wq-thanks .sub { font-size: 7.5px; font-weight: 500; letter-spacing: 1.2px; text-transform: uppercase; margin-top: 4px; color: var(--muted); }

    .wq-sign { margin-top: 16px; page-break-inside: avoid; }
    .wq-sign td { width: 33.33%; padding-right: 22px; vertical-align: bottom; }
    .wq-sign td:last-child { padding-right: 0; }
    .wq-sign .for { font-size: 8px; color: var(--muted); height: 12px; }
    .wq-sign .space { height: 40px; }
    .wq-sign .ln { border-top: 1px solid var(--ink); padding-top: 3px; font-size: 8px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
    .wq-sign .ln span { display: block; font-weight: 400; letter-spacing: 0; text-transform: none; color: var(--muted); }

    .wq-end { margin-top: 10px; font-size: 7.5px; color: var(--muted-2); letter-spacing: .3px; }
</style>

@php
    /* =========================================================
       COMPANY — edit here (or define config/company.php)
       ========================================================= */
    $co = [
        'name'    => config('company.name',    'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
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
            $lhHtml = view('sales.wholesale.print.partials.letterhead', ['deliveryNote' => $deliveryNote])->render();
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
    $statusRaw   = strtoupper($deliveryNote->status ?? '');
    $statusClass = match (true) {
        in_array($statusRaw, ['DISPATCHED', 'DELIVERED', 'COMPLETED', 'CONFIRMED', 'INVOICED']) => 'ok',
        in_array($statusRaw, ['CANCELLED', 'VOID', 'REJECTED'])                                 => 'bad',
        in_array($statusRaw, ['DRAFT', 'PENDING', 'PARTIAL'])                                   => 'warn',
        default                                                                                 => 'info',
    };

    /* ---------- Reference data ---------- */
    $dispatchedByName = ($deliveryNote->dispatcher && !in_array($deliveryNote->dispatcher->full_name, ['RMSC Super Admin', 'Super Admin']))
        ? $deliveryNote->dispatcher->full_name
        : 'Warehouse Operations';

    $datedStr    = $deliveryNote->dispatched_at ? $deliveryNote->dispatched_at->format('d-M-Y') : now()->format('d-M-Y');
    $cust        = $deliveryNote->salesOrder?->customer;
    $destination = $cust?->city ?? ($deliveryNote->branch?->branch_name ?? '-');

    /* ---------- Customer (Consignee / Buyer) ---------- */
    $custAddress = trim(implode(', ', array_filter([
        $cust?->address,
        $cust?->city,
        'Sultanate of Oman',
    ])));
    $consignee = [
        'name'    => $cust?->customer_name ?? 'N/A',
        'address' => $custAddress,
        'vat_no'  => $cust?->vat_number ?? 'NOT REGISTERED',
        'phone'   => $cust?->phone ?? 'N/A',
        'code'    => $cust?->customer_code ?? 'N/A',
    ];
    $buyer     = $consignee;
    $sameParty = ($consignee === $buyer);

    /* ---------- Total dispatched ---------- */
    $totalDispatched = 0.0;
    foreach ($deliveryNote->items as $it) {
        $totalDispatched += (float) ($it->quantity_dispatched ?? $it->quantity ?? 0.0);
    }
    $lineCount = $deliveryNote->items->count();
@endphp

<div class="wq">

    {{-- Header: title + company name/address | logo + summary --}}
    <table class="wq-head">
        <tr>
            <td>
                <div class="wq-title-bar"></div>
                <div class="wq-title">Delivery Note</div>
                <div class="wq-title-tag">مذكرة تسليم &middot; Official Dispatch Document</div>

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
                    <div class="k">Delivery Note No.</div>
                    <div class="qno num">{{ $deliveryNote->dn_no }}</div>
                    <div class="tot">Total Dispatched</div>
                    <div class="amt num">{{ number_format($totalDispatched, 2) }}<small>QTY</small></div>
                    <div><span class="wq-pill {{ $statusClass }}">{{ $deliveryNote->status }}</span></div>
                </div>
            </td>
        </tr>
    </table>

    <div class="wq-rule"></div>

    {{-- Consignee + Delivery meta --}}
    <table class="wq-two">
        <tr>
            <td class="col">
                <div class="lbl">Ship To (Consignee):</div>
                <div class="wq-party-name">{{ $consignee['name'] }}</div>
                <div class="wq-party-line">{{ $consignee['address'] }}</div>
                <div class="wq-party-line">VAT No: <strong>{{ $consignee['vat_no'] }}</strong></div>
                <div class="wq-party-line">Phone: {{ $consignee['phone'] }}</div>
                <div class="wq-party-line">Customer Code: {{ $consignee['code'] }}</div>

                <div class="wq-ship">
                    <div class="lbl">Buyer (Billed To):</div>
                    @if($sameParty)
                        <div class="wq-party-line">Same as consignee &mdash; {{ $buyer['name'] }}</div>
                    @else
                        <div class="wq-party-name">{{ $buyer['name'] }}</div>
                        <div class="wq-party-line">{{ $buyer['address'] }}</div>
                        <div class="wq-party-line">VAT No: <strong>{{ $buyer['vat_no'] }}</strong></div>
                        <div class="wq-party-line">Phone: {{ $buyer['phone'] }}</div>
                        <div class="wq-party-line">Customer Code: {{ $buyer['code'] }}</div>
                    @endif
                </div>
            </td>
            <td class="col">
                <div class="lbl">Delivery Note #{{ $deliveryNote->dn_no }}</div>
                <table class="wq-meta" style="margin-top: 3px;">
                    <tr><td class="k">Dispatch Date:</td><td class="v num">{{ $datedStr }}</td></tr>
                    <tr><td class="k">Sales Order Ref.:</td><td class="v">{{ $deliveryNote->salesOrder?->so_no ?? '-' }}</td></tr>
                    <tr><td class="k">Buyer's Order No.:</td><td class="v">-</td></tr>
                    <tr><td class="k">Dispatched Through:</td><td class="v">{{ $deliveryNote->driver_name ?? 'Customer Direct Pickup' }}</td></tr>
                    <tr><td class="k">Motor Vehicle No.:</td><td class="v">{{ $deliveryNote->vehicle_no ?? '-' }}</td></tr>
                    <tr><td class="k">Destination:</td><td class="v">{{ $destination }}</td></tr>
                    <tr><td class="k">Dispatched By:</td><td class="v">{{ $dispatchedByName }}</td></tr>
                    <tr><td class="k">Status:</td><td class="v">{{ $deliveryNote->status }}</td></tr>
                    <tr><td class="k">Other References:</td><td class="v">-</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div style="height: 20px;"></div>

    {{-- Items (no prices / rates / amounts) --}}
    <table class="wq-items">
        <thead>
            <tr>
                <th style="width: 22px; text-align:left;">No</th>
                <th style="text-align:left;">Description</th>
                <th style="width: 70px;" class="c">HSN/SAC</th>
                <th style="width: 120px; text-align:left;">Batch / Lot No.</th>
                <th style="width: 70px;" class="c">Duty Status</th>
                <th style="width: 40px;" class="c">Per</th>
                <th style="width: 80px;" class="r">Qty Dispatched</th>
            </tr>
        </thead>
        <tbody>
            @forelse($deliveryNote->items as $i => $item)
                @php
                    $qty        = (float) ($item->quantity_dispatched ?? $item->quantity ?? 0.0);
                    $batchNo    = $item->batch?->batch_no ?? $item->batch?->batch_number ?? ($item->batch_id ? "#{$item->batch_id}" : null);
                    $dutyStatus = strtoupper($item->batch?->duty_status ?? 'DUTY_PAID');
                    $hsn        = $item->product?->hs_code ?? ($item->product?->sku_code ?? '-');
                    $uom        = $item->product?->uom?->uom_code ?? ($item->uom?->uom_code ?? 'PCS');
                @endphp
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td>
                        <div class="desc">{{ $item->product?->product_name ?? 'N/A' }}</div>
                        <div class="sku">SKU: {{ $item->product?->sku_code ?? '-' }}</div>
                    </td>
                    <td class="c hsn">{{ $hsn }}</td>
                    <td class="batch">{{ $batchNo ?? 'UNBATCHED' }}</td>
                    <td class="c"><span class="wq-duty">{{ str_replace('_', ' ', $dutyStatus) }}</span></td>
                    <td class="c">{{ $uom }}</td>
                    <td class="r num b">{{ number_format($qty, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c muted" style="padding: 18px;">No line items on this delivery note.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div style="height: 14px;"></div>

    {{-- Dispatch summary --}}
    <table class="wq-sum">
        <tr>
            <td class="left">
                <div class="lbl">Dispatch Summary</div>
                <div class="wq-note">This document records the goods dispatched only and carries no pricing. Please check quantity and condition on receipt.</div>
            </td>
            <td class="right">
                <table class="wq-tot">
                    <tr class="rule-top"><td class="k">Line Items:</td><td class="v num">{{ $lineCount }}</td></tr>
                    <tr class="total">
                        <td class="k">Total Dispatched:</td>
                        <td class="v num">{{ number_format($totalDispatched, 2) }}</td>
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
                        <li>Goods are to be inspected on delivery; any shortage or damage must be reported at the time of receipt.</li>
                        <li>This delivery note is not a tax invoice; the invoice will be issued separately.</li>
                        <li>Please sign and stamp the receiver's copy and return it to the driver.</li>
                    </ul>
                    @if(!empty($deliveryNote->notes))
                        <div class="wq-notes"><strong>Notes:</strong> {{ $deliveryNote->notes }}</div>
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
                    <div class="ln">Prepared / Dispatched By<span>{{ $dispatchedByName }}</span></div>
                </td>
                <td>
                    <div class="for">&nbsp;</div>
                    <div class="space"></div>
                    <div class="ln">Driver's Signature<span>{{ $deliveryNote->driver_name ?? '' }}</span></div>
                </td>
                <td>
                    <div class="for">&nbsp;</div>
                    <div class="space"></div>
                    <div class="ln">Receiver's Signature &amp; Stamp<span>Date:</span></div>
                </td>
            </tr>
        </table>

        <div class="wq-end">
            This is a computer generated document &bull; System-generated Delivery Note {{ $deliveryNote->dn_no }} &bull; Printed {{ now()->format('d M Y, H:i') }}
        </div>
    </div>

</div>
@endsection