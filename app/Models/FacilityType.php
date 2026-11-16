<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FacilityType extends Model
{
    use Auditable;

    protected $table = 'facility_types';
    protected $primaryKey = 'facility_type_id';
    public $timestamps = false;

    public string $moduleName = 'Branch & Shift Operations';

    protected $fillable = [
        'type_code',
        'type_name',
        'applies_to',
        'is_system',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_system'  => 'boolean',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Mutator to auto-uppercase and replace spaces with underscores.
     */
    public function setTypeCodeAttribute(mixed $value): void
    {
        $clean = strtoupper(trim((string) $value));
        $this->attributes['type_code'] = str_replace(' ', '_', $clean);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'branch_type', 'type_code');
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'warehouse_type', 'type_code');
    }

    public function getBranchesCountAttribute(): int
    {
        return Branch::where('branch_type', $this->type_code)->count();
    }

    public function getWarehousesCountAttribute(): int
    {
        return Warehouse::where('warehouse_type', $this->type_code)->count();
    }

    public function isInUse(): bool
    {
        return Branch::where('branch_type', $this->type_code)->exists()
            || Warehouse::where('warehouse_type', $this->type_code)->exists();
    }
}

