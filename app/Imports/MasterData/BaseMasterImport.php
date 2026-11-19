<?php

namespace App\Imports\MasterData;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Support\MasterData\MasterDefinition;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BaseMasterImport
{
    protected MasterDefinition $definition;
    protected array $warnings = [];
    protected array $errors = [];
    protected array $stats = [];

    public function __construct(string|MasterDefinition $master)
    {
        $this->definition = is_string($master) ? MasterDefinition::get($master) : $master;
    }

    public static function for(string $masterKey): self
    {
        if ($masterKey === 'products') {
            return new ProductImport();
        }

        return new self($masterKey);
    }

    public function preview(string $filePath): array
    {
        $rows = $this->loadRows($filePath);
        if (empty($rows)) {
            return [
                'total' => 0,
                'will_create' => 0,
                'will_update' => 0,
                'skipped' => 0,
                'warnings' => [],
                'errors' => [['row' => 1, 'column' => 'file', 'message' => 'The uploaded file is empty.']],
                'headers' => [],
                'sample_rows' => [],
                'stats' => [],
            ];
        }

        $headers = array_shift($rows);
        $headerMap = $this->mapHeaders($headers);

        $naturalKey = $this->definition->getNaturalKey();
        if (!isset($headerMap[$naturalKey])) {
            return [
                'total' => count($rows),
                'will_create' => 0,
                'will_update' => 0,
                'skipped' => 0,
                'warnings' => [],
                'errors' => [['row' => 1, 'column' => 'header', 'message' => "Missing required natural key column: {$naturalKey}"]],
                'headers' => $headers,
                'sample_rows' => [],
                'stats' => [],
            ];
        }

        $modelClass = $this->definition->getModelClass();
        $existingKeys = $modelClass::pluck($naturalKey)->map(fn($v) => (string)$v)->flip()->toArray();

        $seenInFile = [];
        $total = 0;
        $willCreate = 0;
        $willUpdate = 0;
        $skipped = 0;
        $this->warnings = [];
        $this->errors = [];
        $sampleRows = [];

        foreach ($rows as $idx => $row) {
            $rowNum = $idx + 2; // 1-indexed, accounting for header row
            if ($this->isEmptyRow($row)) {
                continue;
            }

            $total++;
            $mapped = $this->extractRowData($row, $headerMap);

            // Row-level skip hook (e.g. SKU 000000)
            if ($this->shouldSkipRow($mapped, $rowNum)) {
                $skipped++;
                continue;
            }

            $code = $mapped[$naturalKey] ?? null;
            if ($code === null || $code === '') {
                $this->errors[] = [
                    'row' => $rowNum,
                    'column' => $naturalKey,
                    'message' => "Empty natural key {$naturalKey}",
                    'raw' => $row,
                ];
                continue;
            }

            // In-file duplicate detection
            if (isset($seenInFile[$code])) {
                $this->errors[] = [
                    'row' => $rowNum,
                    'column' => $naturalKey,
                    'message' => "Duplicate code '{$code}' in file (first seen at row {$seenInFile[$code]})",
                    'raw' => $row,
                ];
                continue;
            }
            $seenInFile[$code] = $rowNum;

            // Validate row values
            $rowValid = $this->validateRow($mapped, $rowNum, $row);
            if (!$rowValid) {
                continue;
            }

            if (isset($existingKeys[$code])) {
                $willUpdate++;
            } else {
                $willCreate++;
            }

            if (count($sampleRows) < 10) {
                $sampleRows[] = $mapped;
            }
        }

        return [
            'total' => $total,
            'will_create' => $willCreate,
            'will_update' => $willUpdate,
            'skipped' => $skipped,
            'warnings' => $this->warnings,
            'errors' => $this->errors,
            'headers' => $headers,
            'sample_rows' => $sampleRows,
            'stats' => $this->stats,
        ];
    }

