@extends('finance.reports.print-layout', [
    'title' => 'Balance Sheet — As of ' . $report['as_of'],
    'banner' => 'BALANCE SHEET (AS OF ' . $report['as_of'] . ')',
    'orientation' => 'portrait',
])

@section('content')
    @php $t = $report['totals']; @endphp

    @if(! $t['is_balanced'])
        <p class="bad" style="margin: 0 0 8px;">
            UNBALANCED ALERT: Total Assets ({{ number_format((float) $t['assets'], 3) }}) != Total Liabilities &amp; Equity ({{ number_format((float) $t['liabilities_and_equity'], 3) }}), Difference: {{ number_format((float) $t['difference'], 3) }} OMR
        </p>
    @endif

    <table class="tbl">
        <thead>
            <tr>
                <th>Code</th>
                <th>Account / Group</th>
                <th class="r">Balance (OMR)</th>
            </tr>
        </thead>
        <tbody>
            <tr class="grp"><td colspan="3">ASSETS</td></tr>
            @foreach($report['asset_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="2"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['balance'], 3) }}</td>
                    </tr>
                @endforeach
                <tr class="subtot">
                    <td></td>
                    <td>Subtotal — {{ $g['group_name'] }}</td>
                    <td class="r mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                </tr>
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>TOTAL ASSETS</td>
                <td class="r mono">{{ number_format((float) $t['assets'], 3) }}</td>
            </tr>

            <tr class="grp"><td colspan="3">LIABILITIES</td></tr>
            @foreach($report['liability_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="2"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['balance'], 3) }}</td>
                    </tr>
                @endforeach
                <tr class="subtot">
                    <td></td>
                    <td>Subtotal — {{ $g['group_name'] }}</td>
                    <td class="r mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                </tr>
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>Total Liabilities</td>
                <td class="r mono">{{ number_format((float) $t['liabilities'], 3) }}</td>
            </tr>

            <tr class="grp"><td colspan="3">EQUITY</td></tr>
            @foreach($report['equity_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="2"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['balance'], 3) }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr>
                <td class="mono">CY-PNL</td>
                <td style="padding-left: 16px;">Current Year Profit / (Loss) ({{ $report['fy_start'] }} to {{ $report['as_of'] }})</td>
                <td class="r mono">{{ number_format((float) $t['current_year_profit'], 3) }}</td>
            </tr>
            <tr class="subtot">
                <td></td>
                <td>Total Equity</td>
                <td class="r mono">{{ number_format((float) $t['equity_total'], 3) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td></td>
                <td>TOTAL LIABILITIES &amp; EQUITY</td>
                <td class="r mono">{{ number_format((float) $t['liabilities_and_equity'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
