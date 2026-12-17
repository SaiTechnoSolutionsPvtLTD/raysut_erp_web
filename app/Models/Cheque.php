<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cheque extends Model
{
    use HasFactory, Auditable;

    protected $table = 'cheques';

    protected $primaryKey = 'cheque_id';

    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    public const DIRECTIONS = ['RECEIVED', 'ISSUED'];

    public const STATUSES = ['PENDING', 'DEPOSITED', 'CLEARED', 'BOUNCED', 'CANCELLED'];

    protected $fillable = [
        'direction',
        'cheque_no',
        'cheque_date',
        'bank_account_id',
        'bank_name',
        'party_name',
        'amount',
        'status',
        'voucher_id',
        'deposited_on',
        'cleared_on',
        'bounced_on',
        'reason',
        'notes',
        'created_by',
        'printed_at',
        'printed_by',
        'print_count',
    ];

    protected $casts = [
        'cheque_date' => 'date',
        'deposited_on' => 'date',
        'cleared_on' => 'date',
        'bounced_on' => 'date',
        'printed_at' => 'datetime',
        'amount' => 'decimal:3',
        'bank_account_id' => 'integer',
        'voucher_id' => 'integer',
        'created_by' => 'integer',
        'printed_by' => 'integer',
        'print_count' => 'integer',
    ];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id', 'bank_account_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'voucher_id', 'journal_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by', 'user_id');
    }
}
