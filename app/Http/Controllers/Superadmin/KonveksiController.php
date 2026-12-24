<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Konveksi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class KonveksiController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $hasIsActive = Konveksi::hasIsActiveColumn();
        $phoneCol = Konveksi::getPhoneColumn();

        $konveksis = Konveksi::query()
            ->when($search !== '', function ($query) use ($search, $phoneCol) {
                $query->where(function ($q) use ($search, $phoneCol) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere($phoneCol, 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            })
            ->when($hasIsActive && $status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($hasIsActive && $status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($hasIsActive, fn ($q) => $q->orderByDesc('is_active'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $totalCount = Konveksi::count();
        $activeCount = $hasIsActive ? Konveksi::where('is_active', true)->count() : $totalCount;

        return Inertia::render('Superadmin/Warehouse/Master/KonveksiIndex', [
            'konveksis' => $konveksis,
            'summary' => [
                'total' => $totalCount,
                'active' => $activeCount,
                'inactive' => $totalCount - $activeCount,
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $payload = [
            'name' => $validated['name'],
            Konveksi::getPhoneColumn() => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
        ];

        if (Konveksi::hasIsActiveColumn()) {
            $payload['is_active'] = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true;
        }

        Konveksi::create($payload);

        return redirect()->back()->with('success', 'Vendor Konveksi berhasil ditambahkan.');
    }

    public function update(Request $request, Konveksi $konveksi): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $payload = [
            'name' => $validated['name'],
            Konveksi::getPhoneColumn() => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
        ];

        if (Konveksi::hasIsActiveColumn() && array_key_exists('is_active', $validated)) {
            $payload['is_active'] = (bool) $validated['is_active'];
        }

        $konveksi->update($payload);

        return redirect()->back()->with('success', 'Vendor Konveksi berhasil diperbarui.');
    }

    public function toggleActive(Konveksi $konveksi): RedirectResponse
    {
        if (! Konveksi::hasIsActiveColumn()) {
            return redirect()->back()->with('error', 'Kolom is_active belum tersedia. Jalankan migrasi database terlebih dahulu.');
        }

        $newState = ! (bool) $konveksi->is_active;
        $konveksi->update(['is_active' => $newState]);

        $label = $newState ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()->with('success', "Vendor Konveksi \"{$konveksi->name}\" berhasil {$label}.");
    }

    public function destroy(Konveksi $konveksi): RedirectResponse
    {
        $konveksi->delete();

        return redirect()->back()->with('success', 'Vendor Konveksi berhasil dihapus.');
    }
}
