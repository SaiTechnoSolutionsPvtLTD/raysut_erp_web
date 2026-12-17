@php
    $t = $report['totals'];
    $currency = $baseCode ?? 'OMR';
    $liabFirst = (bool) config('finance.balance_sheet_liabilities_first', true);

    $liabEqCol = [
        'key' => 'liabilities-equity',
        'header' => 'LIABILITIES & EQUITY',
        'total_label' => 'TOTAL LIABILITIES & EQUITY',
        'total' => (float) $t['liabilities_and_equity'],
    ];

    $assetsCol = [
        'key' => 'assets',
        'header' => 'ASSETS',
        'total_label' => 'TOTAL ASSETS',
        'total' => (float) $t['assets'],
    ];

    $cols = $liabFirst ? [$liabEqCol, $assetsCol] : [$assetsCol, $liabEqCol];
@endphp

<style>
    .bs2-wrap { width: 100%; border-collapse: collapse; border: 1.5px solid #0f172a; margin-bottom: 10px; }
    .bs2-wrap > thead > tr > th { background: #0f172a; color: #fff; font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; padding: 6px 8px; border: 1px solid #0f172a; text-align: left; }
    .bs2-wrap > thead > tr > th.bs2-left-th { border-right: 2px solid #fff; }
    .bs2-side { width: 50%; vertical-align: top; padding: 0; border: 1px solid #64748b; }
    .bs2-side.bs2-left { border-right: 2px solid #0f172a; }
    .bs2-inner { width: 100%; border-collapse: collapse; }
    .bs2-inner th, .bs2-inner td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 9px; text-align: left; }
    .bs2-inner th { background: #f8fafc; color: #475569; font-size: 8px; text-transform: uppercase; border-bottom: 1px solid #94a3b8; }
    .bs2-sec td { background: #e2e8f0; font-weight: 700; text-transform: uppercase; font-size: 8.5px; color: #0f172a; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; }
    .bs2-grp td { background: #f8fafc; font-weight: 700; color: #0f172a; }
    .bs2-sub td { background: #f1f5f9; font-weight: 700; border-top: 1px solid #64748b; border-bottom: 1px solid #64748b; }
    .bs2-foot td { background: #f1f5f9; font-weight: 700; font-size: 10px; padding: 6px 8px; border-top: 1.5px solid #0f172a; border-bottom: 1.5px solid #0f172a; }
    .bs2-foot td.bs2-left { border-right: 2px solid #0f172a; }
    .bs2-r { text-align: right; }
    .bs2-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
</style>

<table class="bs2-wrap">
    <thead>
        <tr>
            <th style="width: 50%;" class="bs2-left-th">{{ $cols[0]['header'] }}</th>
            <th style="width: 50%;">{{ $cols[1]['header'] }}</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            @foreach($cols as $idx => $col)
                <td class="bs2-side {{ $idx === 0 ? 'bs2-left' : 'bs2-right' }}" data-bs-side="{{ $idx === 0 ? 'left' : 'right' }}" data-bs-section="{{ $col['key'] }}">
                    <table class="bs2-inner">
                        <thead>
                            <tr>
                                <th style="width: 54px;">Code</th>
                                <th>Account / Group</th>
                                <th class="bs2-r" style="width: 90px;">Balance ({{ $currency }})</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($col['key'] === 'liabilities-equity')
                                <tr class="bs2-sec"><td colspan="3">LIABILITIES</td></tr>
                                @forelse($report['liability_groups'] as $g)
                                    <tr class="bs2-grp">
                                        <td class="bs2-mono">{{ $g['group_code'] }}</td>
                                        <td colspan="2">{{ $g['group_name'] }}</td>
                                    </tr>
                                    @foreach($g['accounts'] as $a)
                                        <tr>
                                            <td class="bs2-mono">{{ $a['account_code'] }}</td>
                                            <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                            <td class="bs2-r bs2-mono">{{ number_format((float) $a['balance'], 3) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bs2-sub">
                                        <td></td>
                                        <td>Subtotal — {{ $g['group_name'] }}</td>
                                        <td class="bs2-r bs2-mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" style="text-align: center; color: #64748b;">No liability balances recorded as of {{ $report['as_of'] }}.</td></tr>
                                @endforelse
                                <tr class="bs2-sub">
                                    <td></td>
                                    <td>Total Liabilities</td>
                                    <td class="bs2-r bs2-mono">{{ number_format((float) $t['liabilities'], 3) }}</td>
                                </tr>

                                <tr class="bs2-sec"><td colspan="3">EQUITY</td></tr>
                                @foreach($report['equity_groups'] as $g)
                                    <tr class="bs2-grp">
                                        <td class="bs2-mono">{{ $g['group_code'] }}</td>
                                        <td colspan="2">{{ $g['group_name'] }}</td>
                                    </tr>
                                    @foreach($g['accounts'] as $a)
                                        <tr>
                                            <td class="bs2-mono">{{ $a['account_code'] }}</td>
                                            <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                            <td class="bs2-r bs2-mono">{{ number_format((float) $a['balance'], 3) }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                                <tr>
                                    <td class="bs2-mono">CY-PNL</td>
                                    <td style="padding-left: 14px;">Current Year Profit / (Loss) ({{ $report['fy_start'] }} to {{ $report['as_of'] }})</td>
                                    <td class="bs2-r bs2-mono">{{ number_format((float) $t['current_year_profit'], 3) }}</td>
                                </tr>
                                <tr class="bs2-sub">
                                    <td></td>
                                    <td>Total Equity</td>
                                    <td class="bs2-r bs2-mono">{{ number_format((float) $t['equity_total'], 3) }}</td>
                                </tr>
                            @else
                                <tr class="bs2-sec"><td colspan="3">ASSETS</td></tr>
                                @forelse($report['asset_groups'] as $g)
                                    <tr class="bs2-grp">
                                        <td class="bs2-mono">{{ $g['group_code'] }}</td>
                                        <td colspan="2">{{ $g['group_name'] }}</td>
                                    </tr>
                                    @foreach($g['accounts'] as $a)
                                        <tr>
                                            <td class="bs2-mono">{{ $a['account_code'] }}</td>
                                            <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                            <td class="bs2-r bs2-mono">{{ number_format((float) $a['balance'], 3) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bs2-sub">
                                        <td></td>
                                        <td>Subtotal — {{ $g['group_name'] }}</td>
                                        <td class="bs2-r bs2-mono">{{ number_format((float) $g['subtotal'], 3) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" style="text-align: center; color: #64748b;">No asset balances recorded as of {{ $report['as_of'] }}.</td></tr>
                                @endforelse
                            @endif
                        </tbody>
                    </table>
                </td>
            @endforeach
        </tr>
    </tbody>
    <tfoot>
        <tr class="bs2-foot">
            @foreach($cols as $idx => $col)
                <td class="{{ $idx === 0 ? 'bs2-left' : 'bs2-right' }}">
                    <span style="float: left;">{{ $col['total_label'] }}</span>
                    <span class="bs2-mono" style="float: right;">{{ number_format((float) $col['total'], 3) }} {{ $currency }}</span>
                </td>
            @endforeach
        </tr>
    </tfoot>
</table>
