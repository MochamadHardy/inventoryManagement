<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StoreSaleRequest;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    /**
     * Resolve target branch ID based on authenticated user role.
     */
    protected function resolveActiveBranchId($user, ?int $requestedBranchId = null): ?int
    {
        if ($user->role === 'branch_cashier') {
            return $user->branch_id ? (int) $user->branch_id : null;
        }

        if ($requestedBranchId) {
            return $requestedBranchId;
        }

        if ($user->branch_id) {
            return (int) $user->branch_id;
        }

        // Default ke cabang toko aktif non-gudang pusat untuk Super Admin
        $storeBranch = Branch::where('is_active', true)
            ->orderBy('is_central_warehouse', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        return $storeBranch?->id;
    }

    /**
     * Hitung harga jual & konversi satuan secara otoritatif di server.
     */
    protected function resolveVariantPricingAndUnit(ProductVariant $variant, ?int $requestedUnitId, float $qty): array
    {
        $productUnits = $variant->product?->productUnits ?? collect();
        $baseProductUnit = $productUnits->firstWhere('is_base_unit', true) ?? $productUnits->first();

        if ($requestedUnitId) {
            $selectedProductUnit = $productUnits->firstWhere('unit_id', $requestedUnitId);
            if (! $selectedProductUnit) {
                throw ValidationException::withMessages([
                    'items' => ["Satuan yang dipilih tidak valid untuk produk '{$variant->product?->name}'."],
                ]);
            }
        } else {
            $selectedProductUnit = $baseProductUnit;
        }

        $unitId = $selectedProductUnit?->unit_id;
        $conversionFactor = $selectedProductUnit ? (float) $selectedProductUnit->conversion_factor : 1.0;
        if ($conversionFactor <= 0) {
            $conversionFactor = 1.0;
        }

        $baseQty = round($qty * $conversionFactor, 2);

        // 1. Cari harga spesifik untuk unit_id yang dipilih
        $matchingPrice = $variant->prices
            ->where('unit_id', $unitId)
            ->filter(fn ($p) => $qty >= (int) $p->min_quantity)
            ->sortByDesc('min_quantity')
            ->first();

        $priceMultiplier = 1.0;
        $appliedPriceType = 'retail';

        // 2. Fallback: jika satuan besar (misal Lusin) tidak punya entri harga tersendiri,
        // gunakan harga satuan dasar berdasarkan total kuantitas dalam base unit * faktor konversi
        if (! $matchingPrice && $baseProductUnit) {
            $matchingPrice = $variant->prices
                ->where('unit_id', $baseProductUnit->unit_id)
                ->filter(fn ($p) => $baseQty >= (int) $p->min_quantity)
                ->sortByDesc('min_quantity')
                ->first();

            if (! $matchingPrice) {
                $matchingPrice = $variant->prices
                    ->where('unit_id', $baseProductUnit->unit_id)
                    ->sortBy('min_quantity')
                    ->first();
            }

            $priceMultiplier = $conversionFactor;
        }

        if (! $matchingPrice) {
            $matchingPrice = $variant->prices->sortBy('min_quantity')->first();
        }

        $unitPrice = $matchingPrice
            ? round((float) $matchingPrice->selling_price * $priceMultiplier, 2)
            : 0.0;

        if ($matchingPrice) {
            $appliedPriceType = $matchingPrice->price_type;
        }

        $unitHpp = round((float) $variant->purchase_price * $conversionFactor, 2);

        return [
            'unit_id' => $unitId,
            'conversion_factor' => $conversionFactor,
            'base_qty' => $baseQty,
            'unit_price' => $unitPrice,
            'unit_hpp' => $unitHpp,
            'price_type' => $appliedPriceType,
        ];
    }

    /**
     * Get POS product catalog for the active branch with real-time stock.
     */
    public function catalog(Request $request): JsonResponse
    {
        $user = $request->user();
        $branchId = $this->resolveActiveBranchId(
            $user,
            $request->filled('branch_id') ? (int) $request->branch_id : null
        );

        if (! $branchId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cabang aktif POS tidak ditemukan.',
            ], 422);
        }

        $branch = Branch::where('is_active', true)->find($branchId);
        if (! $branch) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cabang yang dipilih tidak aktif atau tidak ditemukan.',
            ], 422);
        }

        $query = ProductVariant::query()
            ->where('is_active', true)
            ->whereHas('product', function ($q) use ($request) {
                $q->where('is_active', true);
                if ($request->filled('category_id')) {
                    $q->where('category_id', $request->category_id);
                }
            })
            ->with([
                'product.category',
                'product.productUnits.unit',
                'prices.unit',
                'branchStocks' => fn ($q) => $q->where('branch_id', $branchId),
            ]);

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhere('variant_name', 'like', "%{$search}%")
                  ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $variants = $query->orderBy('id', 'asc')->get()->map(function ($variant) {
            $stockRecord = $variant->branchStocks->first();

            return [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'variant_name' => $variant->variant_name,
                'purchase_price' => (float) $variant->purchase_price,
                'product' => $variant->product,
                'prices' => $variant->prices,
                'branch_stock' => $stockRecord ? [
                    'id' => $stockRecord->id,
                    'quantity' => (float) $stockRecord->quantity,
                    'reserved_quantity' => (float) $stockRecord->reserved_quantity,
                    'min_stock_alert' => (int) $stockRecord->min_stock_alert,
                ] : [
                    'id' => null,
                    'quantity' => 0.0,
                    'reserved_quantity' => 0.0,
                    'min_stock_alert' => 10,
                ],
            ];
        });

        return response()->json([
            'status' => 'success',
            'branch' => $branch,
            'data' => $variants,
        ]);
    }

    /**
     * Process a POS sale transaction with pessimistic locking & atomic ledger deduction.
     */
    public function checkout(StoreSaleRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        $branchId = $this->resolveActiveBranchId(
            $user,
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );

        if (! $branchId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cabang transaksi tidak valid.',
            ], 422);
        }

        $branch = Branch::where('is_active', true)->find($branchId);
        if (! $branch) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cabang yang dipilih tidak aktif.',
            ], 422);
        }

        $sale = DB::transaction(function () use ($validated, $user, $branch) {
            // Generate Nomor Invoice Unik: INV-YYYYMMDD-XXXX
            $dateCode = date('Ymd');
            $prefix = "INV-{$dateCode}-";
            $latestInvoice = Sale::where('invoice_number', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('invoice_number');

            $nextSeq = 1;
            if ($latestInvoice && preg_match('/-(\d+)$/', $latestInvoice, $matches)) {
                $nextSeq = ((int) $matches[1]) + 1;
            }
            $invoiceNumber = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

            $subtotal = 0.0;
            $preparedLines = [];
            $lockedStocks = [];

            foreach ($validated['items'] as $itemInput) {
                $variantId = (int) $itemInput['product_variant_id'];
                $qty = (float) $itemInput['quantity'];

                $variant = ProductVariant::with(['product.productUnits.unit', 'prices'])
                    ->where('is_active', true)
                    ->whereHas('product', fn ($q) => $q->where('is_active', true))
                    ->find($variantId);

                if (! $variant) {
                    throw ValidationException::withMessages([
                        'items' => ["Varian produk ID {$variantId} tidak ditemukan atau sedang nonaktif."],
                    ]);
                }

                $pricing = $this->resolveVariantPricingAndUnit(
                    $variant,
                    isset($itemInput['unit_id']) ? (int) $itemInput['unit_id'] : null,
                    $qty
                );

                $baseQty = $pricing['base_qty'];
                $unitPrice = $pricing['unit_price'];
                $unitHpp = $pricing['unit_hpp'];

                // Lock stok cabang terkait untuk mencegah race condition penjualan serentak
                if (! isset($lockedStocks[$variantId])) {
                    $lockedStocks[$variantId] = BranchStock::where('branch_id', $branch->id)
                        ->where('product_variant_id', $variantId)
                        ->lockForUpdate()
                        ->first();
                }

                $branchStock = $lockedStocks[$variantId];
                $availableQty = $branchStock ? (float) $branchStock->quantity : 0.0;

                if (! $branchStock || $availableQty < $baseQty) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Stok tidak mencukupi untuk '{$variant->product->name} ({$variant->variant_name})' di {$branch->name}. Tersedia: {$availableQty}, Dibutuhkan: {$baseQty}.",
                        ],
                    ]);
                }

                $itemDiscount = min($unitPrice, max(0.0, (float) ($itemInput['discount_per_item'] ?? 0)));
                $netUnitPrice = $unitPrice - $itemDiscount;
                $lineSubtotal = round($netUnitPrice * $qty, 2);
                $lineProfit = round(($netUnitPrice - $unitHpp) * $qty, 2);

                $stockBefore = $availableQty;
                $stockAfter = round($stockBefore - $baseQty, 2);
                $branchStock->quantity = $stockAfter;
                $branchStock->save();

                $subtotal += $lineSubtotal;

                $preparedLines[] = [
                    'product_variant_id' => $variantId,
                    'unit_id' => $pricing['unit_id'],
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'hpp' => $unitHpp,
                    'discount_per_item' => $itemDiscount,
                    'subtotal' => $lineSubtotal,
                    'profit' => $lineProfit,
                    'base_qty' => $baseQty,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                ];
            }

            $subtotal = round($subtotal, 2);
            $invoiceDiscount = min($subtotal, max(0.0, (float) ($validated['discount_amount'] ?? 0)));
            $taxAmount = max(0.0, (float) ($validated['tax_amount'] ?? 0));
            $finalAmount = round(max(0.0, $subtotal - $invoiceDiscount + $taxAmount), 2);

            $paymentMethod = $validated['payment_method'];
            $paidAmount = round((float) $validated['paid_amount'], 2);

            if ($paidAmount < $finalAmount) {
                throw ValidationException::withMessages([
                    'paid_amount' => [
                        'Nominal pembayaran (Rp ' . number_format($paidAmount, 0, ',', '.') . ') kurang dari total tagihan (Rp ' . number_format($finalAmount, 0, ',', '.') . ').',
                    ],
                ]);
            }

            $changeAmount = $paymentMethod === 'cash'
                ? round($paidAmount - $finalAmount, 2)
                : 0.0;

            $sale = Sale::create([
                'invoice_number' => $invoiceNumber,
                'branch_id' => $branch->id,
                'cashier_id' => $user->id,
                'customer_name' => ! empty(trim((string) ($validated['customer_name'] ?? '')))
                    ? trim((string) $validated['customer_name'])
                    : 'Pelanggan Umum',
                'subtotal' => $subtotal,
                'discount_amount' => $invoiceDiscount,
                'tax_amount' => $taxAmount,
                'final_amount' => $finalAmount,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => 'paid',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($preparedLines as $line) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_variant_id' => $line['product_variant_id'],
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'hpp' => $line['hpp'],
                    'discount_per_item' => $line['discount_per_item'],
                    'subtotal' => $line['subtotal'],
                    'profit' => $line['profit'],
                ]);

                // Catat pengurangan stok ke Kartu Stok (Inventory Ledger)
                StockMovement::create([
                    'branch_id' => $branch->id,
                    'product_variant_id' => $line['product_variant_id'],
                    'type' => 'sale',
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'quantity' => -$line['base_qty'],
                    'stock_before' => $line['stock_before'],
                    'stock_after' => $line['stock_after'],
                    'notes' => "Penjualan POS #{$invoiceNumber}",
                    'user_id' => $user->id,
                ]);
            }

            return $sale;
        });

        return response()->json([
            'status' => 'success',
            'message' => "Transaksi {$sale->invoice_number} berhasil diproses.",
            'data' => $sale->load(['branch', 'cashier', 'items.variant.product', 'items.unit']),
        ], 201);
    }

    /**
     * List historical sales filtered by role, branch, date range, payment method, and keyword.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Sale::with(['branch', 'cashier', 'items.variant.product', 'items.unit'])
            ->withSum('items as total_profit', 'profit')
            ->latest('id');

        if ($user->role === 'branch_cashier') {
            $query->where('branch_id', $user->branch_id);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%");
            });
        }

        $sales = $query->limit(200)->get();

        return response()->json([
            'status' => 'success',
            'summary' => [
                'total_transactions' => $sales->count(),
                'total_revenue' => round((float) $sales->sum('final_amount'), 2),
                'total_profit' => round((float) $sales->sum('total_profit'), 2),
            ],
            'data' => $sales,
        ]);
    }

    /**
     * Show single sale invoice detail.
     */
    public function show(Request $request, Sale $sale): JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'branch_cashier' && (int) $sale->branch_id !== (int) $user->branch_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke transaksi cabang lain.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $sale->load(['branch', 'cashier', 'items.variant.product', 'items.unit']),
        ]);
    }

    /**
     * Generate receipt PDF using DomPDF for 58mm, 80mm thermal paper, or A4.
     */
    public function receiptPdf(Request $request, Sale $sale): Response|JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'branch_cashier' && (int) $sale->branch_id !== (int) $user->branch_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses mencetak nota transaksi cabang lain.',
            ], 403);
        }

        $sale->load(['branch', 'cashier', 'items.variant.product', 'items.unit']);

        $size = $request->query('size', '80mm');
        if (! in_array($size, ['58mm', '80mm', 'a4'], true)) {
            $size = '80mm';
        }

        $pdf = Pdf::loadView('pdf.receipt', [
            'sale' => $sale,
            'size' => $size,
        ]);

        if ($size === 'a4') {
            $pdf->setPaper('a4', 'portrait');
        } else {
            // 1 mm = 2.83465 pt
            $widthPt = $size === '58mm' ? 164.41 : 226.77;
            $itemRowHeight = $size === '58mm' ? 54 : 46;
            $heightPt = max(340, 270 + ($sale->items->count() * $itemRowHeight));
            $pdf->setPaper([0, 0, $widthPt, $heightPt], 'portrait');
        }

        $filename = "nota-{$sale->invoice_number}-{$size}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }
}
