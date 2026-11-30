<?php

namespace App\Exports\MasterData;

use App\Models\Product;
use App\Support\MasterData\MasterDefinition;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class MasterExport implements FromQuery, WithHeadings, WithMapping, WithColumnFormatting, ShouldAutoSize
{
    protected MasterDefinition $definition;
    protected ?string $searchTerm;
    protected ?string $statusFilter;

    public function __construct(string|MasterDefinition $master, ?string $searchTerm = null, ?string $statusFilter = null)
    {
        $this->definition = is_string($master) ? MasterDefinition::get($master) : $master;
        $this->searchTerm = $searchTerm;
        $this->statusFilter = $statusFilter;
    }

    public function query(): Builder
    {
        $modelClass = $this->definition->getModelClass();
        $query = $modelClass::query();

        if ($this->definition->getKey() === 'products') {
            $query->with([
                'category',
                'group',
                'subGroup',
                'productType',
                'agency',
                'baseUom',
                'defaultUom',
                'taxRate',
            ]);
        }

        // Status filter
        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        // Search term
        if (!empty($this->searchTerm)) {
            $term = '%' . $this->searchTerm . '%';
            $naturalKey = $this->definition->getNaturalKey();
            $query->where(function ($q) use ($term, $naturalKey) {
                $q->where($naturalKey, 'like', $term);
                if ($this->definition->getKey() === 'products') {
                    $q->orWhere('product_name', 'like', $term)
                      ->orWhere('alt_name', 'like', $term);
                } elseif ($this->definition->getKey() === 'categories') {
                    $q->orWhere('category_name', 'like', $term);
                } elseif (in_array($this->definition->getKey(), ['groups', 'sub_groups', 'types', 'agencies', 'shipping_modes'])) {
                    $nameCol = str_replace('_code', '_name', $naturalKey);
                    $q->orWhere($nameCol, 'like', $term);
                }
            });
        }

        return $query->orderBy($this->definition->getNaturalKey());
    }

    public function headings(): array
    {
        return $this->definition->getTemplateHeadings();
    }

    public function map($row): array
    {
        if ($this->definition->getKey() === 'products' && $row instanceof Product) {
            return [
                $row->sku_code,
                $row->product_name,
                $row->alt_name,
                $row->category?->category_code,
                $row->group?->group_code,
                $row->subGroup?->sub_group_code,
                $row->productType?->type_code,
                $row->agency?->agency_code,
                $row->baseUom?->uom_code,
                $row->defaultUom?->uom_code,
                $row->taxRate?->tax_code,
                $row->pack_size,
                $row->origin_country_code,
                $row->reorder_level !== null ? number_format((float) $row->reorder_level, 0, '.', '') : '',
                $row->is_duty_free_eligible ? 'TRUE' : 'FALSE',
                number_format((float)($row->customs_duty_rate_percent ?? 0), 3, '.', ''),
                number_format((float)($row->packing_charge_per_carton ?? 0), 3, '.', ''),
                $row->is_stock_item ? 'TRUE' : 'FALSE',
                $row->has_expiry ? 'TRUE' : 'FALSE',
                $row->is_permit_required ? 'TRUE' : 'FALSE',
                $row->is_active ? 'TRUE' : 'FALSE',
            ];
        }

        $mapped = [];
        foreach ($this->definition->getColumns() as $field => $col) {
            $val = $row->{$field};

            if (($col['cast'] ?? null) === 'boolean') {
                $mapped[] = $val ? 'TRUE' : 'FALSE';
            } elseif ($field === $this->definition->getNaturalKey() || str_ends_with($field, '_code')) {
                $mapped[] = $this->definition->formatCode((string)$val);
            } elseif (is_numeric($val) && str_starts_with((string)($col['cast'] ?? ''), 'float_round_')) {
                $decimals = (int) substr($col['cast'], strlen('float_round_'));
                $mapped[] = number_format((float)$val, $decimals, '.', '');
            } else {
                $mapped[] = $val;
            }
        }

        return $mapped;
    }

    public function columnFormats(): array
    {
        $formats = [];
        $colIndex = 1;

        foreach ($this->definition->getColumns() as $field => $col) {
            $letter = Coordinate::stringFromColumnIndex($colIndex);

            if ($field === $this->definition->getNaturalKey()
                || str_ends_with($field, '_code')
                || str_ends_with($field, '_cd')
                || str_ends_with($field, '_gl_code')
                || $this->definition->getCodeWidth() > 0 && $colIndex === 1
            ) {
                $formats[$letter] = NumberFormat::FORMAT_TEXT;
            }

            $colIndex++;
        }

        return $formats;
    }
}
