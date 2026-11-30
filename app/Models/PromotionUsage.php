<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionUsage extends Model
{
    use HasFactory, Auditable;

    protected $table = 'promotion_usages';
    protected $primaryKey = 'promotion_usage_id';

    protected $fillable = [
        'promotion_id',
        'source_type',
        'source_id',
        'discount_amount',
        'free_quantity',
        'used_at',
        'voided_at',
    ];

    protected $casts = [
        'discount_amount' => 'decimal:3',
        'free_quantity' => 'decimal:2',
        'used_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id', 'promotion_id');
    }

    public function retailSale(): BelongsTo
    {
        return $this->belongsTo(RetailSale::class, 'source_id', 'id');
    }
}
