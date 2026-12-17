<?php

use App\Livewire\BranchOperations\BranchManagement;
use App\Livewire\System\FacilityTypeManagement;
use App\Livewire\System\WarehouseManagement;
use App\Models\Branch;
use App\Models\Company;
use App\Models\FacilityType;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('can create new facility type with auto uppercasing and spaces converted to underscores', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('openCreateModal')
        ->set('type_code', 'cold chain hub')
        ->set('type_name', 'Cold Chain Storage Hub')
        ->set('applies_to', 'BOTH')
        ->set('sort_order', 25)
        ->set('is_active', true)
        ->call('saveType')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $created = FacilityType::where('type_code', 'COLD_CHAIN_HUB')->first();
    expect($created)->not->toBeNull();
    expect($created->type_name)->toBe('Cold Chain Storage Hub');
    expect($created->applies_to)->toBe('BOTH');
    expect($created->is_system)->toBeFalse();
    expect($created->is_active)->toBeTrue();
    expect($created->sort_order)->toBe(25);
});

test('rejects duplicate facility type code', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('openCreateModal')
        ->set('type_code', 'RETAIL')
        ->set('type_name', 'Duplicate Retail Type')
        ->set('applies_to', 'BRANCH')
        ->call('saveType')
        ->assertHasErrors(['type_code']);

    // Ensure duplicate was not inserted
    expect(FacilityType::where('type_code', 'RETAIL')->count())->toBe(1);
});

test('system facility type cannot be deleted and its code cannot be changed', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $systemType = FacilityType::where('type_code', 'DUTY_FREE_BONDED')->firstOrFail();
    expect($systemType->is_system)->toBeTrue();

    // 1. Delete attempt must be blocked
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('confirmDelete', $systemType->facility_type_id)
        ->assertSee("System facility type 'DUTY_FREE_BONDED' cannot be deleted.")
        ->assertSet('showItemDeleteModal', false);

    expect(FacilityType::where('type_code', 'DUTY_FREE_BONDED')->exists())->toBeTrue();

    // 2. Renaming code of system type on edit must be rejected
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $systemType->facility_type_id)
        ->set('type_code', 'RENAMED_BONDED')
        ->call('saveType')
        ->assertHasErrors(['type_code']);

    $systemType->refresh();
    expect($systemType->type_code)->toBe('DUTY_FREE_BONDED');
});

test('facility type in use by a branch or warehouse cannot be deleted', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $company = Company::firstOrFail();

    // 1. In-use by branch
    $branchType = FacilityType::create([
        'type_code'  => 'TEMP_BRANCH_DEPOT',
        'type_name'  => 'Temporary Branch Depot',
        'applies_to' => 'BRANCH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 50,
    ]);

    Branch::create([
        'company_id'  => $company->company_id,
        'branch_code' => 'BR-TMP-01',
        'branch_name' => 'Temporary Test Branch',
        'branch_type' => 'TEMP_BRANCH_DEPOT',
        'is_active'   => true,
    ]);

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('confirmDelete', $branchType->facility_type_id)
        ->assertSee("Cannot delete facility type 'TEMP_BRANCH_DEPOT' because it is in use by 1 branch(es)")
        ->assertSet('showItemDeleteModal', false);

    expect(FacilityType::where('type_code', 'TEMP_BRANCH_DEPOT')->exists())->toBeTrue();

    // 2. In-use by warehouse
    $warehouseType = FacilityType::create([
        'type_code'  => 'TEMP_WH_ZONE',
        'type_name'  => 'Temporary WH Zone',
        'applies_to' => 'WAREHOUSE',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 51,
    ]);

    Warehouse::create([
        'company_id'     => $company->company_id,
        'warehouse_code' => 'WH-TMP-01',
        'warehouse_name' => 'Temporary Test Warehouse',
        'warehouse_type' => 'TEMP_WH_ZONE',
        'is_active'      => true,
    ]);

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('confirmDelete', $warehouseType->facility_type_id)
        ->assertSee("Cannot delete facility type 'TEMP_WH_ZONE' because it is in use by 1 warehouse(s)")
        ->assertSet('showItemDeleteModal', false);

    expect(FacilityType::where('type_code', 'TEMP_WH_ZONE')->exists())->toBeTrue();

    // 3. Unused type CAN be deleted
    $unusedType = FacilityType::create([
        'type_code'  => 'UNUSED_TEST_TYPE',
        'type_name'  => 'Unused Test Type',
        'applies_to' => 'BRANCH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 99,
    ]);

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('confirmDelete', $unusedType->facility_type_id)
        ->assertSet('showItemDeleteModal', true)
        ->call('executeDeleteItem')
        ->assertSee("Facility type 'UNUSED_TEST_TYPE' deleted successfully.");

    expect(FacilityType::where('type_code', 'UNUSED_TEST_TYPE')->exists())->toBeFalse();
});

