<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    use HasFactory, Auditable;

    protected $table = 'journal_lines';
    protected $primaryKey = 'journal_line_id';
    public $timestamps = false;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'journal_id',
        'account_id',
        'supplier_id',
        'customer_id',
        'currency_code',
        'exchange_rate',
        'foreign_debit',
        'foreign_credit',
        'debit',
        'credit',
        'narration',
        'tax_rate_id',
        'tax_base',
        'tax_amount',
        'vat_type',
    ];

    protected $casts = [
        'supplier_id' => 'integer',
        'customer_id' => 'integer',
        'exchange_rate' => 'decimal:6',
        'foreign_debit' => 'decimal:3',
        'foreign_credit' => 'decimal:3',
        'debit' => 'decimal:3',
        'credit' => 'decimal:3',
        'tax_rate_id' => 'integer',
        'tax_base' => 'decimal:3',
        'tax_amount' => 'decimal:3',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_id', 'journal_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id', 'account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'supplier_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxVatRate::class, 'tax_rate_id', 'tax_rate_id');
    }
}
