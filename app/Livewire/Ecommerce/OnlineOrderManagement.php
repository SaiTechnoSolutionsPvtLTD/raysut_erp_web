<?php

namespace App\Livewire\Ecommerce;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\OnlineOrderService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class OnlineOrderManagement extends Component
{
    use WithPagination;

    // Filters
    public string $search = '';
    public string $statusFilter = 'ALL';
    public string $sourceFilter = 'ALL';
    public string $paymentStatusFilter = 'ALL';
    public string $deliveryMethodFilter = 'ALL';
    public string $branchFilter = 'ALL';
    public string $dateFrom = '';
    public string $dateTo = '';

    // Detail Drawer
    public bool $showDetailDrawer = false;
    public ?int $selectedOrderId = null;
    public ?int $selectedWarehouseId = null;
    public array $candidateWarehouses = [];

    // Action inputs
    public string $driverName = '';
    public string $vehicleNo = '';
    public string $paymentMethodForDelivery = 'CASH';
    public string $cancelReason = '';
    public bool $showCancelModal = false;

    // New Order Modal (Phone / WhatsApp)
    public bool $showNewOrderModal = false;
    public string $newSource = 'PHONE';
    public string $newCustomerName = '';
    public string $newCustomerPhone = '';
    public string $newCustomerEmail = '';
    public string $newDeliveryMethod = 'DELIVERY';
    public string $newDeliveryAddress = '';
    public string $newCity = '';
    public string $newDeliveryNotes = '';
    public string $newPaymentMethod = 'COD';
    public float $newDeliveryFee = 0.0;
    public array $newItems = [
        ['product_id' => '', 'quantity' => 1],
    ];

