<?php

use App\Livewire\MasterData\ProductManagement;
use App\Livewire\MasterData\TaxVatManagement;
use App\Livewire\MasterData\UomManagement;
use App\Models\Brand;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Services\UomConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('username', 'admin')->firstOrFail();
    $this->cashier = User::where('username', 'cashier01')->firstOrFail();
});

test('can render UOM management page for authorized user and enforce permission checks', function () {
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->assertStatus(200)
        ->assertSee('Units of Measure & Packaging');

    // Cashier does not have Master Data CREATE permission
    Livewire::actingAs($this->cashier)
        ->test(UomManagement::class)
        ->call('openCreateUomModal')
        ->assertForbidden();
});

test('can create, update, and delete an unreferenced UOM', function () {
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('openCreateUomModal')
        ->set('uom_code', 'tst')
        ->set('uom_name', 'Test Unit')
        ->set('uom_type', 'COUNT')
        ->set('description', 'Test measurement unit')
        ->set('is_active', true)
        ->call('saveUom')
        ->assertHasNoErrors()
        ->assertSet('showUomModal', false);

    $uom = Uom::where('uom_code', 'TST')->first();
    expect($uom)->not->toBeNull();
    expect($uom->uom_name)->toBe('Test Unit');
    expect($uom->uom_type)->toBe('COUNT');
    expect($uom->is_active)->toBeTrue();

    // Update UOM
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('editUom', $uom->uom_id)
        ->set('uom_name', 'Updated Test Unit')
        ->call('saveUom')
        ->assertHasNoErrors();

    expect($uom->fresh()->uom_name)->toBe('Updated Test Unit');

    // Delete UOM
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('confirmDeleteUom', $uom->uom_id)
        ->call('executeDeleteUom')
        ->assertHasNoErrors();

    expect(Uom::where('uom_code', 'TST')->exists())->toBeFalse();
});

test('blocks deleting UOM when linked to product or conversion and offers deactivation', function () {
    $btl = Uom::where('uom_code', 'BTL')->firstOrFail();

    // Attempting delete on BTL which is linked to seeded products
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('confirmDeleteUom', $btl->uom_id)
        ->assertSet('uomToDeleteHasDependencies', true)
        ->call('executeDeleteUom')
        ->assertSessionHas('error');

    expect(Uom::find($btl->uom_id))->not->toBeNull();

    // Deactivate instead
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('deactivateUom', $btl->uom_id)
        ->assertSessionHas('message');

    expect($btl->fresh()->is_active)->toBeFalse();
});

test('can create conversion rule and rejects duplicate or same from/to unit', function () {
    $pcs = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'uom_type' => 'COUNT', 'is_active' => true]);
    $ctn = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'uom_type' => 'COUNT', 'is_active' => true]);

    // Validation: same from and to
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('openCreateConvModal')
        ->set('from_uom_id', $pcs->uom_id)
        ->set('to_uom_id', $pcs->uom_id)
        ->set('conversion_factor', 10)
        ->call('saveConversion')
        ->assertHasErrors(['to_uom_id']);

    // Create global conversion: 1 CTN = 24 PCS
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('openCreateConvModal')
        ->set('product_id', null)
        ->set('from_uom_id', $ctn->uom_id)
        ->set('to_uom_id', $pcs->uom_id)
        ->set('conversion_factor', 24)
        ->call('saveConversion')
        ->assertHasNoErrors()
        ->assertSet('showConvModal', false);

    $conv = UomConversion::whereNull('product_id')
        ->where('from_uom_id', $ctn->uom_id)
        ->where('to_uom_id', $pcs->uom_id)
        ->first();

    expect($conv)->not->toBeNull();
    expect((float) $conv->conversion_factor)->toEqual(24.0);

    // Duplicate rejection
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('openCreateConvModal')
        ->set('product_id', null)
        ->set('from_uom_id', $ctn->uom_id)
        ->set('to_uom_id', $pcs->uom_id)
        ->set('conversion_factor', 12)
        ->call('saveConversion')
        ->assertHasErrors(['from_uom_id']);
});

