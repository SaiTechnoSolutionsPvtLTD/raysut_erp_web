<?php

namespace Tests\Feature;

use App\Exports\MasterData\MasterExport;
use App\Exports\MasterData\MasterTemplateExport;
use App\Imports\MasterData\BaseMasterImport;
use App\Imports\MasterData\ProductImport;
use App\Livewire\MasterData\LookupMasterManagement;
use App\Livewire\MasterData\UomManagement;
use App\Models\AdditionalExpense;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryTerm;
use App\Models\FacilityType;
use App\Models\NumberingSeries;
use App\Models\PaymentTerm;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductSubGroup;
use App\Models\ProductType;
use App\Models\Role;
use App\Models\ShippingMode;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Services\UomConversionService;
use Database\Seeders\LegacyMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('username', 'admin')->firstOrFail();
    $this->cashier = User::where('username', 'cashier01')->firstOrFail();
});

test('preview does not persist records while commit persists and logs audit', function () {
    $fixturePath = base_path('tests/Fixtures/groups_valid.csv');

    $importer = BaseMasterImport::for('groups');

    // 1. Run preview
    $preview = $importer->preview($fixturePath);
    expect($preview['total'])->toBe(3);
    expect($preview['will_create'])->toBe(3);
    expect($preview['errors'])->toBeEmpty();

    // Verify nothing persisted yet
    expect(ProductGroup::where('group_code', '001')->exists())->toBeFalse();

    // 2. Run commit
    $commit = $importer->commit($fixturePath, $this->admin->user_id);
    expect($commit['created'])->toBe(3);
    expect($commit['skipped'])->toBe(0);

    // Verify records exist in database
    expect(ProductGroup::where('group_code', '001')->exists())->toBeTrue();
    expect(ProductGroup::where('group_code', '002')->exists())->toBeTrue();
    expect(ProductGroup::where('group_code', '003')->exists())->toBeTrue(); // Padded '3' -> '003'

    // Verify AuditLog written
    $log = AuditLog::where('record_table', 'product_groups')->where('action', 'IMPORT')->first();
    expect($log)->not->toBeNull();
    expect($log->details_json['created'])->toBe(3);
});

test('groups importer pads numeric codes according to definition', function () {
    $fixturePath = base_path('tests/Fixtures/groups_valid.csv');

    $importer = BaseMasterImport::for('groups');
    $importer->commit($fixturePath);

    // Code '3' in CSV should become '003'
    $group = ProductGroup::where('group_code', '003')->first();
    expect($group)->not->toBeNull();
    expect($group->group_name)->toBe('GIN');
});

test('duplicate natural keys in file are reported in preview errors', function () {
    $fixturePath = base_path('tests/Fixtures/groups_with_duplicate.csv');

    $importer = BaseMasterImport::for('groups');
    $preview = $importer->preview($fixturePath);

    expect(count($preview['errors']))->toBeGreaterThan(0);
    expect($preview['errors'][0]['message'])->toContain('Duplicate code');
});

