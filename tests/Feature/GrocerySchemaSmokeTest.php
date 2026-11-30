<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\GroceryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Grocery Schema Smoke Test.
 *
 * Verifies that all offline grocery web endpoints, category channel settings,
 * grocery POS terminal, and A4 invoice screens render without SQL or Blade exceptions.
 */
class GrocerySchemaSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Counter $groceryCounter;
    protected RetailSale $seededSale;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Seed base database and Grocery demo dataset
        $this->seed();
        Artisan::call('db:seed', ['--class' => 'GroceryDemoSeeder']);

        // 2. Setup Super Admin
        $this->superAdmin = User::where('username', 'admin')->first()
            ?? User::where('email', 'admin@rmsc.om')->firstOrFail();

        $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->superAdmin->hasRole('Super Admin')) {
            $this->superAdmin->roles()->syncWithoutDetaching([$superRole->role_id]);
        }
        $this->superAdmin->load('roles.permissions');

        $this->groceryCounter = Counter::where('counter_code', 'CNT-GRC-01')->firstOrFail();
        $this->seededSale = RetailSale::where('counter_id', $this->groceryCounter->counter_id)
            ->where('sale_channel', 'GROCERY')
            ->firstOrFail();
    }

    #[Test]
    public function it_returns_200_for_category_channel_settings_page(): void
    {
        $response = $this->actingAs($this->superAdmin)->get('/master-data/category-channels');
        $response->assertStatus(200);
        $response->assertSee('Category Channel Settings');
        $response->assertSee('Grocery Staples');
    }

    #[Test]
    public function it_returns_200_for_pos_terminal_with_open_grocery_shift(): void
    {
        // 1. As Super Admin (bypasses shift lock)
        $adminResponse = $this->actingAs($this->superAdmin)->get('/pos/terminal');
        $adminResponse->assertStatus(200);

        // 2. As cashier_grc with the active open grocery shift on CNT-GRC-01
        $cashier = User::where('username', 'cashier_grc')->firstOrFail();
        $cashierResponse = $this->actingAs($cashier)->get('/grocery/terminal');
        $cashierResponse->assertStatus(200);
        $cashierResponse->assertSee('Grocery Billing Terminal');
    }

    #[Test]
    public function it_returns_200_for_a4_invoice_of_seeded_grocery_sale(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('pos.sales.invoice', $this->seededSale->id));
        $response->assertStatus(200);
        $response->assertSee($this->seededSale->receipt_no);
        $response->assertSee('TAX INVOICE');
    }
}