test('code change rejected when facility type is in use', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $company = Company::firstOrFail();

    // Create a custom non-system facility type
    $usedType = FacilityType::create([
        'type_code'  => 'CUSTOM_REGIONAL_HUB',
        'type_name'  => 'Custom Regional Hub',
        'applies_to' => 'BRANCH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 40,
    ]);

    // Attach to a branch so usageCount is 1
    Branch::create([
        'company_id'  => $company->company_id,
        'branch_code' => 'BR-REG-01',
        'branch_name' => 'Regional Hub Branch',
        'branch_type' => 'CUSTOM_REGIONAL_HUB',
        'is_active'   => true,
    ]);

    // 1. Attempt to change code must be rejected by server validation
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $usedType->facility_type_id)
        ->assertSet('isCodeLocked', true)
        ->assertSet('usageCount', 1)
        ->assertSee('Code is in use by 1 records and cannot be changed')
        ->set('type_code', 'RENAMED_REGIONAL_HUB')
        ->call('saveType')
        ->assertHasErrors(['type_code']);

    // Ensure database type_code was NOT modified
    expect($usedType->fresh()->type_code)->toBe('CUSTOM_REGIONAL_HUB');

    // 2. But other fields (type_name, applies_to, is_active) stay editable while keeping original code
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $usedType->facility_type_id)
        ->set('type_name', 'Updated Hub Name')
        ->set('applies_to', 'BOTH')
        ->set('is_active', false)
        ->call('saveType')
        ->assertHasNoErrors();

    $refreshed = $usedType->fresh();
    expect($refreshed->type_code)->toBe('CUSTOM_REGIONAL_HUB');
    expect($refreshed->type_name)->toBe('Updated Hub Name');
    expect($refreshed->applies_to)->toBe('BOTH');
    expect($refreshed->is_active)->toBeFalse();
});

test('code change allowed when facility type is unused', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();

    // Create an unused non-system facility type
    $unusedType = FacilityType::create([
        'type_code'  => 'OLD_UNUSED_CODE',
        'type_name'  => 'Old Unused Facility',
        'applies_to' => 'BRANCH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 88,
    ]);

    // Verify code is not locked
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $unusedType->facility_type_id)
        ->assertSet('isCodeLocked', false)
        ->assertSet('usageCount', 0)
        ->set('type_code', 'NEW_REASSIGNED_CODE')
        ->set('type_name', 'Renamed Unused Facility')
        ->call('saveType')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect(FacilityType::where('type_code', 'NEW_REASSIGNED_CODE')->exists())->toBeTrue();
    expect(FacilityType::where('type_code', 'OLD_UNUSED_CODE')->exists())->toBeFalse();
    expect(FacilityType::where('type_code', 'NEW_REASSIGNED_CODE')->value('type_name'))->toBe('Renamed Unused Facility');
});

test('narrowing applies_to is rejected when facility type is in use', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $company = Company::firstOrFail();

    // 1. Used by a branch: cannot change applies_to to WAREHOUSE
    $branchType = FacilityType::create([
        'type_code'  => 'ACTIVE_BRANCH_TYPE',
        'type_name'  => 'Active Branch Type',
        'applies_to' => 'BOTH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 70,
    ]);

    Branch::create([
        'company_id'  => $company->company_id,
        'branch_code' => 'BR-APP-01',
        'branch_name' => 'AppliesTo Test Branch',
        'branch_type' => 'ACTIVE_BRANCH_TYPE',
        'is_active'   => true,
    ]);

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $branchType->facility_type_id)
        ->assertSet('branchUsageCount', 1)
        ->assertSet('warehouseUsageCount', 0)
        ->set('applies_to', 'WAREHOUSE')
        ->call('saveType')
        ->assertHasErrors(['applies_to']);

    expect($branchType->fresh()->applies_to)->toBe('BOTH');

    // 2. Used by a warehouse: cannot change applies_to to BRANCH
    $whType = FacilityType::create([
        'type_code'  => 'ACTIVE_WH_TYPE',
        'type_name'  => 'Active WH Type',
        'applies_to' => 'BOTH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 71,
    ]);

    Warehouse::create([
        'company_id'     => $company->company_id,
        'warehouse_code' => 'WH-APP-01',
        'warehouse_name' => 'AppliesTo Test Warehouse',
        'warehouse_type' => 'ACTIVE_WH_TYPE',
        'is_active'      => true,
    ]);

    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $whType->facility_type_id)
        ->assertSet('branchUsageCount', 0)
        ->assertSet('warehouseUsageCount', 1)
        ->set('applies_to', 'BRANCH')
        ->call('saveType')
        ->assertHasErrors(['applies_to']);

    expect($whType->fresh()->applies_to)->toBe('BOTH');

    // 3. Changing to compatible scope (BRANCH when used only by branch) is allowed
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $branchType->facility_type_id)
        ->set('applies_to', 'BRANCH')
        ->call('saveType')
        ->assertHasNoErrors();

    expect($branchType->fresh()->applies_to)->toBe('BRANCH');
});

