@extends('finance.reports.print-layout', [
    'title' => 'Balance Sheet — As of ' . $report['as_of'],
    'banner' => 'BALANCE SHEET (AS OF ' . $report['as_of'] . ')',
    'orientation' => 'landscape',
])

@section('content')
    @php $t = $report['totals']; @endphp

    @if(! $t['is_balanced'])
        <p class="bad" style="margin: 0 0 8px;">
            UNBALANCED ALERT: Total Assets ({{ number_format((float) $t['assets'], 3) }}) != Total Liabilities &amp; Equity ({{ number_format((float) $t['liabilities_and_equity'], 3) }}), Difference: {{ number_format((float) $t['difference'], 3) }} OMR
        </p>
    @endif

    @include('finance.reports._balance-sheet-two-col', ['report' => $report, 'baseCode' => 'OMR'])
@endsection
