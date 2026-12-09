<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationItem extends Model
{
    use HasFactory, Auditable;

    protected $table = 'bank_reconciliation_items';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'reconciliation_id',
        'journal_line_id',
        'finalised_journal_line_id',
        'amount',
    ];

    protected $casts = [
        'reconciliation_id' => 'integer',
        'journal_line_id' => 'integer',
        'finalised_journal_line_id' => 'integer',
        'amount' => 'decimal:3',
    ];

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'reconciliation_id', 'id');
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'journal_line_id', 'journal_line_id');
    }
}
