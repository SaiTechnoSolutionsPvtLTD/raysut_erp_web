@extends('finance.pdf.layout')

@section('content')
    @php $t = $report['totals']; @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 24%;">
                <span class="meta-lbl">As of Date</span>
                <span class="meta-val mono">{{ $report['as_of'] }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Fiscal Year Start</span>
                <span class="meta-val mono">{{ $report['fy_start'] }}</span>
            </td>
            <td style="width: 32%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 20%;">
                <span class="meta-lbl">Status</span>
                <span class="meta-val {{ $t['is_balanced'] ? 'credit' : 'overdue' }}">
                    {{ $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED' }}
                </span>
            </td>
        </tr>
    </table>

    @if(! $t['is_balanced'])
        <div style="margin-bottom: 8px; padding: 6px 8px; background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 8pt; font-weight: bold;">
            UNBALANCED ALERT: Total Assets ({{ number_format((float) $t['assets'], 3) }} {{ $baseCode }}) do not equal Total Liabilities &amp; Equity ({{ number_format((float) $t['liabilities_and_equity'], 3) }} {{ $baseCode }}). Difference: {{ number_format((float) $t['difference'], 3) }} {{ $baseCode }}.
        </div>
    @endif

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 16%;">Code</th>
                <th style="width: 60%;">Account / Group</th>
                <th class="r" style="width: 24%;">Balance ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            <tr style="background: #e2e8f0; font-weight: bold;"><td colspan="3">ASSETS</td></tr>
            @forelse($report['asset_groups'] as $g)
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td class="mono">{{ $g['group_code'] }}</td>
                    <td colspan="2">{{ $g['group_name'] }}</td>
                </tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['balance'], 3) }}</td>
                    </tr>
                @endforeach
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td></td>
                    <td>Subtotal — {{ $g['group_name'] }}</td>
                    <td class="r mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty-row">No asset balances recorded as of {{ $report['as_of'] }}.</td></tr>
            @endforelse
            <tr style="background: #f1f5f9; font-weight: bold;">
                <td></td>
                <td>TOTAL ASSETS</td>
                <td class="r mono">{{ number_format((float) $t['assets'], 3) }}</td>
            </tr>

            <tr style="background: #e2e8f0; font-weight: bold;"><td colspan="3">LIABILITIES</td></tr>
            @forelse($report['liability_groups'] as $g)
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td class="mono">{{ $g['group_code'] }}</td>
                    <td colspan="2">{{ $g['group_name'] }}</td>
                </tr>
                @foreach($g['accounts'] as $a)
                    <tr>
                        <td class="mono">{{ $a['account_code'] }}</td>
                        <td style="padding-left: 16px;">{{ $a['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $a['balance'], 3) }}</td>
                    </tr>
                @endforeach
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td></td>
                    <td>Subtotal — {{ $g['group_name'] }}</td>
                    <td class="r mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty-row">No liability balances recorded as of {{ $report['as_of'] }}.</td></tr>
            @endforelse
            <tr style="background: #f8fafc; font-weight: bold;">
                <td></td>
                <td>Total Liabilities</td>
                <td class="r mono">{{ number_format((float) $t['liabilities'], 3) }}</td>
            </tr>

            <tr style="background: #e2e8f0; font-weight: bold;"><td colspan="3">EQUITY</td></tr>
            @foreach($report['equity_groups'] as $g)
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td class="mono">{{ $g['group_code'] }}</td>
                    <td colspan="2">{{ $g['group_name'] }}</td>
                </tr>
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
                <td class="r mono {{ $t['current_year_profit'] < 0 ? 'overdue' : 'credit' }}">{{ number_format((float) $t['current_year_profit'], 3) }}</td>
            </tr>
            <tr style="background: #f8fafc; font-weight: bold;">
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
