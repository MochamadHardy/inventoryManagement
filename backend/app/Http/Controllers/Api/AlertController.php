<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\UpdateMinStockAlertRequest;
use App\Models\BranchStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlertController extends Controller
{
    /**
     * Display low-stock alerts (quantity <= min_stock_alert) with SQL aggregate summaries.
     */
    public function lowStock(Request $request): JsonResponse
    {
        $user = $request->user();

        // Scope dasar berdasarkan role & active entities
        $roleQuery = BranchStock::query()
            ->whereColumn('branch_stocks.quantity', '<=', 'branch_stocks.min_stock_alert')
            ->whereHas('branch', fn ($q) => $q->where('is_active', true))
            ->whereHas('variant', function ($q) {
                $q->where('is_active', true)
                  ->whereHas('product', fn ($p) => $p->where('is_active', true));
            });

        // Kasir cabang hanya boleh melihat alert di cabangnya sendiri
        if ($user->role === 'branch_cashier') {
            $roleQuery->where('branch_stocks.branch_id', $user->branch_id);
        }

        // Agregasi per cabang (SQL GROUP BY) tetap mencakup seluruh cabang yang boleh diakses user
        $byBranch = (clone $roleQuery)
            ->join('branches', 'branch_stocks.branch_id', '=', 'branches.id')
            ->groupBy(
                'branch_stocks.branch_id',
                'branches.name',
                'branches.code',
                'branches.is_central_warehouse'
            )
            ->selectRaw('branch_stocks.branch_id, branches.name as branch_name, branches.code as branch_code, branches.is_central_warehouse')
            ->selectRaw('COUNT(*) as alert_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN branch_stocks.quantity <= 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count')
            ->orderByDesc('alert_count')
            ->get();

        // Scope filter cabang opsional untuk Owner / Gudang Pusat
        $scopedQuery = clone $roleQuery;
        if ($user->role !== 'branch_cashier' && $request->filled('branch_id')) {
            $scopedQuery->where('branch_stocks.branch_id', $request->branch_id);
        }

        // Agregasi ringkasan statistik sesuai filter cabang aktif
        $summaryRow = (clone $scopedQuery)
            ->selectRaw('COUNT(*) as total_alerts')
            ->selectRaw('COALESCE(SUM(CASE WHEN branch_stocks.quantity <= 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN branch_stocks.quantity > 0 THEN 1 ELSE 0 END), 0) as critical_count')
            ->first();

        // Query list detail dengan filter tambahan (severity & search)
        $listQuery = (clone $scopedQuery)->with([
            'branch',
            'variant.product.category',
        ]);

        if ($request->filled('severity')) {
            if ($request->severity === 'out_of_stock') {
                $listQuery->where('branch_stocks.quantity', '<=', 0);
            } elseif ($request->severity === 'critical') {
                $listQuery->where('branch_stocks.quantity', '>', 0);
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $listQuery->whereHas('variant', function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhere('variant_name', 'like', "%{$search}%")
                  ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $listQuery
            ->orderByRaw('(branch_stocks.quantity <= 0) DESC')
            ->orderByRaw('(branch_stocks.min_stock_alert - branch_stocks.quantity) DESC')
            ->orderBy('branch_stocks.quantity', 'asc');

        if ($request->filled('limit')) {
            $limit = max(1, min(100, (int) $request->integer('limit')));
            $listQuery->limit($limit);
        }

        $alerts = $listQuery->get();

        // Hitung stok yang sedang dalam perjalanan (In Transit) menuju cabang terkait agar tidak dobel restock
        $incomingMap = DB::table('stock_transfer_items')
            ->join('stock_transfers', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
            ->where('stock_transfers.status', 'in_transit')
            ->selectRaw('stock_transfers.to_branch_id as branch_id, stock_transfer_items.product_variant_id, SUM(stock_transfer_items.quantity_sent) as incoming_qty')
            ->groupBy('stock_transfers.to_branch_id', 'stock_transfer_items.product_variant_id')
            ->get()
            ->keyBy(fn ($row) => $row->branch_id . '_' . $row->product_variant_id);

        $alerts->transform(function ($stock) use ($incomingMap) {
            $key = $stock->branch_id . '_' . $stock->product_variant_id;
            $qty = (float) $stock->quantity;
            $minAlert = (int) $stock->min_stock_alert;

            $stock->incoming_transit_qty = (float) ($incomingMap->get($key)->incoming_qty ?? 0);
            $stock->deficit_qty = max(0, $minAlert - $qty);
            $stock->severity = $qty <= 0 ? 'out_of_stock' : 'critical';

            return $stock;
        });

        return response()->json([
            'status' => 'success',
            'summary' => [
                'total_alerts' => (int) ($summaryRow->total_alerts ?? 0),
                'out_of_stock_count' => (int) ($summaryRow->out_of_stock_count ?? 0),
                'critical_count' => (int) ($summaryRow->critical_count ?? 0),
                'affected_branches_count' => $byBranch->count(),
                'by_branch' => $byBranch,
            ],
            'data' => $alerts,
        ]);
    }

    /**
     * Update safety stock threshold (min_stock_alert) for a specific branch stock record.
     */
    public function updateMinAlert(UpdateMinStockAlertRequest $request, BranchStock $branchStock): JsonResponse
    {
        $branchStock->update([
            'min_stock_alert' => (int) $request->validated()['min_stock_alert'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Batas aman stok (Safety Stock) berhasil diperbarui.',
            'data' => $branchStock->fresh(['branch', 'variant.product']),
        ]);
    }
}
