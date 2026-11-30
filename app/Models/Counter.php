<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Counter extends Model
{
    use Auditable;

    protected $table = 'counters';
    protected $primaryKey = 'counter_id';
    public $timestamps = false;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'counter_code',
        'counter_name',
        'terminal_id',
        'assigned_user_id',
        'sales_channel',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'assigned_user_id' => 'integer',
        'warehouse_id' => 'integer',
    ];

    public function scopeRetail(Builder $query): Builder
    {
        return $query->where('sales_channel', 'RETAIL');
    }

    public function scopeGrocery(Builder $query): Builder
    {
        return $query->where('sales_channel', 'GROCERY');
    }

    public function scopeWholesale(Builder $query): Builder
    {
        return $query->where('sales_channel', 'WHOLESALE');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'warehouse_id');
    }

    public function assignedCashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id', 'user_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id', 'user_id');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class, 'counter_id', 'counter_id');
    }

    public function currentShift(): HasOne
    {
        return $this->hasOne(CashierShift::class, 'counter_id', 'counter_id')->where('status', 'OPEN');
    }
}
