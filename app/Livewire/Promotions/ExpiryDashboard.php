<?php

namespace App\Livewire\Promotions;

use App\Exports\Promotions\ExpiryReportExport;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Company;
use App\Models\ProductCategory;
use App\Models\StockBatch;
use App\Models\Warehouse;
use App\Services\ExpiryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class ExpiryDashboard extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $branch_id = '';
    public string $warehouse_id = '';
    public string $category_id = '';
    public string $brand_id = '';
    public string $status = '';
    public string $search = '';

    // Settings (for users with EDIT permission)
    public int $warning_days = 90;
    public int $critical_days = 30;

    // Plan Action Modal State
    public bool $showActionModal = false;
    #[Locked]
    public ?int $selected_batch_id = null;
    public ?string $selected_batch_number = '';
    public ?string $selected_product_name = '';
    public string $action_type = '';
    public string $action_note = '';

    public function mount(ExpiryService $expiryService): void
    {
        $this->warning_days = $expiryService->getWarningDays();
        $this->critical_days = $expiryService->getCriticalDays();
    }

    public int $perPage = 15;

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingBranchId(): void { $this->resetPage(); }
    public function updatingWarehouseId(): void { $this->resetPage(); }
    public function updatingCategoryId(): void { $this->resetPage(); }
    public function updatingBrandId(): void { $this->resetPage(); }
    public function updatingStatus(): void { $this->resetPage(); }

    public function clearFilters(): void
    {
        $this->branch_id = '';
        $this->warehouse_id = '';
        $this->category_id = '';
        $this->brand_id = '';
        $this->status = '';
        $this->search = '';
        $this->resetPage();
    }

    public function saveSettings(ExpiryService $expiryService): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Promotions & Expiry Management', 'EDIT')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to edit expiry settings.');
            return;
        }

        if ($this->warning_days < 1 || $this->critical_days < 1) {
            throw ValidationException::withMessages([
                'critical_days' => 'Threshold days must be at least 1.',
            ]);
        }

        if ($this->critical_days >= $this->warning_days) {
            throw ValidationException::withMessages([
                'critical_days' => 'Critical threshold days must be strictly less than warning days.',
            ]);
        }

        $expiryService->updateSettings($this->warning_days, $this->critical_days);

        $this->dispatch('notify', type: 'success', message: 'Expiry threshold settings updated successfully.');
    }

    public function openPlanActionModal(int $batchId): void
    {
        $batch = StockBatch::with('product')->findOrFail($batchId);

        $this->selected_batch_id = $batch->batch_id;
        $this->selected_batch_number = $batch->batch_number;
        $this->selected_product_name = $batch->product?->product_name;
        $this->action_type = $batch->expiry_action ?? 'DISCOUNT_PLANNED';
        $this->action_note = $batch->expiry_action_note ?? '';
        $this->showActionModal = true;
    }

    public function closePlanActionModal(): void
    {
        $this->showActionModal = false;
        $this->selected_batch_id = null;
        $this->selected_batch_number = '';
        $this->selected_product_name = '';
        $this->action_type = '';
        $this->action_note = '';
    }

    public function saveAction(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Promotions & Expiry Management', 'EDIT')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to plan expiry actions.');
            return;
        }

        $this->validate([
            'action_type' => 'required|in:DISCOUNT_PLANNED,TRANSFER_PLANNED,DISPOSAL_PLANNED',
            'action_note' => 'nullable|string|max:1000',
        ]);

        $batch = StockBatch::findOrFail($this->selected_batch_id);
        $batch->update([
            'expiry_action' => $this->action_type,
            'expiry_action_note' => $this->action_note,
            'expiry_action_by' => $user->user_id,
            'expiry_action_at' => now(),
        ]);

        $this->closePlanActionModal();
        $this->dispatch('notify', type: 'success', message: 'Action plan updated successfully.');
    }

    protected function filteredRows(ExpiryService $expiryService): Collection
    {
        return $expiryService->rows([
            'branch_id' => $this->branch_id ?: null,
            'warehouse_id' => $this->warehouse_id ?: null,
            'category_id' => $this->category_id ?: null,
            'brand_id' => $this->brand_id ?: null,
            'status' => $this->status ?: null,
            'search' => $this->search ?: null,
        ]);
    }

    protected function filtersSummary(): string
    {
        $parts = [];

        if ($this->branch_id) {
            $branchName = Branch::where('branch_id', (int) $this->branch_id)->value('branch_name');
            $parts[] = 'Branch: ' . ($branchName ?: ('#' . $this->branch_id));
        }

        if ($this->warehouse_id) {
            $warehouseName = Warehouse::where('warehouse_id', (int) $this->warehouse_id)->value('warehouse_name');
            $parts[] = 'Warehouse: ' . ($warehouseName ?: ('#' . $this->warehouse_id));
        }

        if ($this->category_id) {
            $categoryName = ProductCategory::where('category_id', (int) $this->category_id)->value('category_name');
            $parts[] = 'Category: ' . ($categoryName ?: ('#' . $this->category_id));
        }

        if ($this->brand_id) {
            $brandName = Brand::where('brand_id', (int) $this->brand_id)->value('brand_name');
            $parts[] = 'Brand: ' . ($brandName ?: ('#' . $this->brand_id));
        }

        if ($this->status) {
            $parts[] = 'Status: ' . $this->status;
        }

        if (trim($this->search) !== '') {
            $parts[] = 'Search: "' . trim($this->search) . '"';
        }

        return empty($parts) ? 'All Branches | All Categories | All Expiry Risk Statuses' : implode(' | ', $parts);
    }

    /**
     * @return array{companyName: string, logoDataUri: ?string, companyAddress: ?string}
     */
    protected function resolveCompanyHeader(): array
    {
        $company = Company::first();
        $companyName = $company?->company_name ?: config('app.name', 'RMSC ERP');

        $candidates = [];
        if ($company && ! empty($company->logo_path)) {
            $rel = ltrim((string) $company->logo_path, '/');
            $candidates[] = public_path($rel);
            $candidates[] = storage_path('app/public/' . $rel);
            if (str_starts_with($rel, 'storage/')) {
                $candidates[] = storage_path('app/public/' . substr($rel, strlen('storage/')));
            }
        }
        $candidates[] = public_path('images/rmsc-logo-mark-square.png');

        $logoDataUri = null;
        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path) && is_readable($path)) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                $mime = match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    default => 'image/png',
                };
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $logoDataUri = "data:{$mime};base64," . base64_encode($raw);
                    break;
                }
            }
        }

        return [
            'companyName' => $companyName,
            'logoDataUri' => $logoDataUri,
            'companyAddress' => $company?->address,
        ];
    }

    private const PDF_ROW_LIMIT = 400;

    public function exportPdf(ExpiryService $expiryService)
    {
        $allRows = $this->filteredRows($expiryService)->sortBy([
            fn ($a, $b) => ([
                'EXPIRED' => 0,
                'CRITICAL' => 1,
                'WARNING' => 2,
                'OK' => 3,
                'NONE' => 4,
            ][$a->status] ?? 5) <=> ([
                'EXPIRED' => 0,
                'CRITICAL' => 1,
                'WARNING' => 2,
                'OK' => 3,
                'NONE' => 4,
            ][$b->status] ?? 5),
            fn ($a, $b) => ($a->days_left ?? PHP_INT_MAX) <=> ($b->days_left ?? PHP_INT_MAX),
        ])->values();

        $summary = [
            'expired_count' => $allRows->where('status', 'EXPIRED')->count(),
            'critical_count' => $allRows->where('status', 'CRITICAL')->count(),
            'warning_count' => $allRows->where('status', 'WARNING')->count(),
        ];

        $totalMatching = $allRows->count();
        $isTruncated = $totalMatching > self::PDF_ROW_LIMIT;
        $pdfRows = $isTruncated ? $allRows->take(self::PDF_ROW_LIMIT) : $allRows;

        $totalQty = (float) $allRows->sum(fn ($row) => (float) ($row->quantity_on_hand ?? 0));
        $totalValue = (float) $allRows->sum(fn ($row) => (float) ($row->value ?? 0));
        $shownQty = $isTruncated ? (float) $pdfRows->sum(fn ($row) => (float) ($row->quantity_on_hand ?? 0)) : $totalQty;
        $shownValue = $isTruncated ? (float) $pdfRows->sum(fn ($row) => (float) ($row->value ?? 0)) : $totalValue;

        $header = $this->resolveCompanyHeader();
        $fileName = 'expiry_report_' . now()->format('Ymd_His') . '.pdf';

        $pdf = Pdf::loadView('promotions.pdf.expiry-report', array_merge($header, [
            'title' => 'Near-Expiry Alerts & Expiry Management',
            'asOfDate' => now()->format('d M Y'),
            'generatedBy' => auth()->user()?->full_name ?: auth()->user()?->name ?: 'System',
            'generatedAt' => now()->format('d M Y, H:i'),
            'filtersSummary' => $this->filtersSummary(),
            'summary' => $summary,
            'criticalDays' => $expiryService->getCriticalDays(),
            'warningDays' => $expiryService->getWarningDays(),
            'rows' => $pdfRows,
            'totalMatching' => $totalMatching,
            'pdfLimit' => self::PDF_ROW_LIMIT,
            'isTruncated' => $isTruncated,
            'shownQty' => $shownQty,
            'shownValue' => $shownValue,
            'totalQty' => $totalQty,
            'totalValue' => $totalValue,
        ]))->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $fileName, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function exportExcel(ExpiryService $expiryService)
    {
        $rows = $this->filteredRows($expiryService);
        $fileName = 'expiry_report_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(
            new ExpiryReportExport($rows, $this->filtersSummary(), now()->format('d M Y, H:i')),
            $fileName
        );
    }

    public function exportCsv(ExpiryService $expiryService)
    {
        $rows = $this->filteredRows($expiryService);

        $fileName = 'expiry_report_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Batch Number',
                'Product SKU',
                'Product Name',
                'Category',
                'Brand',
                'Branch',
                'Warehouse',
                'On Hand Quantity',
                'Cost Per Unit (OMR)',
                'Value at Risk (OMR)',
                'Expiry Date',
                'Days Left',
                'Status',
                'Action Planned',
                'Action Note',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->batch_number,
                    $row->product?->sku_code,
                    $row->product?->product_name,
                    $row->category?->category_name,
                    $row->brand?->brand_name,
                    $row->branch?->branch_name,
                    $row->warehouse?->warehouse_name,
                    number_format((float) $row->quantity_on_hand, 0, '.', ''),
                    number_format((float) ($row->cost_per_unit ?? 0), 3, '.', ''),
                    number_format((float) $row->value, 3, '.', ''),
                    $row->expiry_date ? Carbon::parse($row->expiry_date)->format('Y-m-d') : 'N/A',
                    $row->days_left ?? 'N/A',
                    $row->status,
                    $row->action ?? 'None',
                    $row->action_note ?? '',
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    public function render(ExpiryService $expiryService)
    {
        $summary = $expiryService->summary(
            $this->branch_id ? (int) $this->branch_id : null,
            $this->warehouse_id ? (int) $this->warehouse_id : null
        );

        $rows = $this->filteredRows($expiryService);

        $currentPage = $this->getPage();
        $total = $rows->count();
        $items = $rows->forPage($currentPage, $this->perPage)->values();

        $paginatedRows = new LengthAwarePaginator(
            $items,
            $total,
            $this->perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();
        $warehouses = Warehouse::where('is_active', true)
            ->when($this->branch_id, fn ($q) => $q->where('branch_id', $this->branch_id))
            ->orderBy('warehouse_name')
            ->get();
        $categories = ProductCategory::orderBy('category_name')->get();
        $brands = Brand::orderBy('brand_name')->get();

        $canEdit = auth()->user()?->hasPermission('Promotions & Expiry Management', 'EDIT') ?? false;

        return view('livewire.promotions.expiry-dashboard', [
            'summary' => $summary,
            'rows' => $paginatedRows,
            'branches' => $branches,
            'warehouses' => $warehouses,
            'categories' => $categories,
            'brands' => $brands,
            'canEdit' => $canEdit,
        ])->layout('layouts.app');
    }
}
