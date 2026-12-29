<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportAndExcelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_non_owner_roles_cannot_access_reports_or_export(): void
    {
        $warehouse = User::where('email', 'gudang@pos.com')->firstOrFail();
        $cashier = User::where('email', 'kasir.jkt@pos.com')->firstOrFail();

        foreach ([$warehouse, $cashier] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/reports/sales')->assertStatus(403);
            $this->getJson('/api/reports/profit-loss')->assertStatus(403);
            $this->get('/api/reports/export/excel')->assertStatus(403);
        }
    }

    public function test_sales_profit_reports_and_xlsx_export_reconcile_accurately(): void
    {
        $owner = User::where('email', 'owner@pos.com')->firstOrFail();
        $branchJkt = Branch::where('code', 'BR-JKT01')->firstOrFail();
        $branchBdg = Branch::where('code', 'BR-BDG01')->firstOrFail();

        $kaosVariant = ProductVariant::where('sku', 'TSH-BLK-M')->firstOrFail(); // HPP 28.000, Retail 45.000, Grosir 38.000 (>=12)
        $kabelVariant = ProductVariant::where('sku', 'CBL-TYPC-1M')->firstOrFail(); // HPP 12.000, Retail 25.000
        $lsn = Unit::where('short_name', 'lsn')->firstOrFail();
        $pcs = Unit::where('short_name', 'pcs')->firstOrFail();

        Sanctum::actingAs($owner);

        // Transaksi 1 di Jakarta: 1 lsn Kaos (456.000, HPP 336.000) + diskon nota 6.000 -> Net 450.000, Profit 114.000
        $this->postJson('/api/pos/transactions', [
            'branch_id' => $branchJkt->id,
            'discount_amount' => 6000,
            'paid_amount' => 450000,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_variant_id' => $kaosVariant->id,
                    'unit_id' => $lsn->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertStatus(201);

        // Transaksi 2 di Bandung: 2 pcs Kabel (2 * 25.000 = 50.000, HPP 24.000) via QRIS -> Net 50.000, Profit 26.000
        $this->postJson('/api/pos/transactions', [
            'branch_id' => $branchBdg->id,
            'paid_amount' => 50000,
            'payment_method' => 'qris',
            'items' => [
                [
                    'product_variant_id' => $kabelVariant->id,
                    'unit_id' => $pcs->id,
                    'quantity' => 2,
                ],
            ],
        ])->assertStatus(201);

        $today = date('Y-m-d');

        // 1. Uji /api/reports/sales (Daily & Monthly)
        $salesDaily = $this->getJson("/api/reports/sales?group_by=daily&date_from={$today}&date_to={$today}");
        $salesDaily->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('group_by', 'daily')
            ->assertJsonPath('summary.total_transactions', 2);

        $this->assertEquals(506000.0, (float) $salesDaily->json('summary.gross_subtotal'));
        $this->assertEquals(6000.0, (float) $salesDaily->json('summary.total_invoice_discount'));
        $this->assertEquals(500000.0, (float) $salesDaily->json('summary.total_revenue'));

        $salesMonthly = $this->getJson('/api/reports/sales?group_by=monthly');
        $salesMonthly->assertStatus(200)->assertJsonPath('group_by', 'monthly');

        // 2. Uji /api/reports/profit-loss
        $plRes = $this->getJson("/api/reports/profit-loss?date_from={$today}&date_to={$today}");
        $plRes->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertEquals(500000.0, (float) $plRes->json('summary.net_revenue'));
        $this->assertEquals(360000.0, (float) $plRes->json('summary.total_hpp'));
        $this->assertEquals(140000.0, (float) $plRes->json('summary.gross_profit'));
        $this->assertEquals(28.0, (float) $plRes->json('summary.profit_margin_pct'));
        $this->assertCount(2, $plRes->json('by_branch'));
        $this->assertCount(2, $plRes->json('by_product'));

        // 3. Uji /api/reports/export/excel dan verifikasi 3 sheet .xlsx valid
        $exportRes = $this->get("/api/reports/export/excel?date_from={$today}&date_to={$today}");
        $exportRes->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $exportRes->headers->get('content-disposition'));

        $binaryFile = $exportRes->baseResponse->getFile();
        $spreadsheet = IOFactory::load($binaryFile->getPathname());
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertSame(['Ringkasan & Cabang', 'Rincian Transaksi', 'Rincian Item & HPP'], $sheetNames);
        $this->assertEquals(500000.0, (float) $spreadsheet->getSheetByName('Ringkasan & Cabang')->getCell('B8')->getValue());
        $this->assertEquals(360000.0, (float) $spreadsheet->getSheetByName('Ringkasan & Cabang')->getCell('B9')->getValue());
        $this->assertEquals(140000.0, (float) $spreadsheet->getSheetByName('Ringkasan & Cabang')->getCell('B10')->getValue());
    }
}
