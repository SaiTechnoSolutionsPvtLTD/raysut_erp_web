<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    use HasFactory, Auditable;

    protected $table = 'promotions';
    protected $primaryKey = 'promotion_id';

    public const TYPES = [
        'PERCENT_OFF' => [
            'name' => 'Percentage Discount (e.g. 10% off)',
            'short' => 'Percent Off',
            'badge' => 'bg-purple-50 text-purple-700 border-purple-200',
        ],
        'AMOUNT_OFF' => [
            'name' => 'Amount Discount (e.g. OMR 1.500 off)',
            'short' => 'Amount Off',
            'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ],
        'BUY_X_GET_Y' => [
            'name' => 'Buy X Get Y Free (BOGO)',
            'short' => 'Buy X Get Y',
            'badge' => 'bg-amber-50 text-amber-700 border-amber-200',
        ],
        'BUNDLE_PRICE' => [
            'name' => 'Bundle Fixed Price (Package)',
            'short' => 'Bundle Price',
            'badge' => 'bg-blue-50 text-blue-700 border-blue-200',
        ],
    ];

    /**
     * Get dynamic promotion types merging defaults with any custom types from database.
     *
     * @return array<string, array{name: string, short: string, badge: string}>
     */
    public static function getDynamicTypes(): array
    {
        $types = self::TYPES;
        try {
            $existing = self::query()->distinct()->pluck('promo_type')->filter()->all();
            foreach ($existing as $type) {
                if (! isset($types[$type])) {
                    $types[$type] = [
                        'name' => ucfirst(strtolower(str_replace('_', ' ', $type))),
                        'short' => ucfirst(strtolower(str_replace('_', ' ', $type))),
                        'badge' => 'bg-slate-50 text-slate-700 border-slate-200',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return $types;
    }

    protected $fillable = [
        'promo_code',
        'promo_name',
        'promo_type',
        'discount_value',
        'bundle_price',
        'min_quantity',
        'repeatable',
        'starts_on',
        'ends_on',
        'priority',
        'is_stackable',
        'is_active',
        'description',
    ];

    protected $casts = [
        'discount_value' => 'decimal:3',
        'bundle_price' => 'decimal:3',
        'min_quantity' => 'decimal:2',
        'repeatable' => 'boolean',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'priority' => 'integer',
        'is_stackable' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PromotionItem::class, 'promotion_id', 'promotion_id');
    }

    public function targetItems(): HasMany
    {
        return $this->hasMany(PromotionItem::class, 'promotion_id', 'promotion_id')->where('role', 'TARGET');
    }

    public function buyItems(): HasMany
    {
        return $this->hasMany(PromotionItem::class, 'promotion_id', 'promotion_id')->where('role', 'BUY');
    }

    public function getItems(): HasMany
    {
        return $this->hasMany(PromotionItem::class, 'promotion_id', 'promotion_id')->where('role', 'GET');
    }

    public function bundleItems(): HasMany
    {
        return $this->hasMany(PromotionItem::class, 'promotion_id', 'promotion_id')->where('role', 'BUNDLE_ITEM');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'promotion_branches', 'promotion_id', 'branch_id');
    }

    public function scopeActiveNow(Builder $query): Builder
    {
        $today = now()->toDateString();
        return $query->where('is_active', true)
            ->where('starts_on', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
            });
    }

    public function scopeScheduled(Builder $query): Builder
    {
        $today = now()->toDateString();
        return $query->where('is_active', true)
            ->where('starts_on', '>', $today);
    }

    public function scopeExpired(Builder $query): Builder
    {
        $today = now()->toDateString();
        return $query->where('is_active', true)
            ->whereNotNull('ends_on')
            ->where('ends_on', '<', $today);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    public function getComputedStatusAttribute(): string
    {
        if (! $this->is_active) {
            return 'Inactive';
        }

        $today = now()->toDateString();

        if ($this->starts_on && $this->starts_on->toDateString() > $today) {
            return 'Scheduled';
        }

        if ($this->ends_on && $this->ends_on->toDateString() < $today) {
            return 'Expired';
        }

        return 'Active now';
    }

    public function getRuleSummaryAttribute(): string
    {
        switch ($this->promo_type) {
            case 'PERCENT_OFF':
                $pct = (float) $this->discount_value + 0;
                $targets = $this->targetItems;
                if ($targets->isEmpty()) {
                    return "{$pct}% off all products";
                }
                $targetNames = $targets->map(function ($ti) {
                    if ($ti->product) return $ti->product->product_name;
                    if ($ti->category) return $ti->category->category_name;
                    if ($ti->brand) return $ti->brand->brand_name;
                    return 'Products';
                })->unique()->implode(', ');
                return "{$pct}% off {$targetNames}";

            case 'AMOUNT_OFF':
                $amt = number_format((float) $this->discount_value, 3);
                $targets = $this->targetItems;
                if ($targets->isEmpty()) {
                    return "OMR {$amt} off all products";
                }
                $targetNames = $targets->map(function ($ti) {
                    if ($ti->product) return $ti->product->product_name;
                    if ($ti->category) return $ti->category->category_name;
                    if ($ti->brand) return $ti->brand->brand_name;
                    return 'Products';
                })->unique()->implode(', ');
                return "OMR {$amt} off {$targetNames}";

            case 'BUY_X_GET_Y':
                $buy = $this->buyItems->first();
                $get = $this->getItems->first();
                $buyQty = $buy ? (float) $buy->quantity + 0 : 1;
                $buyTarget = $buy ? ($buy->product?->product_name ?? $buy->category?->category_name ?? 'items') : 'items';
                $getQty = $get ? (float) $get->quantity + 0 : 1;

                $isSameProduct = $buy && $buy->product_id && $get && $get->product_id && $buy->product_id === $get->product_id;
                $productDesc = ($get && $get->product && ! $isSameProduct) ? ' ' . $get->product->product_name : '';
                return "Buy {$buyQty} {$buyTarget}, get {$getQty}{$productDesc} free";

            case 'BUNDLE_PRICE':
                $count = $this->bundleItems->count();
                $itemWord = $count === 1 ? 'item' : 'items';
                $price = number_format((float) $this->bundle_price, 3);
                return "Bundle of {$count} {$itemWord} for OMR {$price}";

            default:
                return $this->promo_name;
        }
    }
}
