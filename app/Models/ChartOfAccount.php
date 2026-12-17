<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    use HasFactory, Auditable;

    protected $table = 'chart_of_accounts';
    protected $primaryKey = 'account_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'account_code',
        'account_name',
        'account_type_id',
        'account_group_id',
        'parent_account_id',
        'is_group',
        'cost_nature',
        'is_active',
        'is_system',
    ];

    protected $casts = [
        'is_group' => 'boolean',
        'is_active' => 'boolean',
        'is_system' => 'boolean',
    ];

    public function accountType(): BelongsTo
    {
        return $this->belongsTo(AccountType::class, 'account_type_id', 'account_type_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class, 'account_group_id', 'account_group_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'parent_account_id', 'account_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class, 'parent_account_id', 'account_id')->orderBy('account_code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePosting(Builder $query): Builder
    {
        return $query->where('is_group', false);
    }

    public function scopeHeader(Builder $query): Builder
    {
        return $query->where('is_group', true);
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }
}
