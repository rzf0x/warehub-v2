<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\KonfirmasiBarang;
use App\Models\Period;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\Stock;
use App\Models\StockLog;
use App\Models\StockOut;
use App\Models\StockOutItem;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class KonfirmasiBarangController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $sellerIdFilter = $request->input('seller_id');
        $initialTab = $request->input('tab') === 'list' ? 'list' : 'periode';

        $periods = $this->getPeriodsList();
        $selectedPeriod = $this->resolveSelectedPeriod($periods, $request->input('period_id'));
        $selectedPeriodId = $selectedPeriod ? (int) $selectedPeriod->id : null;

        $stockOutCols = $this->getTableColumns('stock_outs');
        $hasTotalAmount = isset($stockOutCols['total_amount']);

        $selectCols = [
            'id',
            'warehouse_id',
            'user_id',
            'store_id',
            'period_id',
            'date',
            'note',
            'total_selling_price',
            'bruto',
        ];
        if ($hasTotalAmount) {
            $selectCols[] = 'total_amount';
        }

        // Ambil semua laporan barang keluar pada periode terpilih
        $periodStockOuts = collect();
        if ($selectedPeriodId !== null) {
            $periodStockOuts = StockOut::query()
                ->where('period_id', $selectedPeriodId)
                ->select($selectCols)
                ->with([
                    'warehouse:id,name',
                    'user:id,name',
                    'store:id,store_name,marketplace,seller_id',
                    'store.seller:id,seller_name',
                    'period:id,name,start_date,end_date',
                ])
                ->withSum('items', 'qty')
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get();
        }

        // Daftar seller yang memiliki laporan toko di periode terpilih (untuk dropdown filter)
        $availableSellers = $periodStockOuts
            ->map(function ($so) {
                $seller = $so->store?->seller;
                if (! $seller) {
                    return null;
                }

                return [
                    'id' => (int) $seller->id,
                    'seller_name' => (string) $seller->seller_name,
                ];
            })
            ->filter()
            ->unique('id')
            ->sortBy('seller_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        // Filter berdasarkan seller & kata kunci pencarian
        $filteredStockOuts = $periodStockOuts->filter(function ($so) use ($sellerIdFilter, $search) {
            if ($sellerIdFilter !== null && $sellerIdFilter !== '') {
                $ownerSellerId = $so->store?->seller_id;
                if ($sellerIdFilter === 'unassigned') {
                    if ($ownerSellerId !== null) {
                        return false;
                    }
                } elseif ((string) $ownerSellerId !== (string) $sellerIdFilter) {
                    return false;
                }
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystacks = [
                    (string) ($so->store?->store_name ?? ''),
                    (string) ($so->store?->marketplace ?? ''),
                    (string) ($so->store?->seller?->seller_name ?? ''),
                    (string) ($so->warehouse?->name ?? ''),
                    (string) ($so->user?->name ?? ''),
                    (string) ($so->note ?? ''),
                ];

                $matched = false;
                foreach ($haystacks as $text) {
                    if ($text !== '' && str_contains(mb_strtolower($text), $needle)) {
                        $matched = true;
                        break;
                    }
                }

                if (! $matched) {
                    return false;
                }
            }

            return true;
        })->values();

        // Fallback hitung HPP dari stock_out_items jika total_amount kosong/0
        $missingHppIds = $filteredStockOuts
            ->filter(fn ($so) => ! $hasTotalAmount || (float) ($so->total_amount ?? 0) <= 0)
            ->pluck('id')
            ->all();

        $computedHppMap = [];
        if (! empty($missingHppIds)) {
            $computedHppMap = DB::table('stock_out_items')
                ->whereIn('stock_out_id', $missingHppIds)
                ->selectRaw('stock_out_id, COALESCE(SUM(qty * price), 0) as calc_hpp')
                ->groupBy('stock_out_id')
                ->pluck('calc_hpp', 'stock_out_id')
                ->all();
        }

        // Hitung ringkasan konfirmasi yang sudah diterapkan per stock_out_id
        $hasKonfirmasiTable = $this->hasKonfirmasiTables();
        $hasHppSyncCols = $this->hasHppSyncColumns();
        $appliedSummaryByStockOut = [];

        if ($hasKonfirmasiTable && $hasHppSyncCols && $filteredStockOuts->isNotEmpty()) {
            $appliedSummaryByStockOut = DB::table('konfirmasi_barang')
                ->whereIn('applied_stock_out_id', $filteredStockOuts->pluck('id')->all())
                ->where('status', 'applied')
                ->selectRaw('applied_stock_out_id, COUNT(*) as count_applied, COALESCE(SUM(selisih_profit), 0) as total_selisih')
                ->groupBy('applied_stock_out_id')
                ->get()
                ->keyBy('applied_stock_out_id')
                ->all();
        }

        // Kelompokkan setiap laporan berdasarkan seller pemilik toko pada laporan tersebut
        $grouped = [];
        $totalQty = 0;
        $totalHpp = 0.0;
        $totalSellingPrice = 0.0;

        foreach ($filteredStockOuts as $so) {
            $seller = $so->store?->seller;
            $sellerKey = $seller ? (string) $seller->id : 'unassigned';
            $sellerName = $seller?->seller_name ?: 'Tanpa Seller';

            $rowQty = (int) ($so->items_sum_qty ?? 0);
            $rowHpp = ($hasTotalAmount && (float) ($so->total_amount ?? 0) > 0)
                ? (float) $so->total_amount
                : (float) ($computedHppMap[$so->id] ?? 0);
            $rowSelling = (float) ($so->total_selling_price ?? 0);

            $totalQty += $rowQty;
            $totalHpp += $rowHpp;
            $totalSellingPrice += $rowSelling;

            if (! isset($grouped[$sellerKey])) {
                $grouped[$sellerKey] = [
                    'seller_key' => $sellerKey,
                    'seller_id' => $seller ? (int) $seller->id : null,
                    'seller_name' => $sellerName,
                    'stores' => [],
                    'report_count' => 0,
                    'total_qty' => 0,
                    'total_hpp' => 0.0,
                    'total_selling_price' => 0.0,
                    'reports' => [],
                ];
            }

            $storeName = $so->store?->store_name;
            if ($storeName && ! in_array($storeName, $grouped[$sellerKey]['stores'], true)) {
                $grouped[$sellerKey]['stores'][] = $storeName;
            }

            $grouped[$sellerKey]['report_count']++;
            $grouped[$sellerKey]['total_qty'] += $rowQty;
            $grouped[$sellerKey]['total_hpp'] += $rowHpp;
            $grouped[$sellerKey]['total_selling_price'] += $rowSelling;

            $appliedMeta = $appliedSummaryByStockOut[$so->id] ?? null;

            $grouped[$sellerKey]['reports'][] = [
                'id' => (int) $so->id,
                'detail_key' => StockOut::encodeRouteKey((int) $so->id),
                'date' => $so->date ? $so->date->format('Y-m-d') : null,
                'note' => $so->note,
                'qty' => $rowQty,
                'total_hpp' => $rowHpp,
                'total_selling_price' => $rowSelling,
                'bruto' => (float) ($so->bruto ?? 0),
                'applied_konfirmasi_count' => $appliedMeta ? (int) $appliedMeta->count_applied : 0,
                'applied_selisih_profit' => $appliedMeta ? (float) $appliedMeta->total_selisih : 0.0,
                'store' => $so->store ? [
                    'id' => (int) $so->store->id,
                    'store_name' => $so->store->store_name,
                    'marketplace' => $so->store->marketplace,
                ] : null,
                'warehouse' => $so->warehouse ? [
                    'id' => (int) $so->warehouse->id,
                    'name' => $so->warehouse->name,
                ] : null,
                'user' => $so->user ? [
                    'id' => (int) $so->user->id,
                    'name' => $so->user->name,
                ] : null,
            ];
        }

        // Urutkan seller A-Z, "Tanpa Seller" di paling bawah
        $sellerGroups = collect($grouped)
            ->sort(function ($a, $b) {
                if ($a['seller_id'] === null && $b['seller_id'] !== null) {
                    return 1;
                }
                if ($a['seller_id'] !== null && $b['seller_id'] === null) {
                    return -1;
                }

                return strnatcasecmp($a['seller_name'], $b['seller_name']);
            })
            ->values()
            ->all();

        // Data List Konfirmasi Barang (lazy-load items lewat endpoint /{id}/items)
        $konfirmasiBarangs = [];
        $konfirmasiMetrics = [
            'total_records' => 0,
            'applied_count' => 0,
            'draft_count' => 0,
            'total_hpp_awal' => 0.0,
            'total_hpp_konfirmasi' => 0.0,
            'total_selisih_profit' => 0.0,
        ];

        if ($hasKonfirmasiTable) {
            $konfirmasiQuery = KonfirmasiBarang::query()
                ->with(['user:id,name'])
                ->withCount('items')
                ->when($selectedPeriodId !== null, fn ($q) => $q->where('period_id', $selectedPeriodId))
                ->when($sellerIdFilter !== null && $sellerIdFilter !== '' && $sellerIdFilter !== 'unassigned', fn ($q) => $q->where('seller_id', $sellerIdFilter))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('nama_seller', 'like', "%{$search}%")
                            ->orWhere('toko_seller', 'like', "%{$search}%")
                            ->orWhere('barang_awal', 'like', "%{$search}%")
                            ->orWhere('periode', 'like', "%{$search}%")
                            ->orWhereHas('items', function ($itemQ) use ($search) {
                                $itemQ->where('barang_konfirmasi', 'like', "%{$search}%")
                                    ->orWhere('size', 'like', "%{$search}%");
                            });
                        if ($this->hasSizeAwalColumn()) {
                            $sub->orWhere('size_awal', 'like', "%{$search}%");
                        }
                    });
                })
                ->orderByDesc('tanggal')
                ->orderByDesc('created_at')
                ->get();

            $konfirmasiBarangs = $konfirmasiQuery->map(function (KonfirmasiBarang $kb) use (&$konfirmasiMetrics) {
                $status = (string) ($kb->status ?? 'draft');
                $totalHppAwal = (float) ($kb->total_hpp_awal ?? 0);
                $totalHppKonf = (float) ($kb->total_hpp_konfirmasi ?? 0);
                $selisih = (float) ($kb->selisih_profit ?? ($totalHppAwal - $totalHppKonf));

                $konfirmasiMetrics['total_records']++;
                if ($status === 'applied') {
                    $konfirmasiMetrics['applied_count']++;
                } else {
                    $konfirmasiMetrics['draft_count']++;
                }
                $konfirmasiMetrics['total_hpp_awal'] += $totalHppAwal;
                $konfirmasiMetrics['total_hpp_konfirmasi'] += $totalHppKonf;
                $konfirmasiMetrics['total_selisih_profit'] += $selisih;

                $appliedStockOutId = $kb->applied_stock_out_id ? (int) $kb->applied_stock_out_id : null;

                return [
                    'id' => $kb->id,
                    'tanggal' => $kb->tanggal ? $kb->tanggal->format('Y-m-d') : null,
                    'period_id' => $kb->period_id,
                    'periode' => $kb->periode,
                    'seller_id' => $kb->seller_id,
                    'nama_seller' => $kb->nama_seller,
                    'store_id' => $kb->store_id,
                    'toko_seller' => $kb->toko_seller,
                    'stock_out_id' => $kb->stock_out_id,
                    'barang_awal' => $kb->barang_awal,
                    'size_awal' => $kb->size_awal,
                    'barang_awal_variant_id' => $kb->barang_awal_variant_id ? (int) $kb->barang_awal_variant_id : null,
                    'hpp_awal' => (float) ($kb->hpp_awal ?? 0),
                    'total_hpp_awal' => $totalHppAwal,
                    'total_hpp_konfirmasi' => $totalHppKonf,
                    'selisih_profit' => $selisih,
                    'status' => $status,
                    'applied_at' => $kb->applied_at ? $kb->applied_at->format('Y-m-d H:i') : null,
                    'applied_stock_out_id' => $appliedStockOutId,
                    'applied_stock_out_key' => $appliedStockOutId ? StockOut::encodeRouteKey($appliedStockOutId) : null,
                    'total_qty' => (int) $kb->total_qty,
                    'items_count' => (int) ($kb->items_count ?? 0),
                    'user_name' => $kb->user?->name,
                ];
            })->values()->all();
        }

        return Inertia::render('Superadmin/Warehouse/KonfirmasiBarang/Index', [
            'periods' => $this->formatPeriods($periods),
            'selectedPeriod' => $selectedPeriod ? $this->formatPeriod($selectedPeriod) : null,
            'sellerGroups' => $sellerGroups,
            'sellers' => $availableSellers,
            'konfirmasiBarangs' => $konfirmasiBarangs,
            'konfirmasiMetrics' => $konfirmasiMetrics,
            'hasKonfirmasiTable' => $hasKonfirmasiTable,
            'hasHppSyncCols' => $hasHppSyncCols,
            'initialTab' => $initialTab,
            'metrics' => [
                'total_sellers' => count($sellerGroups),
                'total_reports' => $filteredStockOuts->count(),
                'total_qty' => $totalQty,
                'total_hpp' => $totalHpp,
                'total_selling_price' => $totalSellingPrice,
            ],
            'filters' => [
                'period_id' => $selectedPeriodId ? (string) $selectedPeriodId : '',
                'seller_id' => $sellerIdFilter !== null ? (string) $sellerIdFilter : '',
                'search' => $search,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $periods = $this->getPeriodsList();
        $selectedPeriod = $this->resolveSelectedPeriod($periods, $request->input('period_id'));
        $prefillSellerId = $request->filled('seller_id') ? (int) $request->input('seller_id') : null;

        return Inertia::render('Superadmin/Warehouse/KonfirmasiBarang/Form', [
            'periods' => $this->formatPeriods($periods),
            'selectedPeriod' => $selectedPeriod ? $this->formatPeriod($selectedPeriod) : null,
            'sellers' => $this->getAllSellersWithStores(),
            'konfirmasiBarang' => null,
            'prefill' => [
                'tanggal' => $request->input('tanggal') ?: now()->format('Y-m-d'),
                'period_id' => $selectedPeriod ? (int) $selectedPeriod->id : null,
                'seller_id' => $prefillSellerId,
                'store_id' => $request->filled('store_id') ? (int) $request->input('store_id') : null,
                'stock_out_id' => $request->filled('stock_out_id') ? (int) $request->input('stock_out_id') : null,
            ],
            'initialSellerProducts' => $prefillSellerId ? $this->loadSellerProducts($prefillSellerId) : [],
        ]);
    }

    public function edit(KonfirmasiBarang $konfirmasiBarang): Response|RedirectResponse
    {
        if (($konfirmasiBarang->status ?? 'draft') === 'applied') {
            return redirect()
                ->route('superadmin.warehouse.konfirmasi-barang.index', [
                    'period_id' => $konfirmasiBarang->period_id,
                    'tab' => 'list',
                ])
                ->with('error', 'Data konfirmasi sudah diterapkan ke Stock Out. Lakukan Rollback terlebih dahulu jika ingin mengedit.');
        }

        $konfirmasiBarang->load(['items', 'user:id,name']);

        $periods = $this->getPeriodsList();
        $selectedPeriod = $this->resolveSelectedPeriod($periods, $konfirmasiBarang->period_id);
        $sellerId = $konfirmasiBarang->seller_id ? (int) $konfirmasiBarang->seller_id : null;

        return Inertia::render('Superadmin/Warehouse/KonfirmasiBarang/Form', [
            'periods' => $this->formatPeriods($periods),
            'selectedPeriod' => $selectedPeriod ? $this->formatPeriod($selectedPeriod) : null,
            'sellers' => $this->getAllSellersWithStores(),
            'konfirmasiBarang' => $this->formatKonfirmasiRecord($konfirmasiBarang),
            'prefill' => null,
            'initialSellerProducts' => $sellerId ? $this->loadSellerProducts($sellerId) : [],
        ]);
    }

    public function getSellerProducts(Request $request): JsonResponse
    {
        $sellerId = $request->input('seller_id');
        if (! $sellerId) {
            return response()->json([]);
        }

        return response()->json($this->loadSellerProducts((int) $sellerId));
    }

    public function items(KonfirmasiBarang $konfirmasiBarang): JsonResponse
    {
        $konfirmasiBarang->load(['items', 'user:id,name']);

        return response()->json($this->formatKonfirmasiRecord($konfirmasiBarang));
    }

    /**
     * Cari kandidat transaksi Stock Out pada periode & seller/toko yang memiliki SKU Barang Awal
     * untuk dikomparasi dan diterapkan.
     */
    public function candidates(KonfirmasiBarang $konfirmasiBarang): JsonResponse
    {
        $konfirmasiBarang->load(['items', 'barangAwalVariant:id,sku,size,price']);

        $variantId = $konfirmasiBarang->barang_awal_variant_id
            ? (int) $konfirmasiBarang->barang_awal_variant_id
            : $this->tryResolveVariantId($konfirmasiBarang->seller_id, $konfirmasiBarang->barang_awal, $konfirmasiBarang->size_awal);

        if (! $variantId) {
            return response()->json([
                'konfirmasi' => $this->formatKonfirmasiRecord($konfirmasiBarang),
                'variant_resolved' => false,
                'message' => 'Varian SKU Barang Awal belum terhubung ke katalog. Edit data ini lalu pilih Produk & Size Awal dari katalog seller.',
                'candidates' => [],
            ]);
        }

        $hasKonfColOnItems = Schema::hasColumn('stock_out_items', 'konfirmasi_barang_id');

        $stockOuts = StockOut::query()
            ->when($konfirmasiBarang->period_id, fn ($q) => $q->where('period_id', $konfirmasiBarang->period_id))
            ->when($konfirmasiBarang->store_id, function ($q) use ($konfirmasiBarang) {
                $q->where('store_id', $konfirmasiBarang->store_id);
            }, function ($q) use ($konfirmasiBarang) {
                if ($konfirmasiBarang->seller_id) {
                    $q->whereHas('store', fn ($sq) => $sq->where('seller_id', $konfirmasiBarang->seller_id));
                }
            })
            ->whereHas('items', function ($iq) use ($variantId, $hasKonfColOnItems) {
                $iq->where('product_variant_id', $variantId)
                    ->where('qty', '>', 0);
                if ($hasKonfColOnItems) {
                    $iq->whereNull('konfirmasi_barang_id');
                }
            })
            ->with([
                'warehouse:id,name',
                'store:id,store_name,marketplace',
                'user:id,name',
                'items' => function ($iq) use ($variantId, $hasKonfColOnItems) {
                    $iq->where('product_variant_id', $variantId)
                        ->where('qty', '>', 0);
                    if ($hasKonfColOnItems) {
                        $iq->whereNull('konfirmasi_barang_id');
                    }
                },
            ])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        $totalQtyNeeded = (int) $konfirmasiBarang->total_qty;
        $totalHppKonf = (float) $konfirmasiBarang->items->sum(fn ($it) => (float) $it->qty * (float) $it->hpp);

        $candidates = $stockOuts->map(function (StockOut $so) use ($totalQtyNeeded, $totalHppKonf, $konfirmasiBarang) {
            $availableQty = (int) $so->items->sum('qty');
            $firstItemPrice = (float) ($so->items->first()?->price ?? $konfirmasiBarang->hpp_awal ?? 0);
            $hppAwalBefore = $totalQtyNeeded * $firstItemPrice;
            $selisih = $hppAwalBefore - $totalHppKonf;

            return [
                'id' => (int) $so->id,
                'detail_key' => StockOut::encodeRouteKey((int) $so->id),
                'date' => $so->date ? $so->date->format('Y-m-d') : null,
                'store_name' => $so->store?->store_name ?? '-',
                'warehouse_name' => $so->warehouse?->name ?? '-',
                'user_name' => $so->user?->name ?? '-',
                'note' => $so->note,
                'available_qty' => $availableQty,
                'is_sufficient' => $availableQty >= $totalQtyNeeded,
                'hpp_awal_unit' => $firstItemPrice,
                'total_hpp_awal' => $hppAwalBefore,
                'total_hpp_konfirmasi' => $totalHppKonf,
                'selisih_profit' => $selisih,
                'stock_out_total_hpp_before' => (float) ($so->total_amount ?? 0),
                'stock_out_total_hpp_after' => max(0.0, (float) ($so->total_amount ?? 0) - $selisih),
                'is_linked_default' => $konfirmasiBarang->stock_out_id !== null && (int) $konfirmasiBarang->stock_out_id === (int) $so->id,
            ];
        })->values()->all();

        return response()->json([
            'konfirmasi' => $this->formatKonfirmasiRecord($konfirmasiBarang),
            'variant_resolved' => true,
            'resolved_variant_id' => $variantId,
            'candidates' => $candidates,
        ]);
    }

    /**
     * Terapkan Konfirmasi Barang ke transaksi Stock Out:
     * 1. Split/ganti item Barang Awal di stock_out_items menjadi item Barang Konfirmasi
     * 2. Kembalikan stok fisik Barang Awal (+qty) & kurangi stok fisik Barang Konfirmasi (-qty) + StockLog
     * 3. Hitung ulang stock_outs.total_amount sehingga profit & hutang seller ikut terkoreksi
     */
    public function apply(Request $request, KonfirmasiBarang $konfirmasiBarang): RedirectResponse
    {
        if (! $this->hasHppSyncColumns()) {
            return redirect()->back()->with('error', 'Kolom sinkronisasi HPP/Stock Out belum dimigrasi. Jalankan migrasi terlebih dahulu.');
        }

        if (($konfirmasiBarang->status ?? 'draft') === 'applied') {
            return redirect()->back()->with('error', 'Data konfirmasi barang ini sudah diterapkan sebelumnya.');
        }

        $validated = $request->validate([
            'stock_out_id' => ['required', 'integer', 'exists:stock_outs,id'],
        ]);

        $konfirmasiBarang->load('items');

        if ($konfirmasiBarang->items->isEmpty()) {
            return redirect()->back()->with('error', 'Data konfirmasi tidak memiliki item barang konfirmasi.');
        }

        $awalVariantId = $konfirmasiBarang->barang_awal_variant_id
            ? (int) $konfirmasiBarang->barang_awal_variant_id
            : $this->tryResolveVariantId($konfirmasiBarang->seller_id, $konfirmasiBarang->barang_awal, $konfirmasiBarang->size_awal);

        if (! $awalVariantId) {
            return redirect()->back()->with('error', 'Varian SKU Barang Awal belum terhubung ke katalog. Edit data ini lalu pilih Produk & Size Awal terlebih dahulu.');
        }

        // Pastikan setiap item konfirmasi punya product_variant_id
        $resolvedItemMap = [];
        foreach ($konfirmasiBarang->items as $item) {
            $itemVariantId = $item->product_variant_id
                ? (int) $item->product_variant_id
                : $this->tryResolveVariantId($konfirmasiBarang->seller_id, $item->barang_konfirmasi, $item->size);

            if (! $itemVariantId) {
                return redirect()->back()->with('error', "Varian SKU untuk barang konfirmasi \"{$item->barang_konfirmasi}\" (Size: {$item->size}) belum terhubung ke katalog. Silakan edit dan pilih dari produk seller.");
            }
            $resolvedItemMap[$item->id] = $itemVariantId;
        }

        $stockOutId = (int) $validated['stock_out_id'];
        $userId = $request->user()?->id;

        try {
            DB::transaction(function () use ($konfirmasiBarang, $awalVariantId, $resolvedItemMap, $stockOutId, $userId) {
                $stockOut = StockOut::lockForUpdate()->findOrFail($stockOutId);
                $warehouseId = (int) $stockOut->warehouse_id;
                $totalQtyNeeded = (int) $konfirmasiBarang->total_qty;

                $matchingRows = StockOutItem::query()
                    ->where('stock_out_id', $stockOut->id)
                    ->where('product_variant_id', $awalVariantId)
                    ->whereNull('konfirmasi_barang_id')
                    ->where('qty', '>', 0)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $availableQty = (int) $matchingRows->sum('qty');
                if ($availableQty < $totalQtyNeeded) {
                    throw new \RuntimeException("Qty barang awal di Stock Out #{$stockOut->id} hanya tersedia {$availableQty} pcs, kurang dari total qty konfirmasi ({$totalQtyNeeded} pcs).");
                }

                $firstRow = $matchingRows->first();
                $actualHppAwal = (float) ($firstRow?->price ?? $konfirmasiBarang->hpp_awal ?? 0);
                if ($actualHppAwal <= 0) {
                    $actualHppAwal = (float) (ProductVariant::whereKey($awalVariantId)->value('price') ?? 0);
                }
                $originalSellingPrice = (float) ($firstRow?->selling_price ?? 0);

                // 1. Kurangi/hapus qty Barang Awal pada stock_out_items
                $remaining = $totalQtyNeeded;
                foreach ($matchingRows as $row) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $rowQty = (int) $row->qty;
                    if ($rowQty <= $remaining) {
                        $remaining -= $rowQty;
                        $row->delete();
                    } else {
                        $row->qty = $rowQty - $remaining;
                        $row->save();
                        $remaining = 0;
                    }
                }

                // 2. Kembalikan stok fisik Barang Awal (+totalQtyNeeded) di gudang transaksi
                $this->adjustWarehouseStock(
                    warehouseId: $warehouseId,
                    variantId: $awalVariantId,
                    delta: $totalQtyNeeded,
                    type: 'MANUAL_ADD',
                    note: "Konfirmasi Barang: kembalikan {$konfirmasiBarang->barang_awal} ({$konfirmasiBarang->size_awal}) pada StockOut #{$stockOut->id}",
                    userId: $userId,
                    referenceId: $stockOut->id,
                );

                // 3. Insert baris pengganti di stock_out_items & kurangi stok fisik masing-masing Barang Konfirmasi
                $totalHppKonf = 0.0;
                foreach ($konfirmasiBarang->items as $item) {
                    $itemVariantId = $resolvedItemMap[$item->id];
                    $variant = ProductVariant::with('product:id,konveksi_id')->find($itemVariantId);
                    $itemHpp = (float) $item->hpp > 0 ? (float) $item->hpp : (float) ($variant?->price ?? 0);
                    $itemQty = (int) $item->qty;
                    $itemSubtotal = $itemQty * $itemHpp;
                    $totalHppKonf += $itemSubtotal;

                    // Update snapshot variant & HPP pada item konfirmasi
                    $item->update([
                        'product_variant_id' => $itemVariantId,
                        'hpp' => $itemHpp,
                        'subtotal_hpp' => $itemSubtotal,
                    ]);

                    StockOutItem::create([
                        'stock_out_id' => $stockOut->id,
                        'product_variant_id' => $itemVariantId,
                        'konveksi_id' => $variant?->product?->konveksi_id,
                        'konfirmasi_barang_id' => $konfirmasiBarang->id,
                        'qty' => $itemQty,
                        'price' => $itemHpp,
                        'selling_price' => $originalSellingPrice,
                    ]);

                    $this->adjustWarehouseStock(
                        warehouseId: $warehouseId,
                        variantId: $itemVariantId,
                        delta: -$itemQty,
                        type: 'STOCK_OUT',
                        note: "Konfirmasi Barang: keluar {$item->barang_konfirmasi} ({$item->size}) pengganti {$konfirmasiBarang->barang_awal} pada StockOut #{$stockOut->id}",
                        userId: $userId,
                        referenceId: $stockOut->id,
                    );
                }

                // 4. Recalculate stock_outs.total_amount (HPP Modal transaksi)
                $newTotalAmount = (float) StockOutItem::query()
                    ->where('stock_out_id', $stockOut->id)
                    ->selectRaw('COALESCE(SUM(qty * price), 0) as total_hpp')
                    ->value('total_hpp');

                if (Schema::hasColumn('stock_outs', 'total_amount')) {
                    $stockOut->total_amount = $newTotalAmount;
                    $stockOut->save();
                }

                // 5. Update status & ringkasan HPP/Selisih pada KonfirmasiBarang
                $totalHppAwal = $totalQtyNeeded * $actualHppAwal;
                $selisihProfit = $totalHppAwal - $totalHppKonf;

                $konfirmasiBarang->update([
                    'barang_awal_variant_id' => $awalVariantId,
                    'hpp_awal' => $actualHppAwal,
                    'total_hpp_awal' => $totalHppAwal,
                    'total_hpp_konfirmasi' => $totalHppKonf,
                    'selisih_profit' => $selisihProfit,
                    'status' => 'applied',
                    'applied_at' => now(),
                    'applied_stock_out_id' => $stockOut->id,
                    'stock_out_id' => $stockOut->id,
                ]);
            });
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Konfirmasi barang berhasil diterapkan ke Stock Out! Stok fisik dan HPP/profit telah diperbarui otomatis.');
    }

    /**
     * Batalkan / Rollback Konfirmasi Barang yang sudah diterapkan ke Stock Out.
     */
    public function rollback(Request $request, KonfirmasiBarang $konfirmasiBarang): RedirectResponse
    {
        if (! $this->hasHppSyncColumns()) {
            return redirect()->back()->with('error', 'Kolom sinkronisasi HPP/Stock Out belum dimigrasi.');
        }

        if (($konfirmasiBarang->status ?? 'draft') !== 'applied' || ! $konfirmasiBarang->applied_stock_out_id) {
            return redirect()->back()->with('error', 'Data konfirmasi barang ini belum diterapkan.');
        }

        $userId = $request->user()?->id;

        DB::transaction(function () use ($konfirmasiBarang, $userId) {
            $stockOut = StockOut::lockForUpdate()->find($konfirmasiBarang->applied_stock_out_id);

            if ($stockOut) {
                $warehouseId = (int) $stockOut->warehouse_id;
                $replacementRows = StockOutItem::query()
                    ->where('stock_out_id', $stockOut->id)
                    ->where('konfirmasi_barang_id', $konfirmasiBarang->id)
                    ->lockForUpdate()
                    ->get();

                $restoredSellingPrice = (float) ($replacementRows->first()?->selling_price ?? 0);

                // 1. Kembalikan stok fisik barang konfirmasi (+qty) & hapus baris pengganti di stock_out_items
                foreach ($replacementRows as $repRow) {
                    $repQty = (int) $repRow->qty;
                    if ($repQty > 0 && $repRow->product_variant_id) {
                        $this->adjustWarehouseStock(
                            warehouseId: $warehouseId,
                            variantId: (int) $repRow->product_variant_id,
                            delta: $repQty,
                            type: 'MANUAL_ADD',
                            note: "Rollback Konfirmasi Barang pada StockOut #{$stockOut->id}",
                            userId: $userId,
                            referenceId: $stockOut->id,
                        );
                    }
                    $repRow->delete();
                }

                // 2. Kembalikan baris Barang Awal ke stock_out_items & potong lagi stok fisiknya (-total_qty)
                $awalVariantId = (int) $konfirmasiBarang->barang_awal_variant_id;
                $totalQty = (int) $konfirmasiBarang->total_qty;
                if ($awalVariantId > 0 && $totalQty > 0) {
                    $existingAwalRow = StockOutItem::query()
                        ->where('stock_out_id', $stockOut->id)
                        ->where('product_variant_id', $awalVariantId)
                        ->whereNull('konfirmasi_barang_id')
                        ->lockForUpdate()
                        ->first();

                    if ($existingAwalRow) {
                        $existingAwalRow->qty = (int) $existingAwalRow->qty + $totalQty;
                        $existingAwalRow->save();
                    } else {
                        $awalVariant = ProductVariant::with('product:id,konveksi_id')->find($awalVariantId);
                        StockOutItem::create([
                            'stock_out_id' => $stockOut->id,
                            'product_variant_id' => $awalVariantId,
                            'konveksi_id' => $awalVariant?->product?->konveksi_id,
                            'konfirmasi_barang_id' => null,
                            'qty' => $totalQty,
                            'price' => (float) ($konfirmasiBarang->hpp_awal ?? $awalVariant?->price ?? 0),
                            'selling_price' => $restoredSellingPrice,
                        ]);
                    }

                    $this->adjustWarehouseStock(
                        warehouseId: $warehouseId,
                        variantId: $awalVariantId,
                        delta: -$totalQty,
                        type: 'STOCK_OUT',
                        note: "Rollback Konfirmasi Barang: kembalikan keluar {$konfirmasiBarang->barang_awal} ({$konfirmasiBarang->size_awal}) pada StockOut #{$stockOut->id}",
                        userId: $userId,
                        referenceId: $stockOut->id,
                    );
                }

                // 3. Recalculate stock_outs.total_amount
                $newTotalAmount = (float) StockOutItem::query()
                    ->where('stock_out_id', $stockOut->id)
                    ->selectRaw('COALESCE(SUM(qty * price), 0) as total_hpp')
                    ->value('total_hpp');

                if (Schema::hasColumn('stock_outs', 'total_amount')) {
                    $stockOut->total_amount = $newTotalAmount;
                    $stockOut->save();
                }
            }

            $konfirmasiBarang->update([
                'status' => 'draft',
                'applied_at' => null,
                'applied_stock_out_id' => null,
            ]);
        });

        return redirect()->back()->with('success', 'Konfirmasi barang berhasil di-rollback. Data Stock Out dan stok fisik telah dikembalikan.');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->has('entries')) {
            $validated = $request->validate([
                'tanggal' => ['required', 'date'],
                'period_id' => ['nullable', 'integer', 'exists:periods,id'],
                'periode' => ['nullable', 'string', 'max:255'],
                'seller_id' => ['required', 'integer', 'exists:sellers,id'],
                'nama_seller' => ['nullable', 'string', 'max:255'],
                'store_id' => ['required', 'integer', 'exists:stores,id'],
                'toko_seller' => ['nullable', 'string', 'max:255'],
                'stock_out_id' => ['nullable', 'integer', 'exists:stock_outs,id'],
                'entries' => ['required', 'array', 'min:1'],
                'entries.*.barang_awal' => ['required', 'string', 'max:255'],
                'entries.*.size_awal' => ['nullable', 'string', 'max:50'],
                'entries.*.barang_awal_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
                'entries.*.hpp_awal' => ['nullable', 'numeric', 'min:0'],
                'entries.*.items' => ['required', 'array', 'min:1'],
                'entries.*.items.*.barang_konfirmasi' => ['required', 'string', 'max:255'],
                'entries.*.items.*.size' => ['nullable', 'string', 'max:50'],
                'entries.*.items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
                'entries.*.items.*.hpp' => ['nullable', 'numeric', 'min:0'],
                'entries.*.items.*.qty' => ['required', 'integer', 'min:1'],
            ]);

            $entries = $validated['entries'];
        } else {
            $validated = $this->validateKonfirmasiPayload($request);
            $entries = [[
                'barang_awal' => $validated['barang_awal'],
                'size_awal' => $validated['size_awal'] ?? null,
                'barang_awal_variant_id' => $validated['barang_awal_variant_id'] ?? null,
                'hpp_awal' => $validated['hpp_awal'] ?? 0,
                'items' => $validated['items'],
            ]];
        }

        $resolved = $this->resolveHeaderNames($validated);
        $hasSizeAwal = $this->hasSizeAwalColumn();
        $hasHppCols = $this->hasHppSyncColumns();
        $sellerId = (int) $validated['seller_id'];

        DB::transaction(function () use ($request, $validated, $resolved, $entries, $hasSizeAwal, $hasHppCols, $sellerId) {
            foreach ($entries as $entry) {
                $totalQty = collect($entry['items'])->sum(fn ($item) => (int) $item['qty']);

                $awalVariantId = ! empty($entry['barang_awal_variant_id'])
                    ? (int) $entry['barang_awal_variant_id']
                    : $this->tryResolveVariantId($sellerId, (string) $entry['barang_awal'], $entry['size_awal'] ?? null);

                $hppAwal = isset($entry['hpp_awal']) && (float) $entry['hpp_awal'] > 0
                    ? (float) $entry['hpp_awal']
                    : ($awalVariantId ? (float) (ProductVariant::whereKey($awalVariantId)->value('price') ?? 0) : 0.0);

                $preparedItems = [];
                $totalHppKonf = 0.0;
                foreach ($entry['items'] as $item) {
                    $itemQty = (int) $item['qty'];
                    $itemSize = isset($item['size']) && trim((string) $item['size']) !== ''
                        ? trim((string) $item['size'])
                        : null;
                    $itemVariantId = ! empty($item['product_variant_id'])
                        ? (int) $item['product_variant_id']
                        : $this->tryResolveVariantId($sellerId, (string) $item['barang_konfirmasi'], $itemSize);

                    $itemHpp = isset($item['hpp']) && (float) $item['hpp'] > 0
                        ? (float) $item['hpp']
                        : ($itemVariantId ? (float) (ProductVariant::whereKey($itemVariantId)->value('price') ?? 0) : 0.0);

                    $subtotalHpp = $itemQty * $itemHpp;
                    $totalHppKonf += $subtotalHpp;

                    $itemPayload = [
                        'barang_konfirmasi' => trim((string) $item['barang_konfirmasi']),
                        'size' => $itemSize,
                        'qty' => $itemQty,
                    ];

                    if ($hasHppCols) {
                        $itemPayload['product_variant_id'] = $itemVariantId;
                        $itemPayload['hpp'] = $itemHpp;
                        $itemPayload['subtotal_hpp'] = $subtotalHpp;
                    }

                    $preparedItems[] = $itemPayload;
                }

                $totalHppAwal = $totalQty * $hppAwal;
                $selisihProfit = $totalHppAwal - $totalHppKonf;

                $data = [
                    'tanggal' => $validated['tanggal'],
                    'period_id' => $validated['period_id'] ?? null,
                    'periode' => $resolved['periode'],
                    'seller_id' => $sellerId,
                    'nama_seller' => $resolved['nama_seller'],
                    'store_id' => $validated['store_id'] ?? null,
                    'toko_seller' => $resolved['toko_seller'],
                    'stock_out_id' => $validated['stock_out_id'] ?? null,
                    'barang_awal' => trim((string) $entry['barang_awal']),
                    'total_qty' => $totalQty,
                    'user_id' => $request->user()?->id,
                ];

                if ($hasSizeAwal) {
                    $sizeAwal = isset($entry['size_awal']) ? trim((string) $entry['size_awal']) : '';
                    $data['size_awal'] = $sizeAwal !== '' ? $sizeAwal : null;
                }

                if ($hasHppCols) {
                    $data['barang_awal_variant_id'] = $awalVariantId;
                    $data['hpp_awal'] = $hppAwal;
                    $data['total_hpp_awal'] = $totalHppAwal;
                    $data['total_hpp_konfirmasi'] = $totalHppKonf;
                    $data['selisih_profit'] = $selisihProfit;
                    $data['status'] = 'draft';
                }

                $konfirmasi = KonfirmasiBarang::create($data);

                foreach ($preparedItems as $itemPayload) {
                    $konfirmasi->items()->create($itemPayload);
                }
            }
        });

        $count = count($entries);

        return redirect()
            ->route('superadmin.warehouse.konfirmasi-barang.index', array_filter([
                'period_id' => $validated['period_id'] ?? null,
                'tab' => 'list',
            ]))
            ->with('success', $count > 1
                ? "{$count} data konfirmasi barang berhasil disimpan."
                : 'Data konfirmasi barang berhasil disimpan.');
    }

    public function update(Request $request, KonfirmasiBarang $konfirmasiBarang): RedirectResponse
    {
        if (($konfirmasiBarang->status ?? 'draft') === 'applied') {
            return redirect()->back()->with('error', 'Data konfirmasi sudah diterapkan ke Stock Out. Lakukan Rollback terlebih dahulu sebelum mengedit.');
        }

        $validated = $this->validateKonfirmasiPayload($request);
        $resolved = $this->resolveHeaderNames($validated);
        $hasSizeAwal = $this->hasSizeAwalColumn();
        $hasHppCols = $this->hasHppSyncColumns();
        $sellerId = (int) $validated['seller_id'];

        DB::transaction(function () use ($konfirmasiBarang, $validated, $resolved, $hasSizeAwal, $hasHppCols, $sellerId) {
            $totalQty = collect($validated['items'])->sum(fn ($item) => (int) $item['qty']);

            $awalVariantId = ! empty($validated['barang_awal_variant_id'])
                ? (int) $validated['barang_awal_variant_id']
                : $this->tryResolveVariantId($sellerId, (string) $validated['barang_awal'], $validated['size_awal'] ?? null);

            $hppAwal = isset($validated['hpp_awal']) && (float) $validated['hpp_awal'] > 0
                ? (float) $validated['hpp_awal']
                : ($awalVariantId ? (float) (ProductVariant::whereKey($awalVariantId)->value('price') ?? 0) : 0.0);

            $preparedItems = [];
            $totalHppKonf = 0.0;
            foreach ($validated['items'] as $item) {
                $itemQty = (int) $item['qty'];
                $itemSize = isset($item['size']) && trim((string) $item['size']) !== ''
                    ? trim((string) $item['size'])
                    : null;
                $itemVariantId = ! empty($item['product_variant_id'])
                    ? (int) $item['product_variant_id']
                    : $this->tryResolveVariantId($sellerId, (string) $item['barang_konfirmasi'], $itemSize);

                $itemHpp = isset($item['hpp']) && (float) $item['hpp'] > 0
                    ? (float) $item['hpp']
                    : ($itemVariantId ? (float) (ProductVariant::whereKey($itemVariantId)->value('price') ?? 0) : 0.0);

                $subtotalHpp = $itemQty * $itemHpp;
                $totalHppKonf += $subtotalHpp;

                $itemPayload = [
                    'barang_konfirmasi' => trim((string) $item['barang_konfirmasi']),
                    'size' => $itemSize,
                    'qty' => $itemQty,
                ];

                if ($hasHppCols) {
                    $itemPayload['product_variant_id'] = $itemVariantId;
                    $itemPayload['hpp'] = $itemHpp;
                    $itemPayload['subtotal_hpp'] = $subtotalHpp;
                }

                $preparedItems[] = $itemPayload;
            }

            $totalHppAwal = $totalQty * $hppAwal;
            $selisihProfit = $totalHppAwal - $totalHppKonf;

            $data = [
                'tanggal' => $validated['tanggal'],
                'period_id' => $validated['period_id'] ?? null,
                'periode' => $resolved['periode'],
                'seller_id' => $sellerId,
                'nama_seller' => $resolved['nama_seller'],
                'store_id' => $validated['store_id'] ?? null,
                'toko_seller' => $resolved['toko_seller'],
                'stock_out_id' => $validated['stock_out_id'] ?? null,
                'barang_awal' => trim((string) $validated['barang_awal']),
                'total_qty' => $totalQty,
            ];

            if ($hasSizeAwal) {
                $sizeAwal = isset($validated['size_awal']) ? trim((string) $validated['size_awal']) : '';
                $data['size_awal'] = $sizeAwal !== '' ? $sizeAwal : null;
            }

            if ($hasHppCols) {
                $data['barang_awal_variant_id'] = $awalVariantId;
                $data['hpp_awal'] = $hppAwal;
                $data['total_hpp_awal'] = $totalHppAwal;
                $data['total_hpp_konfirmasi'] = $totalHppKonf;
                $data['selisih_profit'] = $selisihProfit;
            }

            $konfirmasiBarang->update($data);

            $konfirmasiBarang->items()->delete();
            foreach ($preparedItems as $itemPayload) {
                $konfirmasiBarang->items()->create($itemPayload);
            }
        });

        return redirect()
            ->route('superadmin.warehouse.konfirmasi-barang.index', array_filter([
                'period_id' => $validated['period_id'] ?? null,
                'tab' => 'list',
            ]))
            ->with('success', 'Data konfirmasi barang berhasil diperbarui.');
    }

    public function destroy(KonfirmasiBarang $konfirmasiBarang): RedirectResponse
    {
        if (($konfirmasiBarang->status ?? 'draft') === 'applied') {
            return redirect()->back()->with('error', 'Data konfirmasi sudah diterapkan ke Stock Out. Lakukan Rollback terlebih dahulu sebelum menghapus.');
        }

        $konfirmasiBarang->delete();

        return redirect()->back()->with('success', 'Data konfirmasi barang berhasil dihapus.');
    }

    private function adjustWarehouseStock(
        int $warehouseId,
        int $variantId,
        int $delta,
        string $type,
        string $note,
        mixed $userId,
        int $referenceId,
    ): void {
        if ($warehouseId <= 0 || $variantId <= 0 || $delta === 0) {
            return;
        }

        $stock = Stock::firstOrCreate(
            ['warehouse_id' => $warehouseId, 'product_variant_id' => $variantId],
            ['qty' => 0, 'allocated_qty' => 0]
        );

        $before = (int) $stock->qty;
        $after = $before + $delta;
        $stock->qty = $after;
        $stock->save();

        StockLog::create([
            'stock_id' => $stock->id,
            'product_variant_id' => $variantId,
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
            'type' => $type,
            'qty_before' => $before,
            'qty_change' => $delta,
            'qty_after' => $after,
            'note' => $note,
            'reference_type' => StockOut::class,
            'reference_id' => $referenceId,
        ]);
    }

    private function tryResolveVariantId(?int $sellerId, string $label, ?string $size): ?int
    {
        $trimmed = trim($label);
        if ($trimmed === '') {
            return null;
        }

        $sizeNormalized = $size !== null ? trim($size) : '';

        // Ekstrak SKU di dalam tanda kurung jika format "Nama Produk (SKU)"
        $extractedSku = null;
        if (preg_match('/\(([^()]+)\)\s*$/', $trimmed, $m)) {
            $extractedSku = trim($m[1]);
        }

        $query = ProductVariant::query()
            ->when($sellerId, fn ($q) => $q->whereHas('product', fn ($pq) => $pq->where('seller_id', $sellerId)));

        // 1. Exact match by variant SKU
        $bySku = (clone $query)->where('sku', $trimmed)->first();
        if ($bySku) {
            return (int) $bySku->id;
        }

        // 2. Match by product name or product SKU + size
        $productQuery = Product::query()
            ->when($sellerId, fn ($q) => $q->where('seller_id', $sellerId))
            ->where(function ($q) use ($trimmed, $extractedSku) {
                $q->where('product_name', $trimmed)
                    ->orWhere('sku', $trimmed);
                if ($extractedSku) {
                    $q->orWhere('sku', $extractedSku);
                }
            })
            ->with('variants:id,product_id,sku,size')
            ->first();

        if ($productQuery && $productQuery->variants->isNotEmpty()) {
            if ($sizeNormalized !== '') {
                $matched = $productQuery->variants->first(
                    fn ($v) => strcasecmp(trim((string) $v->size), $sizeNormalized) === 0
                );
                if ($matched) {
                    return (int) $matched->id;
                }
            }

            if ($productQuery->variants->count() === 1) {
                return (int) $productQuery->variants->first()->id;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Period>
     */
    private function getPeriodsList(): Collection
    {
        $periodCols = $this->getTableColumns('periods');
        $periodSelect = ['id', 'name', 'start_date', 'end_date'];
        if (isset($periodCols['is_active'])) {
            $periodSelect[] = 'is_active';
        }
        if (isset($periodCols['is_public'])) {
            $periodSelect[] = 'is_public';
        }

        return Period::select($periodSelect)->latest('id')->get();
    }

    /**
     * @param  Collection<int, Period>  $periods
     */
    private function resolveSelectedPeriod(Collection $periods, mixed $requestedPeriodId): ?Period
    {
        $activePeriod = $periods->first(function ($p) {
            return (bool) ($p->is_active ?? $p->is_public ?? false);
        }) ?? $periods->first();

        if ($requestedPeriodId !== null && $requestedPeriodId !== '') {
            return $periods->first(fn ($p) => (string) $p->id === (string) $requestedPeriodId) ?? $activePeriod;
        }

        return $activePeriod;
    }

    /**
     * @param  Collection<int, Period>  $periods
     * @return array<int, array<string, mixed>>
     */
    private function formatPeriods(Collection $periods): array
    {
        return $periods->map(fn (Period $p) => $this->formatPeriod($p))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPeriod(Period $p): array
    {
        return [
            'id' => (int) $p->id,
            'name' => $p->name,
            'start_date' => $p->start_date ? $p->start_date->format('Y-m-d') : null,
            'end_date' => $p->end_date ? $p->end_date->format('Y-m-d') : null,
            'is_active' => (bool) ($p->is_active ?? $p->is_public ?? false),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getAllSellersWithStores(): array
    {
        return Seller::active()
            ->select('id', 'seller_name')
            ->with(['stores:id,seller_id,store_name,marketplace'])
            ->orderBy('seller_name')
            ->get()
            ->map(fn (Seller $seller) => [
                'id' => (int) $seller->id,
                'seller_name' => (string) $seller->seller_name,
                'stores' => $seller->stores->map(fn (Store $st) => [
                    'id' => (int) $st->id,
                    'store_name' => (string) $st->store_name,
                    'marketplace' => $st->marketplace,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadSellerProducts(int $sellerId): array
    {
        return Product::query()
            ->where('seller_id', $sellerId)
            ->with(['variants:id,product_id,sku,size,color,price'])
            ->select('id', 'seller_id', 'product_name', 'sku')
            ->orderBy('product_name')
            ->get()
            ->map(function (Product $product) {
                $variants = $product->variants->map(fn ($v) => [
                    'id' => (int) $v->id,
                    'sku' => (string) ($v->sku ?? ''),
                    'size' => (string) ($v->size ?? ''),
                    'color' => (string) ($v->color ?? ''),
                    'price' => (float) ($v->price ?? 0),
                ])->values()->all();

                $sizes = collect($variants)
                    ->pluck('size')
                    ->filter(fn ($s) => trim((string) $s) !== '')
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'id' => (int) $product->id,
                    'product_name' => (string) $product->product_name,
                    'sku' => (string) ($product->sku ?? ''),
                    'sizes' => $sizes,
                    'variants' => $variants,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatKonfirmasiRecord(KonfirmasiBarang $kb): array
    {
        $appliedStockOutId = $kb->applied_stock_out_id ? (int) $kb->applied_stock_out_id : null;
        $totalHppAwal = (float) ($kb->total_hpp_awal ?? 0);
        $totalHppKonf = (float) ($kb->total_hpp_konfirmasi ?? 0);

        return [
            'id' => $kb->id,
            'tanggal' => $kb->tanggal ? $kb->tanggal->format('Y-m-d') : null,
            'period_id' => $kb->period_id,
            'periode' => $kb->periode,
            'seller_id' => $kb->seller_id,
            'nama_seller' => $kb->nama_seller,
            'store_id' => $kb->store_id,
            'toko_seller' => $kb->toko_seller,
            'stock_out_id' => $kb->stock_out_id,
            'barang_awal' => $kb->barang_awal,
            'size_awal' => $kb->size_awal,
            'barang_awal_variant_id' => $kb->barang_awal_variant_id ? (int) $kb->barang_awal_variant_id : null,
            'hpp_awal' => (float) ($kb->hpp_awal ?? 0),
            'total_hpp_awal' => $totalHppAwal,
            'total_hpp_konfirmasi' => $totalHppKonf,
            'selisih_profit' => (float) ($kb->selisih_profit ?? ($totalHppAwal - $totalHppKonf)),
            'status' => (string) ($kb->status ?? 'draft'),
            'applied_at' => $kb->applied_at ? $kb->applied_at->format('Y-m-d H:i') : null,
            'applied_stock_out_id' => $appliedStockOutId,
            'applied_stock_out_key' => $appliedStockOutId ? StockOut::encodeRouteKey($appliedStockOutId) : null,
            'total_qty' => (int) $kb->total_qty,
            'user_name' => $kb->user?->name,
            'items' => $kb->items->map(fn ($item) => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id ? (int) $item->product_variant_id : null,
                'barang_konfirmasi' => $item->barang_konfirmasi,
                'size' => $item->size,
                'qty' => (int) $item->qty,
                'hpp' => (float) ($item->hpp ?? 0),
                'subtotal_hpp' => (float) ($item->subtotal_hpp ?? ((int) $item->qty * (float) ($item->hpp ?? 0))),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateKonfirmasiPayload(Request $request): array
    {
        return $request->validate([
            'tanggal' => ['required', 'date'],
            'period_id' => ['nullable', 'integer', 'exists:periods,id'],
            'periode' => ['nullable', 'string', 'max:255'],
            'seller_id' => ['required', 'integer', 'exists:sellers,id'],
            'nama_seller' => ['nullable', 'string', 'max:255'],
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'toko_seller' => ['nullable', 'string', 'max:255'],
            'stock_out_id' => ['nullable', 'integer', 'exists:stock_outs,id'],
            'barang_awal' => ['required', 'string', 'max:255'],
            'size_awal' => ['nullable', 'string', 'max:50'],
            'barang_awal_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'hpp_awal' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_konfirmasi' => ['required', 'string', 'max:255'],
            'items.*.size' => ['nullable', 'string', 'max:50'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.hpp' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{periode: string, nama_seller: string, toko_seller: string}
     */
    private function resolveHeaderNames(array $validated): array
    {
        $periode = trim((string) ($validated['periode'] ?? ''));
        if ($periode === '' && ! empty($validated['period_id'])) {
            $periode = (string) (Period::whereKey($validated['period_id'])->value('name') ?? '-');
        }

        $namaSeller = trim((string) ($validated['nama_seller'] ?? ''));
        if ($namaSeller === '' && ! empty($validated['seller_id'])) {
            $namaSeller = (string) (Seller::whereKey($validated['seller_id'])->value('seller_name') ?? '-');
        }

        $tokoSeller = trim((string) ($validated['toko_seller'] ?? ''));
        if ($tokoSeller === '' && ! empty($validated['store_id'])) {
            $tokoSeller = (string) (Store::whereKey($validated['store_id'])->value('store_name') ?? '-');
        }

        return [
            'periode' => $periode !== '' ? $periode : '-',
            'nama_seller' => $namaSeller !== '' ? $namaSeller : '-',
            'toko_seller' => $tokoSeller !== '' ? $tokoSeller : '-',
        ];
    }

    private function hasKonfirmasiTables(): bool
    {
        try {
            return Schema::hasTable('konfirmasi_barang') && Schema::hasTable('konfirmasi_barang_items');
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasSizeAwalColumn(): bool
    {
        try {
            return Schema::hasTable('konfirmasi_barang') && Schema::hasColumn('konfirmasi_barang', 'size_awal');
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasHppSyncColumns(): bool
    {
        try {
            return Schema::hasTable('konfirmasi_barang')
                && Schema::hasColumn('konfirmasi_barang', 'selisih_profit')
                && Schema::hasColumn('konfirmasi_barang', 'status')
                && Schema::hasColumn('konfirmasi_barang_items', 'product_variant_id')
                && Schema::hasColumn('stock_out_items', 'konfirmasi_barang_id');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, bool>
     */
    private function getTableColumns(string $table): array
    {
        try {
            return array_fill_keys(Schema::getColumnListing($table), true);
        } catch (\Throwable) {
            return [];
        }
    }
}
