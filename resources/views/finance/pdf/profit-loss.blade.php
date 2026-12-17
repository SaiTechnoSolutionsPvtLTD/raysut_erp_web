@extends('finance.pdf.layout')

@section('pdf_header')
    @include('partials.pdf-document-header', [
        'includeHeaderStyles' => true,
        'embedLogoDataUri' => true,
        'docTitle' => $title,
        'docSubtitle' => 'Period: ' . $asOfDate,
    ])
@endsection

@section('content')
    @php
        $t = $report['totals'];
        $gp = (float) $t['gross_profit'];
        $net = (float) $t['net_profit'];
    @endphp

    <style>
        .t-wrap { width: 100%; border-collapse: collapse; border: 1.5px solid #0f172a; margin-bottom: 10px; }
        .t-wrap > thead > tr > th { background: #0f172a; color: #fff; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .05em; padding: 5px 8px; border: 1px solid #0f172a; text-align: left; }
        .t-side { width: 50%; vertical-align: top; padding: 0; border: 1px solid #64748b; }
        .t-side.left { border-right: 2px solid #0f172a; }
        .t-inner { width: 100%; border-collapse: collapse; }
        .t-inner th, .t-inner td { border-bottom: 1px solid #e2e8f0; padding: 3.5px 6px; font-size: 7.8pt; text-align: left; }
        .t-inner th { background: #f8fafc; color: #475569; font-size: 7pt; text-transform: uppercase; border-bottom: 1px solid #94a3b8; }
        .t-sec td { background: #eef2ff; font-weight: bold; text-transform: uppercase; font-size: 7.5pt; color: #0f172a; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; }
        .t-grp td { background: #f8fafc; font-weight: bold; color: #0f172a; }
        .t-sub td { background: #f1f5f9; font-weight: bold; border-top: 1px solid #64748b; border-bottom: 1px solid #64748b; }
        .t-carry td { background: #ecfdf5; font-weight: bold; color: #047857; border-top: 1px solid #6ee7b7; border-bottom: 1px solid #6ee7b7; }
        .t-loss td { background: #fff1f2; font-weight: bold; color: #be123c; border-top: 1px solid #fda4af; border-bottom: 1px solid #fda4af; }
        .t-grand td { background: #f1f5f9; font-weight: bold; font-size: 8.5pt; padding: 5px 8px; border-top: 1.5px solid #0f172a; border-bottom: 1.5px solid #0f172a; }
    </style>

    <table class="meta-box">
        <tr>
            <td style="width: 26%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $report['date_from'] }} to {{ $report['date_to'] }}</span>
            </td>
            <td style="width: 30%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 22%;">
                <span class="meta-lbl">Gross Profit / (Loss)</span>
                <span class="meta-val mono {{ $gp < 0 ? 'overdue' : 'credit' }}">{{ number_format($gp, 3) }} {{ $baseCode }}</span>
            </td>
            <td style="width: 22%;">
                <span class="meta-lbl">Net Profit / (Loss)</span>
                <span class="meta-val mono {{ $net < 0 ? 'overdue' : 'credit' }}">{{ number_format($net, 3) }} {{ $baseCode }}</span>
            </td>
        </tr>
    </table>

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
                                <th style="width: 48px;">Code</th>
                                <th>Particulars</th>
                                <th class="r" style="width: 78px;">Amount ({{ $baseCode }})</th>
                                <th class="r" style="width: 48px;">% Inc.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="t-sec"><td colspan="4">Direct Costs (Cost of Sales)</td></tr>
                            @foreach($report['direct_costs']['groups'] as $g)
                                <tr class="t-grp"><td class="mono">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 12px;">{{ $a['account_name'] }}</td>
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
                                <th style="width: 48px;">Code</th>
                                <th>Particulars</th>
                                <th class="r" style="width: 78px;">Amount ({{ $baseCode }})</th>
                                <th class="r" style="width: 48px;">% Inc.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="t-sec"><td colspan="4">Sales &amp; Operating Income</td></tr>
                            @foreach($report['income']['operating_groups'] as $g)
                                <tr class="t-grp"><td class="mono">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 12px;">{{ $a['account_name'] }}</td>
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
                                    <td style="width: 48px;"></td>
                                    <td>Gross Loss b/d</td>
                                    <td class="r mono" style="width: 78px;">{{ number_format(abs($gp), 3) }}</td>
                                    <td class="r mono" style="width: 48px;">{{ number_format(abs((float) $t['gross_profit_pct']), 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sec"><td colspan="4">Indirect Costs (Operating &amp; Overheads)</td></tr>
                            @foreach($report['indirect_costs']['groups'] as $g)
                                <tr class="t-grp"><td class="mono" style="width: 48px;">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 12px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td style="width: 48px;"></td>
                                <td>Total Indirect Costs</td>
                                <td class="r mono" style="width: 78px;">{{ number_format((float) $t['indirect_costs'], 3) }}</td>
                                <td class="r mono" style="width: 48px;">{{ number_format((float) $t['indirect_costs_pct'], 2) }}%</td>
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
                                    <td style="width: 48px;"></td>
                                    <td>Gross Profit b/d</td>
                                    <td class="r mono" style="width: 78px;">{{ number_format($gp, 3) }}</td>
                                    <td class="r mono" style="width: 48px;">{{ number_format((float) $t['gross_profit_pct'], 2) }}%</td>
                                </tr>
                            @endif
                            <tr class="t-sec"><td colspan="4">Other Income / Gains</td></tr>
                            @foreach($report['income']['other_groups'] as $g)
                                <tr class="t-grp"><td class="mono" style="width: 48px;">{{ $g['group_code'] }}</td><td colspan="3">{{ $g['group_name'] }}</td></tr>
                                @foreach($g['accounts'] as $a)
                                    <tr>
                                        <td class="mono">{{ $a['account_code'] }}</td>
                                        <td style="padding-left: 12px;">{{ $a['account_name'] }}</td>
                                        <td class="r mono">{{ number_format((float) $a['amount'], 3) }}</td>
                                        <td class="r mono">{{ number_format((float) $a['pct_of_income'], 2) }}%</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="t-sub">
                                <td style="width: 48px;"></td>
                                <td>Total Other Income</td>
                                <td class="r mono" style="width: 78px;">{{ number_format((float) $t['other'], 3) }}</td>
                                <td class="r mono" style="width: 48px;">{{ number_format((float) $t['other_pct'], 2) }}%</td>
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

            <tr class="t-grand">
                <td class="left" style="border-right: 2px solid #0f172a;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="border: 0; padding: 0; font-weight: bold;">TOTAL EXPENSES {{ $net >= 0 ? '+ NET PROFIT' : '' }}</td>
                            <td class="r mono" style="border: 0; padding: 0; font-weight: bold;">{{ number_format((float) $t['t_left_total'], 3) }} {{ $baseCode }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="border: 0; padding: 0; font-weight: bold;">TOTAL INCOME {{ $net < 0 ? '+ NET LOSS' : '' }}</td>
                            <td class="r mono" style="border: 0; padding: 0; font-weight: bold;">{{ number_format((float) $t['t_right_total'], 3) }} {{ $baseCode }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>
@endsection
