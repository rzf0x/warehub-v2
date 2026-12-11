<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Modal from '@/components/Modal.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import Pagination from '@/components/Pagination.svelte';
    import { router } from '@inertiajs/svelte';
    import {
        Factory,
        Search,
        Plus,
        Edit2,
        Trash2,
        Phone,
        MapPin,
        CheckCircle2,
        XCircle,
        Power,
        Loader2,
    } from '@lucide/svelte';

    interface KonveksiItem {
        id: number;
        name: string;
        is_active?: boolean;
        phone: string | null;
        address: string | null;
        created_at: string;
    }

    let {
        konveksis,
        summary = { total: 0, active: 0, inactive: 0 },
        filters = { search: '', status: 'all' },
    }: {
        konveksis: {
            data: KonveksiItem[];
            links: any[];
            current_page: number;
            last_page: number;
            total: number;
        };
        summary?: { total: number; active: number; inactive: number };
        filters?: { search?: string; status?: string };
    } = $props();

    let search = $state(filters.search ?? '');
    let statusFilter = $state(filters.status ?? 'all');
    let togglingId = $state<number | null>(null);

    let isCreateModalOpen = $state(false);
    let isEditModalOpen = $state(false);
    let isConfirmDeleteOpen = $state(false);
    let confirmDeactivateKonveksi = $state<KonveksiItem | null>(null);

    let selectedKonveksi = $state<KonveksiItem | null>(null);

    let form = $state({
        name: '',
        phone: '',
        address: '',
        is_active: true,
    });

    function isItemActive(item: KonveksiItem): boolean {
        return item.is_active !== false;
    }

    function applyFilter(nextStatus?: string) {
        if (nextStatus !== undefined) {
            statusFilter = nextStatus;
        }
        router.get(
            '/superadmin/warehouse/konveksis',
            {
                search: search.trim() || undefined,
                status: statusFilter !== 'all' ? statusFilter : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    }

    function openCreateModal() {
        form = { name: '', phone: '', address: '', is_active: true };
        isCreateModalOpen = true;
    }

    function openEditModal(item: KonveksiItem) {
        selectedKonveksi = item;
        form = {
            name: item.name,
            phone: item.phone ?? '',
            address: item.address ?? '',
            is_active: isItemActive(item),
        };
        isEditModalOpen = true;
    }

    function openDeleteModal(item: KonveksiItem) {
        selectedKonveksi = item;
        isConfirmDeleteOpen = true;
    }

    function performToggleActive(item: KonveksiItem) {
        if (togglingId !== null) return;
        router.patch(
            `/superadmin/warehouse/konveksis/${item.id}/toggle-active`,
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    togglingId = item.id;
                },
                onFinish: () => {
                    togglingId = null;
                },
            }
        );
    }

    function handleToggleClick(item: KonveksiItem) {
        if (togglingId !== null) return;
        if (isItemActive(item)) {
            confirmDeactivateKonveksi = item;
            return;
        }
        performToggleActive(item);
    }

    function confirmDeactivate() {
        if (!confirmDeactivateKonveksi) return;
        const target = confirmDeactivateKonveksi;
        confirmDeactivateKonveksi = null;
        performToggleActive(target);
    }

    function submitCreate() {
        router.post('/superadmin/warehouse/konveksis', form, {
            onSuccess: () => {
                isCreateModalOpen = false;
            },
        });
    }

    function submitUpdate() {
        if (!selectedKonveksi) return;
        router.put(`/superadmin/warehouse/konveksis/${selectedKonveksi.id}`, form, {
            onSuccess: () => {
                isEditModalOpen = false;
            },
        });
    }

    function submitDelete() {
        if (!selectedKonveksi) return;
        router.delete(`/superadmin/warehouse/konveksis/${selectedKonveksi.id}`, {
            onSuccess: () => {
                isConfirmDeleteOpen = false;
            },
        });
    }
</script>

