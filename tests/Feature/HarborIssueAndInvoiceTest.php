<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\HarborRequisition;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockBatch;
use App\Models\StockLedger;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryNoteService;
use App\Services\HarborRequisitionService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->first();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->superAdmin->hasRole('Super Admin')) {
        $this->superAdmin->roles()->attach($superAdminRole->role_id);
    }
    $this->superAdmin->load('roles.permissions');

    // Harbor Branch
    $firstBranch = Branch::first();
    $companyId = $firstBranch ? $firstBranch->company_id : 1;

    $this->harborBranch = Branch::firstOrCreate(
        ['branch_code' => 'BR-SLH'],
        [
            'company_id' => $companyId,
            'branch_name' => 'Salalah Port Terminal',
            'branch_type' => 'HARBOR',
            'is_active' => true,
        ]
    );

    // Bonded Warehouse for Harbor Branch
    $this->bondedWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-SLH-BOND'],
        [
            'company_id' => $companyId,
            'branch_id' => $this->harborBranch->branch_id,
            'warehouse_name' => 'Salalah Port Bonded Store',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]
    );

    // Domestic Warehouse for Wholesale
    $this->domesticWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-SLH-DOM'],
        [
            'company_id' => $companyId,
            'branch_id' => $this->harborBranch->branch_id,
            'warehouse_name' => 'Salalah Domestic Store',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'is_active' => true,
        ]
    );

    // Shipping Agent Customer
    $this->agentCustomer = Customer::firstOrCreate(
        ['customer_code' => 'CUST-AG-01'],
        [
            'customer_name' => 'Gulf Maritime Shipping Agency',
            'customer_type' => 'CORPORATE',
            'customer_segment' => 'HARBOR',
            'credit_limit' => 5000.000,
            'payment_terms_days' => 30,
            'credit_status' => 'ACTIVE',
            'vat_number' => 'OM9900112233',
            'phone' => '+968 23200001',
            'email' => 'operations@gulfmaritime.om',
            'is_active' => true,
        ]
    );

    // Vessel
    $this->vessel = Vessel::create([
        'vessel_name' => 'MV Raysut Trader',
        'imo_number' => 'IMO9123456',
        'call_sign' => 'A4DA1',
        'flag_country' => 'Oman',
        'vessel_type' => 'CARGO',
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'is_active' => true,
    ]);

    // Product setup
    $uomPack = Uom::firstOrCreate(['uom_code' => 'PCK'], ['uom_name' => 'Pack']);
    $vatRate5 = TaxVatRate::firstOrCreate(['tax_name' => 'Oman Standard VAT 5%'], [
        'tax_type' => 'VAT',
        'rate_percent' => 5.0,
        'effective_from' => '2021-04-16',
        'is_active' => true,
    ]);
    $cat = ProductCategory::firstOrCreate(
        ['category_code' => 'PROV'],
        ['category_name' => 'Provisions', 'is_excise_applicable' => false]
    );

    $this->product = Product::firstOrCreate(['sku_code' => 'SHIP-RATION-01'], [
        'barcode' => '900000000001',
        'product_name' => 'Ship Mineral Water Pack 500ml',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uomPack->uom_id,
        'tax_rate_id' => $vatRate5->tax_rate_id,
        'retail_price' => 3.000,
        'is_permit_required' => false,
        'is_active' => true,
    ]);

    $this->stockService = app(StockLedgerService::class);
    $this->harborService = app(HarborRequisitionService::class);
    $this->salesOrderService = app(SalesOrderService::class);
    $this->deliveryNoteService = app(DeliveryNoteService::class);
    $this->invoiceService = app(InvoiceService::class);
});

