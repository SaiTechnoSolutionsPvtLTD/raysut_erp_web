<?php

namespace Tests\Feature;

use App\Models\HarborRequisition;
use App\Models\Promotion;
use App\Models\StockBatch;
use App\Models\Vessel;
use Database\Seeders\Phase4DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase4_demo_seeder_can_run_twice_without_errors_or_duplicates(): void
    {
        // First run
        $this->seed(Phase4DemoSeeder::class);

        // Second run to verify complete idempotency
        $this->seed(Phase4DemoSeeder::class);

        // Assert 3 promotions exist and no duplicates
        $promotions = Promotion::whereIn('promo_code', [
            'PROMO-SPIRITS-10',
            'PROMO-BEER-B6G1',
            'PROMO-BUNDLE-3',
        ])->get();
        $this->assertCount(3, $promotions);

        // Assert 6 expiry demo batches exist and no duplicates
        $batches = StockBatch::whereIn('batch_number', [
            'BATCH-EXP-M05',
            'BATCH-EXP-P10',
            'BATCH-EXP-P25',
            'BATCH-EXP-P60',
            'BATCH-EXP-P85',
            'BATCH-EXP-P200',
        ])->get();
        $this->assertCount(6, $batches);

        // Assert 2 vessels exist and no duplicates
        $vessels = Vessel::whereIn('imo_number', [
            'IMO9910001',
            'IMO9920002',
        ])->get();
        $this->assertCount(2, $vessels);

        // Assert 2 harbor requisitions exist and no duplicates
        $requisitions = HarborRequisition::whereIn('requisition_no', [
            'HRQ-SLH-DEMO-001',
            'HRQ-SLH-DEMO-002',
        ])->get();
        $this->assertCount(2, $requisitions);

        $approvedReq = HarborRequisition::where('requisition_no', 'HRQ-SLH-DEMO-001')->first();
        $this->assertNotNull($approvedReq);
        $this->assertSame('APPROVED', $approvedReq->status);

        $draftReq = HarborRequisition::where('requisition_no', 'HRQ-SLH-DEMO-002')->first();
        $this->assertNotNull($draftReq);
        $this->assertSame('DRAFT', $draftReq->status);
    }
}
