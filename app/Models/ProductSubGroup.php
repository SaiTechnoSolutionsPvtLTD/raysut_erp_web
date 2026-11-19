<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductSubGroup extends Model
{
    use HasFactory, Auditable;

    protected $table = 'product_sub_groups';
    protected $primaryKey = 'sub_group_id';

    protected $fillable = [
        'sub_group_code',
        'sub_group_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'sub_group_id', 'sub_group_id');
    }
}
