<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExchangeRate extends Model
{
    use HasFactory, Auditable;

    protected $table = 'exchange_rates';
    protected $primaryKey = 'exchange_rate_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'currency_code',
        'rate_to_base',
        'rate_date',
        'source',
        'is_active',
    ];

    protected $casts = [
        'rate_to_base' => 'decimal:6',
        'rate_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForCurrency(Builder $query, string $currencyCode): Builder
    {
        return $query->where('currency_code', strtoupper(trim($currencyCode)));
    }

    public function scopeOnOrBefore(Builder $query, string|\DateTimeInterface $date): Builder
    {
        $dateStr = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;
        return $query->whereDate('rate_date', '<=', $dateStr);
    }
}
