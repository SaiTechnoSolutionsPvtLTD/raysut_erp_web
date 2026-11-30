<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItemLocation extends Model
{
    use HasFactory, Auditable;

    protected $table = 'purchase_order_item_locations';
    protected $primaryKey = 'po_item_location_id';

    protected $fillable = [
        'po_item_id',
        'warehouse_id',
        'entered_quantity',
        'entered_uom_id',
        'conversion_factor',
        'quantity_base',
    ];

    protected $casts = [
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
        'quantity_base' => 'decimal:2',
    ];

    public function poItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id', 'po_item_id');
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
