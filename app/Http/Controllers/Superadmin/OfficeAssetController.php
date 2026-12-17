<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\OfficeAsset;
use App\Models\OfficeAssetLoan;
use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OfficeAssetController extends Controller
{
    public const DEFAULT_CATEGORIES = [
        'HP / Gadget',
        'Perlengkapan Live',
        'Printer & Packing',
        'Komputer / Laptop',
        'Kamera & Audio',
        'Furniture / Display',
        'Lainnya',
    ];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $category = trim((string) $request->input('category', ''));
        $condition = trim((string) $request->input('condition', ''));
        $availability = trim((string) $request->input('availability', ''));

        $emptyPaginator = [
            'data' => [],
            'links' => [],
            'total' => 0,
            'from' => null,
            'to' => null,
            'current_page' => 1,
            'last_page' => 1,
        ];

        if (! OfficeAsset::hasTableExists()) {
            return Inertia::render('Superadmin/OfficeInventory/AssetsIndex', [
                'assets' => $emptyPaginator,
                'categories' => self::DEFAULT_CATEGORIES,
                'sellers' => [],
                'nextCodeSuggestion' => 'INV-0001',
                'metrics' => [
                    'total_types' => 0,
                    'total_units' => 0,
                    'available_units' => 0,
                    'borrowed_units' => 0,
                    'damaged_lost_units' => 0,
                    'total_asset_value' => 0.0,
                ],
                'filters' => [
                    'search' => $search,
                    'category' => $category,
                    'condition' => $condition,
                    'availability' => $availability,
                ],
            ]);
        }

        $cachedSummaryAgg = null;
        $getSummaryAgg = function () use (&$cachedSummaryAgg) {
            if ($cachedSummaryAgg === null) {
                $cachedSummaryAgg = DB::table('office_assets')
                    ->selectRaw('
                        COUNT(*) as total_types,
                        COALESCE(MAX(id), 0) as max_id,
                        COALESCE(SUM(total_qty), 0) as total_units,
                        COALESCE(SUM(available_qty), 0) as available_units,
                        COALESCE(SUM(borrowed_qty), 0) as borrowed_units,
                        COALESCE(SUM(damaged_lost_qty), 0) as damaged_lost_units,
                        COALESCE(SUM(total_qty * purchase_price), 0) as total_asset_value
                    ')
                    ->first();
            }

            return $cachedSummaryAgg;
        };

        return Inertia::render('Superadmin/OfficeInventory/AssetsIndex', [
            // Single O(1) SQL aggregate query — shared with nextCodeSuggestion (zero extra MAX(id) query)
            'metrics' => function () use ($getSummaryAgg) {
                $agg = $getSummaryAgg();

                return [
                    'total_types' => (int) ($agg->total_types ?? 0),
                    'total_units' => (int) ($agg->total_units ?? 0),
                    'available_units' => (int) ($agg->available_units ?? 0),
                    'borrowed_units' => (int) ($agg->borrowed_units ?? 0),
                    'damaged_lost_units' => (int) ($agg->damaged_lost_units ?? 0),
                    'total_asset_value' => round((float) ($agg->total_asset_value ?? 0), 2),
                ];
            },

            // Lazy-evaluated on full visit; skipped automatically during Inertia `only` partial reloads
            'categories' => function () {
                $dbCats = DB::table('office_assets')
                    ->whereNotNull('category')
                    ->where('category', '!=', '')
                    ->distinct()
                    ->pluck('category')
                    ->all();

                return array_values(array_unique(array_merge(self::DEFAULT_CATEGORIES, $dbCats)));
            },

            'sellers' => fn () => Seller::active()
                ->select('id', 'seller_name', 'phone')
                ->orderBy('seller_name')
                ->get(),

            'nextCodeSuggestion' => function () use ($getSummaryAgg) {
                $nextId = ((int) ($getSummaryAgg()->max_id ?? 0)) + 1;

                return 'INV-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            },

            'assets' => function () use ($search, $category, $condition, $availability) {
                $hasLoanTable = OfficeAssetLoan::hasTableExists();
                $todayStr = now()->toDateString();

                // Pre-resolve asset IDs borrowed by matching seller name when searching
                $borrowedByMatchingSellerAssetIds = [];
                if ($search !== '' && $hasLoanTable) {
                    $borrowedByMatchingSellerAssetIds = DB::table('office_asset_loans as l')
                        ->join('sellers as s', 's.id', '=', 'l.seller_id')
                        ->whereIn('l.status', ['borrowed', 'partial_returned'])
                        ->where(function ($sq) use ($search) {
                            $sq->where('s.seller_name', 'like', "%{$search}%")
                                ->orWhere('l.borrower_pic', 'like', "%{$search}%");
                        })
                        ->distinct()
                        ->pluck('l.office_asset_id')
                        ->all();
                }

                $paginator = OfficeAsset::query()
                    ->select([
                        'id',
                        'uuid',
                        'asset_code',
                        'name',
                        'category',
                        'brand_model',
                        'serial_number',
                        'total_qty',
                        'available_qty',
                        'borrowed_qty',
                        'damaged_lost_qty',
                        'purchase_price',
                        'condition',
                        'location',
                        'photo_path',
                        'note',
                        'is_active',
                    ])
                    ->when($search !== '', function ($query) use ($search, $borrowedByMatchingSellerAssetIds) {
                        $query->where(function ($q) use ($search, $borrowedByMatchingSellerAssetIds) {
                            $q->where('asset_code', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%")
                                ->orWhere('brand_model', 'like', "%{$search}%")
                                ->orWhere('serial_number', 'like', "%{$search}%")
                                ->orWhere('location', 'like', "%{$search}%");

                            if (! empty($borrowedByMatchingSellerAssetIds)) {
                                $q->orWhereIn('id', $borrowedByMatchingSellerAssetIds);
                            }
                        });
                    })
                    ->when($category !== '', fn ($q) => $q->where('category', $category))
                    ->when($condition !== '', fn ($q) => $q->where('condition', $condition))
                    ->when($availability !== '', function ($q) use ($availability) {
                        if ($availability === 'available') {
                            $q->where('available_qty', '>', 0);
                        } elseif ($availability === 'borrowed') {
                            $q->where('borrowed_qty', '>', 0);
                        } elseif ($availability === 'empty') {
                            $q->where('available_qty', '=', 0);
                        } elseif ($availability === 'damaged') {
                            $q->where('damaged_lost_qty', '>', 0);
                        }
                    })
                    ->orderByRaw('CASE WHEN borrowed_qty > 0 THEN 0 ELSE 1 END')
                    ->orderByDesc('id')
                    ->paginate(20)
                    ->withQueryString();

                // Single joined query for active borrowers ONLY when page contains borrowed assets (0 extra Seller query!)
                $borrowedAssetIds = collect($paginator->items())
                    ->filter(fn (OfficeAsset $a) => (int) $a->borrowed_qty > 0)
                    ->pluck('id')
                    ->all();

                $borrowersByAssetId = [];
                if ($hasLoanTable && ! empty($borrowedAssetIds)) {
                    $borrowerRows = DB::table('office_asset_loans as l')
                        ->leftJoin('sellers as s', 's.id', '=', 'l.seller_id')
                        ->whereIn('l.office_asset_id', $borrowedAssetIds)
                        ->whereIn('l.status', ['borrowed', 'partial_returned'])
                        ->whereColumn('l.qty', '>', 'l.returned_qty')
                        ->orderByDesc('l.borrow_date')
                        ->select([
                            'l.uuid as loan_uuid',
                            'l.loan_code',
                            'l.office_asset_id',
                            'l.seller_id',
                            'l.borrower_pic',
                            'l.qty',
                            'l.returned_qty',
                            'l.borrow_date',
                            'l.due_date',
                            's.seller_name',
                        ])
                        ->get();

                    foreach ($borrowerRows as $br) {
                        $remQty = max(0, (int) $br->qty - (int) $br->returned_qty);
                        $dueStr = $br->due_date ? substr((string) $br->due_date, 0, 10) : null;
                        $borrowersByAssetId[(int) $br->office_asset_id][] = [
                            'loan_uuid' => (string) $br->loan_uuid,
                            'loan_code' => (string) $br->loan_code,
                            'seller_id' => (int) $br->seller_id,
                            'seller_name' => (string) ($br->seller_name ?? 'Seller'),
                            'borrower_pic' => $br->borrower_pic,
                            'remaining_qty' => $remQty,
                            'borrow_date' => $br->borrow_date ? substr((string) $br->borrow_date, 0, 10) : null,
                            'due_date' => $dueStr,
                            'is_overdue' => $dueStr !== null && $dueStr < $todayStr,
                        ];
                    }
                }

                return $paginator->through(function (OfficeAsset $asset) use ($borrowersByAssetId) {
                    return [
                        'id' => $asset->id,
                        'uuid' => $asset->uuid,
                        'asset_code' => $asset->asset_code,
                        'name' => $asset->name,
                        'category' => $asset->category,
                        'brand_model' => $asset->brand_model,
                        'serial_number' => $asset->serial_number,
                        'total_qty' => (int) $asset->total_qty,
                        'available_qty' => (int) $asset->available_qty,
                        'borrowed_qty' => (int) $asset->borrowed_qty,
                        'damaged_lost_qty' => (int) $asset->damaged_lost_qty,
                        'purchase_price' => (float) $asset->purchase_price,
                        'total_value' => round((int) $asset->total_qty * (float) $asset->purchase_price, 2),
                        'condition' => $asset->condition,
                        'location' => $asset->location,
                        'photo_url' => $asset->photo_path ? '/storage/'.$asset->photo_path : null,
                        'note' => $asset->note,
                        'is_active' => (bool) $asset->is_active,
                        'active_borrowers' => $borrowersByAssetId[$asset->id] ?? [],
                    ];
                });
            },

            'filters' => [
                'search' => $search,
                'category' => $category,
                'condition' => $condition,
                'availability' => $availability,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rawCode = strtoupper(trim((string) $request->input('asset_code', '')));
        if ($rawCode === '') {
            $request->merge(['asset_code' => OfficeAsset::generateNextCode()]);
        } else {
            $request->merge(['asset_code' => $rawCode]);
        }

        $validated = $request->validate([
            'asset_code' => ['required', 'string', 'max:50', 'unique:office_assets,asset_code'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'brand_model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:150'],
            'total_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['required', 'string', Rule::in(['baik', 'rusak_ringan', 'rusak_berat'])],
            'location' => ['nullable', 'string', 'max:150'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('office-inventory/assets', 'public');
        }

        $totalQty = (int) $validated['total_qty'];
        $isHeavyDamaged = $validated['condition'] === 'rusak_berat';

        OfficeAsset::create([
            'asset_code' => $validated['asset_code'],
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'brand_model' => $validated['brand_model'] ?? null,
            'serial_number' => $validated['serial_number'] ?? null,
            'total_qty' => $totalQty,
            'available_qty' => $isHeavyDamaged ? 0 : $totalQty,
            'borrowed_qty' => 0,
            'damaged_lost_qty' => $isHeavyDamaged ? $totalQty : 0,
            'purchase_price' => round((float) ($validated['purchase_price'] ?? 0), 2),
            'condition' => $validated['condition'],
            'location' => $validated['location'] ?? null,
            'photo_path' => $photoPath,
            'note' => $validated['note'] ?? null,
            'is_active' => true,
            'created_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Barang inventaris kantor berhasil ditambahkan.');
    }

    public function update(Request $request, OfficeAsset $asset): RedirectResponse
    {
        $rawCode = strtoupper(trim((string) $request->input('asset_code', $asset->asset_code)));
        $request->merge(['asset_code' => $rawCode]);

        $validated = $request->validate([
            'asset_code' => ['required', 'string', 'max:50', Rule::unique('office_assets', 'asset_code')->ignore($asset->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'brand_model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:150'],
            'total_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'damaged_lost_qty' => ['nullable', 'integer', 'min:0'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['required', 'string', Rule::in(['baik', 'rusak_ringan', 'rusak_berat'])],
            'location' => ['nullable', 'string', 'max:150'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $validated, $asset) {
            $locked = OfficeAsset::where('id', $asset->id)->lockForUpdate()->firstOrFail();

            $newTotal = (int) $validated['total_qty'];
            $borrowed = (int) $locked->borrowed_qty;
            $damaged = array_key_exists('damaged_lost_qty', $validated) && $validated['damaged_lost_qty'] !== null
                ? (int) $validated['damaged_lost_qty']
                : (int) $locked->damaged_lost_qty;

            if ($newTotal < ($borrowed + $damaged)) {
                throw ValidationException::withMessages([
                    'total_qty' => "Total unit ({$newTotal}) tidak boleh lebih kecil dari jumlah unit yang sedang dipinjam ({$borrowed}) + rusak/hilang ({$damaged}).",
                ]);
            }

            $newAvailable = $newTotal - $borrowed - $damaged;

            $photoPath = $locked->photo_path;
            if ($request->hasFile('photo')) {
                if ($photoPath && Storage::disk('public')->exists($photoPath)) {
                    Storage::disk('public')->delete($photoPath);
                }
                $photoPath = $request->file('photo')->store('office-inventory/assets', 'public');
            }

            $locked->update([
                'asset_code' => $validated['asset_code'],
                'name' => trim($validated['name']),
                'category' => trim($validated['category']),
                'brand_model' => $validated['brand_model'] ?? null,
                'serial_number' => $validated['serial_number'] ?? null,
                'total_qty' => $newTotal,
                'available_qty' => $newAvailable,
                'damaged_lost_qty' => $damaged,
                'purchase_price' => round((float) ($validated['purchase_price'] ?? 0), 2),
                'condition' => $validated['condition'],
                'location' => $validated['location'] ?? null,
                'photo_path' => $photoPath,
                'note' => $validated['note'] ?? null,
            ]);
        });

        return redirect()->back()->with('success', 'Data barang inventaris kantor berhasil diperbarui.');
    }

    public function restoreDamaged(Request $request, OfficeAsset $asset): RedirectResponse
    {
        $validated = $request->validate([
            'restore_qty' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($validated, $asset) {
            $locked = OfficeAsset::where('id', $asset->id)->lockForUpdate()->firstOrFail();
            $restoreQty = (int) $validated['restore_qty'];

            if ($restoreQty > (int) $locked->damaged_lost_qty) {
                throw ValidationException::withMessages([
                    'restore_qty' => 'Jumlah unit yang dipulihkan melebihi jumlah unit rusak/hilang.',
                ]);
            }

            $newDamaged = (int) $locked->damaged_lost_qty - $restoreQty;
            $newAvailable = (int) $locked->available_qty + $restoreQty;

            $locked->update([
                'damaged_lost_qty' => $newDamaged,
                'available_qty' => $newAvailable,
                'condition' => $newDamaged === 0 && $locked->condition === 'rusak_berat' ? 'baik' : $locked->condition,
            ]);
        });

        return redirect()->back()->with('success', 'Unit inventaris berhasil dipulihkan kembali ke stok tersedia.');
    }

    public function destroy(OfficeAsset $asset): RedirectResponse
    {
        if ((int) $asset->borrowed_qty > 0 || $asset->activeLoans()->exists()) {
            return redirect()->back()->with('error', 'Barang tidak dapat dihapus karena masih sedang dipinjam oleh Seller.');
        }

        if ($asset->photo_path && Storage::disk('public')->exists($asset->photo_path)) {
            Storage::disk('public')->delete($asset->photo_path);
        }

        $asset->delete();

        return redirect()->back()->with('success', 'Barang inventaris kantor berhasil dihapus.');
    }
}
