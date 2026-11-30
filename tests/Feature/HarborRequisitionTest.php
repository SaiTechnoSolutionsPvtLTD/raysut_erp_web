<?php

use App\Livewire\Harbor\HarborRequisitionManagement;
use App\Livewire\Harbor\HarborRequisitionShow;
use App\Livewire\Harbor\VesselManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\HarborRequisition;
use App\Models\HarborRequisitionItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\User;
use App\Models\Vessel;
use App\Services\HarborRequisitionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->first();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->superAdmin->hasRole('Super Admin')) {
        $this->superAdmin->roles()->attach($superAdminRole->role_id);
    }
    $this->superAdmin->load('roles.permissions');

    // Create a Harbor branch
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

    // Create a Secondary Harbor branch for branch scoping tests
    $this->harborBranch2 = Branch::firstOrCreate(
        ['branch_code' => 'BR-DKM'],
        [
            'company_id' => $companyId,
            'branch_name' => 'Duqm Port Branch',
            'branch_type' => 'HARBOR',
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

    // Sample Products
    $this->productA = Product::where('is_active', true)->first();
    if (! $this->productA) {
        $this->productA = Product::create([
            'product_name' => 'Mineral Water 500ml Pack',
            'sku_code' => 'SKU-WATER-500',
            'barcode' => '600000000001',
            'retail_price' => 2.500,
            'is_active' => true,
        ]);
    }

    $this->productB = Product::where('is_active', true)->where('product_id', '!=', $this->productA->product_id)->first();
    if (! $this->productB) {
        $this->productB = Product::create([
            'product_name' => 'Ship Biscuit Ration 1kg',
            'sku_code' => 'SKU-BISCUIT-1KG',
            'barcode' => '600000000002',
            'retail_price' => 5.000,
            'is_active' => true,
        ]);
    }
});

test('user without permission cannot access harbor routes', function () {
    $regularUser = User::factory()->create();

    $this->actingAs($regularUser)
        ->get(route('harbor.vessels.index'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($regularUser)
        ->get(route('harbor.requisitions.index'))
        ->assertRedirect(route('dashboard'));

    Livewire::actingAs($regularUser)
        ->test(VesselManagement::class)
        ->assertForbidden();

    Livewire::actingAs($regularUser)
        ->test(HarborRequisitionManagement::class)
        ->assertForbidden();
});

test('super admin can view harbor vessels and requisitions screens', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('harbor.vessels.index'))
        ->assertOk()
        ->assertSee('Vessel Registry');

    $this->actingAs($this->superAdmin)
        ->get(route('harbor.requisitions.index'))
        ->assertOk()
        ->assertSee('Port Requisitions');
});

test('can create and update vessel with unique IMO number', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(VesselManagement::class)
        ->call('openCreateModal')
        ->set('vessel_name', 'Ocean Giant')
        ->set('imo_number', 'IMO9876543')
        ->set('call_sign', 'V4XYZ')
        ->set('flag_country', 'Panama')
        ->set('vessel_type', 'TANKER')
        ->set('agent_customer_id', (string) $this->agentCustomer->customer_id)
        ->call('save')
        ->assertDispatched('notify');

    $this->assertDatabaseHas('vessels', [
        'vessel_name' => 'Ocean Giant',
        'imo_number' => 'IMO9876543',
        'vessel_type' => 'TANKER',
        'agent_customer_id' => $this->agentCustomer->customer_id,
    ]);

    // Duplicate IMO must fail validation
    Livewire::test(VesselManagement::class)
        ->call('openCreateModal')
        ->set('vessel_name', 'Ocean Giant Duplicate')
        ->set('imo_number', 'IMO9876543')
        ->set('vessel_type', 'TANKER')
        ->call('save')
        ->assertHasErrors(['imo_number']);
});

test('requisition sequence generates standard HRQ branch numbering format', function () {
    $service = app(HarborRequisitionService::class);

    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 10, 'unit_price' => 2.000, 'vat_rate' => 0.0],
    ];

    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'berth' => 'Berth 3',
        'eta_date' => now()->addDays(1)->toDateString(),
    ];

    $req1 = $service->create($data, $items, $this->superAdmin);
    $req2 = $service->create($data, $items, $this->superAdmin);

    // Number format: HRQ-{BRANCH}-{YYYY}-{00001}
    $year = now()->format('Y');
    $cleanBranch = str_replace('BR-', '', $this->harborBranch->branch_code);
    expect($req1->requisition_no)->toMatch("/^HRQ-{$cleanBranch}-{$year}-\\d{5}$/")
        ->and($req2->requisition_no)->toMatch("/^HRQ-{$cleanBranch}-{$year}-\\d{5}$/")
        ->and($req1->requisition_no)->not->toBe($req2->requisition_no);
});

