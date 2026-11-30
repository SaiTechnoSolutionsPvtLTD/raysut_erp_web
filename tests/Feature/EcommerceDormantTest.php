<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
});

test('when ecommerce is disabled routes return 404 and sidebar hides online orders', function () {
    config(['ecommerce.enabled' => false]);

    // 1. Web routes under /ecommerce return 404
    $this->actingAs($this->admin)
        ->get('/ecommerce/orders')
        ->assertStatus(404);

    $this->actingAs($this->admin)
        ->get('/ecommerce/api-keys')
        ->assertStatus(404);

    // 2. API route returns 404
    $this->getJson('/api/v1/ecommerce/products')
        ->assertStatus(404);

    // 3. Sidebar does not contain Online Orders
    $dashRes = $this->actingAs($this->admin)->get('/dashboard');
    $dashRes->assertStatus(200);
    $dashRes->assertDontSee('Online Orders');
});

test('when ecommerce is enabled routes return 200 or 401 and sidebar shows online orders', function () {
    config(['ecommerce.enabled' => true]);

    // 1. Web routes under /ecommerce return 200 for authenticated staff
    $this->actingAs($this->admin)
        ->get('/ecommerce/orders')
        ->assertStatus(200);

    $this->actingAs($this->admin)
        ->get('/ecommerce/api-keys')
        ->assertStatus(200);

    // 2. API route without key returns 401 (reaches ecommerce.api middleware)
    $this->getJson('/api/v1/ecommerce/products')
        ->assertStatus(401);

    // 3. Sidebar contains Online Orders
    $dashRes = $this->actingAs($this->admin)->get('/dashboard');
    $dashRes->assertStatus(200);
    $dashRes->assertSee('Online Orders');
});
