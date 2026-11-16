<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashierShift extends Model
{
    use HasFactory, HasBranchScope, Auditable;

    protected $table = 'cashier_shifts';
    protected $primaryKey = 'shift_id';

    protected $fillable = [
        'user_id',
        'counter_id',
        'branch_id',
        'opened_at',
        'closed_at',
        'opening_float',
        'expected_cash',
        'counted_cash',
        'card_total',
        'variance',
        'variance_status',
        'approved_by',
        'approved_at',
        'notes',
        'status',
        'report_snapshot',
        'report_generated_at',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'approved_at' => 'datetime',
        'opening_float' => 'decimal:3',
        'expected_cash' => 'decimal:3',
        'counted_cash' => 'decimal:3',
        'card_total' => 'decimal:3',
        'variance' => 'decimal:3',
        'report_snapshot' => 'array',
        'report_generated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class, 'counter_id', 'counter_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }

    public function retailSales(): HasMany
    {
        return $this->hasMany(RetailSale::class, 'cashier_shift_id', 'shift_id');
    }

    public function getShiftSequenceLabelAttribute(): string
    {
        $date = $this->opened_at ? $this->opened_at->toDateString() : now()->toDateString();

        $seq = static::where('counter_id', $this->counter_id)
            ->whereDate('opened_at', $date)
            ->where(function ($q) {
                if ($this->opened_at) {
                    $q->where('opened_at', '<', $this->opened_at)
                      ->orWhere(function ($sub) {
                          $sub->where('opened_at', $this->opened_at);
                          if ($this->shift_id) {
                              $sub->where('shift_id', '<=', $this->shift_id);
                          }
                      });
                }
            })
            ->count();

        return 'Shift ' . max(1, $seq);
    }
}
