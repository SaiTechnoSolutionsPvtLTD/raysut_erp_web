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

class ApAgeingReport extends Component
{
    use AuthorizesRequests;

    #[Url(except: 'summary')]
    public string $tab = 'summary';

    #[Url(except: '')]
    public string $as_of_date = '';

    #[Url(as: 'supplier_id', except: null)]
    public ?int $supplier_id = null;

    #[Url(except: '')]
    public string $branch_filter = '';

    public function mount(ApLedgerService $apLedger): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if (! in_array($this->tab, ['summary', 'detail'], true)) {
            $this->tab = 'summary';
        }

        if ($this->as_of_date === '') {
            $this->as_of_date = Carbon::today()->format('Y-m-d');
        }

        $accessible = $apLedger->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function setTab(string $tab): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->tab = $tab === 'detail' ? 'detail' : 'summary';
    }

    public function selectSupplier(?int $supplierId): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->supplier_id = $supplierId ?: null;
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->as_of_date = Carbon::today()->format('Y-m-d');
        $this->supplier_id = null;
        $this->branch_filter = '';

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
            ->get(['supplier_id', 'supplier_code', 'supplier_name', 'currency_code']);

        $selectedSupplier = $this->supplier_id
            ? Supplier::find($this->supplier_id)
            : null;

        $asOf = $this->as_of_date !== '' ? $this->as_of_date : Carbon::today();
        $report = $apLedger->ageing($asOf, $this->supplier_id, $branchIds);
        $detailReport = $this->tab === 'detail'
            ? $apLedger->ageingDetail($asOf, $this->supplier_id, $branchIds)
            : null;

        return view('livewire.finance.ap-ageing-report', [
            'report' => $report,
            'detailReport' => $detailReport,
            'suppliers' => $suppliers,
            'selectedSupplier' => $selectedSupplier,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
