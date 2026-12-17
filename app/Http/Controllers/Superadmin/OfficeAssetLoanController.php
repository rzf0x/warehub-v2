<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\OfficeAsset;
use App\Models\OfficeAssetLoan;
use App\Models\Seller;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OfficeAssetLoanController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $statusFilter = trim((string) $request->input('status', ''));
        $sellerId = $request->input('seller_id');
        $assetId = $request->input('office_asset_id');

        $emptyPaginator = [
            'data' => [],
            'links' => [],
            'total' => 0,
            'from' => null,
            'to' => null,
            'current_page' => 1,
            'last_page' => 1,
        ];

        if (! OfficeAssetLoan::hasTableExists() || ! OfficeAsset::hasTableExists()) {
            return Inertia::render('Superadmin/OfficeInventory/LoansIndex', [
                'loans' => $emptyPaginator,
                'sellerHoldings' => [],
                'assets' => [],
                'sellers' => [],
                'metrics' => [
                    'active_borrowed_units' => 0,
                    'active_borrower_sellers' => 0,
                    'overdue_loans' => 0,
                    'returned_loans' => 0,
                    'problem_loans' => 0,
                    'active_asset_value' => 0.0,
                ],
                'filters' => [
                    'search' => $search,
                    'status' => $statusFilter,
                    'seller_id' => $sellerId,
                    'office_asset_id' => $assetId,
                ],
            ]);
        }

        $todayStr = now()->toDateString();

        $applyJoinedSearch = function ($query) use ($search) {
            if ($search === '') {
                return;
            }
            $query->where(function ($q) use ($search) {
                $q->where('l.loan_code', 'like', "%{$search}%")
                    ->orWhere('l.borrower_pic', 'like', "%{$search}%")
                    ->orWhere('l.borrower_phone', 'like', "%{$search}%")
                    ->orWhere('l.purpose', 'like', "%{$search}%")
                    ->orWhere('l.note', 'like', "%{$search}%")
                    ->orWhere('sl.seller_name', 'like', "%{$search}%")
                    ->orWhere('oa.name', 'like', "%{$search}%")
                    ->orWhere('oa.asset_code', 'like', "%{$search}%")
                    ->orWhere('oa.serial_number', 'like', "%{$search}%")
                    ->orWhere('oa.brand_model', 'like', "%{$search}%");
            });
        };

        $joinedSelectColumns = [
            'l.id',
            'l.uuid',
            'l.loan_code',
            'l.office_asset_id',
            'l.seller_id',
            'l.borrower_pic',
            'l.borrower_phone',
            'l.qty',
            'l.returned_qty',
            'l.borrow_date',
            'l.due_date',
            'l.return_date',
            'l.status',
            'l.condition_out',
            'l.condition_in',
            'l.purpose',
            'l.note',
            'l.return_note',
            'l.handover_photo_path',
            'l.return_photo_path',
            'oa.asset_code',
            'oa.name as asset_name',
            'oa.category as asset_category',
            'oa.brand_model',
            'oa.serial_number',
            'oa.purchase_price as unit_price',
            'sl.seller_name',
            'sl.phone as seller_phone',
            'hu.name as handed_by_name',
            'ru.name as received_by_name',
        ];

        return Inertia::render('Superadmin/OfficeInventory/LoansIndex', [
            // 1. Single O(1) SQL aggregate query
            'metrics' => function () use ($todayStr) {
                $agg = DB::table('office_asset_loans as l')
                    ->leftJoin('office_assets as a', 'a.id', '=', 'l.office_asset_id')
                    ->selectRaw("
                        COALESCE(SUM(CASE
                            WHEN l.status IN ('borrowed', 'partial_returned') AND l.qty > l.returned_qty
                            THEN (l.qty - l.returned_qty) ELSE 0 END), 0) as active_borrowed_units,
                        COUNT(DISTINCT CASE
                            WHEN l.status IN ('borrowed', 'partial_returned') AND l.qty > l.returned_qty
                            THEN l.seller_id ELSE NULL END) as active_borrower_sellers,
                        COALESCE(SUM(CASE
                            WHEN l.status IN ('borrowed', 'partial_returned') AND l.qty > l.returned_qty
                                 AND l.due_date IS NOT NULL AND l.due_date < ?
                            THEN 1 ELSE 0 END), 0) as overdue_loans,
                        COALESCE(SUM(CASE WHEN l.status = 'returned' THEN 1 ELSE 0 END), 0) as returned_loans,
                        COALESCE(SUM(CASE WHEN l.status = 'problem' THEN 1 ELSE 0 END), 0) as problem_loans,
                        COALESCE(SUM(CASE
                            WHEN l.status IN ('borrowed', 'partial_returned') AND l.qty > l.returned_qty
                            THEN (l.qty - l.returned_qty) * COALESCE(a.purchase_price, 0) ELSE 0 END), 0) as active_asset_value
                    ", [$todayStr])
                    ->first();

                return [
                    'active_borrowed_units' => (int) ($agg->active_borrowed_units ?? 0),
                    'active_borrower_sellers' => (int) ($agg->active_borrower_sellers ?? 0),
                    'overdue_loans' => (int) ($agg->overdue_loans ?? 0),
                    'returned_loans' => (int) ($agg->returned_loans ?? 0),
                    'problem_loans' => (int) ($agg->problem_loans ?? 0),
                    'active_asset_value' => round((float) ($agg->active_asset_value ?? 0), 2),
                ];
            },

            // 2. Single flat LEFT JOIN query for Tab 1 ("Siapa Pegang Apa") — zero extra eager-load queries!
            'sellerHoldings' => function () use ($sellerId, $assetId, $statusFilter, $todayStr, $applyJoinedSearch, $joinedSelectColumns) {
                $activeQuery = DB::table('office_asset_loans as l')
                    ->leftJoin('office_assets as oa', 'oa.id', '=', 'l.office_asset_id')
                    ->leftJoin('sellers as sl', 'sl.id', '=', 'l.seller_id')
                    ->leftJoin('users as hu', 'hu.id', '=', 'l.handed_by')
                    ->leftJoin('users as ru', 'ru.id', '=', 'l.received_by')
                    ->select($joinedSelectColumns)
                    ->whereIn('l.status', ['borrowed', 'partial_returned'])
                    ->whereColumn('l.qty', '>', 'l.returned_qty')
                    ->when($sellerId, fn ($q) => $q->where('l.seller_id', $sellerId))
                    ->when($assetId, fn ($q) => $q->where('l.office_asset_id', $assetId))
                    ->when($statusFilter === 'overdue', function ($q) use ($todayStr) {
                        $q->whereNotNull('l.due_date')->whereDate('l.due_date', '<', $todayStr);
                    });

                $applyJoinedSearch($activeQuery);

                $activeRows = $activeQuery
                    ->orderByRaw('CASE WHEN l.due_date IS NOT NULL AND l.due_date < ? THEN 0 ELSE 1 END', [$todayStr])
                    ->orderBy('l.borrow_date')
                    ->get();

                $holdingsMap = [];
                foreach ($activeRows as $row) {
                    $formatted = $this->formatJoinedLoanRow($row, $todayStr);
                    $sKey = (int) $row->seller_id;

                    if (! isset($holdingsMap[$sKey])) {
                        $holdingsMap[$sKey] = [
                            'seller_id' => $sKey,
                            'seller_name' => $formatted['seller_name'],
                            'seller_phone' => $formatted['seller_phone'],
                            'active_loan_count' => 0,
                            'total_held_units' => 0,
                            'overdue_count' => 0,
                            'total_held_value' => 0.0,
                            'items' => [],
                        ];
                    }

                    $remQty = $formatted['remaining_qty'];
                    $holdingsMap[$sKey]['active_loan_count']++;
                    $holdingsMap[$sKey]['total_held_units'] += $remQty;
                    if ($formatted['is_overdue']) {
                        $holdingsMap[$sKey]['overdue_count']++;
                    }
                    $holdingsMap[$sKey]['total_held_value'] = round(
                        $holdingsMap[$sKey]['total_held_value'] + ($remQty * $formatted['unit_price']),
                        2
                    );
                    $holdingsMap[$sKey]['items'][] = $formatted;
                }

                $sellerHoldings = array_values($holdingsMap);
                usort($sellerHoldings, function (array $a, array $b) {
                    if ($b['overdue_count'] !== $a['overdue_count']) {
                        return $b['overdue_count'] <=> $a['overdue_count'];
                    }

                    return $b['total_held_units'] <=> $a['total_held_units'];
                });

                return $sellerHoldings;
            },

            // 3. Single flat LEFT JOIN paginated query for Tab 2 ("Semua Riwayat Transaksi") — zero duplicate user/asset/seller queries!
            'loans' => function () use ($sellerId, $assetId, $statusFilter, $todayStr, $applyJoinedSearch, $joinedSelectColumns) {
                $historyQuery = DB::table('office_asset_loans as l')
                    ->leftJoin('office_assets as oa', 'oa.id', '=', 'l.office_asset_id')
                    ->leftJoin('sellers as sl', 'sl.id', '=', 'l.seller_id')
                    ->leftJoin('users as hu', 'hu.id', '=', 'l.handed_by')
                    ->leftJoin('users as ru', 'ru.id', '=', 'l.received_by')
                    ->select($joinedSelectColumns)
                    ->when($sellerId, fn ($q) => $q->where('l.seller_id', $sellerId))
                    ->when($assetId, fn ($q) => $q->where('l.office_asset_id', $assetId))
                    ->when($statusFilter !== '', function ($q) use ($statusFilter, $todayStr) {
                        if ($statusFilter === 'active') {
                            $q->whereIn('l.status', ['borrowed', 'partial_returned']);
                        } elseif ($statusFilter === 'overdue') {
                            $q->whereIn('l.status', ['borrowed', 'partial_returned'])
                                ->whereNotNull('l.due_date')
                                ->whereDate('l.due_date', '<', $todayStr);
                        } elseif ($statusFilter === 'returned') {
                            $q->where('l.status', 'returned');
                        } elseif ($statusFilter === 'problem') {
                            $q->where('l.status', 'problem');
                        }
                    });

                $applyJoinedSearch($historyQuery);

                return $historyQuery
                    ->orderByRaw("CASE WHEN l.status IN ('borrowed', 'partial_returned') THEN 0 ELSE 1 END")
                    ->orderByDesc('l.borrow_date')
                    ->orderByDesc('l.id')
                    ->paginate(20)
                    ->withQueryString()
                    ->through(fn ($row) => $this->formatJoinedLoanRow($row, $todayStr));
            },

            // Lazy master options — skipped automatically during Inertia partial reloads (`only`)
            'assets' => fn () => DB::table('office_assets')
                ->where('is_active', true)
                ->select([
                    'id',
                    'uuid',
                    'asset_code',
                    'name',
                    'category',
                    'brand_model',
                    'serial_number',
                    'available_qty',
                    'total_qty',
                    'condition',
                ])
                ->orderBy('name')
                ->get(),

            'sellers' => fn () => Seller::active()
                ->select('id', 'seller_name', 'phone')
                ->orderBy('seller_name')
                ->get(),

            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'seller_id' => $sellerId,
                'office_asset_id' => $assetId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'office_asset_id' => ['required', 'integer', 'exists:office_assets,id'],
            'seller_id' => ['required', 'integer', 'exists:sellers,id'],
            'borrower_pic' => ['nullable', 'string', 'max:150'],
            'borrower_phone' => ['nullable', 'string', 'max:50'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'borrow_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:borrow_date'],
            'condition_out' => ['required', 'string', Rule::in(['baik', 'rusak_ringan'])],
            'purpose' => ['nullable', 'string', 'max:255'],
            'handover_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $handoverPhotoPath = null;
        if ($request->hasFile('handover_photo')) {
            $handoverPhotoPath = $request->file('handover_photo')->store('office-inventory/loans', 'public');
        }

        DB::transaction(function () use ($validated, $handoverPhotoPath) {
            $asset = OfficeAsset::where('id', (int) $validated['office_asset_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $qty = (int) $validated['qty'];
            if ((int) $asset->available_qty < $qty) {
                throw ValidationException::withMessages([
                    'qty' => "Stok barang tersedia di kantor ({$asset->available_qty} unit) tidak mencukupi untuk dipinjam sejumlah {$qty} unit.",
                ]);
            }

            $asset->update([
                'available_qty' => (int) $asset->available_qty - $qty,
                'borrowed_qty' => (int) $asset->borrowed_qty + $qty,
            ]);

            OfficeAssetLoan::create([
                'loan_code' => OfficeAssetLoan::generateNextLoanCode($validated['borrow_date']),
                'office_asset_id' => $asset->id,
                'seller_id' => (int) $validated['seller_id'],
                'borrower_pic' => $validated['borrower_pic'] ?? null,
                'borrower_phone' => $validated['borrower_phone'] ?? null,
                'qty' => $qty,
                'returned_qty' => 0,
                'borrow_date' => $validated['borrow_date'],
                'due_date' => $validated['due_date'] ?? null,
                'status' => 'borrowed',
                'condition_out' => $validated['condition_out'],
                'purpose' => $validated['purpose'] ?? null,
                'handover_photo_path' => $handoverPhotoPath,
                'note' => $validated['note'] ?? null,
                'handed_by' => auth()->id(),
            ]);
        });

        return redirect()->back()->with('success', 'Peminjaman barang inventaris kantor oleh Seller berhasil dicatat.');
    }

    public function returnLoan(Request $request, OfficeAssetLoan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'return_qty' => ['required', 'integer', 'min:1'],
            'return_date' => ['required', 'date'],
            'condition_in' => ['required', 'string', Rule::in(['baik', 'rusak_ringan', 'rusak_berat', 'hilang'])],
            'return_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'return_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $newReturnPhotoPath = null;
        if ($request->hasFile('return_photo')) {
            $newReturnPhotoPath = $request->file('return_photo')->store('office-inventory/returns', 'public');
        }

        DB::transaction(function () use ($validated, $newReturnPhotoPath, $loan) {
            $lockedLoan = OfficeAssetLoan::where('id', $loan->id)->lockForUpdate()->firstOrFail();
            $asset = OfficeAsset::where('id', $lockedLoan->office_asset_id)->lockForUpdate()->firstOrFail();

            $remaining = $lockedLoan->remainingQty();
            $returnQty = (int) $validated['return_qty'];

            if ($remaining <= 0 || ! $lockedLoan->isActiveLoan()) {
                throw ValidationException::withMessages([
                    'return_qty' => 'Transaksi peminjaman ini sudah selesai dikembalikan sebelumnya.',
                ]);
            }

            if ($returnQty > $remaining) {
                throw ValidationException::withMessages([
                    'return_qty' => "Jumlah pengembalian ({$returnQty}) melebihi sisa barang yang masih dipinjam ({$remaining} unit).",
                ]);
            }

            $conditionIn = $validated['condition_in'];
            $isProblemCondition = in_array($conditionIn, ['rusak_berat', 'hilang'], true);

            $newBorrowedQty = max(0, (int) $asset->borrowed_qty - $returnQty);
            $newAvailableQty = (int) $asset->available_qty;
            $newDamagedLostQty = (int) $asset->damaged_lost_qty;

            if ($isProblemCondition) {
                $newDamagedLostQty += $returnQty;
            } else {
                $newAvailableQty += $returnQty;
            }

            $assetUpdate = [
                'borrowed_qty' => $newBorrowedQty,
                'available_qty' => $newAvailableQty,
                'damaged_lost_qty' => $newDamagedLostQty,
            ];
            if ($conditionIn === 'rusak_ringan' && $asset->condition === 'baik') {
                $assetUpdate['condition'] = 'rusak_ringan';
            } elseif ($conditionIn === 'rusak_berat' && $newAvailableQty === 0) {
                $assetUpdate['condition'] = 'rusak_berat';
            }
            $asset->update($assetUpdate);

            $newReturnedTotal = (int) $lockedLoan->returned_qty + $returnQty;
            $isFullySettled = $newReturnedTotal >= (int) $lockedLoan->qty;

            $hadPriorProblem = in_array($lockedLoan->condition_in, ['rusak_berat', 'hilang'], true);
            $nextStatus = ! $isFullySettled
                ? 'partial_returned'
                : (($isProblemCondition || $hadPriorProblem) ? 'problem' : 'returned');

            $combinedReturnNote = $lockedLoan->return_note;
            $incomingNote = trim((string) ($validated['return_note'] ?? ''));
            if ($incomingNote !== '') {
                $stamp = '['.date('d/m/Y', strtotime($validated['return_date']))." - {$returnQty} unit ({$conditionIn})]: {$incomingNote}";
                $combinedReturnNote = $combinedReturnNote ? ($combinedReturnNote."\n".$stamp) : $stamp;
            }

            $returnPhotoPath = $lockedLoan->return_photo_path;
            if ($newReturnPhotoPath) {
                if ($returnPhotoPath && Storage::disk('public')->exists($returnPhotoPath)) {
                    Storage::disk('public')->delete($returnPhotoPath);
                }
                $returnPhotoPath = $newReturnPhotoPath;
            }

            $lockedLoan->update([
                'returned_qty' => $newReturnedTotal,
                'return_date' => $validated['return_date'],
                'status' => $nextStatus,
                'condition_in' => $conditionIn,
                'return_photo_path' => $returnPhotoPath,
                'return_note' => $combinedReturnNote,
                'received_by' => auth()->id(),
            ]);
        });

        return redirect()->back()->with('success', 'Pengembalian barang inventaris kantor berhasil diproses.');
    }

    public function destroy(OfficeAssetLoan $loan): RedirectResponse
    {
        DB::transaction(function () use ($loan) {
            $lockedLoan = OfficeAssetLoan::where('id', $loan->id)->lockForUpdate()->firstOrFail();
            $asset = OfficeAsset::where('id', $lockedLoan->office_asset_id)->lockForUpdate()->first();

            if ($asset && $lockedLoan->isActiveLoan()) {
                $rem = $lockedLoan->remainingQty();
                $asset->update([
                    'borrowed_qty' => max(0, (int) $asset->borrowed_qty - $rem),
                    'available_qty' => (int) $asset->available_qty + $rem,
                ]);
            }

            if ($lockedLoan->handover_photo_path && Storage::disk('public')->exists($lockedLoan->handover_photo_path)) {
                Storage::disk('public')->delete($lockedLoan->handover_photo_path);
            }
            if ($lockedLoan->return_photo_path && Storage::disk('public')->exists($lockedLoan->return_photo_path)) {
                Storage::disk('public')->delete($lockedLoan->return_photo_path);
            }

            $lockedLoan->delete();
        });

        return redirect()->back()->with('success', 'Data peminjaman inventaris dihapus & sisa stok aktif telah dikembalikan ke kantor.');
    }

    public function streamBeritaAcaraPdf(OfficeAssetLoan $loan)
    {
        $loan->load([
            'asset',
            'seller',
            'handedByUser:id,name',
            'receivedByUser:id,name',
        ]);

        $pdf = Pdf::loadView('pdf.office_asset_loan_ba', [
            'loan' => $loan,
        ]);

        return $pdf->stream('Berita_Acara_Pinjam_Inventaris_'.$loan->loan_code.'.pdf');
    }

    /**
     * Format a flat joined DB row without extra Eloquent hydration or relation queries.
     *
     * @return array<string, mixed>
     */
    private function formatJoinedLoanRow(object $row, string $todayStr): array
    {
        $qty = (int) ($row->qty ?? 0);
        $returnedQty = (int) ($row->returned_qty ?? 0);
        $remQty = max(0, $qty - $returnedQty);
        $status = (string) ($row->status ?? 'borrowed');
        $isActive = in_array($status, ['borrowed', 'partial_returned'], true) && $remQty > 0;

        $borrowDateStr = $row->borrow_date ? substr((string) $row->borrow_date, 0, 10) : null;
        $dueDateStr = $row->due_date ? substr((string) $row->due_date, 0, 10) : null;
        $returnDateStr = $row->return_date ? substr((string) $row->return_date, 0, 10) : null;

        $isOverdue = $isActive && $dueDateStr !== null && $dueDateStr < $todayStr;

        $today = Carbon::parse($todayStr);
        $daysBorrowed = 0;
        if ($borrowDateStr) {
            $endRef = $returnDateStr ? Carbon::parse($returnDateStr) : $today;
            $daysBorrowed = max(0, (int) Carbon::parse($borrowDateStr)->diffInDays($endRef));
        }

        $daysUntilDue = ($isActive && $dueDateStr)
            ? (int) $today->diffInDays(Carbon::parse($dueDateStr), false)
            : null;

        return [
            'id' => (int) $row->id,
            'uuid' => (string) $row->uuid,
            'loan_code' => (string) $row->loan_code,
            'office_asset_id' => (int) $row->office_asset_id,
            'asset_code' => (string) ($row->asset_code ?? '-'),
            'asset_name' => (string) ($row->asset_name ?? '-'),
            'asset_category' => (string) ($row->asset_category ?? '-'),
            'brand_model' => $row->brand_model,
            'serial_number' => $row->serial_number,
            'unit_price' => (float) ($row->unit_price ?? 0),
            'seller_id' => (int) $row->seller_id,
            'seller_name' => (string) ($row->seller_name ?? 'Mitra'),
            'seller_phone' => $row->seller_phone,
            'borrower_pic' => $row->borrower_pic,
            'borrower_phone' => $row->borrower_phone,
            'qty' => $qty,
            'returned_qty' => $returnedQty,
            'remaining_qty' => $remQty,
            'borrow_date' => $borrowDateStr,
            'due_date' => $dueDateStr,
            'return_date' => $returnDateStr,
            'days_borrowed' => $daysBorrowed,
            'days_until_due' => $daysUntilDue,
            'status' => $status,
            'is_active' => $isActive,
            'is_overdue' => $isOverdue,
            'condition_out' => (string) ($row->condition_out ?? 'baik'),
            'condition_in' => $row->condition_in,
            'purpose' => $row->purpose,
            'note' => $row->note,
            'return_note' => $row->return_note,
            'handover_photo_url' => $row->handover_photo_path ? '/storage/'.$row->handover_photo_path : null,
            'return_photo_url' => $row->return_photo_path ? '/storage/'.$row->return_photo_path : null,
            'handed_by_name' => (string) ($row->handed_by_name ?? '-'),
            'received_by_name' => $row->received_by_name,
            'pdf_url' => route('superadmin.office-inventory.loans.pdf', (string) $row->uuid),
        ];
    }
}
