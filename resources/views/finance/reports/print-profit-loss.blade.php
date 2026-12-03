@extends('finance.reports.print-layout', [
    'title' => 'Profit & Loss — ' . $report['date_from'] . ' to ' . $report['date_to'],
    'banner' => 'PROFIT & LOSS STATEMENT (' . $report['date_from'] . ' to ' . $report['date_to'] . ')',
    'orientation' => 'portrait',
])

@section('content')
    @php $t = $report['totals']; @endphp

    <table class="tbl">
        <thead>
            <tr>
                <th>Code</th>
                <th>Particulars</th>
                <th class="r">Amount (OMR)</th>
                <th class="r">% of Income</th>
            </tr>
        </thead>
        <tbody>
            <tr class="grp"><td colspan="4">INCOME</td></tr>
            @foreach($report['income_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="3"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>Total Income</td>
                <td class="r mono">{{ number_format((float) $t['income'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['income_pct'], 2) }}%</td>
            </tr>

            <tr class="grp"><td colspan="4">COST OF SALES</td></tr>
            @foreach($report['cogs_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="3"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>Total Cost of Sales</td>
                <td class="r mono">{{ number_format((float) $t['cogs'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['cogs_pct'], 2) }}%</td>
            </tr>
            <tr class="subtot">
                <td></td>
                <td>GROSS PROFIT</td>
                <td class="r mono">{{ number_format((float) $t['gross_profit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['gross_profit_pct'], 2) }}%</td>
            </tr>

            <tr class="grp"><td colspan="4">OPERATING EXPENSES</td></tr>
            @foreach($report['opex_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="3"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>Total Operating Expenses</td>
                <td class="r mono">{{ number_format((float) $t['opex'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['opex_pct'], 2) }}%</td>
            </tr>

            <tr class="grp"><td colspan="4">OTHER INCOME / (EXPENSE)</td></tr>
            @foreach($report['other_groups'] as $g)
                <tr><td class="mono"><strong>{{ $g['group_code'] }}</strong></td><td colspan="3"><strong>{{ $g['group_name'] }}</strong></td></tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="subtot">
                <td></td>
                <td>Total Other Income / (Expense)</td>
                <td class="r mono">{{ number_format((float) $t['other'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['other_pct'], 2) }}%</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td></td>
                <td>NET PROFIT / (LOSS)</td>
                <td class="r mono">{{ number_format((float) $t['net_profit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['net_profit_pct'], 2) }}%</td>
            </tr>
        </tfoot>
    </table>
@endsection
