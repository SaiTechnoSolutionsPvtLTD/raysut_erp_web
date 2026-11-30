<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HarborRequisition extends Model
{
    use HasFactory, Auditable;

    protected $table = 'harbor_requisitions';
    protected $primaryKey = 'requisition_id';

    protected $fillable = [
        'requisition_no',
        'vessel_id',
        'agent_customer_id',
        'branch_id',
        'port_name',
        'berth',
        'eta_date',
        'etd_date',
        'delivery_location',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'reject_reason',
        'remarks',
        'subtotal',
        'vat_total',
        'grand_total',
        'sales_order_id',
    ];

    protected $casts = [
        'eta_date' => 'date',
        'etd_date' => 'date',
        'approved_at' => 'datetime',
        'subtotal' => 'decimal:3',
        'vat_total' => 'decimal:3',
        'grand_total' => 'decimal:3',
    ];

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class, 'vessel_id', 'vessel_id');
    }

    public function agentCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'agent_customer_id', 'customer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id', 'order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(HarborRequisitionItem::class, 'requisition_id', 'requisition_id');
    }
}
