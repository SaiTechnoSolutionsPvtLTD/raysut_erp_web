<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcommerceApiKey extends Model
{
    use HasFactory, Auditable;

    protected $table = 'ecommerce_api_keys';
    protected $primaryKey = 'api_key_id';

    protected $fillable = [
        'key_name',
        'key_prefix',
        'key_hash',
        'is_active',
        'last_used_at',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(OnlineOrder::class, 'api_key_id', 'api_key_id');
    }
}
