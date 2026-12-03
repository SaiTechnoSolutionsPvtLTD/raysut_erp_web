<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    use HasFactory, Auditable;

    protected $table = 'supplier_payments';

    protected $primaryKey = 'payment_id';

    public const METHODS = [
        'CASH',
        'BANK_TRANSFER',
        'CHEQUE',
    ];

    public const STATUSES = [
        'POSTED',
        'VOID',
    ];

    protected $fillable = [
        'payment_no',
        'bill_id',
        'supplier_id',
        'branch_id',
        'payment_date',
        'method',
        'currency_code',
        'foreign_amount',
        'exchange_rate',
        'base_amount',
        'settled_base_amount',
        'fx_gain_loss',
        'reference',
        'notes',
        'status',
        'void_reason',
        'paid_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'foreign_amount' => 'float',
        'exchange_rate' => 'float',
        'base_amount' => 'float',
        'settled_base_amount' => 'float',
        'fx_gain_loss' => 'float',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'bill_id', 'bill_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'supplier_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by', 'user_id');
    }

    public function isVoidable(): bool
    {
        return $this->status === 'POSTED';
    }
}
