<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $tab === 'summary' ? 'Cash & Bank Summary' : ($tab === 'bank' ? 'Bank Book' : 'Cash Book') }} ({{ $from }} to {{ $to }})</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #0f172a; margin: 0; padding: 20px; background: #fff; font-size: 11px; }
        .no-print { display: flex; justify-content: flex-end; margin-bottom: 12px; }
        .btn-print { padding: 7px 14px; background: #e11d2e; color: #fff; border: 0; border-radius: 5px; font-weight: 700; cursor: pointer; font-size: 11px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .head-left h1 { margin: 0 0 3px; font-size: 16px; }
        .head-right { text-align: right; }
        .head-right img { max-height: 52px; max-width: 140px; margin-bottom: 4px; }
        .meta { color: #475569; font-size: 10px; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #cbd5e1; text-align: left; }
        th { background: #f8fafc; font-size: 9.5px; text-transform: uppercase; color: #475569; border-top: 1px solid #cbd5e1; }
        tfoot td { background: #f8fafc; font-weight: 700; border-top: 1.5px solid #0f172a; }
        .r { text-align: right; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print Report</button>
    </div>

    <div class="head">
        <div class="head-left">
            <h1>{{ $company['name'] }}</h1>
            <div class="meta">{{ $company['address'] }}</div>
            <div class="meta"><b>VAT ID:</b> {{ $company['vat_no'] }}</div>
        </div>
        <div class="head-right">
            @if(! empty($company['logoAssetUrl']))
                <img src="{{ $company['logoAssetUrl'] }}" alt="Logo"><br>
            @endif
            <strong style="font-size: 13px;">
                {{ $tab === 'summary' ? 'CASH & BANK SUMMARY' : ($tab === 'bank' ? 'BANK BOOK' : 'CASH BOOK') }}
            </strong>
            <div class="meta">Period: <span class="mono">{{ $from }} to {{ $to }}</span></div>
            @if($book)
                <div class="meta">Account: <span class="mono">{{ $book['account']->account_code }}</span> &mdash; {{ $book['account']->account_name }}</div>
            @endif
        </div>
    </div>

    @if($tab === 'summary' && $summary)
        @php $tot = $summary['totals']; @endphp
        <table>
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Code</th>
                    <th>Account Name</th>
                    <th class="r">Opening (OMR)</th>
                    <th class="r">Receipts (OMR)</th>
                    <th class="r">Payments (OMR)</th>
                    <th class="r">Closing (OMR)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($summary['rows'] as $row)
                    <tr>
                        <td>{{ $row['kind'] }}</td>
                        <td class="mono">{{ $row['account_code'] }}</td>
                        <td>{{ $row['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $row['opening'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['receipts'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['payments'], 3) }}</td>
                        <td class="r mono"><b>{{ number_format((float) $row['closing'], 3) }}</b></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center; color:#94a3b8;">No cash/bank accounts.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Grand Total</td>
                    <td class="r mono">{{ number_format((float) $tot['opening'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $tot['receipts'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $tot['payments'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $tot['closing'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($book)
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Voucher No</th>
                    <th>Type</th>
                    <th>Narration</th>
                    <th>Party</th>
                    <th class="r">Receipt (OMR)</th>
                    <th class="r">Payment (OMR)</th>
                    <th class="r">Balance (OMR)</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background:#f8fafc; font-weight:700;">
                    <td class="mono">{{ $book['date_from'] }}</td>
                    <td colspan="4">Opening Balance</td>
                    <td class="r">&mdash;</td>
                    <td class="r">&mdash;</td>
                    <td class="r mono">{{ number_format((float) $book['opening_balance'], 3) }}</td>
                </tr>
                @foreach($book['rows'] as $row)
                    <tr>
                        <td class="mono">{{ $row['date'] }}</td>
                        <td class="mono">{{ $row['voucher_no'] }}</td>
                        <td>{{ $row['type_label'] }}</td>
                        <td>{{ $row['narration'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        <td class="r mono">{{ number_format((float) $row['receipt'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['payment'], 3) }}</td>
                        <td class="r mono"><b>{{ number_format((float) $row['running_balance'], 3) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Totals &amp; Closing Balance</td>
                    <td class="r mono">{{ number_format((float) $book['total_receipts'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $book['total_payments'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $book['closing_balance'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @else
        <p>No cash or bank account found.</p>
    @endif

    <div class="meta" style="margin-top: 14px;">Generated by {{ $generatedBy }} at {{ $generatedAt }} &middot; All amounts in OMR</div>
</body>
</html>
