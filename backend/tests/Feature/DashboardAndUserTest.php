<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardAndUserTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_returns_tailored_payload_per_role(): void
    {
        $owner = User::where('email', 'owner@pos.com')->firstOrFail();
        Sanctum::actingAs($owner);
        $this->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('role', 'super_admin')
            ->assertJsonCount(7, 'sales_trend_7d')
            ->assertJsonStructure(['kpis', 'top_branches', 'top_products', 'recent_sales']);

        $warehouse = User::where('email', 'gudang@pos.com')->firstOrFail();
        Sanctum::actingAs($warehouse);
        $this->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('role', 'central_warehouse')
            ->assertJsonStructure(['kpis', 'stock_health', 'recent_transfers']);

        $cashier = User::where('email', 'kasir.bdg@pos.com')->firstOrFail();
        Sanctum::actingAs($cashier);
        $this->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('role', 'branch_cashier')
            ->assertJsonCount(7, 'sales_trend_7d')
            ->assertJsonStructure(['kpis', 'recent_sales', 'branch_low_stocks']);
    }

    public function test_user_management_rbac_and_crud_flow(): void
    {
        $cashier = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();
        Sanctum::actingAs($cashier);
        $this->getJson('/api/users')->assertStatus(403);

        $owner = User::where('email', 'owner@pos.com')->firstOrFail();
        $branchJkt = Branch::where('code', 'BR-JKT01')->firstOrFail();
        Sanctum::actingAs($owner);

        $this->getJson('/api/users')->assertStatus(200);

        $createRes = $this->postJson('/api/users', [
            'name' => 'Kasir Uji Coba',
            'email' => 'kasir.test@pos.com',
            'password' => 'secret123',
            'role' => 'branch_cashier',
            'branch_id' => $branchJkt->id,
            'phone' => '081299998888',
            'is_active' => true,
        ]);

        $createRes->assertStatus(201)->assertJsonPath('data.email', 'kasir.test@pos.com');
        $newUserId = $createRes->json('data.id');

        $this->putJson("/api/users/{$newUserId}", [
            'name' => 'Kasir Uji Updated',
            'email' => 'kasir.test@pos.com',
            'role' => 'branch_cashier',
            'branch_id' => $branchJkt->id,
            'is_active' => false,
        ])->assertStatus(200)->assertJsonPath('data.name', 'Kasir Uji Updated');

        // Pemilik akun tidak boleh menghapus dirinya sendiri
        $this->deleteJson("/api/users/{$owner->id}")->assertStatus(422);

        $this->deleteJson("/api/users/{$newUserId}")->assertStatus(200);
    }
}
