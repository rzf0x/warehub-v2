<script lang="ts">
    import AdminLayout from "@/layouts/AdminLayout.svelte";
    import { router, Link } from "@inertiajs/svelte";
    import {
        ArrowLeft,
        Calendar,
        UserCheck,
        Search,
        RotateCcw,
        PackageCheck,
        DollarSign,
        FileText,
        ChevronDown,
        ChevronRight,
        Layers,
        X,
    } from "@lucide/svelte";

    interface PeriodOption {
        id: number;
        name: string;
        is_active?: boolean;
    }

    interface SellerOption {
        id: number;
        seller_name: string;
    }

    interface StockInDetailItem {
        variant_id: number;
        sku: string;
        product_name: string;
        size: string;
        color: string;
        konveksi_name: string;
        period_id: number;
        period_name: string;
        invoice_count: number;
        total_qty: number;
        avg_price: number;
        total_hpp: number;
    }

    interface SellerGroup {
        seller_id: number;
        seller_name: string;
        total_qty: number;
        total_hpp: number;
        sku_count: number;
        period_count: number;
        period_names: string[];
        items: StockInDetailItem[];
    }

    interface SummaryData {
        total_sellers: number;
        total_invoices: number;
        total_skus: number;
        total_qty: number;
        total_hpp: number;
        selected_period_name: string;
    }

    let {
        sellerGroups = [],
        periods = [],
        sellers = [],
        fakturs = [],
        summary = {
            total_sellers: 0,
            total_invoices: 0,
            total_skus: 0,
            total_qty: 0,
            total_hpp: 0,
            selected_period_name: "Semua Periode",
        },
        filters = { period_id: "all", seller_id: "", no_faktur: "", search: "" },
    }: {
        sellerGroups?: SellerGroup[];
        periods?: PeriodOption[];
        sellers?: SellerOption[];
        fakturs?: string[];
        summary?: SummaryData;
        filters?: {
            period_id?: string;
            seller_id?: string;
            no_faktur?: string;
            search?: string;
        };
    } = $props();

    let periodId = $state(String(filters.period_id ?? "all"));
    let sellerId = $state(String(filters.seller_id ?? ""));
    let noFaktur = $state(String(filters.no_faktur ?? ""));
    let searchQuery = $state(String(filters.search ?? ""));
    let expandedSellers = $state<Record<number, boolean>>({});

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
        }).format(num || 0);
    }

    function applyFilter() {
        const params: Record<string, string> = {};
        if (periodId) params.period_id = periodId;
        if (sellerId) params.seller_id = sellerId;
        if (noFaktur) params.no_faktur = noFaktur;
        if (searchQuery.trim()) params.search = searchQuery.trim();

        router.get("/superadmin/warehouse/stock-in/detail-per-periode", params, {
            preserveState: true,
            replace: true,
        });
    }

    function handleSellerChange() {
        noFaktur = "";
        applyFilter();
    }

    function handleFakturChange() {
        // Faktur bisa berada di periode berbeda (mis. period_id NULL), jadi otomatis buka filter periode
        if (noFaktur) {
            periodId = "all";
        }
        applyFilter();
    }

    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    function handleSearchInput() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            applyFilter();
        }, 350);
    }

    function resetFilters() {
        const activeP = periods.find((p) => p.is_active);
        periodId = activeP ? String(activeP.id) : "all";
        sellerId = "";
        noFaktur = "";
        searchQuery = "";
        applyFilter();
    }

    function toggleSeller(id: number) {
        expandedSellers[id] = !expandedSellers[id];
    }

    function expandAll() {
        const next: Record<number, boolean> = {};
        for (const g of sellerGroups) {
            next[g.seller_id] = true;
        }
        expandedSellers = next;
    }

    function collapseAll() {
        expandedSellers = {};
    }

    $effect(() => {
        // Jika hanya ada 1 mitra (mis. setelah filter mitra dipilih), buka otomatis
        if (sellerGroups.length === 1) {
            expandedSellers[sellerGroups[0].seller_id] = true;
        }
    });
</script>

<AdminLayout
    title="Detail Stock In Per-Periode"
    breadcrumbs={[
        { name: "Warehouse" },
        { name: "Stock In", href: "/superadmin/warehouse/stock-in" },
        { name: "Detail Per-Periode" },
    ]}
