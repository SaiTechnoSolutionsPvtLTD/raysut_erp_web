<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Services\ArLedgerService;
use App\Services\CreditService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Component;

class CustomerLedger extends Component
{
    use AuthorizesRequests;

    public ?int $customer_id = null;
    public string $branch_filter = '';
    public string $sortDirection = 'desc';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        $requestedCustomerId = request()->integer('customer_id');
        if ($requestedCustomerId > 0 && Customer::where('customer_id', $requestedCustomerId)->exists()) {
            $this->customer_id = $requestedCustomerId;
        }
    }

    public function selectCustomer(?int $customerId): void
    {
        $this->customer_id = $customerId ?: null;
        $this->resetValidation('customer_id');
    }

    public function setSortDirection(string $direction): void
    {
        $this->sortDirection = strtolower($direction) === 'asc' ? 'asc' : 'desc';
    }

    public function toggleSortDirection(): void
    {
        $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
    }

    public function clearFilters(): void
    {
        $this->customer_id = null;
        $this->branch_filter = '';
        $this->sortDirection = 'desc';
        $this->resetValidation();
    }

    public function getCustomersProperty(): Collection
    {
        return Customer::query()
            ->orderBy('customer_name')
            ->get([
                'customer_id',
                'customer_code',
                'customer_name',
                'customer_type',
                'customer_segment',
                'credit_status',
                'is_active',
            ]);
    }

    public function getSelectedCustomerProperty(): ?Customer
    {
        if (! $this->customer_id) {
            return null;
        }

        return Customer::with(['paymentTerm', 'creditTerms'])->find($this->customer_id);
    }

    public function render(ArLedgerService $arLedgerService, CreditService $creditService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $user = auth()->user();
        $isHq = $user && ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'));

        $branches = $isHq
            ? Branch::where('is_active', true)->orderBy('branch_name')->get(['branch_id', 'branch_code', 'branch_name'])
            : ($user?->branches ?? collect());

        $branchIds = $arLedgerService->resolveAccessibleBranchIds(
            $user,
            $this->branch_filter !== '' ? (int) $this->branch_filter : null
        );

        $customer = $this->selectedCustomer;
        $creditSummary = null;
        $ledgerBalance = 0.0;
        $outstandingInvoices = collect();
        $statement = ['rows' => [], 'closing_balance' => 0.0, 'total_debit' => 0.0, 'total_credit' => 0.0];
        $paymentTermsLabel = null;

        if ($customer) {
            $creditSummary = $creditService->check($customer, 0.0);
            $ledgerBalance = $arLedgerService->customerBalance((int) $customer->customer_id, $branchIds);
            $outstandingInvoices = $arLedgerService->outstandingInvoices((int) $customer->customer_id, $branchIds);
            $statement = $arLedgerService->statement((int) $customer->customer_id, $branchIds);

            $isDesc = $this->sortDirection !== 'asc';
            $outstandingInvoices = $isDesc
                ? $outstandingInvoices->sortByDesc(fn ($row) => ($row['invoice_date'] ?? '') . '|' . ($row['invoice_no'] ?? ''))->values()
                : $outstandingInvoices->sortBy(fn ($row) => ($row['invoice_date'] ?? '') . '|' . ($row['invoice_no'] ?? ''))->values();

            if ($isDesc && ! empty($statement['rows'])) {
                $statement['rows'] = array_reverse($statement['rows']);
            }

            $termsDays = $customer->getEffectivePaymentTermsDays();
            $termName = $customer->paymentTerm?->term_name;
            $paymentTermsLabel = $termName ? "{$termName} ({$termsDays} days)" : "{$termsDays} days";
        }

        return view('livewire.finance.customer-ledger', [
            'customers' => $this->customers,
            'selectedCustomer' => $customer,
            'creditSummary' => $creditSummary,
            'ledgerBalance' => $ledgerBalance,
            'outstandingInvoices' => $outstandingInvoices,
            'statement' => $statement,
            'paymentTermsLabel' => $paymentTermsLabel,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
