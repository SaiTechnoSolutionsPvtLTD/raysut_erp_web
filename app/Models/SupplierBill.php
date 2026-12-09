<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    use HasFactory, Auditable;

    protected $table = 'supplier_bills';

    protected $primaryKey = 'bill_id';

    public const STATUSES = [
        'DRAFT',
        'OPEN',
        'PARTIALLY_PAID',
        'PAID',
        'VOID',
    ];

    protected $fillable = [
        'bill_no',
        'supplier_bill_ref',
        'supplier_id',
        'po_id',
        'grn_id',
        'branch_id',
        'bill_date',
        'due_date',
        'currency_code',
        'exchange_rate',
        'foreign_amount',
        'base_amount',
        'paid_amount',
        'debited_amount',
        'paid_foreign_amount',
        'status',
        'void_reason',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'bill_date' => 'date',
        'due_date' => 'date',
        'exchange_rate' => 'float',
        'foreign_amount' => 'float',
        'base_amount' => 'float',
        'paid_amount' => 'float',
        'debited_amount' => 'float',
        'paid_foreign_amount' => 'float',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'supplier_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function goodsReceiptNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNote::class, 'grn_id', 'grn_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class, 'bill_id', 'bill_id')
            ->orderByDesc('payment_date')
            ->orderByDesc('payment_id');
    }

    public function debitNotes(): HasMany
    {
        return $this->hasMany(SupplierDebitNote::class, 'bill_id', 'bill_id')
            ->orderByDesc('note_date')
            ->orderByDesc('note_id');
    }

    public function getBalanceAmountAttribute(): float
    {
        return round(max(0.0, (float) $this->base_amount - (float) $this->paid_amount - (float) ($this->debited_amount ?? 0)), 3);
    }

    public function getForeignBalanceAmountAttribute(): float
    {
        if ($this->balance_amount < 0.0005) {
            return 0.0;
        }

        $rate = (float) ($this->exchange_rate ?: 1.0);
        $debited = round((float) ($this->debited_amount ?? 0), 3);
        $debitedForeign = ($debited >= 0.0005 && $rate > 0) ? round($debited / $rate, 3) : 0.0;

        return round(max(0.0, (float) $this->foreign_amount - (float) $this->paid_foreign_amount - $debitedForeign), 3);
    }

    public function hasActivePayments(): bool
    {
        if (round((float) $this->paid_amount, 3) >= 0.0005 || round((float) $this->paid_foreign_amount, 3) >= 0.0005) {
            return true;
        }

        if ($this->relationLoaded('payments')) {
            return $this->payments->contains(fn ($p) => $p->status !== 'VOID');
        }

        return $this->payments()->where('status', '!=', 'VOID')->exists();
    }

    public function hasActiveDebitNotes(): bool
    {
        if (round((float) ($this->debited_amount ?? 0), 3) >= 0.0005) {
            return true;
        }

        if ($this->relationLoaded('debitNotes')) {
            return $this->debitNotes->contains(fn ($n) => $n->status === 'POSTED');
        }

        return $this->debitNotes()->where('status', 'POSTED')->exists();
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['DRAFT', 'OPEN'], true)
            && ! $this->hasActivePayments()
            && ! $this->hasActiveDebitNotes();
    }

    public function isVoidable(): bool
    {
        return $this->status !== 'VOID'
            && ! $this->hasActivePayments()
            && ! $this->hasActiveDebitNotes();
    }

    public function isPayable(): bool
    {
        return in_array($this->status, ['OPEN', 'PARTIALLY_PAID'], true)
            && $this->balance_amount >= 0.0005;
    }
}
