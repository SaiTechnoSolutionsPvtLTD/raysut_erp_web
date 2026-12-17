@extends('sales.wholesale.print.layout')

@section('title', $title)

@section('back_button')
    @if(Route::has('finance.payment-receipts'))
        <a href="{{ route('finance.payment-receipts') }}">&larr; Back to Payment Receipts</a>
    @endif
@endsection

@section('content')

<style>
    html, body, *:has(.rctp) { background: #fff !important; min-height: 0 !important; height: auto !important; }
    @media print { html, body, *:has(.rctp) { background: #fff !important; } }
    .rctp, .rctp * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    .rctp { font-size: 9px; line-height: 1.35; color: #000; background: #fff; padding: 10px 14px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .rctp table { width: 100%; border-collapse: collapse; }
    .rctp td, .rctp th { vertical-align: top; }
    .rctp .r { text-align: right; }
    .rctp .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .rctp .box { border: 1px solid #000; }
    .rctp-head td { padding: 8px 10px; }
    .rctp-co-name { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
    .rctp-co-line { font-size: 8.5px; line-height: 1.45; }
    .rctp-logo { text-align: right; vertical-align: middle; }
    .rctp-logo img { max-width: 150px; max-height: 70px; }
    .rctp-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center; font-size: 13px; font-weight: 700; padding: 6px 0; text-transform: uppercase; }
    .rctp-meta { border: 1px solid #000; border-top: 0; }
    .rctp-meta > tbody > tr > td { width: 50%; padding: 0; }
    .rctp-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .rctp-kv td { padding: 2.5px 8px; font-size: 8.5px; }
    .rctp-kv td.k { width: 42%; }
    .rctp-kv td.v { font-weight: 700; }
    .rctp-tbl { border: 1px solid #000; border-top: 0; }
    .rctp-tbl th { border: 1px solid #000; border-top: 0; padding: 5px 6px; font-size: 8.5px; font-weight: 700; text-align: left; }
    .rctp-tbl td { padding: 6px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
    .rctp-tbl td:first-child, .rctp-tbl th:first-child { border-left: 0; }
    .rctp-tbl td:last-child, .rctp-tbl th:last-child { border-right: 0; }
    .rctp-sum { border: 1px solid #000; border-top: 0; }
    .rctp-sum td { padding: 6px 8px; font-size: 9px; }
    .rctp-sigs { border: 1px solid #000; border-top: 0; }
    .rctp-sigs td { width: 50%; padding: 8px 12px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: bottom; height: 64px; border-right: 1px solid #000; }
    .rctp-sigs td:last-child { border-right: 0; }
    .rctp-sig-line { border-top: 1px solid #000; padding-top: 4px; text-transform: uppercase; font-size: 8px; }
    .rctp-foot { text-align: center; font-size: 8px; margin-top: 6px; }
</style>

@php
    $co = [
        'name'    => $company['name'] ?? config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => $company['address'] ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
        'vat_no'  => $company['vat_no'] ?? config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
    ];
    $logoUrl = $company['logoAssetUrl'] ?? $company['logoDataUri'] ?? null;
    $dateStr = $payment->received_at ? $payment->received_at->format('d/m/Y') : ($payment->created_at?->format('d/m/Y') ?? now()->format('d/m/Y'));
@endphp

<div class="rctp">
    <table class="rctp-head box">
        <tr>
            <td>
                <div class="rctp-co-name">{{ $co['name'] }}</div>
                <div class="rctp-co-line">{{ $co['address'] }}</div>
                <div class="rctp-co-line">VAT ID: {{ $co['vat_no'] }}</div>
            </td>
            <td class="rctp-logo" style="width: 190px;">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                @endif
            </td>
        </tr>
    </table>

    <div class="rctp-title">{{ $banner }}</div>

    <table class="rctp-meta">
        <tr>
            <td>
                <table class="rctp-kv">
                    <tr><td class="k">Receipt No.</td><td class="v mono">{{ $receiptNo }}</td></tr>
                    <tr><td class="k">Receipt Date</td><td class="v">{{ $dateStr }}</td></tr>
                    <tr><td class="k">Customer</td><td class="v">{{ $payment->customer?->customer_name ?? 'N/A' }} ({{ $payment->customer?->customer_code ?? '—' }})</td></tr>
                    <tr><td class="k">Branch</td><td class="v">{{ $payment->invoice?->branch?->branch_name ?? 'Headquarters' }}</td></tr>
                </table>
            </td>
            <td>
                <table class="rctp-kv">
                    <tr><td class="k">Method</td><td class="v">{{ str_replace('_', ' ', (string) $payment->method) }}</td></tr>
                    <tr><td class="k">External Reference</td><td class="v mono">{{ $payment->reference ?: '—' }}</td></tr>
                    <tr><td class="k">GL Journal</td><td class="v mono">{{ $journal?->journal_number ?: '—' }}</td></tr>
                    <tr><td class="k">Currency</td><td class="v">{{ $baseCode }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="rctp-tbl">
        <thead>
            <tr>
                <th>Applied Sales Invoice</th>
                <th>Invoice Date</th>
                <th>Payment Description</th>
                <th class="r">Amount Received ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="mono">{{ $payment->invoice?->invoice_no ?? ('#' . $payment->invoice_id) }}</td>
                <td>{{ $payment->invoice?->invoice_date?->format('d/m/Y') ?? '—' }}</td>
                <td>{{ $payment->notes ?: ('Payment Receipt against Sales Invoice ' . ($payment->invoice?->invoice_no ?? '#' . $payment->invoice_id)) }}</td>
                <td class="r mono"><strong>{{ number_format((float) $payment->amount, 3) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <table class="rctp-sum">
        <tr>
            <td style="width: 65%; border-right: 1px solid #000;">
                <div><strong>Amount in Words:</strong></div>
                <div style="margin-top: 2px; font-weight: 700;">{{ $amountInWords }}</div>
            </td>
            <td class="r">
                <div style="font-size: 8.5px;">Total Received ({{ $baseCode }})</div>
                <div class="mono" style="font-size: 12px; font-weight: 700; margin-top: 2px;">{{ $baseCode }} {{ number_format((float) $payment->amount, 3) }}</div>
            </td>
        </tr>
    </table>

    <table class="rctp-sigs">
        <tr>
            <td><div class="rctp-sig-line">Received By ({{ $payment->receivedBy?->full_name ?: 'System' }})</div></td>
            <td><div class="rctp-sig-line">Customer / Authorised Signatory</div></td>
        </tr>
    </table>

    <div class="rctp-foot">Generated by {{ $generatedBy }} on {{ $generatedAt }} &mdash; Official Payment Receipt</div>
</div>
@endsection
