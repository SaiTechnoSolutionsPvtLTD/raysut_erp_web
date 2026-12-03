<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalYear extends Model
{
    use HasFactory, Auditable;

    protected $table = 'fiscal_years';
    protected $primaryKey = 'fiscal_year_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'year_name',
        'start_date',
        'end_date',
        'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function periods(): HasMany
    {
        return $this->hasMany(FiscalPeriod::class, 'fiscal_year_id', 'fiscal_year_id')->orderBy('start_date');
    }

    public function isOpen(): bool
    {
        return strtoupper((string) $this->status) === 'OPEN';
    }
}
