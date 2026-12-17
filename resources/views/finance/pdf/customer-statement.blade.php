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
                <th>Date</th>
                <th>Type</th>
                <th>Reference</th>
                <th>Description</th>
                <th>Branch</th>
                <th class="r">Debit (OMR)</th>
                <th class="r">Credit (OMR)</th>
                <th class="r">Running balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['type_label'] ?? match(strtoupper((string) ($row['type'] ?? ''))) { 'RECEIPT', 'PAYMENT' => 'Receipt', 'CREDIT_NOTE' => 'Credit Note', 'INVOICE' => 'Invoice', default => $row['type'] } }}</td>
                    <td class="mono">{{ $row['reference'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['branch_name'] }}</td>
                    <td class="r mono">{{ (float) $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '—' }}</td>
                    <td class="r mono credit">{{ (float) $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '—' }}</td>
                    <td class="r mono"><strong>{{ number_format((float) $row['running_balance'], 3) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="empty-row">No invoices or payments recorded for this customer.</td>
                </tr>
            @endforelse
        </tbody>
        @if(count($statement['rows']) > 0)
            <tfoot>
                <tr>
                    <td colspan="5" class="r">Statement totals</td>
                    <td class="r mono">{{ number_format((float) $statement['total_debit'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $statement['total_credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $statement['closing_balance'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
