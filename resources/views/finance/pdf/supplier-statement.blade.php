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
                <span class="meta-lbl">Closing Balance</span>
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
                <th class="r">Foreign amount</th>
                <th class="r">Debit (OMR)</th>
                <th class="r">Credit (OMR)</th>
                <th class="r">Running balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['type'] }}</td>
                    <td class="mono">{{ $row['reference'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['branch_name'] }}</td>
                    <td class="r mono">{{ $row['currency_code'] }} {{ number_format((float) $row['foreign_amount'], 3) }}</td>
                    <td class="r mono credit">{{ (float) $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '—' }}</td>
                    <td class="r mono">{{ (float) $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '—' }}</td>
                    <td class="r mono"><strong>{{ number_format((float) $row['running_balance'], 3) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="empty-row">No posted bills or payments found for this supplier.</td>
                </tr>
            @endforelse
        </tbody>
        @if(count($statement['rows']) > 0)
            <tfoot>
                <tr>
                    <td colspan="6" class="r">Statement totals</td>
                    <td class="r mono credit">{{ number_format((float) $statement['total_debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $statement['total_credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $statement['closing_balance'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
