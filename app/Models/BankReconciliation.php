<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    use HasFactory, Auditable;

    protected $table = 'bank_reconciliations';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    public const STATUSES = ['DRAFT', 'FINAL'];

    protected $fillable = [
        'bank_account_id',
        'statement_date',
        'statement_balance',
        'book_balance',
        'cleared_balance',
        'difference',
        'status',
        'notes',
        'created_by',
        'finalised_by',
        'finalised_at',
    ];

    protected $casts = [
        'bank_account_id' => 'integer',
        'statement_date' => 'date',
        'statement_balance' => 'decimal:3',
        'book_balance' => 'decimal:3',
        'cleared_balance' => 'decimal:3',
        'difference' => 'decimal:3',
        'created_by' => 'integer',
        'finalised_by' => 'integer',
        'finalised_at' => 'datetime',
    ];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id', 'bank_account_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BankReconciliationItem::class, 'reconciliation_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function finaliser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalised_by', 'user_id');
    }

    public function isFinal(): bool
    {
        return $this->status === 'FINAL';
    }
}
