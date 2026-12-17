<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    use HasFactory, Auditable;

    protected $table = 'bank_accounts';

    protected $primaryKey = 'bank_account_id';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'bank_name',
        'branch_name',
        'account_no',
        'iban',
        'currency_code',
        'gl_account_id',
        'cheque_template_id',
        'is_active',
        'cheque_width_mm',
        'cheque_height_mm',
        'cheque_layout',
    ];

    protected $casts = [
        'gl_account_id' => 'integer',
        'cheque_template_id' => 'integer',
        'is_active' => 'boolean',
        'cheque_width_mm' => 'decimal:2',
        'cheque_height_mm' => 'decimal:2',
        'cheque_layout' => 'array',
    ];

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id', 'account_id');
    }

    public function chequeTemplate(): BelongsTo
    {
        return $this->belongsTo(ChequeTemplate::class, 'cheque_template_id', 'template_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'account_id', 'gl_account_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
