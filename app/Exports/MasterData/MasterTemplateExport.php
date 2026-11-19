<?php

namespace App\Exports\MasterData;

use App\Models\Agency;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductSubGroup;
use App\Models\ProductType;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Support\MasterData\MasterDefinition;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class MasterTemplateExport implements WithMultipleSheets
{
    protected MasterDefinition $definition;

    public function __construct(string|MasterDefinition $master)
    {
        $this->definition = is_string($master) ? MasterDefinition::get($master) : $master;
    }

    public function sheets(): array
    {
        return [
            new MasterTemplateSheet($this->definition),
            new MasterValidValuesSheet($this->definition),
        ];
    }
}

class MasterTemplateSheet implements FromCollection, WithHeadings, WithColumnFormatting, ShouldAutoSize, WithTitle
{
    protected MasterDefinition $definition;

    public function __construct(MasterDefinition $definition)
    {
        $this->definition = $definition;
    }

    public function collection(): Collection
    {
        return collect([
            $this->definition->getExampleRow(),
        ]);
    }

    public function headings(): array
    {
        return $this->definition->getTemplateHeadings();
    }

    public function title(): string
    {
        return 'Template';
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

class MasterValidValuesSheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    protected MasterDefinition $definition;

    public function __construct(MasterDefinition $definition)
    {
        $this->definition = $definition;
    }

    public function title(): string
    {
        return 'Valid Values';
    }

    public function headings(): array
    {
        return ['Entity', 'Code / Value', 'Name / Description', 'Extra Details / Hint'];
    }

    public function collection(): Collection
    {
        $rows = collect();

        if ($this->definition->getKey() === 'products') {
            // Categories
            foreach (ProductCategory::where('is_active', true)->orderBy('category_code')->get() as $cat) {
                $rows->push(['Category', $cat->category_code, $cat->category_name, 'GL: ' . $cat->inv_gl_code]);
            }
            // Groups
            foreach (ProductGroup::where('is_active', true)->orderBy('group_code')->get() as $grp) {
                $rows->push(['Group', $grp->group_code, $grp->group_name, '']);
            }
            // Sub-Groups
            foreach (ProductSubGroup::where('is_active', true)->orderBy('sub_group_code')->get() as $sub) {
                $rows->push(['Sub-Group', $sub->sub_group_code, $sub->sub_group_name, '']);
            }
            // Types
            foreach (ProductType::where('is_active', true)->orderBy('type_code')->get() as $type) {
                $rows->push(['Type', $type->type_code, $type->type_name, '']);
            }
            // Agencies
            foreach (Agency::where('is_active', true)->orderBy('agency_code')->get() as $ag) {
                $rows->push(['Agency', $ag->agency_code, $ag->agency_name, '']);
            }
            // UOM
            foreach (Uom::where('is_active', true)->orderBy('uom_code')->get() as $uom) {
                $rows->push(['UOM', $uom->uom_code, $uom->uom_name, 'Type: ' . $uom->uom_type]);
            }
            // Tax rates
            foreach (TaxVatRate::where('is_active', true)->orderBy('tax_code')->get() as $tax) {
                $rows->push(['Tax Code', $tax->tax_code, $tax->tax_name, $tax->tax_rate . '%']);
            }
        } elseif ($this->definition->getKey() === 'categories') {
            foreach (TaxVatRate::where('is_active', true)->orderBy('tax_code')->get() as $tax) {
                $rows->push(['Tax Code', $tax->tax_code, $tax->tax_name, $tax->tax_rate . '%']);
            }
            $rows->push(['Boolean Fields', 'TRUE / FALSE', 'Applicable to Active flag', 'Leave blank for default TRUE']);
        } else {
            $rows->push(['Boolean Fields', 'TRUE / FALSE', 'Applicable to Active / flag columns', 'Leave blank for default TRUE']);
            if ($this->definition->getCodeWidth() > 0) {
                $rows->push([
                    'Code Format',
                    sprintf('%0' . $this->definition->getCodeWidth() . 'd', 1),
                    "Zero-padded to {$this->definition->getCodeWidth()} digits",
                    "Codes will be formatted automatically on import"
                ]);
            }
        }

        return $rows;
    }
}
