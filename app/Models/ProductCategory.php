<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use HasFactory, Auditable;

    protected $table = 'product_categories';
    protected $primaryKey = 'category_id';
    public $timestamps = false;

    protected $fillable = [
        'category_code',
        'parent_category_id',
        'category_name',
        'inv_gl_code',
        'cons_gl_code',
        'cost_gl_code',
        'sales_gl_code',
        'tax_code',
        'service_charge_pos_rate',
        'service_charge_ontrade_rate',
        'stamp_charge_item_code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'service_charge_pos_rate' => 'decimal:4',
        'service_charge_ontrade_rate' => 'decimal:4',
    ];

    public function parent()
    {
        return $this->belongsTo(ProductCategory::class, 'parent_category_id', 'category_id');
    }

    public function children()
    {
        return $this->hasMany(ProductCategory::class, 'parent_category_id', 'category_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'category_id', 'category_id');
    }
}
