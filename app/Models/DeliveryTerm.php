<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeliveryTerm extends Model
{
    use HasFactory, Auditable;

    protected $table = 'delivery_terms';
    protected $primaryKey = 'delivery_term_id';

    protected $fillable = [
        'term_code',
        'term_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
