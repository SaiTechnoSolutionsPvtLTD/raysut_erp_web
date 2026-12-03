<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Accounting Vouchers ({{ $filters['date_from'] }} to {{ $filters['date_to'] }})</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #000; margin: 0; padding: 18px; background: #fff; font-size: 10px; line-height: 1.35; }
        .no-print { display: flex; justify-content: flex-end; margin-bottom: 12px; }
        .btn-print { padding: 7px 14px; background: #0f172a; color: #fff; border: 0; border-radius: 4px; font-weight: 700; cursor: pointer; font-size: 11px; }
        .letterhead { width: 100%; border: 1px solid #000; border-collapse: collapse; margin-bottom: 12px; }
        .letterhead td { padding: 8px 10px; vertical-align: top; }
        .co-title { font-size: 14px; font-weight: 700; margin-bottom: 2px; }
        .co-desc { font-size: 9px; line-height: 1.45; }
        .co-logo { max-width: 145px; max-height: 60px; }
        .banner { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center; font-weight: 700; font-size: 12px; padding: 5px; margin-top: -12px; margin-bottom: 12px; }
        .vbox { border: 1px solid #000; margin-bottom: 12px; page-break-inside: avoid; }
        .vhead { background: #f8fafc; padding: 5px 8px; border-bottom: 1px solid #000; display: flex; justify-content: space-between; font-size: 9.5px; }
        .vtbl { width: 100%; border-collapse: collapse; }
        .vtbl th, .vtbl td { border-bottom: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; font-size: 9.5px; }
        .vtbl th { background: #f1f5f9; font-size: 8.5px; text-transform: uppercase; }
        .vtbl tfoot td { background: #f8fafc; font-weight: 700; border-top: 1px solid #000; border-bottom: 0; }
        .r { text-align: right; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print A4 Vouchers</button>
    </div>

    <table class="letterhead">
        <tr>
            <td style="width: 65%;">
                <div class="co-title">{{ $company['name'] }}</div>
                <div class="co-desc">
                    {{ $company['address'] }}<br>
                    <b>VAT ID:</b> {{ $company['vat_no'] }}<br>
                    Sultanate of Oman
                </div>
            </td>
            <td style="width: 35%; text-align: right; vertical-align: middle;">
                @if(! empty($company['logoAssetUrl']))
                    <img class="co-logo" src="{{ $company['logoAssetUrl'] }}" alt="Logo">
                @else
                    <div style="font-weight: 900; font-size: 18px;">RMSC</div>
                @endif
            </td>
        </tr>
    </table>
    <div class="banner">
        ACCOUNTING VOUCHERS REGISTER ({{ $filters['date_from'] }} to {{ $filters['date_to'] }})
    </div>

    @if(! empty($isTruncated))
        <div style="margin-bottom: 10px; padding: 6px 10px; background: #fffbeb; border: 1px solid #d97706; color: #92400e; font-size: 10px; font-weight: 700;">
            Showing first {{ number_format((int) ($screenLimit ?? 2000)) }} of {{ number_format((int) $totalMatching) }}, narrow the filters.
        </div>
    @endif

    @forelse($vouchers as $voucher)
        @php
            $src = strtoupper((string) ($voucher->source_type ?: 'MANUAL'));
            $typeLabel = $sourceLabels[$src] ?? $src;
            $voucherNo = $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id);
        @endphp
        <div class="vbox">
            <div class="vhead">
                <div>
                    <strong class="mono">{{ $voucherNo }}</strong>
                    &nbsp;|&nbsp; Date: <span class="mono">{{ $voucher->journal_date?->toDateString() }}</span>
                    &nbsp;|&nbsp; {{ $typeLabel }}
                    &nbsp;|&nbsp; <b>{{ $voucher->status }}</b>
                </div>
                <div>By: {{ $voucher->creator?->full_name ?: $voucher->creator?->username ?: 'System' }}</div>
            </div>
            @if($voucher->narration)
                <div style="padding: 4px 8px; border-bottom: 1px solid #cbd5e1; font-size: 9px;">{{ $voucher->narration }}</div>
            @endif
            <table class="vtbl">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Account Name</th>
                        <th>Narration</th>
                        <th>Curr</th>
                        <th class="r">Foreign Amt</th>
                        <th class="r">Rate</th>
                        <th class="r">Debit (OMR)</th>
                        <th class="r">Credit (OMR)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($voucher->lines as $line)
                        @php
                            $curr = strtoupper((string) ($line->currency_code ?: $baseCode));
                            $isForeign = $curr !== $baseCode;
                            $fAmt = (float) ($line->foreign_debit ?? 0) > 0
                                ? (float) $line->foreign_debit
                                : (float) ($line->foreign_credit ?? 0);
                        @endphp
                        <tr>
                            <td class="mono">{{ $line->account?->account_code }}</td>
                            <td>{{ $line->account?->account_name }}</td>
                            <td>{{ $line->narration ?: '—' }}</td>
                            <td class="mono">{{ $curr }}</td>
                            <td class="r mono">{{ $isForeign ? number_format($fAmt, 3) : '—' }}</td>
                            <td class="r mono">{{ $isForeign ? number_format((float) ($line->exchange_rate ?? 1), 6) : '1.000000' }}</td>
                            <td class="r mono">{{ number_format((float) $line->debit, 3) }}</td>
                            <td class="r mono">{{ number_format((float) $line->credit, 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6">Voucher Total</td>
                        <td class="r mono">{{ number_format((float) $voucher->lines->sum('debit'), 3) }}</td>
                        <td class="r mono">{{ number_format((float) $voucher->lines->sum('credit'), 3) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @empty
        <p style="text-align:center; color:#64748b; padding: 20px;">No vouchers found for this selection.</p>
    @endforelse

    <div style="font-size: 9px; color: #475569; margin-top: 8px;">
        Generated by {{ $generatedBy }} at {{ $generatedAt }} &middot; Total Vouchers: {{ $vouchers->count() }}
    </div>
</body>
</html>
