<?php

namespace Tests\Feature;

use App\Livewire\Harbor\HarborRequisitionManagement;
use App\Livewire\Promotions\PromotionManagement;
use App\Models\Branch;
use App\Models\Counter;
use App\Models\HarborRequisition;
use App\Models\Role;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Phase4SchemaSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected HarborRequisition $requisition;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Seed base database and Phase 4 demo data
        $this->seed();
        Artisan::call('db:seed', ['--class' => 'Phase4DemoSeeder']);

        // 2. Setup Super Admin user with full permissions
        $this->superAdmin = User::where('username', 'admin')->first()
            ?? User::where('email', 'admin@rmsc.om')->firstOrFail();

        $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->superAdmin->hasRole('Super Admin')) {
            $this->superAdmin->roles()->attach($superRole->role_id);
        }
        $this->superAdmin->load('roles.permissions');

        // 3. Ensure a requisition exists for testing
        $this->requisition = HarborRequisition::firstOrFail();
    }

    #[Test]
    public function it_returns_200_for_promotions_index()
    {
        $response = $this->actingAs($this->superAdmin)->get('/promotions');
        $response->assertStatus(200);
    }

    #[Test]
    public function it_returns_200_for_expiry_dashboard()
    {
        $response = $this->actingAs($this->superAdmin)->get('/expiry');
        $response->assertStatus(200);
    }

    #[Test]
    public function it_returns_200_for_harbor_vessels()
    {
        $response = $this->actingAs($this->superAdmin)->get('/harbor/vessels');
        $response->assertStatus(200);
    }

    #[Test]
    public function it_returns_200_for_harbor_requisitions()
    {
        $response = $this->actingAs($this->superAdmin)->get('/harbor/requisitions');
        $response->assertStatus(200);
    }

    #[Test]
    public function it_returns_200_for_harbor_requisitions_show()
    {
        $response = $this->actingAs($this->superAdmin)->get('/harbor/requisitions/' . $this->requisition->requisition_id);
        $response->assertStatus(200);
    }

    #[Test]
    public function it_returns_200_for_pos_terminal_with_open_shift()
    {
        $branch = Branch::where('branch_type', '!=', 'HARBOR')->first() ?? Branch::firstOrFail();
        $counter = Counter::firstOrCreate(
            ['counter_code' => 'CNT-SMOKE-01'],
            [
                'branch_id' => $branch->branch_id,
                'counter_name' => 'Smoke Counter',
                'terminal_id' => 'POS-SMOKE',
                'sales_channel' => 'RETAIL',
                'is_active' => true,
            ]
        );

        $shiftService = app(ShiftService::class);
        $shift = $shiftService->getCurrentShift($this->superAdmin);
        if (! $shift) {
            $shiftService->open($this->superAdmin, $counter->counter_id, 50.000);
        }

        $response = $this->actingAs($this->superAdmin)->get('/pos/terminal');
        $response->assertStatus(200);
    }

    #[Test]
    public function it_opens_promotion_management_create_modal_without_errors()
    {
        Livewire::actingAs($this->superAdmin)
            ->test(PromotionManagement::class)
            ->call('openCreateModal')
            ->assertSet('showModal', true)
            ->assertHasNoErrors();
    }

    #[Test]
    public function it_opens_harbor_requisition_create_modal_without_errors()
    {
        Livewire::actingAs($this->superAdmin)
            ->test(HarborRequisitionManagement::class)
            ->call('openCreateModal')
            ->assertSet('showModal', true)
            ->assertHasNoErrors();
    }
}
