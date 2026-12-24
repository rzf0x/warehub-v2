<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { router, Link } from '@inertiajs/svelte';
    import { ArrowLeft, Printer, Search, Factory, CheckSquare, Square } from '@lucide/svelte';

    interface KonveksiRow {
        konveksi_id: number;
        name: string;
        contact: string | null;
        seller_count: number;
        in_qty: number;
        in_hpp: number;
        out_qty: number;
        out_hpp: number;
        sisa_qty: number;
        sisa_hutang: number;
        liquidation_rate: number;
    }

    interface PeriodOption {
        id: number;
        name: string;
    }

    let {
        konveksis = [],
        periods = [],
        summary = {
            total_sellers: 0,
            total_konveksis: 0,
            total_in_qty: 0,
            total_in_hpp: 0,
            total_out_qty: 0,
            total_out_hpp: 0,
            total_sisa_qty: 0,
            total_sisa_konveksi: 0,
            total_adjustments: 0,
            total_net_debt: 0,
            overall_liquidation: 0,
        },
        filters = { period_id: '', search: '' },
    }: {
        konveksis?: KonveksiRow[];
        periods?: PeriodOption[];
        summary?: Record<string, number>;
        filters?: { period_id?: string; search?: string };
    } = $props();

    let periodId = $state(filters.period_id ?? '');
    let sellerSearch = $state(filters.search ?? '');
    let konveksiKeyword = $state('');
    let selectedIds = $state<number[]>([]);

    let filteredKonveksis = $derived.by(() => {
        const kw = konveksiKeyword.trim().toLowerCase();
        if (!kw) return konveksis;
        return konveksis.filter(
            (k) =>
                k.name.toLowerCase().includes(kw) ||
                (k.contact ?? '').toLowerCase().includes(kw),
        );
    });

    let selectedRows = $derived(
        konveksis.filter((k) => selectedIds.includes(k.konveksi_id)),
    );

    let selectedTotalInHpp = $derived(
        selectedRows.reduce((acc, k) => acc + (Number(k.in_hpp) || 0), 0),
    );
    let selectedTotalOutHpp = $derived(
        selectedRows.reduce((acc, k) => acc + (Number(k.out_hpp) || 0), 0),
    );
    let selectedTotalSisaHutang = $derived(
        selectedRows.reduce((acc, k) => acc + (Number(k.sisa_hutang) || 0), 0),
    );

    let allFilteredSelected = $derived(
        filteredKonveksis.length > 0 &&
            filteredKonveksis.every((k) => selectedIds.includes(k.konveksi_id)),
    );

    let pdfUrl = $derived.by(() => {
        const params = new URLSearchParams();
        if (periodId) params.set('period_id', String(periodId));
        if (sellerSearch) params.set('search', sellerSearch);
        if (selectedIds.length > 0) {
            params.set('konveksi_ids', selectedIds.join(','));
        }
        const qs = params.toString();
        return `/superadmin/finance/seller-debt/konveksi-pdf${qs ? `?${qs}` : ''}`;
    });

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
        }).format(num || 0);
    }

    function applyFilter() {
        selectedIds = [];
        router.get(
            '/superadmin/finance/seller-debt/konveksi-report',
            { period_id: periodId, search: sellerSearch },
            { preserveState: true, replace: true },
        );
    }

    function toggleKonveksi(id: number) {
        if (selectedIds.includes(id)) {
            selectedIds = selectedIds.filter((item) => item !== id);
        } else {
            selectedIds = [...selectedIds, id];
        }
    }

    function toggleSelectAllFiltered() {
        if (allFilteredSelected) {
            const visibleSet = new Set(filteredKonveksis.map((k) => k.konveksi_id));
            selectedIds = selectedIds.filter((id) => !visibleSet.has(id));
        } else {
            const merged = new Set([
                ...selectedIds,
                ...filteredKonveksis.map((k) => k.konveksi_id),
            ]);
            selectedIds = Array.from(merged);
        }
    }

    function clearSelection() {
        selectedIds = [];
    }

    function printSelectedPdf() {
        if (selectedIds.length === 0) return;
        window.open(pdfUrl, '_blank', 'noopener');
    }