test('approved requisition issue creates a HARBOR sales order from bonded stock and moves status to ISSUED', function () {
    // 1. Stock bonded batch
    $batch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-01',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => now()->addYear()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 100);

    // 2. Create, Submit & Approve Requisition
    $req = $this->harborService->create([
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'berth' => 'Berth 5',
        'eta_date' => now()->addDays(2)->toDateString(),
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 2.500,
            'vat_rate' => 0.0,
        ],
    ], $this->superAdmin);

    $this->harborService->submit($req, $this->superAdmin);
    $this->harborService->approve($req, $this->superAdmin);
    $req->refresh();
    expect($req->status)->toBe('APPROVED');

    // 3. Issue requisition
    $issuedReq = $this->harborService->issue($req, $this->superAdmin);

    expect($issuedReq->status)->toBe('ISSUED')
        ->and($issuedReq->sales_order_id)->not->toBeNull();

    $order = SalesOrder::find($issuedReq->sales_order_id);
    expect($order)->not->toBeNull()
        ->and($order->order_channel)->toBe('HARBOR')
        ->and($order->requisition_id)->toBe($req->requisition_id)
        ->and($order->warehouse_id)->toBe($this->bondedWarehouse->warehouse_id)
        ->and($order->status)->toBe('CONFIRMED')
        ->and((float) $order->vat_total)->toBe(0.0)
        ->and((float) $order->grand_total)->toBe(25.0);

    // Stock should be reserved in bonded warehouse
    $stock = WarehouseStock::where('warehouse_id', $this->bondedWarehouse->warehouse_id)
        ->where('batch_id', $batch->batch_id)
        ->first();

    expect((float) $stock->quantity_reserved)->toBe(10.0)
        ->and((float) $stock->quantity_available)->toBe(90.0);
});

test('wholesale orders cannot reserve or deduct bonded stock', function () {
    // Bonded stock
    $bondedBatch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-FORBIDDEN',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => now()->addYear()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $bondedBatch->batch_id, 50);

    // Wholesale order pointing to bonded warehouse
    $order = $this->salesOrderService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'warehouse_id' => $this->bondedWarehouse->warehouse_id,
        'packing_charge' => 0.0,
        'packing_vat_rate' => 0.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 3.000,
            'vat_rate' => 5.0,
        ],
    ], $this->superAdmin);

    // Confirming wholesale order in bonded warehouse must throw exception
    expect(fn () => $this->salesOrderService->confirm($order, $this->superAdmin))
        ->toThrow(Exception::class);
});

test('partial delivery and partial invoice lifecycle for harbor orders', function () {
    // 1. Bonded stock
    $batch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-LIFECYCLE',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => now()->addYear()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 100);

    // 2. Requisition for 10 units
    $req = $this->harborService->create([
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 2.500,
            'vat_rate' => 0.0,
        ],
    ], $this->superAdmin);

    $this->harborService->submit($req, $this->superAdmin);
    $this->harborService->approve($req, $this->superAdmin);
    $this->harborService->issue($req, $this->superAdmin);
    $req->refresh();
    $so = $req->salesOrder;

    // 3. Partial Delivery: 5 of 10 items
    $orderItem = $so->items->first();
    $dn1 = $this->deliveryNoteService->createAndDispatch($so, [
        [
            'order_item_id' => $orderItem->item_id,
            'quantity' => 5,
        ],
    ], [
        'vehicle_no' => 'OM-PORT-01',
        'driver_name' => 'Salim Al-Busaidi',
    ], $this->superAdmin);

    $so->refresh();
    $req->refresh();
    expect($so->status)->toBe('PARTIALLY_DISPATCHED')
        ->and($req->status)->toBe('ISSUED');

    // 4. Post first invoice for the partial delivery
    $inv1 = $this->invoiceService->postFromDeliveryNote($dn1, $this->superAdmin);

    expect($inv1->status)->toBe('POSTED')
        ->and($inv1->order_channel)->toBe('HARBOR')
        ->and((float) $inv1->subtotal)->toBe(12.500)
        ->and((float) $inv1->vat_total)->toBe(0.000)
        ->and((float) $inv1->grand_total)->toBe(12.500);

    // Verify stock ledger movement type
    $ledgerEntry = StockLedger::where('reference_type', 'sales_invoice')
        ->where('reference_id', $inv1->invoice_id)
        ->first();
    expect($ledgerEntry)->not->toBeNull()
        ->and($ledgerEntry->movement_type)->toBe('SALES_HARBOR');

    // Requisition should still be ISSUED because 5 units remain
    $req->refresh();
    expect($req->status)->toBe('ISSUED');

    // 5. Second Delivery: Remaining 5 units
    $dn2 = $this->deliveryNoteService->createAndDispatch($so, [
        [
            'order_item_id' => $orderItem->item_id,
            'quantity' => 5,
        ],
    ], [
        'vehicle_no' => 'OM-PORT-02',
        'driver_name' => 'Said Al-Maamari',
    ], $this->superAdmin);

    $so->refresh();
    expect($so->status)->toBe('DISPATCHED');

    // Post second invoice
    $inv2 = $this->invoiceService->postFromDeliveryNote($dn2, $this->superAdmin);

    $so->refresh();
    $req->refresh();

    expect($so->status)->toBe('INVOICED')
        ->and($req->status)->toBe('INVOICED')
        ->and((float) $inv2->grand_total)->toBe(12.500);
});

