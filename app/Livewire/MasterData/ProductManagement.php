<?php

namespace App\Livewire\MasterData;

use App\Livewire\Concerns\HasBulkImportExport;
use App\Models\Agency;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductPricingTier;
use App\Models\ProductSubGroup;
use App\Models\ProductType;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ProductManagement extends Component
{
    use WithPagination;
    use HasBulkImportExport;

    public $search = '';
    public $category_id = '';
    public $brand_id = '';
    public $group_id = '';
    public $product_type_id = '';
    public $statusFilter = '';
    public $missingPackingChargeFilter = false;

    public $showModal = false;
    public $isEdit = false;
    public $product_id;

    public $sku_code;
    public $barcode;
    public $product_name;
    public $alt_name;
    public $cat_id;
    public $brd_id;
    public $modal_group_id;
    public $modal_sub_group_id;
    public $modal_product_type_id;
    public $modal_agency_id;
    public $base_uom_id;
    public $default_uom_id;
    public $tax_rate_id;
    public $hs_code;
    public $pack_size;
    public $origin_country_code;
    public $unit_price = '';
    public $opening_stock = '';
    public $reorder_level = 0;
    public $is_duty_free_eligible = false;
    public $customs_duty_rate_percent = '0.000';
    public $packing_charge_per_carton = '0.000';
    public $is_stock_item = true;
    public $has_expiry = false;
    public $is_permit_required = false;
    public $is_active = true;

    // Dynamic Add New & Delete Manager properties
    public $custom_category_name = '';
    public $isCustomCategory = false;

    public $custom_brand_name = '';
    public $isCustomBrand = false;

    public $custom_uom_code = '';
    public $custom_uom_name = '';
    public $isCustomUom = false;

    public $custom_tax_name = '';
    public $custom_tax_rate = '';
    public $isCustomTax = false;

    // Item Delete Modal properties
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = '';
    public int $itemToDeleteId = 0;
    public string $itemToDeleteName = '';

    public function getMasterKey(): string
    {
        return 'products';
    }

    /**
     * Normalise a DB/decimal/blank value to a whole number (e.g. "12.000" => 12, '' => 0).
     */
    protected function toWholeNumber($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return (int) round((float) $value);
    }

    /**
     * Select options use string ids, so keep bound ids as strings (null when empty).
     */
    protected function toIdString($value): ?string
    {
        return ($value === null || $value === '') ? null : (string) $value;
    }

    public function confirmDeleteItem(string $type, int $id, string $name): void
    {
        $this->itemToDeleteType = $type;
        $this->itemToDeleteId = $id;
        $this->itemToDeleteName = $name;
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        $this->showItemDeleteModal = false;

        if ($this->itemToDeleteType === 'Category') {
            $this->deleteCategory($this->itemToDeleteId);
        } elseif ($this->itemToDeleteType === 'Brand') {
            $this->deleteBrand($this->itemToDeleteId);
        } elseif ($this->itemToDeleteType === 'Base UOM' || $this->itemToDeleteType === 'UOM') {
            $this->deleteUom($this->itemToDeleteId);
        } elseif ($this->itemToDeleteType === 'Tax Rate') {
            $this->deleteTaxRate($this->itemToDeleteId);
        } elseif ($this->itemToDeleteType === 'Product') {
            $this->deleteProduct($this->itemToDeleteId);
        }

        $this->reset(['itemToDeleteType', 'itemToDeleteId', 'itemToDeleteName']);
    }

    protected function generateSkuCode(): string
    {
        $nextId = (Product::max('product_id') ?? 0) + 1;
        do {
            $code = 'SKU-' . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);
            $exists = Product::where('sku_code', $code)->exists();
            if ($exists) {
                $nextId++;
            }
        } while ($exists);

        return $code;
    }

    public function updatedCatId($value): void
    {
        $this->isCustomCategory = ($value === 'ADD_NEW');
        if ($this->isCustomCategory) {
            $this->custom_category_name = '';
        }
    }

    public function updatedBrdId($value): void
    {
        $this->isCustomBrand = ($value === 'ADD_NEW');
        if ($this->isCustomBrand) {
            $this->custom_brand_name = '';
        }
    }

    public function updatedBaseUomId($value): void
    {
        $this->isCustomUom = ($value === 'ADD_NEW');
        if ($this->isCustomUom) {
            $this->custom_uom_code = '';
            $this->custom_uom_name = '';
        }
    }

    public function updatedTaxRateId($value): void
    {
        $this->isCustomTax = ($value === 'ADD_NEW');
        if ($this->isCustomTax) {
            $this->custom_tax_name = '';
            $this->custom_tax_rate = '';
        }
    }

    protected function rules()
    {
        return [
            'sku_code' => 'required|string|max:50|unique:products,sku_code,' . ($this->product_id ?? 'NULL') . ',product_id',
            'barcode' => 'nullable|string|max:50',
            'product_name' => 'required|string|max:200',
            'alt_name' => 'nullable|string|max:200',
            'cat_id' => 'required',
            'brd_id' => 'nullable',
            'modal_group_id' => 'nullable',
            'modal_sub_group_id' => 'nullable',
            'modal_product_type_id' => 'nullable',
            'modal_agency_id' => 'nullable',
            'base_uom_id' => 'required',
            'default_uom_id' => 'nullable',
            'tax_rate_id' => 'nullable',
            'hs_code' => 'nullable|string|max:20',
            'pack_size' => 'nullable|string|max:50',
            'origin_country_code' => 'nullable|string|max:10',
            'unit_price' => 'nullable|numeric|min:0',
            'opening_stock' => 'nullable|numeric|min:0',
            'reorder_level' => 'required|integer|min:0',
            'is_duty_free_eligible' => 'boolean',
            'customs_duty_rate_percent' => 'nullable|numeric|min:0|max:1000',
            'packing_charge_per_carton' => 'required|numeric|min:0',
            'is_stock_item' => 'boolean',
            'has_expiry' => 'boolean',
            'is_permit_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function openCreateModal()
    {
        if (! auth()->user()?->hasPermission('Master Data', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to CREATE products.');
        }

        $this->resetValidation();

        $this->reset([
            'product_id', 'barcode', 'product_name', 'alt_name', 'cat_id', 'brd_id', 
            'modal_group_id', 'modal_sub_group_id', 'modal_product_type_id', 'modal_agency_id',
            'base_uom_id', 'default_uom_id', 'tax_rate_id', 'hs_code', 'pack_size', 
            'origin_country_code', 'unit_price', 'opening_stock', 'reorder_level', 
            'customs_duty_rate_percent', 'packing_charge_per_carton',
            'is_duty_free_eligible', 'is_stock_item', 'has_expiry', 'is_permit_required',
            'custom_category_name', 'isCustomCategory', 
            'custom_brand_name', 'isCustomBrand', 'custom_uom_code', 'custom_uom_name', 
            'isCustomUom', 'custom_tax_name', 'custom_tax_rate', 'isCustomTax'
        ]);
        
        $defaultTax = TaxVatRate::where('is_default', true)->where('is_active', true)->first();
        if ($defaultTax) {
            $this->tax_rate_id = (string) $defaultTax->tax_rate_id;
        }
        
        $this->sku_code = $this->generateSkuCode();
        $this->is_stock_item = true;
        $this->has_expiry = false;
        $this->is_active = true;
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function editProduct($id)
    {
        if (! auth()->user()?->hasPermission('Master Data', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT products.');
        }

        $this->resetValidation();

        $product = Product::findOrFail($id);
        $this->product_id = $product->product_id;
        $this->sku_code = $product->sku_code;
        $this->barcode = $product->barcode;
        $this->product_name = $product->product_name;
        $this->alt_name = $product->alt_name;
        $this->cat_id = $this->toIdString($product->category_id);
        $this->brd_id = $this->toIdString($product->brand_id);
        $this->modal_group_id = $this->toIdString($product->group_id);
        $this->modal_sub_group_id = $product->sub_group_id;
        $this->modal_product_type_id = $product->product_type_id;
        $this->modal_agency_id = $product->agency_id;
        $this->base_uom_id = $this->toIdString($product->base_uom_id);
        $this->default_uom_id = $this->toIdString($product->default_uom_id);
        $this->tax_rate_id = $this->toIdString($product->tax_rate_id);
        $this->hs_code = $product->hs_code;
        $this->pack_size = $product->pack_size;
        $this->origin_country_code = $product->origin_country_code;
        $retailTier = $product->pricingTiers->firstWhere('price_tier', 'RETAIL');
        $this->unit_price = $retailTier ? $retailTier->unit_price : '';
        $this->opening_stock = '';
        $this->reorder_level = $this->toWholeNumber($product->reorder_level);
        $this->is_duty_free_eligible = (bool) $product->is_duty_free_eligible;
        $this->customs_duty_rate_percent = number_format((float)($product->customs_duty_rate_percent ?? 0), 3, '.', '');
        $this->packing_charge_per_carton = number_format((float)($product->packing_charge_per_carton ?? 0), 3, '.', '');
        $this->is_stock_item = (bool) ($product->is_stock_item ?? true);
        $this->has_expiry = (bool) ($product->has_expiry ?? false);
        $this->is_permit_required = (bool) ($product->is_permit_required ?? false);
        $this->is_active = (bool) $product->is_active;

        $this->isCustomCategory = false;
        $this->isCustomBrand = false;
        $this->isCustomUom = false;
        $this->isCustomTax = false;

        $this->isEdit = true;
        $this->showModal = true;
    }

    public function saveProduct()
    {
        $requiredAction = $this->product_id ? 'EDIT' : 'CREATE';
        if (! auth()->user()?->hasPermission('Master Data', $requiredAction)) {
            abort(403, "Unauthorized action: You do not have permission to {$requiredAction} products.");
        }

        // Normalise numeric inputs before validation (decimal DB values / blank input)
        $this->reorder_level = $this->toWholeNumber($this->reorder_level);

        if (!$this->product_id && empty($this->sku_code)) {
            $this->sku_code = $this->generateSkuCode();
        }

        // Handle Custom Category
        $finalCatId = $this->cat_id;
        if ($this->cat_id === 'ADD_NEW' || $this->isCustomCategory) {
            $this->validate(['custom_category_name' => 'required|string|max:100']);
            $newCat = ProductCategory::create([
                'category_name' => trim($this->custom_category_name),
            ]);
            $finalCatId = $newCat->category_id;
        }

        // Handle Custom Brand
        $finalBrdId = $this->brd_id ?: null;
        if ($this->brd_id === 'ADD_NEW' || $this->isCustomBrand) {
            $this->validate(['custom_brand_name' => 'required|string|max:100']);
            $newBrd = Brand::create([
                'brand_name' => trim($this->custom_brand_name),
            ]);
            $finalBrdId = $newBrd->brand_id;
        }

        // Handle Custom UOM
        $finalUomId = $this->base_uom_id;
        if ($this->base_uom_id === 'ADD_NEW' || $this->isCustomUom) {
            $this->validate([
                'custom_uom_code' => 'required|string|max:20',
                'custom_uom_name' => 'required|string|max:50',
            ]);
            $newUom = Uom::create([
                'uom_code' => strtoupper(trim($this->custom_uom_code)),
                'uom_name' => trim($this->custom_uom_name),
            ]);
            $finalUomId = $newUom->uom_id;
        }

        // Handle Custom Tax Rate
        $finalTaxId = $this->tax_rate_id ?: null;
        if ($this->tax_rate_id === 'ADD_NEW' || $this->isCustomTax) {
            $this->validate([
                'custom_tax_name' => 'required|string|max:100',
                'custom_tax_rate' => 'required|numeric|min:0|max:100',
            ]);
            $newTax = TaxVatRate::create([
                'tax_name' => trim($this->custom_tax_name),
                'tax_type' => 'VAT',
                'rate_percent' => $this->custom_tax_rate,
                'effective_from' => now(),
                'is_active' => true,
            ]);
            $finalTaxId = $newTax->tax_rate_id;
        }

        $this->cat_id = $finalCatId;
        $this->brd_id = $finalBrdId;
        $this->base_uom_id = $finalUomId;
        $this->tax_rate_id = $finalTaxId;

        $this->validate();

        $wasEdit = (bool) $this->product_id;
        $hasOpeningStock = ! $wasEdit
            && $this->opening_stock !== null
            && $this->opening_stock !== ''
            && (float) $this->opening_stock > 0;

        $openingWarehouse = null;
        if ($hasOpeningStock) {
            $openingWarehouse = app(PosCheckoutService::class)->resolveSaleWarehouse()
                ?? Warehouse::where('is_active', true)->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')->orderBy('warehouse_id')->first()
                ?? Warehouse::where('is_active', true)->orderBy('warehouse_id')->first();

            if (! $openingWarehouse) {
                $this->addError('opening_stock', 'No active warehouse is configured to receive opening stock.');
                return;
            }
        }

        DB::transaction(function () use ($finalCatId, $finalBrdId, $finalUomId, $finalTaxId, $hasOpeningStock, $openingWarehouse) {
            $prodObj = Product::updateOrCreate(
                ['product_id' => $this->product_id],
                [
                    'sku_code' => $this->sku_code,
                    'barcode' => $this->barcode,
                    'product_name' => $this->product_name,
                    'alt_name' => $this->alt_name ?: null,
                    'category_id' => $finalCatId,
                    'brand_id' => $finalBrdId,
                    'group_id' => $this->modal_group_id ?: null,
                    'sub_group_id' => $this->modal_sub_group_id ?: null,
                    'product_type_id' => $this->modal_product_type_id ?: null,
                    'agency_id' => $this->modal_agency_id ?: null,
                    'base_uom_id' => $finalUomId,
                    'default_uom_id' => $this->default_uom_id ?: null,
                    'tax_rate_id' => $finalTaxId,
                    'hs_code' => $this->hs_code,
                    'pack_size' => $this->pack_size,
                    'origin_country_code' => $this->origin_country_code ?: null,
                    'reorder_level' => $this->reorder_level,
                    'is_duty_free_eligible' => (bool)$this->is_duty_free_eligible,
                    'customs_duty_rate_percent' => is_numeric($this->customs_duty_rate_percent) ? (float)$this->customs_duty_rate_percent : 0,
                    'packing_charge_per_carton' => is_numeric($this->packing_charge_per_carton) ? (float)$this->packing_charge_per_carton : 0,
                    'is_stock_item' => (bool)$this->is_stock_item,
                    'has_expiry' => (bool)$this->has_expiry,
                    'is_permit_required' => (bool)$this->is_permit_required,
                    'is_active' => (bool)$this->is_active,
                ]
            );

            if ($this->unit_price !== null && $this->unit_price !== '') {
                ProductPricingTier::updateOrCreate(
                    ['product_id' => $prodObj->product_id, 'price_tier' => 'RETAIL'],
                    [
                        'min_quantity' => 1,
                        'unit_price' => (float)$this->unit_price,
                        'effective_from' => now()->toDateString(),
                    ]
                );
            }

            if ($hasOpeningStock && $openingWarehouse) {
                $dutyStatus = ($openingWarehouse->warehouse_type === 'DUTY_FREE_BONDED') ? 'DUTY_FREE_BONDED' : 'DUTY_PAID';
                $batch = StockBatch::create([
                    'batch_number' => 'OPEN-' . $prodObj->sku_code,
                    'product_id' => $prodObj->product_id,
                    'duty_status' => $dutyStatus,
                ]);

                app(StockLedgerService::class)->recordIntake(
                    warehouseId: (int) $openingWarehouse->warehouse_id,
                    productId: (int) $prodObj->product_id,
                    batchId: (int) $batch->batch_id,
                    quantity: (float) $this->opening_stock,
                    meta: [
                        'branch_id' => $openingWarehouse->branch_id ?? 1,
                        'movement_type' => 'OPENING_BALANCE',
                        'reference_type' => 'opening_balance',
                        'reference_id' => (int) $prodObj->product_id,
                        'reference_no' => 'OPEN-' . $prodObj->sku_code,
                        'notes' => 'Opening stock entered on product creation',
                    ]
                );
            }
        });

        session()->flash('message', $this->isEdit ? 'Product updated successfully.' : 'Product created successfully.');
        $this->dispatch('notify', type: 'success', title: 'Product Saved', message: 'Product ' . ($this->isEdit ? 'updated' : 'created') . ' successfully.');
        $this->showModal = false;
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'category_id', 'brand_id', 'group_id', 'product_type_id', 'statusFilter', 'missingPackingChargeFilter']);
        $this->resetPage();
    }

    public function deleteCategory($id): void
    {
        $cat = ProductCategory::find($id);
        if ($cat) {
            if (ProductCategory::where('parent_category_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Category', message: "Cannot delete category '{$cat->category_name}' because it has sub-categories linked to it.");
                return;
            }
            if (Product::where('category_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Category', message: "Cannot delete category '{$cat->category_name}' because it is linked to existing products.");
                return;
            }
            try {
                $cat->delete();
                if ($this->cat_id == $id) {
                    $this->cat_id = '';
                }
                $this->dispatch('notify', type: 'warning', title: 'Category Removed', message: "Category '{$cat->category_name}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Category', message: "Cannot delete category '{$cat->category_name}' because it is referenced by existing products or transaction records.");
            }
        }
    }

    public function deleteBrand($id): void
    {
        $brand = Brand::find($id);
        if ($brand) {
            if (Product::where('brand_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Brand', message: "Cannot delete brand '{$brand->brand_name}' because it is linked to existing products.");
                return;
            }
            try {
                $brand->delete();
                if ($this->brd_id == $id) {
                    $this->brd_id = '';
                }
                $this->dispatch('notify', type: 'warning', title: 'Brand Removed', message: "Brand '{$brand->brand_name}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Brand', message: "Cannot delete brand '{$brand->brand_name}' because it is referenced by existing products or transaction records.");
            }
        }
    }

    public function deleteUom($id): void
    {
        $uom = Uom::find($id);
        if ($uom) {
            if (Product::where('base_uom_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete UOM', message: "Cannot delete UOM '{$uom->uom_code}' because it is linked to existing products.");
                return;
            }
            try {
                $uom->delete();
                if ($this->base_uom_id == $id) {
                    $this->base_uom_id = '';
                }
                $this->dispatch('notify', type: 'warning', title: 'UOM Removed', message: "UOM '{$uom->uom_code}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete UOM', message: "Cannot delete UOM '{$uom->uom_code}' because it is referenced by existing products or transaction records.");
            }
        }
    }

    public function deleteTaxRate($id): void
    {
        $tax = TaxVatRate::find($id);
        if ($tax) {
            if (Product::where('tax_rate_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Tax Rate', message: "Cannot delete tax rate '{$tax->tax_name}' because it is linked to existing products.");
                return;
            }
            try {
                $tax->delete();
                if ($this->tax_rate_id == $id) {
                    $this->tax_rate_id = '';
                }
                $this->dispatch('notify', type: 'warning', title: 'Tax Rate Removed', message: "Tax rate '{$tax->tax_name}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Tax Rate', message: "Cannot delete tax rate '{$tax->tax_name}' because it is referenced by existing products or transaction records.");
            }
        }
    }

    public function deleteProduct($id): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE products.');
        }

        $product = Product::find($id);
        if ($product) {
            try {
                $name = $product->product_name;
                $product->delete();
                $this->dispatch('notify', type: 'warning', title: 'Product Deleted', message: "Product '{$name}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Product', message: "Cannot delete product '{$product->product_name}' because it is referenced in inventory, sales, or purchase transactions.");
            }
        }
    }

    public function render()
    {
        $query = Product::with(['category', 'brand', 'group', 'subGroup', 'productType', 'agency', 'baseUom', 'defaultUom', 'taxRate', 'pricingTiers']);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('product_name', 'like', '%' . $this->search . '%')
                  ->orWhere('sku_code', 'like', '%' . $this->search . '%')
                  ->orWhere('alt_name', 'like', '%' . $this->search . '%')
                  ->orWhere('barcode', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->category_id) {
            $query->where('category_id', $this->category_id);
        }

        if ($this->brand_id) {
            $query->where('brand_id', $this->brand_id);
        }

        if ($this->group_id) {
            $query->where('group_id', $this->group_id);
        }

        if ($this->product_type_id) {
            $query->where('product_type_id', $this->product_type_id);
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($this->missingPackingChargeFilter) {
            $query->where('packing_charge_per_carton', '<=', 0);
        }

        $products = $query->paginate(15);
        $productIds = $products->pluck('product_id')->toArray();
        $availabilityService = app(\App\Services\StockAvailabilityService::class);
        $sellableTotals = $availabilityService->sellableTotals($productIds);
        $bondedTotals = $availabilityService->bondedTotals($productIds);

        $defaultPosWarehouse = app(\App\Services\PosCheckoutService::class)->resolveSaleWarehouse();
        $posTotals = $defaultPosWarehouse 
            ? $availabilityService->sellableTotals($productIds, null, $defaultPosWarehouse->warehouse_id)
            : [];

        $locationBreakdowns = [];
        foreach ($productIds as $pid) {
            $locationBreakdowns[$pid] = $availabilityService->locationsForProduct($pid);
        }

        return view('livewire.master-data.product-management', [
            'products' => $products,
            'sellableTotals' => $sellableTotals,
            'bondedTotals' => $bondedTotals,
            'posTotals' => $posTotals,
            'defaultPosWarehouse' => $defaultPosWarehouse,
            'locationBreakdowns' => $locationBreakdowns,
            'categories' => ProductCategory::all(),
            'brands' => Brand::all(),
            'groups' => ProductGroup::where('is_active', true)->orderBy('group_name')->get(),
            'subGroups' => ProductSubGroup::where('is_active', true)->orderBy('sub_group_name')->get(),
            'productTypes' => ProductType::where('is_active', true)->orderBy('type_name')->get(),
            'agencies' => Agency::where('is_active', true)->orderBy('agency_name')->get(),
            'uoms' => Uom::where('is_active', true)->orderBy('uom_name')->get(),
            'taxes' => TaxVatRate::where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('effective_to')
                      ->orWhere('effective_to', '>=', now()->toDateString());
                })
                ->orderBy('rate_percent')
                ->get(),
        ])->layout('layouts.app');
    }
}