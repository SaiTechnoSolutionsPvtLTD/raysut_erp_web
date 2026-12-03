<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>VAT Return ({{ $report['date_from'] }} to {{ $report['date_to'] }})</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #fff; font-size: 12px; }
        .no-print { display: flex; justify-content: flex-end; margin-bottom: 16px; }
        .btn-print { padding: 8px 14px; background: #e11d2e; color: #fff; border: 0; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: 12px; }
        .head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 16px; }
        .head h1 { margin: 0; font-size: 18px; }
        .meta { color: #475569; font-size: 11px; margin-top: 4px; }
        h2 { font-size: 13px; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .04em; color: #1e293b; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { padding: 7px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; font-size: 10px; text-transform: uppercase; color: #64748b; border-top: 1px solid #e2e8f0; }
        tfoot td { background: #f8fafc; font-weight: 700; border-top: 1px solid #94a3b8; }
        .r { text-align: right; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .note { font-size: 11px; color: #64748b; padding: 6px 10px; background: #f8fafc; border: 1px solid #e2e8f0; margin-bottom: 14px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print VAT Return</button>
    </div>

    <div class="head">
        <div>
            <h1>{{ $companyName }}</h1>
            @if($companyAddress)
                <div class="meta">{{ $companyAddress }}</div>
            @endif
        </div>
        <div style="text-align: right">
            <strong style="font-size: 14px; color: #991b1b;">VAT RETURN REPORT</strong>
            <div class="meta">Period: <span class="mono">{{ $report['date_from'] }} to {{ $report['date_to'] }}</span></div>
            <div class="meta">Branch: {{ $branchLabel }}</div>
        </div>
    </div>

    @php
        $t = $report['totals'];
        $rec = $report['reconciliation'];
    @endphp

    <h2>1. Sales (Output VAT)</h2>
    <table>
        <thead>
            <tr>
                <th>Tax Rate</th>
                <th>Code</th>
                <th class="r">Rate %</th>
                <th class="r">Documents</th>
                <th class="r">Taxable Value (OMR)</th>
                <th class="r">VAT Amount (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['sales_rows'] as $row)
                <tr>
                    <td>{{ $row['tax_name'] }}</td>
                    <td class="mono">{{ $row['tax_code'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                    <td class="r mono">{{ $row['doc_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center; color:#94a3b8;">No posted sales activity in period.</td></tr>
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

    <h2>2. Purchases (Input VAT)</h2>
    <table>
        <thead>
            <tr>
                <th>Tax Rate</th>
                <th>Code</th>
                <th class="r">Rate %</th>
                <th class="r">Documents</th>
                <th class="r">Taxable Value (OMR)</th>
                <th class="r">VAT Amount (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['purchase_rows'] as $row)
                <tr>
                    <td>{{ $row['tax_name'] }}</td>
                    <td class="mono">{{ $row['tax_code'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                    <td class="r mono">{{ $row['doc_count'] }}</td>
                    <td class="r mono">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                    <td class="r mono">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center; color:#94a3b8;">No VAT input ledger lines in period.</td></tr>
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

    @if(! $report['has_grn_vat_lines'])
        <div class="note">
            Note: Goods receipt lines carry no VAT in this period; only VAT input ledger lines recorded on receipts, debit notes, or journals appear above.
        </div>
    @endif

    <h2>3. Net Position &amp; Ledger Reconciliation</h2>
    <table>
        <thead>
            <tr>
                <th>Component</th>
                <th class="r">Return Report (OMR)</th>
                <th class="r">VAT Ledger Accounts (OMR)</th>
                <th class="r">Difference (OMR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Output VAT</td>
                <td class="r mono">{{ number_format((float) $t['output_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_output_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['output_diff'], 3) }}</td>
            </tr>
            <tr>
                <td>Input VAT</td>
                <td class="r mono">{{ number_format((float) $t['input_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_input_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['input_diff'], 3) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td>Net VAT ({{ $t['net_position'] }})</td>
                <td class="r mono">{{ number_format((float) $t['net_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['ledger_net_vat'], 3) }}</td>
                <td class="r mono">{{ number_format((float) $rec['net_diff'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="meta" style="margin-top: 16px;">Generated by {{ $generatedBy }} at {{ $generatedAt }} &middot; All amounts in OMR</div>
</body>
</html>
