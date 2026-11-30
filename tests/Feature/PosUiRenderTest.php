<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PosUiRenderTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected Branch $branch;
    protected Counter $counter;
    protected Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
        $this->counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();

        $this->cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
        if (! $this->cashier->hasRole('Cashier')) {
            $this->cashier->roles()->attach($cashierRole->role_id);
        }

        $shiftService = app(ShiftService::class);
        $shiftService->open($this->cashier, $this->counter->counter_id, 50.000);

        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('sales_channel', 'RETAIL')
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        $this->counter->warehouse_id = $this->warehouse->warehouse_id;
        $this->counter->save();

        // Ensure category exists for chips test
        ProductCategory::firstOrCreate(['category_name' => 'BEER']);
        ProductCategory::firstOrCreate(['category_name' => 'WINE']);

        // Refresh caches
        Cache::forget('pos_categories_list');
        Cache::forget('pos_categories_map');
    }

    public function test_pos_terminal_renders_ui_correctly_and_safely(): void
    {
        $response = $this->actingAs($this->cashier)->get(route('pos.terminal'));
        $response->assertStatus(200);

        $html = $response->getContent();

        // 1. Terminal HTML size remains strictly under 180 KB
        $sizeKb = strlen($html) / 1024;
        $this->assertLessThan(180, $sizeKb, "Terminal HTML size is {$sizeKb} KB, expected < 180 KB");

        // 2. Terminal HTML contains x-cloak on dropdowns and modals to prevent flash-of-unrendered-content
        $this->assertStringContainsString('x-show="customerDropdownOpen"', $html);
        $this->assertStringContainsString('x-cloak', $html);

        // 3. Category chips row contains categories in rendered HTML
        $this->assertStringContainsString('All Categories', $html);
        $this->assertStringContainsString('BEER', $html);

        // 4. Barcode error container is guarded by non-empty check
        $this->assertMatchesRegularExpression('/barcodeError\s*&&\s*.*length\s*>\s*0/', $html, 'Barcode error container must check for non-empty error message');

        // 5. "Proceed to Payment" text and F4 shortcut pill are present in rendered HTML
        $this->assertStringContainsString('Proceed to Payment', $html);
        $this->assertStringContainsString('F4', $html);

        // 6. Header responsiveness: "+ Open Shift" or "Close Shift" has whitespace-nowrap & shrink-0
        $this->assertStringContainsString('whitespace-nowrap', $html);
        $this->assertStringContainsString('shrink-0', $html);
    }
}
