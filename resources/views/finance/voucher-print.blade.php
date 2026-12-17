@extends('sales.wholesale.print.layout')

@section('title', $voucherTitle . ' - ' . ($voucher->journal_number ?: ('#' . $voucher->journal_id)))

@section('back_button')
    @if(Route::has('finance.vouchers'))
        <a href="{{ route('finance.vouchers') }}">&larr; Back to Payment Vouchers</a>
    @endif
@endsection

@section('watermark')
    @if(in_array(strtoupper((string) ($voucher->status ?? '')), ['DRAFT', 'REVERSED', 'CANCELLED'], true))
        <div class="watermark">{{ strtoupper((string) $voucher->status) }}</div>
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

    /* Parties / Details */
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
    .lnc-items tbody td { padding: 4px 5px; font-size: 9px; border-left: 1px solid #000; border-right: 1px solid #000; }
    .lnc-items tbody td:first-child { border-left: 0; }
    .lnc-items tbody td:last-child  { border-right: 0; }
    .lnc-items tbody tr.fill td { height: 140px; }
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
    .lnc-decl { border: 1px solid #000; border-top: 0; }
    .lnc-decl td { padding: 6px 8px; font-size: 8px; }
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

    $voucherNo = $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id);
    $datedStr = $voucher->journal_date ? $voucher->journal_date->format('d/m/Y') : now()->format('d/m/Y');
    $chequeDateStr = $voucher->cheque_date ? $voucher->cheque_date->format('d/m/Y') : '-';
    $postedAtStr = $voucher->posted_at ? $voucher->posted_at->format('d/m/Y H:i') : '-';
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

    <div class="lnc-title">{{ $voucherTitle }}</div>

    {{-- ===== Meta grid ===== --}}
    <table class="lnc-meta">
        <tr>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Voucher No.</td><td class="v mono">{{ $voucherNo }}</td></tr>
                    <tr><td class="k">Voucher Type</td><td class="v">{{ $voucherTypeLabel }}</td></tr>
                    <tr><td class="k">Reference No.</td><td class="v mono">{{ $voucher->reference_no ?: '-' }}</td></tr>
                    <tr><td class="k">Cheque No.</td><td class="v mono">{{ $voucher->cheque_no ?: '-' }}</td></tr>
                    <tr><td class="k">Cheque Date</td><td class="v num">{{ $chequeDateStr }}</td></tr>
                </table>
            </td>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Dated</td><td class="v num">{{ $datedStr }}</td></tr>
                    <tr><td class="k">Status</td><td class="v">{{ strtoupper((string) ($voucher->status ?? '-')) }}</td></tr>
                    <tr><td class="k">Branch</td><td class="v">{{ $voucher->branch?->branch_name ?? 'Headquarters' }}</td></tr>
                    <tr><td class="k">Fiscal Period</td><td class="v">{{ $voucher->fiscalPeriod?->period_name ?? '-' }}</td></tr>
                    <tr><td class="k">Currency</td><td class="v">{{ $baseCode }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Payee & Accounting Info ===== --}}
    <table class="lnc-parties">
        <tr>
            <td>
                <div class="hd">{{ strtoupper((string) $voucher->source_type) === 'CONTRA' ? 'Transfer Description' : (in_array(strtoupper((string) $voucher->source_type), ['CASH_RECEIPT', 'BANK_RECEIPT'], true) ? 'Received From / Payer' : 'Payee / Beneficiary') }}</div>
                <div class="nm">{{ $voucher->payee_name ?: ($voucherTypeLabel) }}</div>
                @if($voucher->narration)
                    <div><strong>Narration:</strong> {{ $voucher->narration }}</div>
                @endif
                @if($voucher->cheque_no)
                    <div>Cheque: {{ $voucher->cheque_no }} @if($voucher->cheque_date)({{ $voucher->cheque_date->format('d/m/Y') }})@endif</div>
                @endif
            </td>
            <td>
                <div class="hd">Posting Details</div>
                <div><strong>Prepared By:</strong> {{ $voucher->creator?->full_name ?? $voucher->creator?->username ?? $generatedBy }}</div>
                <div><strong>Posted By:</strong> {{ $voucher->poster?->full_name ?? $voucher->poster?->username ?? '-' }}</div>
                <div><strong>Posted At:</strong> <span class="num">{{ $postedAtStr }}</span></div>
                @if($voucher->reversedOf)
                    <div><strong>Reversal Of:</strong> {{ $voucher->reversedOf->journal_number }}</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- ===== Accounting Lines ===== --}}
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="width: 82px;">Account Code</th>
                <th style="width: 190px; text-align: left;">Account Name</th>
                <th style="text-align: left;">Particulars / Narration</th>
                <th style="width: 90px; text-align: right;">Debit ({{ $baseCode }})</th>
                <th style="width: 90px; text-align: right;">Credit ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($voucher->lines as $idx => $line)
                <tr>
                    <td class="c num">{{ $idx + 1 }}</td>
                    <td class="c mono">{{ $line->account?->account_code ?: '-' }}</td>
                    <td class="b">{{ $line->account?->account_name ?: '-' }}</td>
                    <td>{{ $line->narration ?: '-' }}</td>
                    <td class="r num">{{ number_format((float) $line->debit, 3) }}</td>
                    <td class="r num">{{ number_format((float) $line->credit, 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c" style="padding: 16px;">No ledger lines recorded.</td></tr>
            @endforelse
            <tr class="fill"><td></td><td></td><td></td><td></td><td></td><td></td></tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">Total ({{ $baseCode }})</td>
                <td class="r num">{{ number_format((float) $voucher->total_debit, 3) }}</td>
                <td class="r num">{{ number_format((float) $voucher->total_credit, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- ===== Words + totals ===== --}}
    <table class="lnc-sum">
        <tr>
            <td class="left">
                <div class="lnc-words-hd">Amount (in words)</div>
                <div class="lnc-words">{{ $amountInWords }}</div>
                @if($voucher->narration)
                    <div style="font-size: 8.5px;"><strong>Remarks:</strong> {{ $voucher->narration }}</div>
                @endif
            </td>
            <td class="right">
                <table class="lnc-tot">
                    <tr><td class="k">Total Debit</td><td class="v num">{{ number_format((float) $voucher->total_debit, 3) }}</td></tr>
                    <tr><td class="k">Total Credit</td><td class="v num">{{ number_format((float) $voucher->total_credit, 3) }}</td></tr>
                    <tr class="grand"><td class="k">Voucher Total</td><td class="v num">{{ $baseCode }} {{ number_format($totalAmount, 3) }}</td></tr>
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
                <div class="lnc-sig-line">Prepared By ({{ $voucher->creator?->full_name ?: $generatedBy }})</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">For {{ $co['name'] }}</div>
                <div class="lnc-sig-line">Approved By</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">&nbsp;</div>
                <div class="lnc-sig-line">Received By ({{ $voucher->payee_name ?: 'Payee' }})</div>
            </td>
        </tr>
    </table>

    <div class="lnc-foot">This is a Computer Generated Voucher &bull; {{ $voucherNo }} &bull; Generated by {{ $generatedBy }} at {{ $generatedAt }}</div>

</div>
@endsection
