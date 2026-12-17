<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Services\ApLedgerService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierLedger extends Component
{
    use AuthorizesRequests;

    #[Url(except: 'ledger')]
    public string $tab = 'ledger';

    #[Url(as: 'supplier_id', except: null)]
    public ?int $supplier_id = null;

    #[Url(except: '')]
    public string $branch_filter = '';

    public string $sortDirection = 'desc';

    public function mount(ApLedgerService $apLedger): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if (! in_array($this->tab, ['ledger', 'summary'], true)) {
            $this->tab = 'ledger';
        }

        $accessible = $apLedger->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function setTab(string $tab): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->tab = $tab === 'summary' ? 'summary' : 'ledger';
    }

    public function selectSupplier(?int $supplierId): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->supplier_id = $supplierId ?: null;
        if ($this->supplier_id) {
            $this->tab = 'ledger';
        }
    }

    public function setSortDirection(string $direction): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->sortDirection = strtolower($direction) === 'asc' ? 'asc' : 'desc';
    }

    public function toggleSortDirection(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->supplier_id = null;
        $this->branch_filter = '';
        $this->sortDirection = 'desc';

        $accessible = app(ApLedgerService::class)->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function render(ApLedgerService $apLedger)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $user = auth()->user();
        $allAccessible = $apLedger->resolveAccessibleBranchIds($user);
        $isHq = $allAccessible === null;

        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $apLedger->resolveAccessibleBranchIds($user, $requestedBranch);

        $branches = $isHq
            ? Branch::where('is_active', true)->orderBy('branch_name')->get()
            : Branch::whereIn('branch_id', $allAccessible ?? [])->where('is_active', true)->orderBy('branch_name')->get();

        $suppliers = Supplier::query()
            ->where(function ($q) {
                $q->where('is_active', true);
                if ($this->supplier_id) {
                    $q->orWhere('supplier_id', $this->supplier_id);
                }
            })
            ->orderBy('supplier_name')
            ->get(['supplier_id', 'supplier_code', 'supplier_name', 'country', 'currency_code', 'payment_terms_days', 'is_active']);

        $selectedSupplier = $this->supplier_id
            ? Supplier::find($this->supplier_id)
            : null;

        $outstandingBills = collect();
        $statement = [
            'rows' => collect(),
            'opening_balance' => 0.0,
            'total_debit' => 0.0,
            'total_credit' => 0.0,
            'closing_balance' => 0.0,
        ];
        $ledgerBalance = 0.0;
        $overdueTotal = 0.0;
        $paymentTermsLabel = '—';

        if ($selectedSupplier) {
            $outstandingBills = $apLedger->outstandingBills($selectedSupplier->supplier_id, $branchIds);
            $statement = $apLedger->statement($selectedSupplier->supplier_id, $branchIds);

            $isDesc = $this->sortDirection !== 'asc';
            $outstandingBills = $isDesc
                ? $outstandingBills->sortByDesc(fn ($row) => ($row['bill_date'] ?? '') . '|' . str_pad((string) ($row['bill_id'] ?? 0), 10, '0', STR_PAD_LEFT))->values()
                : $outstandingBills->sortBy(fn ($row) => ($row['bill_date'] ?? '') . '|' . str_pad((string) ($row['bill_id'] ?? 0), 10, '0', STR_PAD_LEFT))->values();

            if ($isDesc && $statement['rows']->isNotEmpty()) {
                $statement['rows'] = $statement['rows']->reverse()->values();
            }

            $ledgerBalance = $apLedger->supplierBalance($selectedSupplier->supplier_id, $branchIds);
            $ageing = $apLedger->ageing(Carbon::today(), $selectedSupplier->supplier_id, $branchIds);
            $overdueTotal = round(
                (float) ($ageing['totals']['days_1_30'] ?? 0)
                + (float) ($ageing['totals']['days_31_60'] ?? 0)
                + (float) ($ageing['totals']['days_60_plus'] ?? 0),
                3
            );
            $terms = (int) ($selectedSupplier->payment_terms_days ?? 0);
            $paymentTermsLabel = $terms > 0 ? "Net {$terms} days" : 'Immediate / Cash';
        }

        return view('livewire.finance.supplier-ledger', [
            'suppliers' => $suppliers,
            'selectedSupplier' => $selectedSupplier,
            'branches' => $branches,
            'isHq' => $isHq,
            'outstandingBills' => $outstandingBills,
            'statement' => $statement,
            'ledgerBalance' => $ledgerBalance,
            'overdueTotal' => $overdueTotal,
            'paymentTermsLabel' => $paymentTermsLabel,
            'balanceSummary' => $this->tab === 'summary' ? $apLedger->balanceSummary($branchIds) : null,
        ])->layout('layouts.app');
    }
}
