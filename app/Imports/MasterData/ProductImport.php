<?php

namespace App\Imports\MasterData;

use App\Models\Agency;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductSubGroup;
use App\Models\ProductType;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use Database\Seeders\UomAndTaxSeeder;
use Illuminate\Support\Facades\DB;

class ProductImport extends BaseMasterImport
{
    public const DUTY_FREE_TYPES = ['DF', 'DG'];

    protected array $categoriesMap = [];
    protected array $groupsMap = [];
    protected array $subGroupsMap = [];
    protected array $typesMap = [];
    protected array $agenciesMap = [];
    protected array $uomMap = [];
    protected array $uomNames = [];
    protected array $taxRatesMap = [];

    protected int $nullTaxRateCount = 0;
    protected int $dutyFreeMismatchCount = 0;
    protected array $missingTaxRows = [];
    protected array $plainCtnItems = [];
    protected array $dutyFreeMismatchRows = [];
    protected array $unknownFkWarnings = [];

    public function __construct()
    {
        parent::__construct('products');
        $this->initLookups();
    }

    public static function isDutyFreeEligible(bool $legacyFlag, ?string $typeCode): bool
    {
        $isDfType = in_array(strtoupper(trim((string)$typeCode)), self::DUTY_FREE_TYPES, true);
        return $legacyFlag || $isDfType;
    }

    protected function initLookups(): void
    {
        // Ensure VAT rows exist
        $requiredVat = ['VAT-STD', 'VAT-ZERO', 'VAT-EXEMPT'];
        $existingVatCodes = TaxVatRate::whereIn('tax_code', $requiredVat)->pluck('tax_code')->toArray();
        if (count($existingVatCodes) < count($requiredVat)) {
            (new UomAndTaxSeeder())->run();
        }

        $this->categoriesMap = ProductCategory::whereNotNull('category_code')
            ->pluck('category_id', 'category_code')
            ->toArray();

        $this->groupsMap = ProductGroup::pluck('group_id', 'group_code')->toArray();
        $this->subGroupsMap = ProductSubGroup::pluck('sub_group_id', 'sub_group_code')->toArray();
        $this->typesMap = ProductType::pluck('product_type_id', 'type_code')->toArray();
        $this->agenciesMap = Agency::pluck('agency_id', 'agency_code')->toArray();
        $this->uomMap = Uom::pluck('uom_id', 'uom_code')->toArray();
        $this->uomNames = Uom::pluck('uom_name', 'uom_id')->toArray();

        $this->taxRatesMap = TaxVatRate::whereNotNull('tax_code')
            ->pluck('tax_rate_id', 'tax_code')
            ->toArray();
    }

    public function preview(string $filePath): array
    {
        $rows = $this->loadRows($filePath);
        if (!empty($rows)) {
            $headers = $rows[0];
            $headerMap = $this->mapHeaders($headers);
            if (!isset($headerMap['packing_charge_per_carton']) && !str_contains(str_replace('\\', '/', $filePath), 'seeders/data/legacy')) {
                return [
                    'total' => max(0, count($rows) - 1),
                    'will_create' => 0,
                    'will_update' => 0,
                    'skipped' => 0,
                    'warnings' => [],
                    'errors' => [['row' => 1, 'column' => 'packing_charge_per_carton', 'message' => "Missing required column: 'packing_charge_per_carton'"]],
                    'headers' => $headers,
                    'sample_rows' => [],
                    'stats' => [],
                ];
            }
        }

        return parent::preview($filePath);
    }

    public function commit(string $filePath, ?int $userId = null): array
    {
        $rows = $this->loadRows($filePath);
        if (!empty($rows)) {
            $headers = $rows[0];
            $headerMap = $this->mapHeaders($headers);
            if (!isset($headerMap['packing_charge_per_carton']) && !str_contains(str_replace('\\', '/', $filePath), 'seeders/data/legacy')) {
                return [
                    'created' => 0,
                    'updated' => 0,
                    'skipped' => 0,
                    'warnings' => [],
                    'errors' => [['row' => 1, 'column' => 'packing_charge_per_carton', 'message' => "Missing required column: 'packing_charge_per_carton'"]],
                    'stats' => [],
                ];
            }
        }

        return parent::commit($filePath, $userId);
    }

    protected function shouldSkipRow(array $mapped, int $rowNum): bool
    {
        $sku = trim((string)($mapped['sku_code'] ?? ''));
        if ($sku === '000000') {
            $this->stats['skipped_skus'][] = '000000';
            return true;
        }

        return false;
    }

