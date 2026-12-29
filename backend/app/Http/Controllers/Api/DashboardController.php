<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockTransfer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Build a 7-day daily revenue & gross profit trend array (filling missing dates with 0).
     */
    protected function buildSevenDaySalesTrend(?int $branchId = null): array
    {
        $endDate = Carbon::today();
        $startDate = Carbon::today()->subDays(6);

        $itemHppPerSale = DB::table('sale_items')
            ->selectRaw('sale_id, SUM(hpp * quantity) as sale_hpp')
            ->groupBy('sale_id');

        $rows = DB::table('sales')
            ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereDate('sales.created_at', '>=', $startDate->toDateString())
            ->whereDate('sales.created_at', '<=', $endDate->toDateString())
            ->selectRaw('DATE(sales.created_at) as sale_date')
            ->selectRaw('COUNT(*) as transactions_count')
            ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as revenue')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
            ->groupByRaw('DATE(sales.created_at)')
            ->get()
            ->keyBy('sale_date');

        $trend = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $startDate->copy()->addDays($i);
            $key = $d->toDateString();
            $match = $rows->get($key);

            $trend[] = [
                'date' => $key,
                'label' => $d->translatedFormat('d M'),
                'transactions_count' => (int) ($match->transactions_count ?? 0),
                'revenue' => round((float) ($match->revenue ?? 0), 2),
                'gross_profit' => round((float) ($match->gross_profit ?? 0), 2),
            ];
        }

        return $trend;
    }

    /**
     * Return role-tailored live dashboard analytics.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = Carbon::today()->toDateString();

        $masterOverview = [
            'total_products' => Product::where('is_active', true)->count(),
            'total_variants' => ProductVariant::where('is_active', true)->count(),
            'active_branches' => Branch::where('is_active', true)->count(),
        ];

        $lowStockBase = BranchStock::query()
            ->whereColumn('quantity', '<=', 'min_stock_alert')
            ->whereHas('branch', fn ($q) => $q->where('is_active', true))
            ->whereHas('variant', fn ($q) => $q->where('is_active', true)->whereHas('product', fn ($p) => $p->where('is_active', true)));

        // =============================================================
        // 1. DASHBOARD SUPER ADMIN (OWNER PUSAT)
        // =============================================================
        if ($user->role === 'super_admin') {
            $itemHppPerSale = DB::table('sale_items')
                ->selectRaw('sale_id, SUM(hpp * quantity) as sale_hpp')
                ->groupBy('sale_id');

            $todayStats = DB::table('sales')
                ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
                ->whereDate('sales.created_at', $today)
                ->selectRaw('COUNT(*) as tx_count')
                ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as revenue')
                ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
                ->first();

            $monthStart = Carbon::now()->startOfMonth()->toDateString();
            $monthStats = DB::table('sales')
                ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
                ->whereDate('sales.created_at', '>=', $monthStart)
                ->selectRaw('COUNT(*) as tx_count')
                ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as revenue')
                ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
                ->first();

            $topBranches = DB::table('branches')
                ->leftJoin('sales', 'branches.id', '=', 'sales.branch_id')
                ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
                ->where('branches.is_central_warehouse', false)
                ->where('branches.is_active', true)
                ->groupBy('branches.id', 'branches.name', 'branches.code')
                ->selectRaw('branches.id, branches.name, branches.code')
                ->selectRaw('COUNT(sales.id) as transactions_count')
                ->selectRaw('COALESCE(SUM(sales.final_amount), 0) as total_revenue')
                ->selectRaw('COALESCE(SUM(CASE WHEN DATE(sales.created_at) = ? THEN sales.final_amount ELSE 0 END), 0) as today_revenue', [$today])
                ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount) - COALESCE(SUM(si_agg.sale_hpp), 0), 0) as gross_profit')
                ->orderByDesc('total_revenue')
                ->get();

            $topProducts = DB::table('sale_items')
                ->join('product_variants', 'sale_items.product_variant_id', '=', 'product_variants.id')
                ->join('products', 'product_variants.product_id', '=', 'products.id')
                ->groupBy('sale_items.product_variant_id', 'product_variants.sku', 'product_variants.variant_name', 'products.name')
                ->selectRaw('product_variants.sku, product_variants.variant_name, products.name as product_name')
                ->selectRaw('COALESCE(SUM(sale_items.quantity), 0) as total_qty')
                ->selectRaw('COALESCE(SUM(sale_items.subtotal), 0) as total_revenue')
                ->selectRaw('COALESCE(SUM(sale_items.profit), 0) as total_profit')
                ->orderByDesc('total_qty')
                ->limit(5)
                ->get();

            $recentSales = Sale::with(['branch', 'cashier'])
                ->withCount('items')
                ->latest('id')
                ->limit(5)
                ->get();

            return response()->json([
                'status' => 'success',
                'role' => 'super_admin',
                'master_overview' => $masterOverview,
                'kpis' => [
                    'today_revenue' => round((float) ($todayStats->revenue ?? 0), 2),
                    'today_transactions' => (int) ($todayStats->tx_count ?? 0),
                    'today_gross_profit' => round((float) ($todayStats->gross_profit ?? 0), 2),
                    'month_revenue' => round((float) ($monthStats->revenue ?? 0), 2),
                    'month_gross_profit' => round((float) ($monthStats->gross_profit ?? 0), 2),
                    'low_stock_alerts' => (clone $lowStockBase)->count(),
                    'pending_transfers' => StockTransfer::where('status', 'pending')->count(),
                    'in_transit_transfers' => StockTransfer::where('status', 'in_transit')->count(),
                ],
                'sales_trend_7d' => $this->buildSevenDaySalesTrend(null),
                'top_branches' => $topBranches,
                'top_products' => $topProducts,
                'recent_sales' => $recentSales,
            ]);
        }

        // =============================================================
        // 2. DASHBOARD KEPALA GUDANG PUSAT (CENTRAL WAREHOUSE)
        // =============================================================
        if ($user->role === 'central_warehouse') {
            $branchId = $user->branch_id;

            $warehouseStocks = BranchStock::where('branch_id', $branchId);
            $safeCount = (clone $warehouseStocks)->whereColumn('quantity', '>', 'min_stock_alert')->count();
            $criticalCount = (clone $warehouseStocks)->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'min_stock_alert')->count();
            $outCount = (clone $warehouseStocks)->where('quantity', '<=', 0)->count();

            $recentTransfers = StockTransfer::with(['fromBranch', 'toBranch'])
                ->withCount('items')
                ->where(function ($q) use ($branchId) {
                    $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId);
                })
                ->latest('id')
                ->limit(6)
                ->get();

            return response()->json([
                'status' => 'success',
                'role' => 'central_warehouse',
                'master_overview' => $masterOverview,
                'kpis' => [
                    'warehouse_total_qty' => round((float) BranchStock::where('branch_id', $branchId)->sum('quantity'), 2),
                    'warehouse_reserved_qty' => round((float) BranchStock::where('branch_id', $branchId)->sum('reserved_quantity'), 2),
                    'pending_transfers' => StockTransfer::where('from_branch_id', $branchId)->where('status', 'pending')->count(),
                    'in_transit_transfers' => StockTransfer::where('from_branch_id', $branchId)->where('status', 'in_transit')->count(),
                    'low_stock_alerts' => (clone $lowStockBase)->count(),
                ],
                'stock_health' => [
                    'safe' => $safeCount,
                    'critical' => $criticalCount,
                    'out_of_stock' => $outCount,
                ],
                'recent_transfers' => $recentTransfers,
            ]);
        }

        // =============================================================
        // 3. DASHBOARD KASIR CABANG (BRANCH CASHIER)
        // =============================================================
        $branchId = $user->branch_id;

        $branchToday = Sale::where('branch_id', $branchId)
            ->whereDate('created_at', $today)
            ->selectRaw('COUNT(*) as tx_count, COALESCE(SUM(final_amount), 0) as revenue')
            ->first();

        $myToday = Sale::where('branch_id', $branchId)
            ->where('cashier_id', $user->id)
            ->whereDate('created_at', $today)
            ->selectRaw('COUNT(*) as tx_count, COALESCE(SUM(final_amount), 0) as revenue')
            ->first();

        $recentBranchSales = Sale::with(['cashier'])
            ->withCount('items')
            ->where('branch_id', $branchId)
            ->latest('id')
            ->limit(5)
            ->get();

        $branchLowStocks = (clone $lowStockBase)
            ->with(['variant.product'])
            ->where('branch_id', $branchId)
            ->orderBy('quantity', 'asc')
            ->limit(5)
            ->get();

        return response()->json([
            'status' => 'success',
            'role' => 'branch_cashier',
            'master_overview' => $masterOverview,
            'kpis' => [
                'my_today_revenue' => round((float) ($myToday->revenue ?? 0), 2),
                'my_today_transactions' => (int) ($myToday->tx_count ?? 0),
                'branch_today_revenue' => round((float) ($branchToday->revenue ?? 0), 2),
                'branch_today_transactions' => (int) ($branchToday->tx_count ?? 0),
                'incoming_transfers' => StockTransfer::where('to_branch_id', $branchId)->where('status', 'in_transit')->count(),
                'branch_low_stock_alerts' => (clone $lowStockBase)->where('branch_id', $branchId)->count(),
            ],
            'sales_trend_7d' => $this->buildSevenDaySalesTrend($branchId),
            'recent_sales' => $recentBranchSales,
            'branch_low_stocks' => $branchLowStocks,
        ]);
    }
}
