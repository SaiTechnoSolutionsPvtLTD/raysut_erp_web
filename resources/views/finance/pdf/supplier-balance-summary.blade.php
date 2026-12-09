@extends('finance.pdf.layout')

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 34%;">
                <span class="meta-lbl">Report Scope</span>
                <span class="meta-val">All Suppliers (AP Summary)</span>
            </td>
            <td style="width: 34%;">
                <span class="meta-lbl">Branch Scope</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 16%;">
                <span class="meta-lbl">As-Of Date</span>
                <span class="meta-val mono">{{ $summary['as_of_date'] }}</span>
            </td>
            <td style="width: 16%;">
                <span class="meta-lbl">Total Balance</span>
                <span class="meta-val mono">{{ number_format((float) ($summary['totals']['balance'] ?? 0), 3) }} OMR</span>
            </td>
        </tr>
    </table>

    <table class="data-tbl">
        <thead>
            <tr>
                <th>Supplier Code</th>
                <th>Supplier Name</th>
                <th>Curr</th>
                <th class="r">Bills</th>
                <th class="r">Total Billed (OMR)</th>
                <th class="r">Total Paid (OMR)</th>
                <th class="r">Overdue (OMR)</th>
                <th class="r">Balance (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($summary['rows'] as $row)
                <tr>
                    <td class="mono">{{ $row['supplier_code'] }}</td>
                    <td>{{ $row['supplier_name'] }}</td>
                    <td class="mono">{{ $row['currency_code'] }}</td>
                    <td class="r mono">{{ $row['bill_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['billed'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $row['paid'], 3) }}</td>
                    <td class="r mono {{ (float) $row['overdue'] > 0 ? 'overdue' : '' }}">{{ number_format((float) $row['overdue'], 3) }}</td>
                    <td class="r mono"><strong>{{ number_format((float) $row['balance'], 3) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="empty-row">No posted supplier activity recorded.</td>
                </tr>
            @endforelse
        </tbody>
        @if($summary['rows']->isNotEmpty())
            @php $t = $summary['totals']; @endphp
            <tfoot>
                <tr>
                    <td colspan="3" class="r">Totals</td>
                    <td class="r mono">{{ $t['bill_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $t['billed'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $t['paid'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['overdue'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['balance'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