</script>

<AdminLayout
    title="Cetak PDF Hutang per Konveksi"
    breadcrumbs={[
        { name: 'Keuangan' },
        { name: 'Hutang Seller', href: '/superadmin/finance/seller-debt' },
        { name: 'PDF per Konveksi' },
    ]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <Link
                href="/superadmin/finance/seller-debt"
                class="mb-2 inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-purple-600 transition-colors"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                Kembali ke Hutang Seller
            </Link>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <Factory class="h-7 w-7 text-rose-500" />
                Pilih Konveksi untuk Cetak PDF Hutang
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Centang konveksi yang ingin dicetak untuk seluruh mitra aktif (Stock In HPP &minus; Stock Out HPP)
            </p>
        </div>

        <button
            type="button"
            onclick={printSelectedPdf}
            disabled={selectedIds.length === 0}
            class="inline-flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-semibold transition-colors shadow-sm {selectedIds.length > 0
                ? 'bg-rose-600 text-white hover:bg-rose-700 shadow-rose-600/25 cursor-pointer'
                : 'bg-slate-200 text-slate-400 dark:bg-slate-800 dark:text-slate-500 cursor-not-allowed'}"
        >
            <Printer class="h-4 w-4" />
            Print PDF ({selectedIds.length} Konveksi)
        </button>
    </div>

    <!-- Live Selection Summary -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Konveksi Dipilih</span>
            <span class="mt-1 block text-2xl font-bold text-slate-800 dark:text-slate-100">
                {selectedIds.length} <span class="text-sm font-medium text-slate-400">/ {konveksis.length}</span>
            </span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Stock In HPP (Terpilih)</span>
            <span class="mt-1 block text-xl font-bold text-sky-600 dark:text-sky-400">{formatRupiah(selectedTotalInHpp)}</span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Stock Out HPP (Terpilih)</span>
            <span class="mt-1 block text-xl font-bold text-emerald-600 dark:text-emerald-400">{formatRupiah(selectedTotalOutHpp)}</span>
        </div>

        <div class="rounded-2xl bg-gradient-to-br from-rose-700 to-purple-800 p-4 text-white shadow-md">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-rose-100">Sisa Hutang (Terpilih)</span>
            <span class="mt-1 block text-xl font-black text-amber-300">{formatRupiah(selectedTotalSisaHutang)}</span>
        </div>
    </div>

    <!-- Filters & Bulk Selection Controls -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="w-full lg:w-56">
            <select
                bind:value={periodId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-rose-500"
            >
                <option value="">Semua Periode</option>
                {#each periods as p}
                    <option value={String(p.id)}>{p.name}</option>
                {/each}
            </select>
        </div>

        <div class="relative w-full lg:w-64">
            <Search class="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
                type="text"
                bind:value={sellerSearch}
                onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                placeholder="Filter nama mitra..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-10 pr-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
            />
        </div>

        <div class="relative w-full lg:flex-1">
            <Search class="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
                type="text"
                bind:value={konveksiKeyword}
                placeholder="Cari nama konveksi di daftar..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-10 pr-4 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
            />
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button
                type="button"
                onclick={toggleSelectAllFiltered}
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                {#if allFilteredSelected}
                    <Square class="h-3.5 w-3.5" />
                    Batal Pilih Semua
                {:else}
                    <CheckSquare class="h-3.5 w-3.5 text-rose-500" />
                    Pilih Semua
                {/if}
            </button>

            {#if selectedIds.length > 0}
                <button
                    type="button"
                    onclick={clearSelection}
                    class="rounded-xl px-3 py-2.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer"
                >
                    Reset
                </button>
            {/if}
        </div>
    </div>

    <!-- Selectable Konveksi Table -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase text-[11px] tracking-wider">
                    <tr>
                        <th class="px-4 py-3.5 w-12 text-center">
                            <input
                                type="checkbox"
                                checked={allFilteredSelected}
                                onchange={toggleSelectAllFiltered}
                                class="h-4 w-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                aria-label="Pilih semua konveksi"
                            />
                        </th>
                        <th class="px-4 py-3.5">Nama Konveksi</th>
                        <th class="px-4 py-3.5 text-center">Mitra Aktif</th>
                        <th class="px-4 py-3.5 text-right">Qty In</th>
                        <th class="px-4 py-3.5 text-right">Stock In HPP</th>
                        <th class="px-4 py-3.5 text-right">Qty Out</th>
                        <th class="px-4 py-3.5 text-right">Stock Out HPP</th>
                        <th class="px-4 py-3.5 text-right">Sisa Qty</th>
                        <th class="px-4 py-3.5 text-right">Sisa Hutang</th>
                        <th class="px-4 py-3.5 text-center">Likuidasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each filteredKonveksis as k (k.konveksi_id)}
                        {@const isChecked = selectedIds.includes(k.konveksi_id)}
                        <tr
                            onclick={() => toggleKonveksi(k.konveksi_id)}
                            class="cursor-pointer transition-colors {isChecked
                                ? 'bg-rose-50/70 dark:bg-rose-950/25'
                                : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/30'}"
                        >
                            <td class="px-4 py-3.5 text-center" onclick={(e) => e.stopPropagation()}>
                                <input
                                    type="checkbox"
                                    checked={isChecked}
                                    onchange={() => toggleKonveksi(k.konveksi_id)}
                                    class="h-4 w-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                    aria-label={`Pilih ${k.name}`}
                                />
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-bold text-slate-800 dark:text-slate-100">{k.name}</div>
                                {#if k.contact}
                                    <div class="text-xs text-slate-400">{k.contact}</div>
                                {/if}
                            </td>
                            <td class="px-4 py-3.5 text-center font-medium text-slate-600 dark:text-slate-300">
                                {k.seller_count}
                            </td>
                            <td class="px-4 py-3.5 text-right text-slate-600 dark:text-slate-300">
                                {k.in_qty.toLocaleString('id-ID')}
                            </td>
                            <td class="px-4 py-3.5 text-right font-medium text-sky-600 dark:text-sky-400">
                                {formatRupiah(k.in_hpp)}
                            </td>
                            <td class="px-4 py-3.5 text-right text-slate-600 dark:text-slate-300">
                                {k.out_qty.toLocaleString('id-ID')}
                            </td>
                            <td class="px-4 py-3.5 text-right font-medium text-emerald-600 dark:text-emerald-400">
                                {formatRupiah(k.out_hpp)}
                            </td>
                            <td class="px-4 py-3.5 text-right text-slate-600 dark:text-slate-300">
                                {k.sisa_qty.toLocaleString('id-ID')}
                            </td>
                            <td class="px-4 py-3.5 text-right font-black {k.sisa_hutang >= 0 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400'}">
                                {formatRupiah(k.sisa_hutang)}
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <span class="inline-flex rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {k.liquidation_rate}%
                                </span>
                            </td>
                        </tr>
                    {:else}
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-slate-400">
                                Tidak ada data konveksi yang cocok dengan filter.
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>

        <div class="px-5 py-3.5 bg-slate-50/70 dark:bg-slate-950/40 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
            <span>
                Total semua konveksi ({summary.total_konveksis}):
                <strong class="text-slate-700 dark:text-slate-200">{formatRupiah(summary.total_sisa_konveksi)}</strong>
                ({summary.total_sellers} mitra aktif)
            </span>
            {#if selectedIds.length === 0}
                <span class="font-medium text-rose-500">Pilih minimal 1 konveksi untuk mengaktifkan tombol Print PDF</span>
            {:else}
                <span class="font-semibold text-emerald-600 dark:text-emerald-400">{selectedIds.length} konveksi siap dicetak</span>
            {/if}
        </div>
    </div>
</AdminLayout>
