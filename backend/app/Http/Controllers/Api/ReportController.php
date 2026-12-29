<?php

namespace App\Http\Controllers\Api;

use App\Exports\SalesProfitReportExport;
use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    /**
     * Terapkan filter standar laporan pada query Builder (Eloquent maupun Query Builder).
     */
    protected function applySaleFilters($query, Request $request)
    {
        return $query
            ->when($request->filled('branch_id'), fn ($q) => $q->where('sales.branch_id', (int) $request->branch_id))
            ->when($request->filled('cashier_id'), fn ($q) => $q->where('sales.cashier_id', (int) $request->cashier_id))
            ->when($request->filled('payment_method'), fn ($q) => $q->where('sales.payment_method', $request->payment_method))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('sales.created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('sales.created_at', '<=', $request->date_to));
    }

    /**
     * Laporan Penjualan Harian/Bulanan & Omzet (GET /api/reports/sales).
     */
    public function sales(Request $request): JsonResponse
    {
        $groupBy = $request->query('group_by', 'daily') === 'monthly' ? 'monthly' : 'daily';
        $periodExpr = $groupBy === 'monthly'
            ? "DATE_FORMAT(sales.created_at, '%Y-%m')"
            : 'DATE(sales.created_at)';

        $baseQuery = $this->applySaleFilters(Sale::query(), $request);

        // 1. Ringkasan Metrik Utama
        $summaryRow = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(sales.subtotal), 0) as gross_subtotal')
            ->selectRaw('COALESCE(SUM(sales.discount_amount), 0) as total_invoice_discount')
            ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as total_revenue')
            ->first();

        $totalTransactions = (int) ($summaryRow->total_transactions ?? 0);
        $totalRevenue = round((float) ($summaryRow->total_revenue ?? 0), 2);

        $totalItemsQty = (float) $this->applySaleFilters(
            DB::table('sale_items')->join('sales', 'sale_items.sale_id', '=', 'sales.id'),
            $request
        )->sum('sale_items.quantity');

        // 2. Agregasi Harian atau Bulanan (SQL GROUP BY)
        $breakdown = (clone $baseQuery)
            ->selectRaw("{$periodExpr} as period")
            ->selectRaw('COUNT(*) as transactions_count')
            ->selectRaw('COALESCE(SUM(sales.subtotal), 0) as gross_subtotal')
            ->selectRaw('COALESCE(SUM(sales.discount_amount), 0) as discount_amount')
            ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as total_revenue')
            ->groupByRaw($periodExpr)
            ->orderByDesc('period')
            ->get();

        // 3. Rekap Per Metode Pembayaran
        $byPaymentMethod = (clone $baseQuery)
            ->selectRaw('sales.payment_method, COUNT(*) as transactions_count, COALESCE(SUM(sales.final_amount), 0) as total_revenue')
            ->groupBy('sales.payment_method')
            ->orderByDesc('total_revenue')
            ->get();

        // 4. Rekap Per Cabang
        $byBranch = (clone $baseQuery)
            ->join('branches', 'sales.branch_id', '=', 'branches.id')
            ->groupBy('sales.branch_id', 'branches.name', 'branches.code')
            ->selectRaw('sales.branch_id, branches.name as branch_name, branches.code as branch_code')
            ->selectRaw('COUNT(*) as transactions_count, COALESCE(SUM(sales.final_amount), 0) as total_revenue')
            ->orderByDesc('total_revenue')
            ->get();

        // 5. Daftar Nota Transaksi Terbaru Sesuai Filter
        $sales = (clone $baseQuery)
            ->with(['branch', 'cashier'])
            ->withCount('items')
            ->latest('sales.id')
            ->limit(200)
            ->get();

        // Daftar kasir untuk dropdown filter
        $cashiers = User::whereIn('role', ['super_admin', 'branch_cashier'])
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'branch_id']);

        return response()->json([
            'status' => 'success',
            'group_by' => $groupBy,
            'summary' => [
                'total_transactions' => $totalTransactions,
                'total_items_qty' => round($totalItemsQty, 2),
                'gross_subtotal' => round((float) ($summaryRow->gross_subtotal ?? 0), 2),
                'total_invoice_discount' => round((float) ($summaryRow->total_invoice_discount ?? 0), 2),
                'total_revenue' => $totalRevenue,
                'average_order_value' => $totalTransactions > 0 ? round($totalRevenue / $totalTransactions, 2) : 0,
            ],
            'breakdown' => $breakdown,
            'by_payment_method' => $byPaymentMethod,
            'by_branch' => $byBranch,
            'cashiers' => $cashiers,
            'data' => $sales,
        ]);
    }

    /**
     * Laporan Analisis Laba Kotor: Omzet vs HPP Modal (GET /api/reports/profit-loss).
     */
    public function profitLoss(Request $request): JsonResponse
    {
        $saleQuery = $this->applySaleFilters(Sale::query(), $request);

        // Ringkasan level Invoice
        $saleSummary = (clone $saleQuery)
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(sales.subtotal), 0) as gross_sales')
            ->selectRaw('COALESCE(SUM(sales.discount_amount), 0) as total_invoice_discount')
            ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as net_revenue')
            ->first();

        // Ringkasan level Item (HPP riil snapshot & diskon per item)
        $itemAggregateBase = $this->applySaleFilters(
            DB::table('sale_items')->join('sales', 'sale_items.sale_id', '=', 'sales.id'),
            $request
        );

        $itemSummary = (clone $itemAggregateBase)
            ->selectRaw('COALESCE(SUM(sale_items.quantity), 0) as total_units_sold')
            ->selectRaw('COALESCE(SUM(sale_items.discount_per_item * sale_items.quantity), 0) as total_item_discount')
            ->selectRaw('COALESCE(SUM(sale_items.hpp * sale_items.quantity), 0) as total_hpp')
            ->selectRaw('COALESCE(SUM(sale_items.profit), 0) as total_item_profit')
            ->first();

        $grossSales = round((float) ($saleSummary->gross_sales ?? 0), 2);
        $invoiceDiscount = round((float) ($saleSummary->total_invoice_discount ?? 0), 2);
        // Pendapatan bersih sebelum pajak = subtotal item - diskon nota
        $netRevenueExTax = round(max(0, $grossSales - $invoiceDiscount), 2);
        $totalHpp = round((float) ($itemSummary->total_hpp ?? 0), 2);
        $grossProfit = round($netRevenueExTax - $totalHpp, 2);
        $marginPct = $netRevenueExTax > 0 ? round(($grossProfit / $netRevenueExTax) * 100, 2) : 0.0;

        // Performa Laba Per Cabang (Subquery agar subtotal & diskon nota tidak terduplikasi oleh jumlah item)
        $itemHppPerSale = DB::table('sale_items')
            ->selectRaw('sale_id, SUM(hpp * quantity) as sale_hpp')
            ->groupBy('sale_id');

        $byBranchQuery = $this->applySaleFilters(
            DB::table('sales')
                ->join('branches', 'sales.branch_id', '=', 'branches.id')
                ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id')),
            $request
        )
            ->groupBy('sales.branch_id', 'branches.name', 'branches.code')
            ->selectRaw('sales.branch_id, branches.name as branch_name, branches.code as branch_code')
            ->selectRaw('COUNT(*) as transactions_count')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount), 0) as net_revenue')
            ->selectRaw('COALESCE(SUM(si_agg.sale_hpp), 0) as total_hpp')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
            ->orderByDesc('gross_profit')
            ->get()
            ->map(function ($row) {
                $rev = (float) $row->net_revenue;
                $profit = (float) $row->gross_profit;
                $row->net_revenue = round($rev, 2);
                $row->total_hpp = round((float) $row->total_hpp, 2);
                $row->gross_profit = round($profit, 2);
                $row->margin_pct = $rev > 0 ? round(($profit / $rev) * 100, 2) : 0.0;

                return $row;
            });

        // Analisis Profit per Varian Produk (Top Produk Berdasarkan Laba)
        $byProduct = (clone $itemAggregateBase)
            ->join('product_variants', 'sale_items.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->groupBy('sale_items.product_variant_id', 'product_variants.sku', 'product_variants.variant_name', 'products.name')
            ->selectRaw('sale_items.product_variant_id, product_variants.sku, product_variants.variant_name, products.name as product_name')
            ->selectRaw('COALESCE(SUM(sale_items.quantity), 0) as total_qty_sold')
            ->selectRaw('COALESCE(SUM(sale_items.unit_price * sale_items.quantity), 0) as gross_item_revenue')
            ->selectRaw('COALESCE(SUM(sale_items.discount_per_item * sale_items.quantity), 0) as total_item_discount')
            ->selectRaw('COALESCE(SUM(sale_items.subtotal), 0) as net_item_revenue')
            ->selectRaw('COALESCE(SUM(sale_items.hpp * sale_items.quantity), 0) as total_hpp')
            ->selectRaw('COALESCE(SUM(sale_items.profit), 0) as item_gross_profit')
            ->orderByDesc('item_gross_profit')
            ->get()
            ->map(function ($row) {
                $rev = (float) $row->net_item_revenue;
                $profit = (float) $row->item_gross_profit;
                $row->total_qty_sold = round((float) $row->total_qty_sold, 2);
                $row->gross_item_revenue = round((float) $row->gross_item_revenue, 2);
                $row->total_item_discount = round((float) $row->total_item_discount, 2);
                $row->net_item_revenue = round($rev, 2);
                $row->total_hpp = round((float) $row->total_hpp, 2);
                $row->item_gross_profit = round($profit, 2);
                $row->margin_pct = $rev > 0 ? round(($profit / $rev) * 100, 2) : 0.0;

                return $row;
            });

        // Tren Harian Laba Kotor
        $dailyTrend = $this->applySaleFilters(
            DB::table('sales')->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id')),
            $request
        )
            ->selectRaw('DATE(sales.created_at) as period')
            ->selectRaw('COUNT(*) as transactions_count')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount), 0) as net_revenue')
            ->selectRaw('COALESCE(SUM(si_agg.sale_hpp), 0) as total_hpp')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
            ->groupByRaw('DATE(sales.created_at)')
            ->orderByDesc('period')
            ->get();

        return response()->json([
            'status' => 'success',
            'summary' => [
                'total_transactions' => (int) ($saleSummary->total_transactions ?? 0),
                'total_units_sold' => round((float) ($itemSummary->total_units_sold ?? 0), 2),
                'gross_sales' => $grossSales,
                'total_item_discount' => round((float) ($itemSummary->total_item_discount ?? 0), 2),
                'total_invoice_discount' => $invoiceDiscount,
                'net_revenue' => $netRevenueExTax,
                'total_hpp' => $totalHpp,
                'gross_profit' => $grossProfit,
                'profit_margin_pct' => $marginPct,
            ],
            'by_branch' => $byBranchQuery,
            'by_product' => $byProduct,
            'daily_trend' => $dailyTrend,
        ]);
    }

    /**
     * Ekspor Laporan Penjualan & Laba Kotor ke Excel (.xlsx) menggunakan Maatwebsite Laravel Excel.
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        $filters = [
            'branch_id' => $request->filled('branch_id') ? (int) $request->branch_id : null,
            'cashier_id' => $request->filled('cashier_id') ? (int) $request->cashier_id : null,
            'payment_method' => $request->filled('payment_method') ? $request->payment_method : null,
            'date_from' => $request->filled('date_from') ? $request->date_from : null,
            'date_to' => $request->filled('date_to') ? $request->date_to : null,
        ];

        $stamp = date('Ymd_His');
        $filename = "laporan-penjualan-laba-{$stamp}.xlsx";

        return Excel::download(new SalesProfitReportExport($filters), $filename);
    }
}
