<?php

namespace App\Livewire\MasterData;

use App\Models\AuditLog;
use App\Models\ProductCategory;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithPagination;

class CategoryChannelSettings extends Component
{
    use AuthorizesRequests, WithPagination;

    public string $search = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function toggleGrocery(int $categoryId): void
    {
        $category = ProductCategory::findOrFail($categoryId);
        $oldVal = (bool) $category->grocery_allowed;
        $category->grocery_allowed = ! $oldVal;
        $category->save();

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'UPDATE',
            'record_table' => 'product_categories',
            'record_id' => $category->category_id,
            'details_json' => [
                'field' => 'grocery_allowed',
                'old' => $oldVal,
                'new' => $category->grocery_allowed,
                'category_name' => $category->category_name,
            ],
            'ip_address' => request()->ip(),
        ]);

        $this->dispatch('notify', 
            type: 'success', 
            title: 'Channel Setting Updated', 
            message: "Grocery channel for '{$category->category_name}' is now " . ($category->grocery_allowed ? 'Allowed' : 'Disabled') . '.'
        );
    }

    public function toggleEcommerce(int $categoryId): void
    {
        if (! config('ecommerce.enabled', false)) {
            return;
        }

        $category = ProductCategory::findOrFail($categoryId);
        $oldVal = (bool) $category->ecommerce_allowed;
        $category->ecommerce_allowed = ! $oldVal;
        $category->save();

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'UPDATE',
            'record_table' => 'product_categories',
            'record_id' => $category->category_id,
            'details_json' => [
                'field' => 'ecommerce_allowed',
                'old' => $oldVal,
                'new' => $category->ecommerce_allowed,
                'category_name' => $category->category_name,
            ],
            'ip_address' => request()->ip(),
        ]);

        $this->dispatch('notify', 
            type: 'success', 
            title: 'Channel Setting Updated', 
            message: "Online channel for '{$category->category_name}' is now " . ($category->ecommerce_allowed ? 'Allowed' : 'Disabled') . '.'
        );
    }

    public function render()
    {
        $query = ProductCategory::with('parent');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('category_name', 'like', '%' . $this->search . '%')
                  ->orWhere('category_code', 'like', '%' . $this->search . '%');
            });
        }

        $categories = $query->orderBy('parent_category_id')->orderBy('category_name')->paginate(20);

        return view('livewire.master-data.category-channel-settings', [
            'categories' => $categories,
        ])->layout('layouts.app');
    }
}
