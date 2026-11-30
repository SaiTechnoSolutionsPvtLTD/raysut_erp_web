<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnlineOrder extends Model
{
    use HasFactory, Auditable;

    protected $table = 'online_orders';
    protected $primaryKey = 'online_order_id';

    protected $fillable = [
        'order_no',
        'source',
        'external_ref',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_id',
        'delivery_method',
        'delivery_address',
        'city',
        'delivery_notes',
        'fulfilment_branch_id',
        'fulfilment_warehouse_id',
        'status',
        'payment_method',
        'payment_status',
        'subtotal',
        'delivery_fee',
        'vat_total',
        'grand_total',
        'sales_order_id',
        'invoice_id',
        'placed_at',
        'confirmed_at',
        'dispatched_at',
        'delivered_at',
        'cancelled_at',
        'cancel_reason',
        'created_by',
        'api_key_id',
    ];

    protected $casts = [
        'subtotal' => 'decimal:3',
        'delivery_fee' => 'decimal:3',
        'vat_total' => 'decimal:3',
        'grand_total' => 'decimal:3',
        'placed_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class, 'online_order_id', 'online_order_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OnlineOrderStatusLog::class, 'online_order_id', 'online_order_id')->orderBy('created_at', 'asc');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function fulfilmentBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'fulfilment_branch_id', 'branch_id');
    }

    public function fulfilmentWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'fulfilment_warehouse_id', 'warehouse_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id', 'order_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id', 'invoice_id');
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(EcommerceApiKey::class, 'api_key_id', 'api_key_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function statusLabel(): string
    {
        if ($this->status === 'PACKED' && $this->delivery_method === 'PICKUP') {
            return 'Ready for pickup';
        }

        return match ($this->status) {
            'NEW' => 'New',
            'CONFIRMED' => 'Confirmed',
            'PACKED' => 'Packed',
            'OUT_FOR_DELIVERY' => 'Out for Delivery',
            'DELIVERED' => 'Delivered',
            'COLLECTED' => 'Collected',
            'CANCELLED' => 'Cancelled',
            default => $this->status ?? 'New',
        };
    }
}
