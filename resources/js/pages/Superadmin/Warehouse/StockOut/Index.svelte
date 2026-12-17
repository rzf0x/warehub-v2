<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import { router, Link } from '@inertiajs/svelte';
    import { 
        ArrowUpRight, Search, Plus, Trash2, Printer, BarChart3, Calculator, 
        FileText, Store, Package, DollarSign, Wallet, Sparkles, User, Calendar,
        Edit2, Shirt, Eye, Coins
    } from '@lucide/svelte';

    interface Item {
        id: number;
        product_variant?: {
            sku: string;
            size: string;
            color: string;
            product?: { product_name: string; seller?: { id: number; name: string } };
        };
        qty: number;
        price: number;
        selling_price: number;
    }

    interface StockOutRecord {
        id: number;
        detail_key?: string;
        resi_summary?: string;
        date: string;
        note: string | null;
        total_amount?: number;
        total_selling_price: number;
        bruto?: number;
        gmv_ads?: number;
        items_sum_qty?: number;
        applied_konfirmasi_count?: number;
        applied_selisih_profit?: number;
        warehouse?: { id: number; name: string };
        store?: {
            id: number;
            store_name: string;
            marketplace?: string | null;
            seller?: { id: number; seller_name?: string; name?: string };
        };
        period?: { id: number; name: string };
        user?: { id: number; name: string };
        items?: Item[];
    }

    let {
        stockOuts = [],
        warehouses = [],
        stores = [],
        periods = [],
        users = [],
        metrics = { total_qty: 0, total_hpp: 0, total_bruto: 0, total_gmv_ads: 0, penjualan_bersih: 0, estimasi_keuntungan: 0 },
        filters = { search: '', warehouse_id: '', store_id: '', period_id: '', user_id: '' },
    }: {
        stockOuts: StockOutRecord[];
        warehouses?: Array<{ id: number; name: string }>;
        stores?: Array<{ id: number; store_name: string }>;
        periods?: Array<{ id: number; name: string; is_active?: boolean; is_public?: boolean }>;
        users?: Array<{ id: number; name: string }>;
        metrics?: {
            total_qty: number;
            total_hpp: number;
            total_bruto: number;
            total_gmv_ads?: number;
            penjualan_bersih: number;
            estimasi_keuntungan: number;
        };
        filters?: { search?: string; warehouse_id?: string; store_id?: string; period_id?: string; user_id?: string };
    } = $props();

    let search = $state(filters.search ?? '');
    let warehouseId = $state(filters.warehouse_id ?? '');
    let storeId = $state(filters.store_id ?? '');
    let periodId = $state(String(filters.period_id ?? ''));
    let userId = $state(filters.user_id ?? '');

    let exportPeriodParam = $derived(periodId === 'all' ? '' : periodId);
    let selectedPeriodName = $derived(
        periodId === 'all' || !periodId
            ? 'Semua Periode'
            : (periods.find((p) => String(p.id) === String(periodId))?.name ?? 'Periode Terpilih')
    );

    let isConfirmDeleteOpen = $state(false);
    let selectedRecord = $state<StockOutRecord | null>(null);

    function applyFilter() {
        router.get(
            '/superadmin/warehouse/stock-out', 
            { search, warehouse_id: warehouseId, store_id: storeId, period_id: periodId, user_id: userId }, 
            { preserveState: true, replace: true }
        );
    }

    function openDeleteModal(rec: StockOutRecord) {
        selectedRecord = rec;
        isConfirmDeleteOpen = true;
    }

    function submitDelete() {
        if (!selectedRecord) return;
        router.delete(`/superadmin/warehouse/stock-out/${selectedRecord.id}`, {
            onSuccess: () => {
                isConfirmDeleteOpen = false;
            },
        });
    }

    function formatRupiah(num: number) {
        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(num || 0);
    }

    function formatDate(dateStr: string) {
        if (!dateStr) return '-';
        try {
            const clean = String(dateStr).split('T')[0];
            const parts = clean.split('-');
            if (parts.length === 3) {
                const [year, month, day] = parts;
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                const monthName = months[parseInt(month, 10) - 1] || month;
                return `${day} ${monthName} ${year}`;
            }
            return clean;
        } catch (e) {
            return dateStr;
        }
    }

    function getItemTotalQty(rec: StockOutRecord) {
        if (rec.items_sum_qty !== undefined && rec.items_sum_qty !== null) {
            return Number(rec.items_sum_qty);
        }
        return rec.items?.reduce((acc, i) => acc + (i.qty || 0), 0) || 0;
    }

    function getItemTotalHpp(rec: StockOutRecord) {
        if (rec.total_amount && Number(rec.total_amount) > 0) return Number(rec.total_amount);
        return rec.items?.reduce((acc, i) => acc + ((i.qty || 0) * (i.price || 0)), 0) || 0;
    }

    function getItemTotalBruto(rec: StockOutRecord) {
        if (rec.bruto && Number(rec.bruto) > 0) return Number(rec.bruto);
        return Number(rec.total_selling_price || 0);
    }

    function getItemGmvAds(rec: StockOutRecord) {
        return Number(rec.gmv_ads || 0);
    }

    function getMarketplaceInfo(rec: StockOutRecord) {
        const raw = String(rec.store?.marketplace ?? '').trim();
        const key = raw.toLowerCase();
        const storeName = rec.store?.store_name || '-';

        if (key.includes('shopee')) {
            return {
                label: 'Shopee',
                badgeClass: 'bg-orange-100 text-orange-700 border-orange-200 dark:bg-orange-950/60 dark:text-orange-300 dark:border-orange-900/60',
                storeName,
            };
        }
        if (key.includes('tiktok')) {
            return {
                label: 'TikTok Shop',
                badgeClass: 'bg-slate-900 text-white border-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:border-slate-200',
                storeName,
            };
        }
        if (key.includes('tokopedia')) {
            return {
                label: 'Tokopedia',
                badgeClass: 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-900/60',
                storeName,
            };
        }
        if (key.includes('lazada')) {
            return {
                label: 'Lazada',
                badgeClass: 'bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-900/60',
                storeName,
            };
        }
        return {
            label: raw ? raw.toUpperCase() : 'Offline / Lainnya',
            badgeClass: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
            storeName,
        };
    }

    function getItemPenjualanBersih(rec: StockOutRecord) {
        return Number(rec.total_selling_price || 0);
    }

    function getSellerName(rec: StockOutRecord) {
        if (rec.store?.seller?.seller_name) return rec.store.seller.seller_name;
        if (rec.store?.seller?.name) return rec.store.seller.name;
        if (rec.items && rec.items.length > 0 && (rec.items[0].product_variant?.product?.seller as any)?.seller_name) {
            return (rec.items[0].product_variant?.product?.seller as any).seller_name;
        }
        if (rec.items && rec.items.length > 0 && rec.items[0].product_variant?.product?.seller?.name) {
            return rec.items[0].product_variant.product.seller.name;
        }
        if (rec.store?.store_name) return rec.store.store_name;
        return '-';
    }
