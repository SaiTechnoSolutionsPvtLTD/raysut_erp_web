@extends('finance.reports.print-layout', [
    'title' => 'Trial Balance — ' . $report['date_from'] . ' to ' . $report['date_to'],
    'banner' => 'TRIAL BALANCE (' . $report['date_from'] . ' to ' . $report['date_to'] . ' — ' . strtoupper($report['level']) . ')',
    'orientation' => 'landscape',
])

@section('content')
    @php $t = $report['totals']; @endphp

    @if(! $t['is_balanced'])
        <p class="bad" style="margin: 0 0 8px;">
            UNBALANCED ALERT: Closing Debits ({{ number_format((float) $t['closing_debit'], 3) }}) != Closing Credits ({{ number_format((float) $t['closing_credit'], 3) }}), Difference: {{ number_format((float) $t['closing_diff'], 3) }} OMR
        </p>
    @endif

    <table class="tbl">
        <thead>
            <tr>
                <th>Code</th>
                <th>Account Name</th>
                <th>Type</th>
                <th class="r">Opening Dr</th>
                <th class="r">Opening Cr</th>
                <th class="r">Period Dr</th>
                <th class="r">Period Cr</th>
                <th class="r">Closing Dr</th>
                <th class="r">Closing Cr</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['rows'] as $row)
                <tr class="{{ $row['is_group'] ? 'grp' : '' }}">
                    <td class="mono">{{ $row['account_code'] }}</td>
                    <td style="padding-left: {{ 7 + (($row['depth'] ?? 0) * 12) }}px;">
                        {{ $row['account_name'] }}{{ $row['is_group'] ? ' [Group]' : '' }}
                    </td>
                    <td>{{ $row['type_code'] }}</td>
                    <td class="r mono">{{ $row['opening_debit'] > 0 ? number_format((float) $row['opening_debit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['opening_credit'] > 0 ? number_format((float) $row['opening_credit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['period_debit'] > 0 ? number_format((float) $row['period_debit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['period_credit'] > 0 ? number_format((float) $row['period_credit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['closing_debit'] > 0 ? number_format((float) $row['closing_debit'], 3) : '' }}</td>
                    <td class="r mono">{{ $row['closing_credit'] > 0 ? number_format((float) $row['closing_credit'], 3) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">GRAND TOTALS ({{ $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED' }})</td>
                <td class="r mono">{{ number_format((float) $t['period_debit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['period_credit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['closing_debit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['closing_credit'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
