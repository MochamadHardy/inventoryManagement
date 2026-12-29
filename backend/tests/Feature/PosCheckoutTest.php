<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    public function test_central_warehouse_cannot_access_pos_endpoints(): void
    {
        $warehouse = User::where('email', 'gudang@pos.com')->firstOrFail();
        Sanctum::actingAs($warehouse);

        $this->getJson('/api/pos/catalog')->assertStatus(403);
        $this->postJson('/api/pos/transactions', [])->assertStatus(403);
        $this->getJson('/api/pos/sales')->assertStatus(403);
    }

    public function test_cashier_checkout_applies_multi_unit_wholesale_pricing_and_deducts_stock(): void
    {
        $cashierJkt = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();
        $cashierBdg = User::where('email', 'kasir.bdg@pos.com')->firstOrFail();
        $branchJkt = Branch::where('code', 'BR-JKT01')->firstOrFail();

        $kaosVariant = ProductVariant::where('sku', 'TSH-BLK-M')->firstOrFail();
        $kabelVariant = ProductVariant::where('sku', 'CBL-TYPC-1M')->firstOrFail();

        $pcs = Unit::where('short_name', 'pcs')->firstOrFail();
        $lsn = Unit::where('short_name', 'lsn')->firstOrFail();

        $stockKaosBefore = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kaosVariant->id)
            ->value('quantity');
        $stockKabelBefore = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kabelVariant->id)
            ->value('quantity');

        Sanctum::actingAs($cashierJkt);

        $payload = [
            'customer_name' => 'Pelanggan Uji Test',
            'discount_amount' => 4000,
            'paid_amount' => 510000,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_variant_id' => $kaosVariant->id,
                    'unit_id' => $lsn->id, // 1 lusin = 12 pcs -> harga grosir 38.000 * 12 = 456.000
                    'quantity' => 1,
                    'discount_per_item' => 0,
                ],
                [
                    'product_variant_id' => $kabelVariant->id,
                    'unit_id' => $pcs->id, // 2 pcs -> retail 25.000 - 1.000 diskon = 24.000 * 2 = 48.000
                    'quantity' => 2,
                    'discount_per_item' => 1000,
                ],
            ],
        ];

        $response = $this->postJson('/api/pos/transactions', $payload);
        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.branch_id', $branchJkt->id)
            ->assertJsonPath('data.customer_name', 'Pelanggan Uji Test');

        $saleData = $response->json('data');
        $this->assertEquals(504000.00, (float) $saleData['subtotal']);
        $this->assertEquals(500000.00, (float) $saleData['final_amount']);
        $this->assertEquals(10000.00, (float) $saleData['change_amount']);

        // Verifikasi snapshot item pertama (1 lusin harga grosir)
        $kaosLine = collect($saleData['items'])->firstWhere('product_variant_id', $kaosVariant->id);
        $this->assertEquals(456000.00, (float) $kaosLine['unit_price']);
        $this->assertEquals(336000.00, (float) $kaosLine['hpp']);
        $this->assertEquals(120000.00, (float) $kaosLine['profit']);

        // Verifikasi stok cabang Jakarta berkurang atomik sesuai base unit (12 & 2)
        $stockKaosAfter = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kaosVariant->id)
            ->value('quantity');
        $stockKabelAfter = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kabelVariant->id)
            ->value('quantity');

        $this->assertEquals($stockKaosBefore - 12, $stockKaosAfter);
        $this->assertEquals($stockKabelBefore - 2, $stockKabelAfter);

        // Verifikasi kartu stok tercatat
        $movementKaos = StockMovement::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kaosVariant->id)
            ->where('reference_id', $saleData['id'])
            ->where('type', 'sale')
            ->first();
        $this->assertNotNull($movementKaos);
        $this->assertEquals(-12.00, (float) $movementKaos->quantity);

        // Verifikasi isolasi antar cabang: Kasir Bandung tidak boleh akses nota Jakarta
        Sanctum::actingAs($cashierBdg);
        $this->getJson("/api/pos/sales/{$saleData['id']}")->assertStatus(403);
    }

    public function test_checkout_rejects_insufficient_stock_and_rolls_back(): void
    {
        $cashierJkt = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();
        $branchJkt = Branch::where('code', 'BR-JKT01')->firstOrFail();
        $kaosVariant = ProductVariant::where('sku', 'TSH-BLK-M')->firstOrFail();

        $stockBefore = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kaosVariant->id)
            ->value('quantity');

        Sanctum::actingAs($cashierJkt);

        $response = $this->postJson('/api/pos/transactions', [
            'paid_amount' => 999999999,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_variant_id' => $kaosVariant->id,
                    'quantity' => 9999,
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $stockAfter = (float) BranchStock::where('branch_id', $branchJkt->id)
            ->where('product_variant_id', $kaosVariant->id)
            ->value('quantity');

        $this->assertEquals($stockBefore, $stockAfter);
    }

    public function test_checkout_rejects_insufficient_payment(): void
    {
        $cashierJkt = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();
        $kabelVariant = ProductVariant::where('sku', 'CBL-TYPC-1M')->firstOrFail();

        Sanctum::actingAs($cashierJkt);

        $response = $this->postJson('/api/pos/transactions', [
            'paid_amount' => 1000, // Kurang dari harga 25.000
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_variant_id' => $kabelVariant->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['paid_amount']);
    }

    public function test_super_admin_can_load_catalog_and_checkout_qris(): void
    {
        $owner = User::where('email', 'owner@pos.com')->firstOrFail();
        $branchJkt = Branch::where('code', 'BR-JKT01')->firstOrFail();
        $kabelVariant = ProductVariant::where('sku', 'CBL-TYPC-1M')->firstOrFail();

        Sanctum::actingAs($owner);

        $this->getJson("/api/pos/catalog?branch_id={$branchJkt->id}")
            ->assertStatus(200)
            ->assertJsonPath('branch.code', 'BR-JKT01');

        $res = $this->postJson('/api/pos/transactions', [
            'branch_id' => $branchJkt->id,
            'paid_amount' => 25000,
            'payment_method' => 'qris',
            'items' => [
                [
                    'product_variant_id' => $kabelVariant->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.payment_method', 'qris');
        $this->assertEquals(0.00, (float) $res->json('data.change_amount'));
    }

    public function test_receipt_pdf_renders_for_58mm_80mm_a4_and_enforces_branch_isolation(): void
    {
        $cashierJkt = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();
        $cashierBdg = User::where('email', 'kasir.bdg@pos.com')->firstOrFail();
        $kabelVariant = ProductVariant::where('sku', 'CBL-TYPC-1M')->firstOrFail();

        Sanctum::actingAs($cashierJkt);

        $checkoutRes = $this->postJson('/api/pos/transactions', [
            'paid_amount' => 30000,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_variant_id' => $kabelVariant->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertStatus(201);

        $saleId = $checkoutRes->json('data.id');

        foreach (['58mm', '80mm', 'a4'] as $size) {
            $pdfRes = $this->get("/api/pos/sales/{$saleId}/receipt-pdf?size={$size}");
            $pdfRes->assertStatus(200);
            $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());
        }

        // Kasir Bandung tidak boleh mencetak nota cabang Jakarta
        Sanctum::actingAs($cashierBdg);
        $this->getJson("/api/pos/sales/{$saleId}/receipt-pdf?size=80mm")->assertStatus(403);
    }
}
