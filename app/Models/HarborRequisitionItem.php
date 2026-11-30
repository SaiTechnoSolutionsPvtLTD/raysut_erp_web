<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HarborRequisitionItem extends Model
{
    use HasFactory, Auditable;

    protected $table = 'harbor_requisition_items';
    protected $primaryKey = 'item_id';

    protected $fillable = [
        'requisition_id',
        'product_id',
        'quantity',
        'unit_price',
        'vat_rate',
        'line_total',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:3',
        'vat_rate' => 'decimal:2',
        'line_total' => 'decimal:3',
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
    ];

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(HarborRequisition::class, 'requisition_id', 'requisition_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function enteredUom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }
}
