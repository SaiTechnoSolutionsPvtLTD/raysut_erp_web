<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
});

test('super admin on finance dashboard sees accounts menu and floating switcher without sales links or top tab bar', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('finance.dashboard'));

    $response->assertStatus(200);
    $response->assertSee('Accounts Dashboard');
    $response->assertSee('Accounts module');
    $response->assertSee('Chart of Accounts');
    $response->assertSee('Journal Entries');
    $response->assertSee('data-module-switcher="true"', false);

    $response->assertDontSee('Retail POS Billing');
    $response->assertDontSee('Sales Invoices');
    $response->assertDontSee('System & Setup');
    $response->assertDontSee('Users & Staff');

    $html = $response->getContent();
    $asideStart = strpos($html, '<aside');
    $asideEnd = strpos($html, '</aside>');
    expect($asideStart)->not->toBeFalse();
    expect($asideEnd)->not->toBeFalse();

    $asideHtml = substr($html, $asideStart, $asideEnd - $asideStart);
    expect($asideHtml)->not->toContain('HRMS');
    expect($asideHtml)->not->toContain('grid-cols-3');
});

test('super admin on wholesale invoices sees sales menu without journal entries', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('wholesale.invoices.index'));

    $response->assertStatus(200);
    $response->assertSee('Sales module');
    $response->assertSee('Sales Invoices');
    $response->assertSee('Retail POS Billing');

    $response->assertDontSee('Journal Entries');
});

test('sales dashboard always shows sales menu even after visiting finance, while shared system page follows session suite', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('finance.dashboard'))
        ->assertStatus(200);

    $dashboardResponse = $this->actingAs($this->superAdmin)
        ->get(route('dashboard'));

    $dashboardResponse->assertStatus(200);
    $dashboardResponse->assertSee('Sales module');
    $dashboardResponse->assertSee('Retail POS Billing');
    $dashboardResponse->assertDontSee('Journal Entries');

    $this->actingAs($this->superAdmin)
        ->get(route('finance.chart-of-accounts'))
        ->assertStatus(200);

    $sharedAfterFinance = $this->actingAs($this->superAdmin)
        ->get(route('system.company'));

    $sharedAfterFinance->assertStatus(200);
    $sharedAfterFinance->assertSee('Accounts module');
    $sharedAfterFinance->assertSee('Journal Entries');
    $sharedAfterFinance->assertDontSee('Retail POS Billing');

    $this->flushSession();

    $sharedFreshSession = $this->actingAs($this->superAdmin)
        ->get(route('system.company'));

    $sharedFreshSession->assertStatus(200);
    $sharedFreshSession->assertSee('Sales module');
    $sharedFreshSession->assertSee('Retail POS Billing');
    $sharedFreshSession->assertDontSee('Journal Entries');
});

test('sales only user sees no module switcher and cannot access finance dashboard', function () {
    $branch = Branch::firstOrFail();
    $branchAdminRole = Role::where('role_name', 'Branch Admin')->firstOrFail();

    $salesOnlyUser = User::firstOrCreate(['username' => 'sales_only_branch_admin'], [
        'full_name' => 'Muscat Branch Administrator',
        'email' => 'salesonly.mct@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $salesOnlyUser->roles()->syncWithoutDetaching([$branchAdminRole->role_id]);
    $salesOnlyUser->branches()->syncWithoutDetaching([$branch->branch_id]);
    $salesOnlyUser->load('roles.permissions', 'branches');

    $dashboardResponse = $this->actingAs($salesOnlyUser)
        ->get(route('dashboard'));

    $dashboardResponse->assertStatus(200);
    $dashboardResponse->assertDontSee('data-module-switcher', false);
    $dashboardResponse->assertDontSee(route('finance.dashboard'), false);
    $dashboardResponse->assertDontSee('Journal Entries');

    $this->actingAs($salesOnlyUser)
        ->get(route('finance.dashboard'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($salesOnlyUser)
        ->getJson(route('finance.dashboard'))
        ->assertStatus(403);
});

test('hrms option in module switcher is rendered as disabled div and not a link', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('dashboard'));

    $response->assertStatus(200);
    $html = $response->getContent();
    $switcherPos = strpos($html, 'data-module-switcher="true"');
    expect($switcherPos)->not->toBeFalse();

    $switcherHtml = substr($html, $switcherPos);
    expect($switcherHtml)->toContain('aria-disabled="true"');
    expect($switcherHtml)->toContain('title="Coming soon"');
    expect($switcherHtml)->toContain('Soon');
    expect($switcherHtml)->toMatch('/<div\b(?=[^>]*\baria-disabled="true")(?=[^>]*\btitle="Coming soon")[^>]*>/s');
    expect($switcherHtml)->not->toMatch('/<a\b[^>]*>(?:(?!<\/a>).)*HRMS(?:(?!<\/a>).)*<\/a>/s');
});

test('floating module switcher is rendered outside the sidebar aside element', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('dashboard'));

    $response->assertStatus(200);
    $html = $response->getContent();

    $lastAsideClose = strrpos($html, '</aside>');
    $switcherPos = strpos($html, 'data-module-switcher="true"');

    expect($lastAsideClose)->not->toBeFalse();
    expect($switcherPos)->not->toBeFalse();
    expect($switcherPos)->toBeGreaterThan($lastAsideClose);
});

test('dashboard quick action links return 200 and open their own pages while hiding unauthorized targets', function () {
    // Visit finance dashboard first so session active_suite is 'accounts', then open every quick-action route
    $this->actingAs($this->superAdmin)
        ->get(route('finance.dashboard'))
        ->assertStatus(200);

    $targets = [
        'purchase-import.purchase-orders' => 'Purchase Orders',
        'purchase-import.grns' => 'Goods Receipt Notes (GRN)',
        'master-data.products' => 'Product Catalog',
        'warehouse-inventory.transfers' => 'Inter-Warehouse Stock Transfers',
    ];

    foreach ($targets as $routeName => $heading) {
        $this->actingAs($this->superAdmin)
            ->get(route($routeName))
            ->assertStatus(200)
            ->assertSee($heading);
    }

    // Sales-only Branch Admin sees products and transfers but not PO / GRN quick actions
    $branch = Branch::firstOrFail();
    $branchAdminRole = Role::where('role_name', 'Branch Admin')->firstOrFail();
    $branchAdmin = User::firstOrCreate(['username' => 'qa_branch_admin'], [
        'full_name' => 'Quick Action Branch Admin',
        'email' => 'qa.mct@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $branchAdmin->roles()->syncWithoutDetaching([$branchAdminRole->role_id]);
    $branchAdmin->branches()->syncWithoutDetaching([$branch->branch_id]);
    $branchAdmin->load('roles.permissions', 'branches');

    $this->actingAs($branchAdmin)
        ->get(route('dashboard'))
        ->assertStatus(200)
        ->assertSee('Add New Product SKU')
        ->assertSee('Transfer Stock')
        ->assertDontSee('New Purchase Order')
        ->assertDontSee('Create Goods Receipt');
});