    protected function extractRowData(array $row, array $headerMap): array
    {
        $data = parent::extractRowData($row, $headerMap);

        // Keep raw row for legacy metadata extraction
        $data['_raw_row'] = $row;

        return $data;
    }

    protected function cleanRowData(array $mapped, int $rowNum): array
    {
        $rawRow = $mapped['_raw_row'] ?? [];
        $sku = trim((string)($mapped['sku_code'] ?? ''));

        // 1. Natural key & names
        $cleaned = [
            'sku_code' => $sku,
            'product_name' => trim((string)($mapped['product_name'] ?? 'N/A')),
            'alt_name' => !empty($mapped['alt_name']) ? trim((string)$mapped['alt_name']) : null,
            'pack_size' => !empty($mapped['pack_size']) ? trim((string)$mapped['pack_size']) : null,
            'origin_country_code' => !empty($mapped['origin_country_code']) ? trim((string)$mapped['origin_country_code']) : null,
            'reorder_level' => !empty($mapped['reorder_level']) && is_numeric($mapped['reorder_level']) ? (int) round((float)$mapped['reorder_level']) : 0,
            'barcode' => null,
            'image_path' => null,
            'hs_code' => null,
        ];

        // 2. Category lookup
        $catCode = trim((string)($mapped['category_code'] ?? ''));
        if ($catCode !== '' && is_numeric($catCode)) {
            $catCode = str_pad($catCode, 2, '0', STR_PAD_LEFT);
        }
        if ($catCode !== '' && isset($this->categoriesMap[$catCode])) {
            $cleaned['category_id'] = $this->categoriesMap[$catCode];
        } else {
            $cleaned['category_id'] = null;
            if ($catCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'category_code',
                    'message' => "Unknown Category Code: '{$catCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['category_code'][$catCode] = ($this->unknownFkWarnings['category_code'][$catCode] ?? 0) + 1;
            }
        }

        // 3. Group lookup
        $grpCode = trim((string)($mapped['group_code'] ?? ''));
        if ($grpCode !== '' && is_numeric($grpCode)) {
            $grpCode = str_pad($grpCode, 3, '0', STR_PAD_LEFT);
        }
        if ($grpCode !== '' && isset($this->groupsMap[$grpCode])) {
            $cleaned['group_id'] = $this->groupsMap[$grpCode];
        } else {
            $cleaned['group_id'] = null;
            if ($grpCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'group_code',
                    'message' => "Unknown Group Code: '{$grpCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['group_code'][$grpCode] = ($this->unknownFkWarnings['group_code'][$grpCode] ?? 0) + 1;
            }
        }

        // 4. SubGroup lookup
        $subGrpCode = trim((string)($mapped['sub_group_code'] ?? ''));
        if ($subGrpCode !== '' && is_numeric($subGrpCode)) {
            $subGrpCode = str_pad($subGrpCode, 3, '0', STR_PAD_LEFT);
        }
        if ($subGrpCode !== '' && isset($this->subGroupsMap[$subGrpCode])) {
            $cleaned['sub_group_id'] = $this->subGroupsMap[$subGrpCode];
        } else {
            $cleaned['sub_group_id'] = null;
            if ($subGrpCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'sub_group_code',
                    'message' => "Unknown Sub-Group Code: '{$subGrpCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['sub_group_code'][$subGrpCode] = ($this->unknownFkWarnings['sub_group_code'][$subGrpCode] ?? 0) + 1;
            }
        }

        // 5. Product Type lookup
        $typeCode = trim((string)($mapped['type_code'] ?? ''));
        if ($typeCode !== '' && isset($this->typesMap[$typeCode])) {
            $cleaned['product_type_id'] = $this->typesMap[$typeCode];
        } else {
            $cleaned['product_type_id'] = null;
            if ($typeCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'type_code',
                    'message' => "Unknown Product Type Code: '{$typeCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['type_code'][$typeCode] = ($this->unknownFkWarnings['type_code'][$typeCode] ?? 0) + 1;
            }
        }

        // 6. Agency lookup
        $agencyCode = trim((string)($mapped['agency_code'] ?? ''));
        if ($agencyCode !== '' && is_numeric($agencyCode)) {
            $agencyCode = str_pad($agencyCode, 3, '0', STR_PAD_LEFT);
        }
        if ($agencyCode !== '' && isset($this->agenciesMap[$agencyCode])) {
            $cleaned['agency_id'] = $this->agenciesMap[$agencyCode];
        } else {
            $cleaned['agency_id'] = null;
            if ($agencyCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'agency_code',
                    'message' => "Unknown Agency Code: '{$agencyCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['agency_code'][$agencyCode] = ($this->unknownFkWarnings['agency_code'][$agencyCode] ?? 0) + 1;
            }
        }

        // 7. Base UOM lookup
        $baseUomCode = trim((string)($mapped['base_uom_code'] ?? ''));
        if ($baseUomCode !== '' && isset($this->uomMap[$baseUomCode])) {
            $cleaned['base_uom_id'] = $this->uomMap[$baseUomCode];
        } else {
            $cleaned['base_uom_id'] = null;
            if ($baseUomCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'base_uom_code',
                    'message' => "Unknown Base UOM Code: '{$baseUomCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['base_uom_code'][$baseUomCode] = ($this->unknownFkWarnings['base_uom_code'][$baseUomCode] ?? 0) + 1;
            }
        }

        // 8. Default UOM lookup
        $defUomCode = trim((string)($mapped['default_uom_code'] ?? ''));
        if ($defUomCode !== '' && isset($this->uomMap[$defUomCode])) {
            $cleaned['default_uom_id'] = $this->uomMap[$defUomCode];
        } else {
            $cleaned['default_uom_id'] = null;
            if ($defUomCode !== '') {
                $this->warnings[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'column' => 'default_uom_code',
                    'message' => "Unknown Default UOM Code: '{$defUomCode}'. Set to null.",
                ];
                $this->unknownFkWarnings['default_uom_code'][$defUomCode] = ($this->unknownFkWarnings['default_uom_code'][$defUomCode] ?? 0) + 1;
            }
        }

        // 9. Tax Rate lookup: Blank MA_TAX_CODE must strictly set tax_rate_id = NULL without fallback
        $rawTax = strtoupper(trim((string)($mapped['tax_code'] ?? '')));
        $taxMap = [
            'SR' => 'VAT-STD',
            'ZR' => 'VAT-ZERO',
            'EX' => 'VAT-EXEMPT',
            'VAT-STD' => 'VAT-STD',
            'VAT-ZERO' => 'VAT-ZERO',
            'VAT-EXEMPT' => 'VAT-EXEMPT',
        ];
        if ($rawTax === '') {
            $cleaned['tax_rate_id'] = null;
            $this->nullTaxRateCount++;
            $this->missingTaxRows[] = [
                'sku_code' => $sku,
                'product_name' => $cleaned['product_name'],
            ];
        } elseif (isset($taxMap[$rawTax]) && isset($this->taxRatesMap[$taxMap[$rawTax]])) {
            $cleaned['tax_rate_id'] = $this->taxRatesMap[$taxMap[$rawTax]];
        } else {
            $cleaned['tax_rate_id'] = null;
            $this->warnings[] = [
                'row' => $rowNum,
                'sku' => $sku,
                'column' => 'tax_code',
                'message' => "Unknown Tax Code '{$rawTax}'. Set to null.",
            ];
            $this->unknownFkWarnings['tax_code'][$rawTax] = ($this->unknownFkWarnings['tax_code'][$rawTax] ?? 0) + 1;
        }

        // 10. Booleans
        // MA_INACTIVE: inverted (blank/0 -> active, 1/true -> inactive)
        $rawInactive = $mapped['is_active'] ?? null;
        if ($rawInactive === null || $rawInactive === '' || $rawInactive === '0' || $rawInactive === 0 || strtoupper((string)$rawInactive) === 'FALSE') {
            $cleaned['is_active'] = true;
        } else {
            $cleaned['is_active'] = false;
        }

        // MA_NONSTK: inverted (blank/0 -> stock item true, 1/true -> stock item false)
        $rawNonStk = $mapped['is_stock_item'] ?? null;
        if ($rawNonStk === null || $rawNonStk === '' || $rawNonStk === '0' || $rawNonStk === 0 || strtoupper((string)$rawNonStk) === 'FALSE') {
            $cleaned['is_stock_item'] = true;
        } else {
            $cleaned['is_stock_item'] = false;
        }

        // MA_EXPIRY: normal (blank/0 -> false, 1/true -> true)
        $rawExpiry = $mapped['has_expiry'] ?? null;
        $cleaned['has_expiry'] = $this->parseBoolean($rawExpiry, false);

        // 11. Duty free eligibility: MA_DUTYFREE true OR type in DF/DG encapsulated in isDutyFreeEligible
        $rawDf = strtoupper(trim((string)($mapped['is_duty_free_eligible'] ?? '')));
        $isDfBool = in_array($rawDf, ['TRUE', '1', 'T', 'YES'], true);
        $finalDf = self::isDutyFreeEligible($isDfBool, $typeCode);
        $isDfType = in_array(strtoupper($typeCode), self::DUTY_FREE_TYPES, true);

        if ($isDfBool !== $isDfType) {
            $this->dutyFreeMismatchCount++;
            $this->dutyFreeMismatchRows[] = [
                'sku_code' => $sku,
                'product_name' => $cleaned['product_name'],
                'ma_dutyfree' => $isDfBool ? 'TRUE' : 'FALSE',
                'type_code' => $typeCode,
                'final_value' => $finalDf ? 'TRUE' : 'FALSE',
            ];
        }
        $cleaned['is_duty_free_eligible'] = $finalDf;

        // 11b. Customs duty rate and packing charge (new columns)
        $rawDutyRate = $mapped['customs_duty_rate_percent'] ?? null;
        $cleaned['customs_duty_rate_percent'] = is_numeric($rawDutyRate) ? (float)$rawDutyRate : 0;

        $rawPacking = $mapped['packing_charge_per_carton'] ?? null;
        if ($rawPacking === null || trim((string)$rawPacking) === '') {
            $cleaned['packing_charge_per_carton'] = 0.0;
            $this->warnings[] = [
                'row' => $rowNum,
                'sku' => $sku,
                'column' => 'packing_charge_per_carton',
                'message' => "Packing charge per carton empty for row {$rowNum} (SKU {$sku}). Defaulted to 0.000.",
            ];
        } elseif (!is_numeric($rawPacking) || (float)$rawPacking < 0) {
            $cleaned['packing_charge_per_carton'] = 0.0;
            $this->warnings[] = [
                'row' => $rowNum,
                'sku' => $sku,
                'column' => 'packing_charge_per_carton',
                'message' => "Invalid packing charge per carton '{$rawPacking}' at row {$rowNum}. Defaulted to 0.000.",
            ];
        } else {
            $cleaned['packing_charge_per_carton'] = round((float)$rawPacking, 3);
        }

        // 12. Liquor Permit requirement
        $cleaned['is_permit_required'] = in_array($catCode, ['01', '02', '03'], true);

        // 13. Legacy meta
        $metaKeys = [
            'MASIC' => 2,
            'MABINNO' => 4,
            'MAQOR' => 5,
            'MALATC' => 7,
            'MA_MIN_QTY' => 9,
            'MA_MAX_QTY' => 10,
            'MALEAD' => 18,
            'MA_SUP' => 20,
            'MAPDS2' => 22,
            'MA_CONS_GL' => 24,
            'MA_DUTY_PAY' => 25,
            'MA_OLD' => 27,
            'MAJBCAT' => 15,
        ];
        $meta = [];
        foreach ($metaKeys as $mKey => $colIdx) {
            if (isset($rawRow[$colIdx])) {
                $mVal = trim((string)$rawRow[$colIdx]);
                if ($mVal !== '') {
                    $meta[$mKey] = $mVal;
                }
            }
        }
        $cleaned['legacy_meta'] = !empty($meta) ? json_encode($meta) : null;

        // Save reference for UOM conversion check in afterCommit
        $cleaned['_base_uom_code'] = $baseUomCode;
        $cleaned['_def_uom_code'] = $defUomCode;

        return $cleaned;
    }

