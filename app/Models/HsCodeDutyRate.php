<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HsCodeDutyRate extends Model
{
    protected $table = 'hs_code_duty_rates';
    protected $primaryKey = 'hs_rate_id';

    protected $fillable = [
        'hs_code',
        'duty_rate_percent',
        'description',
    ];

    protected $casts = [
        'duty_rate_percent' => 'decimal:3',
    ];
}