</script>

<AdminLayout title="Pengeluaran Barang (Stock Out)" breadcrumbs={[{ name: 'Mutasi Stok' }, { name: 'Pengeluaran (Stock Out)' }]}>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <ArrowUpRight class="h-7 w-7 text-rose-500" />
                Pengeluaran Barang (Stock Out / Penjualan)
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Pencatatan pengeluaran barang persediaan berdasarkan resi & toko marketplace</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Link
                href={`/superadmin/warehouse/stock-out/baju-celana?period_id=${exportPeriodParam}&warehouse_id=${warehouseId}&store_id=${storeId}&user_id=${userId}&search=${encodeURIComponent(search)}`}
                class="inline-flex items-center gap-2 rounded-xl border border-blue-200 dark:border-blue-900/60 bg-blue-50/80 dark:bg-blue-950/40 px-3 py-2 text-xs font-semibold text-blue-700 dark:text-blue-300 hover:bg-blue-100 dark:hover:bg-blue-900/60 transition-colors shadow-xs"
            >
                <Shirt class="h-4 w-4 text-blue-600 dark:text-blue-400" />
                Pemisahan Baju & Celana
            </Link>

            <Link
                href="/superadmin/warehouse/stock-out/chart"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
            >
                <BarChart3 class="h-4 w-4 text-indigo-500" />
                Visualisasi Omset
            </Link>

            <Link
                href="/superadmin/warehouse/stock-out/settlement"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
            >
                <Calculator class="h-4 w-4 text-emerald-500" />
                Analisis Toko
            </Link>

            <Link
                href={`/superadmin/warehouse/stock-out/estimasi-gaji?period_id=${periodId}&warehouse_id=${warehouseId}&store_id=${storeId}&user_id=${userId}&search=${encodeURIComponent(search)}`}
                class="inline-flex items-center gap-2 rounded-xl border border-violet-200 dark:border-violet-900/60 bg-violet-50/80 dark:bg-violet-950/40 px-3.5 py-2 text-xs font-semibold text-violet-700 dark:text-violet-300 hover:bg-violet-100 dark:hover:bg-violet-900/60 transition-colors shadow-xs"
            >
                <Coins class="h-4 w-4 text-violet-600 dark:text-violet-400" />
                Estimasi Gaji
            </Link>

            <a
                href={`/superadmin/warehouse/stock-out/summary/pdf?period_id=${exportPeriodParam}&warehouse_id=${warehouseId}&store_id=${storeId}&user_id=${userId}&search=${encodeURIComponent(search)}`}
                target="_blank"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
            >
                <Printer class="h-4 w-4 text-slate-500" />
                PDF Summary
            </a>

            <Link
                href="/superadmin/warehouse/stock-out/create"
                class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-rose-600/30 hover:bg-rose-700 transition-colors"
            >
                <Plus class="h-4 w-4" />
                Catat Stock Out
            </Link>
        </div>
    </div>

    <!-- KPI Metrics Summary Cards -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <!-- 1. Total Qty -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Total Qty</span>
                <div class="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/50 text-rose-500">
                    <Package class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-slate-800 dark:text-slate-100">
                {metrics.total_qty.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">pcs</span>
            </div>
            <div class="text-[11px] text-slate-400">Total unit barang keluar</div>
        </div>

        <!-- 2. Total HPP -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Total HPP</span>
                <div class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                    <DollarSign class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-slate-800 dark:text-slate-100 truncate">
                {formatRupiah(metrics.total_hpp)}
            </div>
            <div class="text-[11px] text-slate-400">Modal HPP stok keluar</div>
        </div>

        <!-- 3. Total Bruto -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Total Bruto</span>
                <div class="p-2 rounded-xl bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500">
                    <BarChart3 class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-cyan-600 dark:text-cyan-400 truncate">
                {formatRupiah(metrics.total_bruto)}
            </div>
            <div class="text-[11px] text-slate-400">
                GMV / Ads: <span class="font-semibold text-amber-600 dark:text-amber-400">{formatRupiah(metrics.total_gmv_ads ?? 0)}</span>
            </div>
        </div>

        <!-- 4. Penjualan Bersih -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Penjualan Bersih</span>
                <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500">
                    <Wallet class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400 truncate">
                {formatRupiah(metrics.penjualan_bersih)}
            </div>
            <div class="text-[11px] text-slate-400">Omset penjualan terdata</div>
        </div>

        <!-- 5. Estimasi Keuntungan -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Estimasi Profit</span>
                <div class="p-2 rounded-xl bg-violet-50 dark:bg-violet-950/50 text-violet-500">
                    <Sparkles class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-violet-600 dark:text-violet-400 truncate">
                {formatRupiah(metrics.estimasi_keuntungan)}
            </div>
            <div class="text-[11px] text-slate-400">Profit = Penjualan Bersih - HPP</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-4 shadow-xs border border-slate-200 dark:border-slate-800 flex flex-col md:flex-row flex-wrap items-center gap-3">
        <!-- Period filter (Primary — replaces pagination) -->
        <div class="w-full sm:w-auto flex-1 min-w-[180px] relative">
            <Calendar class="absolute left-3 top-2.5 h-3.5 w-3.5 text-rose-500 pointer-events-none" />
            <select
                bind:value={periodId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-rose-200 dark:border-rose-900/60 bg-rose-50/60 dark:bg-rose-950/30 pl-8 pr-3 py-2 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-rose-500"
            >
                {#each periods as p}
                    <option value={String(p.id)}>
                        {p.name}{p.is_active || p.is_public ? ' (Aktif)' : ''}
                    </option>
                {/each}
                <option value="all">Semua Periode</option>
            </select>
        </div>

        <!-- Warehouse filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[150px]">
            <select
                bind:value={warehouseId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-rose-500"
            >
                <option value="">Semua Gudang</option>
                {#each warehouses as w}
                    <option value={w.id}>{w.name}</option>
                {/each}
            </select>
        </div>

        <!-- Store filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[150px]">
            <select
                bind:value={storeId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-rose-500"
            >
                <option value="">Semua Toko Marketplace</option>
                {#each stores as st}
                    <option value={st.id}>{st.store_name}</option>
                {/each}
            </select>
        </div>

        <!-- User / Admin filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[150px]">
            <select
                bind:value={userId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-rose-500"
            >
                <option value="">Semua Admin / User</option>
                {#each users as u}
                    <option value={u.id}>{u.name}</option>
                {/each}
            </select>
        </div>

        <!-- Search -->
        <div class="relative w-full sm:w-auto flex-1 min-w-[180px]">
            <Search class="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
            <input
                type="text"
                bind:value={search}
                onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                placeholder="Cari resi / catatan..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-8 pr-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
            />
        </div>
    </div>

    <!-- Data Table (Exact User-Requested Columns) -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-200 dark:border-slate-800 overflow-hidden mb-6">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                <thead class="bg-slate-50 dark:bg-slate-800/50 uppercase font-semibold text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="px-4 py-3.5">Admin</th>
                        <th class="px-4 py-3.5">Seller</th>
                        <th class="px-4 py-3.5">Marketplace</th>
                        <th class="px-4 py-3.5">QTY Keluar</th>
                        <th class="px-4 py-3.5">HPP (Modal)</th>
                        <th class="px-4 py-3.5">Bruto</th>
                        <th class="px-4 py-3.5">Penggunaan GMV</th>
                        <th class="px-4 py-3.5">Penghasilan Bersih</th>
                        <th class="px-4 py-3.5">Est. Untung</th>
                        <th class="px-4 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each stockOuts as item}
                        {@const rowQty = getItemTotalQty(item)}
                        {@const rowHpp = getItemTotalHpp(item)}
                        {@const rowBruto = getItemTotalBruto(item)}
                        {@const rowGmvAds = getItemGmvAds(item)}
                        {@const rowGmvPct = rowBruto > 0 && rowGmvAds > 0 ? ((rowGmvAds / rowBruto) * 100).toFixed(1) : null}
                        {@const rowBersih = getItemPenjualanBersih(item)}
                        {@const rowUntung = rowBersih - rowHpp}
                        {@const mpInfo = getMarketplaceInfo(item)}
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors">
                            <!-- 1. Admin -->
                            <td class="px-4 py-3.5 text-xs text-slate-600 dark:text-slate-300 font-medium whitespace-nowrap">{item.user?.name ?? '-'}</td>
                            
                            <!-- 2. Seller -->
                            <td class="px-4 py-3.5 text-xs font-semibold text-slate-800 dark:text-slate-200">
                                <div>{getSellerName(item)}</div>
                                {#if (item.applied_konfirmasi_count ?? 0) > 0}
                                    {@const delta = Number(item.applied_selisih_profit ?? 0)}
                                    <div class="mt-1 inline-flex flex-wrap items-center gap-1 rounded-md bg-violet-100 px-1.5 py-0.5 text-[10px] font-bold text-violet-700 dark:bg-violet-950/60 dark:text-violet-300">
                                        <span>Dikonfirmasi ({item.applied_konfirmasi_count})</span>
                                        <span class={delta > 0 ? 'text-emerald-600 dark:text-emerald-400' : delta < 0 ? 'text-rose-600 dark:text-rose-400' : ''}>
                                            {delta > 0 ? `+${formatRupiah(delta)}` : formatRupiah(delta)}
                                        </span>
                                    </div>
                                {/if}
                            </td>

                            <!-- 3. Marketplace -->
                            <td class="px-4 py-3.5 text-xs whitespace-nowrap">
                                <span class={`inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide ${mpInfo.badgeClass}`}>
                                    {mpInfo.label}
                                </span>
                                {#if mpInfo.storeName && mpInfo.storeName !== '-'}
                                    <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[160px]" title={mpInfo.storeName}>
                                        {mpInfo.storeName}
                                    </div>
                                {/if}
                            </td>
                            
                            <!-- 4. QTY Keluar -->
                            <td class="px-4 py-3.5 text-xs font-extrabold text-rose-600 dark:text-rose-400 whitespace-nowrap">-{rowQty.toLocaleString('id-ID')} pcs</td>
                            
                            <!-- 5. HPP (Modal) -->
                            <td class="px-4 py-3.5 text-xs font-semibold text-slate-700 dark:text-slate-300 whitespace-nowrap">{formatRupiah(rowHpp)}</td>
                            
                            <!-- 6. Bruto -->
                            <td class="px-4 py-3.5 text-xs font-semibold text-cyan-600 dark:text-cyan-400 whitespace-nowrap">{formatRupiah(rowBruto)}</td>

                            <!-- 7. Penggunaan GMV -->
                            <td class="px-4 py-3.5 text-xs whitespace-nowrap">
                                <div class="font-semibold {rowGmvAds > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500'}">
                                    {formatRupiah(rowGmvAds)}
                                </div>
                                {#if rowGmvPct}
                                    <div class="text-[10px] text-slate-400">{rowGmvPct}% dari Bruto</div>
                                {/if}
                            </td>
                            
                            <!-- 8. Penghasilan Bersih -->
                            <td class="px-4 py-3.5 text-xs font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">{formatRupiah(rowBersih)}</td>
                            
                            <!-- 9. Est. Untung -->
                            <td class="px-4 py-3.5 text-xs font-bold text-violet-600 dark:text-violet-400 whitespace-nowrap">{formatRupiah(rowUntung)}</td>
                            
                            <!-- 10. Aksi -->
                            <td class="px-4 py-3.5 text-right space-x-1 whitespace-nowrap">
                                <Link
                                    href={`/superadmin/warehouse/stock-out/${item.detail_key ?? item.id}`}
                                    class="inline-flex items-center gap-1 rounded-lg p-2 text-cyan-600 hover:bg-cyan-50 dark:hover:bg-cyan-950/50 transition-colors"
                                    title="Lihat Detail Barang Keluar"
                                >
                                    <Eye class="h-4 w-4" />
                                </Link>
                                <a
                                    href={`/superadmin/warehouse/stock-out/${item.id}/pdf`}
                                    target="_blank"
                                    class="inline-flex items-center gap-1 rounded-lg p-2 text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                    title="Cetak Surat Jalan PDF"
                                >
                                    <FileText class="h-4 w-4" />
                                </a>
                                <Link
                                    href={`/superadmin/warehouse/stock-out/${item.id}/edit`}
                                    class="inline-flex items-center gap-1 rounded-lg p-2 text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-950/50 transition-colors"
                                    title="Edit Transaksi Stok Keluar"
                                >
                                    <Edit2 class="h-4 w-4" />
                                </Link>
                                <button
                                    onclick={() => openDeleteModal(item)}
                                    class="inline-flex items-center gap-1 rounded-lg p-2 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                    title="Batalkan Stock Out"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    {:else}
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-slate-400">Belum ada transaksi pengeluaran barang.</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 bg-slate-50/70 dark:bg-slate-800/40 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
            <span>
                Menampilkan <strong class="text-slate-700 dark:text-slate-200">{stockOuts.length.toLocaleString('id-ID')}</strong> transaksi pada <strong class="text-rose-600 dark:text-rose-400">{selectedPeriodName}</strong>
            </span>
            <span class="text-[11px] text-slate-400">Ganti dropdown periode di atas untuk melihat periode lainnya</span>
        </div>
    </div>

    <!-- Delete Confirm -->
    <ConfirmDialog
        show={isConfirmDeleteOpen}
        title="Batalkan Pengeluaran Barang"
        message={`Apakah Anda yakin ingin membatalkan transaksi pengeluaran #${selectedRecord?.id ?? ''} (${selectedRecord?.store?.store_name ?? 'Stock Out'})? Kuantitas stok fisik di gudang akan dikembalikan.`}
        confirmText="Batalkan Transaksi"
        onconfirm={submitDelete}
        oncancel={() => isConfirmDeleteOpen = false}
    />
</AdminLayout>
