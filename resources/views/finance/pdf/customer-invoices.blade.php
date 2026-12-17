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
            <td style="width: 24%;">
                <span class="meta-lbl">Customer Code</span>
                <span class="meta-val mono">{{ $customer->customer_code }}</span>
            </td>
            <td style="width: 40%;">
                <span class="meta-lbl">Customer Name</span>
                <span class="meta-val">{{ $customer->customer_name }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Credit Limit</span>
                <span class="meta-val mono">{{ number_format((float) $creditSummary['credit_limit'], 3) }} OMR</span>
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
                <span class="meta-lbl">Ledger Balance</span>
                <span class="meta-val mono">{{ number_format((float) $ledgerBalance, 3) }} OMR</span>
            </td>
        </tr>
    </table>

    <table class="data-tbl">
        <thead>
            <tr>
                <th>Invoice no</th>
                <th>Date</th>
                <th>Due date</th>
                <th class="r">Days overdue</th>
                <th class="r">Total</th>
                <th class="r">Paid</th>
                <th class="r">Credited</th>
                <th class="r">Balance</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $inv)
                <tr>
                    <td class="mono">{{ $inv['invoice_no'] }}</td>
                    <td>{{ $inv['invoice_date'] }}</td>
                    <td>{{ $inv['due_date'] }}</td>
                    <td class="r {{ $inv['days_overdue'] > 0 ? 'overdue' : '' }}">{{ $inv['days_overdue'] }}</td>
                    <td class="r mono">{{ number_format((float) $inv['grand_total'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $inv['amount_paid'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) ($inv['credited_amount'] ?? 0), 3) }}</td>
                    <td class="r mono"><strong>{{ number_format((float) $inv['balance'], 3) }}</strong></td>
                    <td>{{ str_replace('_', ' ', $inv['status']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="empty-row">No outstanding invoices for this customer.</td>
                </tr>
            @endforelse
        </tbody>
        @if($invoices->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="4" class="r">Totals</td>
                    <td class="r mono">{{ number_format((float) $totals['grand_total'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $totals['amount_paid'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) ($totals['credited_amount'] ?? 0), 3) }}</td>
                    <td class="r mono">{{ number_format((float) $totals['balance'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