    protected function afterCommit(array $upsertedRows): void
    {
        parent::afterCommit($upsertedRows);

        $skuToId = Product::whereIn('sku_code', array_column($upsertedRows, 'sku_code'))
            ->pluck('product_id', 'sku_code')
            ->toArray();

        $conversions = [];
        foreach ($upsertedRows as $row) {
            $sku = $row['sku_code'];
            $productId = $skuToId[$sku] ?? null;
            if (!$productId) continue;

            $defUomId = $row['default_uom_id'] ?? null;
            $baseUomId = $row['base_uom_id'] ?? null;

            if (!$defUomId || !$baseUomId || $defUomId === $baseUomId) {
                continue;
            }

            $defUomName = $this->uomNames[$defUomId] ?? '';
            $defUomCode = $row['_def_uom_code'] ?? '';

            // Match "CARTON - N NOS" or "N NOS" or "Carton N" or code like CT0012
            if (preg_match('/(?:CARTON\s*-?\s*(\d+)\s*NOS?)|(?:^(\d+)\s*NOS?$)|(?:CARTON\s+(\d+))/i', $defUomName, $m)) {
                $factor = (float)($m[1] ?: ($m[2] ?: $m[3]));
                $conversions[] = [
                    'product_id' => $productId,
                    'from_uom_id' => $defUomId,
                    'to_uom_id' => $baseUomId,
                    'conversion_factor' => $factor,
                    'is_active' => true,
                ];
            } elseif (preg_match('/^CT0*(\d+)$/i', $defUomCode, $m)) {
                $factor = (float)$m[1];
                $conversions[] = [
                    'product_id' => $productId,
                    'from_uom_id' => $defUomId,
                    'to_uom_id' => $baseUomId,
                    'conversion_factor' => $factor,
                    'is_active' => true,
                ];
            } elseif (strtoupper($defUomCode) === 'CTN' || strtoupper($defUomName) === 'CARTON') {
                // Plain CTN without numeric bottle count: do NOT create conversion row and never use 1.000 factor
                $this->plainCtnItems[$sku] = [
                    'sku_code' => $sku,
                    'product_name' => $row['product_name'],
                    'base_uom_code' => $row['_base_uom_code'] ?? '',
                    'default_uom_code' => $defUomCode,
                ];
            }
        }

        // Upsert product-specific conversions in chunks
        if (!empty($conversions)) {
            $chunks = array_chunk($conversions, 500);
            foreach ($chunks as $chunk) {
                foreach ($chunk as $conv) {
                    UomConversion::updateOrCreate(
                        [
                            'product_id' => $conv['product_id'],
                            'from_uom_id' => $conv['from_uom_id'],
                            'to_uom_id' => $conv['to_uom_id'],
                        ],
                        [
                            'conversion_factor' => $conv['conversion_factor'],
                            'is_active' => true,
                        ]
                    );
                }
            }
        }

        // Write CSV reports to storage/app/reports/
        $this->writeCsvReport('products_missing_tax.csv', ['sku_code', 'product_name'], $this->missingTaxRows);
        $this->writeCsvReport('products_ctn_no_conversion.csv', ['sku_code', 'product_name', 'base_uom_code', 'default_uom_code'], array_values($this->plainCtnItems));
        $this->writeCsvReport('products_dutyfree_mismatch.csv', ['sku_code', 'product_name', 'ma_dutyfree', 'type_code', 'final_value'], $this->dutyFreeMismatchRows);

        $this->stats['conversions_created'] = count($conversions);
        $this->stats['plain_ctn_no_conversion'] = array_values($this->plainCtnItems);
        $this->stats['null_tax_rate_count'] = $this->nullTaxRateCount;
        $this->stats['duty_free_mismatch_count'] = $this->dutyFreeMismatchCount;
        $this->stats['unknown_fk_warnings'] = $this->unknownFkWarnings;
        $this->stats['reports_generated'] = [
            'storage/app/reports/products_missing_tax.csv' => count($this->missingTaxRows),
            'storage/app/reports/products_ctn_no_conversion.csv' => count($this->plainCtnItems),
            'storage/app/reports/products_dutyfree_mismatch.csv' => count($this->dutyFreeMismatchRows),
        ];
    }

    protected function writeCsvReport(string $filename, array $headers, array $rows): void
    {
        $reportsDir = storage_path('app/reports');
        if (!is_dir($reportsDir)) {
            @mkdir($reportsDir, 0755, true);
        }

        $path = $reportsDir . DIRECTORY_SEPARATOR . $filename;
        $fp = fopen($path, 'w');
        if ($fp) {
            fputcsv($fp, $headers);
            foreach ($rows as $row) {
                fputcsv($fp, array_values($row));
            }
            fclose($fp);
        }
    }

    protected function performUpsert(string $table, array $chunk, string $naturalKey): void
    {
        // Strip temporary helper columns before writing to DB
        foreach ($chunk as &$row) {
            unset($row['_raw_row'], $row['_base_uom_code'], $row['_def_uom_code']);
        }
        unset($row);

        parent::performUpsert($table, $chunk, $naturalKey);
    }
}
