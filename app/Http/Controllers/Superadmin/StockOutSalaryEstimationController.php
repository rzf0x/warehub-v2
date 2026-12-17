<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Seller;
use App\Models\StockOut;
use App\Models\StockOutSalaryEstimation;
use App\Models\Store;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class StockOutSalaryEstimationController extends Controller
{
    /**
     * @var array<string, array<string, bool>>
     */
    private array $tableColumnsCache = [];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $warehouseId = $request->input('warehouse_id');
        $storeId = $request->input('store_id');
        $sellerFilterId = $request->input('seller_id');
        $userId = $request->input('user_id');

        $periodCols = $this->getTableColumns('periods');
        $periodSelect = ['id', 'name'];
        if (isset($periodCols['is_active'])) {
            $periodSelect[] = 'is_active';
        }
        if (isset($periodCols['is_public'])) {
            $periodSelect[] = 'is_public';
        }
        $periods = Period::select($periodSelect)->latest('id')->get();

        // Default to latest active period when period_id is not explicitly provided
        $requestedPeriodId = $request->input('period_id');
        if ($requestedPeriodId === null || $requestedPeriodId === '') {
            $activePeriod = $periods->first(function ($p) {
                return (bool) ($p->is_active ?? $p->is_public ?? false);
            }) ?? $periods->first();
            $periodId = $activePeriod ? (string) $activePeriod->id : 'all';
        } else {
            $periodId = (string) $requestedPeriodId;
        }

        $effectivePeriodId = ($periodId !== '' && $periodId !== 'all' && ctype_digit($periodId))
            ? (int) $periodId
            : null;

        $stockOutCols = $this->getTableColumns('stock_outs');
        $hasTotalAmount = isset($stockOutCols['total_amount']);
        $hasGmvAds = isset($stockOutCols['gmv_ads']);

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
        if ($hasGmvAds) {
            $selectCols[] = 'gmv_ads';
        }

        $stockOuts = StockOut::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('resi_summary', 'like', "%{$search}%")
                        ->orWhere('note', 'like', "%{$search}%")
                        ->orWhereHas('store', function ($sq) use ($search) {
                            $sq->where('store_name', 'like', "%{$search}%")
                                ->orWhereHas('seller', fn ($selQ) => $selQ->where('seller_name', 'like', "%{$search}%"));
                        });
                });
            })
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($effectivePeriodId, fn ($q) => $q->where('period_id', $effectivePeriodId))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->select($selectCols)
            ->with([
                'warehouse:id,name',
                'user:id,name',
                'store:id,store_name,marketplace,seller_id',
                'store.seller:id,seller_name',
                'period:id,name',
            ])
            ->withSum('items', 'qty')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        // Fallback HPP map when stock_outs.total_amount is missing or zero
        $missingHppIds = $stockOuts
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

        // Fallback seller resolution for StockOut rows without store->seller_id
        $missingSellerSoIds = $stockOuts
            ->filter(fn ($so) => empty($so->store?->seller_id))
            ->pluck('id')
            ->all();

        $fallbackSellerBySoId = [];
        if (! empty($missingSellerSoIds)) {
            $fallbackRows = DB::table('stock_out_items as soi')
                ->join('product_variants as pv', 'pv.id', '=', 'soi.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->join('sellers as s', 's.id', '=', 'p.seller_id')
                ->whereIn('soi.stock_out_id', $missingSellerSoIds)
                ->whereNotNull('p.seller_id')
                ->orderBy('soi.id')
                ->select(['soi.stock_out_id', 's.id as seller_id', 's.seller_name'])
                ->get();

            foreach ($fallbackRows as $fb) {
                $soId = (int) $fb->stock_out_id;
                if (! isset($fallbackSellerBySoId[$soId])) {
                    $fallbackSellerBySoId[$soId] = [
                        'seller_id' => (int) $fb->seller_id,
                        'seller_name' => (string) $fb->seller_name,
                    ];
                }
            }
        }

        $appliedKonfirmasiMap = [];
        if (
            $stockOuts->isNotEmpty()
            && Schema::hasTable('konfirmasi_barang')
            && Schema::hasColumn('konfirmasi_barang', 'applied_stock_out_id')
            && Schema::hasColumn('konfirmasi_barang', 'selisih_profit')
        ) {
            $appliedKonfirmasiMap = DB::table('konfirmasi_barang')
                ->whereIn('applied_stock_out_id', $stockOuts->pluck('id')->all())
                ->where('status', 'applied')
                ->selectRaw('applied_stock_out_id, COUNT(*) as count_applied, COALESCE(SUM(selisih_profit), 0) as total_selisih')
                ->groupBy('applied_stock_out_id')
                ->get()
                ->keyBy('applied_stock_out_id')
                ->all();
        }

        // Load saved salary & operational deduction inputs per seller_key
        $savedEstimationsMap = [];
        $hasEstimationTable = StockOutSalaryEstimation::hasTableExists();
        if ($hasEstimationTable) {
            if ($effectivePeriodId !== null) {
                $savedRows = StockOutSalaryEstimation::query()
                    ->with('updatedByUser:id,name')
                    ->where('period_id', $effectivePeriodId)
                    ->get();

                foreach ($savedRows as $saved) {
                    $savedEstimationsMap[$saved->seller_key] = [
                        'ads_expense' => (float) $saved->ads_expense,
                        'operational_atk_expense' => (float) $saved->operational_atk_expense,
                        'assistant_percent' => (float) $saved->assistant_percent,
                        'note' => (string) ($saved->note ?? ''),
                        'is_saved' => true,
                        'updated_at' => $saved->updated_at ? $saved->updated_at->format('d M Y H:i') : null,
                        'updated_by_name' => $saved->updatedByUser?->name,
                    ];
                }
            } else {
                // Aggregate view when "all" periods is selected
                $savedRows = StockOutSalaryEstimation::query()
                    ->orderByDesc('period_id')
                    ->get();

                foreach ($savedRows as $saved) {
                    $key = $saved->seller_key;
                    if (! isset($savedEstimationsMap[$key])) {
                        $savedEstimationsMap[$key] = [
                            'ads_expense' => 0.0,
                            'operational_atk_expense' => 0.0,
                            'assistant_percent' => (float) $saved->assistant_percent,
                            'note' => (string) ($saved->note ?? ''),
                            'is_saved' => true,
                            'updated_at' => null,
                            'updated_by_name' => null,
                        ];
                    }
                    $savedEstimationsMap[$key]['ads_expense'] += (float) $saved->ads_expense;
                    $savedEstimationsMap[$key]['operational_atk_expense'] += (float) $saved->operational_atk_expense;
                }
            }
        }

        $formattedRows = [];
        $mitraGroups = [];

        foreach ($stockOuts as $so) {
            $resolvedSellerId = $so->store?->seller_id ? (int) $so->store->seller_id : null;
            $resolvedSellerName = $so->store?->seller?->seller_name ?? null;

            if (! $resolvedSellerId && isset($fallbackSellerBySoId[$so->id])) {
                $resolvedSellerId = $fallbackSellerBySoId[$so->id]['seller_id'];
                $resolvedSellerName = $fallbackSellerBySoId[$so->id]['seller_name'];
            }

            if ($sellerFilterId !== null && $sellerFilterId !== '') {
                if ((string) ($resolvedSellerId ?? '') !== (string) $sellerFilterId) {
                    continue;
                }
            }

            $sellerKey = StockOutSalaryEstimation::makeSellerKey($resolvedSellerId);
            $sellerDisplayName = $resolvedSellerName ?: ($so->store?->store_name ?: 'Tanpa Mitra');

            $rowQty = (int) ($so->items_sum_qty ?? 0);
            $rowHpp = ($hasTotalAmount && (float) ($so->total_amount ?? 0) > 0)
                ? (float) $so->total_amount
                : (float) ($computedHppMap[$so->id] ?? 0);
            $rowGmvAds = $hasGmvAds ? (float) ($so->gmv_ads ?? 0) : 0.0;
            $rowBersih = (float) ($so->total_selling_price ?? 0);
            $rowBruto = (float) ($so->bruto ?? 0) > 0 ? (float) $so->bruto : $rowBersih;
            $rowEstUntung = $rowBersih - $rowHpp;

            $konfMeta = $appliedKonfirmasiMap[$so->id] ?? null;
            $appliedKonfirmasiCount = $konfMeta ? (int) $konfMeta->count_applied : 0;
            $appliedSelisihProfit = $konfMeta ? (float) $konfMeta->total_selisih : 0.0;

            $rowPayload = [
                'id' => (int) $so->id,
                'detail_key' => StockOut::encodeRouteKey((int) $so->id),
                'date' => $so->date ? $so->date->format('Y-m-d') : null,
                'note' => $so->note,
                'admin_name' => $so->user?->name ?? '-',
                'seller_id' => $resolvedSellerId,
                'seller_key' => $sellerKey,
                'seller_name' => $sellerDisplayName,
                'store_name' => $so->store?->store_name ?? '-',
                'marketplace' => $so->store?->marketplace ?? null,
                'period_name' => $so->period?->name ?? '-',
                'warehouse_name' => $so->warehouse?->name ?? '-',
                'qty' => $rowQty,
                'hpp' => $rowHpp,
                'bruto' => $rowBruto,
                'gmv_ads' => $rowGmvAds,
                'penghasilan_bersih' => $rowBersih,
                'est_untung_kotor' => $rowEstUntung,
                'applied_konfirmasi_count' => $appliedKonfirmasiCount,
                'applied_selisih_profit' => $appliedSelisihProfit,
            ];

            $formattedRows[] = $rowPayload;

            if (! isset($mitraGroups[$sellerKey])) {
                $mitraGroups[$sellerKey] = [
                    'seller_key' => $sellerKey,
                    'seller_id' => $resolvedSellerId,
                    'seller_name' => $sellerDisplayName,
                    'transaction_count' => 0,
                    'admins_map' => [],
                    'stores_map' => [],
                    'total_qty' => 0,
                    'total_hpp' => 0.0,
                    'total_bruto' => 0.0,
                    'total_gmv_ads' => 0.0,
                    'penghasilan_bersih' => 0.0,
                    'est_untung_kotor' => 0.0,
                    'applied_konfirmasi_count' => 0,
                    'applied_selisih_profit' => 0.0,
                    'rows' => [],
                ];
            }

            $mitraGroups[$sellerKey]['transaction_count']++;
            if ($rowPayload['admin_name'] !== '-') {
                $mitraGroups[$sellerKey]['admins_map'][$rowPayload['admin_name']] = true;
            }
            $storeMapKey = ($rowPayload['marketplace'] ?? 'offline').'|'.$rowPayload['store_name'];
            $mitraGroups[$sellerKey]['stores_map'][$storeMapKey] = [
                'store_name' => $rowPayload['store_name'],
                'marketplace' => $rowPayload['marketplace'],
            ];
            $mitraGroups[$sellerKey]['total_qty'] += $rowQty;
            $mitraGroups[$sellerKey]['total_hpp'] += $rowHpp;
            $mitraGroups[$sellerKey]['total_bruto'] += $rowBruto;
            $mitraGroups[$sellerKey]['total_gmv_ads'] += $rowGmvAds;
            $mitraGroups[$sellerKey]['penghasilan_bersih'] += $rowBersih;
            $mitraGroups[$sellerKey]['est_untung_kotor'] += $rowEstUntung;
            $mitraGroups[$sellerKey]['applied_konfirmasi_count'] += $appliedKonfirmasiCount;
            $mitraGroups[$sellerKey]['applied_selisih_profit'] += $appliedSelisihProfit;
            $mitraGroups[$sellerKey]['rows'][] = $rowPayload;
        }

        $mitraSummaries = [];
        $grandQty = 0;
        $grandHpp = 0.0;
        $grandBruto = 0.0;
        $grandGmvAds = 0.0;
        $grandPenghasilanBersih = 0.0;
        $grandEstUntungKotor = 0.0;
        $grandAdsExpense = 0.0;
        $grandAtkExpense = 0.0;
        $grandAssistantSalary = 0.0;
        $grandTotalDeductions = 0.0;
        $grandEstProfitBersih = 0.0;

        foreach ($mitraGroups as $sellerKey => $group) {
            $saved = $savedEstimationsMap[$sellerKey] ?? null;
            $adsExpense = (float) ($saved['ads_expense'] ?? 0.0);
            $atkExpense = (float) ($saved['operational_atk_expense'] ?? 0.0);
            $assistantPercent = (float) ($saved['assistant_percent'] ?? 0.0);
            $note = (string) ($saved['note'] ?? '');

            // Formula Gaji Asisten = % x Total Penghasilan Bersih (Omset Penarikan) 1 Mitra
            $omsetPenarikan = (float) $group['penghasilan_bersih'];
            $assistantSalary = round($omsetPenarikan * ($assistantPercent / 100), 2);
            $totalDeductions = round($adsExpense + $atkExpense + $assistantSalary, 2);
            $estProfitBersih = round((float) $group['est_untung_kotor'] - $totalDeductions, 2);

            $mitraSummaries[] = [
                'seller_key' => $sellerKey,
                'seller_id' => $group['seller_id'],
                'seller_name' => $group['seller_name'],
                'transaction_count' => $group['transaction_count'],
                'admins' => array_keys($group['admins_map']),
                'stores' => array_values($group['stores_map']),
                'total_qty' => (int) $group['total_qty'],
                'total_hpp' => round((float) $group['total_hpp'], 2),
                'total_bruto' => round((float) $group['total_bruto'], 2),
                'total_gmv_ads' => round((float) $group['total_gmv_ads'], 2),
                'penghasilan_bersih' => round($omsetPenarikan, 2),
                'est_untung_kotor' => round((float) $group['est_untung_kotor'], 2),
                'applied_konfirmasi_count' => (int) $group['applied_konfirmasi_count'],
                'applied_selisih_profit' => round((float) $group['applied_selisih_profit'], 2),
                'ads_expense' => $adsExpense,
                'operational_atk_expense' => $atkExpense,
                'assistant_percent' => $assistantPercent,
                'assistant_salary' => $assistantSalary,
                'total_deductions' => $totalDeductions,
                'est_profit_bersih' => $estProfitBersih,
                'note' => $note,
                'is_saved' => (bool) ($saved['is_saved'] ?? false),
                'updated_at' => $saved['updated_at'] ?? null,
                'updated_by_name' => $saved['updated_by_name'] ?? null,
                'rows' => $group['rows'],
            ];

            $grandQty += (int) $group['total_qty'];
            $grandHpp += (float) $group['total_hpp'];
            $grandBruto += (float) $group['total_bruto'];
            $grandGmvAds += (float) $group['total_gmv_ads'];
            $grandPenghasilanBersih += $omsetPenarikan;
            $grandEstUntungKotor += (float) $group['est_untung_kotor'];
            $grandAdsExpense += $adsExpense;
            $grandAtkExpense += $atkExpense;
            $grandAssistantSalary += $assistantSalary;
            $grandTotalDeductions += $totalDeductions;
            $grandEstProfitBersih += $estProfitBersih;
        }

        // Sort mitra summaries by highest Penghasilan Bersih (Omset Penarikan) first
        usort($mitraSummaries, function (array $a, array $b) {
            $cmp = $b['penghasilan_bersih'] <=> $a['penghasilan_bersih'];

            return $cmp !== 0 ? $cmp : strcasecmp($a['seller_name'], $b['seller_name']);
        });

        $warehouses = Warehouse::select('id', 'name')->get();
        $stores = Store::select('id', 'store_name')->orderBy('store_name')->get();
        $sellers = Seller::active()->select('id', 'seller_name')->orderBy('seller_name')->get();
        $users = DB::table('users')->select('id', 'name')->orderBy('name')->get();

        return Inertia::render('Superadmin/Warehouse/StockOut/StockOutSalaryEstimation', [
            'stockOuts' => $formattedRows,
            'mitraSummaries' => $mitraSummaries,
            'periods' => $periods,
            'warehouses' => $warehouses,
            'stores' => $stores,
            'sellers' => $sellers,
            'users' => $users,
            'canPersist' => $effectivePeriodId !== null && $hasEstimationTable,
            'metrics' => [
                'total_mitra' => count($mitraSummaries),
                'total_transactions' => count($formattedRows),
                'total_qty' => (int) $grandQty,
                'total_hpp' => round($grandHpp, 2),
                'total_bruto' => round($grandBruto, 2),
                'total_gmv_ads' => round($grandGmvAds, 2),
                'penghasilan_bersih' => round($grandPenghasilanBersih, 2),
                'est_untung_kotor' => round($grandEstUntungKotor, 2),
                'total_ads_expense' => round($grandAdsExpense, 2),
                'total_atk_expense' => round($grandAtkExpense, 2),
                'total_assistant_salary' => round($grandAssistantSalary, 2),
                'total_deductions' => round($grandTotalDeductions, 2),
                'est_profit_bersih' => round($grandEstProfitBersih, 2),
            ],
            'filters' => [
                'search' => $search,
                'warehouse_id' => $warehouseId,
                'store_id' => $storeId,
                'seller_id' => $sellerFilterId,
                'period_id' => $periodId,
                'user_id' => $userId,
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        if (! StockOutSalaryEstimation::hasTableExists()) {
            return back()->with('error', 'Tabel estimasi gaji belum dimigrasi. Jalankan php artisan migrate terlebih dahulu.');
        }

        $validated = $request->validate([
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.seller_key' => ['required', 'string', 'max:64'],
            'entries.*.seller_id' => ['nullable', 'integer', 'exists:sellers,id'],
            'entries.*.ads_expense' => ['required', 'numeric', 'min:0'],
            'entries.*.operational_atk_expense' => ['required', 'numeric', 'min:0'],
            'entries.*.assistant_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'entries.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $periodId = (int) $validated['period_id'];
        $userId = auth()->id();

        DB::transaction(function () use ($validated, $periodId, $userId) {
            foreach ($validated['entries'] as $entry) {
                $sellerId = ! empty($entry['seller_id']) ? (int) $entry['seller_id'] : null;
                $sellerKey = StockOutSalaryEstimation::makeSellerKey($sellerId);
                if ($sellerId === null && ! empty($entry['seller_key'])) {
                    $sellerKey = trim((string) $entry['seller_key']);
                }

                StockOutSalaryEstimation::updateOrCreate(
                    [
                        'period_id' => $periodId,
                        'seller_key' => $sellerKey,
                    ],
                    [
                        'seller_id' => $sellerId,
                        'ads_expense' => round((float) $entry['ads_expense'], 2),
                        'operational_atk_expense' => round((float) $entry['operational_atk_expense'], 2),
                        'assistant_percent' => round((float) $entry['assistant_percent'], 3),
                        'note' => isset($entry['note']) && trim((string) $entry['note']) !== ''
                            ? trim((string) $entry['note'])
                            : null,
                        'updated_by' => $userId,
                    ]
                );
            }
        });

        return back()->with('success', 'Estimasi gaji asisten & biaya pengurang operasional berhasil disimpan.');
    }

    /**
     * @return array<string, bool>
     */
    private function getTableColumns(string $table): array
    {
        if (! isset($this->tableColumnsCache[$table])) {
            try {
                $cols = Schema::getColumnListing($table);
                $this->tableColumnsCache[$table] = array_fill_keys($cols, true);
            } catch (\Throwable) {
                $this->tableColumnsCache[$table] = [];
            }
        }

        return $this->tableColumnsCache[$table];
    }
}
