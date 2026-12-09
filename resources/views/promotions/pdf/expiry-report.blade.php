<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm 10mm 14mm 10mm;
            @bottom-left {
                content: "All amounts in OMR";
                font-family: "DejaVu Sans", sans-serif;
                font-size: 7.5pt;
                color: #64748b;
            }
            @bottom-right {
                content: "Page " counter(page) " of " counter(pages);
                font-family: "DejaVu Sans", sans-serif;
                font-size: 7.5pt;
                color: #64748b;
            }
        }

        body {
            margin: 0;
            padding: 0;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            color: #0f172a;
            line-height: 1.3;
        }

        .header-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #0f172a;
            margin-bottom: 8px;
        }

        .header-tbl td {
            vertical-align: middle;
            padding-bottom: 6px;
        }

        .brand-logo {
            width: 40px;
            height: 40px;
            border: 1px solid #cbd5e1;
        }

        .company-name {
            font-size: 12.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }

        .company-addr {
            font-size: 7.5pt;
            color: #475569;
            margin: 2px 0 0 0;
        }

        .report-title-cell {
            text-align: right;
        }

        .report-title {
            font-size: 13pt;
            font-weight: bold;
            color: #991b1b;
            margin: 0;
            text-transform: uppercase;
        }

        .report-sub {
            font-size: 7.8pt;
            color: #475569;
            margin: 2px 0 0 0;
        }

        .meta-box {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
        }

        .meta-box td {
            padding: 4px 7px;
            font-size: 7.8pt;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .meta-lbl {
            display: block;
            font-size: 6.5pt;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 1px;
        }

        .meta-val {
            font-weight: bold;
            color: #0f172a;
        }

        .warn-box {
            margin-bottom: 8px;
            padding: 5px 8px;
            background: #fffbeb;
            border: 1px solid #fcd34d;
            color: #92400e;
            font-size: 7.8pt;
            font-weight: bold;
        }

        .data-tbl {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 4px;
        }

        .data-tbl th {
            background: #1e293b;
            color: #ffffff;
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5px 4px;
            border: 1px solid #1e293b;
            text-align: left;
        }

        .data-tbl td {
            padding: 4px 4px;
            font-size: 7.4pt;
            border-bottom: 1px solid #e2e8f0;
            border-left: 1px solid #f1f5f9;
            border-right: 1px solid #f1f5f9;
            vertical-align: top;
            word-wrap: break-word;
        }

        .alt td {
            background: #fafafa;
        }

        .data-tbl tfoot td {
            background: #f1f5f9;
            border-top: 1.5px solid #334155;
            border-bottom: 1.5px solid #334155;
            font-weight: bold;
            padding: 5px 4px;
            font-size: 7.8pt;
        }

        .r {
            text-align: right !important;
        }

        .c {
            text-align: center !important;
        }

        .mono {
            font-family: "DejaVu Sans Mono", "DejaVu Sans", monospace;
        }

        .overdue {
            color: #be123c;
            font-weight: bold;
        }

        .empty-row {
            text-align: center;
            color: #64748b;
            padding: 16px 8px !important;
        }

        .footer-meta {
            margin-top: 10px;
            padding-top: 5px;
            border-top: 1px solid #cbd5e1;
            width: 100%;
            border-collapse: collapse;
            font-size: 7.3pt;
            color: #475569;
        }
    </style>
</head>
<body>
    <table class="header-tbl">
        <tr>
            @if(! empty($logoDataUri))
                <td style="width: 48px;">
                    <img src="{{ $logoDataUri }}" alt="Company Logo" class="brand-logo">
                </td>
            @endif
            <td>
                <p class="company-name">{{ $companyName }}</p>
                @if(! empty($companyAddress))
                    <p class="company-addr">{{ $companyAddress }}</p>
                @endif
            </td>
            <td class="report-title-cell">
                <p class="report-title">{{ $title }}</p>
                <p class="report-sub">As of {{ $asOfDate }}</p>
            </td>
        </tr>
    </table>

    <table class="meta-box">
        <tr>
            <td style="width: 44%;">
                <span class="meta-lbl">Active Filters</span>
                <span class="meta-val">{{ $filtersSummary }}</span>
            </td>
            <td style="width: 14%;">
                <span class="meta-lbl">Expired Batches</span>
                <span class="meta-val mono">{{ number_format((int) ($summary['expired_count'] ?? 0)) }}</span>
            </td>
            <td style="width: 14%;">
                <span class="meta-lbl">Critical (&le; {{ $criticalDays }}d)</span>
                <span class="meta-val mono">{{ number_format((int) ($summary['critical_count'] ?? 0)) }}</span>
            </td>
            <td style="width: 14%;">
                <span class="meta-lbl">Warning (&le; {{ $warningDays }}d)</span>
                <span class="meta-val mono">{{ number_format((int) ($summary['warning_count'] ?? 0)) }}</span>
            </td>
            <td style="width: 14%;">
                <span class="meta-lbl">Filtered Stock Value</span>
                <span class="meta-val mono">OMR {{ number_format((float) $totalValue, 3) }}</span>
            </td>
        </tr>
    </table>

    @if(! empty($isTruncated))
        <div class="warn-box">
            Showing first {{ number_format((int) $pdfLimit) }} of {{ number_format((int) $totalMatching) }} matching batches (prioritized by urgency). Narrow the filters or use Export Excel for all rows. (Summary &amp; Grand Total reflect all {{ number_format((int) $totalMatching) }} batches.)
        </div>
    @endif

    <table class="data-tbl">
        <thead>
            <tr>
                <th style="width: 9%;">Batch No</th>
                <th style="width: 8%;">SKU</th>
                <th style="width: 14%;">Product</th>
                <th style="width: 11%;">Category / Brand</th>
                <th style="width: 13%;">Branch / Warehouse</th>
                <th class="r" style="width: 5%;">Qty</th>
                <th class="r" style="width: 7%;">Cost</th>
                <th class="r" style="width: 8%;">Value</th>
                <th class="c" style="width: 7%;">Expiry</th>
                <th class="r" style="width: 4%;">Days</th>
                <th class="c" style="width: 6%;">Status</th>
                <th style="width: 8%;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                @php
                    $isUrgent = in_array($row->status, ['EXPIRED', 'CRITICAL'], true);
                    $catBrand = trim(($row->category?->category_name ?? '-') . ($row->brand?->brand_name ? ' / ' . $row->brand->brand_name : ''));
                    $branchWh = trim(($row->branch?->branch_name ?? '-') . ($row->warehouse?->warehouse_name ? ' / ' . $row->warehouse->warehouse_name : ''));
                @endphp
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    <td class="mono">{{ $row->batch_number }}</td>
                    <td class="mono">{{ $row->product?->sku_code ?? '-' }}</td>
                    <td>{{ $row->product?->product_name ?? '-' }}</td>
                    <td>{{ $catBrand }}</td>
                    <td>{{ $branchWh }}</td>
                    <td class="r mono">{{ number_format((float) ($row->quantity_on_hand ?? 0), 0) }}</td>
                    <td class="r mono">{{ number_format((float) ($row->cost_per_unit ?? 0), 3) }}</td>
                    <td class="r mono">{{ number_format((float) ($row->value ?? 0), 3) }}</td>
                    <td class="c mono">{{ $row->expiry_date ? \Carbon\Carbon::parse($row->expiry_date)->format('Y-m-d') : 'N/A' }}</td>
                    <td class="r mono {{ $isUrgent ? 'overdue' : '' }}">{{ $row->days_left !== null ? (int) $row->days_left : 'N/A' }}</td>
                    <td class="c {{ $isUrgent ? 'overdue' : '' }}">{{ $row->status }}</td>
                    <td>
                        <div>{{ $row->action ?? 'None' }}</div>
                        @if(! empty($row->action_note))
                            <div style="font-size: 6.5pt; color: #64748b;">{{ $row->action_note }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="empty-row">No expiring batches match the current filter criteria.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            @if(! empty($isTruncated))
                <tr>
                    <td colspan="5" class="r">Shown Subtotal ({{ number_format($rows->count()) }} batches)</td>
                    <td class="r mono">{{ number_format((float) $shownQty, 0) }}</td>
                    <td></td>
                    <td class="r mono">{{ number_format((float) $shownValue, 3) }}</td>
                    <td colspan="4"></td>
                </tr>
            @endif
            <tr>
                <td colspan="5" class="r">Grand Total ({{ number_format((int) $totalMatching) }} {{ \Illuminate\Support\Str::plural('batch', (int) $totalMatching) }})</td>
                <td class="r mono">{{ number_format((float) $totalQty, 0) }}</td>
                <td></td>
                <td class="r mono">{{ number_format((float) $totalValue, 3) }}</td>
                <td colspan="4"></td>
            </tr>
        </tfoot>
    </table>

    <table class="footer-meta">
        <tr>
            <td><strong>All amounts in OMR</strong></td>
            <td class="r">Generated by: {{ $generatedBy }} &middot; {{ $generatedAt }}</td>
        </tr>
    </table>
</body>
</html>
