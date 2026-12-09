@extends('sales.wholesale.print.layout')

@section('title', $title)

@section('back_button')
    @if($kind === 'CREDIT_NOTE' && Route::has('finance.credit-notes'))
        <a href="{{ route('finance.credit-notes') }}">&larr; Back to Credit Notes</a>
    @elseif($kind === 'DEBIT_NOTE' && Route::has('finance.debit-notes'))
        <a href="{{ route('finance.debit-notes') }}">&larr; Back to Debit Notes</a>
    @endif
@endsection

@section('watermark')
    @if(in_array(strtoupper((string) ($note->status ?? '')), ['DRAFT', 'REVERSED', 'CANCELLED'], true))
        <div class="watermark">{{ strtoupper((string) $note->status) }}</div>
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
    .lnc .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .lnc .box { border: 1px solid #000; }

    /* Header */
    .lnc-head td { padding: 8px 10px; }
    .lnc-co-name { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
    .lnc-co-line { font-size: 8.5px; line-height: 1.45; }
    .lnc-logo { text-align: right; vertical-align: middle; }
    .lnc-logo img { max-width: 150px; max-height: 70px; }

    /* Title */
    .lnc-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center;
                 font-size: 13px; font-weight: 700; padding: 6px 0; text-transform: uppercase; }

    /* Meta grid */
    .lnc-meta { border: 1px solid #000; border-top: 0; }
    .lnc-meta > tbody > tr > td { width: 50%; padding: 0; }
    .lnc-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-kv td { padding: 2.2px 8px; font-size: 8.5px; }
    .lnc-kv td.k { width: 45%; }
    .lnc-kv td.v { font-weight: 700; }

    /* Parties */
    .lnc-parties { border: 1px solid #000; border-top: 0; }
    .lnc-parties > tbody > tr > td { width: 50%; padding: 6px 8px; min-height: 70px; }
    .lnc-parties > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; text-transform: uppercase; }
    .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 2px; }

    /* Lines table */
    .lnc-items { border: 1px solid #000; border-top: 0; }
    .lnc-items th { border: 1px solid #000; padding: 5px 4px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: middle; }
    .lnc-items thead tr:first-child th { border-top: 0; }
    .lnc-items thead th:first-child { border-left: 0; }
    .lnc-items thead th:last-child  { border-right: 0; }
    .lnc-items tbody td { padding: 4.5px 5px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
    .lnc-items tbody td:first-child { border-left: 0; }
    .lnc-items tbody td:last-child  { border-right: 0; }
    .lnc-items tbody tr.fill td { height: 150px; }
    .lnc-items tfoot td { border-top: 1px solid #000; padding: 5px; font-weight: 700; font-size: 9px; }
    .lnc-items tr { page-break-inside: avoid; }

    /* Words + totals */
    .lnc-sum { border: 1px solid #000; border-top: 0; }
    .lnc-sum > tbody > tr > td { padding: 0; }
    .lnc-sum > tbody > tr > td.left  { width: 62%; border-right: 1px solid #000; padding: 6px 8px; }
    .lnc-sum > tbody > tr > td.right { width: 38%; }
    .lnc-words-hd { font-weight: 700; font-size: 8.5px; }
    .lnc-words { font-weight: 700; font-size: 9.5px; margin: 2px 0 8px; }

    .lnc-tot td { padding: 3px 8px; font-size: 8.5px; }
    .lnc-tot td.k { text-align: left; }
    .lnc-tot td.v { text-align: right; }
    .lnc-tot tr.grand td { border-top: 1px solid #000; font-weight: 700; font-size: 10.5px; padding-top: 6px; padding-bottom: 6px; }

    /* Bottom */
    .lnc-bank { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
    .lnc-bank .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; }
    .lnc-bank td { font-size: 8.5px; padding: 1px 0; }
    .lnc-sigs { border: 1px solid #000; border-top: 0; }
    .lnc-sigs td { width: 33.33%; padding: 8px 10px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: bottom; height: 64px; border-right: 1px solid #000; }
    .lnc-sigs td:last-child { border-right: 0; }
    .lnc-sig-line { border-top: 1px solid #000; padding-top: 4px; text-transform: uppercase; font-size: 8px; }
    .lnc-foot { text-align: center; font-size: 8px; margin-top: 6px; }
</style>

@php
    $co = [
        'name'    => $company['name'] ?? config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => $company['address'] ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
        'vat_no'  => $company['vat_no'] ?? config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
        'phone'   => config('company.phone', ''),
        'email'   => config('company.email', ''),
    ];
    $bank = [
        'name'    => config('company.bank.name', ''),
        'branch'  => config('company.bank.branch', ''),
        'account' => config('company.bank.account', ''),
        'iban'    => config('company.bank.iban', ''),
        'swift'   => config('company.bank.swift', ''),
    ];
    $hasBank = collect($bank)->filter()->isNotEmpty();
    $logoUrl = $company['logoAssetUrl'] ?? $company['logoDataUri'] ?? null;

    $noteDateStr = $note->note_date ? $note->note_date->format('d/m/Y') : now()->format('d/m/Y');
    $docDateStr = $docDate && $docDate !== '—' ? \Carbon\Carbon::parse($docDate)->format('d/m/Y') : '-';
    $taxRateLabel = $note->taxRate ? number_format((float) $note->taxRate->rate_percent, 2) . '%' : '0.00%';
    $vatDesc = $kind === 'CREDIT_NOTE' ? 'Output VAT Adjustment' : 'Input VAT Adjustment';
    $vatCode = $note->taxRate?->tax_name ?: ($note->taxRate ? 'VAT ' . $taxRateLabel : 'Exempt / 0%');
@endphp

<div class="lnc">

    {{-- ===== Header ===== --}}
    <table class="lnc-head box">
        <tr>
            <td>
                <div class="lnc-co-name">{{ $co['name'] }}</div>
                <div class="lnc-co-line">{{ $co['address'] }}</div>
                <div class="lnc-co-line">VAT ID: {{ $co['vat_no'] }}</div>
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

    <div class="lnc-title">{{ $banner }}</div>

    {{-- ===== Meta grid ===== --}}
    <table class="lnc-meta">
        <tr>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Note No.</td><td class="v mono">{{ $note->note_no }}</td></tr>
                    <tr><td class="k">Note Date</td><td class="v num">{{ $noteDateStr }}</td></tr>
                    <tr><td class="k">Status</td><td class="v">{{ strtoupper((string) $note->status) }}</td></tr>
                    <tr><td class="k">Currency</td><td class="v">{{ $baseCode }}</td></tr>
                </table>
            </td>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Against {{ $docLabel }}</td><td class="v mono">{{ $docNo }}</td></tr>
                    <tr><td class="k">{{ $docLabel }} Date</td><td class="v num">{{ $docDateStr }}</td></tr>
                    <tr><td class="k">GL Journal</td><td class="v mono">{{ $note->journal?->journal_number ?: '-' }}</td></tr>
                    <tr><td class="k">Journal Status</td><td class="v">{{ $note->journal?->status ?: '-' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Party & Reason Info ===== --}}
    <table class="lnc-parties">
        <tr>
            <td>
                <div class="hd">{{ $partyLabel }} Details</div>
                <div class="nm">{{ $partyName }}</div>
                <div><strong>Code:</strong> <span class="mono">{{ $partyCode }}</span></div>
                @if($note->reason)
                    <div><strong>Reason:</strong> {{ $note->reason }}</div>
                @endif
                @if($note->cancel_reason)
                    <div style="color: #991B1B; margin-top: 2px;"><strong>Cancel Reason:</strong> {{ $note->cancel_reason }}</div>
                @endif
            </td>
            <td>
                <div class="hd">Posting &amp; Audit Details</div>
                <div><strong>Prepared By:</strong> {{ $note->creator?->full_name ?? $note->creator?->username ?? $generatedBy }}</div>
                <div><strong>Document Ref:</strong> <span class="mono">{{ $docNo }}</span> ({{ $docDateStr }})</div>
                <div><strong>VAT Rate:</strong> {{ $vatCode }}</div>
                <div><strong>Created At:</strong> <span class="num">{{ $note->created_at ? $note->created_at->format('d/m/Y H:i') : '-' }}</span></div>
            </td>
        </tr>
    </table>

    {{-- ===== Adjustment Breakdown ===== --}}
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="text-align: left;">Description / Particulars</th>
                <th style="width: 120px;">Reference</th>
                <th style="width: 80px; text-align: right;">Tax Rate</th>
                <th style="width: 110px; text-align: right;">Amount ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="c num">1</td>
                <td class="b">Taxable Adjustment against {{ $docNo }}</td>
                <td class="c mono">{{ $docNo }}</td>
                <td class="r num">-</td>
                <td class="r num">{{ number_format((float) $note->taxable_amount, 3) }}</td>
            </tr>
            <tr>
                <td class="c num">2</td>
                <td>{{ $vatDesc }} @if($note->taxRate)({{ $note->taxRate->tax_name }})@endif</td>
                <td class="c mono">{{ $note->journal?->journal_number ?: '-' }}</td>
                <td class="r num">{{ $taxRateLabel }}</td>
                <td class="r num">{{ number_format((float) $note->vat_amount, 3) }}</td>
            </tr>
            <tr class="fill"><td></td><td></td><td></td><td></td><td></td></tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">Total Adjustment ({{ $baseCode }})</td>
                <td class="r num">{{ number_format((float) $note->total_amount, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- ===== Words + totals ===== --}}
    <table class="lnc-sum">
        <tr>
            <td class="left">
                <div class="lnc-words-hd">Amount (in words)</div>
                <div class="lnc-words">{{ $amountInWords }}</div>
                @if($note->reason)
                    <div style="font-size: 8.5px;"><strong>Reason / Remarks:</strong> {{ $note->reason }}</div>
                @endif
            </td>
            <td class="right">
                <table class="lnc-tot">
                    <tr><td class="k">Taxable Amount</td><td class="v num">{{ number_format((float) $note->taxable_amount, 3) }}</td></tr>
                    <tr><td class="k">VAT ({{ $taxRateLabel }})</td><td class="v num">{{ number_format((float) $note->vat_amount, 3) }}</td></tr>
                    <tr class="grand"><td class="k">{{ $kind === 'CREDIT_NOTE' ? 'Total Credit' : 'Total Debit' }}</td><td class="v num">{{ $baseCode }} {{ number_format((float) $note->total_amount, 3) }}</td></tr>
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

    {{-- ===== Signatories ===== --}}
    <table class="lnc-sigs">
        <tr>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">&nbsp;</div>
                <div class="lnc-sig-line">Prepared By ({{ $note->creator?->full_name ?: $generatedBy }})</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">For {{ $co['name'] }}</div>
                <div class="lnc-sig-line">Approved By</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">&nbsp;</div>
                <div class="lnc-sig-line">{{ $partyLabel }} Acknowledgment</div>
            </td>
        </tr>
    </table>

    <div class="lnc-foot">This is a Computer Generated Document &bull; {{ $note->note_no }} &bull; Generated by {{ $generatedBy }} at {{ $generatedAt }}</div>

</div>
@endsection