<AdminLayout title="Vendor Konveksi" breadcrumbs={[{ name: 'Gudang & Katalog' }, { name: 'Vendor Konveksi' }]}>
    <!-- Page Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <Factory class="h-7 w-7 text-rose-500" />
                Vendor Konveksi
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Kelola status aktif / nonaktif vendor konveksi. Konveksi nonaktif tidak akan muncul pada daftar publik di seluruh modul.
            </p>
        </div>

        <button
            onclick={openCreateModal}
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-600/30 hover:bg-indigo-700 transition-colors"
        >
            <Plus class="h-4 w-4" />
            Tambah Vendor Konveksi
        </button>
    </div>

    <!-- Search & Status Filter -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-4 shadow-xs border border-slate-100 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="relative flex-1 max-w-md">
            <Search class="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
                type="text"
                bind:value={search}
                onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                placeholder="Cari nama vendor, telepon, atau alamat..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-10 pr-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
        </div>

        <div class="inline-flex rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 p-1 text-xs font-semibold self-start md:self-auto">
            <button
                type="button"
                onclick={() => applyFilter('all')}
                class="rounded-lg px-3 py-1.5 transition-colors {statusFilter === 'all'
                    ? 'bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Semua ({summary.total})
            </button>
            <button
                type="button"
                onclick={() => applyFilter('active')}
                class="rounded-lg px-3 py-1.5 transition-colors {statusFilter === 'active'
                    ? 'bg-emerald-600 text-white shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Aktif ({summary.active})
            </button>
            <button
                type="button"
                onclick={() => applyFilter('inactive')}
                class="rounded-lg px-3 py-1.5 transition-colors {statusFilter === 'inactive'
                    ? 'bg-rose-600 text-white shadow-2xs'
                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'}"
            >
                Nonaktif ({summary.inactive})
            </button>
        </div>
    </div>

    <!-- Data Table -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-100 dark:border-slate-800 overflow-hidden mb-6">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600 dark:text-slate-400">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-xs uppercase font-semibold text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800">
                    <tr>
                        <th class="px-6 py-4">No</th>
                        <th class="px-6 py-4">Nama Vendor Konveksi</th>
                        <th class="px-6 py-4">Telepon / HP</th>
                        <th class="px-6 py-4">Alamat</th>
                        <th class="px-6 py-4 text-center">Status</th>
                        <th class="px-6 py-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each konveksis.data as item, index (item.id)}
                        {@const active = isItemActive(item)}
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors {!active ? 'opacity-70 bg-slate-50/40 dark:bg-slate-950/30' : ''}">
                            <td class="px-6 py-4 text-xs text-slate-400">{index + 1 + (konveksis.current_page - 1) * 10}</td>
                            <td class="px-6 py-4 font-semibold text-slate-800 dark:text-slate-100">{item.name}</td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300">
                                    <Phone class="h-3.5 w-3.5 text-slate-400" />
                                    {item.phone ?? '-'}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300">
                                    <MapPin class="h-3.5 w-3.5 text-slate-400" />
                                    {item.address ?? '-'}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                {#if active}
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
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled={togglingId === item.id}
                                        onclick={() => handleToggleClick(item)}
                                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition-colors disabled:opacity-60 {active
                                            ? 'border-rose-200 dark:border-rose-900 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-900/50'
                                            : 'border-emerald-200 dark:border-emerald-900 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/50'}"
                                    >
                                        {#if togglingId === item.id}
                                            <Loader2 class="h-3.5 w-3.5 animate-spin" />
                                        {:else}
                                            <Power class="h-3.5 w-3.5" />
                                        {/if}
                                        {active ? 'Nonaktifkan' : 'Aktifkan'}
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => openEditModal(item)}
                                        class="inline-flex items-center gap-1 rounded-lg p-2 text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                        title="Edit"
                                    >
                                        <Edit2 class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => openDeleteModal(item)}
                                        class="inline-flex items-center gap-1 rounded-lg p-2 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                        title="Hapus"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    {:else}
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-400">Belum ada vendor konveksi terdaftar.</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    </div>

    <Pagination links={konveksis.links} />

    <!-- Create Modal -->
    <Modal show={isCreateModalOpen} title="Tambah Vendor Konveksi" onclose={() => isCreateModalOpen = false}>
        <form onsubmit={(e) => { e.preventDefault(); submitCreate(); }} class="space-y-4">
            <div>
                <label for="create_name" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Nama Vendor Konveksi</label>
                <input
                    id="create_name"
                    type="text"
                    bind:value={form.name}
                    required
                    placeholder="Contoh: Konveksi Sukses Jaya"
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
            </div>
            <div>
                <label for="create_phone" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Telepon / WhatsApp</label>
                <input
                    id="create_phone"
                    type="text"
                    bind:value={form.phone}
                    placeholder="08123456789"
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
            </div>
            <div>
                <label for="create_address" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Alamat Pabrik / Workshop</label>
                <textarea
                    id="create_address"
                    bind:value={form.address}
                    rows="3"
                    placeholder="Alamat lengkap vendor..."
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                ></textarea>
            </div>
            <div class="flex justify-end gap-3 pt-4">
                <button
                    type="button"
                    onclick={() => isCreateModalOpen = false}
                    class="rounded-xl border border-slate-200 dark:border-slate-800 px-4 py-2 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                >Batal</button>
                <button
                    type="submit"
                    class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-md hover:bg-indigo-700"
                >Simpan</button>
            </div>
        </form>
    </Modal>

    <!-- Edit Modal -->
    <Modal show={isEditModalOpen} title="Edit Vendor Konveksi" onclose={() => isEditModalOpen = false}>
        <form onsubmit={(e) => { e.preventDefault(); submitUpdate(); }} class="space-y-4">
            <div>
                <label for="edit_name" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Nama Vendor Konveksi</label>
                <input
                    id="edit_name"
                    type="text"
                    bind:value={form.name}
                    required
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
            </div>
            <div>
                <label for="edit_phone" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Telepon / WhatsApp</label>
                <input
                    id="edit_phone"
                    type="text"
                    bind:value={form.phone}
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
            </div>
            <div>
                <label for="edit_address" class="block text-xs font-semibold uppercase text-slate-500 mb-1">Alamat</label>
                <textarea
                    id="edit_address"
                    bind:value={form.address}
                    rows="3"
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                ></textarea>
            </div>
            <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 dark:border-slate-800 p-3 cursor-pointer">
                <input
                    type="checkbox"
                    bind:checked={form.is_active}
                    class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                />
                <div class="text-xs">
                    <div class="font-semibold text-slate-800 dark:text-slate-100">Konveksi Aktif</div>
                    <div class="text-slate-500">Jika nonaktif, konveksi disembunyikan dari daftar publik di seluruh modul.</div>
                </div>
            </label>
            <div class="flex justify-end gap-3 pt-4">
                <button
                    type="button"
                    onclick={() => isEditModalOpen = false}
                    class="rounded-xl border border-slate-200 dark:border-slate-800 px-4 py-2 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                >Batal</button>
                <button
                    type="submit"
                    class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-md hover:bg-indigo-700"
                >Simpan Perubahan</button>
            </div>
        </form>
    </Modal>

    <!-- Confirm Deactivate Modal -->
    <ConfirmDialog
        show={!!confirmDeactivateKonveksi}
        title="Nonaktifkan Vendor Konveksi?"
        message={`Apakah Anda yakin ingin menonaktifkan vendor konveksi "${confirmDeactivateKonveksi?.name ?? ''}"? Konveksi yang dinonaktifkan tidak akan muncul pada daftar publik di seluruh modul, namun data historis tetap aman dan bisa diaktifkan kembali kapan saja.`}
        confirmText="Ya, Nonaktifkan"
        cancelText="Batal"
        onconfirm={confirmDeactivate}
        oncancel={() => (confirmDeactivateKonveksi = null)}
    />

    <!-- Delete Confirm -->
    <ConfirmDialog
        show={isConfirmDeleteOpen}
        title="Hapus Vendor Konveksi"
        message={`Apakah Anda yakin ingin menghapus vendor konveksi "${selectedKonveksi?.name ?? ''}"?`}
        confirmText="Hapus"
        onconfirm={submitDelete}
        oncancel={() => isConfirmDeleteOpen = false}
    />
</AdminLayout>
