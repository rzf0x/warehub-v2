<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Seller;
use App\Models\SellerDebtAdjustment;
use App\Models\StockInItem;
use App\Models\StockOutItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SellerDebtController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $periodId = $request->input('period_id');

        $sellersQuery = Seller::active()
            ->when($search, fn($q) => $q->where('seller_name', 'like', "%{$search}%"))
            ->orderBy('seller_name')
            ->get();

        $periods = Period::select('id', 'name')->get();

        $sellerDebts = $sellersQuery->map(function ($seller) use ($periodId) {
            // Stock In HPP Total
            $stockInHpp = (float) StockInItem::query()
                ->whereHas('productVariant.product', fn($pq) => $pq->where('seller_id', $seller->id))
                ->when($periodId, fn($sq) => $sq->whereHas('stockIn', fn($q) => $q->where('period_id', $periodId)))
                ->sum(DB::raw('qty * price'));

            // Stock Out HPP Total
            $stockOutHpp = (float) StockOutItem::query()
                ->whereHas('productVariant.product', fn($pq) => $pq->where('seller_id', $seller->id))
                ->when($periodId, fn($sq) => $sq->whereHas('stockOut', fn($q) => $q->where('period_id', $periodId)))
                ->sum(DB::raw('qty * price'));

            // Debt Adjustments Total
            $adjustments = (float) SellerDebtAdjustment::query()
                ->where('seller_id', $seller->id)
                ->when($periodId, fn($q) => $q->where('period_id', $periodId))
                ->sum('amount');

            $netDebt = $stockInHpp - $stockOutHpp + $adjustments;

            return [
                'id' => $seller->id,
                'uuid' => $seller->uuid,
                'seller_name' => $seller->seller_name,
                'phone' => $seller->phone,
                'stock_in_hpp' => $stockInHpp,
                'stock_out_hpp' => $stockOutHpp,
                'adjustments' => $adjustments,
                'net_debt' => $netDebt,
            ];
        });

        $summary = [
            'total_sellers' => $sellerDebts->count(),
            'total_stock_in_hpp' => $sellerDebts->sum('stock_in_hpp'),
            'total_stock_out_hpp' => $sellerDebts->sum('stock_out_hpp'),
            'total_net_debt' => $sellerDebts->sum('net_debt'),
        ];

        return Inertia::render('Superadmin/Finance/SellerDebt/Index', [
            'sellerDebts' => $sellerDebts,
            'periods' => $periods,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'period_id' => $periodId,
            ],
        ]);
    }

    public function show(Seller $seller, Request $request)
    {
        // Enforce UUID in URL for security (only if uuid column exists and is populated)
        if (! empty($seller->uuid) && $request->segment(4) === (string) $seller->id) {
            return redirect()->to(str_replace('/seller-debt/' . $seller->id, '/seller-debt/' . $seller->uuid, $request->getRequestUri()));
        }

        $periodId = $request->input('period_id');
        $search = $request->input('search');

        $stockInItems = StockInItem::with(['stockIn.warehouse', 'productVariant.product'])
            ->whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockIn', fn($sq) => $sq->where('period_id', $periodId)))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('productVariant', function ($vq) use ($search) {
                        $vq->where('sku', 'like', "%{$search}%")
                            ->orWhereHas('product', fn($pq) => $pq->where('product_name', 'like', "%{$search}%"));
                    })->orWhereHas('stockIn', fn($siq) => $siq->where('invoice_number', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'stock_in_page')
            ->withQueryString();

        $stockOutItems = StockOutItem::with(['stockOut.store', 'productVariant.product'])
            ->whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockOut', fn($sq) => $sq->where('period_id', $periodId)))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('productVariant', function ($vq) use ($search) {
                        $vq->where('sku', 'like', "%{$search}%")
                            ->orWhereHas('product', fn($pq) => $pq->where('product_name', 'like', "%{$search}%"));
                    })->orWhereHas('stockOut.store', fn($stq) => $stq->where('store_name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'stock_out_page')
            ->withQueryString();

        $adjustments = SellerDebtAdjustment::with('period')
            ->where('seller_id', $seller->id)
            ->when($periodId, fn($q) => $q->where('period_id', $periodId))
            ->latest()
            ->get();

        $stockInTotals = StockInItem::whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockIn', fn($sq) => $sq->where('period_id', $periodId)))
            ->selectRaw('COALESCE(SUM(qty), 0) as total_qty, COALESCE(SUM(qty * price), 0) as total_hpp')
            ->first();

        $stockOutTotals = StockOutItem::whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockOut', fn($sq) => $sq->where('period_id', $periodId)))
            ->selectRaw('COALESCE(SUM(qty), 0) as total_qty, COALESCE(SUM(qty * price), 0) as total_hpp')
            ->first();

        $stockInHpp = (float) ($stockInTotals->total_hpp ?? 0);
        $stockOutHpp = (float) ($stockOutTotals->total_hpp ?? 0);
        $stockInQty = (int) ($stockInTotals->total_qty ?? 0);
        $stockOutQty = (int) ($stockOutTotals->total_qty ?? 0);

        $totalAdjustment = (float) $adjustments->sum('amount');
        $netDebt = $stockInHpp - $stockOutHpp + $totalAdjustment;
        $liquidationRate = $stockInHpp > 0 ? round(($stockOutHpp / $stockInHpp) * 100, 1) : 0;

        $seller->load('brand:id,name');
        $seller->loadCount(['products', 'stores']);

        return Inertia::render('Superadmin/Finance/SellerDebt/Show', [
            'seller' => $seller,
            'stockInItems' => $stockInItems,
            'stockOutItems' => $stockOutItems,
            'adjustments' => $adjustments,
            'periods' => Period::select('id', 'name')->get(),
            'stats' => [
                'stock_in_hpp' => $stockInHpp,
                'stock_out_hpp' => $stockOutHpp,
                'total_adjustment' => $totalAdjustment,
                'net_debt' => $netDebt,
                'stock_in_qty' => $stockInQty,
                'stock_out_qty' => $stockOutQty,
                'liquidation_rate' => $liquidationRate,
                'active_products_count' => $seller->products_count,
                'stores_count' => $seller->stores_count,
            ],
            'filters' => [
                'period_id' => $periodId,
                'search' => $search,
            ],
        ]);
    }

    public function sizeDetail(Seller $seller, Request $request)
    {
        // Enforce UUID in URL for security (only if uuid column exists and is populated)
        if (! empty($seller->uuid) && $request->segment(4) === (string) $seller->id) {
            return redirect()->to(str_replace('/seller-debt/' . $seller->id, '/seller-debt/' . $seller->uuid, $request->getRequestUri()));
        }

        $periodId = $request->input('period_id');

        $seller->load('brand:id,name');
        $seller->loadCount(['products', 'stores']);

        $sizeData = $this->buildSellerSizeStockBreakdown($seller, $periodId !== null && $periodId !== '' ? (string) $periodId : null);

        return Inertia::render('Superadmin/Finance/SellerDebt/SizeDetail', [
            'seller' => $seller,
            'sizeBreakdown' => $sizeData['sizes'],
            'sizeBreakdownSummary' => $sizeData['summary'],
            'periods' => Period::select('id', 'name')->get(),
            'filters' => [
                'period_id' => $periodId,
            ],
        ]);
    }

    /**
     * Lazy-loaded JSON list of Stock In & Stock Out documents that contain a specific variant
     * so admins can jump straight to the edit page to fix negative Sisa Qty / Sisa Bon.
     */
    public function sizeVariantTransactions(Seller $seller, Request $request)
    {
        $variantId = (int) $request->input('variant_id');
        $periodId = $request->input('period_id');
        $periodFilter = $periodId !== null && $periodId !== '' ? (string) $periodId : null;

        if ($variantId <= 0) {
            return response()->json(['stock_ins' => [], 'stock_outs' => []]);
        }

        $stockIns = DB::table('stock_in_items as sii')
            ->join('stock_ins as si', 'si.id', '=', 'sii.stock_in_id')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('periods as per', 'per.id', '=', 'si.period_id')
            ->where('p.seller_id', $seller->id)
            ->where('sii.product_variant_id', $variantId)
            ->when($periodFilter, fn ($q) => $q->where('si.period_id', $periodFilter))
            ->selectRaw('
                si.id,
                si.invoice_number,
                si.date,
                COALESCE(per.name, "-") as period_name,
                SUM(sii.qty) as qty,
                AVG(sii.price) as unit_price,
                SUM(sii.qty * sii.price) as subtotal_hpp
            ')
            ->groupBy('si.id', 'si.invoice_number', 'si.date', 'per.name')
            ->orderByDesc('si.date')
            ->orderByDesc('si.id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'ref' => (string) ($row->invoice_number ?? "Stock In #{$row->id}"),
                'date' => (string) ($row->date ?? ''),
                'period_name' => (string) $row->period_name,
                'qty' => (int) $row->qty,
                'unit_price' => (float) $row->unit_price,
                'subtotal_hpp' => (float) $row->subtotal_hpp,
                'source' => 'single',
                'edit_url' => "/superadmin/warehouse/stock-in/{$row->id}/edit",
            ])
            ->values();

        $bundleQtyCol = \Illuminate\Support\Facades\Schema::hasColumn('bundle_items', 'quantity') ? 'quantity' : 'qty';

        $singleOuts = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('stores as st', 'st.id', '=', 'so.store_id')
            ->leftJoin('periods as per', 'per.id', '=', 'so.period_id')
            ->where('p.seller_id', $seller->id)
            ->where('soi.product_variant_id', $variantId)
            ->where(function ($q) {
                $q->where('p.product_type', '!=', 'bundle')
                    ->orWhereNull('p.product_type');
            })
            ->when($periodFilter, fn ($q) => $q->where('so.period_id', $periodFilter))
            ->selectRaw('
                so.id,
                COALESCE(st.store_name, "Penjualan Umum") as store_name,
                so.date,
                COALESCE(per.name, "-") as period_name,
                soi.qty as qty,
                soi.price as unit_price,
                (soi.qty * soi.price) as subtotal_hpp,
                "single" as source
            ');

        $bundleOuts = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('bundle_items as bi', 'bi.bundle_variant_id', '=', 'pv.id')
            ->join('product_variants as cpv', 'cpv.id', '=', 'bi.component_variant_id')
            ->leftJoin('stores as st', 'st.id', '=', 'so.store_id')
            ->leftJoin('periods as per', 'per.id', '=', 'so.period_id')
            ->where('p.seller_id', $seller->id)
            ->where('p.product_type', '=', 'bundle')
            ->where('cpv.id', $variantId)
            ->when($periodFilter, fn ($q) => $q->where('so.period_id', $periodFilter))
            ->selectRaw("
                so.id,
                COALESCE(st.store_name, \"Penjualan Umum\") as store_name,
                so.date,
                COALESCE(per.name, \"-\") as period_name,
                (soi.qty * bi.{$bundleQtyCol}) as qty,
                COALESCE(cpv.price, 0) as unit_price,
                (soi.qty * bi.{$bundleQtyCol} * cpv.price) as subtotal_hpp,
                \"bundle\" as source
            ");

        $stockOuts = DB::query()
            ->fromSub($singleOuts->unionAll($bundleOuts), 'tx_out')
            ->selectRaw('
                id,
                store_name,
                date,
                period_name,
                source,
                SUM(qty) as qty,
                AVG(unit_price) as unit_price,
                SUM(subtotal_hpp) as subtotal_hpp
            ')
            ->groupBy('id', 'store_name', 'date', 'period_name', 'source')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'ref' => (string) $row->store_name,
                'date' => (string) ($row->date ?? ''),
                'period_name' => (string) $row->period_name,
                'qty' => (int) $row->qty,
                'unit_price' => (float) $row->unit_price,
                'subtotal_hpp' => (float) $row->subtotal_hpp,
                'source' => (string) $row->source,
                'edit_url' => "/superadmin/warehouse/stock-out/{$row->id}/edit",
            ])
            ->values();

        return response()->json([
            'stock_ins' => $stockIns,
            'stock_outs' => $stockOuts,
        ]);
    }

    /**
     * Build mutation-based Sisa Bon (Stock In - Stock Out, including bundle expansion)
     * grouped by apparel size for a seller, plus current physical stock from `stocks` for comparison.
     *
     * @return array{sizes: array<int, array<string, mixed>>, summary: array<string, int|float>}
     */
    private function buildSellerSizeStockBreakdown(Seller $seller, ?string $periodId = null): array
    {
        // 1. Stock In aggregated per variant
        $stockInGrouped = DB::table('stock_in_items as sii')
            ->join('stock_ins as si', 'si.id', '=', 'sii.stock_in_id')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.seller_id', $seller->id)
            ->when($periodId, fn ($q) => $q->where('si.period_id', $periodId))
            ->selectRaw('
                pv.id as variant_id,
                pv.sku,
                p.product_name,
                pv.size,
                pv.color,
                COALESCE(pv.price, 0) as variant_price,
                COALESCE(sii.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                AVG(sii.price) as avg_price,
                SUM(sii.qty) as in_qty,
                SUM(sii.qty * sii.price) as in_hpp
            ')
            ->groupBy(
                'pv.id',
                'pv.sku',
                'p.product_name',
                'pv.size',
                'pv.color',
                'pv.price',
                DB::raw('COALESCE(sii.konveksi_id, p.konveksi_id, 0)')
            )
            ->get();

        // 2. Stock Out (Single + Bundle expanded) aggregated per variant
        $stockOutSingleQuery = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.seller_id', $seller->id)
            ->where(function ($q) {
                $q->where('p.product_type', '!=', 'bundle')
                    ->orWhereNull('p.product_type');
            })
            ->when($periodId, fn ($q) => $q->where('so.period_id', $periodId))
            ->selectRaw('
                pv.id as variant_id,
                pv.sku,
                p.product_name,
                pv.size,
                pv.color,
                COALESCE(pv.price, 0) as variant_price,
                COALESCE(soi.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                CASE WHEN soi.price > 0 THEN soi.price ELSE COALESCE(pv.price, 0) END as unit_price,
                soi.qty as out_qty,
                (soi.qty * soi.price) as out_hpp
            ');

        $bundleQtyCol = \Illuminate\Support\Facades\Schema::hasColumn('bundle_items', 'quantity') ? 'quantity' : 'qty';

        $stockOutBundleQuery = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('bundle_items as bi', 'bi.bundle_variant_id', '=', 'pv.id')
            ->join('product_variants as cpv', 'cpv.id', '=', 'bi.component_variant_id')
            ->join('products as cp', 'cp.id', '=', 'cpv.product_id')
            ->where('p.seller_id', $seller->id)
            ->where('p.product_type', '=', 'bundle')
            ->when($periodId, fn ($q) => $q->where('so.period_id', $periodId))
            ->selectRaw("
                cpv.id as variant_id,
                cpv.sku,
                cp.product_name,
                cpv.size,
                cpv.color,
                COALESCE(cpv.price, 0) as variant_price,
                COALESCE(cp.konveksi_id, 0) as konveksi_id,
                COALESCE(cpv.price, 0) as unit_price,
                (soi.qty * bi.{$bundleQtyCol}) as out_qty,
                (soi.qty * bi.{$bundleQtyCol} * cpv.price) as out_hpp
            ");

        $stockOutGrouped = DB::query()
            ->fromSub($stockOutSingleQuery->unionAll($stockOutBundleQuery), 'combined_out')
            ->selectRaw('
                variant_id,
                sku,
                product_name,
                size,
                color,
                variant_price,
                konveksi_id,
                AVG(unit_price) as avg_price,
                SUM(out_qty) as out_qty,
                SUM(out_hpp) as out_hpp
            ')
            ->groupBy('variant_id', 'sku', 'product_name', 'size', 'color', 'variant_price', 'konveksi_id')
            ->get();

        // 3. Merge into variant map keyed by variant_id
        $variantMap = [];
        $konveksiIds = [];

        foreach ($stockInGrouped as $row) {
            $vid = (int) $row->variant_id;
            $kid = (int) $row->konveksi_id;
            if ($kid > 0) {
                $konveksiIds[$kid] = true;
            }

            if (! isset($variantMap[$vid])) {
                $variantMap[$vid] = [
                    'variant_id' => $vid,
                    'sku' => (string) $row->sku,
                    'product_name' => (string) $row->product_name,
                    'size' => (string) ($row->size ?? ''),
                    'color' => (string) ($row->color ?? '-'),
                    'unit_hpp' => (float) ($row->avg_price > 0 ? $row->avg_price : $row->variant_price),
                    'konveksi_id' => $kid,
                    'in_qty' => 0,
                    'in_hpp' => 0.0,
                    'out_qty' => 0,
                    'out_hpp' => 0.0,
                    'current_stock' => 0,
                ];
            }

            $variantMap[$vid]['in_qty'] += (int) $row->in_qty;
            $variantMap[$vid]['in_hpp'] += (float) $row->in_hpp;
            if ($variantMap[$vid]['konveksi_id'] === 0 && $kid > 0) {
                $variantMap[$vid]['konveksi_id'] = $kid;
            }
            if ((float) $row->avg_price > 0) {
                $variantMap[$vid]['unit_hpp'] = (float) $row->avg_price;
            }
        }

        foreach ($stockOutGrouped as $row) {
            $vid = (int) $row->variant_id;
            $kid = (int) $row->konveksi_id;
            if ($kid > 0) {
                $konveksiIds[$kid] = true;
            }

            if (! isset($variantMap[$vid])) {
                $variantMap[$vid] = [
                    'variant_id' => $vid,
                    'sku' => (string) $row->sku,
                    'product_name' => (string) $row->product_name,
                    'size' => (string) ($row->size ?? ''),
                    'color' => (string) ($row->color ?? '-'),
                    'unit_hpp' => (float) ($row->avg_price > 0 ? $row->avg_price : $row->variant_price),
                    'konveksi_id' => $kid,
                    'in_qty' => 0,
                    'in_hpp' => 0.0,
                    'out_qty' => 0,
                    'out_hpp' => 0.0,
                    'current_stock' => 0,
                ];
            }

            $variantMap[$vid]['out_qty'] += (int) $row->out_qty;
            $variantMap[$vid]['out_hpp'] += (float) $row->out_hpp;
            if ($variantMap[$vid]['konveksi_id'] === 0 && $kid > 0) {
                $variantMap[$vid]['konveksi_id'] = $kid;
            }
            if ($variantMap[$vid]['unit_hpp'] <= 0 && (float) $row->avg_price > 0) {
                $variantMap[$vid]['unit_hpp'] = (float) $row->avg_price;
            }
        }

        // 4. Attach current physical stock from `stocks` table for reference comparison
        if (! empty($variantMap)) {
            $physicalStocks = DB::table('stocks')
                ->whereIn('product_variant_id', array_keys($variantMap))
                ->selectRaw('product_variant_id, COALESCE(SUM(qty), 0) as qty')
                ->groupBy('product_variant_id')
                ->pluck('qty', 'product_variant_id');

            foreach ($physicalStocks as $vid => $qty) {
                if (isset($variantMap[(int) $vid])) {
                    $variantMap[(int) $vid]['current_stock'] = (int) $qty;
                }
            }
        }

        // 5. Fetch konveksi names
        $konveksiNames = empty($konveksiIds)
            ? []
            : \App\Models\Konveksi::whereIn('id', array_keys($konveksiIds))
                ->pluck('name', 'id')
                ->all();

        $sizeRankMap = [
            'XXS' => 1,
            'XS' => 2,
            'S' => 3,
            'M' => 4,
            'ML' => 5,
            'M-L' => 5,
            'L' => 6,
            'L-XL' => 7,
            'XL' => 8,
            'XXL' => 9,
            '2XL' => 9,
            'XXXL' => 10,
            '3XL' => 10,
            'XXXXL' => 11,
            '4XL' => 11,
            'XXXXXL' => 12,
            '5XL' => 12,
            '6XL' => 13,
            '7XL' => 14,
            '8XL' => 15,
            'STANDAR' => 50,
            'STANDARD' => 50,
            'ALL SIZE' => 51,
            'ALLSIZE' => 51,
            'JUMBO' => 52,
        ];

        $getSizeRank = static function (string $size) use ($sizeRankMap): int {
            $norm = strtoupper(trim((string) preg_replace('/\s+/', ' ', $size)));
            if (isset($sizeRankMap[$norm])) {
                return $sizeRankMap[$norm];
            }
            if ($norm === 'TANPA SIZE' || $norm === '-') {
                return 950;
            }
            if (is_numeric($norm)) {
                return 100 + (int) $norm;
            }

            return 900;
        };

        // 6. Group by normalized size
        $grouped = [];
        $grandInQty = 0;
        $grandInHpp = 0.0;
        $grandOutQty = 0;
        $grandOutHpp = 0.0;
        $grandStock = 0;
        $grandDebt = 0.0;
        $grandPhysicalStock = 0;
        $grandSkus = 0;

        foreach ($variantMap as $item) {
            $rawSize = trim((string) preg_replace('/\s+/', ' ', $item['size']));
            $sizeLabel = $rawSize !== '' ? strtoupper($rawSize) : 'TANPA SIZE';
            $sisaQty = $item['in_qty'] - $item['out_qty'];
            $sisaBon = $item['in_hpp'] - $item['out_hpp'];

            if (! isset($grouped[$sizeLabel])) {
                $grouped[$sizeLabel] = [
                    'size' => $sizeLabel,
                    'in_qty' => 0,
                    'in_hpp' => 0.0,
                    'out_qty' => 0,
                    'out_hpp' => 0.0,
                    'total_stock' => 0,
                    'total_debt' => 0.0,
                    'physical_stock' => 0,
                    'sku_count' => 0,
                    'variants' => [],
                ];
            }

            $grouped[$sizeLabel]['in_qty'] += $item['in_qty'];
            $grouped[$sizeLabel]['in_hpp'] += $item['in_hpp'];
            $grouped[$sizeLabel]['out_qty'] += $item['out_qty'];
            $grouped[$sizeLabel]['out_hpp'] += $item['out_hpp'];
            $grouped[$sizeLabel]['total_stock'] += $sisaQty;
            $grouped[$sizeLabel]['total_debt'] += $sisaBon;
            $grouped[$sizeLabel]['physical_stock'] += $item['current_stock'];
            $grouped[$sizeLabel]['sku_count']++;

            $grouped[$sizeLabel]['variants'][] = [
                'variant_id' => $item['variant_id'],
                'sku' => $item['sku'],
                'product_name' => $item['product_name'],
                'size' => $sizeLabel,
                'color' => $item['color'],
                'konveksi_name' => $konveksiNames[$item['konveksi_id']] ?? 'Tanpa Konveksi',
                'unit_hpp' => $item['unit_hpp'],
                'in_qty' => $item['in_qty'],
                'in_hpp' => $item['in_hpp'],
                'out_qty' => $item['out_qty'],
                'out_hpp' => $item['out_hpp'],
                'sisa_qty' => $sisaQty,
                'subtotal_debt' => $sisaBon,
                'current_stock' => $item['current_stock'],
            ];

            $grandInQty += $item['in_qty'];
            $grandInHpp += $item['in_hpp'];
            $grandOutQty += $item['out_qty'];
            $grandOutHpp += $item['out_hpp'];
            $grandStock += $sisaQty;
            $grandDebt += $sisaBon;
            $grandPhysicalStock += $item['current_stock'];
            $grandSkus++;
        }

        foreach ($grouped as &$bucket) {
            usort($bucket['variants'], static function (array $a, array $b): int {
                if ($a['subtotal_debt'] !== $b['subtotal_debt']) {
                    return $b['subtotal_debt'] <=> $a['subtotal_debt'];
                }

                $nameCmp = strcasecmp($a['product_name'], $b['product_name']);
                if ($nameCmp !== 0) {
                    return $nameCmp;
                }

                return strnatcasecmp($a['sku'], $b['sku']);
            });
        }
        unset($bucket);

        $sizes = array_values($grouped);
        usort($sizes, static function (array $a, array $b) use ($getSizeRank): int {
            $rankA = $getSizeRank($a['size']);
            $rankB = $getSizeRank($b['size']);
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strnatcasecmp($a['size'], $b['size']);
        });

        return [
            'sizes' => $sizes,
            'summary' => [
                'total_sizes' => count($sizes),
                'total_in_qty' => $grandInQty,
                'total_in_hpp' => $grandInHpp,
                'total_out_qty' => $grandOutQty,
                'total_out_hpp' => $grandOutHpp,
                'total_stock' => $grandStock,
                'total_debt' => $grandDebt,
                'total_physical_stock' => $grandPhysicalStock,
                'total_skus' => $grandSkus,
            ],
        ];
    }

    public function exportPdf(Seller $seller, Request $request)
    {
        // Enforce UUID in URL for security (only if uuid column exists and is populated)
        if (! empty($seller->uuid) && $request->segment(4) === (string) $seller->id) {
            return redirect()->to(str_replace('/seller-debt/' . $seller->id, '/seller-debt/' . $seller->uuid, $request->getRequestUri()));
        }

        $periodId = $request->input('period_id');
        $selectedPeriod = $periodId ? Period::find($periodId) : null;

        $stockInItems = StockInItem::with(['stockIn.warehouse', 'productVariant.product'])
            ->whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockIn', fn($sq) => $sq->where('period_id', $periodId)))
            ->latest()
            ->get();

        $stockOutItems = StockOutItem::with(['stockOut.store', 'productVariant.product'])
            ->whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
            ->when($periodId, fn($q) => $q->whereHas('stockOut', fn($sq) => $sq->where('period_id', $periodId)))
            ->latest()
            ->get();

        $adjustments = SellerDebtAdjustment::with('period')
            ->where('seller_id', $seller->id)
            ->when($periodId, fn($q) => $q->where('period_id', $periodId))
            ->latest()
            ->get();

        $stockInHpp = (float) $stockInItems->sum(fn($it) => $it->qty * $it->price);
        $stockOutHpp = (float) $stockOutItems->sum(fn($it) => $it->qty * $it->price);
        $totalAdjustment = (float) $adjustments->sum('amount');
        $netDebt = $stockInHpp - $stockOutHpp + $totalAdjustment;

        $stockInQty = (int) $stockInItems->sum('qty');
        $stockOutQty = (int) $stockOutItems->sum('qty');
        $liquidationRate = $stockInHpp > 0 ? round(($stockOutHpp / $stockInHpp) * 100, 1) : 0;

        $seller->load('brand:id,name');

        $stats = [
            'stock_in_hpp' => $stockInHpp,
            'stock_out_hpp' => $stockOutHpp,
            'total_adjustment' => $totalAdjustment,
            'net_debt' => $netDebt,
            'stock_in_qty' => $stockInQty,
            'stock_out_qty' => $stockOutQty,
            'liquidation_rate' => $liquidationRate,
        ];

        $pdf = Pdf::loadView('pdf.seller_debt_statement', compact(
            'seller',
            'selectedPeriod',
            'stats',
            'stockInItems',
            'stockOutItems',
            'adjustments'
        ));

        $filename = 'Rekening_Koran_Modal_' . str_replace(' ', '_', $seller->seller_name) . '.pdf';
        return $pdf->stream($filename);
    }

    public function chart(Request $request)
    {
        $sellerId = $request->input('seller_id');

        $sellers = Seller::active()->select('id', 'seller_name')->orderBy('seller_name')->get();

        $querySellers = $sellerId ? Seller::where('id', $sellerId)->get() : $sellers;

        $chartData = $querySellers->map(function ($seller) {
            $stockInHpp = (float) StockInItem::whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
                ->sum(DB::raw('qty * price'));
            $stockOutHpp = (float) StockOutItem::whereHas('productVariant.product', fn($q) => $q->where('seller_id', $seller->id))
                ->sum(DB::raw('qty * price'));
            $adjustments = (float) SellerDebtAdjustment::where('seller_id', $seller->id)->sum('amount');

            return [
                'seller_id' => $seller->id,
                'seller_name' => $seller->seller_name,
                'stock_in_hpp' => $stockInHpp,
                'stock_out_hpp' => $stockOutHpp,
                'net_debt' => $stockInHpp - $stockOutHpp + $adjustments,
            ];
        });

        return Inertia::render('Superadmin/Finance/SellerDebt/Chart', [
            'sellers' => $sellers,
            'chartData' => $chartData,
            'selectedSellerId' => $sellerId,
        ]);
    }

    public function konveksiSimulation(Request $request)
    {
        $sellers = Seller::active()->select('id', 'seller_name')->orderBy('seller_name')->get();

        return Inertia::render('Superadmin/Finance/SellerDebt/KonveksiSimulation', [
            'sellers' => $sellers,
        ]);
    }

    public function konveksiDetail(Seller $seller, Request $request)
    {
        // Enforce UUID in URL for security (only if uuid column exists and is populated)
        if (! empty($seller->uuid) && $request->segment(4) === (string) $seller->id) {
            return redirect()->to(str_replace('/seller-debt/' . $seller->id, '/seller-debt/' . $seller->uuid, $request->getRequestUri()));
        }

        $periodId = $request->input('period_id');
        $search = $request->input('search');

        // 1. Stock In items aggregated directly in DB (1 optimized query)
        $stockInGrouped = DB::table('stock_in_items as sii')
            ->join('stock_ins as si', 'si.id', '=', 'sii.stock_in_id')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.seller_id', $seller->id)
            ->when($periodId, fn($q) => $q->where('si.period_id', $periodId))
            ->selectRaw('
                COALESCE(sii.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                pv.id as variant_id,
                pv.sku,
                p.product_name,
                pv.size,
                pv.color,
                AVG(sii.price) as unit_price,
                SUM(sii.qty) as in_qty,
                SUM(sii.qty * sii.price) as in_hpp
            ')
            ->groupBy(
                DB::raw('COALESCE(sii.konveksi_id, p.konveksi_id, 0)'),
                'pv.id',
                'pv.sku',
                'p.product_name',
                'pv.size',
                'pv.color'
            )
            ->get();

        // 2. Stock Out items (Single Products & Bundle Items) aggregated directly in DB (1 optimized query using UNION ALL)
        $stockOutSingleQuery = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.seller_id', $seller->id)
            ->where(function ($q) {
                $q->where('p.product_type', '!=', 'bundle')
                  ->orWhereNull('p.product_type');
            })
            ->when($periodId, fn($q) => $q->where('so.period_id', $periodId))
            ->selectRaw('
                COALESCE(soi.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                pv.id as variant_id,
                pv.sku,
                p.product_name,
                pv.size,
                pv.color,
                CASE WHEN soi.price > 0 THEN soi.price ELSE pv.price END as unit_price,
                soi.qty as out_qty,
                (soi.qty * soi.price) as out_hpp
            ');

        $stockOutBundleQuery = DB::table('stock_out_items as soi')
            ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('bundle_items as bi', 'bi.bundle_variant_id', '=', 'pv.id')
            ->join('product_variants as cpv', 'cpv.id', '=', 'bi.component_variant_id')
            ->join('products as cp', 'cp.id', '=', 'cpv.product_id')
            ->where('p.seller_id', $seller->id)
            ->where('p.product_type', '=', 'bundle')
            ->when($periodId, fn($q) => $q->where('so.period_id', $periodId))
            ->selectRaw('
                COALESCE(cp.konveksi_id, 0) as konveksi_id,
                cpv.id as variant_id,
                cpv.sku,
                cp.product_name,
                cpv.size,
                cpv.color,
                cpv.price as unit_price,
                (soi.qty * bi.qty) as out_qty,
                (soi.qty * bi.qty * cpv.price) as out_hpp
            ');

        $combinedOutQuery = $stockOutSingleQuery->unionAll($stockOutBundleQuery);

        $stockOutGrouped = DB::query()
            ->fromSub($combinedOutQuery, 'combined_out')
            ->selectRaw('
                konveksi_id,
                variant_id,
                sku,
                product_name,
                size,
                color,
                AVG(unit_price) as unit_price,
                SUM(out_qty) as out_qty,
                SUM(out_hpp) as out_hpp
            ')
            ->groupBy('konveksi_id', 'variant_id', 'sku', 'product_name', 'size', 'color')
            ->get();

        // 3. Collect unique konveksi IDs from results
        $konveksiIds = array_values(array_filter(array_unique(array_merge(
            $stockInGrouped->pluck('konveksi_id')->map(fn($v) => (int)$v)->all(),
            $stockOutGrouped->pluck('konveksi_id')->map(fn($v) => (int)$v)->all()
        ))));

        // 4. Fetch only the required konveksis in 1 query
        $konveksiModels = empty($konveksiIds)
            ? collect()
            : \App\Models\Konveksi::whereIn('id', $konveksiIds)
                ->select('id', 'name', 'contact', 'color')
                ->get()
                ->keyBy('id');

        // 5. Structure data into konveksiMap
        $konveksiMap = [];

        $ensureKonveksi = function ($kId) use (&$konveksiMap, $konveksiModels) {
            if (!isset($konveksiMap[$kId])) {
                $konveksiObj = $konveksiModels->get($kId);
                $konveksiMap[$kId] = [
                    'konveksi_id' => $kId,
                    'name' => $konveksiObj?->name ?: 'Tanpa Konveksi / Belum Terdata',
                    'contact' => $konveksiObj?->contact ?: null,
                    'color' => $konveksiObj?->color ?: '#6366f1',
                    'stock_in_qty' => 0,
                    'stock_in_hpp' => 0,
                    'stock_out_qty' => 0,
                    'stock_out_hpp' => 0,
                    'sisa_hutang' => 0,
                    'sisa_qty' => 0,
                    'liquidation_rate' => 0,
                    'products' => [],
                ];
            }
        };

        foreach ($stockInGrouped as $row) {
            $kId = (int) $row->konveksi_id;
            $ensureKonveksi($kId);

            $qty = (int) $row->in_qty;
            $hpp = (float) $row->in_hpp;

            $konveksiMap[$kId]['stock_in_qty'] += $qty;
            $konveksiMap[$kId]['stock_in_hpp'] += $hpp;

            $vId = (int) $row->variant_id;
            $variantDesc = trim(($row->size ?? '') . ' / ' . ($row->color ?? ''), ' /');
            if (!isset($konveksiMap[$kId]['products'][$vId])) {
                $konveksiMap[$kId]['products'][$vId] = [
                    'variant_id' => $vId,
                    'sku' => $row->sku,
                    'product_name' => $row->product_name,
                    'variant' => $variantDesc ?: '-',
                    'unit_price' => (float) $row->unit_price,
                    'in_qty' => 0,
                    'in_hpp' => 0,
                    'out_qty' => 0,
                    'out_hpp' => 0,
                    'sisa_qty' => 0,
                    'sisa_hpp' => 0,
                ];
            }

            $konveksiMap[$kId]['products'][$vId]['in_qty'] += $qty;
            $konveksiMap[$kId]['products'][$vId]['in_hpp'] += $hpp;
            if ($row->unit_price > 0) {
                $konveksiMap[$kId]['products'][$vId]['unit_price'] = (float) $row->unit_price;
            }
        }

        foreach ($stockOutGrouped as $row) {
            $kId = (int) $row->konveksi_id;
            $ensureKonveksi($kId);

            $qty = (int) $row->out_qty;
            $hpp = (float) $row->out_hpp;

            $konveksiMap[$kId]['stock_out_qty'] += $qty;
            $konveksiMap[$kId]['stock_out_hpp'] += $hpp;

            $vId = (int) $row->variant_id;
            $variantDesc = trim(($row->size ?? '') . ' / ' . ($row->color ?? ''), ' /');
            if (!isset($konveksiMap[$kId]['products'][$vId])) {
                $konveksiMap[$kId]['products'][$vId] = [
                    'variant_id' => $vId,
                    'sku' => $row->sku,
                    'product_name' => $row->product_name,
                    'variant' => $variantDesc ?: '-',
                    'unit_price' => (float) $row->unit_price,
                    'in_qty' => 0,
                    'in_hpp' => 0,
                    'out_qty' => 0,
                    'out_hpp' => 0,
                    'sisa_qty' => 0,
                    'sisa_hpp' => 0,
                ];
            }

            $konveksiMap[$kId]['products'][$vId]['out_qty'] += $qty;
            $konveksiMap[$kId]['products'][$vId]['out_hpp'] += $hpp;
        }

        // Calculate Sisa & Liquidation
        foreach ($konveksiMap as $kId => &$kData) {
            $kData['sisa_hutang'] = (float) ($kData['stock_in_hpp'] - $kData['stock_out_hpp']);
            $kData['sisa_qty'] = (int) ($kData['stock_in_qty'] - $kData['stock_out_qty']);
            $kData['liquidation_rate'] = $kData['stock_in_hpp'] > 0
                ? round(($kData['stock_out_hpp'] / $kData['stock_in_hpp']) * 100, 1)
                : 0;

            foreach ($kData['products'] as &$p) {
                $p['sisa_qty'] = (int) ($p['in_qty'] - $p['out_qty']);
                $p['sisa_hpp'] = (float) ($p['in_hpp'] - $p['out_hpp']);
            }
            unset($p);

            uasort($kData['products'], fn($a, $b) => $b['sisa_hpp'] <=> $a['sisa_hpp']);
            $kData['products'] = array_values($kData['products']);
        }
        unset($kData);

        // Search filtering
        $konveksiList = array_values($konveksiMap);
        if ($search) {
            $s = strtolower($search);
            $konveksiList = array_filter($konveksiList, function ($k) use ($s) {
                if (str_contains(strtolower($k['name']), $s)) return true;
                foreach ($k['products'] as $prod) {
                    if (str_contains(strtolower($prod['sku']), $s) || str_contains(strtolower($prod['product_name']), $s)) {
                        return true;
                    }
                }
                return false;
            });
            $konveksiList = array_values($konveksiList);
        }

        // Sort: Konveksi with highest unpaid debt first
        usort($konveksiList, fn($a, $b) => $b['sisa_hutang'] <=> $a['sisa_hutang']);

        $totalInHpp = array_sum(array_column($konveksiList, 'stock_in_hpp'));
        $totalOutHpp = array_sum(array_column($konveksiList, 'stock_out_hpp'));
        $totalSisaHutang = array_sum(array_column($konveksiList, 'sisa_hutang'));
        $totalInQty = array_sum(array_column($konveksiList, 'stock_in_qty'));
        $totalOutQty = array_sum(array_column($konveksiList, 'stock_out_qty'));
        $totalSisaQty = array_sum(array_column($konveksiList, 'sisa_qty'));
        $overallLiquidation = $totalInHpp > 0 ? round(($totalOutHpp / $totalInHpp) * 100, 1) : 0;

        $summary = [
            'total_konveksi' => count($konveksiList),
            'total_stock_in_hpp' => (float) $totalInHpp,
            'total_stock_out_hpp' => (float) $totalOutHpp,
            'total_sisa_hutang' => (float) $totalSisaHutang,
            'total_stock_in_qty' => (int) $totalInQty,
            'total_stock_out_qty' => (int) $totalOutQty,
            'total_sisa_qty' => (int) $totalSisaQty,
            'overall_liquidation' => (float) $overallLiquidation,
        ];

        $seller->loadMissing('brand:id,name');

        return Inertia::render('Superadmin/Finance/SellerDebt/KonveksiDetail', [
            'seller' => $seller,
            'konveksis' => $konveksiList,
            'summary' => $summary,
            'periods' => Period::select('id', 'name')->get(),
            'filters' => [
                'period_id' => $periodId ? (string) $periodId : '',
                'search' => $search ?? '',
            ],
        ]);
    }

    /**
     * Build aggregated active sellers' stock-in / stock-out debt grouped by konveksi.
     *
     * @param  array<int>|null  $selectedKonveksiIds
     * @return array<string, mixed>
     */
    private function buildActiveSellersKonveksiData(?string $periodId, ?string $search, ?array $selectedKonveksiIds = null): array
    {
        $selectedPeriod = $periodId ? Period::find($periodId) : null;
        $hasKonveksiFilter = $selectedKonveksiIds !== null && count($selectedKonveksiIds) > 0;
        $selectedKonveksiLookup = $hasKonveksiFilter ? array_fill_keys($selectedKonveksiIds, true) : null;

        $sellers = Seller::active()
            ->with('brand:id,name')
            ->when($search, fn($q) => $q->where('seller_name', 'like', "%{$search}%"))
            ->orderBy('seller_name')
            ->get();

        $sellerIds = $sellers->pluck('id')->all();

        $stockInGrouped = empty($sellerIds)
            ? collect()
            : DB::table('stock_in_items as sii')
                ->join('stock_ins as si', 'si.id', '=', 'sii.stock_in_id')
                ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->whereIn('p.seller_id', $sellerIds)
                ->when($periodId, fn($q) => $q->where('si.period_id', $periodId))
                ->selectRaw('
                    p.seller_id,
                    COALESCE(sii.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                    SUM(sii.qty) as in_qty,
                    SUM(sii.qty * sii.price) as in_hpp
                ')
                ->groupBy('p.seller_id', DB::raw('COALESCE(sii.konveksi_id, p.konveksi_id, 0)'))
                ->get();

        $stockOutGrouped = collect();
        if (! empty($sellerIds)) {
            $stockOutSingleQuery = DB::table('stock_out_items as soi')
                ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
                ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->whereIn('p.seller_id', $sellerIds)
                ->where(function ($q) {
                    $q->where('p.product_type', '!=', 'bundle')
                      ->orWhereNull('p.product_type');
                })
                ->when($periodId, fn($q) => $q->where('so.period_id', $periodId))
                ->selectRaw('
                    p.seller_id,
                    COALESCE(soi.konveksi_id, p.konveksi_id, 0) as konveksi_id,
                    soi.qty as out_qty,
                    (soi.qty * soi.price) as out_hpp
                ');

            $stockOutBundleQuery = DB::table('stock_out_items as soi')
                ->join('stock_outs as so', 'so.id', '=', 'soi.stock_out_id')
                ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->join('bundle_items as bi', 'bi.bundle_variant_id', '=', 'pv.id')
                ->join('product_variants as cpv', 'cpv.id', '=', 'bi.component_variant_id')
                ->join('products as cp', 'cp.id', '=', 'cpv.product_id')
                ->whereIn('p.seller_id', $sellerIds)
                ->where('p.product_type', '=', 'bundle')
                ->when($periodId, fn($q) => $q->where('so.period_id', $periodId))
                ->selectRaw('
                    p.seller_id,
                    COALESCE(cp.konveksi_id, 0) as konveksi_id,
                    (soi.qty * bi.qty) as out_qty,
                    (soi.qty * bi.qty * cpv.price) as out_hpp
                ');

            $combinedOutQuery = $stockOutSingleQuery->unionAll($stockOutBundleQuery);

            $stockOutGrouped = DB::query()
                ->fromSub($combinedOutQuery, 'combined_out')
                ->selectRaw('
                    seller_id,
                    konveksi_id,
                    SUM(out_qty) as out_qty,
                    SUM(out_hpp) as out_hpp
                ')
                ->groupBy('seller_id', 'konveksi_id')
                ->get();
        }

        // Only apply seller-level adjustments when showing all konveksis (to avoid distorting per-konveksi totals)
        $adjustmentsBySeller = (empty($sellerIds) || $hasKonveksiFilter)
            ? collect()
            : SellerDebtAdjustment::query()
                ->whereIn('seller_id', $sellerIds)
                ->when($periodId, fn($q) => $q->where('period_id', $periodId))
                ->selectRaw('seller_id, COALESCE(SUM(amount), 0) as total_adjustment')
                ->groupBy('seller_id')
                ->pluck('total_adjustment', 'seller_id');

        $konveksiIds = array_values(array_filter(array_unique(array_merge(
            $stockInGrouped->pluck('konveksi_id')->map(fn($v) => (int) $v)->all(),
            $stockOutGrouped->pluck('konveksi_id')->map(fn($v) => (int) $v)->all(),
            $selectedKonveksiIds ?? []
        )), fn($id) => $id > 0));

        $konveksiModels = empty($konveksiIds)
            ? collect()
            : \App\Models\Konveksi::whereIn('id', $konveksiIds)
                ->select('id', 'name', 'contact')
                ->get()
                ->keyBy('id');

        $sellerKonveksiMap = [];
        $konveksiTotalsMap = [];

        $ensureSellerKonveksi = function (int $sId, int $kId) use (&$sellerKonveksiMap, &$konveksiTotalsMap, $konveksiModels) {
            $konveksiObj = $konveksiModels->get($kId);
            $kName = $konveksiObj?->name ?: 'Tanpa Konveksi / Belum Terdata';

            if (! isset($sellerKonveksiMap[$sId][$kId])) {
                $sellerKonveksiMap[$sId][$kId] = [
                    'konveksi_id' => $kId,
                    'name' => $kName,
                    'contact' => $konveksiObj?->contact ?: null,
                    'in_qty' => 0,
                    'in_hpp' => 0.0,
                    'out_qty' => 0,
                    'out_hpp' => 0.0,
                    'sisa_qty' => 0,
                    'sisa_hutang' => 0.0,
                    'liquidation_rate' => 0.0,
                ];
            }

            if (! isset($konveksiTotalsMap[$kId])) {
                $konveksiTotalsMap[$kId] = [
                    'konveksi_id' => $kId,
                    'name' => $kName,
                    'contact' => $konveksiObj?->contact ?: null,
                    'sellers' => [],
                    'in_qty' => 0,
                    'in_hpp' => 0.0,
                    'out_qty' => 0,
                    'out_hpp' => 0.0,
                    'sisa_qty' => 0,
                    'sisa_hutang' => 0.0,
                    'liquidation_rate' => 0.0,
                ];
            }
            $konveksiTotalsMap[$kId]['sellers'][$sId] = true;
        };

        foreach ($stockInGrouped as $row) {
            $sId = (int) $row->seller_id;
            $kId = (int) $row->konveksi_id;
            if ($selectedKonveksiLookup !== null && ! isset($selectedKonveksiLookup[$kId])) {
                continue;
            }
            $ensureSellerKonveksi($sId, $kId);

            $qty = (int) $row->in_qty;
            $hpp = (float) $row->in_hpp;

            $sellerKonveksiMap[$sId][$kId]['in_qty'] += $qty;
            $sellerKonveksiMap[$sId][$kId]['in_hpp'] += $hpp;

            $konveksiTotalsMap[$kId]['in_qty'] += $qty;
            $konveksiTotalsMap[$kId]['in_hpp'] += $hpp;
        }

        foreach ($stockOutGrouped as $row) {
            $sId = (int) $row->seller_id;
            $kId = (int) $row->konveksi_id;
            if ($selectedKonveksiLookup !== null && ! isset($selectedKonveksiLookup[$kId])) {
                continue;
            }
            $ensureSellerKonveksi($sId, $kId);

            $qty = (int) $row->out_qty;
            $hpp = (float) $row->out_hpp;

            $sellerKonveksiMap[$sId][$kId]['out_qty'] += $qty;
            $sellerKonveksiMap[$sId][$kId]['out_hpp'] += $hpp;

            $konveksiTotalsMap[$kId]['out_qty'] += $qty;
            $konveksiTotalsMap[$kId]['out_hpp'] += $hpp;
        }

        $konveksiSummary = [];
        foreach ($konveksiTotalsMap as $kData) {
            $kData['seller_count'] = count($kData['sellers']);
            unset($kData['sellers']);
            $kData['sisa_qty'] = (int) ($kData['in_qty'] - $kData['out_qty']);
            $kData['sisa_hutang'] = (float) ($kData['in_hpp'] - $kData['out_hpp']);
            $kData['liquidation_rate'] = $kData['in_hpp'] > 0
                ? round(($kData['out_hpp'] / $kData['in_hpp']) * 100, 1)
                : 0.0;
            $konveksiSummary[] = $kData;
        }
        usort($konveksiSummary, fn($a, $b) => $b['sisa_hutang'] <=> $a['sisa_hutang']);

        $sellerReports = [];
        $grandInQty = 0;
        $grandInHpp = 0.0;
        $grandOutQty = 0;
        $grandOutHpp = 0.0;
        $grandAdj = 0.0;

        foreach ($sellers as $seller) {
            $sId = (int) $seller->id;
            $rows = array_values($sellerKonveksiMap[$sId] ?? []);

            // When filtering specific konveksi(s), skip sellers with zero rows for those konveksis
            if ($hasKonveksiFilter && empty($rows)) {
                continue;
            }

            $sInQty = 0;
            $sInHpp = 0.0;
            $sOutQty = 0;
            $sOutHpp = 0.0;

            foreach ($rows as &$row) {
                $row['sisa_qty'] = (int) ($row['in_qty'] - $row['out_qty']);
                $row['sisa_hutang'] = (float) ($row['in_hpp'] - $row['out_hpp']);
                $row['liquidation_rate'] = $row['in_hpp'] > 0
                    ? round(($row['out_hpp'] / $row['in_hpp']) * 100, 1)
                    : 0.0;

                $sInQty += $row['in_qty'];
                $sInHpp += $row['in_hpp'];
                $sOutQty += $row['out_qty'];
                $sOutHpp += $row['out_hpp'];
            }
            unset($row);

            usort($rows, fn($a, $b) => $b['sisa_hutang'] <=> $a['sisa_hutang']);

            $adj = (float) ($adjustmentsBySeller[$sId] ?? 0.0);
            $sisaKonveksi = $sInHpp - $sOutHpp;
            $netDebt = $sisaKonveksi + $adj;

            $grandInQty += $sInQty;
            $grandInHpp += $sInHpp;
            $grandOutQty += $sOutQty;
            $grandOutHpp += $sOutHpp;
            $grandAdj += $adj;

            $sellerReports[] = [
                'seller_id' => $sId,
                'seller_name' => $seller->seller_name,
                'brand_name' => $seller->brand?->name ?? '-',
                'phone' => $seller->phone ?? '-',
                'konveksis' => $rows,
                'total_in_qty' => $sInQty,
                'total_in_hpp' => $sInHpp,
                'total_out_qty' => $sOutQty,
                'total_out_hpp' => $sOutHpp,
                'total_sisa_qty' => $sInQty - $sOutQty,
                'total_sisa_konveksi' => $sisaKonveksi,
                'adjustments' => $adj,
                'net_debt' => $netDebt,
                'liquidation_rate' => $sInHpp > 0 ? round(($sOutHpp / $sInHpp) * 100, 1) : 0.0,
            ];
        }

        usort($sellerReports, fn($a, $b) => $b['net_debt'] <=> $a['net_debt']);

        $selectedKonveksiNames = [];
        if ($hasKonveksiFilter) {
            foreach ($selectedKonveksiIds as $kId) {
                $selectedKonveksiNames[] = $kId === 0
                    ? 'Tanpa Konveksi / Belum Terdata'
                    : ($konveksiModels->get($kId)?->name ?? "Konveksi #{$kId}");
            }
        }

        $summary = [
            'total_sellers' => count($sellerReports),
            'total_konveksis' => count($konveksiSummary),
            'total_in_qty' => $grandInQty,
            'total_in_hpp' => $grandInHpp,
            'total_out_qty' => $grandOutQty,
            'total_out_hpp' => $grandOutHpp,
            'total_sisa_qty' => $grandInQty - $grandOutQty,
            'total_sisa_konveksi' => $grandInHpp - $grandOutHpp,
            'total_adjustments' => $grandAdj,
            'total_net_debt' => ($grandInHpp - $grandOutHpp) + $grandAdj,
            'overall_liquidation' => $grandInHpp > 0 ? round(($grandOutHpp / $grandInHpp) * 100, 1) : 0.0,
        ];

        return [
            'selectedPeriod' => $selectedPeriod,
            'hasKonveksiFilter' => $hasKonveksiFilter,
            'selectedKonveksiNames' => $selectedKonveksiNames,
            'summary' => $summary,
            'konveksiSummary' => $konveksiSummary,
            'sellerReports' => $sellerReports,
        ];
    }

    public function konveksiReportPage(Request $request)
    {
        $periodId = $request->input('period_id');
        $search = $request->input('search');

        $data = $this->buildActiveSellersKonveksiData(
            $periodId !== null && $periodId !== '' ? (string) $periodId : null,
            $search !== null && $search !== '' ? (string) $search : null,
            null
        );

        return Inertia::render('Superadmin/Finance/SellerDebt/KonveksiReport', [
            'konveksis' => $data['konveksiSummary'],
            'summary' => $data['summary'],
            'periods' => Period::select('id', 'name')->get(),
            'filters' => [
                'period_id' => $periodId ? (string) $periodId : '',
                'search' => $search ?? '',
            ],
        ]);
    }

    public function exportAllKonveksiPdf(Request $request)
    {
        $periodId = $request->input('period_id');
        $search = $request->input('search');
        $rawKonveksiIds = $request->input('konveksi_ids');

        $selectedKonveksiIds = null;
        if ($rawKonveksiIds !== null && $rawKonveksiIds !== '') {
            $parsed = is_array($rawKonveksiIds)
                ? $rawKonveksiIds
                : explode(',', (string) $rawKonveksiIds);

            $filtered = [];
            foreach ($parsed as $val) {
                $trimmed = trim((string) $val);
                if ($trimmed !== '' && ctype_digit($trimmed)) {
                    $filtered[] = (int) $trimmed;
                }
            }
            $selectedKonveksiIds = array_values(array_unique($filtered));
        }

        $data = $this->buildActiveSellersKonveksiData(
            $periodId !== null && $periodId !== '' ? (string) $periodId : null,
            $search !== null && $search !== '' ? (string) $search : null,
            $selectedKonveksiIds
        );

        $selectedPeriod = $data['selectedPeriod'];
        $hasKonveksiFilter = $data['hasKonveksiFilter'];
        $selectedKonveksiNames = $data['selectedKonveksiNames'];
        $summary = $data['summary'];
        $konveksiSummary = $data['konveksiSummary'];
        $sellerReports = $data['sellerReports'];

        $pdf = Pdf::loadView('pdf.all_seller_debt_by_konveksi', compact(
            'selectedPeriod',
            'search',
            'hasKonveksiFilter',
            'selectedKonveksiNames',
            'summary',
            'konveksiSummary',
            'sellerReports'
        ))->setPaper('a4', 'landscape');

        return $pdf->stream('Hutang_Mitra_Aktif_Per_Konveksi.pdf');
    }

    public function storeAdjustment(Request $request)
    {
        $validated = $request->validate([
            'seller_id' => ['required', 'exists:sellers,id'],
            'period_id' => ['nullable', 'exists:periods,id'],
            'amount' => ['required', 'numeric'],
            'adjustment_date' => ['required', 'date'],
            'note' => ['nullable', 'string'],
        ]);

        SellerDebtAdjustment::create([
            'seller_id' => $validated['seller_id'],
            'period_id' => $validated['period_id'] ?? null,
            'amount' => $validated['amount'],
            'date' => $validated['adjustment_date'],
            'reason' => $validated['note'] ?? 'Penyesuaian Saldo Manual',
        ]);

        return redirect()->back()->with('success', 'Penyesuaian saldo hutang seller berhasil disimpan.');
    }

    public function destroyAdjustment(SellerDebtAdjustment $adjustment)
    {
        $adjustment->delete();
        return redirect()->back()->with('success', 'Penyesuaian saldo hutang seller berhasil dihapus.');
    }
}