test('requisition auto-fills wholesale and customer price master rates with zero-rated vat', function () {
    // Setup customer specific price for product A
    CustomerPrice::create([
        'customer_id' => $this->agentCustomer->customer_id,
        'product_id' => $this->productA->product_id,
        'unit_price' => 1.750,
        'effective_from' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    $service = app(HarborRequisitionService::class);

    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 20],
        ['product_id' => $this->productB->product_id, 'quantity' => 10, 'unit_price' => 4.200],
    ];

    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(2)->toDateString(),
    ];

    $req = $service->create($data, $items, $this->superAdmin);

    $itemA = $req->items->where('product_id', $this->productA->product_id)->first();
    $itemB = $req->items->where('product_id', $this->productB->product_id)->first();

    // Product A used customer price 1.750
    expect((float) $itemA->unit_price)->toBe(1.750)
        ->and((float) $itemA->vat_rate)->toBe(0.0)
        ->and((float) $itemA->line_total)->toBe(35.000); // 20 * 1.750

    // Product B used explicit 4.200
    expect((float) $itemB->unit_price)->toBe(4.200)
        ->and((float) $itemB->vat_rate)->toBe(0.0)
        ->and((float) $itemB->line_total)->toBe(42.000); // 10 * 4.200

    expect((float) $req->subtotal)->toBe(77.000)
        ->and((float) $req->vat_total)->toBe(0.000)
        ->and((float) $req->grand_total)->toBe(77.000)
        ->and($req->status)->toBe('DRAFT');
});

test('requisition lifecycle: draft -> submitted -> approved with audit logging', function () {
    $service = app(HarborRequisitionService::class);

    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 15, 'unit_price' => 2.000, 'vat_rate' => 0.0],
    ];

    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ];

    $req = $service->create($data, $items, $this->superAdmin);
    expect($req->status)->toBe('DRAFT');

    // Submit
    $service->submit($req, $this->superAdmin);
    expect($req->refresh()->status)->toBe('SUBMITTED');

    // Approve
    $service->approve($req, $this->superAdmin);
    expect($req->refresh()->status)->toBe('APPROVED')
        ->and($req->approved_by)->toBe($this->superAdmin->user_id)
        ->and($req->approved_at)->not->toBeNull();

    // Verify audit logs
    $this->assertDatabaseHas('audit_logs', [
        'module_name' => 'Harbor, Grocery & E-Commerce',
        'action' => 'REQUISITION_CREATED',
        'record_id' => $req->requisition_id,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'module_name' => 'Harbor, Grocery & E-Commerce',
        'action' => 'REQUISITION_SUBMITTED',
        'record_id' => $req->requisition_id,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'module_name' => 'Harbor, Grocery & E-Commerce',
        'action' => 'REQUISITION_APPROVED',
        'record_id' => $req->requisition_id,
    ]);
});

test('requisition rejection requires non-empty reason and allows re-submission', function () {
    $service = app(HarborRequisitionService::class);

    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 5, 'unit_price' => 3.000, 'vat_rate' => 0.0],
    ];

    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ];

    $req = $service->create($data, $items, $this->superAdmin);
    $service->submit($req, $this->superAdmin);

    // Empty reason throws exception
    expect(fn () => $service->reject($req, '   ', $this->superAdmin))
        ->toThrow(InvalidArgumentException::class, 'Rejection reason is required.');

    // Reject with reason
    $service->reject($req, 'Vessel ETA delayed by 2 weeks.', $this->superAdmin);
    expect($req->refresh()->status)->toBe('REJECTED')
        ->and($req->reject_reason)->toBe('Vessel ETA delayed by 2 weeks.');

    // Can re-submit rejected requisition
    $service->submit($req, $this->superAdmin);
    expect($req->refresh()->status)->toBe('SUBMITTED')
        ->and($req->reject_reason)->toBeNull();
});

test('invalid status transitions are rejected with clear exceptions', function () {
    $service = app(HarborRequisitionService::class);

    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 10, 'unit_price' => 1.500, 'vat_rate' => 0.0],
    ];

    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ];

    $req = $service->create($data, $items, $this->superAdmin);

    // Cannot approve directly from DRAFT
    expect(fn () => $service->approve($req, $this->superAdmin))
        ->toThrow(InvalidArgumentException::class, "Cannot approve requisition with status 'DRAFT'");

    // Cannot reject directly from DRAFT
    expect(fn () => $service->reject($req, 'Some reason', $this->superAdmin))
        ->toThrow(InvalidArgumentException::class, "Cannot reject requisition with status 'DRAFT'");

    // Submit
    $service->submit($req, $this->superAdmin);

    // Cannot edit/update when SUBMITTED
    expect(fn () => $service->update($req, $data, $items, $this->superAdmin))
        ->toThrow(InvalidArgumentException::class, 'Only DRAFT requisitions can be edited');

    // Approve
    $service->approve($req, $this->superAdmin);

    // Cannot cancel when APPROVED
    expect(fn () => $service->cancel($req, $this->superAdmin))
        ->toThrow(InvalidArgumentException::class, "Cannot cancel requisition with status 'APPROVED'");
});

