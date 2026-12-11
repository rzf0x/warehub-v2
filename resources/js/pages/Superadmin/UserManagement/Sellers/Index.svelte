<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import { router } from '@inertiajs/svelte';
    import {
        Search,
        Store,
        CheckCircle2,
        XCircle,
        Power,
        Edit2,
        X,
        Loader2,
    } from '@lucide/svelte';

    interface SellerRow {
        id: number;
        uuid: string | null;
        route_key: string | number;
        seller_name: string;
        is_active: boolean;
        phone: string | null;
        address: string | null;
        user: { id: number; name: string; email: string } | null;
        brand: { id: number; name: string } | null;
        stores_count: number;
        products_count: number;
    }

    let {
        sellers = [],
        summary = { total: 0, active: 0, inactive: 0 },
        filters = { search: '', status: 'all' },
    }: {
        sellers?: SellerRow[];
        summary?: { total: number; active: number; inactive: number };
        filters?: { search?: string; status?: string };
    } = $props();

    let search = $state(filters.search ?? '');
    let statusFilter = $state(filters.status ?? 'all');
    let togglingId = $state<number | null>(null);
    let confirmDeactivateSeller = $state<SellerRow | null>(null);

    let editModalOpen = $state(false);
    let editingSeller = $state<SellerRow | null>(null);
    let editSubmitting = $state(false);
    let editForm = $state({
        seller_name: '',
        phone: '',
        address: '',
        is_active: true,
    });

    let searchTimeout: ReturnType<typeof setTimeout> | null = null;

    function applyFilter(nextStatus?: string) {
        if (nextStatus !== undefined) {
            statusFilter = nextStatus;
        }
        router.get(
            '/superadmin/user-management/sellers',
            { search: search.trim() || undefined, status: statusFilter !== 'all' ? statusFilter : undefined },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    }

    function onSearchInput() {
        if (searchTimeout) clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => applyFilter(), 300);
    }

    function performToggleActive(seller: SellerRow) {
        if (togglingId !== null) return;
        router.patch(
            `/superadmin/user-management/sellers/${seller.route_key}/toggle-active`,
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    togglingId = seller.id;
                },
                onFinish: () => {
                    togglingId = null;
                },
            }
        );
    }

    function handleToggleClick(seller: SellerRow) {
        if (togglingId !== null) return;
        if (seller.is_active) {
            confirmDeactivateSeller = seller;
            return;
        }
        performToggleActive(seller);
    }

    function confirmDeactivate() {
        if (!confirmDeactivateSeller) return;
        const target = confirmDeactivateSeller;
        confirmDeactivateSeller = null;
        performToggleActive(target);
    }

    function openEdit(seller: SellerRow) {
        editingSeller = seller;
        editForm = {
            seller_name: seller.seller_name,
            phone: seller.phone ?? '',
            address: seller.address ?? '',
            is_active: seller.is_active,
        };
        editModalOpen = true;
    }

    function submitEdit() {
        if (!editingSeller || editSubmitting) return;
        router.put(
            `/superadmin/user-management/sellers/${editingSeller.route_key}`,
            editForm,
            {
                preserveScroll: true,
                onStart: () => {
                    editSubmitting = true;
                },
                onSuccess: () => {
                    editModalOpen = false;
                },
                onFinish: () => {
                    editSubmitting = false;
                },
            }
        );
    }
</script>