test('narrowing applies_to is allowed when facility type is unused', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();

    // Create an unused type with BOTH
    $unusedType = FacilityType::create([
        'type_code'  => 'UNUSED_SCOPE_TYPE',
        'type_name'  => 'Unused Scope Type',
        'applies_to' => 'BOTH',
        'is_system'  => false,
        'is_active'  => true,
        'sort_order' => 60,
    ]);

    // 1. Can change from BOTH to WAREHOUSE when unused
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $unusedType->facility_type_id)
        ->assertSet('branchUsageCount', 0)
        ->assertSet('warehouseUsageCount', 0)
        ->set('applies_to', 'WAREHOUSE')
        ->call('saveType')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect($unusedType->fresh()->applies_to)->toBe('WAREHOUSE');

    // 2. Can change from WAREHOUSE to BRANCH when unused
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $unusedType->facility_type_id)
        ->set('applies_to', 'BRANCH')
        ->call('saveType')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect($unusedType->fresh()->applies_to)->toBe('BRANCH');
});

test('new facility type dynamically appears in branch and warehouse dropdowns without code change', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();

    // Create a new facility type via Master
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('openCreateModal')
        ->set('type_code', 'AERODROME_HANGAR')
        ->set('type_name', 'Aerodrome Hangar Facility')
        ->set('applies_to', 'BOTH')
        ->set('sort_order', 65)
        ->call('saveType')
        ->assertHasNoErrors();

    // Verify it is accepted and usable in BranchManagement
    Livewire::actingAs($admin)
        ->test(BranchManagement::class)
        ->call('openCreateModal')
        ->set('branch_code', 'BR-AERO-01')
        ->set('branch_name', 'Muscat Aerodrome Branch')
        ->set('branch_type', 'AERODROME_HANGAR')
        ->set('city', 'Muscat')
        ->call('saveBranch')
        ->assertHasNoErrors();

    expect(Branch::where('branch_code', 'BR-AERO-01')->value('branch_type'))->toBe('AERODROME_HANGAR');

    // Verify it is accepted and usable in WarehouseManagement
    Livewire::actingAs($admin)
        ->test(WarehouseManagement::class)
        ->call('create')
        ->set('warehouse_name', 'Muscat Aerodrome Hangar WH')
        ->set('warehouse_type', 'AERODROME_HANGAR')
        ->call('save')
        ->assertHasNoErrors();

    expect(Warehouse::where('warehouse_name', 'Muscat Aerodrome Hangar WH')->value('warehouse_type'))->toBe('AERODROME_HANGAR');
});

test('rejects duplicate display sort order on create and edit while keeping existing order valid', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $retail = FacilityType::where('type_code', 'RETAIL')->firstOrFail();
    $wholesale = FacilityType::where('type_code', 'WHOLESALE')->firstOrFail();
    $expectedNextOrder = ((int) FacilityType::max('sort_order')) + 1;

    // 1. Create modal auto-suggests next available order & blocks duplicate sort_order
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('openCreateModal')
        ->assertSet('sort_order', $expectedNextOrder)
        ->set('type_code', 'DUPLICATE_ORDER_TYPE')
        ->set('type_name', 'Duplicate Order Type')
        ->set('applies_to', 'BRANCH')
        ->set('sort_order', $retail->sort_order)
        ->call('saveType')
        ->assertHasErrors(['sort_order']);

    expect(FacilityType::where('type_code', 'DUPLICATE_ORDER_TYPE')->exists())->toBeFalse();

    // 2. Editing a type to another type's sort_order is blocked
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $retail->facility_type_id)
        ->set('sort_order', $wholesale->sort_order)
        ->call('saveType')
        ->assertHasErrors(['sort_order']);

    // 3. Editing a type while keeping its own sort_order succeeds
    Livewire::actingAs($admin)
        ->test(FacilityTypeManagement::class)
        ->call('editType', $retail->facility_type_id)
        ->set('type_name', 'Retail Flagship Branch')
        ->call('saveType')
        ->assertHasNoErrors();

    expect($retail->fresh()->type_name)->toBe('Retail Flagship Branch');
});