test('auto-creates inverse conversion rule when requested', function () {
    $can = Uom::where('uom_code', 'CAN')->firstOrFail();
    $pack = Uom::firstOrCreate(['uom_code' => 'PCK'], ['uom_name' => '6-Pack', 'uom_type' => 'COUNT', 'is_active' => true]);

    // 1 Pack = 6 Cans, with inverse auto-creation
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('openCreateConvModal')
        ->set('product_id', null)
        ->set('from_uom_id', $pack->uom_id)
        ->set('to_uom_id', $can->uom_id)
        ->set('conversion_factor', 6)
        ->set('also_create_reverse', true)
        ->call('saveConversion')
        ->assertHasNoErrors();

    // Check direct rule
    $direct = UomConversion::whereNull('product_id')
        ->where('from_uom_id', $pack->uom_id)
        ->where('to_uom_id', $can->uom_id)
        ->first();
    expect($direct)->not->toBeNull();
    expect((float) $direct->conversion_factor)->toEqual(6.0);

    // Check auto-created reverse rule: 1 Can = 0.166667 Pack
    $inverse = UomConversion::whereNull('product_id')
        ->where('from_uom_id', $can->uom_id)
        ->where('to_uom_id', $pack->uom_id)
        ->first();
    expect($inverse)->not->toBeNull();
    expect((float) $inverse->conversion_factor)->toEqual(0.166667);
});

test('UomConversionService converts accurately across direct, inverse, and product scopes', function () {
    $service = new UomConversionService();

    $kg = Uom::firstOrCreate(['uom_code' => 'KG'], ['uom_name' => 'Kilogram', 'uom_type' => 'WEIGHT', 'is_active' => true]);
    $gm = Uom::firstOrCreate(['uom_code' => 'GM'], ['uom_name' => 'Gram', 'uom_type' => 'WEIGHT', 'is_active' => true]);
    $box = Uom::firstOrCreate(['uom_code' => 'BOX'], ['uom_name' => 'Box', 'uom_type' => 'COUNT', 'is_active' => true]);

    // 1. Identity conversion
    expect($service->convert(15.5, $kg->uom_id, $kg->uom_id))->toEqual(15.5);

    // 2. Global direct rule: 1 KG = 1000 GM
    UomConversion::create([
        'product_id' => null,
        'from_uom_id' => $kg->uom_id,
        'to_uom_id' => $gm->uom_id,
        'conversion_factor' => 1000.0,
        'is_active' => true,
    ]);

    expect($service->convert(2.5, $kg->uom_id, $gm->uom_id))->toEqual(2500.0);

    // 3. Global inverse conversion: 5000 GM to KG = 5 KG
    expect($service->convert(5000.0, $gm->uom_id, $kg->uom_id))->toEqual(5.0);

    // 4. Product-specific override
    $product = Product::firstOrFail();
    // Specific rule for this product: 1 BOX = 500 GM
    UomConversion::create([
        'product_id' => $product->product_id,
        'from_uom_id' => $box->uom_id,
        'to_uom_id' => $gm->uom_id,
        'conversion_factor' => 500.0,
        'is_active' => true,
    ]);

    // 4 BOX to GM for this product = 2000 GM
    expect($service->convert(4.0, $box->uom_id, $gm->uom_id, $product->product_id))->toEqual(2000.0);

    // Inverse for product: 1500 GM to BOX = 3 BOX
    expect($service->convert(1500.0, $gm->uom_id, $box->uom_id, $product->product_id))->toEqual(3.0);

    // 5. Throws exception when no rule exists
    expect(fn () => $service->convert(10.0, $box->uom_id, $kg->uom_id))
        ->toThrow(InvalidArgumentException::class);
});

test('can create, update, and enforce single default rule for Tax & VAT rates', function () {
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('openCreateModal')
        ->set('tax_name', 'Municipal Levy 2%')
        ->set('tax_code', 'LEVY-MUN')
        ->set('tax_type', 'STANDARD')
        ->set('rate_percent', 2.0)
        ->set('effective_from', '2026-01-01')
        ->set('is_default', false)
        ->set('is_active', true)
        ->call('saveTax')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $levy = TaxVatRate::where('tax_name', 'Municipal Levy 2%')->first();
    expect($levy)->not->toBeNull();
    expect((float) $levy->rate_percent)->toEqual(2.0);
    expect($levy->is_default)->toBeFalse();

    // Default rate check: Standard VAT 5% is currently default
    $stdVat = TaxVatRate::where('tax_name', 'Standard VAT 5%')->firstOrFail();
    expect($stdVat->is_default)->toBeTrue();

    // Set Municipal Levy as the new default
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('editTax', $levy->tax_rate_id)
        ->set('is_default', true)
        ->call('saveTax')
        ->assertHasNoErrors();

    // The old default must now be unset!
    expect($levy->fresh()->is_default)->toBeTrue();
    expect($stdVat->fresh()->is_default)->toBeFalse();
    expect(TaxVatRate::where('is_default', true)->count())->toBe(1);
});

