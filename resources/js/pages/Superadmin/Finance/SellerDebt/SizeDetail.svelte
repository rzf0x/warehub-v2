<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { Link, router } from '@inertiajs/svelte';
    import {
        ArrowLeft,
        Ruler,
        Search,
        X,
        ChevronDown,
        ChevronRight,
        Layers,
        Package,
        Wallet,
        Factory,
        Calendar,
        ArrowDownLeft,
        ArrowUpRight,
        ExternalLink,
        Pencil,
        LoaderCircle
    } from '@lucide/svelte';

    interface SellerDetail {
        id: number;
        uuid?: string;
        seller_name: string;
        phone: string | null;
        products_count?: number;
        stores_count?: number;
        brand?: { id: number; name: string } | null;
    }

    interface SizeVariantRow {
        variant_id: number;
        sku: string;
        product_name: string;
        size: string;
        color: string;
        konveksi_name: string;
        unit_hpp: number;
        in_qty: number;
        in_hpp: number;
        out_qty: number;
        out_hpp: number;
        sisa_qty: number;
        subtotal_debt: number;
        current_stock: number;
    }

    interface SizeBreakdownItem {
        size: string;
        in_qty: number;
        in_hpp: number;
        out_qty: number;
        out_hpp: number;
        total_stock: number;
        total_debt: number;
        physical_stock: number;
        sku_count: number;
        variants: SizeVariantRow[];
    }

    interface SizeBreakdownSummary {
        total_sizes: number;
        total_in_qty: number;
        total_in_hpp: number;
        total_out_qty: number;
        total_out_hpp: number;
        total_stock: number;
        total_debt: number;
        total_physical_stock: number;
        total_skus: number;
    }

    interface VariantTxRow {
        id: number;
        ref: string;
        date: string;
        period_name: string;
        qty: number;
        unit_price: number;
        subtotal_hpp: number;
        source: string;
        edit_url: string;
    }

    let {
        seller,
        sizeBreakdown = [],
        sizeBreakdownSummary = {
            total_sizes: 0,
            total_in_qty: 0,
            total_in_hpp: 0,
            total_out_qty: 0,
            total_out_hpp: 0,
            total_stock: 0,
            total_debt: 0,
            total_physical_stock: 0,
            total_skus: 0,
        },
        periods = [],
        filters = { period_id: '' },
    }: {
        seller: SellerDetail;
        sizeBreakdown?: SizeBreakdownItem[];
        sizeBreakdownSummary?: SizeBreakdownSummary;
        periods?: { id: number; name: string }[];
        filters?: { period_id?: string | null };
    } = $props();

    let periodId = $state(filters.period_id ?? '');
    let searchQuery = $state('');
    let showZeroSisa = $state(true);
    let onlyNegative = $state(false);
    let expandedSizes = $state<Record<string, boolean>>({});

    // Lazy-loaded variant transaction trace cache
    let expandedVariantId = $state<number | null>(null);
    let loadingVariantId = $state<number | null>(null);
    let variantTxCache = $state<Record<number, { stock_ins: VariantTxRow[]; stock_outs: VariantTxRow[] }>>({});
    let variantTxError = $state<string | null>(null);

    function formatDate(dateStr: string): string {
        if (!dateStr) return '-';
        return new Date(dateStr).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    }

    async function toggleVariantTrace(variantId: number) {
        if (expandedVariantId === variantId) {
            expandedVariantId = null;
            return;
        }

        expandedVariantId = variantId;
        variantTxError = null;

        if (variantTxCache[variantId]) {
            return;
        }

        loadingVariantId = variantId;
        try {
            const qs = new URLSearchParams({ variant_id: String(variantId) });
            if (periodId) qs.set('period_id', String(periodId));

            const res = await fetch(`${sellerUrl}/sizes/variant-transactions?${qs.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const data = await res.json();
            variantTxCache[variantId] = {
                stock_ins: data.stock_ins ?? [],
                stock_outs: data.stock_outs ?? [],
            };
        } catch (err) {
            variantTxError = 'Gagal memuat riwayat transaksi SKU ini. Coba lagi.';
        } finally {
            loadingVariantId = null;
        }
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
        }).format(num || 0);
    }

    function applyPeriodFilter() {
        variantTxCache = {};
        expandedVariantId = null;
        router.get(
            `/superadmin/finance/seller-debt/${seller.uuid || seller.id}/sizes`,
            periodId ? { period_id: periodId } : {},
            { preserveState: true, replace: true }
        );
    }

    function toggleSizeExpand(sizeLabel: string) {
        expandedSizes[sizeLabel] = !expandedSizes[sizeLabel];
    }

    function expandAll() {
        const next: Record<string, boolean> = {};
        for (const bucket of filteredSizeBreakdown) {
            next[bucket.size] = true;
        }
        expandedSizes = next;
    }

    function collapseAll() {
        expandedSizes = {};
    }

    let filteredSizeBreakdown = $derived.by(() => {
        const q = searchQuery.trim().toLowerCase();

        return sizeBreakdown
            .map((bucket) => {
                const matchingVariants = bucket.variants.filter((v) => {
                    if (onlyNegative && v.sisa_qty >= 0 && v.subtotal_debt >= 0) return false;
                    if (!showZeroSisa && !onlyNegative && v.sisa_qty === 0 && v.subtotal_debt === 0) return false;
                    if (!q) return true;
                    return (
                        bucket.size.toLowerCase().includes(q) ||
                        v.product_name.toLowerCase().includes(q) ||
                        v.sku.toLowerCase().includes(q) ||
                        v.color.toLowerCase().includes(q) ||
                        v.konveksi_name.toLowerCase().includes(q)
                    );
                });

                const inQty = matchingVariants.reduce((sum, v) => sum + v.in_qty, 0);
                const inHpp = matchingVariants.reduce((sum, v) => sum + v.in_hpp, 0);
                const outQty = matchingVariants.reduce((sum, v) => sum + v.out_qty, 0);
                const outHpp = matchingVariants.reduce((sum, v) => sum + v.out_hpp, 0);
                const totalStock = matchingVariants.reduce((sum, v) => sum + v.sisa_qty, 0);
                const totalDebt = matchingVariants.reduce((sum, v) => sum + v.subtotal_debt, 0);
                const physicalStock = matchingVariants.reduce((sum, v) => sum + v.current_stock, 0);

                return {
                    ...bucket,
                    variants: matchingVariants,
                    in_qty: inQty,
                    in_hpp: inHpp,
                    out_qty: outQty,
                    out_hpp: outHpp,
                    total_stock: totalStock,
                    total_debt: totalDebt,
                    physical_stock: physicalStock,
                    sku_count: matchingVariants.length,
                };
            })
            .filter((bucket) => bucket.variants.length > 0);
    });

    let filteredSizeTotals = $derived.by(() => {
        return filteredSizeBreakdown.reduce(
            (acc, b) => {
                acc.in_qty += b.in_qty;
                acc.in_hpp += b.in_hpp;
                acc.out_qty += b.out_qty;
                acc.out_hpp += b.out_hpp;
                acc.stock += b.total_stock;
                acc.debt += b.total_debt;
                acc.physical += b.physical_stock;
                acc.skus += b.sku_count;
                return acc;
            },
            { in_qty: 0, in_hpp: 0, out_qty: 0, out_hpp: 0, stock: 0, debt: 0, physical: 0, skus: 0 }
        );
    });

    const sellerUrl = $derived(`/superadmin/finance/seller-debt/${seller.uuid || seller.id}`);
</script>

<AdminLayout
    title="Detail Size — {seller.seller_name}"
    breadcrumbs={[
        { name: 'Keuangan' },
        { name: 'Hutang Seller', href: '/superadmin/finance/seller-debt' },
        { name: seller.seller_name, href: sellerUrl },
        { name: 'Detail Size' },
    ]}
>
    <!-- Header Banner -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-6 shadow-xs border border-slate-200/80 dark:border-slate-800">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex items-start gap-4">
                <Link
                    href={sellerUrl}
                    class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 p-2.5 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shadow-xs shrink-0"
                    title="Kembali ke Detail Hutang Seller"
                >
                    <ArrowLeft class="h-5 w-5" />
                </Link>

                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-2xl font-extrabold text-slate-900 dark:text-slate-50 tracking-tight flex items-center gap-2">
                            <Ruler class="h-6 w-6 text-amber-500" />
                            Detail Size — {seller.seller_name}
                        </h1>
                        {#if seller.brand?.name}
                            <span class="inline-flex items-center gap-1 rounded-full bg-purple-50 dark:bg-purple-950/50 border border-purple-200 dark:border-purple-800 px-2.5 py-0.5 text-xs font-semibold text-purple-700 dark:text-purple-300">
                                <Layers class="h-3 w-3" />
                                {seller.brand.name}
                            </span>
                        {/if}
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Sisa qty & sisa bon per size dihitung dari mutasi <strong>Stock In − Stock Out</strong> (termasuk ekspansi bundle), konsisten dengan <em>Detail Debt Konveksi</em>.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    href={`${sellerUrl}/konveksi${periodId ? `?period_id=${periodId}` : ''}`}
                    class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/60 px-3.5 py-2.5 text-xs font-bold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition-all shadow-xs"
                >
                    <Factory class="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                    Detail Debt Konveksi
                </Link>
                <Link
                    href={sellerUrl}
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3.5 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-all shadow-xs"
                >
                    <ArrowLeft class="h-4 w-4" />
                    Kembali ke Mutasi
                </Link>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Masuk (Stock In)</span>
            <span class="text-xl font-extrabold text-sky-600 dark:text-sky-400 mt-1 block">
                {formatRupiah(filteredSizeTotals.in_hpp)}
            </span>
            <span class="text-xs text-slate-400 mt-0.5 block">{filteredSizeTotals.in_qty.toLocaleString('id-ID')} Pcs</span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800">
            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Keluar (Stock Out)</span>
            <span class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 block">
                {formatRupiah(filteredSizeTotals.out_hpp)}
            </span>
            <span class="text-xs text-slate-400 mt-0.5 block">{filteredSizeTotals.out_qty.toLocaleString('id-ID')} Pcs</span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Sisa Qty (Mutasi)</span>
                <span class="text-xl font-extrabold mt-1 block {filteredSizeTotals.stock < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-slate-50'}">
                    {filteredSizeTotals.stock.toLocaleString('id-ID')} Pcs
                </span>
                <span class="text-xs text-slate-400 mt-0.5 block">Stok fisik sistem: {filteredSizeTotals.physical.toLocaleString('id-ID')} Pcs</span>
            </div>
            <div class="rounded-xl bg-sky-50 dark:bg-sky-950/50 p-3 text-sky-600 dark:text-sky-400">
                <Package class="h-5 w-5" />
            </div>
        </div>

        <div class="rounded-2xl bg-gradient-to-br from-amber-600 via-orange-600 to-amber-700 p-5 text-white shadow-md flex items-center justify-between">
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wider text-amber-100">Total Sisa Bon</span>
                <span class="text-xl font-black text-white mt-1 block">
                    {formatRupiah(filteredSizeTotals.debt)}
                </span>
                <span class="text-xs text-amber-100/90 mt-0.5 block">{filteredSizeBreakdown.length} Size · {filteredSizeTotals.skus} SKU</span>
            </div>
            <div class="rounded-xl bg-white/15 p-3 text-white">
                <Wallet class="h-5 w-5" />
            </div>
        </div>
    </div>

    <!-- Filter & Actions Bar -->
    <div class="mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-900 p-3.5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 flex-1">
            <div class="relative flex-1 max-w-md">
                <Search class="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" />
                <input
                    type="text"
                    placeholder="Cari size (mis. 2XL), produk, SKU, konveksi..."
                    bind:value={searchQuery}
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-10 pr-8 py-2 text-xs text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-amber-500"
                />
                {#if searchQuery}
                    <button
                        type="button"
                        onclick={() => (searchQuery = '')}
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                {/if}
            </div>

            <div class="flex items-center gap-2">
                <Calendar class="h-4 w-4 text-slate-400 shrink-0" />
                <select
                    bind:value={periodId}
                    onchange={applyPeriodFilter}
                    class="w-full sm:w-56 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-amber-500"
                >
                    <option value="">Semua Periode Akuntansi</option>
                    {#each periods as p}
                        <option value={p.id}>{p.name}</option>
                    {/each}
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-600 dark:text-rose-400 cursor-pointer">
                <input
                    type="checkbox"
                    bind:checked={onlyNegative}
                    class="rounded border-rose-300 text-rose-600 focus:ring-rose-500"
                />
                Hanya yang minus
            </label>

            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300 cursor-pointer">
                <input
                    type="checkbox"
                    bind:checked={showZeroSisa}
                    class="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                />
                Tampilkan sisa 0
            </label>

            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    onclick={expandAll}
                    class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-2.5 py-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                >
                    Buka Semua
                </button>
                <button
                    type="button"
                    onclick={collapseAll}
                    class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-2.5 py-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                >
                    Tutup Semua
                </button>
            </div>
        </div>
    </div>

    <!-- Size Breakdown Table -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-200/80 dark:border-slate-800 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-950 text-slate-500 font-semibold uppercase border-b border-slate-200/80 dark:border-slate-800">
                    <tr>
                        <th class="p-3.5 w-10"></th>
                        <th class="p-3.5">Size</th>
                        <th class="p-3.5 text-center">SKU</th>
                        <th class="p-3.5 text-right">Masuk</th>
                        <th class="p-3.5 text-right">Keluar</th>
                        <th class="p-3.5 text-right">Sisa Qty</th>
                        <th class="p-3.5 text-right">Stok Fisik</th>
                        <th class="p-3.5 text-right">Sisa Bon (HPP)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each filteredSizeBreakdown as bucket (bucket.size)}
                        {@const isExpanded = !!expandedSizes[bucket.size]}
                        <tr
                            onclick={() => toggleSizeExpand(bucket.size)}
                            class="cursor-pointer transition-colors {isExpanded ? 'bg-amber-50/70 dark:bg-amber-950/20' : 'hover:bg-slate-50 dark:hover:bg-slate-800/40'}"
                        >
                            <td class="p-3.5 text-slate-400">
                                {#if isExpanded}
                                    <ChevronDown class="h-4 w-4 text-amber-600" />
                                {:else}
                                    <ChevronRight class="h-4 w-4" />
                                {/if}
                            </td>
                            <td class="p-3.5">
                                <span class="inline-flex items-center rounded-lg bg-slate-900 dark:bg-slate-100 px-3 py-1 text-xs font-extrabold text-white dark:text-slate-900">
                                    {bucket.size}
                                </span>
                            </td>
                            <td class="p-3.5 text-center font-medium text-slate-600 dark:text-slate-300">
                                {bucket.sku_count}
                            </td>
                            <td class="p-3.5 text-right text-sky-600 dark:text-sky-400">
                                <span class="font-bold block">{bucket.in_qty.toLocaleString('id-ID')} pcs</span>
                                <span class="text-[10px] text-slate-400">{formatRupiah(bucket.in_hpp)}</span>
                            </td>
                            <td class="p-3.5 text-right text-emerald-600 dark:text-emerald-400">
                                <span class="font-bold block">{bucket.out_qty.toLocaleString('id-ID')} pcs</span>
                                <span class="text-[10px] text-slate-400">{formatRupiah(bucket.out_hpp)}</span>
                            </td>
                            <td class="p-3.5 text-right font-bold {bucket.total_stock < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-800 dark:text-slate-100'}">
                                {bucket.total_stock.toLocaleString('id-ID')} pcs
                            </td>
                            <td class="p-3.5 text-right text-slate-500 dark:text-slate-400 font-medium">
                                {bucket.physical_stock.toLocaleString('id-ID')} pcs
                            </td>
                            <td class="p-3.5 text-right font-bold {bucket.total_debt < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-amber-700 dark:text-amber-300'}">
                                {formatRupiah(bucket.total_debt)}
                            </td>
                        </tr>

                        {#if isExpanded}
                            <tr>
                                <td colspan="8" class="bg-slate-50/80 dark:bg-slate-950/60 p-4">
                                    <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-x-auto">
                                        <table class="w-full text-left text-xs">
                                            <thead class="bg-slate-50 dark:bg-slate-950 text-slate-500 uppercase">
                                                <tr>
                                                    <th class="px-3.5 py-2.5">Produk & SKU</th>
                                                    <th class="px-3.5 py-2.5">Konveksi</th>
                                                    <th class="px-3.5 py-2.5 text-right">HPP</th>
                                                    <th class="px-3.5 py-2.5 text-right">Masuk</th>
                                                    <th class="px-3.5 py-2.5 text-right">Keluar</th>
                                                    <th class="px-3.5 py-2.5 text-right">Sisa Qty</th>
                                                    <th class="px-3.5 py-2.5 text-right">Stok Fisik</th>
                                                    <th class="px-3.5 py-2.5 text-right">Sisa Bon</th>
                                                    <th class="px-3.5 py-2.5 text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                {#each bucket.variants as v (v.variant_id)}
                                                    {@const isTxOpen = expandedVariantId === v.variant_id}
                                                    {@const txData = variantTxCache[v.variant_id]}
                                                    <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                        <td class="px-3.5 py-2.5">
                                                            <span class="font-medium text-slate-800 dark:text-slate-100 block">{v.product_name}</span>
                                                            <span class="text-[11px] font-mono text-slate-500">{v.sku} · {v.color || '-'}</span>
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-slate-500 dark:text-slate-400">{v.konveksi_name}</td>
                                                        <td class="px-3.5 py-2.5 text-right text-slate-600 dark:text-slate-300">{formatRupiah(v.unit_hpp)}</td>
                                                        <td class="px-3.5 py-2.5 text-right">
                                                            <span class="font-semibold text-sky-600 dark:text-sky-400 block">{v.in_qty.toLocaleString('id-ID')} pcs</span>
                                                            <span class="text-[10px] text-slate-400">{formatRupiah(v.in_hpp)}</span>
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-right">
                                                            <span class="font-semibold text-emerald-600 dark:text-emerald-400 block">{v.out_qty.toLocaleString('id-ID')} pcs</span>
                                                            <span class="text-[10px] text-slate-400">{formatRupiah(v.out_hpp)}</span>
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-right font-bold {v.sisa_qty < 0 ? 'text-rose-600 dark:text-rose-400' : v.sisa_qty > 0 ? 'text-slate-800 dark:text-slate-100' : 'text-slate-400'}">
                                                            {v.sisa_qty.toLocaleString('id-ID')} pcs
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-right text-slate-500 dark:text-slate-400">
                                                            {v.current_stock.toLocaleString('id-ID')} pcs
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-right font-bold {v.subtotal_debt < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-amber-700 dark:text-amber-300'}">
                                                            {formatRupiah(v.subtotal_debt)}
                                                        </td>
                                                        <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                            <button
                                                                type="button"
                                                                onclick={(e) => { e.stopPropagation(); toggleVariantTrace(v.variant_id); }}
                                                                class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-[11px] font-bold transition-colors {isTxOpen
                                                                    ? 'border-indigo-500 bg-indigo-600 text-white'
                                                                    : v.sisa_qty < 0
                                                                        ? 'border-rose-300 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 hover:bg-rose-100'
                                                                        : 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100'}"
                                                            >
                                                                {#if loadingVariantId === v.variant_id}
                                                                    <LoaderCircle class="h-3 w-3 animate-spin" />
                                                                {:else}
                                                                    <Pencil class="h-3 w-3" />
                                                                {/if}
                                                                {isTxOpen ? 'Tutup' : 'Cek / Edit'}
                                                            </button>
                                                        </td>
                                                    </tr>

                                                    {#if isTxOpen}
                                                        <tr>
                                                            <td colspan="9" class="bg-indigo-50/50 dark:bg-indigo-950/20 px-4 py-3">
                                                                {#if loadingVariantId === v.variant_id}
                                                                    <div class="flex items-center gap-2 text-xs text-slate-500">
                                                                        <LoaderCircle class="h-4 w-4 animate-spin text-indigo-500" />
                                                                        Memuat transaksi Stock In & Stock Out untuk <strong>{v.sku}</strong>...
                                                                    </div>
                                                                {:else if variantTxError}
                                                                    <p class="text-xs text-rose-600">{variantTxError}</p>
                                                                {:else if txData}
                                                                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                                                                        <!-- Stock In for this SKU -->
                                                                        <div class="rounded-lg border border-sky-200/80 dark:border-sky-900 bg-white dark:bg-slate-900 p-3">
                                                                            <div class="flex items-center justify-between mb-2">
                                                                                <span class="text-[11px] font-bold text-sky-700 dark:text-sky-300 flex items-center gap-1">
                                                                                    <ArrowDownLeft class="h-3.5 w-3.5" />
                                                                                    Stock In ({txData.stock_ins.length})
                                                                                </span>
                                                                                <a
                                                                                    href="/superadmin/warehouse/stock-in/create"
                                                                                    target="_blank"
                                                                                    class="text-[10px] font-bold text-sky-600 hover:underline"
                                                                                >
                                                                                    + Tambah Stock In
                                                                                </a>
                                                                            </div>
                                                                            <div class="space-y-1.5">
                                                                                {#each txData.stock_ins as tx}
                                                                                    <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 dark:bg-slate-950 px-2.5 py-1.5 text-[11px]">
                                                                                        <div>
                                                                                            <span class="font-mono font-bold text-sky-700 dark:text-sky-300 block">{tx.ref}</span>
                                                                                            <span class="text-[10px] text-slate-400">{formatDate(tx.date)} · {tx.period_name}</span>
                                                                                        </div>
                                                                                        <div class="flex items-center gap-2 shrink-0">
                                                                                            <span class="font-bold">{tx.qty} pcs</span>
                                                                                            <a
                                                                                                href={tx.edit_url}
                                                                                                target="_blank"
                                                                                                class="inline-flex items-center gap-1 rounded-md bg-sky-600 px-2 py-1 text-[10px] font-bold text-white hover:bg-sky-700"
                                                                                            >
                                                                                                Edit
                                                                                                <ExternalLink class="h-2.5 w-2.5" />
                                                                                            </a>
                                                                                        </div>
                                                                                    </div>
                                                                                {:else}
                                                                                    <p class="text-[11px] text-slate-400 italic">Belum ada Stock In untuk SKU ini.</p>
                                                                                {/each}
                                                                            </div>
                                                                        </div>

                                                                        <!-- Stock Out for this SKU -->
                                                                        <div class="rounded-lg border border-emerald-200/80 dark:border-emerald-900 bg-white dark:bg-slate-900 p-3">
                                                                            <div class="flex items-center justify-between mb-2">
                                                                                <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 flex items-center gap-1">
                                                                                    <ArrowUpRight class="h-3.5 w-3.5" />
                                                                                    Stock Out ({txData.stock_outs.length})
                                                                                </span>
                                                                            </div>
                                                                            <div class="space-y-1.5">
                                                                                {#each txData.stock_outs as tx}
                                                                                    <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 dark:bg-slate-950 px-2.5 py-1.5 text-[11px]">
                                                                                        <div>
                                                                                            <span class="font-bold text-emerald-700 dark:text-emerald-300 block">
                                                                                                {tx.ref}
                                                                                                {#if tx.source === 'bundle'}
                                                                                                    <span class="ml-1 rounded bg-purple-100 dark:bg-purple-900/60 px-1 py-0.5 text-[9px] font-bold text-purple-700 dark:text-purple-300">BUNDLE</span>
                                                                                                {/if}
                                                                                            </span>
                                                                                            <span class="text-[10px] text-slate-400">{formatDate(tx.date)} · {tx.period_name}</span>
                                                                                        </div>
                                                                                        <div class="flex items-center gap-2 shrink-0">
                                                                                            <span class="font-bold">{tx.qty} pcs</span>
                                                                                            <a
                                                                                                href={tx.edit_url}
                                                                                                target="_blank"
                                                                                                class="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-2 py-1 text-[10px] font-bold text-white hover:bg-emerald-700"
                                                                                            >
                                                                                                Edit
                                                                                                <ExternalLink class="h-2.5 w-2.5" />
                                                                                            </a>
                                                                                        </div>
                                                                                    </div>
                                                                                {:else}
                                                                                    <p class="text-[11px] text-slate-400 italic">Belum ada Stock Out untuk SKU ini.</p>
                                                                                {/each}
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                {/if}
                                                            </td>
                                                        </tr>
                                                    {/if}
                                                {/each}
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        {/if}
                    {:else}
                        <tr>
                            <td colspan="8" class="p-10 text-center text-slate-400">
                                Tidak ada data mutasi size yang cocok dengan filter.
                            </td>
                        </tr>
                    {/each}
                </tbody>
                {#if filteredSizeBreakdown.length > 0}
                    <tfoot class="bg-slate-100/80 dark:bg-slate-950 font-bold text-slate-800 dark:text-slate-100 border-t border-slate-200 dark:border-slate-800">
                        <tr>
                            <td class="p-3.5" colspan="2">Grand Total</td>
                            <td class="p-3.5 text-center">{filteredSizeTotals.skus}</td>
                            <td class="p-3.5 text-right text-sky-700 dark:text-sky-400">
                                <span class="block">{filteredSizeTotals.in_qty.toLocaleString('id-ID')} pcs</span>
                                <span class="text-[10px] font-medium">{formatRupiah(filteredSizeTotals.in_hpp)}</span>
                            </td>
                            <td class="p-3.5 text-right text-emerald-700 dark:text-emerald-400">
                                <span class="block">{filteredSizeTotals.out_qty.toLocaleString('id-ID')} pcs</span>
                                <span class="text-[10px] font-medium">{formatRupiah(filteredSizeTotals.out_hpp)}</span>
                            </td>
                            <td class="p-3.5 text-right {filteredSizeTotals.stock < 0 ? 'text-rose-600 dark:text-rose-400' : ''}">
                                {filteredSizeTotals.stock.toLocaleString('id-ID')} pcs
                            </td>
                            <td class="p-3.5 text-right text-slate-500 dark:text-slate-400">
                                {filteredSizeTotals.physical.toLocaleString('id-ID')} pcs
                            </td>
                            <td class="p-3.5 text-right {filteredSizeTotals.debt < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-amber-700 dark:text-amber-300'}">
                                {formatRupiah(filteredSizeTotals.debt)}
                            </td>
                        </tr>
                    </tfoot>
                {/if}
            </table>
        </div>
    </div>

    <p class="mt-3 text-[11px] text-slate-400">
        * <strong>Sisa Qty</strong> = Masuk − Keluar, <strong>Sisa Bon</strong> = HPP Masuk − HPP Keluar (sama seperti <em>Detail Debt Konveksi</em>). Kolom <strong>Stok Fisik</strong> ditampilkan sebagai pembanding dari tabel <code>stocks</code>.
    </p>
</AdminLayout>
