<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JournalEntry extends Model
{
    use HasFactory, Auditable;

    protected $table = 'journal_entries';
    protected $primaryKey = 'journal_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'journal_number',
        'journal_date',
        'fiscal_period_id',
        'branch_id',
        'source_type',
        'source_id',
        'narration',
        'reference_no',
        'payee_name',
        'cheque_no',
        'cheque_date',
        'status',
        'total_debit',
        'total_credit',
        'reversed_of_journal_id',
        'created_by',
        'posted_by',
        'posted_at',
    ];

    protected $casts = [
        'journal_date' => 'date',
        'cheque_date' => 'date',
        'posted_at' => 'datetime',
        'total_debit' => 'decimal:3',
        'total_credit' => 'decimal:3',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_id', 'journal_id');
    }

    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'fiscal_period_id', 'fiscal_period_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function reversedOf(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversed_of_journal_id', 'journal_id');
    }

    public function reversingEntry(): HasOne
    {
        return $this->hasOne(JournalEntry::class, 'reversed_of_journal_id', 'journal_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by', 'user_id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'DRAFT';
    }

    public function isPosted(): bool
    {
        return $this->status === 'POSTED';
    }

    public function isReversed(): bool
    {
        return $this->status === 'REVERSED';
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', 'DRAFT');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', 'POSTED');
    }

    public function scopeReversed(Builder $query): Builder
    {
        return $query->where('status', 'REVERSED');
    }
}
