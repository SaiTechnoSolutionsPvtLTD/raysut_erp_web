<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DutyAssessmentItem extends Model
{
    protected $table = 'duty_assessment_items';
    protected $primaryKey = 'assessment_item_id';
    public $timestamps = false;

    protected $fillable = [
        'assessment_id',
        'product_id',
        'po_item_id',
        'entered_uom_id',
        'entered_quantity',
        'conversion_factor',
        'quantity_base',
        'cartons',
        'loose_base',
        'line_cif_value',
        'duty_rate_percent',
        'duty_amount',
        'allocation_method',
        'allocated_charges',
        'line_landed_cost',
        'landed_cost_per_base',
        'landed_cost_per_carton',
    ];

    protected $casts = [
        'line_cif_value'       => 'decimal:3',
        'duty_rate_percent'    => 'decimal:3',
        'duty_amount'          => 'decimal:3',
        'allocated_charges'    => 'decimal:3',
        'line_landed_cost'     => 'decimal:3',
        'landed_cost_per_base' => 'decimal:6',
        'landed_cost_per_carton' => 'decimal:3',
        'conversion_factor'    => 'decimal:4',
    ];

    public function assessment()
    {
        return $this->belongsTo(DutyAssessment::class, 'assessment_id', 'assessment_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function poItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id', 'po_item_id');
    }

    public function enteredUom()
    {
        return $this->belongsTo(Uom::class, 'entered_uom_id', 'uom_id');
    }
}
