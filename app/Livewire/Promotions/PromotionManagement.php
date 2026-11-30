<?php

namespace App\Livewire\Promotions;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\PromotionItem;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PromotionManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $status_filter = '';
    public string $type_filter = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $promotionId = null;

    // Form Fields
    public string $promo_code = '';
    public string $promo_name = '';
    public string $promo_type = 'PERCENT_OFF';
    public bool $isCustomType = false;
    public string $custom_promo_type = '';
    public ?float $discount_value = null;
    public ?float $bundle_price = null;
    public float $min_quantity = 1;
    public bool $repeatable = true;
    public string $starts_on = '';
    public ?string $ends_on = null;
    public int $priority = 100;
    public bool $is_stackable = false;
    public bool $is_active = true;
    public string $description = '';

    // Branch Multi-select
    public array $selected_branches = [];

    // Items Editors
    public array $target_items = [];
    public array $buy_items = [];
    public array $get_items = [];
    public array $bundle_items = [];

    // Delete Modal State
    public bool $showDeleteModal = false;
    #[Locked]
    public ?int $itemToDeleteId = null;
    #[Locked]
    public string $itemToDeleteCode = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Promotion::class);
        $this->starts_on = now()->toDateString();

        if (request()->has('create') || request()->has('product_id')) {
            $this->openCreateModal();
            if ($prodId = request()->query('product_id')) {
                $product = Product::find($prodId);
                if ($product) {
                    $this->promo_type = request()->query('type', 'PERCENT_OFF');
                    $this->promo_name = 'Near-Expiry Discount - ' . $product->product_name;
                    $this->promo_code = 'EXP-' . strtoupper(substr(uniqid(), -6));
                    $this->ends_on = request()->query('ends_on');
                    $this->target_items = [
                        ['product_id' => (int) $prodId, 'category_id' => null, 'brand_id' => null, 'quantity' => 1]
                    ];
                }
            }
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTypeFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter', 'type_filter']);
        $this->resetPage();
    }

    public function updatedPromoType($value = null): void
    {
        $this->resetValidation();
        $this->isCustomType = ($this->promo_type === 'ADD_NEW');
        if ($this->isCustomType) {
            $this->custom_promo_type = '';
            return;
        }

        if ($this->promo_type === 'BUY_X_GET_Y') {
            if (empty($this->buy_items)) {
                $this->addBuyItem();
            }
            if (empty($this->get_items)) {
                $this->addGetItem();
            }
        } elseif ($this->promo_type === 'BUNDLE_PRICE') {
            if (empty($this->bundle_items)) {
                $this->addBundleItem();
                $this->addBundleItem();
            } elseif (count($this->bundle_items) < 2) {
                $this->addBundleItem();
            }
        } elseif ($this->promo_type === 'PERCENT_OFF') {
            if ($this->discount_value === null || $this->discount_value > 100) {
                $this->discount_value = 10.0;
            }
        } elseif ($this->promo_type === 'AMOUNT_OFF') {
            if ($this->discount_value === null) {
                $this->discount_value = 0.500;
            }
        }
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Promotion::class);

        $this->resetForm();
        $this->isEdit = false;
        $this->promo_code = $this->generatePromoCode();
        $this->isCustomType = false;
        $this->custom_promo_type = '';
        $this->showModal = true;
    }

    protected function generatePromoCode(): string
    {
        $nextId = (Promotion::max('promotion_id') ?? 0) + 1;
        do {
            $code = 'PROMO-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $exists = Promotion::where('promo_code', $code)->exists();
            if ($exists) {
                $nextId++;
            }
        } while ($exists);

        return $code;
    }

    public function editPromotion(int $id): void
    {
        $promotion = Promotion::with(['items.product', 'items.category', 'items.brand', 'branches'])->findOrFail($id);
        $this->authorize('update', $promotion);

        $this->resetForm();
        $this->isEdit = true;
        $this->promotionId = $promotion->promotion_id;
        $this->promo_code = (string) $promotion->promo_code;
        $this->promo_name = (string) $promotion->promo_name;
        $this->promo_type = (string) $promotion->promo_type;
        $this->discount_value = $promotion->discount_value !== null ? (float) $promotion->discount_value : null;
        $this->bundle_price = $promotion->bundle_price !== null ? (float) $promotion->bundle_price : null;
        $this->min_quantity = (float) $promotion->min_quantity;
        $this->repeatable = (bool) $promotion->repeatable;
        $this->starts_on = $promotion->starts_on ? $promotion->starts_on->toDateString() : now()->toDateString();
        $this->ends_on = $promotion->ends_on ? $promotion->ends_on->toDateString() : null;
        $this->priority = (int) $promotion->priority;
        $this->is_stackable = (bool) $promotion->is_stackable;
        $this->is_active = (bool) $promotion->is_active;
        $this->description = (string) ($promotion->description ?? '');

        $this->selected_branches = $promotion->branches->pluck('branch_id')->toArray();

        $this->target_items = $promotion->targetItems->map(fn($item) => [
            'target_type' => $item->product_id ? 'PRODUCT' : ($item->category_id ? 'CATEGORY' : 'BRAND'),
            'product_id' => $item->product_id,
            'category_id' => $item->category_id,
            'brand_id' => $item->brand_id,
            'quantity' => (float) $item->quantity,
        ])->toArray();

        $this->buy_items = $promotion->buyItems->map(fn($item) => [
            'buy_type' => $item->product_id ? 'PRODUCT' : 'CATEGORY',
            'product_id' => $item->product_id,
            'category_id' => $item->category_id,
            'quantity' => (float) $item->quantity,
        ])->toArray();

        $this->get_items = $promotion->getItems->map(fn($item) => [
            'product_id' => $item->product_id,
            'quantity' => (float) $item->quantity,
        ])->toArray();

        $this->bundle_items = $promotion->bundleItems->map(fn($item) => [
            'product_id' => $item->product_id,
            'quantity' => (float) $item->quantity,
        ])->toArray();

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset([
            'isEdit',
            'promotionId',
            'promo_code',
            'promo_name',
            'promo_type',
            'isCustomType',
            'custom_promo_type',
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
            'selected_branches',
            'target_items',
            'buy_items',
            'get_items',
            'bundle_items',
        ]);
        $this->promo_type = 'PERCENT_OFF';
        $this->isCustomType = false;
        $this->custom_promo_type = '';
        $this->min_quantity = 1;
        $this->repeatable = true;
        $this->is_active = true;
        $this->priority = 100;
        $this->starts_on = now()->toDateString();
        $this->resetValidation();
    }

    // Target Items Management
    public function addTargetItem(): void
    {
        $this->target_items[] = [
            'target_type' => 'PRODUCT',
            'product_id' => null,
            'category_id' => null,
            'brand_id' => null,
            'quantity' => 1,
        ];
    }

    public function removeTargetItem(int $index): void
    {
        unset($this->target_items[$index]);
        $this->target_items = array_values($this->target_items);
    }

    // Buy Items Management
    public function addBuyItem(): void
    {
        $this->buy_items[] = [
            'buy_type' => 'PRODUCT',
            'product_id' => null,
            'category_id' => null,
            'quantity' => 1,
        ];
    }

    public function removeBuyItem(int $index): void
    {
        unset($this->buy_items[$index]);
        $this->buy_items = array_values($this->buy_items);
    }

    // Get Items Management
    public function addGetItem(): void
    {
        $this->get_items[] = [
            'product_id' => null,
            'quantity' => 1,
        ];
    }

    public function removeGetItem(int $index): void
    {
        unset($this->get_items[$index]);
        $this->get_items = array_values($this->get_items);
    }

    // Bundle Items Management
    public function addBundleItem(): void
    {
        $this->bundle_items[] = [
            'product_id' => null,
            'quantity' => 1,
        ];
    }

    public function removeBundleItem(int $index): void
    {
        unset($this->bundle_items[$index]);
        $this->bundle_items = array_values($this->bundle_items);
    }

    public function savePromotion(): void
    {
        if ($this->isCustomType) {
            $this->validate([
                'custom_promo_type' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[A-Za-z0-9_ -]+$/'],
            ], [
                'custom_promo_type.regex' => 'Custom promotion type may only contain letters, numbers, spaces, underscores, and dashes.',
            ]);
            $this->promo_type = strtoupper(str_replace([' ', '-'], '_', trim($this->custom_promo_type)));
        }

        if (! $this->isEdit && empty(trim($this->promo_code))) {
            $this->promo_code = $this->generatePromoCode();
        }

        $this->promo_code = strtoupper(trim(str_replace(' ', '-', $this->promo_code)));

        $rules = [
            'promo_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('promotions', 'promo_code')->ignore($this->promotionId, 'promotion_id'),
            ],
            'promo_name' => ['required', 'string', 'max:150'],
            'promo_type' => ['required', 'string', 'max:30'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'priority' => ['required', 'integer', 'min:0'],
            'min_quantity' => ['required', 'numeric', 'min:1'],
            'repeatable' => ['boolean'],
            'is_stackable' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->promo_type === 'PERCENT_OFF') {
            $rules['discount_value'] = ['required', 'numeric', 'min:0.01', 'max:100'];
        } elseif ($this->promo_type === 'AMOUNT_OFF') {
            $rules['discount_value'] = ['required', 'numeric', 'min:0.001'];
        } elseif ($this->promo_type === 'BUNDLE_PRICE') {
            $rules['bundle_price'] = ['required', 'numeric', 'min:0.001'];
        } else {
            $rules['discount_value'] = ['nullable', 'numeric', 'min:0.001'];
        }

        $validated = $this->validate($rules);

        // Additional type-specific validation
        $errors = [];

        if ($this->promo_type === 'BUNDLE_PRICE') {
            $validBundleItems = array_filter($this->bundle_items, fn($item) => !empty($item['product_id']) && (float)($item['quantity'] ?? 0) > 0);
            if (empty($validBundleItems)) {
                $errors['bundle_items'] = 'At least one bundle item with a selected product and quantity greater than 0 is required.';
            }
        } elseif ($this->promo_type === 'BUY_X_GET_Y') {
            $validBuyItems = array_filter($this->buy_items, fn($item) => (!empty($item['product_id']) || !empty($item['category_id'])) && (float)($item['quantity'] ?? 0) > 0);
            if (empty($validBuyItems)) {
                $errors['buy_items'] = 'At least one qualifying buy condition with a product or category is required.';
            }

            $validGetItems = array_filter($this->get_items, fn($item) => !empty($item['product_id']) && (float)($item['quantity'] ?? 0) > 0);
            if (empty($validGetItems)) {
                $errors['get_items'] = 'At least one free item with a product and quantity greater than 0 is required.';
            }

            foreach ($this->get_items as $idx => $item) {
                if ((float)($item['quantity'] ?? 0) <= 0) {
                    $errors["get_items.{$idx}.quantity"] = 'GET quantity must be greater than 0.';
                }
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        if ($this->isEdit) {
            $promotion = Promotion::findOrFail($this->promotionId);
            $this->authorize('update', $promotion);
        } else {
            $this->authorize('create', Promotion::class);
            $promotion = new Promotion();
        }

        DB::transaction(function () use ($promotion, $validated) {
            $promotion->fill([
                'promo_code' => $this->promo_code,
                'promo_name' => trim($this->promo_name),
                'promo_type' => $this->promo_type,
                'discount_value' => in_array($this->promo_type, ['PERCENT_OFF', 'AMOUNT_OFF']) || !in_array($this->promo_type, ['BUY_X_GET_Y', 'BUNDLE_PRICE']) ? $this->discount_value : null,
                'bundle_price' => $this->promo_type === 'BUNDLE_PRICE' ? $this->bundle_price : null,
                'min_quantity' => in_array($this->promo_type, ['PERCENT_OFF', 'AMOUNT_OFF']) || !in_array($this->promo_type, ['BUY_X_GET_Y', 'BUNDLE_PRICE']) ? ($this->min_quantity ?: 1) : 1,
                'repeatable' => (bool) $this->repeatable,
                'starts_on' => $this->starts_on,
                'ends_on' => $this->ends_on ?: null,
                'priority' => (int) ($this->priority ?? 100),
                'is_stackable' => (bool) $this->is_stackable,
                'is_active' => (bool) $this->is_active,
                'description' => $this->description ?: null,
            ]);
            $promotion->save();

            // Sync items
            $promotion->items()->delete();

            if (in_array($this->promo_type, ['PERCENT_OFF', 'AMOUNT_OFF']) || !in_array($this->promo_type, ['BUY_X_GET_Y', 'BUNDLE_PRICE'])) {
                foreach ($this->target_items as $item) {
                    if (!empty($item['product_id']) || !empty($item['category_id']) || !empty($item['brand_id'])) {
                        $promotion->items()->create([
                            'role' => 'TARGET',
                            'product_id' => !empty($item['product_id']) ? $item['product_id'] : null,
                            'category_id' => !empty($item['category_id']) ? $item['category_id'] : null,
                            'brand_id' => !empty($item['brand_id']) ? $item['brand_id'] : null,
                            'quantity' => $item['quantity'] ?? 1,
                        ]);
                    }
                }
            } elseif ($this->promo_type === 'BUY_X_GET_Y') {
                foreach ($this->buy_items as $item) {
                    if (!empty($item['product_id']) || !empty($item['category_id'])) {
                        $promotion->items()->create([
                            'role' => 'BUY',
                            'product_id' => !empty($item['product_id']) ? $item['product_id'] : null,
                            'category_id' => !empty($item['category_id']) ? $item['category_id'] : null,
                            'quantity' => $item['quantity'] ?? 1,
                        ]);
                    }
                }
                foreach ($this->get_items as $item) {
                    if (!empty($item['product_id']) && (float)($item['quantity'] ?? 0) > 0) {
                        $promotion->items()->create([
                            'role' => 'GET',
                            'product_id' => $item['product_id'],
                            'quantity' => $item['quantity'] ?? 1,
                        ]);
                    }
                }
            } elseif ($this->promo_type === 'BUNDLE_PRICE') {
                foreach ($this->bundle_items as $item) {
                    if (!empty($item['product_id']) && (float)($item['quantity'] ?? 0) > 0) {
                        $promotion->items()->create([
                            'role' => 'BUNDLE_ITEM',
                            'product_id' => $item['product_id'],
                            'quantity' => $item['quantity'] ?? 1,
                        ]);
                    }
                }
            }

            // Sync branches (empty array = applies to all branches)
            $promotion->branches()->sync(array_filter($this->selected_branches));
        });

        $message = $this->isEdit
            ? "Promotion {$this->promo_code} updated successfully."
            : "Promotion {$this->promo_code} created successfully.";

        $this->dispatch('notify', type: 'success', title: 'Promotion Saved', message: $message);
        $this->closeModal();
    }

    public function toggleActive(int $promotionId): void
    {
        $promotion = Promotion::findOrFail($promotionId);
        $this->authorize('update', $promotion);

        $promotion->is_active = ! $promotion->is_active;
        $promotion->save();

        $status = $promotion->is_active ? 'activated' : 'deactivated';
        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: "Promotion {$promotion->promo_code} {$status}.");
    }

    public function confirmDelete(int $promotionId): void
    {
        $promotion = Promotion::findOrFail($promotionId);
        $this->authorize('delete', $promotion);

        if ($promotion->is_active) {
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: 'Cannot delete an active promotion. Please deactivate it first.');
            return;
        }

        $this->itemToDeleteId = $promotion->promotion_id;
        $this->itemToDeleteCode = $promotion->promo_code;
        $this->showDeleteModal = true;
    }

    public function deletePromotion(int $promotionId): void
    {
        $promotion = Promotion::findOrFail($promotionId);
        $this->authorize('delete', $promotion);

        if ($promotion->is_active) {
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: 'Cannot delete an active promotion. Please deactivate it first.');
            return;
        }

        $code = $promotion->promo_code;
        $promotion->delete();

        $this->showDeleteModal = false;
        $this->dispatch('notify', type: 'success', title: 'Deleted', message: "Promotion {$code} has been deleted.");
    }

    public function executeDeleteItem(): void
    {
        if ($this->itemToDeleteId) {
            $this->deletePromotion($this->itemToDeleteId);
            $this->itemToDeleteId = null;
            $this->itemToDeleteCode = '';
        }
    }

    public function render()
    {
        $query = Promotion::with(['items.product', 'items.category', 'items.brand', 'branches'])
            ->orderBy('priority', 'desc')
            ->orderBy('created_at', 'desc');

        if (trim($this->search)) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('promo_code', 'like', $term)
                  ->orWhere('promo_name', 'like', $term)
                  ->orWhere('description', 'like', $term);
            });
        }

        if ($this->status_filter) {
            match ($this->status_filter) {
                'Active now' => $query->activeNow(),
                'Scheduled'  => $query->scheduled(),
                'Expired'    => $query->expired(),
                'Inactive'   => $query->inactive(),
                default      => null,
            };
        }

        if ($this->type_filter) {
            $query->where('promo_type', $this->type_filter);
        }

        $promotions = $query->paginate(15);

        $products = Product::where('is_active', true)
            ->select('product_id', 'product_name', 'sku_code', 'barcode')
            ->orderBy('product_name')
            ->get();

        $productOptions = $products->map(fn($p) => [
            'id' => $p->product_id,
            'label' => $p->product_name,
            'sublabel' => $p->sku_code,
            'keywords' => $p->barcode,
        ])->toArray();

        $categories = ProductCategory::where('is_active', true)
            ->orderBy('category_name')
            ->get();

        $brands = Brand::orderBy('brand_name')->get();

        $branches = Branch::where('is_active', true)
            ->orderBy('branch_code')
            ->get();

        return view('livewire.promotions.promotion-management', [
            'promotions' => $promotions,
            'promotionTypes' => Promotion::getDynamicTypes(),
            'productOptions' => $productOptions,
            'categories' => $categories,
            'brands' => $brands,
            'branches' => $branches,
        ])->layout('layouts.app');
    }
}
