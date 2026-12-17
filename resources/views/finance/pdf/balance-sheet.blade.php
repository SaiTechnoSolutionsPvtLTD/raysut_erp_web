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
    @php $t = $report['totals']; @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 24%;">
                <span class="meta-lbl">As of Date</span>
                <span class="meta-val mono">{{ $report['as_of'] }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Fiscal Year Start</span>
                <span class="meta-val mono">{{ $report['fy_start'] }}</span>
            </td>
            <td style="width: 32%;">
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
            UNBALANCED ALERT: Total Assets ({{ number_format((float) $t['assets'], 3) }} {{ $baseCode }}) do not equal Total Liabilities &amp; Equity ({{ number_format((float) $t['liabilities_and_equity'], 3) }} {{ $baseCode }}). Difference: {{ number_format((float) $t['difference'], 3) }} {{ $baseCode }}.
        </div>
    @endif

    @include('finance.reports._balance-sheet-two-col', ['report' => $report, 'baseCode' => $baseCode])
@endsection
