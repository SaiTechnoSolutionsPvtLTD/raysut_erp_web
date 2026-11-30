<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    use HasFactory, Auditable;

    protected $table = 'purchase_order_items';
    protected $primaryKey = 'po_item_id';
    public $timestamps = false;

    protected $fillable = [
        'po_id',
        'product_id',
        'warehouse_id',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
        'quantity_ordered',
        'quantity_received',
        'unit_cost',
        'entered_unit_price',
        'entered_price_uom_id',
    ];

    protected $casts = [
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
        'quantity_ordered' => 'decimal:2',
        'quantity_received' => 'decimal:2',
        'unit_cost' => 'decimal:6',
        'entered_unit_price' => 'decimal:3',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'warehouse_id');
    }

    public function enteredUom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }

    public function enteredPriceUom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'entered_price_uom_id', 'uom_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(PurchaseOrderItemLocation::class, 'po_item_id', 'po_item_id');
    }

    public function grnItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class, 'po_item_id', 'po_item_id');
    }
}
