<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory;

    protected $table = 'warehouses';
    protected $primaryKey = 'warehouse_id';
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'branch_id',
        'warehouse_code',
        'warehouse_name',
        'warehouse_type',
        'sales_channel',
        'customs_bond_ref',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeRetail(Builder $query): Builder
    {
        return $query->whereIn('sales_channel', ['RETAIL', 'ALL']);
    }

    public function scopeGrocery(Builder $query): Builder
    {
        return $query->whereIn('sales_channel', ['GROCERY', 'ALL']);
    }

    public function scopeWholesale(Builder $query): Builder
    {
        return $query->whereIn('sales_channel', ['WHOLESALE', 'ALL']);
    }

    public function isChannelAllowed(string $channel): bool
    {
        return $this->sales_channel === 'ALL' || $this->sales_channel === $channel;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class, 'warehouse_id', 'warehouse_id');
    }
}
