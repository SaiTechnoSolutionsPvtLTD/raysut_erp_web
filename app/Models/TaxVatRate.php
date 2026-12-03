<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'output_account_id',
        'input_account_id',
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
        'output_account_id' => 'integer',
        'input_account_id' => 'integer',
    ];

    public function outputAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'output_account_id', 'account_id');
    }

    public function inputAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'input_account_id', 'account_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'tax_rate_id', 'tax_rate_id');
    }
}
