<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountType extends Model
{
    use HasFactory, Auditable;

    protected $table = 'account_types';
    protected $primaryKey = 'account_type_id';
    public $timestamps = false;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'type_code',
        'type_name',
        'normal_balance',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function groups(): HasMany
    {
        return $this->hasMany(AccountGroup::class, 'account_type_id', 'account_type_id')->orderBy('sort_order');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class, 'account_type_id', 'account_type_id')->orderBy('account_code');
    }

    public function isDebitNormal(): bool
    {
        return strtoupper((string) $this->normal_balance) === 'DEBIT';
    }

    public function isCreditNormal(): bool
    {
        return strtoupper((string) $this->normal_balance) === 'CREDIT';
    }
}