    public function commit(string $filePath, ?int $userId = null): array
    {
        $rows = $this->loadRows($filePath);
        if (empty($rows)) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'warnings' => [], 'errors' => []];
        }

        $headers = array_shift($rows);
        $headerMap = $this->mapHeaders($headers);

        $naturalKey = $this->definition->getNaturalKey();
        $modelClass = $this->definition->getModelClass();
        $table = $this->definition->getTable();

        $existingKeys = $modelClass::pluck($naturalKey)->map(fn($v) => (string)$v)->flip()->toArray();

        $toUpsert = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $seenInFile = [];
        $this->warnings = [];
        $this->errors = [];

        foreach ($rows as $idx => $row) {
            $rowNum = $idx + 2;
            if ($this->isEmptyRow($row)) {
                continue;
            }

            $mapped = $this->extractRowData($row, $headerMap);

            if ($this->shouldSkipRow($mapped, $rowNum)) {
                $skipped++;
                continue;
            }

            $code = $mapped[$naturalKey] ?? null;
            if ($code === null || $code === '' || isset($seenInFile[$code])) {
                $skipped++;
                continue;
            }
            $seenInFile[$code] = true;

            $cleaned = $this->cleanRowData($mapped, $rowNum);
            $toUpsert[] = $cleaned;

            if (isset($existingKeys[$code])) {
                $updated++;
            } else {
                $created++;
            }
        }

        // Commit in chunks of 500 in a single transaction
        DB::transaction(function () use ($toUpsert, $table, $naturalKey) {
            $chunks = array_chunk($toUpsert, 500);
            foreach ($chunks as $chunk) {
                if (empty($chunk)) continue;
                $this->performUpsert($table, $chunk, $naturalKey);
            }

            $this->afterCommit($toUpsert);
        });

        // Write AuditLog
        AuditLog::create([
            'user_id' => $userId ?: auth()->id(),
            'module_name' => $this->definition->getPermissionModule(),
            'action' => 'IMPORT',
            'record_table' => $table,
            'details_json' => [
                'master' => $this->definition->getKey(),
                'filename' => basename($filePath),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'warnings_count' => count($this->warnings),
                'errors_count' => count($this->errors),
                'stats' => $this->stats,
            ],
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'warnings' => $this->warnings,
            'errors' => $this->errors,
            'stats' => $this->stats,
        ];
    }

    protected function loadRows(string $filePath): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        return $sheet->toArray(null, true, false, false);
    }

    protected function mapHeaders(array $headers): array
    {
        $aliasMap = $this->definition->getHeaderMap();
        $map = [];

        foreach ($headers as $colIdx => $hdr) {
            $cleanHdr = strtolower(trim((string)$hdr));
            if ($cleanHdr === '' || $cleanHdr === 'lastmoddate' || $cleanHdr === 'itemimg') {
                continue;
            }

            if (isset($aliasMap[$cleanHdr])) {
                $map[$aliasMap[$cleanHdr]] = $colIdx;
            }
        }

        return $map;
    }

    protected function isEmptyRow(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string)$cell) !== '') {
                return false;
            }
        }
        return true;
    }

    protected function extractRowData(array $row, array $headerMap): array
    {
        $data = [];
        $naturalKey = $this->definition->getNaturalKey();

        foreach ($headerMap as $field => $colIdx) {
            $val = $row[$colIdx] ?? null;
            if ($val !== null) {
                $val = trim((string)$val);
                $val = preg_replace('/\s+/', ' ', $val);
            }
            $data[$field] = $val;
        }

        // Apply natural key format / padding
        if (isset($data[$naturalKey])) {
            $data[$naturalKey] = $this->definition->formatCode($data[$naturalKey]);
        }

        return $data;
    }

    protected function shouldSkipRow(array $mapped, int $rowNum): bool
    {
        return false;
    }

    protected function validateRow(array $mapped, int $rowNum, array $rawRow): bool
    {
        return true;
    }

    protected function cleanRowData(array $mapped, int $rowNum): array
    {
        $key = $this->definition->getKey();
        $cleaned = [];

        foreach ($this->definition->getColumns() as $field => $col) {
            $val = $mapped[$field] ?? ($col['default'] ?? null);

            // Boolean parsing
            if (($col['cast'] ?? null) === 'boolean') {
                $val = $this->parseBoolean($val, $col['default'] ?? true);
            } elseif (($col['cast'] ?? null) === 'float_round_4') {
                $val = ($val !== null && $val !== '') ? round((float)$val, 4) : null;
            } elseif (($col['cast'] ?? null) === 'float_round_3') {
                $val = ($val !== null && $val !== '') ? round((float)$val, 3) : null;
            }

            $cleaned[$field] = $val;
        }

        // Master-specific cleaning rules
        if ($key === 'uom') {
            $name = $cleaned['uom_name'] ?? '';
            if (str_contains(strtoupper($name), 'NOT USED')) {
                $cleaned['is_active'] = false;
            }
            if (empty($cleaned['uom_type'])) {
                $cleaned['uom_type'] = 'COUNT';
            }
        } elseif ($key === 'groups') {
            $name = $cleaned['group_name'] ?? '';
            if (str_contains(strtoupper($name), 'TO REMOVE')) {
                $cleaned['is_active'] = false;
            }
        } elseif ($key === 'categories') {
            $name = $cleaned['category_name'] ?? '';
            if (str_contains(strtoupper($name), 'NOT USED')) {
                $cleaned['is_active'] = false;
            }
        } elseif ($key === 'payment_terms') {
            $code = $cleaned['term_code'] ?? '';
            if (is_numeric($code)) {
                $cleaned['days'] = (int)$code;
            } elseif (in_array(strtoupper($code), ['IOD', 'P1'])) {
                $cleaned['days'] = 0;
            } else {
                $cleaned['days'] = (int)($cleaned['days'] ?? 0);
            }

            if (!isset($cleaned['sort_order']) || $cleaned['sort_order'] === null || $cleaned['sort_order'] === '') {
                $cleaned['sort_order'] = $cleaned['days'];
            }
        } elseif ($key === 'shipping_modes') {
            $cleaned['mode_code'] = strtoupper($cleaned['mode_code'] ?? '');
            if (!empty($cleaned['mode_name'])) {
                $cleaned['mode_name'] = mb_convert_case($cleaned['mode_name'], MB_CASE_TITLE, 'UTF-8');
            }
        } elseif ($key === 'branches') {
            $firstCompany = Company::first();
            $cleaned['company_id'] = $firstCompany?->company_id ?? 1;

            $bName = strtoupper($cleaned['branch_name'] ?? '');
            if (str_contains($bName, 'SHOP') || str_contains($bName, 'SALALAH') || str_contains($bName, 'BURAIMI')) {
                $cleaned['branch_type'] = 'RETAIL';
            } elseif (str_contains($bName, 'SOHAR PORT WAREHOUSE')) {
                $cleaned['branch_type'] = 'HARBOR';
            } elseif (str_contains($bName, 'MAIN OFFICE') || str_contains($bName, 'ON TRADE SALES') || str_contains($bName, 'KDP-BARKA')) {
                $cleaned['branch_type'] = 'WHOLESALE';
            } else {
                $cleaned['branch_type'] = 'MIXED';
            }
        }

        // Add timestamps if model supports them
        $modelClass = $this->definition->getModelClass();
        $model = new $modelClass();
        if ($model->usesTimestamps()) {
            $cleaned['created_at'] = now();
            $cleaned['updated_at'] = now();
        }

        return $cleaned;
    }

    protected function parseBoolean($val, bool $default = false): bool
    {
        if ($val === null || $val === '') {
            return $default;
        }

        if (is_bool($val)) {
            return $val;
        }

        $str = strtoupper(trim((string)$val));
        if (in_array($str, ['TRUE', '1', 'T', 'Y', 'YES'])) {
            return true;
        }
        if (in_array($str, ['FALSE', '0', 'F', 'N', 'NO'])) {
            return false;
        }

        return $default;
    }

    protected function performUpsert(string $table, array $chunk, string $naturalKey): void
    {
        // Extract all column names present in this chunk
        $allCols = [];
        foreach ($chunk as $row) {
            foreach (array_keys($row) as $c) {
                $allCols[$c] = true;
            }
        }
        $columns = array_keys($allCols);

        // Normalize rows so every row has all columns
        $normalized = [];
        foreach ($chunk as $row) {
            $norm = [];
            foreach ($columns as $c) {
                $norm[$c] = $row[$c] ?? null;
            }
            $normalized[] = $norm;
        }

        $updateCols = array_diff($columns, [$naturalKey, 'created_at']);
        try {
            DB::table($table)->upsert($normalized, [$naturalKey], $updateCols);
        } catch (\Throwable $e) {
            // Fallback for tables where naturalKey lacks DB-level unique index (e.g. SQLite legacy uom/branches)
            foreach ($normalized as $row) {
                $keyVal = $row[$naturalKey] ?? null;
                if ($keyVal === null) continue;
                $rowUpdates = array_diff_key($row, array_flip([$naturalKey, 'created_at']));
                DB::table($table)->updateOrInsert([$naturalKey => $keyVal], $rowUpdates);
            }
        }
    }

    protected function afterCommit(array $upsertedRows): void
    {
        if ($this->definition->getKey() === 'payment_terms') {
            // Customer backfill: set customers.payment_term_id by matching customers.payment_terms_days
            // to payment_terms.days (lowest sort_order wins on ties).
            $terms = PaymentTerm::where('is_active', true)
                ->orderBy('days')
                ->orderBy('sort_order')
                ->orderBy('payment_term_id')
                ->get()
                ->groupBy('days');

            foreach (Customer::all() as $cust) {
                $days = $cust->payment_terms_days ?? 0;
                $matchingTerm = $terms->get($days)?->first();
                if ($matchingTerm) {
                    $cust->payment_term_id = $matchingTerm->payment_term_id;
                    $cust->save();
                }
            }
        }
    }
}
