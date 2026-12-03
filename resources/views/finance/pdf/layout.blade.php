<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A4 {{ $orientation ?? 'portrait' }};
            margin: 14mm 11mm 16mm 11mm;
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

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            color: #0f172a;
            line-height: 1.35;
        }

        .header-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #0f172a;
            margin-bottom: 10px;
            padding-bottom: 8px;
        }

        .header-tbl td {
            vertical-align: middle;
            padding-bottom: 8px;
        }

        .brand-logo {
            width: 44px;
            height: 44px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            object-fit: contain;
        }

        .company-name {
            font-size: 13pt;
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
            font-size: 14pt;
            font-weight: bold;
            color: #991b1b;
            margin: 0;
            text-transform: uppercase;
        }

        .report-sub {
            font-size: 8pt;
            color: #475569;
            margin: 2px 0 0 0;
        }

        .meta-box {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
        }

        .meta-box td {
            padding: 5px 8px;
            font-size: 8pt;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .meta-lbl {
            display: block;
            font-size: 6.8pt;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 1px;
        }

        .meta-val {
            font-weight: bold;
            color: #0f172a;
        }

        .data-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        .data-tbl th {
            background: #1e293b;
            color: #ffffff;
            font-size: 7.3pt;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px 6px;
            border: 1px solid #1e293b;
            text-align: left;
        }

        .data-tbl td {
            padding: 5px 6px;
            font-size: 8pt;
            border-bottom: 1px solid #e2e8f0;
            border-left: 1px solid #f1f5f9;
            border-right: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .data-tbl tbody tr:nth-child(even) td {
            background: #fafafa;
        }

        .data-tbl tfoot td {
            background: #f1f5f9;
            border-top: 1.5px solid #334155;
            border-bottom: 1.5px solid #334155;
            font-weight: bold;
            padding: 6px 6px;
            font-size: 8.2pt;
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

        .credit {
            color: #047857;
        }

        .empty-row {
            text-align: center;
            color: #64748b;
            padding: 18px 8px !important;
        }

        .footer-meta {
            margin-top: 12px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            width: 100%;
            border-collapse: collapse;
            font-size: 7.5pt;
            color: #475569;
        }

        .footer-meta td {
            padding: 2px 0;
        }
    </style>
</head>
<body>
    <table class="header-tbl">
        <tr>
            @if(! empty($logoDataUri))
                <td style="width: 54px;">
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

    @yield('content')

    <table class="footer-meta">
        <tr>
            <td><strong>All amounts in OMR</strong></td>
            <td class="r">Generated by: {{ $generatedBy }} &middot; {{ $generatedAt }}</td>
        </tr>
    </table>
</body>
</html>
