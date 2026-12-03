<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $voucherTitle }} - {{ $voucher->journal_number ?: ('#' . $voucher->journal_id) }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #000; margin: 0; padding: 18px; background: #fff; font-size: 11px; line-height: 1.4; }
        .no-print { display: flex; justify-content: flex-end; margin-bottom: 12px; }
        .btn-print { padding: 7px 14px; background: #0f172a; color: #fff; border: 0; border-radius: 4px; font-weight: 700; cursor: pointer; font-size: 11px; }
        .letterhead { width: 100%; border: 1px solid #000; border-collapse: collapse; }
        .letterhead td { padding: 10px 12px; vertical-align: top; }
        .co-title { font-size: 15px; font-weight: 700; margin-bottom: 2px; }
        .co-desc { font-size: 10px; line-height: 1.45; }
        .co-logo { max-width: 145px; max-height: 60px; }
        .banner { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center; font-weight: 700; font-size: 13px; padding: 6px; margin-bottom: 12px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { border: 1px solid #000; padding: 6px 8px; vertical-align: top; }
        .lbl { display: block; font-size: 9px; text-transform: uppercase; color: #475569; font-weight: 700; }
        .val { font-weight: 700; font-size: 11px; }
        .lines { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .lines th, .lines td { border: 1px solid #000; padding: 6px 8px; text-align: left; }
        .lines th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
        .lines tfoot td { background: #f8fafc; font-weight: 700; }
        .words-box { border: 1px solid #000; padding: 8px 10px; background: #fafafa; margin-bottom: 24px; }
        .sigs { width: 100%; border-collapse: collapse; margin-top: 32px; }
        .sigs td { width: 33.33%; padding: 8px 12px; text-align: center; vertical-align: bottom; height: 70px; border: 1px solid #000; }
        .sig-line { border-top: 1px solid #000; padding-top: 4px; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .r { text-align: right; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print A4 Voucher</button>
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
    <div class="banner">{{ $voucherTitle }}</div>

    <table class="meta">
        <tr>
            <td style="width: 34%;">
                <span class="lbl">Voucher No</span>
                <span class="val mono">{{ $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id) }}</span>
            </td>
            <td style="width: 33%;">
                <span class="lbl">Voucher Date</span>
                <span class="val mono">{{ $voucher->journal_date?->format('Y-m-d') }}</span>
            </td>
            <td style="width: 33%;">
                <span class="lbl">Status</span>
                <span class="val">{{ $voucher->status }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="lbl">Payee Name</span>
                <span class="val">{{ $voucher->payee_name ?: '—' }}</span>
            </td>
            <td>
                <span class="lbl">Branch</span>
                <span class="val">{{ $voucher->branch?->branch_name ?? 'Headquarters' }}</span>
            </td>
            <td>
                <span class="lbl">Reference No</span>
                <span class="val mono">{{ $voucher->reference_no ?: '—' }}</span>
            </td>
        </tr>
        @if($voucher->cheque_no || $voucher->cheque_date)
            <tr>
                <td>
                    <span class="lbl">Cheque No</span>
                    <span class="val mono">{{ $voucher->cheque_no ?: '—' }}</span>
                </td>
                <td>
                    <span class="lbl">Cheque Date</span>
                    <span class="val mono">{{ $voucher->cheque_date?->format('Y-m-d') ?: '—' }}</span>
                </td>
                <td>
                    <span class="lbl">Voucher Type</span>
                    <span class="val">{{ $voucherTypeLabel }}</span>
                </td>
            </tr>
        @endif
        @if($voucher->narration)
            <tr>
                <td colspan="3">
                    <span class="lbl">Narration</span>
                    <span>{{ $voucher->narration }}</span>
                </td>
            </tr>
        @endif
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 14%;">Account Code</th>
                <th style="width: 32%;">Account Name</th>
                <th style="width: 28%;">Narration</th>
                <th class="r" style="width: 13%;">Debit ({{ $baseCode }})</th>
                <th class="r" style="width: 13%;">Credit ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($voucher->lines as $line)
                <tr>
                    <td class="mono">{{ $line->account?->account_code }}</td>
                    <td>{{ $line->account?->account_name }}</td>
                    <td>{{ $line->narration ?: '—' }}</td>
                    <td class="r mono">{{ number_format((float) $line->debit, 3) }}</td>
                    <td class="r mono">{{ number_format((float) $line->credit, 3) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="r">Total ({{ $baseCode }})</td>
                <td class="r mono">{{ number_format((float) $voucher->total_debit, 3) }}</td>
                <td class="r mono">{{ number_format((float) $voucher->total_credit, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="words-box">
        <span class="lbl">Amount in Words ({{ $baseCode }})</span>
        <div class="val">{{ $amountInWords }}</div>
    </div>

    <table class="sigs">
        <tr>
            <td><div class="sig-line">Prepared By ({{ $voucher->creator?->full_name ?: $generatedBy }})</div></td>
            <td><div class="sig-line">Approved By</div></td>
            <td><div class="sig-line">Received By ({{ $voucher->payee_name ?: 'Payee' }})</div></td>
        </tr>
    </table>

    <div style="font-size: 9px; color: #475569; margin-top: 10px;">
        Generated by {{ $generatedBy }} at {{ $generatedAt }}
    </div>
</body>
</html>
