<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Cheque;
use App\Models\ChequeTemplate;
use App\Support\AmountInWords;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChequePrintService
{
    public const PLACEHOLDER_WIDTH_MM = 188.00;
    public const PLACEHOLDER_HEIGHT_MM = 80.00;
    public const MIN_WORDS_FONT_PT = 6.0;

    public const SUPPORTED_DATE_FORMATS = [
        'd/m/Y' => 'DD/MM/YYYY (e.g. 09/12/2026)',
        'd-m-Y' => 'DD-MM-YYYY (e.g. 09-12-2026)',
        'd M Y' => 'DD Mon YYYY (e.g. 09 Dec 2026)',
    ];

    /**
     * Neutral default percentages when creating a new template or resolving an unconfigured account.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaultFields(): array
    {
        return [
            'date' => [
                'x' => 70.0,
                'y' => 14.0,
                'w' => 20.0,
                'h' => 6.0,
                'font_size' => 10.0,
                'bold' => false,
                'align' => 'center',
                'uppercase' => false,
                'enabled' => true,
            ],
            'payee' => [
                'x' => 14.0,
                'y' => 27.0,
                'w' => 68.0,
                'h' => 6.0,
                'font_size' => 10.0,
                'bold' => true,
                'align' => 'left',
                'uppercase' => true,
                'enabled' => true,
            ],
            'amount_words_line1' => [
                'x' => 10.0,
                'y' => 36.0,
                'w' => 56.0,
                'h' => 6.0,
                'font_size' => 9.5,
                'bold' => false,
                'align' => 'left',
                'uppercase' => false,
                'enabled' => true,
            ],
            'amount_words_line2' => [
                'x' => 10.0,
                'y' => 45.0,
                'w' => 62.0,
                'h' => 6.0,
                'font_size' => 9.5,
                'bold' => false,
                'align' => 'left',
                'uppercase' => false,
                'enabled' => true,
            ],
            'amount_rials' => [
                'x' => 72.0,
                'y' => 38.0,
                'w' => 13.0,
                'h' => 7.0,
                'font_size' => 11.0,
                'bold' => true,
                'align' => 'right',
                'uppercase' => false,
                'enabled' => true,
            ],
            'amount_baisa' => [
                'x' => 86.0,
                'y' => 38.0,
                'w' => 8.0,
                'h' => 7.0,
                'font_size' => 11.0,
                'bold' => true,
                'align' => 'center',
                'uppercase' => false,
                'enabled' => true,
            ],
            'amount_figures' => [
                'x' => 72.0,
                'y' => 38.0,
                'w' => 22.0,
                'h' => 7.0,
                'font_size' => 11.0,
                'bold' => true,
                'align' => 'right',
                'uppercase' => false,
                'enabled' => false,
            ],
            'crossing_text' => [
                'x' => 34.0,
                'y' => 28.0,
                'w' => 20.0,
                'h' => 5.0,
                'font_size' => 9.0,
                'bold' => true,
                'align' => 'center',
                'uppercase' => true,
                'enabled' => false,
                'text' => 'A/C PAYEE ONLY',
            ],
            'strike_or_bearer' => [
                'x' => 82.0,
                'y' => 27.0,
                'w' => 12.0,
                'h' => 5.0,
                'font_size' => 9.0,
                'bold' => true,
                'align' => 'center',
                'uppercase' => true,
                'enabled' => false,
                'text' => 'XXXX',
            ],
        ];
    }

    /**
     * Normalize a raw fields array against defaults and enforce amount_mode box flags.
     *
     * @param  array<string, mixed>  $rawFields
     * @return array<string, array<string, mixed>>
     */
    public function normalizeFields(array $rawFields, string $amountMode = 'split'): array
    {
        $fields = [];
        foreach (self::defaultFields() as $fieldKey => $def) {
            $override = is_array($rawFields[$fieldKey] ?? null) ? $rawFields[$fieldKey] : [];
            $fields[$fieldKey] = array_merge($def, [
                'x' => isset($override['x']) ? round(max(0.0, min(99.0, (float) $override['x'])), 2) : $def['x'],
                'y' => isset($override['y']) ? round(max(0.0, min(99.0, (float) $override['y'])), 2) : $def['y'],
                'w' => isset($override['w']) ? round(max(2.0, min(100.0, (float) $override['w'])), 2) : $def['w'],
                'h' => isset($override['h']) ? round(max(2.0, min(100.0, (float) $override['h'])), 2) : $def['h'],
                'font_size' => isset($override['font_size']) ? round(max(5.0, min(36.0, (float) $override['font_size'])), 1) : $def['font_size'],
                'bold' => array_key_exists('bold', $override) ? (bool) $override['bold'] : $def['bold'],
                'align' => in_array($override['align'] ?? '', ['left', 'center', 'right'], true) ? $override['align'] : $def['align'],
                'uppercase' => array_key_exists('uppercase', $override) ? (bool) $override['uppercase'] : $def['uppercase'],
                'enabled' => array_key_exists('enabled', $override) ? (bool) $override['enabled'] : $def['enabled'],
            ]);

            if (array_key_exists('text', $def)) {
                $fields[$fieldKey]['text'] = isset($override['text']) ? (string) $override['text'] : $def['text'];
            }
        }

        if (strtolower($amountMode) === 'single') {
            $fields['amount_figures']['enabled'] = true;
            $fields['amount_rials']['enabled'] = false;
            $fields['amount_baisa']['enabled'] = false;
        } else {
            $fields['amount_figures']['enabled'] = false;
            $fields['amount_rials']['enabled'] = true;
            $fields['amount_baisa']['enabled'] = true;
        }

        return $fields;
    }

    /**
     * Resolve effective dimensions and normalized layout from a ChequeTemplate, BankAccount, or neutral defaults.
     *
     * @return array{
     *     width_mm: float,
     *     height_mm: float,
     *     is_placeholder_size: bool,
     *     template_id: int|null,
     *     template_name: string|null,
     *     layout: array<string, mixed>
     * }
     */
    public function resolveLayout(?BankAccount $bankAccount, ?ChequeTemplate $templateOverride = null): array
    {
        $template = $templateOverride;
        if (! $template && $bankAccount) {
            $template = $bankAccount->relationLoaded('chequeTemplate')
                ? $bankAccount->chequeTemplate
                : $bankAccount->chequeTemplate()->first();
        }

        if ($template) {
            $rawWidth = $template->width_mm ? (float) $template->width_mm : null;
            $rawHeight = $template->height_mm ? (float) $template->height_mm : null;
            $widthMm = ($rawWidth !== null && $rawWidth > 0) ? round($rawWidth, 2) : self::PLACEHOLDER_WIDTH_MM;
            $heightMm = ($rawHeight !== null && $rawHeight > 0) ? round($rawHeight, 2) : self::PLACEHOLDER_HEIGHT_MM;

            $amountMode = strtolower((string) $template->amount_mode) === 'single' ? 'single' : 'split';
            $dateFormat = array_key_exists((string) $template->date_format, self::SUPPORTED_DATE_FORMATS)
                ? (string) $template->date_format
                : 'd/m/Y';
            $defaultPrintMode = strtoupper((string) $template->default_print_mode) === 'FULL' ? 'FULL' : 'LEAF';

            return [
                'width_mm' => $widthMm,
                'height_mm' => $heightMm,
                'is_placeholder_size' => $rawWidth === null || $rawHeight === null || $rawWidth <= 0 || $rawHeight <= 0,
                'template_id' => (int) $template->template_id,
                'template_name' => (string) $template->template_name,
                'layout' => [
                    'amount_mode' => $amountMode,
                    'date_format' => $dateFormat,
                    'nudge_x_mm' => round((float) $template->nudge_x_mm, 2),
                    'nudge_y_mm' => round((float) $template->nudge_y_mm, 2),
                    'default_print_mode' => $defaultPrintMode,
                    'image_path' => $template->image_path,
                    'scan_path' => null,
                    'fields' => $this->normalizeFields(is_array($template->fields) ? $template->fields : [], $amountMode),
                ],
            ];
        }

        $rawWidth = $bankAccount?->cheque_width_mm ? (float) $bankAccount->cheque_width_mm : null;
        $rawHeight = $bankAccount?->cheque_height_mm ? (float) $bankAccount->cheque_height_mm : null;
        $saved = is_array($bankAccount?->cheque_layout) ? $bankAccount->cheque_layout : [];

        $widthMm = ($rawWidth !== null && $rawWidth > 0) ? round($rawWidth, 2) : self::PLACEHOLDER_WIDTH_MM;
        $heightMm = ($rawHeight !== null && $rawHeight > 0) ? round($rawHeight, 2) : self::PLACEHOLDER_HEIGHT_MM;

        $amountMode = in_array(strtolower((string) ($saved['amount_mode'] ?? '')), ['split', 'single'], true)
            ? strtolower((string) $saved['amount_mode'])
            : 'split';
        $dateFormat = array_key_exists((string) ($saved['date_format'] ?? ''), self::SUPPORTED_DATE_FORMATS)
            ? (string) $saved['date_format']
            : 'd/m/Y';

        return [
            'width_mm' => $widthMm,
            'height_mm' => $heightMm,
            'is_placeholder_size' => $rawWidth === null || $rawHeight === null || $rawWidth <= 0 || $rawHeight <= 0,
            'template_id' => null,
            'template_name' => null,
            'layout' => [
                'amount_mode' => $amountMode,
                'date_format' => $dateFormat,
                'nudge_x_mm' => round((float) ($saved['nudge_x_mm'] ?? 0.0), 2),
                'nudge_y_mm' => round((float) ($saved['nudge_y_mm'] ?? 0.0), 2),
                'default_print_mode' => 'LEAF',
                'image_path' => null,
                'scan_path' => $saved['scan_path'] ?? null,
                'fields' => $this->normalizeFields(is_array($saved['fields'] ?? null) ? $saved['fields'] : [], $amountMode),
            ],
        ];
    }

    public function convertLegacyBankAccountToTemplate(BankAccount $bankAccount, int $userId): ChequeTemplate
    {
        return DB::transaction(function () use ($bankAccount, $userId): ChequeTemplate {
            $locked = BankAccount::where('bank_account_id', $bankAccount->bank_account_id)->lockForUpdate()->firstOrFail();
            if ($locked->cheque_template_id) {
                return ChequeTemplate::findOrFail($locked->cheque_template_id);
            }

            $saved = is_array($locked->cheque_layout) ? $locked->cheque_layout : [];
            $amountMode = strtolower((string) ($saved['amount_mode'] ?? 'split')) === 'single' ? 'SINGLE' : 'SPLIT';
            $dateFormat = array_key_exists((string) ($saved['date_format'] ?? ''), self::SUPPORTED_DATE_FORMATS)
                ? (string) $saved['date_format']
                : 'd/m/Y';

            $imagePath = null;
            $imageWidth = null;
            $imageHeight = null;
            $legacyScan = $saved['scan_path'] ?? null;
            if ($legacyScan && Storage::disk('local')->exists($legacyScan)) {
                $ext = pathinfo($legacyScan, PATHINFO_EXTENSION) ?: 'png';
                $targetPath = 'cheque-templates/' . uniqid('tpl_', true) . '.' . $ext;
                Storage::disk('local')->copy($legacyScan, $targetPath);
                $imagePath = $targetPath;
                $size = @getimagesize(Storage::disk('local')->path($targetPath));
                if (is_array($size)) {
                    $imageWidth = (int) $size[0];
                    $imageHeight = (int) $size[1];
                }
            }

            $baseName = trim($locked->bank_name . ($locked->branch_name ? " ({$locked->branch_name})" : '')) . ' Template';
            $template = ChequeTemplate::create([
                'template_name' => $baseName,
                'bank_name' => $locked->bank_name,
                'branch_name' => $locked->branch_name,
                'image_path' => $imagePath,
                'image_width_px' => $imageWidth,
                'image_height_px' => $imageHeight,
                'width_mm' => ($locked->cheque_width_mm && (float) $locked->cheque_width_mm > 0) ? (float) $locked->cheque_width_mm : self::PLACEHOLDER_WIDTH_MM,
                'height_mm' => ($locked->cheque_height_mm && (float) $locked->cheque_height_mm > 0) ? (float) $locked->cheque_height_mm : self::PLACEHOLDER_HEIGHT_MM,
                'amount_mode' => $amountMode,
                'date_format' => $dateFormat,
                'fields' => $this->normalizeFields(is_array($saved['fields'] ?? null) ? $saved['fields'] : [], strtolower($amountMode)),
                'nudge_x_mm' => round((float) ($saved['nudge_x_mm'] ?? 0.0), 2),
                'nudge_y_mm' => round((float) ($saved['nudge_y_mm'] ?? 0.0), 2),
                'default_print_mode' => 'LEAF',
                'is_active' => true,
                'created_by' => $userId,
            ]);

            $locked->update(['cheque_template_id' => $template->template_id]);

            AuditLog::create([
                'user_id' => $userId,
                'module_name' => 'Finance — Core Accounting',
                'action' => 'CONVERT_BANK_LAYOUT_TO_TEMPLATE',
                'record_table' => 'cheque_templates',
                'record_id' => $template->template_id,
                'details_json' => [
                    'bank_account_id' => $locked->bank_account_id,
                    'template_name' => $template->template_name,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return $template;
        });
    }

    public function assertPrintable(Cheque $cheque): void
    {
        if (strtoupper((string) $cheque->direction) !== 'ISSUED') {
            throw new DomainException("Cheque {$cheque->cheque_no} is a {$cheque->direction} cheque. Only ISSUED cheques can be printed.");
        }

        if (in_array(strtoupper((string) $cheque->status), ['CANCELLED', 'BOUNCED'], true)) {
            throw new DomainException("Cheque {$cheque->cheque_no} is {$cheque->status} and cannot be printed.");
        }
    }

    /**
     * Format all variable fields for a cheque leaf, template preview, or alignment test sheet.
     *
     * @return array<string, mixed>
     */
    public function buildPrintData(
        ?BankAccount $bankAccount,
        ?Cheque $cheque = null,
        bool $testMode = false,
        ?ChequeTemplate $templateOverride = null,
        ?string $printMode = null
    ): array {
        if ($cheque !== null && ! $testMode) {
            $this->assertPrintable($cheque);
        }

        $resolved = $this->resolveLayout($bankAccount, $templateOverride);
        $widthMm = $resolved['width_mm'];
        $heightMm = $resolved['height_mm'];
        $layout = $resolved['layout'];

        $requestedMode = strtoupper(trim((string) $printMode));
        $effectivePrintMode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true)
            ? $requestedMode
            : ($layout['default_print_mode'] ?? 'LEAF');

        $nudgeX = (float) ($layout['nudge_x_mm'] ?? 0.0);
        $nudgeY = (float) ($layout['nudge_y_mm'] ?? 0.0);

        $dateObj = ($testMode || ! $cheque)
            ? Carbon::create(2026, 12, 9)
            : Carbon::parse($cheque->cheque_date);
        $dateText = $dateObj->format($layout['date_format']);

        $amount = ($testMode || ! $cheque) ? 1234.567 : round((float) $cheque->amount, 3);
        $formattedAmt = number_format(abs($amount), 3, '.', '');
        [$rialsRaw, $baisaRaw] = explode('.', $formattedAmt);
        $amountFigures = number_format(abs($amount), 3, '.', ',');
        $amountRials = number_format((int) $rialsRaw, 0, '.', ',');
        $amountBaisa = $baisaRaw;

        $payeeRaw = ($testMode || ! $cheque)
            ? 'AL NOOR TRADING & CONTRACTING LLC (ALIGNMENT TEST)'
            : (string) $cheque->party_name;
        $payeeField = $layout['fields']['payee'];
        $payeeTextSource = (bool) ($payeeField['uppercase'] ?? true)
            ? mb_strtoupper(trim($payeeRaw), 'UTF-8')
            : trim($payeeRaw);

        $payeeMaxChars = $this->estimateMaxChars(
            ($payeeField['w'] / 100.0) * $widthMm,
            (float) $payeeField['font_size'],
            (bool) ($payeeField['uppercase'] ?? true),
            (bool) ($payeeField['bold'] ?? false)
        );
        $payeeTruncated = mb_strlen($payeeTextSource, 'UTF-8') > $payeeMaxChars;
        $payeeText = $payeeTruncated
            ? rtrim(mb_substr($payeeTextSource, 0, max(1, $payeeMaxChars), 'UTF-8'))
            : $payeeTextSource;

        $wordsFull = $this->formatChequeAmountInWords(abs($amount), $bankAccount?->currency_code ?: 'OMR');
        $w1Field = $layout['fields']['amount_words_line1'];
        $w2Field = $layout['fields']['amount_words_line2'];

        if ((bool) ($w1Field['uppercase'] ?? false)) {
            $wordsFull = mb_strtoupper($wordsFull, 'UTF-8');
        }

        [
            $wordsLine1,
            $wordsLine2,
            $wordsFont1,
            $wordsFont2,
            $wordsOverflow,
            $wordsShrunk,
        ] = $this->wrapAndFitAmountWords(
            $wordsFull,
            ($w1Field['w'] / 100.0) * $widthMm,
            (float) $w1Field['font_size'],
            ($w2Field['w'] / 100.0) * $widthMm,
            (float) $w2Field['font_size'],
            (bool) ($w1Field['uppercase'] ?? false),
            (bool) ($w1Field['bold'] ?? false)
        );

        $values = [
            'date' => $dateText,
            'payee' => $payeeText,
            'amount_words_line1' => $wordsLine1,
            'amount_words_line2' => $wordsLine2,
            'amount_figures' => $amountFigures,
            'amount_rials' => $amountRials,
            'amount_baisa' => $amountBaisa,
            'crossing_text' => trim((string) ($layout['fields']['crossing_text']['text'] ?? 'A/C PAYEE ONLY')),
            'strike_or_bearer' => trim((string) ($layout['fields']['strike_or_bearer']['text'] ?? 'XXXX')),
        ];

        $positionedFields = [];
        foreach ($layout['fields'] as $key => $cfg) {
            $leftMm = round((($cfg['x'] / 100.0) * $widthMm) + $nudgeX, 2);
            $topMm = round((($cfg['y'] / 100.0) * $heightMm) + $nudgeY, 2);
            $boxWidthMm = round(($cfg['w'] / 100.0) * $widthMm, 2);
            $boxHeightMm = round((($cfg['h'] ?? 6.0) / 100.0) * $heightMm, 2);

            $fontSize = (float) $cfg['font_size'];
            if ($key === 'amount_words_line1') {
                $fontSize = $wordsFont1;
            } elseif ($key === 'amount_words_line2') {
                $fontSize = $wordsFont2;
            }

            $text = $values[$key] ?? '';
            if (! in_array($key, ['payee', 'amount_words_line1', 'amount_words_line2'], true) && (bool) ($cfg['uppercase'] ?? false)) {
                $text = mb_strtoupper($text, 'UTF-8');
            }

            $positionedFields[$key] = [
                'key' => $key,
                'enabled' => (bool) $cfg['enabled'],
                'x' => $cfg['x'],
                'y' => $cfg['y'],
                'w' => $cfg['w'],
                'h' => $cfg['h'] ?? 6.0,
                'left_mm' => $leftMm,
                'top_mm' => $topMm,
                'width_mm' => $boxWidthMm,
                'height_mm' => $boxHeightMm,
                'font_size' => $fontSize,
                'bold' => (bool) ($cfg['bold'] ?? false),
                'align' => $cfg['align'],
                'uppercase' => (bool) ($cfg['uppercase'] ?? false),
                'text' => $text,
                'overflows' => in_array($key, ['amount_words_line1', 'amount_words_line2'], true) && $wordsOverflow,
            ];
        }

        $warnings = [];
        if ($resolved['is_placeholder_size']) {
            $warnings[] = 'Dimensions are defaults — measure the actual pre-printed cheque leaf with a ruler and enter width/height in mm.';
        }
        if ($payeeTruncated) {
            $warnings[] = "Payee name exceeds the payee box width ({$payeeMaxChars} chars max) and was truncated to '{$payeeText}'.";
        }
        if ($wordsShrunk && ! $wordsOverflow) {
            $warnings[] = "Amount in words font was automatically shrunk to {$wordsFont1}pt to prevent clipping.";
        }
        if ($wordsOverflow) {
            $warnings[] = 'Amount in words still exceeds two lines even at minimum ' . self::MIN_WORDS_FONT_PT . 'pt font size; text wraps unclipped — widen the words boxes in the template.';
        }

        return [
            'width_mm' => $widthMm,
            'height_mm' => $heightMm,
            'is_placeholder_size' => $resolved['is_placeholder_size'],
            'template_id' => $resolved['template_id'],
            'template_name' => $resolved['template_name'],
            'print_mode' => $effectivePrintMode,
            'has_image' => ! empty($layout['image_path']) || ! empty($layout['scan_path']),
            'image_path' => $layout['image_path'] ?? $layout['scan_path'],
            'amount_mode' => $layout['amount_mode'],
            'date_format' => $layout['date_format'],
            'nudge_x_mm' => $nudgeX,
            'nudge_y_mm' => $nudgeY,
            'test_mode' => $testMode,
            'values' => $values,
            'words_full' => $wordsFull,
            'words_shrunk' => $wordsShrunk,
            'words_overflow' => $wordsOverflow,
            'words_font_size_line1' => $wordsFont1,
            'words_font_size_line2' => $wordsFont2,
            'payee_truncated' => $payeeTruncated,
            'payee_max_chars' => $payeeMaxChars,
            'fields' => $positionedFields,
            'warnings' => $warnings,
        ];
    }

    /**
     * Record a cheque print event atomically and return print metadata.
     *
     * @return array{is_reprint: bool, print_count: int}
     */
    public function recordPrint(Cheque $cheque, int $userId, string $printMode = 'LEAF'): array
    {
        $this->assertPrintable($cheque);

        return DB::transaction(function () use ($cheque, $userId, $printMode): array {
            $locked = Cheque::where('cheque_id', $cheque->cheque_id)->lockForUpdate()->firstOrFail();
            $this->assertPrintable($locked);

            $prevCount = (int) ($locked->print_count ?? 0);
            $newCount = $prevCount + 1;
            $isReprint = $prevCount >= 1;

            $locked->update([
                'printed_at' => now(),
                'printed_by' => $userId,
                'print_count' => $newCount,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'module_name' => 'Finance — Core Accounting',
                'action' => $isReprint ? 'CHEQUE_REPRINTED' : 'CHEQUE_PRINTED',
                'record_table' => 'cheques',
                'record_id' => $locked->cheque_id,
                'details_json' => [
                    'cheque_no' => $locked->cheque_no,
                    'bank_account_id' => $locked->bank_account_id,
                    'party_name' => $locked->party_name,
                    'amount' => (float) $locked->amount,
                    'print_count' => $newCount,
                    'is_reprint' => $isReprint,
                    'print_mode' => strtoupper($printMode),
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return [
                'is_reprint' => $isReprint,
                'print_count' => $newCount,
            ];
        });
    }

    protected function estimateMaxChars(
        float $boxWidthMm,
        float $fontPt,
        bool $uppercase = false,
        bool $bold = false
    ): int {
        $emFactor = $uppercase ? ($bold ? 0.62 : 0.57) : ($bold ? 0.54 : 0.50);
        // 1pt = 0.3528mm
        $avgCharMm = max(0.7, $fontPt * 0.3528 * $emFactor);

        return max(1, (int) floor($boxWidthMm / $avgCharMm));
    }

    /**
     * Wrap amount words across two lines, shrinking font size down to MIN_WORDS_FONT_PT before overflowing.
     * Never truncates English words cleanly inside PHP; wraps/shrinks instead.
     *
     * @return array{0: string, 1: string, 2: float, 3: float, 4: bool, 5: bool}
     */
    public function wrapAndFitAmountWords(
        string $words,
        float $line1WidthMm,
        float $line1FontPt,
        float $line2WidthMm,
        float $line2FontPt,
        bool $uppercase = false,
        bool $bold = false
    ): array {
        $f1 = max(self::MIN_WORDS_FONT_PT, $line1FontPt);
        $f2 = max(self::MIN_WORDS_FONT_PT, $line2FontPt);
        $orig1 = $f1;
        $orig2 = $f2;

        $tokens = preg_split('/\s+/', trim($words)) ?: [];
        $best = ['', '', $f1, $f2, false, false];

        while (true) {
            $cap1 = $this->estimateMaxChars($line1WidthMm, $f1, $uppercase, $bold);
            $cap2 = $this->estimateMaxChars($line2WidthMm, $f2, $uppercase, $bold);

            [$line1, $line2] = $this->packTwoLines($tokens, $cap1);
            $line1Len = mb_strlen($line1, 'UTF-8');
            $line2Len = mb_strlen($line2, 'UTF-8');

            $fits = ($line1Len <= $cap1) && ($line2Len <= $cap2);
            $shrunk = ($f1 < $orig1) || ($f2 < $orig2);

            $best = [$line1, $line2, $f1, $f2, ! $fits, $shrunk];

            if ($fits) {
                return $best;
            }

            if ($f1 <= self::MIN_WORDS_FONT_PT && $f2 <= self::MIN_WORDS_FONT_PT) {
                return $best;
            }

            $f1 = max(self::MIN_WORDS_FONT_PT, round($f1 - 0.5, 1));
            $f2 = max(self::MIN_WORDS_FONT_PT, round($f2 - 0.5, 1));
        }
    }

    /**
     * Legacy helper preserved for direct callers.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    public function wrapAmountWords(
        string $words,
        float $line1WidthMm,
        float $line1FontPt,
        float $line2WidthMm,
        float $line2FontPt
    ): array {
        [$line1, $line2, , , $overflow] = $this->wrapAndFitAmountWords(
            $words,
            $line1WidthMm,
            $line1FontPt,
            $line2WidthMm,
            $line2FontPt
        );

        return [$line1, $line2, $overflow];
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array{0: string, 1: string}
     */
    protected function packTwoLines(array $tokens, int $cap1): array
    {
        $line1Parts = [];
        $len1 = 0;
        $idx = 0;
        $total = count($tokens);

        while ($idx < $total) {
            $token = $tokens[$idx];
            $tLen = mb_strlen($token, 'UTF-8');
            $nextLen = $len1 === 0 ? $tLen : ($len1 + 1 + $tLen);
            if ($nextLen <= $cap1 || empty($line1Parts)) {
                $line1Parts[] = $token;
                $len1 = $nextLen;
                $idx++;
            } else {
                break;
            }
        }

        $line1 = implode(' ', $line1Parts);
        $line2 = implode(' ', array_slice($tokens, $idx));

        return [$line1, $line2];
    }

    protected function formatChequeAmountInWords(float $amount, string $currencyCode = 'OMR'): string
    {
        $code = strtoupper(trim($currencyCode ?: 'OMR'));
        if ($code !== 'OMR') {
            return AmountInWords::inWords($amount, $code);
        }

        $formatted = number_format(abs($amount), 3, '.', '');
        [$rialsStr, $baisaStr] = explode('.', $formatted);
        $rials = (int) $rialsStr;
        $baisa = (int) $baisaStr;

        if ($rials === 0 && $baisa === 0) {
            return 'Zero Omani Rials Only';
        }

        $rialUnit = $rials === 1 ? 'Omani Rial' : 'Omani Rials';
        $baisaUnit = $baisa === 1 ? 'Baisa' : 'Baisa';

        if ($rials > 0 && $baisa > 0) {
            return AmountInWords::integerToWords($rials) . " {$rialUnit} and " . AmountInWords::integerToWords($baisa) . " {$baisaUnit} Only";
        }

        if ($rials > 0) {
            return AmountInWords::integerToWords($rials) . " {$rialUnit} Only";
        }

        return AmountInWords::integerToWords($baisa) . " {$baisaUnit} Only";
    }
}