<AdminLayout
    title="Data Seller"
    breadcrumbs={[
        { name: 'Manajemen User' },
        { name: 'Data Seller' },
    ]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <Store class="h-5 w-5 text-indigo-500" />
                Data Seller
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Atur status aktif / nonaktif seller. Seller yang nonaktif tidak akan muncul pada daftar publik di seluruh modul.
            </p>
        </div>

        <!-- Summary Chips -->
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-1.5 font-semibold text-slate-700 dark:text-slate-200">
                Total: {summary.total}
            </span>
            <span class="rounded-lg border border-emerald-200 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/40 px-3 py-1.5 font-semibold text-emerald-700 dark:text-emerald-300">
                Aktif: {summary.active}
            </span>
            <span class="rounded-lg border border-rose-200 dark:border-rose-900/60 bg-rose-50 dark:bg-rose-950/40 px-3 py-1.5 font-semibold text-rose-700 dark:text-rose-300">
                Nonaktif: {summary.inactive}
            </span>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4">
        <div class="relative flex-1 max-w-md">
            <Search class="absolute left-3 top-2.5 h-4 w-4 text-slate-400 pointer-events-none" />
            <input
                type="text"
                bind:value={search}
                oninput={onSearchInput}
                placeholder="Cari nama seller, telepon, atau email..."
                class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-950 pl-9 pr-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-950 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
            />
        </div>

        <div class="inline-flex rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 p-1 text-xs font-semibold">
            <button
                type="button"
                onclick={() => applyFilter('all')}
                class="rounded-md px-3 py-1.5 transition-colors {statusFilter === 'all'
                    ? 'bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Semua ({summary.total})
            </button>
            <button
                type="button"
                onclick={() => applyFilter('active')}
                class="rounded-md px-3 py-1.5 transition-colors {statusFilter === 'active'
                    ? 'bg-emerald-600 text-white shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Aktif ({summary.active})
            </button>
            <button
                type="button"
                onclick={() => applyFilter('inactive')}
                class="rounded-md px-3 py-1.5 transition-colors {statusFilter === 'inactive'
                    ? 'bg-rose-600 text-white shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Nonaktif ({summary.inactive})
            </button>
        </div>
    </div>

    <!-- Sellers Table -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-950/80 text-xs font-semibold uppercase tracking-wider text-slate-500 border-b border-slate-200/80 dark:border-slate-800">
                    <tr>
                        <th class="px-5 py-3">Seller</th>
                        <th class="px-5 py-3">Akun / Email</th>
                        <th class="px-5 py-3">Brand</th>
                        <th class="px-5 py-3 text-center">Toko / Produk</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#if sellers.length === 0}
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-slate-400">
                                Tidak ada data seller yang ditemukan.
                            </td>
                        </tr>
                    {:else}
                        {#each sellers as seller (seller.id)}
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors {!seller.is_active ? 'opacity-70 bg-slate-50/40 dark:bg-slate-950/30' : ''}">
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100">{seller.seller_name}</div>
                                    {#if seller.phone}
                                        <div class="text-xs text-slate-500">{seller.phone}</div>
                                    {/if}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600 dark:text-slate-300">
                                    {#if seller.user}
                                        <div class="font-medium">{seller.user.name}</div>
                                        <div class="text-slate-400">{seller.user.email}</div>
                                    {:else}
                                        <span class="text-slate-400">-</span>
                                    {/if}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600 dark:text-slate-300">
                                    {seller.brand?.name ?? '-'}
                                </td>
                                <td class="px-5 py-3.5 text-center text-xs text-slate-600 dark:text-slate-300">
                                    <span class="font-semibold">{seller.stores_count}</span> toko &middot;
                                    <span class="font-semibold">{seller.products_count}</span> produk
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    {#if seller.is_active}
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                            <CheckCircle2 class="h-3.5 w-3.5" />
                                            Aktif
                                        </span>
                                    {:else}
                                        <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 px-2.5 py-0.5 text-xs font-semibold text-rose-700 dark:text-rose-300">
                                            <XCircle class="h-3.5 w-3.5" />
                                            Nonaktif
                                        </span>
                                    {/if}
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            disabled={togglingId === seller.id}
                                            onclick={() => handleToggleClick(seller)}
                                            class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition-colors disabled:opacity-60 {seller.is_active
                                                ? 'border-rose-200 dark:border-rose-900 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-900/50'
                                                : 'border-emerald-200 dark:border-emerald-900 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/50'}"
                                        >
                                            {#if togglingId === seller.id}
                                                <Loader2 class="h-3.5 w-3.5 animate-spin" />
                                            {:else}
                                                <Power class="h-3.5 w-3.5" />
                                            {/if}
                                            {seller.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                        </button>

                                        <button
                                            type="button"
                                            onclick={() => openEdit(seller)}
                                            class="rounded-lg border border-slate-200 dark:border-slate-700 p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-700 dark:hover:text-slate-200 transition-colors"
                                            title="Edit Seller"
                                        >
                                            <Edit2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        {/each}
                    {/if}
                </tbody>
            </table>
        </div>
    </div>

    <!-- Confirm Deactivate Modal -->
    <ConfirmDialog
        show={!!confirmDeactivateSeller}
        title="Nonaktifkan Seller?"
        message={`Apakah Anda yakin ingin menonaktifkan seller "${confirmDeactivateSeller?.seller_name ?? ''}"? Seller yang dinonaktifkan tidak akan muncul pada daftar publik di seluruh modul, namun data historis tetap aman dan bisa diaktifkan kembali kapan saja.`}
        confirmText="Ya, Nonaktifkan"
        cancelText="Batal"
        onconfirm={confirmDeactivate}
        oncancel={() => (confirmDeactivateSeller = null)}
    />

    <!-- Edit Seller Modal -->
    {#if editModalOpen && editingSeller}
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
            role="dialog"
            aria-modal="true"
            tabindex="-1"
            onclick={(e) => {
                if (e.target === e.currentTarget) editModalOpen = false;
            }}
            onkeydown={(e) => {
                if (e.key === 'Escape') editModalOpen = false;
            }}
        >
            <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Edit Seller</h3>
                    <button
                        type="button"
                        onclick={() => (editModalOpen = false)}
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form
                    onsubmit={(e) => {
                        e.preventDefault();
                        submitEdit();
                    }}
                    class="p-5 space-y-4"
                >
                    <div>
                        <label for="edit_seller_name" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">
                            Nama Seller
                        </label>
                        <input
                            id="edit_seller_name"
                            type="text"
                            bind:value={editForm.seller_name}
                            required
                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label for="edit_seller_phone" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">
                            No. Telepon
                        </label>
                        <input
                            id="edit_seller_phone"
                            type="text"
                            bind:value={editForm.phone}
                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label for="edit_seller_address" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">
                            Alamat
                        </label>
                        <textarea
                            id="edit_seller_address"
                            rows="2"
                            bind:value={editForm.address}
                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                        ></textarea>
                    </div>

                    <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 dark:border-slate-800 p-3 cursor-pointer">
                        <input
                            type="checkbox"
                            bind:checked={editForm.is_active}
                            class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <div class="text-xs">
                            <div class="font-semibold text-slate-800 dark:text-slate-100">Seller Aktif</div>
                            <div class="text-slate-500">Jika nonaktif, seller disembunyikan dari daftar publik di seluruh modul.</div>
                        </div>
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            onclick={() => (editModalOpen = false)}
                            class="rounded-lg border border-slate-200 dark:border-slate-700 px-4 py-2 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={editSubmitting}
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
                        >
                            {#if editSubmitting}
                                <Loader2 class="h-3.5 w-3.5 animate-spin" />
                            {/if}
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    {/if}
</AdminLayout>