test('approval permission and branch scoping are strictly enforced', function () {
    $service = app(HarborRequisitionService::class);

    // Create user with APPROVE permission restricted to Branch 2
    $branch2Admin = User::factory()->create([
        'default_branch_id' => $this->harborBranch2->branch_id,
    ]);
    $branch2Admin->branches()->attach($this->harborBranch2->branch_id);

    // Give Branch 2 Admin the APPROVE permission for Harbor module
    $harborRole = Role::create(['role_name' => 'Harbor Port Officer']);
    $approvePerm = Permission::firstOrCreate([
        'module_name' => 'Harbor, Grocery & E-Commerce',
        'action_code' => 'APPROVE',
    ]);
    $harborRole->permissions()->attach($approvePerm->permission_id);
    $branch2Admin->roles()->attach($harborRole->role_id);
    $branch2Admin->load('roles.permissions', 'branches');

    // User without APPROVE permission
    $unauthorizedUser = User::factory()->create();

    // Create requisition in Branch 1
    $items = [
        ['product_id' => $this->productA->product_id, 'quantity' => 10, 'unit_price' => 1.500, 'vat_rate' => 0.0],
    ];
    $data = [
        'vessel_id' => $this->vessel->vessel_id,
        'agent_customer_id' => $this->agentCustomer->customer_id,
        'branch_id' => $this->harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => now()->addDays(1)->toDateString(),
    ];
    $reqBranch1 = $service->create($data, $items, $this->superAdmin);
    $service->submit($reqBranch1, $this->superAdmin);

    // 1. User without APPROVE permission fails
    expect(fn () => $service->approve($reqBranch1, $unauthorizedUser))
        ->toThrow(AuthorizationException::class, 'User lacks APPROVE permission');

    // 2. User with APPROVE permission but wrong branch fails branch scoping
    expect(fn () => $service->approve($reqBranch1, $branch2Admin))
        ->toThrow(AuthorizationException::class, "User cannot approve requisitions for branch #{$this->harborBranch->branch_id}");

    // 3. User with APPROVE permission on their own branch succeeds
    $dataBranch2 = array_merge($data, ['branch_id' => $this->harborBranch2->branch_id]);
    $reqBranch2 = $service->create($dataBranch2, $items, $this->superAdmin);
    $service->submit($reqBranch2, $this->superAdmin);

    $service->approve($reqBranch2, $branch2Admin);
    expect($reqBranch2->refresh()->status)->toBe('APPROVED')
        ->and($reqBranch2->approved_by)->toBe($branch2Admin->user_id);
});

test('livewire requisition management and show components execute full lifecycle', function () {
    $this->actingAs($this->superAdmin);

    // 1. Create requisition via Livewire modal
    $test = Livewire::test(HarborRequisitionManagement::class)
        ->call('openCreateModal')
        ->set('vessel_id', (string) $this->vessel->vessel_id)
        ->set('branch_id', (string) $this->harborBranch->branch_id)
        ->set('port_name', 'Port of Salalah')
        ->set('berth', 'North Berth 2')
        ->set('eta_date', now()->addDays(2)->toDateString())
        ->set('items', [
            ['product_id' => (string) $this->productA->product_id, 'quantity' => 10, 'unit_price' => 2.500, 'vat_rate' => 0.0, 'line_total' => 25.000],
        ])
        ->call('saveRequisition')
        ->assertDispatched('notify');

    $requisition = HarborRequisition::latest('requisition_id')->first();
    expect($requisition)->not->toBeNull()
        ->and($requisition->status)->toBe('DRAFT')
        ->and((float) $requisition->grand_total)->toBe(25.000);

    // 2. Submit from management component
    Livewire::test(HarborRequisitionManagement::class)
        ->call('submitRequisition', $requisition->requisition_id)
        ->assertDispatched('notify');

    expect($requisition->refresh()->status)->toBe('SUBMITTED');

    // 3. View detail page and approve
    Livewire::test(HarborRequisitionShow::class, ['id' => $requisition->requisition_id])
        ->assertSee($requisition->requisition_no)
        ->assertSee('MV Raysut Trader')
        ->assertSee('North Berth 2')
        ->call('approveRequisition')
        ->assertDispatched('notify');

    expect($requisition->refresh()->status)->toBe('APPROVED');
});
