@extends('finance.reports.print-layout', [
    'title' => 'Control Account Summary — As of ' . $report['as_of'],
    'banner' => 'CONTROL ACCOUNT SUMMARY (AS OF ' . $report['as_of'] . ')',
    'orientation' => 'portrait',
])

@section('content')
    <p class="{{ $report['all_reconciled'] ? 'good' : 'bad' }}" style="margin: 0 0 10px;">
        {{ $report['all_reconciled'] ? 'ALL CONTROL ACCOUNTS RECONCILED' : 'RECONCILIATION VARIANCE DETECTED' }}
    </p>

    <table class="tbl">
        <thead>
            <tr>
                <th>Code</th>
                <th>Control Account</th>
                <th class="r">GL Balance (OMR)</th>
                <th class="r">Sub-Ledger Total (OMR)</th>
                <th class="r">Difference (OMR)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['rows'] as $row)
                <tr>
                    <td class="mono">{{ $row['account_code'] }}</td>
                    <td><strong>{{ $row['account_name'] }}</strong></td>
                    <td class="r mono">{{ number_format((float) $row['gl_balance'], 3) }} {{ $row['normal_side'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['subledger_total'], 3) }}</td>
                    <td class="r mono {{ $row['is_reconciled'] ? 'good' : 'bad' }}">{{ number_format((float) $row['difference'], 3) }}</td>
                    <td class="{{ $row['is_reconciled'] ? 'good' : 'bad' }}">
                        {{ $row['is_reconciled'] ? 'RECONCILED' : 'VARIANCE' }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
