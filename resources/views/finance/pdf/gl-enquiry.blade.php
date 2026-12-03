@extends('finance.pdf.layout')

@section('content')
    @php
        $t = $enquiry['totals'];
        $acct = $enquiry['account'];
    @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 30%;">
                <span class="meta-lbl">Account</span>
                <span class="meta-val">
                    <span class="mono">{{ $acct->account_code }}</span> — {{ $acct->account_name }}
                    @if($enquiry['is_group_account']) [Group] @endif
                </span>
            </td>
            <td style="width: 22%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $enquiry['date_from'] }} to {{ $enquiry['date_to'] }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 15%;">
                <span class="meta-lbl">Opening ({{ $baseCode }})</span>
                <span class="meta-val mono">{{ number_format((float) $enquiry['opening_balance'], 3) }} {{ $enquiry['opening_side'] }}</span>
            </td>
            <td style="width: 15%;">
                <span class="meta-lbl">Closing ({{ $baseCode }})</span>
                <span class="meta-val mono">{{ number_format((float) $t['closing_balance'], 3) }} {{ $t['closing_side'] }}</span>
            </td>
        </tr>
    </table>

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 22%;">Month</th>
                <th class="r" style="width: 14%;">Opening ({{ $baseCode }})</th>
                <th class="r" style="width: 14%;">Debit ({{ $baseCode }})</th>
                <th class="r" style="width: 14%;">Credit ({{ $baseCode }})</th>
                <th class="r" style="width: 14%;">Net Movement</th>
                <th class="r" style="width: 14%;">Closing ({{ $baseCode }})</th>
                <th class="r" style="width: 8%;">Vouchers</th>
            </tr>
        </thead>
        <tbody>
            @forelse($enquiry['months'] as $m)
                <tr>
                    <td><strong>{{ $m['month_label'] }}</strong></td>
                    <td class="r mono">{{ number_format((float) $m['opening_balance'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['net'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['closing_balance'], 3) }} {{ $m['closing_side'] }}</td>
                    <td class="r mono">{{ $m['doc_count'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="empty-row">No monthly movements in this range.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin: 10px 0 4px; font-size: 8.5pt; font-weight: bold; color: #0f172a;">
        Voucher Transactions {{ $enquiry['selected_month'] ? '— ' . $enquiry['selected_month'] : '— All Months' }}
        <span style="font-weight: normal; color: #64748b; font-size: 7.5pt;">
            (Opening: {{ number_format((float) $enquiry['month_opening'], 3) }} {{ $enquiry['month_opening_side'] }})
        </span>
    </div>

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 8%;">Date</th>
                <th style="width: 11%;">Voucher No</th>
                <th style="width: 9%;">Source</th>
                <th style="width: 14%;">Account</th>
                <th style="width: 16%;">Narration</th>
                <th style="width: 11%;">Party</th>
                <th style="width: 7%;">Status</th>
                <th class="r" style="width: 7%;">Debit</th>
                <th class="r" style="width: 7%;">Credit</th>
                <th class="r" style="width: 10%;">Running Bal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($enquiry['entries'] as $row)
                <tr>
                    <td class="mono">{{ $row['date'] }}</td>
                    <td class="mono">{{ $row['voucher_no'] }}</td>
                    <td>{{ $row['source_type'] }}</td>
                    <td>{{ $row['account_code'] }} {{ $row['account_name'] }}</td>
                    <td>{{ $row['narration'] }}</td>
                    <td>{{ $row['party'] ?: '—' }}</td>
                    <td class="{{ $row['status'] === 'REVERSED' ? 'overdue' : '' }}">{{ $row['status'] }}</td>
                    <td class="r mono">{{ $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '—' }}</td>
                    <td class="r mono">{{ number_format((float) $row['running_balance'], 3) }} {{ $row['running_side'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="empty-row">No ledger lines found for the selected period.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7">PERIOD TOTALS</td>
                <td class="r mono">{{ number_format((float) $t['debit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['credit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['closing_balance'], 3) }} {{ $t['closing_side'] }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