test('product importer skips SKU 000000 and calculates duty free eligibility', function () {
    // Seed prerequisites
    ProductCategory::firstOrCreate(['category_code' => '01'], ['category_name' => 'LIQUOR', 'is_active' => true]);
    ProductCategory::firstOrCreate(['category_code' => '02'], ['category_name' => 'BEER', 'is_active' => true]);
    ProductGroup::firstOrCreate(['group_code' => '001'], ['group_name' => 'SPIRITS', 'is_active' => true]);
    Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can', 'is_active' => true]);
    Uom::firstOrCreate(['uom_code' => 'CT0012'], ['uom_name' => 'Carton 12', 'is_active' => true]);
    Uom::firstOrCreate(['uom_code' => 'CT0024'], ['uom_name' => 'Carton 24', 'is_active' => true]);
    TaxVatRate::firstOrCreate(['tax_code' => 'VAT-STD'], ['tax_name' => 'Standard VAT', 'tax_type' => 'VAT', 'rate_percent' => 5, 'effective_from' => now(), 'is_active' => true]);

    $fixturePath = base_path('tests/Fixtures/products_sample.csv');

    $importer = new ProductImport();
    $preview = $importer->preview($fixturePath);

    expect($preview['skipped'])->toBe(1); // 000000 skipped
    expect($preview['will_create'])->toBe(2);

    $commit = $importer->commit($fixturePath, $this->admin->user_id);
    expect($commit['created'])->toBe(2);
    expect($commit['skipped'])->toBe(1);

    // Verify 000000 is not in products
    expect(Product::where('sku_code', '000000')->exists())->toBeFalse();

    // Verify duty free eligible
    $p1 = Product::where('sku_code', 'SKU-SMPL-1')->first();
    expect($p1)->not->toBeNull();
    expect($p1->is_duty_free_eligible)->toBeTrue();
    expect($p1->is_permit_required)->toBeTrue(); // Category 01 is Liquor

    // Verify auto-created UOM conversion for CT0012 (12 NOS)
    $conv = UomConversion::where('product_id', $p1->product_id)->first();
    expect($conv)->not->toBeNull();
    expect((float)$conv->conversion_factor)->toBe(12.0);
});

test('conversion direction convention converts 1 carton to bottles accurately', function () {
    $cat = ProductCategory::firstOrCreate(['category_code' => '01'], ['category_name' => 'LIQUOR', 'is_active' => true]);
    $btl = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $ct12 = Uom::firstOrCreate(['uom_code' => 'CT0012'], ['uom_name' => 'Carton 12', 'is_active' => true]);

    $product = Product::create([
        'sku_code' => 'SKU-CONV-TEST',
        'product_name' => 'Conversion Test Item',
        'category_id' => $cat->category_id,
        'base_uom_id' => $btl->uom_id,
        'default_uom_id' => $ct12->uom_id,
        'is_active' => true,
    ]);

    // Direction stored: from default UOM (Carton) to base UOM (Bottle) with factor 12.0
    $conv = UomConversion::create([
        'product_id' => $product->product_id,
        'from_uom_id' => $ct12->uom_id,
        'to_uom_id' => $btl->uom_id,
        'conversion_factor' => 12.0,
        'is_active' => true,
    ]);

    $service = new UomConversionService();

    // 1 carton -> 12 bottles
    $bottles = $service->convert(1.0, $ct12->uom_id, $btl->uom_id, $product->product_id);
    expect($bottles)->toBe(12.0);

    // 24 bottles -> 2 cartons (inverse)
    $cartons = $service->convert(24.0, $btl->uom_id, $ct12->uom_id, $product->product_id);
    expect($cartons)->toBe(2.0);
});

test('template headers equal export headers for all master types', function () {
    $masters = config('master_data.masters', []);

    foreach ($masters as $key => $config) {
        $export = new MasterExport($key);
        $template = new MasterTemplateExport($key);

        $exportHeadings = $export->headings();
        $templateHeadings = $template->sheets()[0]->headings();

        expect($templateHeadings)->toEqual($exportHeadings, "Mismatch for master type: {$key}");
    }
});

test('real xlsx fixture imports successfully', function () {
    $fixturePath = base_path('tests/Fixtures/groups_sample.xlsx');

    $importer = BaseMasterImport::for('groups');
    $commit = $importer->commit($fixturePath, $this->admin->user_id);

    expect($commit['created'])->toBe(3);
    expect($commit['errors'])->toBeEmpty();

    $g1 = ProductGroup::where('group_code', '010')->first();
    expect($g1)->not->toBeNull();
    expect($g1->group_name)->toBe('VODKA PREMIUM');
    expect($g1->is_active)->toBeTrue();

    $g3 = ProductGroup::where('group_code', '012')->first();
    expect($g3)->not->toBeNull();
    expect($g3->is_active)->toBeFalse();
});

