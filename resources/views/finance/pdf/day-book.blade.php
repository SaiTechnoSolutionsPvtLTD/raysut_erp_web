@extends('finance.pdf.layout')

@section('content')
    <table class="meta-box">
        <tr>
            <td style="width: 28%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $from }} to {{ $to }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Category</span>
                <span class="meta-val">{{ $categoryLabel }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Source</span>
                <span class="meta-val">{{ $sourceLabel }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Scope</span>
                <span class="meta-val">{{ $includeCancelled ? 'Including Cancelled/Reversed' : 'Posted Only' }}</span>
            </td>
        </tr>
    </table>

    @if(! empty($report['is_truncated']))
        <div style="margin-bottom: 8px; padding: 5px 8px; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; font-size: 8pt; font-weight: bold;">
            Showing first {{ number_format((int) ($report['limit'] ?? 2000)) }} of {{ number_format((int) $report['total_count']) }}, narrow the filters. (Grand Total reflects all {{ number_format((int) $report['total_count']) }} vouchers.)
        </div>
    @endif

    <table class="data-tbl">
        <thead>
            <tr>
                <th>Date</th>
                <th>Voucher No</th>
                <th>Type</th>
                <th>Narration</th>
                <th>Status</th>
                <th class="r">Total Debit (OMR)</th>
                <th class="r">Total Credit (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['days'] as $day)
                @foreach($day['entries'] as $entry)
                    <tr>
                        <td class="mono">{{ $entry['date'] }}</td>
                        <td class="mono">{{ $entry['voucher_no'] }}</td>
                        <td>{{ $entry['type_label'] }}</td>
                        <td>{{ $entry['narration'] }}</td>
                        <td class="{{ ($entry['is_cancelled'] || ! empty($entry['is_reversal'])) ? 'overdue' : '' }}">
                            {{ $entry['status'] }}@if(! empty($entry['is_reversal'])) [REVERSAL]@endif
                        </td>
                        <td class="r mono">{{ number_format((float) $entry['total_debit'], 3) }}</td>
                        <td class="r mono">{{ number_format((float) $entry['total_credit'], 3) }}</td>
                    </tr>
                @endforeach
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td colspan="5" class="r">Day Subtotal &mdash; {{ $day['date_label'] }} ({{ $day['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $day['count']) }})</td>
                    <td class="r mono">{{ number_format((float) $day['subtotal_debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $day['subtotal_credit'], 3) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="empty-row">No vouchers match the selected date range and filters.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="r">Grand Total ({{ $report['grand']['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $report['grand']['count']) }})</td>
                <td class="r mono">{{ number_format((float) $report['grand']['total_debit'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $report['grand']['total_credit'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
