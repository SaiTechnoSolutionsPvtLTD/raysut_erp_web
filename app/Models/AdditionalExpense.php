<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdditionalExpense extends Model
{
    use HasFactory, Auditable;

    protected $table = 'additional_expenses';
    protected $primaryKey = 'expense_id';

    protected $fillable = [
        'expense_code',
        'description',
        'is_percentage',
        'is_reversal',
        'is_gross',
        'total_before',
        'total_after',
        'gl_code',
        'is_distributed',
        'is_sales',
        'percent_value',
        'is_active',
    ];

    protected $casts = [
        'is_percentage' => 'boolean',
        'is_reversal' => 'boolean',
        'is_gross' => 'boolean',
        'total_before' => 'boolean',
        'total_after' => 'boolean',
        'is_distributed' => 'boolean',
        'is_sales' => 'boolean',
        'is_active' => 'boolean',
        'percent_value' => 'decimal:3',
    ];
}
