<?php

namespace App\Livewire\MasterData;

use App\Livewire\Concerns\HasBulkImportExport;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Uom;
use App\Models\UomConversion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class UomManagement extends Component
{
    use WithPagination;
    use HasBulkImportExport;

    public function getMasterKey(): string
    {
        return 'uom';
    }

    // Active tab: 'uom' or 'conversions'
    public $activeTab = 'uom';

    // ------------------------------------
    // Tab A: UOM State & Filters
    // ------------------------------------
    public $search = '';
    public $typeFilter = '';
    public $statusFilter = '';

    // UOM Form Modal
    public $showUomModal = false;
    public $uom_id = null;
    public $uom_code = '';
    public $uom_name = '';
    public $uom_type = 'COUNT';
    public $description = '';
    public $is_active = true;

    // UOM Delete Confirmation
    public $showDeleteUomModal = false;
    public $uomToDeleteId = null;
    public $uomToDeleteName = '';
    public $uomToDeleteHasDependencies = false;

    // ------------------------------------
    // Tab B: Conversions State & Filters
    // ------------------------------------
    public $convSearch = '';
    public $convProductFilter = '';
    public $convStatusFilter = '';

    // Conversion Form Modal
    public $showConvModal = false;
    public $conversion_id = null;
    public $product_id = null;
    public $from_uom_id = '';
    public $to_uom_id = '';
    public $conversion_factor = '';
    public $conv_is_active = true;
    public $also_create_reverse = false;

    // Conversion Delete Confirmation
    public $showDeleteConvModal = false;
    public $convToDeleteId = null;
    public $convToDeleteDesc = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedConvSearch(): void
    {
        $this->resetPage('convPage');
    }

    public function updatedConvProductFilter(): void
    {
        $this->resetPage('convPage');
    }

    public function updatedConvStatusFilter(): void
    {
        $this->resetPage('convPage');
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    protected function checkPermission(string $action): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }

        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin') || $user->hasRole('Branch Admin')) {
            return;
        }

        if (! $user->hasPermission('Master Data', $action)) {
            abort(403, "You do not have {$action} permissions for Master Data.");
        }
    }

    public function render()
    {
        // Tab A: UOMs Query
        $uomQuery = Uom::withCount('products');

        if ($this->search) {
            $s = trim($this->search);
            $uomQuery->where(function ($q) use ($s) {
                $q->where('uom_code', 'like', "%{$s}%")
                    ->orWhere('uom_name', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%");
            });
        }

        if ($this->typeFilter) {
            $uomQuery->where('uom_type', $this->typeFilter);
        }

        if ($this->statusFilter !== '') {
            $uomQuery->where('is_active', (bool) $this->statusFilter);
        }

        $uoms = $uomQuery->orderBy('uom_code')->paginate(10);

        // Tab B: Conversions Query
        $convQuery = UomConversion::with(['product', 'fromUom', 'toUom']);

        if ($this->convSearch) {
            $cs = trim($this->convSearch);
            $convQuery->where(function ($q) use ($cs) {
                $q->whereHas('fromUom', fn ($qu) => $qu->where('uom_code', 'like', "%{$cs}%")->orWhere('uom_name', 'like', "%{$cs}%"))
                    ->orWhereHas('toUom', fn ($qu) => $qu->where('uom_code', 'like', "%{$cs}%")->orWhere('uom_name', 'like', "%{$cs}%"))
                    ->orWhereHas('product', fn ($qp) => $qp->where('product_name', 'like', "%{$cs}%")->orWhere('sku_code', 'like', "%{$cs}%"));
            });
        }

        if ($this->convProductFilter === 'GLOBAL') {
            $convQuery->whereNull('product_id');
        } elseif ($this->convProductFilter) {
            $convQuery->where('product_id', $this->convProductFilter);
        }

        if ($this->convStatusFilter !== '') {
            $convQuery->where('is_active', (bool) $this->convStatusFilter);
        }

        $conversions = $convQuery->orderBy('conversion_id', 'desc')->paginate(10, ['*'], 'convPage');

        $allUoms = Uom::where('is_active', true)->orderBy('uom_code')->get();
        $products = Product::orderBy('product_name')->get(['product_id', 'product_name', 'sku_code', 'barcode']);

        return view('livewire.master-data.uom-management', [
            'uoms' => $uoms,
            'conversions' => $conversions,
            'allUoms' => $allUoms,
            'products' => $products,
        ])->layout('layouts.app');
    }

    // =========================================================================
    // UOM Actions (Tab A)
    // =========================================================================

    public function openCreateUomModal(): void
    {
        $this->checkPermission('CREATE');
        $this->reset(['uom_id', 'uom_code', 'uom_name', 'description']);
        $this->uom_type = 'COUNT';
        $this->is_active = true;
        $this->resetValidation();
        $this->showUomModal = true;
    }

    public function editUom(int $id): void
    {
        $this->checkPermission('EDIT');
        $uom = Uom::findOrFail($id);
        $this->uom_id = $uom->uom_id;
        $this->uom_code = $uom->uom_code;
        $this->uom_name = $uom->uom_name;
        $this->uom_type = $uom->uom_type ?? 'COUNT';
        $this->description = $uom->description ?? '';
        $this->is_active = (bool) $uom->is_active;
        $this->resetValidation();
        $this->showUomModal = true;
    }

    public function saveUom(): void
    {
        $isEdit = ! empty($this->uom_id);
        $this->checkPermission($isEdit ? 'EDIT' : 'CREATE');

        $this->validate([
            'uom_code' => [
                'required',
                'string',
                'max:10',
                Rule::unique('uom', 'uom_code')->ignore($this->uom_id, 'uom_id'),
            ],
            'uom_name' => 'required|string|max:50',
            'uom_type' => 'required|string|in:COUNT,WEIGHT,VOLUME,LENGTH,AREA,OTHER',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $uom = Uom::updateOrCreate(
            ['uom_id' => $this->uom_id],
            [
                'uom_code' => strtoupper(trim($this->uom_code)),
                'uom_name' => trim($this->uom_name),
                'uom_type' => $this->uom_type,
                'description' => trim($this->description) ?: null,
                'is_active' => (bool) $this->is_active,
            ]
        );

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => $isEdit ? 'UPDATE' : 'CREATE',
            'record_table' => 'uom',
            'record_id' => $uom->uom_id,
            'details_json' => [
                'code' => $uom->uom_code,
                'name' => $uom->uom_name,
                'type' => $uom->uom_type,
                'is_active' => $uom->is_active,
            ],
            'ip_address' => request()->ip(),
        ]);

        $this->showUomModal = false;
        session()->flash('message', $isEdit ? "UOM '{$uom->uom_code}' updated successfully." : "UOM '{$uom->uom_code}' created successfully.");
        $this->dispatch('toast', message: $isEdit ? "UOM updated successfully." : "UOM created successfully.", type: 'success');
    }

    public function confirmDeleteUom(int $id): void
    {
        $this->checkPermission('DELETE');
        $uom = Uom::withCount('products')->findOrFail($id);

        $hasConversions = UomConversion::where('from_uom_id', $id)->orWhere('to_uom_id', $id)->exists();
        $hasItems = DB::table('retail_sale_items')->where('uom_id', $id)->exists()
            || DB::table('wholesale_quotation_items')->where('uom_id', $id)->exists()
            || DB::table('sales_order_items')->where('uom_id', $id)->exists()
            || DB::table('sales_invoice_items')->where('uom_id', $id)->exists();

        $this->uomToDeleteId = $uom->uom_id;
        $this->uomToDeleteName = "{$uom->uom_code} - {$uom->uom_name}";
        $this->uomToDeleteHasDependencies = ($uom->products_count > 0 || $hasConversions || $hasItems);
        $this->showDeleteUomModal = true;
    }

    public function executeDeleteUom(): void
    {
        $this->checkPermission('DELETE');

        if (! $this->uomToDeleteId) {
            return;
        }

        $uom = Uom::findOrFail($this->uomToDeleteId);

        $inProducts = Product::where('base_uom_id', $uom->uom_id)->exists();
        $inConversions = UomConversion::where('from_uom_id', $uom->uom_id)->orWhere('to_uom_id', $uom->uom_id)->exists();
        $inTransactions = DB::table('retail_sale_items')->where('uom_id', $uom->uom_id)->exists()
            || DB::table('wholesale_quotation_items')->where('uom_id', $uom->uom_id)->exists()
            || DB::table('sales_order_items')->where('uom_id', $uom->uom_id)->exists()
            || DB::table('sales_invoice_items')->where('uom_id', $uom->uom_id)->exists();

        if ($inProducts || $inConversions || $inTransactions) {
            $this->showDeleteUomModal = false;
            session()->flash('error', "Cannot delete UOM '{$uom->uom_code}' because it is in use by products or conversions. You can deactivate it instead.");
            $this->dispatch('toast', message: "Cannot delete UOM '{$uom->uom_code}'. It is in use.", type: 'error');
            return;
        }

        $code = $uom->uom_code;

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'DELETE',
            'record_table' => 'uom',
            'record_id' => $uom->uom_id,
            'details_json' => ['code' => $code, 'name' => $uom->uom_name],
            'ip_address' => request()->ip(),
        ]);

        $uom->delete();
        $this->showDeleteUomModal = false;
        $this->uomToDeleteId = null;

        session()->flash('message', "UOM '{$code}' was successfully deleted.");
        $this->dispatch('toast', message: "UOM '{$code}' deleted successfully.", type: 'warning');
    }

    public function deactivateUom(int $id): void
    {
        $this->checkPermission('EDIT');
        $uom = Uom::findOrFail($id);
        $uom->update(['is_active' => false]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'DEACTIVATE',
            'record_table' => 'uom',
            'record_id' => $uom->uom_id,
            'details_json' => ['code' => $uom->uom_code, 'name' => $uom->uom_name],
            'ip_address' => request()->ip(),
        ]);

        $this->showDeleteUomModal = false;
        $this->uomToDeleteId = null;

        session()->flash('message', "UOM '{$uom->uom_code}' has been deactivated.");
        $this->dispatch('toast', message: "UOM '{$uom->uom_code}' deactivated.", type: 'success');
    }

    public function toggleUomStatus(int $id): void
    {
        $this->checkPermission('EDIT');
        $uom = Uom::findOrFail($id);
        $uom->update(['is_active' => ! $uom->is_active]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => $uom->is_active ? 'ACTIVATE' : 'DEACTIVATE',
            'record_table' => 'uom',
            'record_id' => $uom->uom_id,
            'details_json' => ['code' => $uom->uom_code, 'is_active' => $uom->is_active],
            'ip_address' => request()->ip(),
        ]);

        $statusText = $uom->is_active ? 'activated' : 'deactivated';
        session()->flash('message', "UOM '{$uom->uom_code}' {$statusText}.");
    }

    public function clearUomFilters(): void
    {
        $this->search = '';
        $this->typeFilter = '';
        $this->statusFilter = '';
        $this->resetPage();
    }

    // =========================================================================
    // Conversions Actions (Tab B)
    // =========================================================================

    public function openCreateConvModal(): void
    {
        $this->checkPermission('CREATE');
        $this->reset(['conversion_id', 'product_id', 'from_uom_id', 'to_uom_id', 'conversion_factor', 'also_create_reverse']);
        $this->conv_is_active = true;
        $this->resetValidation();
        $this->showConvModal = true;
    }

    public function editConversion(int $id): void
    {
        $this->checkPermission('EDIT');
        $conv = UomConversion::findOrFail($id);
        $this->conversion_id = $conv->conversion_id;
        $this->product_id = $conv->product_id ? (string) $conv->product_id : null;
        $this->from_uom_id = (string) $conv->from_uom_id;
        $this->to_uom_id = (string) $conv->to_uom_id;
        $this->conversion_factor = (float) $conv->conversion_factor;
        $this->conv_is_active = (bool) $conv->is_active;
        $this->also_create_reverse = false;
        $this->resetValidation();
        $this->showConvModal = true;
    }

    public function saveConversion(): void
    {
        $isEdit = ! empty($this->conversion_id);
        $this->checkPermission($isEdit ? 'EDIT' : 'CREATE');

        $this->validate([
            'product_id' => 'nullable|exists:products,product_id',
            'from_uom_id' => 'required|exists:uom,uom_id',
            'to_uom_id' => 'required|exists:uom,uom_id|different:from_uom_id',
            'conversion_factor' => 'required|numeric|gt:0|max:999999.999999',
            'conv_is_active' => 'boolean',
        ], [
            'to_uom_id.different' => 'From UOM and To UOM must be different measurement units.',
            'conversion_factor.gt' => 'The conversion multiplier must be greater than zero.',
        ]);

        $fromUom = Uom::find($this->from_uom_id);
        if ($fromUom && strtoupper($fromUom->uom_code) === 'CTN') {
            $factor = (float)$this->conversion_factor;
            if (floor($factor) != $factor || $factor < 1) {
                $this->addError('conversion_factor', 'Conversions from Carton (CTN) must be a positive whole number (e.g. 12, 24).');
                return;
            }
        }

        $prodId = ! empty($this->product_id) ? (int) $this->product_id : null;

        // Check duplicate combination
        $duplicateQuery = UomConversion::where('from_uom_id', $this->from_uom_id)
            ->where('to_uom_id', $this->to_uom_id)
            ->where(function ($q) use ($prodId) {
                if ($prodId === null) {
                    $q->whereNull('product_id');
                } else {
                    $q->where('product_id', $prodId);
                }
            })
            ->when($this->conversion_id, fn ($q) => $q->where('conversion_id', '!=', $this->conversion_id));

        if ($duplicateQuery->exists()) {
            $this->addError('from_uom_id', 'A conversion rule between these units for this scope already exists.');
            return;
        }

        DB::transaction(function () use ($prodId, $isEdit) {
            $conv = UomConversion::updateOrCreate(
                ['conversion_id' => $this->conversion_id],
                [
                    'product_id' => $prodId,
                    'from_uom_id' => $this->from_uom_id,
                    'to_uom_id' => $this->to_uom_id,
                    'conversion_factor' => $this->conversion_factor,
                    'is_active' => (bool) $this->conv_is_active,
                ]
            );

            // Auto-create reverse conversion if requested
            if ($this->also_create_reverse && (float) $this->conversion_factor > 0) {
                $reverseFactor = round(1.0 / (float) $this->conversion_factor, 6);

                $existingRev = UomConversion::where('from_uom_id', $this->to_uom_id)
                    ->where('to_uom_id', $this->from_uom_id)
                    ->where(function ($q) use ($prodId) {
                        if ($prodId === null) {
                            $q->whereNull('product_id');
                        } else {
                            $q->where('product_id', $prodId);
                        }
                    })
                    ->first();

                if (! $existingRev) {
                    UomConversion::create([
                        'product_id' => $prodId,
                        'from_uom_id' => $this->to_uom_id,
                        'to_uom_id' => $this->from_uom_id,
                        'conversion_factor' => $reverseFactor,
                        'is_active' => (bool) $this->conv_is_active,
                    ]);
                }
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Master Data',
                'action' => $isEdit ? 'UPDATE' : 'CREATE',
                'record_table' => 'uom_conversions',
                'record_id' => $conv->conversion_id,
                'details_json' => [
                    'product_id' => $prodId,
                    'from_uom_id' => $this->from_uom_id,
                    'to_uom_id' => $this->to_uom_id,
                    'conversion_factor' => $this->conversion_factor,
                    'reverse_created' => (bool) $this->also_create_reverse,
                ],
                'ip_address' => request()->ip(),
            ]);
        });

        $this->showConvModal = false;
        session()->flash('message', $isEdit ? 'UOM conversion rule updated successfully.' : 'UOM conversion rule saved successfully.');
        $this->dispatch('toast', message: 'UOM conversion saved successfully.', type: 'success');
    }

    public function confirmDeleteConversion(int $id): void
    {
        $this->checkPermission('DELETE');
        $conv = UomConversion::with(['fromUom', 'toUom'])->findOrFail($id);
        $this->convToDeleteId = $conv->conversion_id;
        $this->convToDeleteDesc = "1 {$conv->fromUom?->uom_code} = {$conv->conversion_factor} {$conv->toUom?->uom_code}";
        $this->showDeleteConvModal = true;
    }

    public function executeDeleteConversion(): void
    {
        $this->checkPermission('DELETE');
        if (! $this->convToDeleteId) {
            return;
        }

        $conv = UomConversion::findOrFail($this->convToDeleteId);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'DELETE',
            'record_table' => 'uom_conversions',
            'record_id' => $conv->conversion_id,
            'details_json' => [
                'from' => $conv->from_uom_id,
                'to' => $conv->to_uom_id,
                'factor' => $conv->conversion_factor,
            ],
            'ip_address' => request()->ip(),
        ]);

        $conv->delete();
        $this->showDeleteConvModal = false;
        $this->convToDeleteId = null;

        session()->flash('message', 'UOM conversion rule deleted successfully.');
        $this->dispatch('toast', message: 'Conversion rule deleted successfully.', type: 'warning');
    }

    public function toggleConvStatus(int $id): void
    {
        $this->checkPermission('EDIT');
        $conv = UomConversion::findOrFail($id);
        $conv->update(['is_active' => ! $conv->is_active]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => $conv->is_active ? 'ACTIVATE' : 'DEACTIVATE',
            'record_table' => 'uom_conversions',
            'record_id' => $conv->conversion_id,
            'details_json' => ['is_active' => $conv->is_active],
            'ip_address' => request()->ip(),
        ]);

        $statusText = $conv->is_active ? 'activated' : 'deactivated';
        session()->flash('message', "Conversion rule {$statusText}.");
    }

    public function clearConvFilters(): void
    {
        $this->convSearch = '';
        $this->convProductFilter = '';
        $this->convStatusFilter = '';
        $this->resetPage('convPage');
    }
}
