<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditNote extends Model
{
    use HasFactory, Auditable;

    protected $table = 'customer_credit_notes';

    protected $primaryKey = 'note_id';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    public const STATUSES = ['POSTED', 'CANCELLED'];

    protected $fillable = [
        'note_no',
        'note_date',
        'customer_id',
        'invoice_id',
        'reason',
        'taxable_amount',
        'tax_rate_id',
        'vat_amount',
        'total_amount',
        'status',
        'journal_id',
        'cancel_reason',
        'created_by',
    ];

    protected $casts = [
        'note_date' => 'date',
        'customer_id' => 'integer',
        'invoice_id' => 'integer',
        'tax_rate_id' => 'integer',
        'journal_id' => 'integer',
        'created_by' => 'integer',
        'taxable_amount' => 'decimal:3',
        'vat_amount' => 'decimal:3',
        'total_amount' => 'decimal:3',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id', 'invoice_id');
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxVatRate::class, 'tax_rate_id', 'tax_rate_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_id', 'journal_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }
}
