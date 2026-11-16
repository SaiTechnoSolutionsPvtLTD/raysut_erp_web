<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'RMSC Document')</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            color: #000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9.5px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Screen Toolbar */
        .toolbar {
            width: 210mm;
            max-width: 100%;
            margin: 16px auto 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .toolbar a {
            color: #334155;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }
        .toolbar a:hover {
            color: #000;
            text-decoration: underline;
        }
        .btn-print {
            background: #0f172a;
            color: #fff;
            border: none;
            padding: 8px 18px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-print:hover {
            background: #334155;
        }

        /* Outer Document Box */
        .sheet {
            position: relative;
            width: 210mm;
            max-width: 100%;
            min-height: 280mm;
            margin: 0 auto 30px;
            background: #fff;
            border: 1px solid #000;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        /* Watermark */
        .watermark {
            position: absolute;
            top: 40%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 85px;
            font-weight: 800;
            letter-spacing: 8px;
            color: rgba(0, 0, 0, 0.05);
            transform: rotate(-25deg);
            pointer-events: none;
            user-select: none;
            z-index: 0;
        }
        .content {
            position: relative;
            z-index: 1;
        }

        /* Letterhead Table */
        .letterhead-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .letterhead-tbl td {
            padding: 6px 10px;
            vertical-align: top;
        }
        .company-title {
            font-size: 14px;
            font-weight: bold;
            color: #000;
            letter-spacing: 0.3px;
            margin-bottom: 2px;
        }
        .company-desc {
            font-size: 9px;
            color: #000;
            line-height: 1.3;
        }
        .company-logo {
            max-height: 52px;
            max-width: 190px;
            display: block;
            margin-left: auto;
        }

        /* Centered Title Bar */
        .doc-title-bar {
            background-color: #f2f2f2;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
            text-align: center;
            padding: 4px 6px;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .doc-title-sub {
            font-size: 9.5px;
            font-weight: normal;
            display: inline-block;
            margin-left: 6px;
        }

        /* 2-Column Reference Box */
        .ref-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .ref-tbl td {
            width: 50%;
            padding: 0;
            vertical-align: top;
        }
        .ref-tbl td:first-child {
            border-right: 1px solid #000;
        }
        .ref-inner-tbl {
            width: 100%;
            border-collapse: collapse;
        }
        .ref-inner-tbl td {
            border: none;
            padding: 2px 6px;
            font-size: 9px;
            line-height: 1.3;
        }
        .ref-inner-tbl td.ref-k {
            width: 42%;
            color: #111;
        }
        .ref-inner-tbl td.ref-v {
            width: 58%;
            color: #000;
        }

        /* Party Boxes */
        .parties-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .parties-tbl td {
            width: 50%;
            padding: 0;
            vertical-align: top;
        }
        .parties-tbl td:first-child {
            border-right: 1px solid #000;
        }
        .party-head {
            background-color: #f2f2f2;
            font-weight: bold;
            font-size: 9.5px;
            padding: 3px 8px;
            border-bottom: 1px solid #000;
        }
        .party-body {
            padding: 5px 8px;
            font-size: 9px;
            line-height: 1.35;
        }
        .party-name {
            font-weight: bold;
            font-size: 10.5px;
            margin-bottom: 3px;
        }

        /* Main Items Table */
        .items-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .items-tbl thead {
            display: table-header-group;
        }
        .items-tbl th {
            background-color: #f2f2f2;
            border: 1px solid #000;
            border-top: none;
            padding: 4px 4px;
            font-size: 8.5px;
            font-weight: bold;
            text-align: center;
            line-height: 1.2;
        }
        .items-tbl th:first-child {
            border-left: none;
        }
        .items-tbl th:last-child {
            border-right: none;
        }
        .items-tbl td {
            border: 1px solid #000;
            padding: 3px 4px;
            font-size: 9px;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .items-tbl td:first-child {
            border-left: none;
        }
        .items-tbl td:last-child {
            border-right: none;
        }
        .items-tbl tbody tr:last-child td {
            border-bottom: none;
        }
        .prod-name {
            font-weight: bold;
        }
        .prod-sub {
            font-size: 8px;
            color: #444;
            margin-top: 1px;
        }

        /* Numbers and Alignments */
        .text-left { text-align: left; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .mono { font-family: 'Courier New', Courier, monospace; }
        .bold { font-weight: bold; }

        /* Under Items: Tax Summary & Totals Layout */
        .bottom-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .bottom-tbl td {
            padding: 0;
            vertical-align: top;
        }
        .bottom-tbl td.b-left {
            width: 60%;
            border-right: 1px solid #000;
        }
        .bottom-tbl td.b-right {
            width: 40%;
        }

        /* Amount in Words Box */
        .words-box {
            padding: 5px 8px;
            border-bottom: 1px solid #000;
            font-size: 9px;
            line-height: 1.3;
        }
        .words-val {
            font-size: 9.5px;
            font-weight: bold;
        }

        /* HSN Summary Table */
        .hsn-tbl {
            width: 100%;
            border-collapse: collapse;
        }
        .hsn-tbl th {
            background-color: #f2f2f2;
            border: 1px solid #000;
            border-left: none;
            padding: 3px 4px;
            font-size: 8px;
            font-weight: bold;
            text-align: center;
        }
        .hsn-tbl th:last-child {
            border-right: none;
        }
        .hsn-tbl td {
            border: 1px solid #000;
            border-left: none;
            padding: 2.5px 4px;
            font-size: 8.5px;
        }
        .hsn-tbl td:last-child {
            border-right: none;
        }
        .tax-words-box {
            padding: 4px 8px;
            font-size: 8.5px;
            border-top: 1px solid #000;
        }

        /* Right Totals Box */
        .totals-tbl {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-tbl td {
            border-bottom: 1px solid #000;
            padding: 3px 6px;
            font-size: 9px;
        }
        .totals-tbl tr:last-child td {
            border-bottom: none;
        }
        .totals-tbl td.t-lbl {
            width: 60%;
        }
        .totals-tbl td.t-val {
            width: 40%;
            text-align: right;
            font-weight: 600;
        }
        .grand-row td {
            background-color: #f2f2f2;
            font-weight: bold;
            font-size: 10.5px;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
            padding: 5px 6px;
        }

        /* Delivery Note Total Row */
        .dn-summary-tbl {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1px solid #000;
        }
        .dn-summary-tbl td {
            padding: 6px 10px;
            font-size: 10px;
        }

        /* Remarks Box */
        .remarks-container {
            padding: 6px 8px;
            font-size: 8.5px;
            line-height: 1.35;
        }

        /* Footer Declaration & Signatures */
        .footer-tbl {
            width: 100%;
            border-collapse: collapse;
        }
        .footer-tbl td {
            padding: 6px 8px;
            vertical-align: top;
        }
        .footer-tbl td.f-left {
            width: 55%;
            border-right: 1px solid #000;
            font-size: 8.5px;
            line-height: 1.35;
        }
        .footer-tbl td.f-right {
            width: 45%;
            text-align: center;
            font-size: 9px;
        }
        .sig-box {
            width: 100%;
            text-align: center;
        }
        .sig-company {
            font-weight: bold;
            margin-bottom: 35px;
        }
        .sig-line {
            font-weight: bold;
            border-top: 1px solid #000;
            padding-top: 3px;
            margin: 0 16px;
        }

        /* Computer Generated Line */
        .gen-bar {
            text-align: center;
            font-size: 8px;
            color: #333;
            border-top: 1px solid #000;
            padding: 3px 0;
            background: #fafafa;
        }

        @media print {
            body {
                background: #fff;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                width: 100%;
                margin: 0;
                box-shadow: none;
                min-height: auto;
                border: 1px solid #000;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div class="toolbar-left">
            @yield('back_button')
        </div>
        <div class="toolbar-right">
            <button type="button" class="btn-print" onclick="window.print()">Print / Save as PDF</button>
        </div>
    </div>

    <div class="sheet">
        @yield('watermark')
        <div class="content">
            @yield('content')
        </div>
    </div>
</body>
</html>
