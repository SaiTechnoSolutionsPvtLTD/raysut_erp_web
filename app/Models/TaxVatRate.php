<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxVatRate extends Model
{
    use HasFactory, Auditable;

    protected $table = 'tax_vat_rates';
    protected $primaryKey = 'tax_rate_id';
    public $timestamps = false;

    protected $fillable = [
        'tax_name',
        'tax_code',
        'tax_type',
        'rate_percent',
        'description',
        'effective_from',
        'effective_to',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'rate_percent' => 'decimal:3',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'tax_rate_id', 'tax_rate_id');
    }
}
