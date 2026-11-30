<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vessel extends Model
{
    use HasFactory, Auditable;

    protected $table = 'vessels';
    protected $primaryKey = 'vessel_id';

    protected $fillable = [
        'vessel_name',
        'imo_number',
        'call_sign',
        'flag_country',
        'vessel_type',
        'agent_customer_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public const DEFAULT_TYPES = [
        'CARGO',
        'TANKER',
        'CRUISE',
        'FISHING',
        'NAVAL',
        'CONTAINER',
        'BULK',
        'TUG',
        'SUPPLY',
        'OTHER',
    ];

    public static function getDynamicTypes(): array
    {
        $existing = static::select('vessel_type')
            ->distinct()
            ->whereNotNull('vessel_type')
            ->where('vessel_type', '!=', '')
            ->pluck('vessel_type')
            ->toArray();

        $merged = array_unique(array_merge(static::DEFAULT_TYPES, $existing));
        sort($merged);

        return $merged;
    }

    public function agentCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'agent_customer_id', 'customer_id');
    }

    public function requisitions(): HasMany
    {
        return $this->hasMany(HarborRequisition::class, 'vessel_id', 'vessel_id');
    }
}
