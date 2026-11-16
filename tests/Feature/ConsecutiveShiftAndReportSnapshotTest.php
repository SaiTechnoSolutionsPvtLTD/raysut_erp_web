<?php

use App\Livewire\BranchOperations\CounterManagement;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Product;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('consecutive shifts on same counter, report snapshot matches sales totals, and counter deactivation blocked when shift open', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $admin->hasRole('Super Admin')) {
        $admin->roles()->attach($superAdminRole->role_id);
    }

    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);

    $cashier1 = User::firstOrCreate(
        ['username' => 'cashier_mct_1'],
        [
            'full_name' => 'Salim Cashier One',
            'email' => 'cashier1@rmsc.om',
            'password_hash' => bcrypt('password'),
            'is_active' => true,
        ]
    );
    if (! $cashier1->hasRole('Cashier')) {
        $cashier1->roles()->attach($cashierRole->role_id);
    }

    $cashier2 = User::firstOrCreate(
        ['username' => 'cashier_mct_2'],
        [
            'full_name' => 'Fatima Cashier Two',
            'email' => 'cashier2@rmsc.om',
            'password_hash' => bcrypt('password'),
            'is_active' => true,
        ]
    );
    if (! $cashier2->hasRole('Cashier')) {
        $cashier2->roles()->attach($cashierRole->role_id);
    }

    $branch = Branch::whereIn('branch_type', ['RETAIL', 'MIXED'])->firstOrFail();
    $counter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-TEST-01'],
        [
            'counter_name' => 'Test Retail Counter 01',
            'branch_id' => $branch->branch_id,
            'terminal_id' => 'POS-T999',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );
    $counter->update(['is_active' => true, 'sales_channel' => 'RETAIL']);

    $product = Product::first();
    $batch = StockBatch::first();
    $uom = Uom::first();

    $shiftService = app(ShiftService::class);

    // 1. Open Shift 1 on counter with Cashier 1
    $shift1 = $shiftService->open($cashier1, $counter->counter_id, 50.000, 'Opening Shift 1');
    expect($shift1)->not->toBeNull();
    expect($shift1->status)->toBe('OPEN');
    expect($shift1->shift_sequence_label)->toBe('Shift 1');

    // CounterManagement should reflect open shift and block deactivation/deletion
    Livewire::actingAs($admin)
        ->test(CounterManagement::class)
        ->call('toggleStatus', $counter->counter_id);

    expect($counter->fresh()->is_active)->toBeTrue();

    // 2. Add an unfinished sale and verify closing is blocked
    $pendingSaleId = DB::table('retail_sales')->insertGetId([
        'receipt_no' => 'REC-TEST-PENDING',
        'branch_id' => $branch->branch_id,
        'counter_id' => $counter->counter_id,
        'cashier_shift_id' => $shift1->shift_id,
        'user_id' => $cashier1->user_id,
        'subtotal' => 10.000,
        'vat_total' => 0.500,
        'grand_total' => 10.500,
        'payment_method' => 'CASH',
        'cash_amount' => 10.500,
        'change_given' => 0.000,
        'status' => 'DRAFT',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $closeFailed = false;
    try {
        $shiftService->close($shift1, 50.000, 0.000, 'Attempt close with unfinished sale', 5.000, $cashier1);
    } catch (\Exception $e) {
        $closeFailed = true;
        expect($e->getMessage())->toContain('unfinished sales');
    }
    expect($closeFailed)->toBeTrue();

    // Delete the pending sale
    DB::table('retail_sales')->where('id', $pendingSaleId)->delete();

    // 3. Create a completed retail sale for Shift 1
    $saleId = DB::table('retail_sales')->insertGetId([
        'receipt_no' => 'REC-TEST-001',
        'branch_id' => $branch->branch_id,
        'counter_id' => $counter->counter_id,
        'cashier_shift_id' => $shift1->shift_id,
        'user_id' => $cashier1->user_id,
        'subtotal' => 20.000,
        'vat_total' => 1.000,
        'grand_total' => 21.000,
        'payment_method' => 'CASH',
        'cash_amount' => 30.000,
        'change_given' => 9.000, // Net cash = 21.000
        'card_amount' => 0.000,
        'status' => 'COMPLETED',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($product && $batch && $uom) {
        DB::table('retail_sale_items')->insert([
            'retail_sale_id' => $saleId,
            'product_id' => $product->product_id,
            'batch_id' => $batch->batch_id,
            'uom_id' => $uom->uom_id,
            'quantity' => 2,
            'unit_price' => 10.000,
            'vat_rate' => 5.000,
            'vat_amount' => 1.000,
            'line_total' => 21.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // 4. Close Shift 1 (expected cash = float 50.000 + net cash 21.000 = 71.000)
    $closedShift1 = $shiftService->close(
        $shift1,
        71.000,
        0.000,
        'Closing Shift 1 reconciled',
        5.000,
        $cashier1
    );

    expect($closedShift1->status)->toBe('RECONCILED');
    expect((float) $closedShift1->variance)->toEqual(0.000);
    expect($closedShift1->report_snapshot)->not->toBeNull();
    expect($closedShift1->report_generated_at)->not->toBeNull();

    // Assert snapshot totals match sale totals
    $snapshot = $closedShift1->report_snapshot;
    expect($snapshot['shift']['sequence_label'])->toBe('Shift 1');
    expect($snapshot['sales_summary']['sales_count'])->toBe(1);
    expect($snapshot['sales_summary']['gross_sales'])->toEqual(21.000);
    expect($snapshot['sales_summary']['net_sales'])->toEqual(20.000);
    expect($snapshot['sales_summary']['vat'])->toEqual(1.000);
    expect($snapshot['payment_modes']['cash'])->toEqual(21.000);
    expect($snapshot['reconciliation']['opening_float'])->toEqual(50.000);
    expect($snapshot['reconciliation']['expected_cash'])->toEqual(71.000);
    expect($snapshot['reconciliation']['counted_cash'])->toEqual(71.000);
    expect($snapshot['reconciliation']['variance'])->toEqual(0.000);

    // 5. Open Shift 2 on the same counter with Cashier 2
    $shift2 = $shiftService->open($cashier2, $counter->counter_id, 40.000, 'Opening Shift 2 with Cashier 2');
    expect($shift2)->not->toBeNull();
    expect($shift2->status)->toBe('OPEN');
    expect($shift2->counter_id)->toBe($counter->counter_id);
    expect($shift2->user_id)->toBe($cashier2->user_id);
    expect($shift2->shift_sequence_label)->toBe('Shift 2');

    // Verify counter now shows exactly 1 OPEN shift
    $openCount = CashierShift::where('counter_id', $counter->counter_id)->where('status', 'OPEN')->count();
    expect($openCount)->toBe(1);

    // 6. Test print view renders correctly for both snapshot and live
    $this->actingAs($admin)
        ->get(route('shifts.print', $closedShift1))
        ->assertOk()
        ->assertSee('Shift 1')
        ->assertSee('21.000');

    // 7. TASK 1 Assertion: Close shift with variance above 5.000, approve via supervisor, assert print page reflects live approved status
    $closedShift2 = $shiftService->close(
        $shift2,
        50.000, // Expected is 40.000 -> Variance = +10.000 OMR (> 5.000 threshold)
        0.000,
        'Closing Shift 2 with variance over threshold',
        5.000,
        $cashier2
    );

    expect($closedShift2->status)->toBe('CLOSED');
    expect($closedShift2->variance_status)->toBe('FLAGGED');
    expect((float) $closedShift2->variance)->toEqual(10.000);

    // Approve the flagged shift
    $approvedShift2 = $shiftService->approve($closedShift2, $admin, 'Approved discrepancy');
    expect($approvedShift2->status)->toBe('RECONCILED');
    expect($approvedShift2->variance_status)->toBe('APPROVED');

    // Assert print view renders live status (RECONCILED and APPROVED) despite report snapshot having been created at close time
    $this->actingAs($admin)
        ->get(route('shifts.print', $approvedShift2))
        ->assertOk()
        ->assertSee('RECONCILED')
        ->assertSee('APPROVED');
});
