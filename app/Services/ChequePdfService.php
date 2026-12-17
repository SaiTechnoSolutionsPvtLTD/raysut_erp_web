<?php

namespace App\Services;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class ChequePdfService
{
    /**
     * Render a single-page exact-dimension cheque PDF using mPDF.
     * Supports Arabic/Unicode text, LEAF (text only), and FULL (full-page template image + text).
     *
     * @param  array<string, mixed>  $data  Output of ChequePrintService::buildPrintData()
     */
    public function renderPdf(array $data, ?string $imageAbsolutePath = null): string
    {
        $widthMm = round((float) ($data['width_mm'] ?? ChequePrintService::PLACEHOLDER_WIDTH_MM), 2);
        $heightMm = round((float) ($data['height_mm'] ?? ChequePrintService::PLACEHOLDER_HEIGHT_MM), 2);
        $printMode = strtoupper((string) ($data['print_mode'] ?? 'LEAF'));
        $isFullMode = $printMode === 'FULL';
        $isTest = (bool) ($data['test_mode'] ?? false);
        $isSingleAmountMode = strtolower((string) ($data['amount_mode'] ?? 'split')) === 'single';

        $tempDir = storage_path('app/mpdf-tmp');
        if (! is_dir($tempDir . DIRECTORY_SEPARATOR . 'mpdf')) {
            @mkdir($tempDir . DIRECTORY_SEPARATOR . 'mpdf', 0775, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => [$widthMm, $heightMm],
            'orientation' => 'P',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'margin_header' => 0,
            'margin_footer' => 0,
            'tempDir' => $tempDir,
            'default_font' => 'dejavusans',
        ]);

        $mpdf->SetAutoPageBreak(false, 0);
        $mpdf->SetDisplayMode('real');
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->AddPage('P');

        if ($isFullMode && $imageAbsolutePath && is_file($imageAbsolutePath)) {
            $mpdf->Image($imageAbsolutePath, 0, 0, $widthMm, $heightMm, '', '', true, false);
        }

        $fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
        foreach ($fields as $fieldKey => $f) {
            $skipAmountBox = ($isSingleAmountMode && in_array($fieldKey, ['amount_rials', 'amount_baisa'], true))
                || (! $isSingleAmountMode && $fieldKey === 'amount_figures');

            $text = (string) ($f['text'] ?? '');
            if ($skipAmountBox || empty($f['enabled']) || (! $isTest && $text === '')) {
                continue;
            }

            $leftMm = round((float) ($f['left_mm'] ?? 0.0), 2);
            $topMm = round((float) ($f['top_mm'] ?? 0.0), 2);
            $boxWidthMm = max(2.0, min($widthMm, round((float) ($f['width_mm'] ?? 20.0), 2)));
            $boxHeightMm = max(4.0, round((float) ($f['height_mm'] ?? 6.0), 2));
            $fontSize = round((float) ($f['font_size'] ?? 10.0), 1);
            $fontWeight = ! empty($f['bold']) ? 'bold' : 'normal';
            $align = in_array($f['align'] ?? '', ['left', 'center', 'right'], true) ? $f['align'] : 'left';

            $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $style = implode(' ', [
                'font-family: dejavusans;',
                "font-size: {$fontSize}pt;",
                "font-weight: {$fontWeight};",
                "text-align: {$align};",
                'color: #000000;',
                'line-height: 1.15;',
                'margin: 0;',
                'padding: 0;',
            ]);

            $mpdf->WriteFixedPosHTML(
                "<div dir=\"auto\" style=\"{$style}\">{$escaped}</div>",
                $leftMm,
                $topMm,
                $boxWidthMm,
                $boxHeightMm,
                'visible'
            );
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
