<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SellerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $hasIsActive = Seller::hasIsActiveColumn();

        $query = Seller::query()
            ->with(['user:id,name,email', 'brand:id,name'])
            ->withCount(['stores', 'products']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('seller_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($hasIsActive) {
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $sellers = $query
            ->orderByDesc($hasIsActive ? 'is_active' : 'id')
            ->orderBy('seller_name')
            ->get()
            ->map(function (Seller $seller) use ($hasIsActive) {
                return [
                    'id' => $seller->id,
                    'uuid' => Seller::hasUuidColumn() ? $seller->uuid : null,
                    'route_key' => $seller->getRouteKey(),
                    'seller_name' => $seller->seller_name,
                    'is_active' => $hasIsActive ? (bool) $seller->is_active : true,
                    'phone' => $seller->phone,
                    'address' => $seller->address,
                    'user' => $seller->user ? [
                        'id' => $seller->user->id,
                        'name' => $seller->user->name,
                        'email' => $seller->user->email,
                    ] : null,
                    'brand' => $seller->brand ? [
                        'id' => $seller->brand->id,
                        'name' => $seller->brand->name,
                    ] : null,
                    'stores_count' => (int) $seller->stores_count,
                    'products_count' => (int) $seller->products_count,
                ];
            })
            ->values();

        $totalCount = Seller::count();
        $activeCount = $hasIsActive ? Seller::where('is_active', true)->count() : $totalCount;
        $inactiveCount = $totalCount - $activeCount;

        return Inertia::render('Superadmin/UserManagement/Sellers/Index', [
            'sellers' => $sellers,
            'summary' => [
                'total' => $totalCount,
                'active' => $activeCount,
                'inactive' => $inactiveCount,
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function update(Request $request, Seller $seller): RedirectResponse
    {
        $validated = $request->validate([
            'seller_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);

        $payload = [
            'seller_name' => $validated['seller_name'],
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
        ];

        if (Seller::hasIsActiveColumn()) {
            $payload['is_active'] = (bool) $validated['is_active'];
        }

        $seller->update($payload);

        return back()->with('success', "Data seller \"{$seller->seller_name}\" berhasil diperbarui.");
    }

    public function toggleActive(Seller $seller): RedirectResponse
    {
        if (! Seller::hasIsActiveColumn()) {
            return back()->with('error', 'Kolom is_active belum tersedia. Jalankan migrasi database terlebih dahulu.');
        }

        $newState = ! (bool) $seller->is_active;
        $seller->update(['is_active' => $newState]);

        $label = $newState ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Seller \"{$seller->seller_name}\" berhasil {$label}.");
    }
}