test('blocks deleting tax rate assigned to products and offers deactivation', function () {
    $vat5 = TaxVatRate::where('tax_name', 'Standard VAT 5%')->firstOrFail();

    // Standard VAT 5% is linked to products
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('confirmDeleteTax', $vat5->tax_rate_id)
        ->assertSet('taxToDeleteInUse', true)
        ->call('executeDeleteTax')
        ->assertSessionHas('error');

    expect(TaxVatRate::find($vat5->tax_rate_id))->not->toBeNull();

    // Deactivate instead
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('deactivateTax', $vat5->tax_rate_id)
        ->assertSessionHas('message');

    expect($vat5->fresh()->is_active)->toBeFalse();
});

test('inactive and expired tax rates are excluded from product management dropdowns', function () {
    // Create an expired tax rate
    $expiredTax = TaxVatRate::create([
        'tax_name' => 'Expired Historical VAT',
        'tax_code' => 'HIST-VAT',
        'tax_type' => 'STANDARD',
        'rate_percent' => 4.0,
        'effective_from' => '2015-01-01',
        'effective_to' => '2018-12-31',
        'is_default' => false,
        'is_active' => true,
    ]);

    // Create an inactive tax rate
    $inactiveTax = TaxVatRate::create([
        'tax_name' => 'Disabled Special Tax',
        'tax_code' => 'DIS-TAX',
        'tax_type' => 'STANDARD',
        'rate_percent' => 8.0,
        'effective_from' => '2020-01-01',
        'is_default' => false,
        'is_active' => false,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ProductManagement::class)
        ->assertViewHas('taxes', function ($taxes) use ($expiredTax, $inactiveTax) {
            $taxIds = $taxes->pluck('tax_rate_id');
            return ! $taxIds->contains($expiredTax->tax_rate_id)
                && ! $taxIds->contains($inactiveTax->tax_rate_id);
        });
});

test('can toggle UOM status and toggle conversion status with audit logs', function () {
    $uom = Uom::where('uom_code', 'PCS')->firstOrFail();
    expect($uom->is_active)->toBeTrue();

    // Toggle off
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('toggleUomStatus', $uom->uom_id)
        ->assertSessionHas('message');

    expect($uom->fresh()->is_active)->toBeFalse();

    // Toggle on
    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('toggleUomStatus', $uom->uom_id)
        ->assertSessionHas('message');

    expect($uom->fresh()->is_active)->toBeTrue();

    // Toggle conversion status
    $conv = UomConversion::firstOrFail();
    $origStatus = (bool) $conv->is_active;

    Livewire::actingAs($this->admin)
        ->test(UomManagement::class)
        ->call('toggleConvStatus', $conv->conversion_id)
        ->assertSessionHas('message');

    expect((bool) $conv->fresh()->is_active)->toBe(! $origStatus);
});

test('can set a tax rate as system default and toggle tax active status', function () {
    $zeroVat = TaxVatRate::where('tax_name', 'Zero-Rated VAT 0%')->firstOrFail();
    $stdVat = TaxVatRate::where('tax_name', 'Standard VAT 5%')->firstOrFail();

    expect($stdVat->is_default)->toBeTrue();
    expect($zeroVat->is_default)->toBeFalse();

    // Promote Zero-Rated to default via setAsDefault
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('setAsDefault', $zeroVat->tax_rate_id)
        ->assertSessionHas('message');

    expect($zeroVat->fresh()->is_default)->toBeTrue();
    expect($zeroVat->fresh()->is_active)->toBeTrue();
    expect($stdVat->fresh()->is_default)->toBeFalse();

    // Toggle tax status on Zero-Rated (which is default, so deactivating unsets is_default)
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('toggleTaxStatus', $zeroVat->tax_rate_id)
        ->assertSessionHas('message');

    expect($zeroVat->fresh()->is_active)->toBeFalse();
    expect($zeroVat->fresh()->is_default)->toBeFalse();
});

