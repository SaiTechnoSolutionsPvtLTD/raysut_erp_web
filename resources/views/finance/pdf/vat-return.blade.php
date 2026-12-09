@extends('finance.pdf.layout')

@section('content')
    @php
        $t = $report['totals'];
        $rec = $report['reconciliation'];
        $isRec = ! empty($rec['is_reconciled']);
        $isRefund = ($t['net_position'] ?? 'PAYABLE') === 'REFUNDABLE' || (float) $t['net_vat'] < 0;
    @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 26%;">
                <span class="meta-lbl">Period</span>
                <span class="meta-val mono">{{ $report['date_from'] }} to {{ $report['date_to'] }}</span>
            </td>
            <td style="width: 30%;">
                <span class="meta-lbl">Branch</span>
                <span class="meta-val">{{ $branchLabel }}</span>
            </td>
            <td style="width: 24%;">
                <span class="meta-lbl">Net VAT ({{ $t['net_position'] }})</span>
                <span class="meta-val mono {{ $isRefund ? 'credit' : 'overdue' }}">
                    {{ number_format((float) $t['net_vat'], 3) }} {{ $baseCode }}
                </span>
            </td>
            <td style="width: 20%;">
                <span class="meta-lbl">GL Reconciliation</span>
                <span class="meta-val {{ $isRec ? 'credit' : 'overdue' }}">
                    {{ $isRec ? 'RECONCILED' : 'VARIANCE' }}
                </span>
            </td>
        </tr>
    </table>

    @if(! $isRec)
        <div style="margin-bottom: 8px; padding: 6px 8px; background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 8pt; font-weight: bold;">
            VARIANCE ALERT: VAT Return totals differ from VAT GL ledger accounts (Output Diff: {{ number_format((float) $rec['output_diff'], 3) }}, Input Diff: {{ number_format((float) $rec['input_diff'], 3) }} {{ $baseCode }}).
        </div>
    @endif

    <div style="font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #0f172a; margin: 6px 0 3px;">
        1. Sales (Output VAT)
    </div>
    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 30%;">Tax Rate</th>
                <th style="width: 14%;">Code</th>
                <th class="r" style="width: 11%;">Rate %</th>
                <th class="r" style="width: 11%;">Docs</th>
                <th class="r" style="width: 17%;">Taxable ({{ $baseCode }})</th>
                <th class="r" style="width: 17%;">VAT Amount ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['sales_rows'] as $row)
                <tr>
                    <td><strong>{{ $row['tax_name'] }}</strong></td>
                    <td class="mono">{{ $row['tax_code'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                    <td class="r mono">{{ $row['doc_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">No posted sales activity in period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total Output VAT</td>
                <td class="r mono">{{ $t['sales_doc_count'] }}</td>
                <td class="r mono">{{ number_format((float) $t['sales_taxable'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['output_vat'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div style="font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #0f172a; margin: 10px 0 3px;">
        2. Purchases (Input VAT)
    </div>
    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 30%;">Tax Rate</th>
                <th style="width: 14%;">Code</th>
                <th class="r" style="width: 11%;">Rate %</th>
                <th class="r" style="width: 11%;">Docs</th>
                <th class="r" style="width: 17%;">Taxable ({{ $baseCode }})</th>
                <th class="r" style="width: 17%;">VAT Amount ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['purchase_rows'] as $row)
                <tr>
                    <td><strong>{{ $row['tax_name'] }}</strong></td>
                    <td class="mono">{{ $row['tax_code'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                    <td class="r mono">{{ $row['doc_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">No VAT input ledger lines in period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total Input VAT</td>
                <td class="r mono">{{ $t['purchases_doc_count'] }}</td>
                <td class="r mono">{{ number_format((float) $t['purchases_taxable'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $t['input_vat'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    @if(empty($report['has_grn_vat_lines']))
        <div style="margin-top: 6px; padding: 5px 8px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 7.5pt;">
            Note: Goods receipt lines carry no VAT in this period; only VAT input ledger lines recorded on supplier bills, debit notes, or journals appear above.
        </div>
    @endif

    <div style="font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #0f172a; margin: 10px 0 3px;">
        3. Net Position &amp; Ledger Reconciliation
    </div>
    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 37%;">Component</th>
                <th class="r" style="width: 21%;">Return Report ({{ $baseCode }})</th>
                <th class="r" style="width: 22%;">VAT Ledger Accounts ({{ $baseCode }})</th>
                <th class="r" style="width: 20%;">Difference ({{ $baseCode }})</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>Output VAT</strong></td>
                <td class="r mono">{{ number_format((float) $t['output_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_output_vat'], 3) }}</td>
                <td class="r mono {{ abs((float) $rec['output_diff']) < 0.001 ? 'credit' : 'overdue' }}">
                    {{ number_format((float) $rec['output_diff'], 3) }}
                </td>
            </tr>
            <tr>
                <td><strong>Input VAT</strong></td>
                <td class="r mono">{{ number_format((float) $t['input_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_input_vat'], 3) }}</td>
                <td class="r mono {{ abs((float) $rec['input_diff']) < 0.001 ? 'credit' : 'overdue' }}">
                    {{ number_format((float) $rec['input_diff'], 3) }}
                </td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td>Net VAT ({{ $t['net_position'] }})</td>
                <td class="r mono">{{ number_format((float) $t['net_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_net_vat'], 3) }}</td>
                <td class="r mono {{ abs((float) $rec['net_diff']) < 0.001 ? 'credit' : 'overdue' }}">
                    {{ number_format((float) $rec['net_diff'], 3) }}
                </td>
            </tr>
        </tfoot>
    </table>
@endsection
