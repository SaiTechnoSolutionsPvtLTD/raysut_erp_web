@extends('finance.pdf.layout')

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 20%;">
                <span class="meta-lbl">As-Of Date</span>
                <span class="meta-val mono">{{ $asOfDate }}</span>
            </td>
            <td style="width: 40%;">
                <span class="meta-lbl">Customer Filter</span>
                <span class="meta-val">{{ $customerLabel }}</span>
            </td>
            <td style="width: 40%;">
                <span class="meta-lbl">Branch Scope</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
        </tr>
    </table>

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
            @forelse($report['rows'] as $row)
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
                    <td colspan="8" class="empty-row">No open receivables match the selected filters as of {{ $asOfDate }}.</td>
                </tr>
            @endforelse
        </tbody>
        @php $t = $report['totals']; @endphp
        <tfoot>
            <tr>
                <td colspan="2" class="r">Totals</td>
                <td class="r mono">{{ (int) $t['invoice_count'] }}</td>
                <td class="r mono">{{ number_format((float) $t['current'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['days_1_30'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['days_31_60'], 3) }}</td>
                <td class="r mono overdue">{{ number_format((float) $t['days_60_plus'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['total'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
