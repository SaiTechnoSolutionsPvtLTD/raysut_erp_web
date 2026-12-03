@extends('finance.reports.print-layout', [
    'title' => $title,
    'banner' => $banner,
    'orientation' => $orientation ?? 'portrait',
])

@section('content')
    @if($mode === 'balance-summary')
        @php $t = $summary['totals']; @endphp
        <table class="tbl">
            <thead>
                <tr>
                    <th>Code</th>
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
                        <td class="r mono">{{ number_format((float) $row['paid'], 3) }}</td>
                        <td class="r mono {{ $row['overdue'] > 0 ? 'bad' : '' }}">{{ number_format((float) $row['overdue'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['balance'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;">No posted supplier activity recorded.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">TOTALS ({{ $t['supplier_count'] }} Suppliers)</td>
                    <td class="r mono">{{ $t['bill_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $t['billed'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['paid'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['overdue'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['balance'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($mode === 'bills')
        <table class="tbl">
            <thead>
                <tr>
                    <th>Bill No</th>
                    <th>Vendor Ref</th>
                    <th>Bill Date</th>
                    <th>Due Date</th>
                    <th class="r">Overdue Days</th>
                    <th class="r">Total (OMR)</th>
                    <th class="r">Paid (OMR)</th>
                    <th class="r">Balance (OMR)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bills as $b)
                    <tr>
                        <td class="mono">{{ $b['bill_no'] }}</td>
                        <td class="mono">{{ $b['supplier_bill_ref'] ?: '—' }}</td>
                        <td class="mono">{{ $b['bill_date'] }}</td>
                        <td class="mono">{{ $b['due_date'] }}</td>
                        <td class="r mono">{{ $b['days_overdue'] }}</td>
                        <td class="r mono">{{ number_format((float) $b['base_amount'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $b['paid_amount'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $b['balance'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;">No outstanding bills.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">TOTAL OUTSTANDING</td>
                    <td class="r mono">{{ number_format((float) $bills->sum('base_amount'), 3) }}</td>
                    <td class="r mono">{{ number_format((float) $bills->sum('paid_amount'), 3) }}</td>
                    <td class="r mono">{{ number_format((float) $bills->sum('balance'), 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($mode === 'statement')
        <table class="tbl">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th class="r">Debit (OMR)</th>
                    <th class="r">Credit (OMR)</th>
                    <th class="r">Running Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse($statement['rows'] as $row)
                    <tr>
                        <td class="mono">{{ $row['date'] }}</td>
                        <td>{{ $row['type'] }}</td>
                        <td class="mono">{{ $row['reference'] }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="r mono">{{ $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '' }}</td>
                        <td class="r mono">{{ $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '' }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['running_balance'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;">No statement transactions found.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">STATEMENT TOTALS / CLOSING BALANCE</td>
                    <td class="r mono">{{ number_format((float) $statement['total_debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $statement['total_credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $statement['closing_balance'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($mode === 'ageing-detail')
        @php $t = $detail['totals']; @endphp
        <table class="tbl">
            <thead>
                <tr>
                    <th>Bill No</th>
                    <th>Supplier</th>
                    <th>Bill Date</th>
                    <th>Due Date</th>
                    <th class="r">Days</th>
                    <th class="r">Current</th>
                    <th class="r">1-30</th>
                    <th class="r">31-60</th>
                    <th class="r">60+</th>
                    <th class="r">Balance (OMR)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($detail['rows'] as $row)
                    <tr>
                        <td class="mono">{{ $row['bill_no'] }}</td>
                        <td>{{ $row['supplier_code'] }} — {{ $row['supplier_name'] }}</td>
                        <td class="mono">{{ $row['bill_date'] }}</td>
                        <td class="mono">{{ $row['due_date'] }}</td>
                        <td class="r mono">{{ $row['days_overdue'] }}</td>
                        <td class="r mono">{{ number_format((float) $row['current'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['days_1_30'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $row['days_31_60'], 3) }}</td>
                        <td class="r mono {{ $row['days_60_plus'] > 0 ? 'bad' : '' }}">{{ number_format((float) $row['days_60_plus'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['balance'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="10" style="text-align:center;">No unpaid supplier bills as of {{ $detail['as_of_date'] }}.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">TOTALS ({{ $t['bill_count'] }} Bills)</td>
                    <td class="r mono">{{ number_format((float) $t['current'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['days_1_30'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['days_31_60'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['days_60_plus'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['total'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
@endsection
