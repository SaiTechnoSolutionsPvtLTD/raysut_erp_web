@extends('finance.reports.print-layout', [
    'title' => 'GL Enquiry — ' . $enquiry['account']->account_code . ' ' . $enquiry['account']->account_name,
    'banner' => 'GL ENQUIRY: ' . $enquiry['account']->account_code . ' — ' . $enquiry['account']->account_name . ($enquiry['is_group_account'] ? ' [GROUP]' : '') . ' (' . $enquiry['date_from'] . ' to ' . $enquiry['date_to'] . ')',
    'orientation' => 'landscape',
])

@section('content')
    @php $t = $enquiry['totals']; @endphp

    <div style="margin-bottom: 10px; font-size: 10px;">
        <strong>Opening Balance:</strong>
        <span class="mono">{{ number_format((float) $enquiry['opening_balance'], 3) }} OMR ({{ $enquiry['opening_side'] }})</span>
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <strong>Period Debit:</strong> <span class="mono">{{ number_format((float) $t['debit'], 3) }}</span>
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <strong>Period Credit:</strong> <span class="mono">{{ number_format((float) $t['credit'], 3) }}</span>
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <strong>Closing Balance:</strong>
        <span class="mono">{{ number_format((float) $t['closing_balance'], 3) }} OMR ({{ $t['closing_side'] }})</span>
    </div>

    <table class="tbl">
        <thead>
            <tr>
                <th>Month</th>
                <th class="r">Opening (OMR)</th>
                <th class="r">Debit (OMR)</th>
                <th class="r">Credit (OMR)</th>
                <th class="r">Net Movement</th>
                <th class="r">Closing (OMR)</th>
                <th class="r">Vouchers</th>
            </tr>
        </thead>
        <tbody>
            @foreach($enquiry['months'] as $m)
                <tr>
                    <td><strong>{{ $m['month_label'] }}</strong></td>
                    <td class="r mono">{{ number_format((float) $m['opening_balance'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['net'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $m['closing_balance'], 3) }} {{ $m['closing_side'] }}</td>
                    <td class="r mono">{{ $m['doc_count'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="tbl">
        <thead>
            <tr>
                <th>Date</th>
                <th>Voucher No</th>
                <th>Source</th>
                <th>Account</th>
                <th>Narration</th>
                <th>Party</th>
                <th>Status</th>
                <th class="r">Debit</th>
                <th class="r">Credit</th>
                <th class="r">Running Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($enquiry['entries'] as $row)
                <tr>
                    <td class="mono">{{ $row['date'] }}</td>
                    <td class="mono">{{ $row['voucher_no'] }}</td>
                    <td>{{ $row['source_type'] }}</td>
                    <td>{{ $row['account_code'] }} {{ $row['account_name'] }}</td>
                    <td>{{ $row['narration'] }}</td>
                    <td>{{ $row['party'] ?: '—' }}</td>
                    <td>{{ $row['status'] }}</td>
                    <td class="r mono">{{ $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '' }}</td>
                    <td class="r mono">{{ number_format((float) $row['running_balance'], 3) }} {{ $row['running_side'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
