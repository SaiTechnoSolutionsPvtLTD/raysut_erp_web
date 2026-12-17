@extends('finance.pdf.layout')

@section('pdf_header')
    @include('partials.pdf-document-header', [
        'includeHeaderStyles' => true,
        'embedLogoDataUri' => true,
        'docTitle' => $title,
        'docSubtitle' => 'As of ' . $asOfDate,
    ])
@endsection

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 18%;">
                <span class="meta-lbl">As-Of Date</span>
                <span class="meta-val mono">{{ $asOfDate }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Channel Scope</span>
                <span class="meta-val">{{ $channelLabel ?? 'All Channels (Wholesale & Retail)' }}</span>
            </td>
            <td style="width: 29%;">
                <span class="meta-lbl">Customer Filter</span>
                <span class="meta-val">{{ $customerLabel }}</span>
            </td>
            <td style="width: 29%;">
                <span class="meta-lbl">Branch Scope</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
        </tr>
    </table>

    @php
        $activeChannel = strtoupper((string) ($channel ?? ($report['channel'] ?? 'ALL')));
        $sectionsToShow = $activeChannel === 'ALL' ? ['WHOLESALE', 'RETAIL'] : [$activeChannel];
        $t = $report['totals'];
    @endphp

    @foreach($sectionsToShow as $secKey)
        @php
            $sec = $report['channels'][$secKey] ?? ['label' => ucfirst(strtolower($secKey)), 'rows' => [], 'totals' => ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_60_plus' => 0, 'total' => 0, 'invoice_count' => 0]];
            $st = $sec['totals'];
        @endphp
        <div style="font-weight: 700; font-size: 10px; margin: 10px 0 4px; color: #0f172a;">{{ $sec['label'] }} Receivables Ageing</div>
        <table class="data-tbl">
            <thead>
                <tr>
                    <th>Customer Code</th>
                    <th>Customer Name</th>
                    <th class="r">Invoices</th>
                    <th class="r">Current</th>
                    <th class="r">1–30</th>
                    <th class="r">31–60</th>
                    <th class="r">60+</th>
                    <th class="r">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sec['rows'] as $row)
                    <tr>
                        <td class="mono">{{ $row['customer_code'] }}</td>
                        <td>{{ $row['customer_name'] }}</td>
                        <td class="r mono">{{ (int) $row['invoice_count'] }}</td>
                        <td class="r mono">{{ number_format((float) $row['current'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['days_1_30'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['days_31_60'], 3) }}</td>
                        <td class="r mono {{ (float) $row['days_60_plus'] > 0 ? 'overdue' : '' }}">{{ number_format((float) $row['days_60_plus'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['total'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="empty-row">No open {{ strtolower($sec['label']) }} receivables match the selected filters as of {{ $asOfDate }}.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="r">{{ $sec['label'] }} Subtotal</td>
                    <td class="r mono">{{ (int) $st['invoice_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $st['current'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $st['days_1_30'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $st['days_31_60'], 3) }}</td>
                    <td class="r mono overdue">{{ number_format((float) $st['days_60_plus'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $st['total'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @endforeach

    @if($activeChannel === 'ALL')
        <div style="font-weight: 700; font-size: 10px; margin: 12px 0 4px; color: #0f172a;">Grand Total (Wholesale + Retail)</div>
        <table class="data-tbl">
            <thead>
                <tr>
                    <th colspan="2">Channel</th>
                    <th class="r">Invoices</th>
                    <th class="r">Current</th>
                    <th class="r">1–30</th>
                    <th class="r">31–60</th>
                    <th class="r">60+</th>
                    <th class="r">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach(['WHOLESALE', 'RETAIL'] as $sumKey)
                    @php $sumSec = $report['channels'][$sumKey]; $sumT = $sumSec['totals']; @endphp
                    <tr>
                        <td colspan="2">{{ $sumSec['label'] }} Subtotal</td>
                        <td class="r mono">{{ (int) $sumT['invoice_count'] }}</td>
                        <td class="r mono">{{ number_format((float) $sumT['current'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $sumT['days_1_30'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $sumT['days_31_60'], 3) }}</td>
                        <td class="r mono overdue">{{ number_format((float) $sumT['days_60_plus'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $sumT['total'], 3) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="r">Grand Total</td>
                    <td class="r mono">{{ (int) $t['invoice_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $t['current'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['days_1_30'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['days_31_60'], 3) }}</td>
                    <td class="r mono overdue">{{ number_format((float) $t['days_60_plus'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['total'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
@endsection
