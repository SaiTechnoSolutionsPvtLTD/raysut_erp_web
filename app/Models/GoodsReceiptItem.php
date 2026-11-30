<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    use HasFactory, Auditable;

    protected $table = 'goods_receipt_items';
    protected $primaryKey = 'grn_item_id';
    public $timestamps = false;

    protected $fillable = [
        'grn_id',
        'po_item_id',
        'product_id',
        'batch_id',
        'warehouse_id',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
        'quantity_received',
        'quantity_ordered',
    ];

    protected $casts = [
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
        'quantity_received' => 'decimal:2',
        'quantity_ordered' => 'decimal:2',
    ];

    public function grn(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNote::class, 'grn_id', 'grn_id');
    }

    public function poItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id', 'po_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'batch_id', 'batch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'warehouse_id');
    }

    public function enteredUom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }
}
