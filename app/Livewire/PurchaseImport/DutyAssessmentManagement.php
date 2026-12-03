<?php

namespace App\Livewire\PurchaseImport;

use App\Models\DutyAssessment;
use App\Models\DutyAssessmentItem;
use App\Models\ImportShipment;
use App\Models\LandedCostComponent;
use App\Models\User;
use App\Services\FinancePostingService;
use App\Services\LandedCostService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class DutyAssessmentManagement extends Component
{
    use WithPagination;

    // Filter properties
    public string $search = '';
    public string $date_from = '';
    public string $date_to = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $assessment_id = null;

    // Form fields (header-level)
    public string $shipment_id = '';
    public string $assessed_by = '';
    public string $assessed_date = '';
    public bool $is_legacy = false;         // true only on old assessments with no items

    // Per-product assessment lines (new assessments)
    public array $assessment_lines = [];    // each: product_id,product_name,sku_code,hs_code,cartons,loose_base,quantity_base,line_cif_value,duty_rate_percent,duty_amount,allocation_method,allocated_charges,line_landed_cost,landed_cost_per_base,landed_cost_per_carton,is_duty_free,...
    public bool $is_packing_manual = false;

    // Derived totals (readonly, displayed)
    public string $total_cif = '0.000';
    public string $total_duty = '0.000';
    public string $other_charges = '0.000';
    public string $total_landed_cost = '0.000';
    public string $effective_rate = '0.000';

    // Legacy-only fields (kept so old assessments still open)
    public string $cif_value = '0.000';
    public string $duty_rate_percent = '0.000';
    public string $duty_amount = '0.000';

    // Dynamic Landed Cost Components
    public array $cost_components = [];

    // Selected Shipment Info Banner
    public ?string $selected_shipment_info = null;

    // View Details Modal State
    public bool $showViewModal = false;
    public ?int $view_assessment_id = null;

    // Delete Confirmation Modal State
    public bool $showItemDeleteModal = false;
    public int $itemToDeleteId = 0;
    public string $itemToDeleteNumber = '';

    // Allocation methods dropdown
    public array $allocationMethods = [
        'BY_VALUE'  => 'By CIF Value (proportional)',
        'BY_QTY'    => 'By Quantity (base units)',
        'BY_CARTON' => 'By Carton Count',
    ];

    // Standard Charge Type Presets
    public array $standardChargeTypes = [
        'Bayan Port Handling & Demurrage',
        'Customs Clearance & Brokerage Fee',
        'Freight & Marine Transport',
        'Storage, Warehousing & Security',
        'Customs Inspection & Stamp Duty',
        'Other Cargo Administrative Fees',
        'Packing Charges',
    ];

    protected function rules(): array
    {
        return [
            'shipment_id'                              => 'required|exists:import_shipments,shipment_id',
            'assessed_date'                            => 'required|date',
            'cif_value'                                => 'numeric|min:0',
            'duty_rate_percent'                        => 'numeric|min:0|max:1000',
            'assessment_lines'                         => 'array',
            'assessment_lines.*.duty_rate_percent'     => 'numeric|min:0|max:1000',
            'assessment_lines.*.line_cif_value'        => 'numeric|min:0',
            'cost_components'                          => 'array',
            'cost_components.*.charge_type'            => 'required|string|max:100',
            'cost_components.*.amount'                 => 'required|numeric|min:0',
        ];
    }

    protected array $messages = [
        'shipment_id.required'                        => 'Please select an associated Import Shipment.',
        'assessed_date.required'                      => 'Please enter the assessment date.',
        'assessment_lines.*.duty_rate_percent.min'    => 'Duty rate cannot be negative.',
        'assessment_lines.*.duty_rate_percent.max'    => 'Duty rate cannot exceed 1000%.',
        'cost_components.*.charge_type.required'      => 'Charge type description is required.',
        'cost_components.*.amount.required'           => 'Amount is required for all components.',
    ];

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingDateFrom(): void { $this->resetPage(); }
    public function updatingDateTo(): void { $this->resetPage(); }

    public function clearFilters(): void
    {
        $this->search = $this->date_from = $this->date_to = '';
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->assessed_date = date('Y-m-d');
        $this->assessed_by   = (string) (Auth::id() ?? User::first()?->user_id ?? 1);
    }

    // -------------------------------------------------------------------------
    // Shipment selected -> load PO lines into assessment_lines
    // -------------------------------------------------------------------------
    public function updatedShipmentId($value): void
    {
        $this->selected_shipment_info = null;
        $this->assessment_lines       = [];
        $this->is_legacy              = false;

        if (! $value) {
            $this->recalculateTotals();
            return;
        }

        $shipment = ImportShipment::with(['purchaseOrder.supplier', 'purchaseOrder.items.product'])->find($value);
        if (! $shipment) return;

        $po = $shipment->purchaseOrder;
        $poNumber     = $po?->po_number ?? 'N/A';
        $supplierName = $po?->supplier?->supplier_name ?? 'N/A';
        $bayanRef     = $shipment->bayan_declaration_no
            ? "Bayan: {$shipment->bayan_declaration_no}"
            : "Port: {$shipment->port_of_entry}";

        $this->selected_shipment_info = "{$shipment->shipment_ref} • PO: {$poNumber} • Supplier: {$supplierName} • {$bayanRef}";

        /** @var LandedCostService $lcs */
        $lcs = app(LandedCostService::class);
        $this->assessment_lines = $lcs->buildLines($shipment);

        $this->recalculateTotals();
    }

    // -------------------------------------------------------------------------
    // Live recalculation when any line rate or component changes
    // -------------------------------------------------------------------------
    public function updated($property): void
    {
        if ($property === 'cif_value' || $property === 'duty_rate_percent') {
            $this->is_legacy = true;
            $this->recalculateTotals();
            return;
        }

        if (
            str_starts_with($property, 'assessment_lines')
            || str_starts_with($property, 'cost_components')
            || $property === 'is_packing_manual'
        ) {
            $this->recalculateTotals();
        }
    }

    public function recalculateTotals(): void
    {
        if ($this->is_legacy || count($this->assessment_lines) === 0) {
            $cif    = round((float) $this->cif_value, 3);
            $rate   = round((float) $this->duty_rate_percent, 3);
            $duty   = round($cif * $rate / 100, 3);
            $other  = round(collect($this->cost_components)->sum(fn ($c) => (float) ($c['amount'] ?? 0)), 3);
            $landed = round($cif + $duty + $other, 3);

            $this->cif_value         = number_format($cif, 3, '.', '');
            $this->duty_rate_percent = number_format($rate, 3, '.', '');
            $this->duty_amount       = number_format($duty, 3, '.', '');
            $this->total_cif         = $this->cif_value;
            $this->total_duty        = $this->duty_amount;
            $this->effective_rate    = $this->duty_rate_percent;
            $this->other_charges     = number_format($other, 3, '.', '');
            $this->total_landed_cost = number_format($landed, 3, '.', '');

            return;
        }

        /** @var LandedCostService $lcs */
        $lcs = app(LandedCostService::class);

        // Recompute line duty amounts
        foreach ($this->assessment_lines as $i => &$line) {
            $lineCif   = (float) ($line['line_cif_value'] ?? 0);
            $rate      = (float) ($line['duty_rate_percent'] ?? 0);
            $line['duty_amount'] = round($lineCif * $rate / 100, 3);
        }
        unset($line);

        // Auto packing
        $autoPackingComp = null;
        if (! $this->is_packing_manual && count($this->assessment_lines) > 0) {
            $packingAmt = $lcs->autoPackingCharge($this->assessment_lines);
            // Update or add auto packing row
            $found = false;
            foreach ($this->cost_components as $j => &$comp) {
                if ($comp['is_auto_packing'] ?? false) {
                    $comp['amount'] = number_format($packingAmt, 3, '.', '');
                    $found = true;
                    break;
                }
            }
            unset($comp);
            if (! $found && $packingAmt > 0) {
                $this->cost_components[] = [
                    'charge_type'       => 'Packing Charges (auto)',
                    'amount'            => number_format($packingAmt, 3, '.', ''),
                    'allocation_method' => 'BY_CARTON',
                    'is_auto_packing'   => true,
                ];
            }
        }

        // Allocate and compute
        $lcs->computeLandedCosts($this->assessment_lines, $this->cost_components);

        $totals = $lcs->totals($this->assessment_lines, $this->cost_components);

        $this->total_cif        = number_format($totals['total_cif'], 3, '.', '');
        $this->total_duty       = number_format($totals['total_duty'], 3, '.', '');
        $this->other_charges    = number_format($totals['other_charges'], 3, '.', '');
        $this->total_landed_cost = number_format($totals['total_landed'], 3, '.', '');
        $this->effective_rate   = number_format($totals['effective_rate'], 3, '.', '');

        // Legacy compat fields
        $this->cif_value        = $this->total_cif;
        $this->duty_rate_percent = $this->effective_rate;
        $this->duty_amount      = $this->total_duty;
    }

    public function applyRateToAllLines(float $rate): void
    {
        foreach ($this->assessment_lines as &$line) {
            if (! ($line['is_duty_free'] ?? false)) {
                $line['duty_rate_percent'] = $rate;
            }
        }
        unset($line);
        $this->recalculateTotals();
    }

    public function addCostComponent(string $defaultType = 'Bayan Port Handling & Demurrage'): void
    {
        $this->cost_components[] = [
            'charge_type'       => $defaultType,
            'amount'            => '0.000',
            'allocation_method' => 'BY_VALUE',
            'is_auto_packing'   => false,
        ];
        $this->recalculateTotals();
    }

    public function removeCostComponent(int $index): void
    {
        if (isset($this->cost_components[$index])) {
            array_splice($this->cost_components, $index, 1);
            $this->recalculateTotals();
        }
    }

    // -------------------------------------------------------------------------
    // Modal open / close
    // -------------------------------------------------------------------------
    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->isEdit             = false;
        $this->assessment_id      = null;
        $this->shipment_id        = '';
        $this->is_legacy          = false;
        $this->assessment_lines   = [];
        $this->is_packing_manual  = false;
        $this->assessed_date      = date('Y-m-d');
        $this->assessed_by        = (string) (Auth::id() ?? User::first()?->user_id ?? 1);
        $this->selected_shipment_info = null;

        $this->total_cif = $this->total_duty = $this->other_charges = $this->total_landed_cost = '0.000';
        $this->effective_rate = '0.000';
        $this->cif_value = $this->duty_rate_percent = $this->duty_amount = '0.000';

        $this->cost_components = [
            [
                'charge_type'       => 'Bayan Port Handling & Demurrage',
                'amount'            => '150.000',
                'allocation_method' => 'BY_VALUE',
                'is_auto_packing'   => false,
            ],
        ];

        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();
        $assessment = DutyAssessment::with(['shipment.purchaseOrder.supplier', 'landedCostComponents', 'items.product'])->find($id);
        if (! $assessment) return;

        $this->assessment_id  = $assessment->assessment_id;
        $this->isEdit         = true;
        $this->shipment_id    = (string) $assessment->shipment_id;
        $this->assessed_date  = $assessment->assessed_date ? $assessment->assessed_date->format('Y-m-d') : date('Y-m-d');
        $this->assessed_by    = (string) ($assessment->assessed_by ?? Auth::id() ?? 1);

        $shipment = $assessment->shipment;
        if ($shipment) {
            $po = $shipment->purchaseOrder;
            $this->selected_shipment_info = "{$shipment->shipment_ref} • PO: {$po?->po_number} • Supplier: {$po?->supplier?->supplier_name}";
        }

        // Legacy or new-style items
        if ($assessment->items->isEmpty()) {
            // Legacy: single-rate assessment
            $this->is_legacy          = true;
            $this->assessment_lines   = [];
            $this->cif_value          = number_format((float) $assessment->cif_value, 3, '.', '');
            $this->duty_rate_percent  = number_format((float) $assessment->duty_rate_percent, 3, '.', '');
            $this->duty_amount        = number_format((float) $assessment->duty_amount, 3, '.', '');
            $this->effective_rate     = $this->duty_rate_percent;
            $this->total_cif          = $this->cif_value;
            $this->total_duty         = $this->duty_amount;
            $this->other_charges      = number_format((float) $assessment->other_charges, 3, '.', '');
            $this->total_landed_cost  = number_format((float) $assessment->total_landed_cost, 3, '.', '');
        } else {
            $this->is_legacy = false;
            $this->assessment_lines = $assessment->items->map(function ($item) {
                $product = $item->product;
                return [
                    'product_id'               => $item->product_id,
                    'product_name'             => $product?->product_name ?? '',
                    'sku_code'                 => $product?->sku_code ?? '',
                    'hs_code'                  => $product?->hs_code ?? '',
                    'po_item_id'               => $item->po_item_id,
                    'entered_uom_id'           => $item->entered_uom_id,
                    'entered_quantity'         => $item->entered_quantity,
                    'conversion_factor'        => (float) $item->conversion_factor,
                    'quantity_base'            => $item->quantity_base,
                    'cartons'                  => $item->cartons,
                    'loose_base'               => $item->loose_base,
                    'line_cif_value'           => (float) $item->line_cif_value,
                    'duty_rate_percent'        => (float) $item->duty_rate_percent,
                    'duty_amount'              => (float) $item->duty_amount,
                    'allocation_method'        => $item->allocation_method ?? 'BY_VALUE',
                    'allocated_charges'        => (float) $item->allocated_charges,
                    'line_landed_cost'         => (float) $item->line_landed_cost,
                    'landed_cost_per_base'     => (float) $item->landed_cost_per_base,
                    'landed_cost_per_carton'   => (float) $item->landed_cost_per_carton,
                    'is_duty_free'             => (bool) ($product?->is_duty_free_eligible ?? false),
                    'packing_charge_per_carton'=> (float) ($product?->packing_charge_per_carton ?? 0),
                ];
            })->toArray();
        }

        $this->cost_components = $assessment->landedCostComponents->map(fn ($c) => [
            'charge_type'       => $c->charge_type,
            'amount'            => number_format((float) $c->amount, 3, '.', ''),
            'allocation_method' => $c->allocation_method ?? 'BY_VALUE',
            'is_auto_packing'   => (bool) ($c->is_auto_packing ?? false),
        ])->toArray();

        if (! $this->is_legacy) {
            $this->recalculateTotals();
        }
        $this->showModal = true;
    }

    // -------------------------------------------------------------------------
    // Save
    // -------------------------------------------------------------------------
    public function saveAssessment(): void
    {
        if (! $this->is_legacy && count($this->assessment_lines) === 0) {
            $this->addError('assessment_lines', 'Assessment must have at least one product line. Select a shipment first.');
            return;
        }

        $this->validate();

        $wasEdit = (bool) ($this->isEdit && $this->assessment_id);

        /** @var LandedCostService $lcs */
        $lcs = app(LandedCostService::class);

        $assessment = DB::transaction(function () use ($lcs) {
            $totals = $lcs->totals($this->assessment_lines, $this->cost_components);

            $data = [
                'shipment_id'      => (int) $this->shipment_id,
                'cif_value'        => $totals['total_cif'],
                'duty_rate_percent'=> $totals['effective_rate'],
                'duty_amount'      => $totals['total_duty'],
                'other_charges'    => $totals['other_charges'],
                'total_landed_cost'=> $totals['total_landed'],
                'assessed_by'      => (int) $this->assessed_by ?: null,
                'assessed_date'    => $this->assessed_date,
            ];

            // For legacy / header-mode assessments, compute from header CIF, rate, and components
            if ($this->is_legacy) {
                $this->recalculateTotals();
                $data['cif_value']         = round((float) $this->cif_value, 3);
                $data['duty_rate_percent'] = round((float) $this->duty_rate_percent, 3);
                $data['duty_amount']       = round((float) $this->duty_amount, 3);
                $data['other_charges']     = round((float) $this->other_charges, 3);
                $data['total_landed_cost'] = round((float) $this->total_landed_cost, 3);
            }

            if ($this->isEdit && $this->assessment_id) {
                $assessment = DutyAssessment::findOrFail($this->assessment_id);
                $assessment->update($data);
            } else {
                $assessment = DutyAssessment::create($data);
            }

            // Persist components
            LandedCostComponent::where('assessment_id', $assessment->assessment_id)->delete();
            foreach ($this->cost_components as $comp) {
                $amt = (float) ($comp['amount'] ?? 0);
                if ($amt > 0 || ! empty($comp['charge_type'])) {
                    LandedCostComponent::create([
                        'assessment_id'    => $assessment->assessment_id,
                        'charge_type'      => trim($comp['charge_type']),
                        'amount'           => $amt,
                        'allocation_method'=> $comp['allocation_method'] ?? 'BY_VALUE',
                        'is_auto_packing'  => (bool) ($comp['is_auto_packing'] ?? false),
                    ]);
                }
            }

            // Persist per-product items (new-style only)
            if (! $this->is_legacy) {
                $lcs->computeLandedCosts($this->assessment_lines, $this->cost_components);
                $lcs->persistItems($assessment, $this->assessment_lines);
            } else {
                DutyAssessmentItem::where('assessment_id', $assessment->assessment_id)->delete();
            }

            return $assessment;
        });

        $postingService = app(FinancePostingService::class);
        $postingService->guard(function () use ($postingService, $assessment, $wasEdit) {
            if ($wasEdit) {
                $postingService->reverseLandedCost($assessment, "Duty Assessment #{$assessment->assessment_id} updated", Auth::id());
            }

            return $postingService->postLandedCost($assessment->fresh(['shipment.purchaseOrder.warehouse', 'landedCostComponents']));
        }, [
            'event' => $wasEdit ? 'landed_cost_updated' : 'landed_cost_created',
            'record_table' => 'duty_assessments',
            'record_id' => $assessment->assessment_id,
            'user_id' => Auth::id(),
        ]);

        $msg = $this->isEdit ? 'Duty Assessment updated successfully.' : 'Duty Assessment created with per-product landed costs.';
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: $this->isEdit ? 'Updated' : 'Created', message: $msg);
        $this->showModal = false;
    }

    public function openViewModal(int $id): void
    {
        $this->view_assessment_id = $id;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->view_assessment_id = null;
    }

    public function confirmDelete(int $id): void
    {
        $assessment = DutyAssessment::find($id);
        if (! $assessment) return;
        $this->itemToDeleteId     = $assessment->assessment_id;
        $this->itemToDeleteNumber = '#ASSESS-' . str_pad((string) $assessment->assessment_id, 4, '0', STR_PAD_LEFT);
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        $deletedId = (int) $this->itemToDeleteId;

        DB::transaction(function () use ($deletedId) {
            $assessment = DutyAssessment::find($deletedId);
            if ($assessment) {
                LandedCostComponent::where('assessment_id', $assessment->assessment_id)->delete();
                DutyAssessmentItem::where('assessment_id', $assessment->assessment_id)->delete();
                $assessment->delete();
            }
        });

        if ($deletedId > 0) {
            $postingService = app(FinancePostingService::class);
            $postingService->guard(
                fn () => $postingService->reverseBySource('LANDED_COST', $deletedId, "Duty Assessment #{$deletedId} deleted", Auth::id(), now()->toDateString()),
                [
                    'event' => 'landed_cost_deleted',
                    'record_table' => 'duty_assessments',
                    'record_id' => $deletedId,
                    'user_id' => Auth::id(),
                ]
            );
        }

        $msg = "Duty Assessment {$this->itemToDeleteNumber} deleted.";
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: 'Deleted', message: $msg);
        $this->showItemDeleteModal = false;
    }

    public function render()
    {
        $totalAssessmentsCount = DutyAssessment::count();
        $totalCifValue         = (float) DutyAssessment::sum('cif_value');
        $totalDutyAmount       = (float) DutyAssessment::sum('duty_amount');
        $totalLandedCost       = (float) DutyAssessment::sum('total_landed_cost');

        $assessments = DutyAssessment::with(['shipment.purchaseOrder.supplier', 'assessor', 'landedCostComponents', 'items'])
            ->when($this->search, function ($q) {
                $s = '%' . $this->search . '%';
                return $q->where('assessment_id', 'like', $s)
                    ->orWhereHas('shipment', fn ($sq) => $sq
                        ->where('shipment_ref', 'like', $s)
                        ->orWhere('bayan_declaration_no', 'like', $s)
                        ->orWhereHas('purchaseOrder', fn ($pq) => $pq
                            ->where('po_number', 'like', $s)
                            ->orWhereHas('supplier', fn ($supq) => $supq->where('supplier_name', 'like', $s))
                        )
                    );
            })
            ->when($this->date_from, fn ($q) => $q->whereDate('assessed_date', '>=', $this->date_from))
            ->when($this->date_to, fn ($q) => $q->whereDate('assessed_date', '<=', $this->date_to))
            ->orderBy('assessment_id', 'desc')
            ->paginate(10);

        $shipments = ImportShipment::with(['purchaseOrder.supplier'])
            ->orderBy('shipment_id', 'desc')
            ->get();

        $users = User::orderBy('full_name')->get();

        $selectedAssessmentDetails = $this->view_assessment_id
            ? DutyAssessment::with([
                'shipment.purchaseOrder.supplier',
                'shipment.purchaseOrder.warehouse',
                'assessor',
                'landedCostComponents',
                'items.product.baseUom',
                'items.enteredUom',
            ])->find($this->view_assessment_id)
            : null;

        return view('livewire.purchase-import.duty-assessment-management', [
            'assessments'               => $assessments,
            'metrics'                   => [
                'total_assessments' => $totalAssessmentsCount,
                'total_cif'         => $totalCifValue,
                'total_duty'        => $totalDutyAmount,
                'total_landed'      => $totalLandedCost,
            ],
            'shipments'                 => $shipments,
            'users'                     => $users,
            'selectedAssessmentDetails' => $selectedAssessmentDetails,
        ])->layout('layouts.app');
    }
}
