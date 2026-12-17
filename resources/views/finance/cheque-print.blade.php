<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $data['test_mode'] ? 'Cheque Alignment Test' : ($isReprint ? 'Reprint Cheque Leaf' : 'Print Cheque Leaf') }}</title>
    @php
        $w = number_format((float) $data['width_mm'], 2, '.', '');
        $h = number_format((float) $data['height_mm'], 2, '.', '');
        $isTest = (bool) $data['test_mode'];
        $printMode = strtoupper((string) ($data['print_mode'] ?? 'LEAF'));
        $isFullMode = $printMode === 'FULL';
        $hasImgUrl = ! empty($templateImageUrl);
        $isSingleAmountMode = strtolower((string) ($data['amount_mode'] ?? 'split')) === 'single';
    @endphp
    <style>
        @page {
            size: {{ $w }}mm {{ $h }}mm;
            margin: 0;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #000000;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cheque-canvas {
            position: relative;
            width: {{ $w }}mm;
            height: {{ $h }}mm;
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #000000;
            overflow: hidden;
        }
        .cheque-template-img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: fill;
            pointer-events: none;
            z-index: 1;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .preview-only-img {
            opacity: 0.88;
        }
        .cheque-field {
            position: absolute;
            color: #000000;
            background: transparent;
            line-height: 1.15;
            margin: 0;
            padding: 0;
            z-index: 2;
        }
        @media screen {
            html, body {
                background: #f1f5f9;
            }
            .no-print {
                padding: 8px 14px;
                margin: 0 0 10px 0;
                border-bottom: 1px solid #cbd5e1;
                background: #ffffff;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                font-size: 12px;
                color: #0f172a;
            }
            .no-print-actions {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .btn-print {
                padding: 6px 14px;
                background: #0f172a;
                color: #ffffff;
                border: 0;
                border-radius: 6px;
                font-weight: 700;
                cursor: pointer;
                font-size: 11px;
            }
            .badge-reprint {
                padding: 3px 8px;
                background: #fef3c7;
                color: #92400e;
                border: 1px solid #fcd34d;
                border-radius: 4px;
                font-weight: 700;
                font-size: 11px;
            }
            .badge-mode {
                padding: 3px 8px;
                background: #eef2ff;
                color: #3730a3;
                border: 1px solid #c7d2fe;
                border-radius: 4px;
                font-weight: 700;
                font-size: 11px;
            }
            .warn-line {
                margin: 4px 12px;
                padding: 6px 10px;
                background: #fffbeb;
                border: 1px solid #fde68a;
                color: #92400e;
                font-size: 11px;
                border-radius: 4px;
            }
            .cheque-screen-stage {
                padding: 16px;
                display: flex;
                justify-content: center;
                align-items: flex-start;
            }
            .cheque-screen-scaler {
                transform-origin: top center;
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.14);
            }
            @if($isTest)
            .cheque-canvas-outline {
                outline: 1px dashed #94a3b8;
            }
            .cheque-field-outline {
                border: 1px dashed rgba(37, 99, 235, 0.55);
                background: transparent;
            }
            @endif
        }
        @media print {
            .no-print,
            .warn-line,
            .preview-only-img {
                display: none !important;
            }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
                width: {{ $w }}mm !important;
                height: {{ $h }}mm !important;
                overflow: hidden !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .cheque-screen-stage {
                margin: 0 !important;
                padding: 0 !important;
                width: {{ $w }}mm !important;
                height: {{ $h }}mm !important;
                display: block !important;
                position: relative !important;
            }
            #chequeScaler {
                transform: none !important;
                width: {{ $w }}mm !important;
                height: {{ $h }}mm !important;
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
            .cheque-canvas,
            .cheque-canvas-outline {
                width: {{ $w }}mm !important;
                height: {{ $h }}mm !important;
                position: relative !important;
                left: 0 !important;
                top: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                border: none !important;
                outline: none !important;
                box-shadow: none !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .cheque-field,
            .cheque-field-outline {
                background: transparent !important;
                border: none !important;
                outline: none !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <strong>{{ $isTest ? 'Alignment Test Sheet' : ($isFullMode ? 'Full Cheque Print' : 'Cheque Variable Fields') }}</strong>
            <span style="color: #475569;">({{ $w }}mm &times; {{ $h }}mm &middot; margin: 0)</span>
            <span class="badge-mode">Mode: {{ $printMode }}</span>
            @if(! empty($data['template_name']))
                <span style="color: #475569;">Template: {{ $data['template_name'] }}</span>
            @endif
            @if($isReprint)
                <span class="badge-reprint">Reprint (#{{ $printCount }})</span>
            @endif
            @if($isTest)
                <span class="badge-reprint">Test Sample Data</span>
                <span style="display: inline-flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden;">
                    <a href="{{ request()->fullUrlWithQuery(['mode' => 'LEAF']) }}"
                       style="padding: 3px 8px; text-decoration: none; font-weight: 700; font-size: 11px; {{ ! $isFullMode ? 'background:#0f172a;color:#fff;' : 'background:#fff;color:#334155;' }}">LEAF (Text only)</a>
                    <a href="{{ request()->fullUrlWithQuery(['mode' => 'FULL']) }}"
                       style="padding: 3px 8px; text-decoration: none; font-weight: 700; font-size: 11px; {{ $isFullMode ? 'background:#0f172a;color:#fff;' : 'background:#fff;color:#334155;' }}">FULL (With template)</a>
                </span>
            @endif
            <span style="color: #64748b; font-size: 11px;">Opens exact {{ $w }}&times;{{ $h }}mm single-page PDF when clicking Print Cheque.</span>
        </div>
        <div class="no-print-actions">
            <a href="{{ $printPdfUrl }}"
               target="_blank"
               rel="noopener"
               class="btn-print"
               style="text-decoration: none; display: inline-block;">Print Cheque</a>
        </div>
    </div>

    @if(! $isTest && ! $isFullMode && $cheque)
        <div class="no-print warn-line">
            Check that the pre-printed number on the leaf matches cheque no. <strong>{{ $cheque->cheque_no }}</strong>.
        </div>
    @endif

    @foreach($data['warnings'] as $warn)
        <div class="no-print warn-line">{{ $warn }}</div>
    @endforeach

    <div class="cheque-screen-stage">
        <div class="cheque-screen-scaler" id="chequeScaler">
            <div class="cheque-canvas {{ $isTest ? 'cheque-canvas-outline' : '' }}" id="chequeCanvas" data-print-mode="{{ $printMode }}">
                @if($isFullMode && $hasImgUrl)
                    <img src="{{ $templateImageUrl }}" alt="Cheque template" class="cheque-template-img">
                @elseif($isTest && $hasImgUrl)
                    <img src="{{ $templateImageUrl }}" alt="Cheque template preview" class="cheque-template-img preview-only-img">
                @endif

                @foreach($data['fields'] as $fieldKey => $f)
                    @php
                        $skipAmountBox = ($isSingleAmountMode && in_array($fieldKey, ['amount_rials', 'amount_baisa'], true))
                            || (! $isSingleAmountMode && $fieldKey === 'amount_figures');
                    @endphp
                    @if(! $skipAmountBox && $f['enabled'] && ($isTest || $f['text'] !== ''))
                        @php
                            $isWords = in_array($fieldKey, ['amount_words_line1', 'amount_words_line2'], true);
                            $whiteSpace = ($isWords && ! empty($f['overflows'])) ? 'normal' : 'nowrap';
                            $overflowCss = $isWords ? 'visible' : 'hidden';
                        @endphp
                        <div class="cheque-field {{ $isTest ? 'cheque-field-outline' : '' }}"
                             data-field="{{ $fieldKey }}"
                             style="left: {{ number_format((float) $f['left_mm'], 2, '.', '') }}mm; top: {{ number_format((float) $f['top_mm'], 2, '.', '') }}mm; width: {{ number_format((float) $f['width_mm'], 2, '.', '') }}mm; min-height: {{ number_format((float) ($f['height_mm'] ?? 5), 2, '.', '') }}mm; font-size: {{ number_format((float) $f['font_size'], 1, '.', '') }}pt; font-weight: {{ ! empty($f['bold']) ? '700' : '400' }}; text-align: {{ $f['align'] }}; white-space: {{ $whiteSpace }}; overflow: {{ $overflowCss }}; background: transparent;">{{ $f['text'] }}</div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    <script>
        (function () {
            function fitPreview() {
                var scaler = document.getElementById('chequeScaler');
                var canvas = document.getElementById('chequeCanvas');
                if (!scaler || !canvas) return;
                if (window.matchMedia && window.matchMedia('print').matches) {
                    scaler.style.transform = '';
                    return;
                }
                scaler.style.transform = '';
                var availW = Math.max(320, window.innerWidth - 40);
                var rectW = canvas.getBoundingClientRect().width;
                if (rectW > 0 && availW < rectW) {
                    scaler.style.transform = 'scale(' + (availW / rectW).toFixed(3) + ')';
                }
            }
            window.addEventListener('resize', fitPreview);
            window.addEventListener('DOMContentLoaded', fitPreview);
            window.addEventListener('beforeprint', function () {
                var scaler = document.getElementById('chequeScaler');
                if (scaler) scaler.style.transform = '';
            });
            window.addEventListener('afterprint', fitPreview);
            if (window.matchMedia) {
                var mql = window.matchMedia('print');
                if (mql.addEventListener) {
                    mql.addEventListener('change', function (e) {
                        var scaler = document.getElementById('chequeScaler');
                        if (!scaler) return;
                        if (e.matches) scaler.style.transform = '';
                        else fitPreview();
                    });
                }
            }
        })();
    </script>
</body>
</html>
