<?php

namespace App\Livewire\MasterData;

use App\Models\Currency;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class SupplierManagement extends Component
{
    use WithPagination;

    public $search = '';
    public $country_filter = '';
    public $status_filter = '';

    public $showModal = false;
    public $isEdit = false;
    public $supplier_id;

    public $supplier_code;
    public $supplier_name;
    public $country;
    public $custom_country_name = '';
    public $isCustomCountry = false;
    public $currency_code = 'OMR';
    public $payment_terms_days = 30;
    public $import_license_no;
    public $is_active = true;

    // Delete Modal state
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = '';
    public int $itemToDeleteId = 0;
    public string $itemToDeleteName = '';

    public static array $countryCurrencyMap = [
        'oman' => 'OMR',
        'united kingdom' => 'GBP',
        'uk' => 'GBP',
        'great britain' => 'GBP',
        'england' => 'GBP',
        'scotland' => 'GBP',
        'wales' => 'GBP',
        'northern ireland' => 'GBP',
        'france' => 'EUR',
        'netherlands' => 'EUR',
        'holland' => 'EUR',
        'germany' => 'EUR',
        'ireland' => 'EUR',
        'italy' => 'EUR',
        'spain' => 'EUR',
        'portugal' => 'EUR',
        'belgium' => 'EUR',
        'austria' => 'EUR',
        'greece' => 'EUR',
        'finland' => 'EUR',
        'cyprus' => 'EUR',
        'estonia' => 'EUR',
        'latvia' => 'EUR',
        'lithuania' => 'EUR',
        'luxembourg' => 'EUR',
        'malta' => 'EUR',
        'slovakia' => 'EUR',
        'slovenia' => 'EUR',
        'croatia' => 'EUR',
        'united states' => 'USD',
        'united states of america' => 'USD',
        'usa' => 'USD',
        'us' => 'USD',
        'united arab emirates' => 'AED',
        'uae' => 'AED',
        'dubai' => 'AED',
        'australia' => 'AUD',
        'japan' => 'JPY',
        'mexico' => 'MXN',
        'south africa' => 'ZAR',
        'india' => 'INR',
        'canada' => 'CAD',
        'switzerland' => 'CHF',
        'china' => 'CNY',
        'singapore' => 'SGD',
        'new zealand' => 'NZD',
        'saudi arabia' => 'SAR',
        'ksa' => 'SAR',
        'qatar' => 'QAR',
        'kuwait' => 'KWD',
        'bahrain' => 'BHD',
        'sweden' => 'SEK',
        'norway' => 'NOK',
        'denmark' => 'DKK',
        'poland' => 'PLN',
        'turkey' => 'TRY',
        'türkiye' => 'TRY',
        'thailand' => 'THB',
        'south korea' => 'KRW',
        'korea' => 'KRW',
        'brazil' => 'BRL',
        'chile' => 'CLP',
        'argentina' => 'ARS',
        'georgia' => 'GEL',
        'russia' => 'RUB',
        'egypt' => 'EGP',
        'jordan' => 'JOD',
        'lebanon' => 'LBP',
        'malaysia' => 'MYR',
        'indonesia' => 'IDR',
        'philippines' => 'PHP',
        'vietnam' => 'VND',
        'hong kong' => 'HKD',
        'taiwan' => 'TWD',
        'czech republic' => 'CZK',
        'czechia' => 'CZK',
        'hungary' => 'HUF',
        'romania' => 'RON',
        'bulgaria' => 'BGN',
        'sri lanka' => 'LKR',
        'pakistan' => 'PKR',
        'bangladesh' => 'BDT',
    ];

    public function getCurrencyForCountry(?string $country): ?string
    {
        if (!$country) {
            return null;
        }
        $key = strtolower(trim($country));
        return self::$countryCurrencyMap[$key] ?? null;
    }

    public function updatedCountry($value): void
    {
        $this->isCustomCountry = ($value === 'ADD_NEW');
        if ($this->isCustomCountry) {
            $this->custom_country_name = '';
        } else {
            $currency = $this->getCurrencyForCountry($value);
            if ($currency) {
                $this->currency_code = $currency;
            }
        }
    }

    public function updatedCustomCountryName($value): void
    {
        $currency = $this->getCurrencyForCountry($value);
        if ($currency) {
            $this->currency_code = $currency;
        }
    }

    protected function generateSupplierCode(): string
    {
        $nextId = (Supplier::max('supplier_id') ?? 0) + 1;
        do {
            $code = 'SUP-' . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);
            $exists = Supplier::where('supplier_code', $code)->exists();
            if ($exists) {
                $nextId++;
            }
        } while ($exists);

        return $code;
    }

    public function openCreateModal(): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to CREATE suppliers.');
        }

        $this->resetValidation();
        $this->reset([
            'supplier_id', 'supplier_name', 'country', 'custom_country_name', 'isCustomCountry', 'import_license_no'
        ]);
        $this->supplier_code = $this->generateSupplierCode();
        $this->currency_code = 'OMR';
        $this->payment_terms_days = 30;
        $this->is_active = true;
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function editSupplier($id): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT suppliers.');
        }

        $this->resetValidation();
        $supplier = Supplier::findOrFail($id);
        $this->supplier_id = $supplier->supplier_id;
        $this->supplier_code = $supplier->supplier_code;
        $this->supplier_name = $supplier->supplier_name;
        $this->country = $supplier->country;
        $this->custom_country_name = '';
        $this->isCustomCountry = false;
        $this->currency_code = $supplier->currency_code ?? 'OMR';
        $this->payment_terms_days = $supplier->payment_terms_days ?? 30;
        $this->import_license_no = $supplier->import_license_no;
        $this->is_active = (bool)$supplier->is_active;

        $this->isEdit = true;
        $this->showModal = true;
    }

    public function saveSupplier(): void
    {
        $requiredAction = $this->supplier_id ? 'EDIT' : 'CREATE';
        if (! auth()->user()?->hasPermission('Master Data', $requiredAction)) {
            abort(403, "Unauthorized action: You do not have permission to {$requiredAction} suppliers.");
        }

        if (!$this->supplier_id && empty($this->supplier_code)) {
            $this->supplier_code = $this->generateSupplierCode();
        }

        $isCustom = ($this->country === 'ADD_NEW' || $this->isCustomCountry);
        $this->supplier_code = strtoupper(trim((string) $this->supplier_code));
        $this->supplier_name = trim((string) $this->supplier_name);
        $this->currency_code = strtoupper(trim((string) $this->currency_code));
        $trimmedLicense = trim((string) ($this->import_license_no ?? ''));
        $this->import_license_no = $trimmedLicense === '' ? null : $trimmedLicense;

        if ($isCustom) {
            $this->custom_country_name = trim((string) $this->custom_country_name);
        } else {
            $this->country = trim((string) ($this->country ?? ''));
        }

        $rules = [
            'supplier_code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('suppliers', 'supplier_code')->ignore($this->supplier_id, 'supplier_id'),
            ],
            'supplier_name' => ['required', 'string', 'max:150', 'regex:/^[^\p{N}]+$/u'],
            'country' => $isCustom ? ['required', 'string', 'max:60'] : ['required', 'string', 'max:60'],
            'currency_code' => [
                'required',
                'string',
                'size:3',
                Rule::exists('currencies', 'currency_code')->where('is_active', true),
            ],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'import_license_no' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('suppliers', 'import_license_no')->ignore($this->supplier_id, 'supplier_id'),
            ],
            'is_active' => ['boolean'],
        ];

        if ($isCustom) {
            $rules['custom_country_name'] = ['required', 'string', 'max:60'];
        }

        $this->validate($rules, [
            'supplier_code.required' => 'Supplier code is required.',
            'supplier_code.unique' => 'This supplier code is already in use.',
            'supplier_name.required' => 'Supplier name is required.',
            'supplier_name.regex' => 'Supplier name cannot contain numbers.',
            'country.required' => 'Country of origin is required.',
            'custom_country_name.required' => 'Please enter the new country name.',
            'currency_code.required' => 'Please select a billing currency.',
            'currency_code.exists' => 'Selected currency is invalid or inactive.',
            'payment_terms_days.required' => 'Payment terms (days) are required.',
            'payment_terms_days.integer' => 'Payment terms must be a whole number of days.',
            'payment_terms_days.min' => 'Payment terms cannot be negative.',
            'payment_terms_days.max' => 'Payment terms cannot exceed 365 days.',
            'import_license_no.unique' => 'This import license number is already assigned to another supplier.',
        ]);

        $finalCountry = $isCustom ? $this->custom_country_name : $this->country;
        $this->country = $finalCountry;

        Supplier::updateOrCreate(
            ['supplier_id' => $this->supplier_id],
            [
                'supplier_code' => $this->supplier_code,
                'supplier_name' => $this->supplier_name,
                'country' => $finalCountry,
                'currency_code' => $this->currency_code,
                'payment_terms_days' => (int)$this->payment_terms_days,
                'import_license_no' => $this->import_license_no,
                'is_active' => $this->is_active,
            ]
        );

        session()->flash('message', $this->isEdit ? 'Supplier updated successfully.' : 'Supplier created successfully.');
        $this->dispatch('notify', type: 'success', title: 'Supplier Saved', message: 'Supplier ' . ($this->isEdit ? 'updated' : 'created') . ' successfully.');
        $this->showModal = false;
    }

    public function confirmDeleteSupplier(int $id, string $name): void
    {
        $this->itemToDeleteType = 'Supplier';
        $this->itemToDeleteId = $id;
        $this->itemToDeleteName = $name;
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        $this->showItemDeleteModal = false;
        if ($this->itemToDeleteType === 'Supplier') {
            $this->deleteSupplier($this->itemToDeleteId);
        }
        $this->reset(['itemToDeleteType', 'itemToDeleteId', 'itemToDeleteName']);
    }

    public function deleteSupplier($id): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE suppliers.');
        }

        $supplier = Supplier::find($id);
        if ($supplier) {
            if (PurchaseOrder::where('supplier_id', $id)->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Supplier', message: "Cannot delete supplier '{$supplier->supplier_name}' because purchase orders are linked to it.");
                return;
            }

            try {
                $name = $supplier->supplier_name;
                $supplier->delete();
                $this->dispatch('notify', type: 'warning', title: 'Supplier Removed', message: "Supplier '{$name}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete Supplier', message: "Cannot delete supplier '{$supplier->supplier_name}' because it is referenced in purchasing or import records.");
            }
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'country_filter', 'status_filter']);
        $this->resetPage();
    }

    public function render()
    {
        $query = Supplier::withCount(['purchaseOrders', 'supplierProducts']);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('supplier_name', 'like', '%' . $this->search . '%')
                  ->orWhere('supplier_code', 'like', '%' . $this->search . '%')
                  ->orWhere('import_license_no', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->country_filter) {
            $query->where('country', $this->country_filter);
        }

        if ($this->status_filter !== '') {
            $query->where('is_active', $this->status_filter === 'active');
        }

        $existingCountries = Supplier::select('country')->distinct()->whereNotNull('country')->where('country', '!=', '')->pluck('country')->toArray();
        $defaultCountries = ['Oman', 'United Kingdom', 'Scotland', 'France', 'Netherlands', 'United States', 'United Arab Emirates', 'Ireland', 'Italy', 'Australia', 'Germany', 'Japan', 'Mexico', 'South Africa'];
        $allCountries = array_unique(array_merge($defaultCountries, $existingCountries));
        sort($allCountries);

        $currencies = Currency::active()
            ->orderByDesc('is_base')
            ->orderBy('currency_code')
            ->get(['currency_code', 'currency_name', 'symbol']);

        return view('livewire.master-data.supplier-management', [
            'suppliers' => $query->orderBy('supplier_id', 'desc')->paginate(10),
            'countries' => $existingCountries,
            'allCountries' => array_values($allCountries),
            'currencies' => $currencies,
        ])->layout('layouts.app');
    }
}
