<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\DutyAssessment;
use App\Models\DutyAssessmentItem;
use App\Models\HsCodeDutyRate;
use App\Models\ImportShipment;
use App\Models\LandedCostComponent;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\LandedCostService;
use App\Services\UomConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandedCostDutyTest extends TestCase
{
    use RefreshDatabase;

    private Uom $baseUom;
    private Uom $cartonUom;
    private ProductCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        // Basic UOM setup
        $this->baseUom   = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle']);
        $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton']);
        $this->category  = ProductCategory::firstOrCreate(['category_name' => 'Spirits'], ['category_code' => '01']);
    }

    private function makeProduct(string $sku, float $dutyRate = 0, float $packingRate = 0, bool $dutyFree = false, ?string $hsCode = null, int $cartonFactor = 12): Product
    {
        $product = Product::create([
            'sku_code'                  => $sku,
            'product_name'              => $sku,
            'category_id'               => $this->category->category_id,
            'base_uom_id'               => $this->baseUom->uom_id,
            'is_duty_free_eligible'     => $dutyFree,
            'customs_duty_rate_percent' => $dutyRate,
            'packing_charge_per_carton' => $packingRate,
            'hs_code'                   => $hsCode,
            'is_active'                 => true,
        ]);

        if ($cartonFactor > 1) {
            UomConversion::create([
                'product_id'        => $product->product_id,
                'from_uom_id'       => $this->cartonUom->uom_id,
                'to_uom_id'         => $this->baseUom->uom_id,
                'conversion_factor' => $cartonFactor,
                'is_active'         => true,
            ]);
        }

        return $product;
    }

    private function makeShipmentWithPO(array $productQtyPrices): ImportShipment
    {
        $supplier  = Supplier::first();
        $warehouse = Warehouse::first();

        $po = PurchaseOrder::create([
            'po_number'   => 'PO-TEST-' . uniqid(),
            'supplier_id' => $supplier->supplier_id,
            'warehouse_id'=> $warehouse->warehouse_id,
            'status'      => 'APPROVED',
            'order_date'  => today()->toDateString(),
        ]);

        foreach ($productQtyPrices as [$product, $qty, $unitCost]) {
            PurchaseOrderItem::create([
                'po_id'            => $po->po_id,
                'product_id'       => $product->product_id,
                'quantity_ordered' => $qty,
                'quantity_received'=> 0,
                'unit_cost'        => $unitCost,
            ]);
        }

        return ImportShipment::create([
            'shipment_ref'      => 'SHP-' . uniqid(),
            'po_id'             => $po->po_id,
            'port_of_entry'     => 'Sohar Port',
            'stage'             => 'CUSTOMS_CLEARANCE',
            'bayan_declaration_no' => 'BAYAN-TEST',
        ]);
    }

    // -------------------------------------------------------------------------
    // (a) Two products with different duty rates produce correct per-line duty
    // -------------------------------------------------------------------------
    public function test_per_product_duty_rates_produce_correct_line_amounts(): void
    {
        $p1 = $this->makeProduct('SKU-A', dutyRate: 5.0,   cartonFactor: 12);  // 5%
        $p2 = $this->makeProduct('SKU-B', dutyRate: 100.0, cartonFactor: 24);  // 100%

        $shipment = $this->makeShipmentWithPO([
            [$p1, 120, 10.0],  // CIF: 120 * 10 = 1200, duty = 60
            [$p2, 240, 5.0],   // CIF: 240 * 5  = 1200, duty = 1200
        ]);

        /** @var LandedCostService $lcs */
        $lcs   = app(LandedCostService::class);
        $lines = $lcs->buildLines($shipment);

        $this->assertCount(2, $lines);

        $lineA = collect($lines)->firstWhere('sku_code', 'SKU-A');
        $lineB = collect($lines)->firstWhere('sku_code', 'SKU-B');

        $this->assertEquals(1200.0, (float) $lineA['line_cif_value']);
        $this->assertEquals(5.0,    (float) $lineA['duty_rate_percent']);
        $this->assertEquals(60.0,   (float) $lineA['duty_amount']);

        $this->assertEquals(1200.0, (float) $lineB['line_cif_value']);
        $this->assertEquals(100.0,  (float) $lineB['duty_rate_percent']);
        $this->assertEquals(1200.0, (float) $lineB['duty_amount']);

        // Total duty = 60 + 1200 = 1260 (NOT 2400 * single rate)
        $totals = $lcs->totals($lines, []);
        $this->assertEquals(2400.0, $totals['total_cif']);
        $this->assertEquals(1260.0, $totals['total_duty']);

        // Effective rate = 1260 / 2400 * 100 = 52.5%
        $this->assertEqualsWithDelta(52.5, $totals['effective_rate'], 0.001);
    }

    // -------------------------------------------------------------------------
    // (b) Duty-free eligible product resolves to 0%
    // -------------------------------------------------------------------------
    public function test_duty_free_eligible_product_resolves_zero_rate(): void
    {
        $pDutyFree = $this->makeProduct('SKU-DF', dutyRate: 100.0, dutyFree: true);

        /** @var LandedCostService $lcs */
        $lcs  = app(LandedCostService::class);
        $rate = $lcs->resolveDutyRate($pDutyFree);

        $this->assertEquals(0.0, $rate, 'Duty-free eligible product must resolve 0 regardless of rate field.');
    }

    // -------------------------------------------------------------------------
    // (c) HS-code rate used when product rate is empty
    // -------------------------------------------------------------------------
    public function test_hs_code_rate_used_when_product_rate_is_zero(): void
    {
        HsCodeDutyRate::create([
            'hs_code'          => '220300',
            'duty_rate_percent'=> 50.0,
        ]);

        $pNoRate = $this->makeProduct('SKU-HS', dutyRate: 0.0, hsCode: '220300');

        /** @var LandedCostService $lcs */
        $lcs  = app(LandedCostService::class);
        $rate = $lcs->resolveDutyRate($pNoRate);

        $this->assertEquals(50.0, $rate, 'HS code rate should be used when product rate is 0.');
    }

    // -------------------------------------------------------------------------
    // (d) Freight BY_VALUE and BY_QTY, sum equals header total
    // -------------------------------------------------------------------------
    public function test_freight_allocated_by_value_sums_exactly_to_header(): void
    {
        $p1 = $this->makeProduct('SKU-X', dutyRate: 5.0, cartonFactor: 12);
        $p2 = $this->makeProduct('SKU-Y', dutyRate: 20.0, cartonFactor: 12);

        $shipment = $this->makeShipmentWithPO([
            [$p1, 120, 10.0],  // CIF 1200
            [$p2, 60,  20.0],  // CIF 1200
        ]);

        /** @var LandedCostService $lcs */
        $lcs   = app(LandedCostService::class);
        $lines = $lcs->buildLines($shipment);

        $freightAmt = 300.0;
        $components = [
            ['charge_type' => 'Freight', 'amount' => $freightAmt, 'allocation_method' => 'BY_VALUE'],
        ];

        $lcs->computeLandedCosts($lines, $components);

        // Allocated charges must sum exactly to 300.000
        $allocatedSum = array_sum(array_column($lines, 'allocated_charges'));
        $this->assertEqualsWithDelta($freightAmt, $allocatedSum, 0.001, 'BY_VALUE allocated charges must sum exactly to freight total.');

        // All line landed costs must sum to total_cif + total_duty + other_charges
        $totals = $lcs->totals($lines, $components);
        $landedSum = array_sum(array_column($lines, 'line_landed_cost'));
        $this->assertEqualsWithDelta($totals['total_landed'], $landedSum, 0.001, 'Line landed costs must sum to header total.');
    }

    public function test_freight_allocated_by_qty_sums_exactly(): void
    {
        $p1 = $this->makeProduct('SKU-Q1', dutyRate: 5.0, cartonFactor: 12);
        $p2 = $this->makeProduct('SKU-Q2', dutyRate: 20.0, cartonFactor: 12);

        $shipment = $this->makeShipmentWithPO([
            [$p1, 120, 10.0],
            [$p2, 240, 5.0],
        ]);

        /** @var LandedCostService $lcs */
        $lcs        = app(LandedCostService::class);
        $lines      = $lcs->buildLines($shipment);
        $components = [
            ['charge_type' => 'Port', 'amount' => 150.0, 'allocation_method' => 'BY_QTY'],
        ];

        $lcs->computeLandedCosts($lines, $components);

        $allocatedSum = array_sum(array_column($lines, 'allocated_charges'));
        $this->assertEqualsWithDelta(150.0, $allocatedSum, 0.001);
    }

    // -------------------------------------------------------------------------
    // (e) Landed cost per carton = per_base * conversion_factor
    // -------------------------------------------------------------------------
    public function test_landed_cost_per_carton_equals_per_base_times_factor(): void
    {
        $p = $this->makeProduct('SKU-CTN', dutyRate: 10.0, cartonFactor: 24);

        $shipment = $this->makeShipmentWithPO([[$p, 240, 5.0]]); // CIF = 1200

        /** @var LandedCostService $lcs */
        $lcs        = app(LandedCostService::class);
        $lines      = $lcs->buildLines($shipment);
        $components = [
            ['charge_type' => 'Freight', 'amount' => 120.0, 'allocation_method' => 'BY_VALUE'],
        ];

        $lcs->computeLandedCosts($lines, $components);

        $line = $lines[0];
        $this->assertEquals(10, $line['cartons']);  // 240 / 24

        // per_carton = per_base * factor
        $expected = round($line['landed_cost_per_base'] * 24, 3);
        $this->assertEqualsWithDelta($expected, (float) $line['landed_cost_per_carton'], 0.001);
    }

    // -------------------------------------------------------------------------
    // (f) Packing charges auto-calculate on assessment and quotation
    // -------------------------------------------------------------------------
    public function test_auto_packing_charge_on_assessment(): void
    {
        $p1 = $this->makeProduct('SKU-PCK1', dutyRate: 5.0, packingRate: 2.0, cartonFactor: 12); // 10 CTN * 2 = 20
        $p2 = $this->makeProduct('SKU-PCK2', dutyRate: 5.0, packingRate: 3.0, cartonFactor: 12); // 5 CTN * 3  = 15

        $shipment = $this->makeShipmentWithPO([
            [$p1, 120, 10.0],  // 10 cartons
            [$p2, 60,  10.0],  // 5 cartons
        ]);

        /** @var LandedCostService $lcs */
        $lcs   = app(LandedCostService::class);
        $lines = $lcs->buildLines($shipment);

        $autoPackingCharge = $lcs->autoPackingCharge($lines);
        $this->assertEqualsWithDelta(35.0, $autoPackingCharge, 0.001, 'Auto packing = 10*2 + 5*3 = 35');
    }

    public function test_auto_packing_charge_from_wholesale_items(): void
    {
        $p = $this->makeProduct('SKU-WS-PCK', dutyRate: 0.0, packingRate: 1.5, cartonFactor: 12);

        /** @var LandedCostService $lcs */
        $lcs   = app(LandedCostService::class);
        $items = [
            ['product_id' => $p->product_id, 'quantity' => 36], // 3 cartons * 1.5 = 4.5
        ];

        $charge = $lcs->autoPackingChargeFromItems($items);
        $this->assertEqualsWithDelta(4.5, $charge, 0.001);
    }

    // -------------------------------------------------------------------------
    // (g) Legacy assessment (no items) still opens without error
    // -------------------------------------------------------------------------
    public function test_legacy_assessment_loads_without_items(): void
    {
        $supplier  = Supplier::first();
        $warehouse = Warehouse::first();

        $po = PurchaseOrder::create([
            'po_number'   => 'PO-LEG-' . uniqid(),
            'supplier_id' => $supplier->supplier_id,
            'warehouse_id'=> $warehouse->warehouse_id,
            'status'      => 'APPROVED',
            'order_date'  => today()->toDateString(),
        ]);

        $shipment = ImportShipment::create([
            'shipment_ref'  => 'SHP-LEG-' . uniqid(),
            'po_id'         => $po->po_id,
            'port_of_entry' => 'Sohar Port',
            'stage'         => 'RECEIVED',
        ]);

        // Create a legacy assessment with NO items (single-rate style)
        $assessment = DutyAssessment::create([
            'shipment_id'       => $shipment->shipment_id,
            'cif_value'         => 5000.000,
            'duty_rate_percent' => 100.000,
            'duty_amount'       => 5000.000,
            'other_charges'     => 150.000,
            'total_landed_cost' => 10150.000,
            'assessed_date'     => today()->toDateString(),
        ]);

        LandedCostComponent::create([
            'assessment_id' => $assessment->assessment_id,
            'charge_type'   => 'Port Handling',
            'amount'        => 150.000,
        ]);

        // No DutyAssessmentItems -> this is a legacy assessment
        $this->assertCount(0, $assessment->items);

        // The assessment must still load and show its header values
        $loaded = DutyAssessment::with(['items', 'landedCostComponents'])->find($assessment->assessment_id);
        $this->assertNotNull($loaded);
        $this->assertEquals('5000.000', $loaded->cif_value);
        $this->assertCount(1, $loaded->landedCostComponents);
    }
}