>
    <div class="space-y-6">
        <!-- Header Banner -->
        <div
            class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 rounded-2xl bg-white/95 dark:bg-slate-900/95 p-6 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25"
        >
            <div class="flex items-start gap-4">
                <Link
                    href="/superadmin/warehouse/stock-in"
                    class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 p-2.5 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shadow-xs shrink-0"
                    title="Kembali ke Daftar Stock In"
                >
                    <ArrowLeft class="h-5 w-5" />
                </Link>

                <div>
                    <h1
                        class="text-2xl font-extrabold text-slate-900 dark:text-slate-50 tracking-tight flex items-center gap-2.5"
                    >
                        <span
                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-[#E6007A]/10 text-[#E6007A] border border-[#E6007A]/25"
                        >
                            <Calendar class="h-5 w-5" />
                        </span>
                        Detail Stock In Per-Periode
                    </h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Rincian barang masuk per-mitra seller untuk periode:
                        <strong class="text-[#E6007A] dark:text-pink-400"
                            >{summary.selected_period_name}</strong
                        >
                        {#if noFaktur}
                            <span
                                class="ml-2 inline-flex items-center rounded-full bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-800 px-2.5 py-0.5 text-[11px] font-mono font-bold text-indigo-700 dark:text-indigo-300"
                            >
                                Faktur: {noFaktur}
                            </span>
                        {/if}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onclick={expandAll}
                    class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                >
                    Buka Semua
                </button>
                <button
                    type="button"
                    onclick={collapseAll}
                    class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                >
                    Tutup Semua
                </button>
                <Link
                    href="/superadmin/warehouse/stock-in"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#E6007A] px-4 py-2 text-xs font-semibold text-white shadow-md shadow-[#E6007A]/25 hover:bg-[#c9006b] transition-colors"
                >
                    <ArrowLeft class="h-4 w-4" />
                    Kembali
                </Link>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div
                class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-5 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25 flex items-center justify-between"
            >
                <div>
                    <span
                        class="block text-xs font-semibold uppercase tracking-wider text-slate-400"
                        >Total Mitra</span
                    >
                    <span
                        class="text-2xl font-bold text-slate-800 dark:text-slate-100 mt-1 block"
                    >
                        {summary.total_sellers.toLocaleString("id-ID")}
                    </span>
                    <span class="text-[11px] text-slate-400"
                        >{summary.total_skus.toLocaleString("id-ID")} SKU tercatat</span
                    >
                </div>
                <div
                    class="rounded-xl bg-[#E6007A]/10 p-3 text-[#E6007A] dark:text-pink-400"
                >
                    <UserCheck class="h-6 w-6" />
                </div>
            </div>

            <div
                class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-5 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25 flex items-center justify-between"
            >
                <div>
                    <span
                        class="block text-xs font-semibold uppercase tracking-wider text-slate-400"
                        >Total Invoice</span
                    >
                    <span
                        class="text-2xl font-bold text-slate-800 dark:text-slate-100 mt-1 block"
                    >
                        {summary.total_invoices.toLocaleString("id-ID")}
                    </span>
                    <span class="text-[11px] text-slate-400"
                        >Dokumen Stock In</span
                    >
                </div>
                <div
                    class="rounded-xl bg-indigo-50 dark:bg-indigo-950/50 p-3 text-indigo-600 dark:text-indigo-400"
                >
                    <FileText class="h-6 w-6" />
                </div>
            </div>

            <div
                class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-5 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25 flex items-center justify-between"
            >
                <div>
                    <span
                        class="block text-xs font-semibold uppercase tracking-wider text-slate-400"
                        >Total Qty Masuk</span
                    >
                    <span
                        class="text-2xl font-bold text-sky-600 dark:text-sky-400 mt-1 block"
                    >
                        {summary.total_qty.toLocaleString("id-ID")} Pcs
                    </span>
                    <span class="text-[11px] text-slate-400"
                        >Akumulasi seluruh item</span
                    >
                </div>
                <div
                    class="rounded-xl bg-sky-50 dark:bg-sky-950/50 p-3 text-sky-600 dark:text-sky-400"
                >
                    <PackageCheck class="h-6 w-6" />
                </div>
            </div>

            <div
                class="rounded-2xl bg-gradient-to-br from-[#E6007A] to-pink-700 p-5 text-white shadow-md shadow-[#E6007A]/20 flex items-center justify-between"
            >
                <div>
                    <span
                        class="block text-xs font-semibold uppercase tracking-wider text-pink-100"
                        >Total Nilai HPP</span
                    >
                    <span class="text-2xl font-black text-white mt-1 block">
                        {formatRupiah(summary.total_hpp)}
                    </span>
                    <span class="text-[11px] text-pink-100/90"
                        >Modal barang masuk</span
                    >
                </div>
                <div class="rounded-xl bg-white/15 p-3 text-white">
                    <DollarSign class="h-6 w-6" />
                </div>
            </div>
        </div>

        <!-- Filter Bar: Per-Periode, Per-Mitra, Per-Faktur, Search -->
        <div
            class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-4 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25"
        >
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-start">
                <div class="lg:col-span-4">
                    <label
                        for="filter-periode"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1"
                    >
                        Per-Periode
                    </label>
                    <select
                        id="filter-periode"
                        bind:value={periodId}
                        onchange={applyFilter}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-[#E6007A]/40"
                    >
                        <option value="all">Semua Periode</option>
                        {#each periods as p}
                            <option value={String(p.id)}>
                                {p.name}{p.is_active ? " (Aktif)" : ""}
                            </option>
                        {/each}
                    </select>
                </div>

                <div class="lg:col-span-4">
                    <label
                        for="filter-mitra"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1"
                    >
                        Per-Mitra (Seller)
                    </label>
                    <select
                        id="filter-mitra"
                        bind:value={sellerId}
                        onchange={handleSellerChange}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-[#E6007A]/40"
                    >
                        <option value="">Semua Mitra</option>
                        {#each sellers as s}
                            <option value={String(s.id)}>{s.seller_name}</option>
                        {/each}
                    </select>
                </div>

                <div class="lg:col-span-3">
                    <label
                        for="filter-faktur"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1"
                    >
                        Per-Faktur
                    </label>
                    <select
                        id="filter-faktur"
                        bind:value={noFaktur}
                        onchange={handleFakturChange}
                        disabled={!sellerId}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 px-3 py-2.5 text-xs font-mono font-semibold focus:ring-2 focus:ring-[#E6007A]/40 {!sellerId
                            ? 'bg-slate-100 dark:bg-slate-900 text-slate-400 cursor-not-allowed opacity-75'
                            : 'bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100'}"
                    >
                        <option value="">Semua Faktur</option>
                        {#each fakturs as f}
                            <option value={f}>{f}</option>
                        {/each}
                    </select>
                    {#if !sellerId}
                        <p class="mt-1 text-[10px] font-medium text-amber-600 dark:text-amber-400">
                            Faktur berjalan ketika anda memilih seller terlebih dahulu
                        </p>
                    {/if}
                </div>

                <div class="lg:col-span-1 lg:pt-5">
                    <button
                        type="button"
                        onclick={resetFilters}
                        class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                        title="Reset filter"
                    >
                        <RotateCcw class="h-4 w-4" />
                    </button>
                </div>

                <div class="lg:col-span-12">
                    <div class="relative">
                        <Search
                            class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400"
                        />
                        <input
                            id="filter-search"
                            type="text"
                            bind:value={searchQuery}
                            oninput={handleSearchInput}
                            placeholder="Cari SKU, nama produk, no. invoice, atau no. faktur..."
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-9 pr-8 py-2.5 text-xs text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-[#E6007A]/40"
                        />
                        {#if searchQuery}
                            <button
                                type="button"
                                onclick={() => {
                                    searchQuery = "";
                                    applyFilter();
                                }}
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        {/if}
                    </div>
                </div>
            </div>
        </div>

        <!-- Grouped Cards Per Mitra -->
        <div class="space-y-4">
            {#each sellerGroups as group (group.seller_id)}
                {@const isExpanded = !!expandedSellers[group.seller_id]}
                <div
                    class="rounded-2xl bg-white/95 dark:bg-slate-900/95 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25 overflow-hidden"
                >
                    <button
                        type="button"
                        onclick={() => toggleSeller(group.seller_id)}
                        class="w-full flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 text-left hover:bg-[#E6007A]/[0.03] dark:hover:bg-[#E6007A]/[0.06] transition-colors cursor-pointer"
                    >
                        <div class="flex items-center gap-3">
                            {#if isExpanded}
                                <ChevronDown
                                    class="h-5 w-5 text-[#E6007A] shrink-0"
                                />
                            {:else}
                                <ChevronRight
                                    class="h-5 w-5 text-slate-400 shrink-0"
                                />
                            {/if}

                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="text-base font-extrabold text-slate-900 dark:text-slate-50"
                                    >
                                        {group.seller_name}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 text-[10px] font-bold text-slate-600 dark:text-slate-300"
                                    >
                                        <Layers class="h-3 w-3" />
                                        {group.sku_count} SKU
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full bg-[#E6007A]/10 px-2.5 py-0.5 text-[10px] font-bold text-[#E6007A] dark:text-pink-300"
                                    >
                                        {group.period_count} Periode
                                    </span>
                                </div>
                                <p
                                    class="text-[11px] text-slate-400 mt-0.5 truncate max-w-xl"
                                >
                                    {group.period_names.join(", ")}
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex items-center gap-6 pl-8 sm:pl-0 shrink-0"
                        >
                            <div class="text-right">
                                <span
                                    class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400"
                                    >Total Qty</span
                                >
                                <span
                                    class="text-sm font-extrabold text-sky-600 dark:text-sky-400"
                                >
                                    {group.total_qty.toLocaleString("id-ID")} Pcs
                                </span>
                            </div>
                            <div class="text-right">
                                <span
                                    class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400"
                                    >Total HPP</span
                                >
                                <span
                                    class="text-sm font-extrabold text-[#E6007A] dark:text-pink-400"
                                >
                                    {formatRupiah(group.total_hpp)}
                                </span>
                            </div>
                        </div>
                    </button>

                    {#if isExpanded}
                        <div
                            class="border-t border-slate-100 dark:border-slate-800 overflow-x-auto"
                        >
                            <table class="w-full text-left text-xs">
                                <thead
                                    class="bg-slate-50 dark:bg-slate-950 text-slate-500 font-semibold uppercase text-[10px]"
                                >
                                    <tr>
                                        <th class="px-4 py-2.5">Produk & SKU</th>
                                        <th class="px-3 py-2.5 text-center"
                                            >Size</th
                                        >
                                        <th class="px-3 py-2.5">Warna</th>
                                        <th class="px-3 py-2.5">Konveksi</th>
                                        <th class="px-3 py-2.5">Periode</th>
                                        <th class="px-3 py-2.5 text-center"
                                            >Invoice</th
                                        >
                                        <th class="px-3 py-2.5 text-right"
                                            >Total Qty</th
                                        >
                                        <th class="px-3 py-2.5 text-right"
                                            >HPP Satuan</th
                                        >
                                        <th class="px-4 py-2.5 text-right"
                                            >Total HPP</th
                                        >
                                    </tr>
                                </thead>
                                <tbody
                                    class="divide-y divide-slate-100 dark:divide-slate-800"
                                >
                                    {#each group.items as item (`${group.seller_id}-${item.variant_id}-${item.period_id}-${item.konveksi_name}`)}
                                        <tr
                                            class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                                        >
                                            <td class="px-4 py-2.5">
                                                <span
                                                    class="font-medium text-slate-800 dark:text-slate-100 block"
                                                    >{item.product_name}</span
                                                >
                                                <span
                                                    class="font-mono text-[11px] font-bold text-[#E6007A] dark:text-pink-400"
                                                    >{item.sku}</span
                                                >
                                            </td>
                                            <td
                                                class="px-3 py-2.5 text-center font-bold"
                                                >{item.size}</td
                                            >
                                            <td
                                                class="px-3 py-2.5 text-slate-500 dark:text-slate-400"
                                                >{item.color}</td
                                            >
                                            <td
                                                class="px-3 py-2.5 text-slate-600 dark:text-slate-300"
                                                >{item.konveksi_name}</td
                                            >
                                            <td
                                                class="px-3 py-2.5 text-slate-500 dark:text-slate-400"
                                                >{item.period_name}</td
                                            >
                                            <td
                                                class="px-3 py-2.5 text-center font-medium text-slate-600 dark:text-slate-300"
                                            >
                                                {item.invoice_count}
                                            </td>
                                            <td
                                                class="px-3 py-2.5 text-right font-bold text-sky-600 dark:text-sky-400"
                                            >
                                                {item.total_qty.toLocaleString(
                                                    "id-ID"
                                                )} Pcs
                                            </td>
                                            <td
                                                class="px-3 py-2.5 text-right text-slate-600 dark:text-slate-300"
                                            >
                                                {formatRupiah(item.avg_price)}
                                            </td>
                                            <td
                                                class="px-4 py-2.5 text-right font-bold text-[#E6007A] dark:text-pink-400"
                                            >
                                                {formatRupiah(item.total_hpp)}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                                <tfoot
                                    class="bg-slate-50/90 dark:bg-slate-950 font-bold border-t border-slate-200 dark:border-slate-800"
                                >
                                    <tr>
                                        <td
                                            colspan="6"
                                            class="px-4 py-2.5 text-right text-slate-600 dark:text-slate-300"
                                        >
                                            Subtotal {group.seller_name}:
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right text-sky-700 dark:text-sky-400"
                                        >
                                            {group.total_qty.toLocaleString(
                                                "id-ID"
                                            )} Pcs
                                        </td>
                                        <td></td>
                                        <td
                                            class="px-4 py-2.5 text-right text-[#E6007A] dark:text-pink-400"
                                        >
                                            {formatRupiah(group.total_hpp)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    {/if}
                </div>
            {:else}
                <div
                    class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-12 text-center border border-[#E6007A]/15 dark:border-[#E6007A]/25"
                >
                    <PackageCheck
                        class="h-10 w-10 text-slate-300 dark:text-slate-600 mx-auto mb-3"
                    />
                    <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">
                        Tidak ada data Stock In ditemukan untuk filter ini.
                    </p>
                    <p class="text-xs text-slate-400 mt-1">
                        Coba ubah pilihan Periode, Mitra, atau kata kunci pencarian.
                    </p>
                </div>
            {/each}
        </div>
    </div>
</AdminLayout>
