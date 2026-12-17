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
    @php
        $rows = collect($report['rows'] ?? []);
        $allOk = (bool) ($report['all_reconciled'] ?? false);
        $totalAccounts = $rows->count();
        $reconciledCount = $rows->filter(fn ($r) => ! empty($r['is_reconciled']))->count();
        $totalVariance = $rows->sum(fn ($r) => abs((float) $r['difference']));
    @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 24%;">
                <span class="meta-lbl">As of Date</span>
                <span class="meta-val mono">{{ $report['as_of'] }}</span>
            </td>
            <td style="width: 34%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 20%;">
                <span class="meta-lbl">Accounts Checked</span>
                <span class="meta-val mono">{{ $reconciledCount }} / {{ $totalAccounts }}</span>
            </td>
            <td style="width: 22%;">
                <span class="meta-lbl">Overall Status</span>
                <span class="meta-val {{ $allOk ? 'credit' : 'overdue' }}">
                    {{ $allOk ? 'ALL RECONCILED' : 'VARIANCE DETECTED' }}
                </span>
            </td>
        </tr>
    </table>

    @if(! $allOk)
        <div style="margin-bottom: 8px; padding: 6px 8px; background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 8pt; font-weight: bold;">
            VARIANCE ALERT: GL control account balance(s) differ from sub-ledger totals by {{ number_format($totalVariance, 3) }} {{ $baseCode }}.
        </div>
    @endif

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 11%;">Code</th>
                <th style="width: 28%;">Control Account</th>
                <th class="r" style="width: 17%;">GL Balance ({{ $baseCode }})</th>
                <th class="r" style="width: 17%;">Sub-Ledger ({{ $baseCode }})</th>
                <th class="r" style="width: 14%;">Difference</th>
                <th class="c" style="width: 13%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="mono">{{ $row['account_code'] }}</td>
                    <td><strong>{{ $row['account_name'] }}</strong></td>
                    <td class="r mono">{{ number_format((float) $row['gl_balance'], 3) }} {{ $row['normal_side'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['subledger_total'], 3) }}</td>
                    <td class="r mono {{ ! empty($row['is_reconciled']) ? 'credit' : 'overdue' }}">
                        {{ number_format((float) $row['difference'], 3) }}
                    </td>
                    <td class="c {{ ! empty($row['is_reconciled']) ? 'credit' : 'overdue' }}" style="font-weight: bold;">
                        {{ ! empty($row['is_reconciled']) ? 'RECONCILED' : 'VARIANCE' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">No control accounts found as of {{ $report['as_of'] }}.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">Total Absolute Variance ({{ $baseCode }})</td>
                <td class="r mono {{ $allOk ? 'credit' : 'overdue' }}">{{ number_format($totalVariance, 3) }}</td>
                <td class="c {{ $allOk ? 'credit' : 'overdue' }}">{{ $allOk ? 'OK' : 'CHECK' }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
