<?php

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Role;
use App\Models\User;
use App\Services\Permit\Drivers\FakePermitExtractor;
use App\Services\Permit\PermitExtractionResult;
use App\Services\Permit\PermitScreenshotExtractor;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('terminal renders stock modal markup, check stock triggers, and updated drop zone text', function () {
    $this->seed();

    $cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $cashier->hasRole('Cashier')) {
        $cashier->roles()->attach($cashierRole->role_id);
    }

    $branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $counter = Counter::where('branch_id', $branch->branch_id)->firstOrFail();

    $shiftService = app(ShiftService::class);
    $shift = $shiftService->getCurrentShift($cashier);
    if (! $shift) {
        $shiftService->open($cashier, $counter->counter_id, 50.000);
    }

    $response = $this->actingAs($cashier)->get(route('pos.terminal'));

    $response->assertStatus(200);

    // Drop zone text includes Ctrl+V paste prompt
    $response->assertSee('Drop, browse, or press Ctrl+V to paste the screenshot');

    // Stock availability modal elements and shortcuts
    $response->assertSee('showStockModal');
    $response->assertSee('Check stock');
    $response->assertSee('F6');
    $response->assertSee('Stock Availability Across Locations');
    $response->assertSee(route('pos.stock-availability'));
    $response->assertSee('Total Sellable Stock');
    $response->assertSee('Warehouses');
    $response->assertSee('Retail shops');
});

test('pos permit extract endpoint accepts png upload and returns success', function () {
    $this->seed();

    $cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $cashier->hasRole('Cashier')) {
        $cashier->roles()->attach($cashierRole->role_id);
    }

    $branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $counter = Counter::where('branch_id', $branch->branch_id)->firstOrFail();

    $shiftService = app(ShiftService::class);
    $shift = $shiftService->getCurrentShift($cashier);
    if (! $shift) {
        $shiftService->open($cashier, $counter->counter_id, 50.000);
    }

    $fakeExtractor = new FakePermitExtractor();
    $fakeExtractor->setResult(new PermitExtractionResult(
        fields: [
            'civil_id' => '10459823',
            'holder_name' => 'Ahmed Al-Harthy',
            'permit_no' => 'ROP-10459823-26',
            'annual_limit' => 500.000,
            'used_amount' => 50.000,
            'remaining_amount' => 450.000,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-12-31',
            'verified_at' => now()->toDateTimeString(),
        ],
        confidences: [
            'civil_id' => 0.98,
            'holder_name' => 0.95,
            'remaining_amount' => 0.85,
        ],
        overallConfidence: 0.93,
        rawText: 'Sultanate of Oman Liquor Permit'
    ));

    $this->app->instance(PermitScreenshotExtractor::class, $fakeExtractor);

    $fakeImage = UploadedFile::fake()->createWithContent(
        'permit-paste-12345.png',
        "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15c4\x00\x00\x00\nIDATx\x9cc\x00\x01\x00\x00\x05\x00\x01\r\n-\xb4\x00\x00\x00\x00IEND\xaeB`\x82"
    );

    $response = $this->actingAs($cashier)->postJson(route('pos.permit.extract'), [
        'screenshot' => $fakeImage,
    ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'data' => [
            'fields' => [
                'civil_id' => '10459823',
                'holder_name' => 'Ahmed Al-Harthy',
                'remaining_amount' => 450.000,
            ],
            'overall_confidence' => 0.93,
        ],
    ]);
    expect($response->json('data.screenshot_token'))->not->toBeEmpty();
});

