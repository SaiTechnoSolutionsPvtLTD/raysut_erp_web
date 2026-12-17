<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChequeTemplate extends Model
{
    use Auditable;

    public const AMOUNT_MODES = ['SINGLE', 'SPLIT'];
    public const PRINT_MODES = ['LEAF', 'FULL'];

    protected $table = 'cheque_templates';

    protected $primaryKey = 'template_id';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'template_name',
        'bank_name',
        'branch_name',
        'image_path',
        'image_width_px',
        'image_height_px',
        'width_mm',
        'height_mm',
        'amount_mode',
        'date_format',
        'fields',
        'nudge_x_mm',
        'nudge_y_mm',
        'default_print_mode',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'image_width_px' => 'integer',
        'image_height_px' => 'integer',
        'width_mm' => 'decimal:2',
        'height_mm' => 'decimal:2',
        'fields' => 'array',
        'nudge_x_mm' => 'decimal:2',
        'nudge_y_mm' => 'decimal:2',
        'is_active' => 'boolean',
        'created_by' => 'integer',
    ];

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class, 'cheque_template_id', 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isUsed(): bool
    {
        return $this->bankAccounts()->exists();
    }
}
