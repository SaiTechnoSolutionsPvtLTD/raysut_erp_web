<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShippingMode extends Model
{
    use HasFactory, Auditable;

    protected $table = 'shipping_modes';
    protected $primaryKey = 'shipping_mode_id';

    protected $fillable = [
        'mode_code',
        'mode_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
