@extends('finance.pdf.layout')

@section('pdf_header')
    @include('partials.pdf-document-header', [
        'includeHeaderStyles' => true,
        'embedLogoDataUri' => true,
        'docTitle' => $title,
        'docSubtitle' => 'Period: ' . $asOfDate,
    ])
@endsection

@section('content')
    @php $t = $report['totals']; @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 28%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $report['date_from'] }} to {{ $report['date_to'] }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Level</span>
                <span class="meta-val">{{ $report['level'] === 'summary' ? 'Group Summary Only' : 'Detailed (All Levels)' }}</span>
            </td>
            <td style="width: 28%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 20%;">
                <span class="meta-lbl">Status</span>
                <span class="meta-val {{ $t['is_balanced'] ? 'credit' : 'overdue' }}">
                    {{ $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED' }}
                </span>
            </td>
        </tr>
    </table>

    @if(! $t['is_balanced'])
        <div style="margin-bottom: 8px; padding: 6px 8px; background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 8pt; font-weight: bold;">
            UNBALANCED ALERT: Closing Debits ({{ number_format((float) $t['closing_debit'], 3) }} {{ $baseCode }}) do not equal Closing Credits ({{ number_format((float) $t['closing_credit'], 3) }} {{ $baseCode }}). Difference: {{ number_format((float) $t['closing_diff'], 3) }} {{ $baseCode }}.
        </div>
    @endif

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 8%;">Code</th>
                <th style="width: 28%;">Account Name</th>
                <th style="width: 8%;">Type</th>
                <th class="r" style="width: 9%;">Open Dr</th>
                <th class="r" style="width: 9%;">Open Cr</th>
                <th class="r" style="width: 9%;">Period Dr</th>
                <th class="r" style="width: 9%;">Period Cr</th>
                <th class="r" style="width: 10%;">Close Dr</th>
                <th class="r" style="width: 10%;">Close Cr</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $row)
                @php $isGrp = ! empty($row['is_group']); @endphp
                <tr @if($isGrp) style="background: #f1f5f9; font-weight: bold;" @endif>
                    <td class="mono">{{ $row['account_code'] }}</td>
                    <td style="padding-left: {{ 6 + ((int) ($row['depth'] ?? 0) * 10) }}px;">
                        {{ $row['account_name'] }}@if($isGrp) [Group]@endif
                    </td>
                    <td>{{ $row['type_code'] }}</td>
                    <td class="r mono">{{ $row['opening_debit'] > 0 ? number_format((float) $row['opening_debit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['opening_credit'] > 0 ? number_format((float) $row['opening_credit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['period_debit'] > 0 ? number_format((float) $row['period_debit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['period_credit'] > 0 ? number_format((float) $row['period_credit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['closing_debit'] > 0 ? number_format((float) $row['closing_debit'], 3) : '—' }}</td>
                    <td class="r mono">{{ $row['closing_credit'] > 0 ? number_format((float) $row['closing_credit'], 3) : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="empty-row">No posted ledger movements or balances found for the selected criteria.</td>
                </tr>
            @endforelse
        </tbody>
        @if($report['rows']->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5">GRAND TOTALS ({{ $t['is_balanced'] ? 'BALANCED' : 'UNBALANCED' }})</td>
                    <td class="r mono">{{ number_format((float) $t['period_debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['period_credit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['closing_debit'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $t['closing_credit'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
