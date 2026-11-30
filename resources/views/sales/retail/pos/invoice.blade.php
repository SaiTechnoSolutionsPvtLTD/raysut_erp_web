@extends('sales.wholesale.print.layout')

@section('title', 'Tax Invoice - ' . $sale->receipt_no)

@section('back_button')
    <a href="{{ route('pos.sales.show', $sale->id) }}">&larr; Back to Sale Details</a>
@endsection

@section('watermark')
    @if(strtoupper($sale->status ?? '') === 'VOIDED')
        <div class="watermark">VOIDED</div>
    @endif
@endsection

@section('content')

<style>
    /* Clean A4 Tax Invoice styling extending print layout */
    html, body { background: #fff !important; }
    @media print { html, body { background: #fff !important; } }
    .inv-sheet {
        font-size: 9.5px;
        line-height: 1.4;
        color: #000;
        background: #fff;
        padding: 12px 16px;
    }
    .inv-sheet table { width: 100%; border-collapse: collapse; }
    .inv-sheet td, .inv-sheet th { vertical-align: top; }
    .inv-sheet .r { text-align: right; }
    .inv-sheet .c { text-align: center; }
    .inv-sheet .b { font-weight: 700; }
    .inv-sheet .num { font-variant-numeric: tabular-nums; white-space: nowrap; }

    .inv-head td { padding: 6px 8px; }
    .inv-co-name { font-size: 16px; font-weight: 800; margin-bottom: 3px; letter-spacing: 0.5px; }
    .inv-co-line { font-size: 8.5px; line-height: 1.4; color: #333; }

    .inv-title {
        background: #F1F5F9;
        border: 1px solid #000;
        text-align: center;
        font-size: 13px;
        font-weight: 800;
        padding: 6px 0;
        letter-spacing: 1px;
        text-transform: uppercase;
        margin-top: 6px;
    }

    .inv-meta { border: 1px solid #000; border-top: 0; }
    .inv-meta > tbody > tr > td { width: 50%; padding: 6px 10px; }
    .inv-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .inv-kv td { padding: 2px 0; font-size: 9px; }
    .inv-kv td.k { width: 45%; color: #475569; }
    .inv-kv td.v { font-weight: 700; color: #000; }

    .inv-items { border: 1px solid #000; border-top: 0; }
    .inv-items th {
        border: 1px solid #000;
        padding: 5px 4px;
        font-size: 8.5px;
        font-weight: 800;
        text-align: center;
        background: #F8FAFC;
    }
    .inv-items thead tr:first-child th { border-top: 0; }
    .inv-items thead th:first-child { border-left: 0; }
    .inv-items thead th:last-child { border-right: 0; }
    .inv-items tbody td {
        padding: 4px 5px;
        font-size: 9px;
        border-left: 1px solid #000;
        border-right: 1px solid #000;
        border-bottom: 1px solid #E2E8F0;
    }
    .inv-items tbody td:first-child { border-left: 0; }
    .inv-items tbody td:last-child { border-right: 0; }

    .inv-sum { border: 1px solid #000; border-top: 0; }
    .inv-sum > tbody > tr > td.left { width: 60%; border-right: 1px solid #000; padding: 8px 10px; }
    .inv-sum > tbody > tr > td.right { width: 40%; padding: 0; }
    .inv-words-hd { font-weight: 700; font-size: 8.5px; color: #475569; text-transform: uppercase; }
    .inv-words { font-weight: 800; font-size: 10px; color: #0F172A; margin: 3px 0 10px; }

    .inv-tot td { padding: 3px 10px; font-size: 9px; }
    .inv-tot td.k { text-align: left; color: #334155; }
    .inv-tot td.v { text-align: right; font-weight: 700; }
    .inv-tot tr.grand td {
        border-top: 1px solid #000;
        font-weight: 800;
        font-size: 11px;
        background: #F8FAFC;
        padding-top: 6px;
        padding-bottom: 6px;
    }

    .inv-sig { border: 1px solid #000; border-top: 0; }
    .inv-sig td { padding: 12px 14px; font-size: 8.5px; vertical-align: bottom; }
    .inv-sig .line { border-bottom: 1px solid #000; height: 36px; margin-bottom: 4px; }
</style>

@php
    $companyModel = \App\Models\Company::first();
    $coName = !empty(trim((string)$companyModel?->company_name)) ? $companyModel->company_name : '-';
    $coAddress = !empty(trim((string)$companyModel?->address)) ? $companyModel->address : '-';
    $coVat = !empty(trim((string)$companyModel?->vat_number)) 
        ? $companyModel->vat_number 
        : (config('rmsc.company_vat_no') ?: '-');

    $logoPath = public_path('images/rmsc-logo-full.jpg');
    $logoUrl = file_exists($logoPath) ? asset('images/rmsc-logo-full.jpg') : null;

    $buyerName = $sale->buyer_name ?: ($sale->customer?->customer_name ?: 'Walk-in customer');
    $buyerVat = $sale->buyer_vat_no ?: ($sale->customer?->vat_number ?: '-');
    $isGrocery = ($sale->sale_channel === 'GROCERY');
@endphp

<div class="inv-sheet">
    <!-- Company Letterhead -->
    <table class="inv-head" style="border: 1px solid #000;">
        <tr>
            <td style="width: 70%;">
                <div class="inv-co-name">{{ $coName }}</div>
                <div class="inv-co-line">{{ $coAddress }}</div>
                <div class="inv-co-line"><strong>VAT Identification No:</strong> {{ $coVat }}</div>
                <div class="inv-co-line"><strong>Branch:</strong> {{ $sale->branch->branch_name ?? '-' }} ({{ $sale->branch->branch_code ?? '-' }})</div>
            </td>
            <td class="r" style="width: 30%; vertical-align: middle;">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="RMSC Logo" style="max-width: 150px; max-height: 55px; object-fit: contain;">
                @else
                    <div style="font-size: 16px; font-weight: 800; color: #DC2626;">RMSC</div>
                    <div style="font-size: 8px; color: #475569; font-weight: 700;">ENTERPRISE CORE</div>
                @endif
                <div style="margin-top: 4px;">
                    <span style="display:inline-block; padding: 2px 6px; font-size: 8px; font-weight: 700; border: 1px solid #000; text-transform: uppercase; background: {{ $isGrocery ? '#ECFDF5' : '#F1F5F9' }};">
                        {{ $sale->sale_channel }} CHANNEL
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <!-- Document Title -->
    <div class="inv-title">
        TAX INVOICE
    </div>

    <!-- Metadata & Buyer Details -->
    <table class="inv-meta">
        <tr>
            <!-- Invoice & Sale Meta -->
            <td>
                <table class="inv-kv">
                    <tr>
                        <td class="k">Invoice Number:</td>
                        <td class="v font-mono">{{ $sale->receipt_no }}</td>
                    </tr>
                    <tr>
                        <td class="k">Date & Time:</td>
                        <td class="v">{{ $sale->created_at->format('d/m/Y H:i:s') }}</td>
                    </tr>
                    <tr>
                        <td class="k">Terminal / Counter:</td>
                        <td class="v">{{ $sale->counter->counter_code ?? 'POS' }} - {{ $sale->counter->counter_name ?? 'Counter' }}</td>
                    </tr>
                    <tr>
                        <td class="k">Cashier:</td>
                        <td class="v">{{ $sale->cashier?->full_name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="k">Payment Method:</td>
                        <td class="v">{{ $sale->payment_method }}</td>
                    </tr>
                </table>
            </td>
            <!-- Buyer Details -->
            <td>
                <table class="inv-kv">
                    <tr>
                        <td class="k">Buyer Name:</td>
                        <td class="v">{{ $buyerName }}</td>
                    </tr>
                    <tr>
                        <td class="k">Buyer VAT No:</td>
                        <td class="v font-mono">{{ $buyerVat }}</td>
                    </tr>
                    @if($sale->customer?->phone)
                    <tr>
                        <td class="k">Phone:</td>
                        <td class="v">{{ $sale->customer->phone }}</td>
                    </tr>
                    @endif
                    @if(!$isGrocery && $sale->customer_civil_id)
                    <tr>
                        <td class="k">Civil ID:</td>
                        <td class="v font-mono">{{ $sale->masked_civil_id }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td class="k">Sale Channel:</td>
                        <td class="v">{{ $sale->sale_channel }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Line Items Table -->
    <table class="inv-items">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 36%; text-align: left;">Item Description</th>
                <th style="width: 8%;" class="r">Qty</th>
                <th style="width: 8%;" class="c">UOM</th>
                <th style="width: 10%;" class="r">Unit Price</th>
                <th style="width: 8%;" class="r">Discount</th>
                <th style="width: 8%;" class="c">VAT %</th>
                <th style="width: 8%;" class="r">VAT</th>
                <th style="width: 10%;" class="r">Total (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sale->items as $index => $item)
                @php
                    $uomCode = $item->uom->uom_code ?? ($item->product->baseUom?->uom_code ?? 'PCS');
                @endphp
                <tr>
                    <td class="c">{{ $index + 1 }}</td>
                    <td>
                        <div class="b">{{ $item->product->product_name ?? 'Product' }}</div>
                        <div style="font-size: 7.5px; color: #64748B; font-family: monospace;">SKU: {{ $item->product->sku_code ?? '-' }}</div>
                    </td>
                    <td class="r num b">{{ (int)$item->quantity }}</td>
                    <td class="c">{{ $uomCode }}</td>
                    <td class="r num">{{ number_format($item->unit_price, 3) }}</td>
                    <td class="r num">{{ $item->discount_amount > 0 ? number_format($item->discount_amount, 3) : '-' }}</td>
                    <td class="c num">{{ number_format($item->vat_rate, 0) }}%</td>
                    <td class="r num">{{ number_format($item->vat_amount, 3) }}</td>
                    <td class="r num b">{{ number_format($item->line_total, 3) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Summary Box & Words -->
    <table class="inv-sum">
        <tr>
            <td class="left">
                <div class="inv-words-hd">Amount Chargeable (in words):</div>
                <div class="inv-words">
                    {{ \App\Support\AmountInWords::inWords((float)$sale->grand_total, 'OMR') }}
                </div>

                <div style="margin-top: 10px; font-size: 8px; color: #64748B;">
                    <strong>Payment Breakdown:</strong>
                    @if($sale->payment_method === 'CASH')
                        Cash Tendered: OMR {{ number_format($sale->cash_amount, 3) }} | Change Due: OMR {{ number_format($sale->change_given, 3) }}
                    @elseif($sale->payment_method === 'CARD')
                        Card Paid: OMR {{ number_format($sale->card_amount, 3) }} @if($sale->card_reference)| Ref: {{ $sale->card_reference }}@endif
                    @elseif($sale->payment_method === 'SPLIT')
                        Cash: OMR {{ number_format($sale->cash_amount, 3) }} | Card: OMR {{ number_format($sale->card_amount, 3) }} | Change Due: OMR {{ number_format($sale->change_given, 3) }}
                    @endif
                </div>

                <div style="margin-top: 6px; font-size: 7.5px; color: #94A3B8;">
                    This is a computer-generated Tax Invoice issued in accordance with the Oman Value Added Tax (VAT) Law.
                </div>
            </td>
            <td class="right">
                <table class="inv-tot">
                    <tr>
                        <td class="k">Subtotal (Excl. VAT):</td>
                        <td class="v num">OMR {{ number_format($sale->subtotal, 3) }}</td>
                    </tr>
                    @if($sale->discount_total > 0)
                    <tr>
                        <td class="k" style="color: #059669;">Promotion Savings:</td>
                        <td class="v num" style="color: #059669;">-OMR {{ number_format($sale->discount_total, 3) }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td class="k">Oman VAT Total:</td>
                        <td class="v num">OMR {{ number_format($sale->vat_total, 3) }}</td>
                    </tr>
                    <tr class="grand">
                        <td class="k">GRAND TOTAL:</td>
                        <td class="v num">OMR {{ number_format($sale->grand_total, 3) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Authorised Signatory -->
    <table class="inv-sig">
        <tr>
            <td style="width: 50%;">
                <div style="font-weight: 700; margin-bottom: 2px;">Customer Acknowledgement:</div>
                <div style="font-size: 7.5px; color: #64748B;">Received goods in sound and satisfactory condition.</div>
                <div class="line" style="margin-top: 20px;"></div>
                <div style="font-size: 8px; color: #475569;">Received by (Name & Signature)</div>
            </td>
            <td style="width: 50%; text-align: right;">
                <div style="font-weight: 700; margin-bottom: 2px;">For {{ $coName }}:</div>
                <div style="font-size: 7.5px; color: #64748B;">Official Tax Invoice</div>
                <div class="line" style="margin-top: 20px;"></div>
                <div style="font-size: 8px; color: #475569;">Authorised Signatory / Stamp</div>
            </td>
        </tr>
    </table>
</div>

@endsection
