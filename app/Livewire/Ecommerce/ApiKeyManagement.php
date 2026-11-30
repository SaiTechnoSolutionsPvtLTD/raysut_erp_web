<?php

namespace App\Livewire\Ecommerce;

use App\Models\EcommerceApiKey;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class ApiKeyManagement extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'ALL';

    // Create Modal state
    public bool $showCreateModal = false;
    public string $keyName = '';

    // Plain key display modal (shown ONCE)
    public bool $showPlainKeyModal = false;
    public ?string $generatedPlainKey = null;
    public ?string $generatedKeyName = null;

    protected $rules = [
        'keyName' => 'required|string|min:3|max:100',
    ];

    public function mount(): void
    {
        $user = Auth::user();
        if ($user && ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'VIEW')) {
            abort(403, 'Unauthorized access to API Key Management.');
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

    public function openCreateModal(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')) {
            session()->flash('error', 'You do not have permission to generate E-commerce API keys.');
            return;
        }

        $this->keyName = '';
        $this->resetErrorBag();
        $this->showCreateModal = true;
    }

    public function generateKey(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')) {
            session()->flash('error', 'You do not have permission to generate E-commerce API keys.');
            $this->showCreateModal = false;
            return;
        }

        $this->validate();

        // 40 random characters, first 8 as prefix, store only sha256 hash
        $plainKey = Str::random(40);
        $prefix = substr($plainKey, 0, 8);
        $hash = hash('sha256', $plainKey);

        EcommerceApiKey::create([
            'key_name' => trim($this->keyName),
            'key_prefix' => $prefix,
            'key_hash' => $hash,
            'is_active' => true,
            'created_by' => $user->user_id,
        ]);

        $this->generatedPlainKey = $plainKey;
        $this->generatedKeyName = $this->keyName;

        $this->showCreateModal = false;
        $this->showPlainKeyModal = true;
        $this->keyName = '';

        session()->flash('success', 'API key generated successfully.');
    }

    public function closePlainKeyModal(): void
    {
        $this->showPlainKeyModal = false;
        $this->generatedPlainKey = null;
        $this->generatedKeyName = null;
    }

    public function toggleStatus(int $apiKeyId): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to modify API keys.');
            return;
        }

        $key = EcommerceApiKey::findOrFail($apiKeyId);
        $key->is_active = ! $key->is_active;
        $key->save();

        session()->flash('success', "API key '{$key->key_name}' " . ($key->is_active ? 'activated.' : 'revoked.'));
    }

    public function deleteKey(int $apiKeyId): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE')) {
            session()->flash('error', 'You do not have permission to delete API keys.');
            return;
        }

        $key = EcommerceApiKey::findOrFail($apiKeyId);
        $keyName = $key->key_name;
        $key->delete();

        session()->flash('success', "API key '{$keyName}' deleted.");
    }

    public function render()
    {
        $query = EcommerceApiKey::with('creator')
            ->orderBy('created_at', 'desc');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('key_name', 'like', "%{$this->search}%")
                    ->orWhere('key_prefix', 'like', "%{$this->search}%");
            });
        }

        if ($this->statusFilter === 'ACTIVE') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'REVOKED') {
            $query->where('is_active', false);
        }

        $keys = $query->paginate(15);

        return view('livewire.ecommerce.api-key-management', [
            'keys' => $keys,
        ])->layout('layouts.app');
    }
}
