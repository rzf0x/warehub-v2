<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Konveksi;
use App\Models\Seller;
use App\Models\StockInItem;
use App\Models\StockOutItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseKonveksiDebtController extends Controller
{
    private function lineValueSql(string $table, string $alias, string $variantAlias = 'pv'): string
    {
        if (Schema::hasColumn($table, 'subtotal')) {
            return "COALESCE(NULLIF({$alias}.subtotal, 0), COALESCE({$alias}.qty, 0) * COALESCE(NULLIF({$alias}.price, 0), {$variantAlias}.price, 0))";
        }

        return "COALESCE({$alias}.qty, 0) * COALESCE(NULLIF({$alias}.price, 0), {$variantAlias}.price, 0)";
    }

    private function konveksiContactColumn(): ?string
    {
        if (Schema::hasColumn('konveksis', 'contact')) {
            return 'contact';
        }

        if (Schema::hasColumn('konveksis', 'phone')) {
            return 'phone';
        }

        return null;
    }

    public function index(): Response
    {
        $inLineValue = $this->lineValueSql('stock_in_items', 'sii', 'pv');
        $outLineValue = $this->lineValueSql('stock_out_items', 'soi', 'pv');

        $hasSellerEmail = Schema::hasColumn('sellers', 'email');
        $hasSellerUuid = Schema::hasColumn('sellers', 'uuid');
        $hasKonveksiColor = Schema::hasColumn('konveksis', 'color');
        $konveksiContactCol = $this->konveksiContactColumn();

        // 1. Aggregate Stock In & Stock Out per Seller
        $sellerInMap = DB::table('stock_in_items as sii')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereNotNull('p.seller_id')
            ->selectRaw("p.seller_id, COALESCE(SUM({$inLineValue}), 0) as total_in")
            ->groupBy('p.seller_id')
            ->pluck('total_in', 'seller_id');

        $sellerOutMap = DB::table('stock_out_items as soi')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereNotNull('p.seller_id')
            ->selectRaw("p.seller_id, COALESCE(SUM({$outLineValue}), 0) as total_out")
            ->groupBy('p.seller_id')
            ->pluck('total_out', 'seller_id');

        $sellerSelect = ['sellers.id', 'sellers.seller_name', 'sellers.user_id', 'users.email as user_email'];
        if ($hasSellerEmail) {
            $sellerSelect[] = 'sellers.email as seller_email';
        }
        if ($hasSellerUuid) {
            $sellerSelect[] = 'sellers.uuid';
        }

        $sellers = DB::table('sellers')
            ->leftJoin('users', 'users.id', '=', 'sellers.user_id')
            ->when(\App\Models\Seller::hasIsActiveColumn(), fn ($q) => $q->where('sellers.is_active', true))
            ->select($sellerSelect)
            ->orderBy('sellers.seller_name')
            ->get();

        $sellerRanking = $sellers->map(function ($seller) use ($sellerInMap, $sellerOutMap, $hasSellerEmail, $hasSellerUuid) {
            $totalIn = (float) ($sellerInMap[$seller->id] ?? 0);
            $totalOut = (float) ($sellerOutMap[$seller->id] ?? 0);
            $totalDebt = $totalIn - $totalOut;

            $email = $hasSellerEmail ? ($seller->seller_email ?: $seller->user_email) : $seller->user_email;

            return [
                'id' => (int) $seller->id,
                'route_key' => ($hasSellerUuid && ! empty($seller->uuid)) ? (string) $seller->uuid : (string) $seller->id,
                'seller_name' => $seller->seller_name,
                'email' => $email,
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'total_debt' => $totalDebt,
            ];
        })
            ->sortBy([
                ['total_debt', 'desc'],
                ['seller_name', 'asc'],
            ])
            ->values();

        // 2. Aggregate Stock In & Stock Out per Konveksi (COALESCE(item.konveksi_id, p.konveksi_id))
        $konveksiInMap = DB::table('stock_in_items as sii')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereRaw('COALESCE(sii.konveksi_id, p.konveksi_id) IS NOT NULL')
            ->selectRaw("COALESCE(sii.konveksi_id, p.konveksi_id) as konveksi_id, COALESCE(SUM({$inLineValue}), 0) as total_in")
            ->groupBy(DB::raw('COALESCE(sii.konveksi_id, p.konveksi_id)'))
            ->pluck('total_in', 'konveksi_id');

        $konveksiOutMap = DB::table('stock_out_items as soi')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereRaw('COALESCE(soi.konveksi_id, p.konveksi_id) IS NOT NULL')
            ->selectRaw("COALESCE(soi.konveksi_id, p.konveksi_id) as konveksi_id, COALESCE(SUM({$outLineValue}), 0) as total_out")
            ->groupBy(DB::raw('COALESCE(soi.konveksi_id, p.konveksi_id)'))
            ->pluck('total_out', 'konveksi_id');

        $konveksiSelect = ['id', 'name'];
        if ($hasKonveksiColor) {
            $konveksiSelect[] = 'color';
        }
        if ($konveksiContactCol !== null) {
            $konveksiSelect[] = "{$konveksiContactCol} as contact";
        }

        $konveksis = DB::table('konveksis')
            ->when(\App\Models\Konveksi::hasIsActiveColumn(), fn ($q) => $q->where('is_active', true))
            ->select($konveksiSelect)
            ->orderBy('name')
            ->get();

        $konveksiSummary = $konveksis->map(function ($k) use ($konveksiInMap, $konveksiOutMap, $hasKonveksiColor) {
            $totalIn = (float) ($konveksiInMap[$k->id] ?? 0);
            $totalOut = (float) ($konveksiOutMap[$k->id] ?? 0);
            $totalDebt = $totalIn - $totalOut;

            return [
                'id' => (int) $k->id,
                'name' => $k->name,
                'color' => $hasKonveksiColor ? ($k->color ?: null) : null,
                'contact' => $k->contact ?? null,
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'total_debt' => $totalDebt,
            ];
        })
            ->sortBy([
                ['total_debt', 'desc'],
                ['name', 'asc'],
            ])
            ->values();

        $totalPiutang = (float) $sellerRanking->sum('total_debt');
        $activeSellersCount = $sellerRanking->filter(fn ($s) => $s['total_debt'] > 0)->count();
        $totalSellersCount = $sellerRanking->count();
        $activeKonveksiCount = $konveksiSummary->filter(fn ($k) => $k['total_debt'] > 0)->count();

        return Inertia::render('Superadmin/Finance/HutangKonveksi/Index', [
            'sellerRanking' => $sellerRanking,
            'konveksiSummary' => $konveksiSummary,
            'stats' => [
                'total_piutang' => $totalPiutang,
                'active_sellers_count' => $activeSellersCount,
                'total_sellers_count' => $totalSellersCount,
                'active_konveksi_count' => $activeKonveksiCount,
            ],
        ]);
    }

    public function show(Konveksi $konveksi, Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $inLineValue = $this->lineValueSql('stock_in_items', 'sii', 'pv');
        $outLineValue = $this->lineValueSql('stock_out_items', 'soi', 'pv');

        $hasSellerEmail = Schema::hasColumn('sellers', 'email');
        $hasSellerUuid = Schema::hasColumn('sellers', 'uuid');
        $hasKonveksiColor = Schema::hasColumn('konveksis', 'color');
        $konveksiContactCol = $this->konveksiContactColumn();

        // 1. Totals per Seller for this Konveksi
        $sellerInRows = DB::table('stock_in_items as sii')
            ->join('product_variants as pv', 'pv.id', '=', 'sii.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereRaw('COALESCE(sii.konveksi_id, p.konveksi_id) = ?', [$konveksi->id])
            ->selectRaw("
                p.seller_id,
                COALESCE(SUM(sii.qty), 0) as in_qty,
                COALESCE(SUM({$inLineValue}), 0) as in_value
            ")
            ->groupBy('p.seller_id')
            ->get()
            ->keyBy('seller_id');

        $sellerOutRows = DB::table('stock_out_items as soi')
            ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereRaw('COALESCE(soi.konveksi_id, p.konveksi_id) = ?', [$konveksi->id])
            ->selectRaw("
                p.seller_id,
                COALESCE(SUM(soi.qty), 0) as out_qty,
                COALESCE(SUM({$outLineValue}), 0) as out_value
            ")
            ->groupBy('p.seller_id')
            ->get()
            ->keyBy('seller_id');

        $sellerIds = collect(array_merge(
            $sellerInRows->keys()->all(),
            $sellerOutRows->keys()->all()
        ))->filter()->unique()->values()->all();

        $sellerSelect = ['sellers.id', 'sellers.seller_name', 'users.email as user_email'];
        if ($hasSellerEmail) {
            $sellerSelect[] = 'sellers.email as seller_email';
        }
        if ($hasSellerUuid) {
            $sellerSelect[] = 'sellers.uuid';
        }

        $sellerModels = empty($sellerIds)
            ? collect()
            : DB::table('sellers')
                ->leftJoin('users', 'users.id', '=', 'sellers.user_id')
                ->whereIn('sellers.id', $sellerIds)
                ->select($sellerSelect)
                ->get()
                ->keyBy('id');

        $sellerBreakdown = collect($sellerIds)->map(function ($sellerId) use ($sellerModels, $sellerInRows, $sellerOutRows, $hasSellerEmail, $hasSellerUuid) {
            $sellerObj = $sellerModels->get($sellerId);
            $inRow = $sellerInRows->get($sellerId);
            $outRow = $sellerOutRows->get($sellerId);

            $inQty = (int) ($inRow->in_qty ?? 0);
            $inValue = (float) ($inRow->in_value ?? 0);
            $outQty = (int) ($outRow->out_qty ?? 0);
            $outValue = (float) ($outRow->out_value ?? 0);

            $email = $sellerObj
                ? ($hasSellerEmail ? ($sellerObj->seller_email ?: $sellerObj->user_email) : $sellerObj->user_email)
                : null;

            return [
                'seller_id' => (int) $sellerId,
                'route_key' => ($sellerObj && $hasSellerUuid && ! empty($sellerObj->uuid)) ? (string) $sellerObj->uuid : (string) $sellerId,
                'seller_name' => $sellerObj->seller_name ?? 'Seller Tidak Diketahui',
                'email' => $email,
                'in_qty' => $inQty,
                'in_value' => $inValue,
                'out_qty' => $outQty,
                'out_value' => $outValue,
                'sisa_qty' => $inQty - $outQty,
                'total_debt' => $inValue - $outValue,
            ];
        })
            ->sortByDesc('total_debt')
            ->values();

        // Overall Konveksi Totals
        $totalInQty = (int) $sellerInRows->sum('in_qty');
        $totalInValue = (float) $sellerInRows->sum('in_value');
        $totalOutQty = (int) $sellerOutRows->sum('out_qty');
        $totalOutValue = (float) $sellerOutRows->sum('out_value');
        $netDebt = $totalInValue - $totalOutValue;

        // 2. Paginated Stock In Items
        $stockInItems = StockInItem::query()
            ->with([
                'stockIn.warehouse:id,name',
                'productVariant:id,product_id,sku,size,color,price',
                'productVariant.product:id,seller_id,product_name',
                'productVariant.product.seller:id,seller_name',
            ])
            ->where(function ($query) use ($konveksi) {
                $query->where('konveksi_id', $konveksi->id)
                    ->orWhere(function ($sub) use ($konveksi) {
                        $sub->whereNull('konveksi_id')
                            ->whereHas('productVariant.product', fn ($pq) => $pq->where('konveksi_id', $konveksi->id));
                    });
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('stockIn', fn ($sq) => $sq->where('invoice_number', 'like', "%{$search}%"))
                        ->orWhereHas('productVariant', function ($vq) use ($search) {
                            $vq->where('sku', 'like', "%{$search}%")
                                ->orWhereHas('product', fn ($pq) => $pq->where('product_name', 'like', "%{$search}%"));
                        });
                });
            })
            ->latest('id')
            ->paginate(15, ['*'], 'in_page')
            ->withQueryString()
            ->through(function ($item) {
                $subtotalAttr = (float) ($item->getAttribute('subtotal') ?? 0);
                $unitPrice = (float) ($item->price > 0 ? $item->price : ($item->productVariant?->price ?? 0));
                $lineValue = $subtotalAttr > 0 ? $subtotalAttr : ((int) $item->qty * $unitPrice);

                return [
                    'id' => $item->id,
                    'date' => $item->stockIn?->date?->format('Y-m-d') ?? null,
                    'invoice_number' => $item->stockIn?->invoice_number,
                    'warehouse_name' => $item->stockIn?->warehouse?->name,
                    'seller_name' => $item->productVariant?->product?->seller?->seller_name,
                    'product_name' => $item->productVariant?->product?->product_name,
                    'sku' => $item->productVariant?->sku,
                    'qty' => (int) $item->qty,
                    'unit_price' => $unitPrice,
                    'line_value' => $lineValue,
                ];
            });

        // 3. Paginated Stock Out Items
        $stockOutItems = StockOutItem::query()
            ->with([
                'stockOut.store:id,store_name',
                'stockOut.warehouse:id,name',
                'productVariant:id,product_id,sku,size,color,price',
                'productVariant.product:id,seller_id,product_name',
                'productVariant.product.seller:id,seller_name',
            ])
            ->where(function ($query) use ($konveksi) {
                $query->where('konveksi_id', $konveksi->id)
                    ->orWhere(function ($sub) use ($konveksi) {
                        $sub->whereNull('konveksi_id')
                            ->whereHas('productVariant.product', fn ($pq) => $pq->where('konveksi_id', $konveksi->id));
                    });
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('productVariant', function ($vq) use ($search) {
                        $vq->where('sku', 'like', "%{$search}%")
                            ->orWhereHas('product', fn ($pq) => $pq->where('product_name', 'like', "%{$search}%"));
                    })->orWhereHas('stockOut.store', fn ($stq) => $stq->where('store_name', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(15, ['*'], 'out_page')
            ->withQueryString()
            ->through(function ($item) {
                $subtotalAttr = (float) ($item->getAttribute('subtotal') ?? 0);
                $unitPrice = (float) ($item->price > 0 ? $item->price : ($item->productVariant?->price ?? 0));
                $lineValue = $subtotalAttr > 0 ? $subtotalAttr : ((int) $item->qty * $unitPrice);

                return [
                    'id' => $item->id,
                    'date' => $item->stockOut?->date?->format('Y-m-d') ?? null,
                    'store_name' => $item->stockOut?->store?->store_name,
                    'warehouse_name' => $item->stockOut?->warehouse?->name,
                    'seller_name' => $item->productVariant?->product?->seller?->seller_name,
                    'product_name' => $item->productVariant?->product?->product_name,
                    'sku' => $item->productVariant?->sku,
                    'qty' => (int) $item->qty,
                    'unit_price' => $unitPrice,
                    'line_value' => $lineValue,
                ];
            });

        return Inertia::render('Superadmin/Finance/HutangKonveksi/Show', [
            'konveksi' => [
                'id' => $konveksi->id,
                'name' => $konveksi->name,
                'color' => $hasKonveksiColor ? ($konveksi->getAttribute('color') ?: null) : null,
                'contact' => $konveksiContactCol ? $konveksi->getAttribute($konveksiContactCol) : null,
                'address' => $konveksi->address,
            ],
            'stats' => [
                'total_in_qty' => $totalInQty,
                'total_in_value' => $totalInValue,
                'total_out_qty' => $totalOutQty,
                'total_out_value' => $totalOutValue,
                'sisa_qty' => $totalInQty - $totalOutQty,
                'net_debt' => $netDebt,
                'active_sellers_count' => $sellerBreakdown->filter(fn ($s) => $s['total_debt'] > 0)->count(),
            ],
            'sellerBreakdown' => $sellerBreakdown,
            'stockInItems' => $stockInItems,
            'stockOutItems' => $stockOutItems,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }
}
