@extends('finance.pdf.layout')

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 30%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $from }} to {{ $to }}</span>
            </td>
            <td style="width: 25%;">
                <span class="meta-lbl">Section</span>
                <span class="meta-val">{{ $tab === 'summary' ? 'Cash & Bank Summary' : ($tab === 'bank' ? 'Bank Book' : 'Cash Book') }}</span>
            </td>
            <td style="width: 45%;">
                <span class="meta-lbl">Account</span>
                <span class="meta-val">
                    @if($tab === 'summary')
                        All Cash &amp; Bank Accounts
                    @elseif($book)
                        <span class="mono">{{ $book['account']->account_code }}</span> &mdash; {{ $book['account']->account_name }}
                    @else
                        None
                    @endif
                </span>
            </td>
        </tr>
    </table>

    @if($tab === 'summary' && $summary)
        @php $tot = $summary['totals']; @endphp
        <table class="data-tbl">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Account Code</th>
                    <th>Account Name</th>
                    <th class="r">Opening (OMR)</th>
                    <th class="r">Receipts (OMR)</th>
                    <th class="r">Payments (OMR)</th>
                    <th class="r">Closing (OMR)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($summary['rows'] as $row)
                    <tr>
                        <td>{{ $row['kind'] }}</td>
                        <td class="mono">{{ $row['account_code'] }}</td>
                        <td>{{ $row['account_name'] }}</td>
                        <td class="r mono">{{ number_format((float) $row['opening'], 3) }}</td>
                        <td class="r mono credit">{{ number_format((float) $row['receipts'], 3) }}</td>
                        <td class="r mono overdue">{{ number_format((float) $row['payments'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['closing'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty-row">No cash or bank accounts configured.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="r">Grand Total</td>
                    <td class="r mono">{{ number_format((float) $tot['opening'], 3) }}</td>
                    <td class="r mono credit">{{ number_format((float) $tot['receipts'], 3) }}</td>
                    <td class="r mono overdue">{{ number_format((float) $tot['payments'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $tot['closing'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($book)
        <table class="data-tbl">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Voucher No</th>
                    <th>Type</th>
                    <th>Narration</th>
                    <th>Party</th>
                    <th class="r">Receipt (Dr)</th>
                    <th class="r">Payment (Cr)</th>
                    <th class="r">Balance (OMR)</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td class="mono">{{ $book['date_from'] }}</td>
                    <td colspan="4">Opening Balance (before {{ $book['date_from'] }})</td>
                    <td class="r">&mdash;</td>
                    <td class="r">&mdash;</td>
                    <td class="r mono">{{ number_format((float) $book['opening_balance'], 3) }}</td>
                </tr>
                @forelse($book['rows'] as $row)
                    <tr>
                        <td class="mono">{{ $row['date'] }}</td>
                        <td class="mono">{{ $row['voucher_no'] }}</td>
                        <td>{{ $row['type_label'] }}</td>
                        <td>{{ $row['narration'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        <td class="r mono credit">{{ number_format((float) $row['receipt'], 3) }}</td>
                        <td class="r mono overdue">{{ number_format((float) $row['payment'], 3) }}</td>
                        <td class="r mono"><strong>{{ number_format((float) $row['running_balance'], 3) }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="empty-row">No transactions recorded in this date range.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="r">Totals &amp; Closing Balance</td>
                    <td class="r mono credit">{{ number_format((float) $book['total_receipts'], 3) }}</td>
                    <td class="r mono overdue">{{ number_format((float) $book['total_payments'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $book['closing_balance'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @else
        <p class="empty-row">No cash or bank account found.</p>
    @endif
@endsection
