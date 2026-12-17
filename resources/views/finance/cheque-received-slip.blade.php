<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cheque Received Slip — {{ $cheque->cheque_no }}</title>
    <style>
        @page {
            size: A5 portrait;
            margin: 8mm;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            color: #000000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            line-height: 1.4;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            width: 148mm;
            max-width: 100%;
            margin: 14px auto 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 0 4px;
        }
        .toolbar a {
            color: #334155;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
        }
        .toolbar button {
            padding: 7px 14px;
            background: #0f172a;
            color: #ffffff;
            border: 0;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }
        .sheet {
            width: 148mm;
            min-height: 190mm;
            margin: 0 auto 20px;
            background: #ffffff;
            padding: 7mm;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.12);
        }
        .box {
            border: 1px solid #000000;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td, th {
            vertical-align: top;
        }
        .head td {
            padding: 7px 9px;
        }
        .co-name {
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 2px;
        }
        .co-line {
            font-size: 8.5px;
            color: #1e293b;
        }
        .title-bar {
            background: #e5e5e5;
            border: 1px solid #000000;
            border-top: 0;
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .kv {
            border: 1px solid #000000;
            border-top: 0;
        }
        .kv td {
            padding: 6px 8px;
            font-size: 9.5px;
            border-bottom: 1px solid #cbd5e1;
        }
        .kv tr:last-child td {
            border-bottom: 0;
        }
        .kv td.k {
            width: 34%;
            font-weight: 700;
            color: #1e293b;
            background: #f8fafc;
            border-right: 1px solid #cbd5e1;
        }
        .kv td.v {
            font-weight: 700;
            color: #000000;
        }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        }
        .amount-box {
            border: 1px solid #000000;
            border-top: 0;
            padding: 8px 9px;
            background: #f8fafc;
        }
        .amount-figures {
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .amount-words {
            font-size: 9.5px;
            font-weight: 700;
        }
        .notes-box {
            border: 1px solid #000000;
            border-top: 0;
            padding: 7px 9px;
            min-height: 22mm;
            font-size: 9.5px;
        }
        .sigs {
            border: 1px solid #000000;
            border-top: 0;
        }
        .sigs td {
            width: 50%;
            height: 28mm;
            padding: 6px 12px 8px;
            vertical-align: bottom;
            text-align: center;
            border-right: 1px solid #000000;
        }
        .sigs td:last-child {
            border-right: 0;
        }
        .sig-line {
            border-top: 1px solid #000000;
            padding-top: 4px;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .foot {
            margin-top: 6px;
            font-size: 8px;
            color: #475569;
            display: flex;
            justify-content: space-between;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            html, body {
                background: #ffffff !important;
            }
            .sheet {
                width: 100%;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <a href="{{ route('finance.cheques') }}">&larr; Back to Cheque Register</a>
        <button type="button" onclick="window.print()">Print A5 Slip</button>
    </div>

    <div class="sheet">
        <table class="head box">
            <tr>
                <td>
                    <div class="co-name">{{ $company['name'] ?? config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC') }}</div>
                    @if(! empty($company['address']))
                        <div class="co-line">{{ $company['address'] }}</div>
                    @endif
                    @if(! empty($company['vat_no']))
                        <div class="co-line">VATIN: {{ $company['vat_no'] }}</div>
                    @endif
                </td>
                <td style="text-align: right; font-size: 8.5px; white-space: nowrap;">
                    <div><strong>Register ID:</strong> <span class="mono">#{{ $cheque->cheque_id }}</span></div>
                    <div><strong>Printed:</strong> <span class="mono">{{ $generatedAt }}</span></div>
                </td>
            </tr>
        </table>

        <div class="title-bar">Cheque Received Slip</div>

        <table class="kv">
            <tr>
                <td class="k">Cheque No.</td>
                <td class="v mono">{{ $cheque->cheque_no }}</td>
            </tr>
            <tr>
                <td class="k">Cheque Date</td>
                <td class="v mono">{{ $cheque->cheque_date?->format('d/m/Y') ?: '—' }}</td>
            </tr>
            <tr>
                <td class="k">Party Name</td>
                <td class="v">{{ $cheque->party_name ?: '—' }}</td>
            </tr>
            <tr>
                <td class="k">Drawer Bank</td>
                <td class="v">{{ $cheque->bank_name ?: '—' }}</td>
            </tr>
            <tr>
                <td class="k">Deposit Bank</td>
                <td class="v">
                    @if($cheque->bankAccount)
                        {{ $cheque->bankAccount->bank_name }} ({{ $cheque->bankAccount->account_no }})
                    @else
                        —
                    @endif
                </td>
            </tr>
            <tr>
                <td class="k">Status</td>
                <td class="v">
                    {{ $cheque->status }}
                    @if($cheque->deposited_on)
                        <span style="font-weight: 400; font-size: 8.5px;">(Deposited: {{ $cheque->deposited_on->format('d/m/Y') }})</span>
                    @endif
                    @if($cheque->cleared_on)
                        <span style="font-weight: 400; font-size: 8.5px;">(Cleared: {{ $cheque->cleared_on->format('d/m/Y') }})</span>
                    @endif
                </td>
            </tr>
        </table>

        <div class="amount-box">
            <div class="amount-figures mono">Amount: OMR {{ number_format((float) $cheque->amount, 3) }}</div>
            <div class="amount-words">In Words: {{ $amountInWords }}</div>
        </div>

        <div class="notes-box">
            <strong>Notes:</strong><br>
            <span>{{ $cheque->notes ?: '—' }}</span>
        </div>

        <table class="sigs">
            <tr>
                <td><div class="sig-line">Handed Over By</div></td>
                <td><div class="sig-line">Received By / Signature</div></td>
            </tr>
        </table>

        <div class="foot">
            <span>Generated by: {{ $generatedBy }}</span>
            <span>A5 Cheque Received Slip</span>
        </div>
    </div>
</body>
</html>