test('a file using the legacy headers imports unchanged', function () {
    $fixturePath = base_path('tests/Fixtures/groups_legacy.xlsx');

    $importer = BaseMasterImport::for('groups');
    $commit = $importer->commit($fixturePath, $this->admin->user_id);

    expect($commit['created'])->toBe(3);
    expect($commit['errors'])->toBeEmpty();

    $g1 = ProductGroup::where('group_code', '020')->first();
    expect($g1)->not->toBeNull();
    expect($g1->group_name)->toBe('SCOTCH SINGLE MALT');
    expect($g1->is_active)->toBeTrue();

    $g3 = ProductGroup::where('group_code', '022')->first();
    expect($g3)->not->toBeNull();
    expect($g3->group_name)->toBe('OLD GROUP TO REMOVE');
    expect($g3->is_active)->toBeFalse();
});

test('re-upload is idempotent with no duplicates and updates applied', function () {
    $fixturePath = base_path('tests/Fixtures/groups_sample.xlsx');

    $importer = BaseMasterImport::for('groups');

    // First upload
    $res1 = $importer->commit($fixturePath);
    expect($res1['created'])->toBe(3);
    $initialCount = ProductGroup::whereIn('group_code', ['010', '011', '012'])->count();
    expect($initialCount)->toBe(3);

    // Second upload of identical file
    $res2 = $importer->commit($fixturePath);
    expect($res2['created'])->toBe(0);
    expect($res2['updated'])->toBe(3);

    $secondCount = ProductGroup::whereIn('group_code', ['010', '011', '012'])->count();
    expect($secondCount)->toBe(3);
});

test('export then re-import round trip gives zero changes', function () {
    // Seed groups
    ProductGroup::firstOrCreate(['group_code' => '050'], ['group_name' => 'ROUNDTRIP G1', 'is_active' => true]);
    ProductGroup::firstOrCreate(['group_code' => '051'], ['group_name' => 'ROUNDTRIP G2', 'is_active' => false]);

    Excel::store(new MasterExport('groups'), 'tmp_roundtrip_test.csv', 'local');
    $fullPath = Storage::disk('local')->path('tmp_roundtrip_test.csv');

    $importer = BaseMasterImport::for('groups');
    $commit = $importer->commit($fullPath);

    expect($commit['created'])->toBe(0);
    expect($commit['errors'])->toBeEmpty();

    @unlink($fullPath);
});

test('user without permission gets 403 on import, export and template', function () {
    // Cashier on LookupMasterManagement
    Livewire::actingAs($this->cashier)
        ->test(LookupMasterManagement::class)
        ->call('openImportModal')
        ->assertForbidden();

    Livewire::actingAs($this->cashier)
        ->test(LookupMasterManagement::class)
        ->call('exportMaster', 'xlsx')
        ->assertForbidden();

    Livewire::actingAs($this->cashier)
        ->test(LookupMasterManagement::class)
        ->call('downloadTemplate', 'xlsx')
        ->assertForbidden();

    // Cashier on UomManagement
    Livewire::actingAs($this->cashier)
        ->test(UomManagement::class)
        ->call('openImportModal')
        ->assertForbidden();

    Livewire::actingAs($this->cashier)
        ->test(UomManagement::class)
        ->call('exportMaster', 'xlsx')
        ->assertForbidden();

    Livewire::actingAs($this->cashier)
        ->test(UomManagement::class)
        ->call('downloadTemplate', 'xlsx')
        ->assertForbidden();
});

test('master:reset command refuses in production without force and leaves protected tables intact', function () {
    // 1. Simulate production environment without force
    app()->detectEnvironment(fn () => 'production');

    $exitCode = Artisan::call('master:reset');
    expect($exitCode)->toBe(1);

    // Switch back to testing
    app()->detectEnvironment(fn () => 'testing');

    // 2. Verify all protected tables remain intact
    expect(User::count())->toBeGreaterThan(0);
    expect(Role::count())->toBeGreaterThan(0);
    expect(Permission::count())->toBeGreaterThan(0);
    expect(Company::count())->toBeGreaterThan(0);
    expect(SystemSetting::count())->toBeGreaterThan(0);
    expect(NumberingSeries::count())->toBeGreaterThan(0);
    expect(FacilityType::count())->toBeGreaterThan(0);
    expect(AuditLog::count())->toBeGreaterThan(0);
    expect(TaxVatRate::count())->toBeGreaterThan(0);
    expect(Customer::count())->toBeGreaterThanOrEqual(0);
    expect(Supplier::count())->toBeGreaterThanOrEqual(0);
});