test('credit limit blocks issue unless supervisor override is provided', function () {
    // Set customer credit limit to 10 OMR
    $this->agentCustomer->update([
        'credit_limit' => 10.000,
    ]);

    // Stock
    $batch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-CREDIT',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => now()->addYear()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 100);

    // Requisition total = 50 OMR (exceeds credit limit of 10 OMR)
    $req = $this->harborService->create([
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 20,
            'unit_price' => 2.500,
            'vat_rate' => 0.0,
        ],
    ], $this->superAdmin);

    $this->harborService->submit($req, $this->superAdmin);
    $this->harborService->approve($req, $this->superAdmin);

    // Issue without override must fail credit check
    expect(fn () => $this->harborService->issue($req, $this->superAdmin))
        ->toThrow(Exception::class);

    $req->refresh();
    expect($req->status)->toBe('APPROVED')
        ->and($req->sales_order_id)->toBeNull();

    // Issue with override succeeds
    $issuedReq = $this->harborService->issue($req, $this->superAdmin, true, 'Port Captain override');

    expect($issuedReq->status)->toBe('ISSUED')
        ->and($issuedReq->sales_order_id)->not->toBeNull();
});

test('expired bonded batch is skipped by FEFO and error thrown if only expired stock remains', function () {
    // 1. Two bonded batches: one expired yesterday, one valid
    $expiredBatch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-EXP',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2024-01-01',
        'expiry_date' => now()->subDay()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $validBatch = StockBatch::create([
        'batch_number' => 'BATCH-BOND-VALID',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => now()->addYear()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);

    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $expiredBatch->batch_id, 50);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $this->product->product_id, $validBatch->batch_id, 50);

    $req = $this->harborService->create([
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 2.500,
            'vat_rate' => 0.0,
        ],
    ], $this->superAdmin);

    $this->harborService->submit($req, $this->superAdmin);
    $this->harborService->approve($req, $this->superAdmin);
    $this->harborService->issue($req, $this->superAdmin);

    // Reservation should strictly be on validBatch, not expiredBatch
    $stockExpired = WarehouseStock::where('warehouse_id', $this->bondedWarehouse->warehouse_id)
        ->where('batch_id', $expiredBatch->batch_id)
        ->first();
    $stockValid = WarehouseStock::where('warehouse_id', $this->bondedWarehouse->warehouse_id)
        ->where('batch_id', $validBatch->batch_id)
        ->first();

    expect((float) $stockExpired->quantity_reserved)->toBe(0.0)
        ->and((float) $stockValid->quantity_reserved)->toBe(10.0);

    // 2. Only expired stock exists for a second product
    $product2 = Product::create([
        'barcode' => '900000000002',
        'sku_code' => 'SHIP-BISCUIT-02',
        'product_name' => 'Ship Emergency Biscuit',
        'category_id' => $this->product->category_id,
        'base_uom_id' => $this->product->base_uom_id,
        'retail_price' => 4.000,
        'is_active' => true,
    ]);

    $onlyExpiredBatch = StockBatch::create([
        'batch_number' => 'BATCH-EXP-ONLY',
        'product_id' => $product2->product_id,
        'manufacture_date' => '2024-01-01',
        'expiry_date' => now()->subDay()->toDateString(),
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);
    $this->stockService->recordIntake($this->bondedWarehouse->warehouse_id, $product2->product_id, $onlyExpiredBatch->batch_id, 50);

    $req2 = $this->harborService->create([
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ], [
        [
            'product_id' => $product2->product_id,
            'quantity' => 5,
            'unit_price' => 4.000,
            'vat_rate' => 0.0,
        ],
    ], $this->superAdmin);

    $this->harborService->submit($req2, $this->superAdmin);
    $this->harborService->approve($req2, $this->superAdmin);

    expect(fn () => $this->harborService->issue($req2, $this->superAdmin))
        ->toThrow(Exception::class, 'Only expired stock is available');
});