    public function mount(): void
    {
        $user = Auth::user();
        if ($user && ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'VIEW')) {
            abort(403, 'Unauthorized access to Online Orders.');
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

    public function updatingSourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPaymentStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDeliveryMethodFilter(): void
    {
        $this->resetPage();
    }

    public function updatingBranchFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function openDetailDrawer(int $orderId, OnlineOrderService $service): void
    {
        $this->selectedOrderId = $orderId;
        $order = OnlineOrder::with(['items.product', 'statusLogs', 'customer', 'fulfilmentBranch', 'fulfilmentWarehouse', 'salesOrder.deliveryNotes', 'invoice.payments'])->findOrFail($orderId);

        $this->candidateWarehouses = [];
        $this->selectedWarehouseId = null;

        if ($order->status === 'NEW') {
            $this->candidateWarehouses = $service->getCandidateWarehouses($order);
            $covering = collect($this->candidateWarehouses)->firstWhere('covers_all', true);
            $this->selectedWarehouseId = $covering ? $covering['warehouse_id'] : ($this->candidateWarehouses[0]['warehouse_id'] ?? null);
        } elseif ($order->fulfilment_warehouse_id) {
            $this->selectedWarehouseId = $order->fulfilment_warehouse_id;
        }

        $this->driverName = '';
        $this->vehicleNo = '';
        $this->paymentMethodForDelivery = ($order->payment_method === 'CARD_ON_DELIVERY') ? 'CARD' : 'CASH';
        $this->cancelReason = '';
        $this->showCancelModal = false;
        $this->showDetailDrawer = true;
    }

    public function closeDetailDrawer(): void
    {
        $this->showDetailDrawer = false;
        $this->selectedOrderId = null;
        $this->candidateWarehouses = [];
        $this->showCancelModal = false;
    }

    public function confirmOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to confirm online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->confirm($order, $user, $this->selectedWarehouseId ? (int) $this->selectedWarehouseId : null);
            session()->flash('success', "Order {$order->order_no} confirmed and stock reserved successfully.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function packOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to pack online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->pack($order, $user);
            session()->flash('success', "Order {$order->order_no} marked as packed.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function dispatchOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to dispatch online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->dispatch($order, $this->driverName ?: null, $this->vehicleNo ?: null, $user);
            session()->flash('success', "Order {$order->order_no} dispatched for delivery.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function deliverOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to deliver online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->deliver($order, $this->paymentMethodForDelivery ?: null, $user);
            session()->flash('success', "Order {$order->order_no} marked as delivered.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function handoverOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to handover online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->handover($order, $this->paymentMethodForDelivery ?: null, $user);
            session()->flash('success', "Order {$order->order_no} handed over to customer.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openCancelModal(): void
    {
        $this->cancelReason = '';
        $this->showCancelModal = true;
    }

    public function cancelOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            session()->flash('error', 'You do not have permission to cancel online orders.');
            return;
        }

        if (! $this->selectedOrderId) {
            return;
        }

        $reason = trim($this->cancelReason);
        if ($reason === '') {
            $reason = 'Cancelled by staff operator';
        }

        try {
            $order = OnlineOrder::findOrFail($this->selectedOrderId);
            $service->cancel($order, $reason, $user);
            $this->showCancelModal = false;
            session()->flash('success', "Order {$order->order_no} has been cancelled.");
            $this->openDetailDrawer($this->selectedOrderId, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    // New Order Modal logic
    public function openCreateModal(): void
    {
        $this->openNewOrderModal();
    }

    public function openNewOrderModal(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')) {
            session()->flash('error', 'You do not have permission to create phone/WhatsApp orders.');
            return;
        }

        $this->newSource = 'PHONE';
        $this->newCustomerName = '';
        $this->newCustomerPhone = '';
        $this->newCustomerEmail = '';
        $this->newDeliveryMethod = 'DELIVERY';
        $this->newDeliveryAddress = '';
        $this->newCity = 'Muscat';
        $this->newDeliveryNotes = '';
        $this->newPaymentMethod = 'COD';
        $this->newDeliveryFee = 0.0;
        $this->newItems = [
            ['product_id' => '', 'quantity' => 1],
        ];

        $this->resetErrorBag();
        $this->showNewOrderModal = true;
    }

    public function addItemRow(): void
    {
        $this->newItems[] = ['product_id' => '', 'quantity' => 1];
    }

    public function removeItemRow(int $index): void
    {
        if (count($this->newItems) > 1) {
            unset($this->newItems[$index]);
            $this->newItems = array_values($this->newItems);
        }
    }

    public function saveNewOrder(OnlineOrderService $service): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')) {
            session()->flash('error', 'You do not have permission to create phone/WhatsApp orders.');
            return;
        }

        $this->validate([
            'newSource' => 'required|in:PHONE,WHATSAPP',
            'newCustomerName' => 'required|string|min:2|max:150',
            'newCustomerPhone' => 'required|string|min:6|max:30',
            'newDeliveryMethod' => 'required|in:DELIVERY,PICKUP',
            'newDeliveryAddress' => 'nullable|string|max:255',
            'newPaymentMethod' => 'required|in:COD,PREPAID,CARD_ON_DELIVERY',
            'newDeliveryFee' => 'numeric|min:0|max:100',
            'newItems' => 'required|array|min:1',
            'newItems.*.product_id' => 'required|exists:products,product_id',
            'newItems.*.quantity' => 'required|numeric|min:1',
        ]);

        if ($this->newDeliveryMethod === 'DELIVERY' && empty(trim($this->newDeliveryAddress))) {
            $this->addError('newDeliveryAddress', 'Delivery address is required for DELIVERY orders.');
            return;
        }

        $itemsPayload = [];
        foreach ($this->newItems as $item) {
            $itemsPayload[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => (float) $item['quantity'],
            ];
        }

        try {
            $order = $service->create([
                'source' => $this->newSource,
                'customer_name' => $this->newCustomerName,
                'customer_phone' => $this->newCustomerPhone,
                'customer_email' => $this->newCustomerEmail ?: null,
                'delivery_method' => $this->newDeliveryMethod,
                'delivery_address' => $this->newDeliveryAddress ?: null,
                'city' => $this->newCity ?: null,
                'delivery_notes' => $this->newDeliveryNotes ?: null,
                'payment_method' => $this->newPaymentMethod,
                'delivery_fee' => (float) $this->newDeliveryFee,
                'items' => $itemsPayload,
            ], $user);

            $this->showNewOrderModal = false;
            session()->flash('success', "Order {$order->order_no} placed successfully via {$this->newSource}.");
            $this->openDetailDrawer($order->online_order_id, $service);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        // KPI metrics
        $kpiNew = OnlineOrder::where('status', 'NEW')->count();
        $kpiToPack = OnlineOrder::where('status', 'CONFIRMED')->count();
        $kpiOutForDelivery = OnlineOrder::where('status', 'OUT_FOR_DELIVERY')->count();
        $kpiDeliveredToday = OnlineOrder::whereIn('status', ['DELIVERED', 'COLLECTED'])
            ->whereDate('delivered_at', today())
            ->count();
        $kpiCodToCollect = (float) OnlineOrder::whereIn('payment_method', ['COD', 'CARD_ON_DELIVERY'])
            ->where('payment_status', '!=', 'PAID')
            ->where('status', '!=', 'CANCELLED')
            ->sum('grand_total');

        // Query
        $query = OnlineOrder::with(['items', 'customer', 'fulfilmentBranch', 'fulfilmentWarehouse']);

        if ($this->search !== '') {
            $s = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($s) {
                $q->where('order_no', 'like', $s)
                    ->orWhere('customer_name', 'like', $s)
                    ->orWhere('customer_phone', 'like', $s)
                    ->orWhere('external_ref', 'like', $s);
            });
        }

        if ($this->statusFilter !== 'ALL') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->sourceFilter !== 'ALL') {
            $query->where('source', $this->sourceFilter);
        }

        if ($this->paymentStatusFilter !== 'ALL') {
            $query->where('payment_status', $this->paymentStatusFilter);
        }

        if ($this->deliveryMethodFilter !== 'ALL') {
            $query->where('delivery_method', $this->deliveryMethodFilter);
        }

        if ($this->branchFilter !== 'ALL') {
            $query->where('fulfilment_branch_id', $this->branchFilter);
        }

        if ($this->dateFrom !== '') {
            $query->whereDate('placed_at', '>=', $this->dateFrom);
        }

        if ($this->dateTo !== '') {
            $query->whereDate('placed_at', '<=', $this->dateTo);
        }

        $orders = $query->orderBy('online_order_id', 'desc')->paginate(15);
        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();

        $selectedOrder = null;
        if ($this->selectedOrderId) {
            $selectedOrder = OnlineOrder::with([
                'items.product',
                'statusLogs.user',
                'customer',
                'fulfilmentBranch',
                'fulfilmentWarehouse',
                'salesOrder.deliveryNotes',
                'invoice.payments',
            ])->find($this->selectedOrderId);
        }

        // Available products for Phone/WhatsApp orders (ecommerce sellable)
        $availableProducts = Product::where('is_active', true)
            ->where('is_permit_required', false)
            ->whereHas('category', fn ($q) => $q->where('ecommerce_allowed', true))
            ->orderBy('product_name')
            ->get();

        return view('livewire.ecommerce.online-order-management', [
            'orders' => $orders,
            'branches' => $branches,
            'selectedOrder' => $selectedOrder,
            'availableProducts' => $availableProducts,
            'kpiNew' => $kpiNew,
            'kpiToPack' => $kpiToPack,
            'kpiOutForDelivery' => $kpiOutForDelivery,
            'kpiDeliveredToday' => $kpiDeliveredToday,
            'kpiCodToCollect' => $kpiCodToCollect,
        ])->layout('layouts.app');
    }
}