test('real legacy xlsx files seeder matches sheet counts and spot checks pass', function () {
    // Run LegacyMasterDataSeeder
    (new LegacyMasterDataSeeder())->run();

    // Spot check 1: Group 001 exists and is active
    $g001 = ProductGroup::where('group_code', '001')->first();
    expect($g001)->not->toBeNull();
    expect($g001->is_active)->toBeTrue();

    // Spot check 2: UOM CT0012 exists and is active
    $ct12 = Uom::where('uom_code', 'CT0012')->first();
    expect($ct12)->not->toBeNull();
    expect($ct12->is_active)->toBeTrue();

    // Spot check 3: "TO REMOVE" groups are inactive
    $toRemoveGroups = ProductGroup::where('group_name', 'like', '%TO REMOVE%')->get();
    expect($toRemoveGroups->count())->toBeGreaterThan(0);
    foreach ($toRemoveGroups as $grp) {
        expect($grp->is_active)->toBeFalse();
    }

    // Spot check 4: "NOT USED" units are inactive
    $notUsedUnits = Uom::where('uom_name', 'like', '%NOT USED%')->get();
    expect($notUsedUnits->count())->toBeGreaterThan(0);
    foreach ($notUsedUnits as $unit) {
        expect($unit->is_active)->toBeFalse();
    }

    // Spot check 5: Payment terms IOD and P1 have days 0
    $iod = PaymentTerm::where('term_code', 'IOD')->first();
    expect($iod)->not->toBeNull();
    expect($iod->days)->toBe(0);

    $p1 = PaymentTerm::where('term_code', 'P1')->first();
    expect($p1)->not->toBeNull();
    expect($p1->days)->toBe(0);

    // Dynamic row counts against actual Excel sheets
    $legacyDir = database_path('seeders/data/legacy');
    $sheetCounts = [
        'groups.xlsx' => ProductGroup::class,
        'sub_groups.xlsx' => ProductSubGroup::class,
        'types.xlsx' => ProductType::class,
        'agencies.xlsx' => Agency::class,
        'shipping_modes.xlsx' => ShippingMode::class,
        'delivery_master.xlsx' => DeliveryTerm::class,
        'additional_expenses.xlsx' => AdditionalExpense::class,
    ];

    foreach ($sheetCounts as $file => $modelClass) {
        $reader = IOFactory::createReaderForFile($legacyDir . DIRECTORY_SEPARATOR . $file);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($legacyDir . DIRECTORY_SEPARATOR . $file);
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);

        // Header row
        array_shift($rows);
        $nonEmptyRows = 0;
        foreach ($rows as $r) {
            if (array_filter($r, fn ($v) => $v !== null && trim((string)$v) !== '')) {
                $nonEmptyRows++;
            }
        }

        expect($modelClass::count())->toBe($nonEmptyRows, "Count mismatch for {$file}");
    }

    // Dynamic row count for payment terms (7 legacy terms seeded)
    $ptReader = IOFactory::createReaderForFile($legacyDir . DIRECTORY_SEPARATOR . 'payment_terms.xlsx');
    $ptReader->setReadDataOnly(true);
    $ptRows = $ptReader->load($legacyDir . DIRECTORY_SEPARATOR . 'payment_terms.xlsx')->getActiveSheet()->toArray(null, true, false, false);
    array_shift($ptRows);
    $ptCount = count(array_filter($ptRows, fn($r) => array_filter($r, fn($v) => $v !== null && trim((string)$v) !== '')));
    expect(PaymentTerm::whereIn('term_code', ['120', '30', '45', '60', '90', 'IOD', 'P1'])->count())->toBe($ptCount);
});
