<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory, Auditable;

    protected $table = 'products';
    protected $primaryKey = 'product_id';
    public $timestamps = false;

    protected $fillable = [
        'sku_code',
        'barcode',
        'product_name',
        'alt_name',
        'category_id',
        'brand_id',
        'group_id',
        'sub_group_id',
        'product_type_id',
        'agency_id',
        'base_uom_id',
        'default_uom_id',
        'tax_rate_id',
        'hs_code',
        'pack_size',
        'origin_country_code',
        'reorder_level',
        'is_duty_free_eligible',
        'is_permit_required',
        'customs_duty_rate_percent',
        'packing_charge_per_carton',
        'is_stock_item',
        'has_expiry',
        'image_path',
        'is_active',
        'legacy_meta',
    ];

    protected $casts = [
        'is_duty_free_eligible' => 'boolean',
        'customs_duty_rate_percent' => 'decimal:3',
        'packing_charge_per_carton' => 'decimal:3',
        'is_permit_required' => 'boolean',
        'is_stock_item' => 'boolean',
        'has_expiry' => 'boolean',
        'is_active' => 'boolean',
        'reorder_level' => 'decimal:2',
        'legacy_meta' => 'array',
    ];

    public function requiresPermit(?string $categoryName = null): bool
    {
        if ($this->is_permit_required) {
            return true;
        }

        $catName = strtolower($categoryName ?? ($this->category?->category_name ?? ''));
        return in_array($catName, [
            'spirits',
            'wine',
            'beer',
            'liqueurs',
            'scotch whisky',
            'vodka',
            'cognac & brandy',
            'liquor',
            'alcohol',
        ]);
    }

    public function isGrocerySellable(): bool
    {
        if ($this->requiresPermit()) {
            return false;
        }

        return (bool) ($this->category?->isGroceryAllowed() ?? false);
    }

    public function isEcommerceSellable(): bool
    {
        if ($this->requiresPermit()) {
            return false;
        }

        return (bool) ($this->category?->isEcommerceAllowed() ?? false);
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id', 'category_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand_id', 'brand_id');
    }

    public function group()
    {
        return $this->belongsTo(ProductGroup::class, 'group_id', 'group_id');
    }

    public function subGroup()
    {
        return $this->belongsTo(ProductSubGroup::class, 'sub_group_id', 'sub_group_id');
    }

    public function productType()
    {
        return $this->belongsTo(ProductType::class, 'product_type_id', 'product_type_id');
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class, 'agency_id', 'agency_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'base_uom_id', 'uom_id');
    }

    public function baseUom()
    {
        return $this->belongsTo(Uom::class, 'base_uom_id', 'uom_id');
    }

    public function defaultUom()
    {
        return $this->belongsTo(Uom::class, 'default_uom_id', 'uom_id');
    }

    public function taxRate()
    {
        return $this->belongsTo(TaxVatRate::class, 'tax_rate_id', 'tax_rate_id');
    }

    public function pricingTiers()
    {
        return $this->hasMany(ProductPricingTier::class, 'product_id', 'product_id');
    }

    public function uomConversions()
    {
        return $this->hasMany(UomConversion::class, 'product_id', 'product_id');
    }

    public function supplierProducts()
    {
        return $this->hasMany(SupplierProduct::class, 'product_id', 'product_id');
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'supplier_products', 'product_id', 'supplier_id')
                    ->withPivot('supplier_sku', 'last_purchase_cost');
    }

    public function customerPrices()
    {
        return $this->hasMany(CustomerPrice::class, 'product_id', 'product_id');
    }

    public function supplierPrices()
    {
        return $this->hasMany(SupplierPrice::class, 'product_id', 'product_id');
    }

    public function stocks()
    {
        return $this->hasMany(WarehouseStock::class, 'product_id', 'product_id');
    }

    public function batches()
    {
        return $this->hasMany(StockBatch::class, 'product_id', 'product_id');
    }
}
