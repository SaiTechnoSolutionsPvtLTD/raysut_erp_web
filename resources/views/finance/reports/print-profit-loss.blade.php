@extends('finance.reports.print-layout', [
    'title' => 'Profit & Loss (T-Format) — ' . $report['date_from'] . ' to ' . $report['date_to'],
    'banner' => 'PROFIT & LOSS STATEMENT — T-FORMAT (' . $report['date_from'] . ' to ' . $report['date_to'] . ')',
    'orientation' => 'landscape',
])

@section('content')
    @php
        $t = $report['totals'];
        $gp = (float) $t['gross_profit'];
        $net = (float) $t['net_profit'];
    @endphp

    <style>
        .t-wrap { width: 100%; border-collapse: collapse; border: 1.5px solid #0f172a; margin-bottom: 10px; }
        .t-wrap > thead > tr > th { background: #0f172a; color: #fff; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; padding: 6px 8px; border: 1px solid #0f172a; }
        .t-side { width: 50%; vertical-align: top; padding: 0; border: 1px solid #64748b; }
        .t-side.left { border-right: 2px solid #0f172a; }
        .t-inner { width: 100%; border-collapse: collapse; }
        .t-inner th, .t-inner td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 9.5px; text-align: left; }
        .t-inner th { background: #f8fafc; color: #475569; font-size: 8.5px; text-transform: uppercase; border-bottom: 1px solid #94a3b8; }
        .t-sec td { background: #eef2ff; font-weight: 700; text-transform: uppercase; font-size: 9px; color: #0f172a; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; }
        .t-grp td { background: #f8fafc; font-weight: 700; color: #0f172a; }
        .t-sub td { background: #f1f5f9; font-weight: 700; border-top: 1px solid #64748b; border-bottom: 1px solid #64748b; }
        .t-carry td { background: #ecfdf5; font-weight: 700; color: #047857; border-top: 1px solid #6ee7b7; border-bottom: 1px solid #6ee7b7; }
        .t-loss td { background: #fff1f2; font-weight: 700; color: #be123c; border-top: 1px solid #fda4af; border-bottom: 1px solid #fda4af; }
        .t-grand td { background: #f1f5f9; font-weight: 700; font-size: 10.5px; padding: 6px 8px; border-top: 1.5px solid #0f172a; border-bottom: 1.5px solid #0f172a; }
    </style>

    <table class="t-wrap">
        <thead>
            <tr>
                <th style="width: 50%; border-right: 2px solid #fff;">EXPENSES (Debit)</th>
                <th style="width: 50%;">INCOME (Credit)</th>
            </tr>
        </thead>
        <tbody>
            {{-- Tier 1: Direct Costs + Gross Profit c/d vs Sales & Operating Income --}}
            <tr>
                <td class="t-side left">
                    <table class="t-inner">
                        <thead>
                            <tr>
                                <th style="width: 52px;">Code</th>
                                <th>Particulars</th>
                                <th class="r" style="width: 82px;">Amount (OMR)</th>
                                <th class="r" style="width: 52px;">% Inc.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="t-sec"><td colspan="4">Direct Costs (Cost of Sales)</td></tr>
                            @foreach($report['direct_costs']['groups'] as $g)
                                <tr class="t-grp"><td class="mono">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td></td>
                                <td>Total Direct Costs</td>
                                <td class="r mono">{{ number_format((float) $t['direct_costs'], 3) }}</td>
                                <td class="r mono">{{ number_format((float) $t['direct_costs_pct'], 2) }}%</td>
                            </tr>
                            @if($gp >= 0)
                                <tr class="t-carry">
                                    <td></td>
                                    <td>Gross Profit c/d</td>
                                    <td class="r mono">{{ number_format($gp, 3) }}</td>
                                    <td class="r mono">{{ number_format((float) $t['gross_profit_pct'], 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sub">
                                <td></td>
                                <td>Trading Total</td>
                                <td class="r mono">{{ number_format((float) $t['trading_side_total'], 3) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </td>

                <td class="t-side">
                    <table class="t-inner">
                        <thead>
                            <tr>
                                <th style="width: 52px;">Code</th>
                                <th>Particulars</th>
                                <th class="r" style="width: 82px;">Amount (OMR)</th>
                                <th class="r" style="width: 52px;">% Inc.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="t-sec"><td colspan="4">Sales &amp; Operating Income</td></tr>
                            @foreach($report['income']['operating_groups'] as $g)
                                <tr class="t-grp"><td class="mono">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td></td>
                                <td>Total Sales &amp; Operating Income</td>
                                <td class="r mono">{{ number_format((float) $t['income'], 3) }}</td>
                                <td class="r mono">{{ number_format((float) $t['income_pct'], 2) }}%</td>
                            </tr>
                            @if($gp < 0)
                                <tr class="t-loss">
                                    <td></td>
                                    <td>Gross Loss c/d</td>
                                    <td class="r mono">{{ number_format(abs($gp), 3) }}</td>
                                    <td class="r mono">{{ number_format(abs((float) $t['gross_profit_pct']), 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sub">
                                <td></td>
                                <td>Trading Total</td>
                                <td class="r mono">{{ number_format((float) $t['trading_side_total'], 3) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>

            {{-- Tier 2: Indirect Costs + Net Profit vs Gross Profit b/d + Other Income + Net Loss --}}
            <tr>
                <td class="t-side left">
                    <table class="t-inner">
                        <tbody>
                            @if($gp < 0)
                                <tr class="t-loss">
                                    <td style="width: 52px;"></td>
                                    <td>Gross Loss b/d</td>
                                    <td class="r mono" style="width: 82px;">{{ number_format(abs($gp), 3) }}</td>
                                    <td class="r mono" style="width: 52px;">{{ number_format(abs((float) $t['gross_profit_pct']), 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sec"><td colspan="4">Indirect Costs (Operating &amp; Overheads)</td></tr>
                            @foreach($report['indirect_costs']['groups'] as $g)
                                <tr class="t-grp"><td class="mono" style="width: 52px;">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td style="width: 52px;"></td>
                                <td>Total Indirect Costs</td>
                                <td class="r mono" style="width: 82px;">{{ number_format((float) $t['indirect_costs'], 3) }}</td>
                                <td class="r mono" style="width: 52px;">{{ number_format((float) $t['indirect_costs_pct'], 2) }}%</td>
                            </tr>
                            @if($net >= 0)
                                <tr class="t-carry">
                                    <td></td>
                                    <td>Net Profit</td>
                                    <td class="r mono">{{ number_format($net, 3) }}</td>
                                    <td class="r mono">{{ number_format((float) $t['net_profit_pct'], 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sub">
                                <td></td>
                                <td>Profit &amp; Loss Total</td>
                                <td class="r mono">{{ number_format((float) $t['pnl_side_total'], 3) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </td>

                <td class="t-side">
                    <table class="t-inner">
                        <tbody>
                            @if($gp >= 0)
                                <tr class="t-carry">
                                    <td style="width: 52px;"></td>
                                    <td>Gross Profit b/d</td>
                                    <td class="r mono" style="width: 82px;">{{ number_format($gp, 3) }}</td>
                                    <td class="r mono" style="width: 52px;">{{ number_format((float) $t['gross_profit_pct'], 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sec"><td colspan="4">Other Income / Gains</td></tr>
                            @foreach($report['income']['other_groups'] as $g)
                                <tr class="t-grp"><td class="mono" style="width: 52px;">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 14px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td style="width: 52px;"></td>
                                <td>Total Other Income</td>
                                <td class="r mono" style="width: 82px;">{{ number_format((float) $t['other'], 3) }}</td>
                                <td class="r mono" style="width: 52px;">{{ number_format((float) $t['other_pct'], 2) }}%</td>
                            </tr>
                            @if($net < 0)
                                <tr class="t-loss">
                                    <td></td>
                                    <td>Net Loss</td>
                                    <td class="r mono">{{ number_format(abs($net), 3) }}</td>
                                    <td class="r mono">{{ number_format(abs((float) $t['net_profit_pct']), 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sub">
                                <td></td>
                                <td>Profit &amp; Loss Total</td>
                                <td class="r mono">{{ number_format((float) $t['pnl_side_total'], 3) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>

            {{-- Grand T-Format Footer --}}
            <tr class="t-grand">
                <td class="left" style="border-right: 2px solid #0f172a;">
                    <span style="float: left;">TOTAL EXPENSES {{ $net >= 0 ? '+ NET PROFIT' : '' }}</span>
                    <span class="mono" style="float: right;">{{ number_format((float) $t['t_left_total'], 3) }} OMR</span>
                </td>
                <td>
                    <span style="float: left;">TOTAL INCOME {{ $net < 0 ? '+ NET LOSS' : '' }}</span>
                    <span class="mono" style="float: right;">{{ number_format((float) $t['t_right_total'], 3) }} OMR</span>
                </td>
            </tr>
        </tbody>
    </table>
@endsection
