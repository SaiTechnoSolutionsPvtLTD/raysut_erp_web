@extends('finance.pdf.layout')

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 24%;">
                <span class="meta-lbl">Supplier Code</span>
                <span class="meta-val mono">{{ $supplier->supplier_code }}</span>
            </td>
            <td style="width: 40%;">
                <span class="meta-lbl">Supplier Name</span>
                <span class="meta-val">{{ $supplier->supplier_name }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Currency</span>
                <span class="meta-val mono">{{ strtoupper((string) ($supplier->currency_code ?: 'OMR')) }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Payment Terms</span>
                <span class="meta-val">{{ $paymentTermsLabel }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="meta-lbl">Branch Scope</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td>
                <span class="meta-lbl">As-Of Date</span>
                <span class="meta-val mono">{{ $asOfDate }}</span>
            </td>
            <td>
                <span class="meta-lbl">AP Ledger Balance</span>
                <span class="meta-val mono">{{ number_format((float) $ledgerBalance, 3) }} OMR</span>
            </td>
        </tr>
    </table>

    <table class="data-tbl">
        <thead>
            <tr>
                <th>Bill no</th>
                <th>Vendor ref</th>
                <th>Date</th>
                <th>Due date</th>
                <th class="r">Days overdue</th>
                <th class="r">Foreign balance</th>
                <th class="r">Total (OMR)</th>
                <th class="r">Paid (OMR)</th>
                <th class="r">Balance (OMR)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bills as $bill)
                <tr>
                    <td class="mono">{{ $bill['bill_no'] }}</td>
                    <td class="mono">{{ $bill['supplier_bill_ref'] ?: '—' }}</td>
                    <td>{{ $bill['bill_date'] }}</td>
                    <td>{{ $bill['due_date'] }}</td>
                    <td class="r {{ $bill['days_overdue'] > 0 ? 'overdue' : '' }}">{{ $bill['days_overdue'] }}</td>
                    <td class="r mono">{{ $bill['currency_code'] }} {{ number_format((float) $bill['foreign_balance'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $bill['base_amount'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $bill['paid_amount'], 3) }}</td>
                    <td class="r mono"><strong>{{ number_format((float) $bill['balance'], 3) }}</strong></td>
                    <td>{{ str_replace('_', ' ', $bill['status']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="empty-row">No outstanding bills for this supplier.</td>
                </tr>
            @endforelse
        </tbody>
        @if($bills->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="6" class="r">Totals</td>
                    <td class="r mono">{{ number_format((float) $totals['base_amount'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $totals['paid_amount'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $totals['balance'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
