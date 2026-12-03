<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxAccountMapping extends Model
{
    use HasFactory, Auditable;

    protected $table = 'tax_account_mappings';
    protected $primaryKey = 'tax_account_mapping_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'tax_rate_id',
        'output_account_id',
        'input_account_id',
    ];

    protected $casts = [
        'tax_rate_id' => 'integer',
        'output_account_id' => 'integer',
        'input_account_id' => 'integer',
    ];

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxVatRate::class, 'tax_rate_id', 'tax_rate_id');
    }

    public function outputAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'output_account_id', 'account_id');
    }

    public function inputAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'input_account_id', 'account_id');
    }
}
