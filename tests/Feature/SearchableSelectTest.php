<?php

use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Livewire\Sales\Wholesale\SalesOrderManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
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

    $this->actingAs($this->superAdmin);
});

test('quotation create modal renders searchable select markup and triggers updated hooks', function () {
    $product = Product::where('is_active', true)->with(['pricingTiers', 'uom', 'taxRate'])->firstOrFail();

    $component = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->assertSet('showModal', true)
        ->assertSeeHtml('data-searchable-select')
        ->set('items.0.product_id', $product->product_id);

    // Verify that updatedItemProduct hook fired and populated line details
    $items = $component->get('items');
    expect($items[0]['product_id'])->toBe($product->product_id)
        ->and($items[0]['product_name'])->toBe($product->product_name)
        ->and((float) $items[0]['unit_price'])->toBeGreaterThan(0);
});

test('sales order create modal renders searchable select markup and triggers updated hooks', function () {
    $product = Product::where('is_active', true)->with(['pricingTiers', 'uom', 'taxRate'])->firstOrFail();

    $component = Livewire::test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->assertSet('showModal', true)
        ->assertSeeHtml('data-searchable-select')
        ->set('items.0.product_id', $product->product_id);

    // Verify that updatedItemProduct hook fired and populated line details
    $items = $component->get('items');
    expect($items[0]['product_id'])->toBe($product->product_id)
        ->and($items[0]['product_name'])->toBe($product->product_name)
        ->and((float) $items[0]['unit_price'])->toBeGreaterThan(0);
});

test('purchase order create modal renders searchable select markup and triggers updated hooks', function () {
    $product = Product::where('is_active', true)->firstOrFail();

    $component = Livewire::test(PurchaseOrderManagement::class)
        ->call('openCreateModal')
        ->assertSet('showModal', true)
        ->assertSeeHtml('data-searchable-select')
        ->set('items.0.product_id', $product->product_id);

    // Verify that updatedItems hook processed the product_id
    $items = $component->get('items');
    expect($items[0]['product_id'])->toBe($product->product_id);
});

test('searchable select blade component renders options and custom placeholder', function () {
    $options = [
        ['id' => 1, 'label' => 'Johnnie Walker Black', 'sublabel' => 'SKU-JW-01', 'keywords' => '7770001'],
        ['id' => 2, 'label' => 'Heineken 330ml', 'sublabel' => 'SKU-HEIN-01', 'keywords' => '7770002'],
    ];

    $view = $this->blade(
        '<x-searchable-select :options="$options" placeholder="Find product..." />',
        ['options' => $options]
    );

    $view->assertSee('data-searchable-select', false);
    $view->assertSee('Find product...');
    $view->assertSee('Johnnie Walker Black');
    $view->assertSee('SKU-JW-01');
    $view->assertSee('7770001');
});

