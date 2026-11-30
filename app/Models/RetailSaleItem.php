<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetailSaleItem extends Model
{
    use HasFactory;

    protected $table = 'retail_sale_items';

    protected $fillable = [
        'retail_sale_id',
        'product_id',
        'batch_id',
        'uom_id',
        'quantity',
        'unit_price',
        'discount_amount',
        'vat_rate',
        'vat_amount',
        'line_total',
        'is_free',
        'promotion_id',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:3',
        'discount_amount' => 'decimal:3',
        'vat_rate' => 'decimal:3',
        'vat_amount' => 'decimal:3',
        'line_total' => 'decimal:3',
        'is_free' => 'boolean',
        'promotion_id' => 'integer',
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
    ];

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id', 'promotion_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(RetailSale::class, 'retail_sale_id', 'id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'batch_id', 'batch_id');
    }

    public function enteredUom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'uom_id', 'uom_id');
    }
}
