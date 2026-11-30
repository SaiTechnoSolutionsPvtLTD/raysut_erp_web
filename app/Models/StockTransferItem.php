<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockTransferItem extends Model
{
    use HasFactory, Auditable;

    protected $table = 'stock_transfer_items';
    protected $primaryKey = 'transfer_item_id';
    public $timestamps = false;

    protected $fillable = [
        'transfer_id',
        'batch_id',
        'quantity',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'entered_quantity' => 'decimal:2',
        'conversion_factor' => 'decimal:6',
    ];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'transfer_id', 'transfer_id');
    }

    public function batch()
    {
        return $this->belongsTo(StockBatch::class, 'batch_id', 'batch_id');
    }

    public function enteredUom()
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }
}
