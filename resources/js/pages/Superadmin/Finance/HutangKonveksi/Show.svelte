<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Pagination from '@/components/Pagination.svelte';
    import { router, Link } from '@inertiajs/svelte';
    import {
        ArrowLeft,
        ArrowDownLeft,
        ArrowUpRight,
        Factory,
        Users,
        Eye,
        Search,
        RotateCcw,
        Wallet,
    } from '@lucide/svelte';

    interface KonveksiInfo {
        id: number;
        name: string;
        color: string | null;
        contact: string | null;
        address: string | null;
    }

    interface SellerBreakdownRow {
        seller_id: number;
        route_key: string;
        seller_name: string;
        email: string | null;
        in_qty: number;
        in_value: number;
        out_qty: number;
        out_value: number;
        sisa_qty: number;
        total_debt: number;
    }

    interface StockInRow {
        id: number;
        date: string | null;
        invoice_number: string | null;
        warehouse_name: string | null;
        seller_name: string | null;
        product_name: string | null;
        sku: string | null;
        qty: number;
        unit_price: number;
        line_value: number;
    }

    interface StockOutRow {
        id: number;
        date: string | null;
        store_name: string | null;
        warehouse_name: string | null;
        seller_name: string | null;
        product_name: string | null;
        sku: string | null;
        qty: number;
        unit_price: number;
        line_value: number;
    }

    interface PaginationLink {
        url: string | null;
        label: string;
        active: boolean;
    }

    let {
        konveksi,
        stats = {
            total_in_qty: 0,
            total_in_value: 0,
            total_out_qty: 0,
            total_out_value: 0,
            sisa_qty: 0,
            net_debt: 0,
            active_sellers_count: 0,
        },
        sellerBreakdown = [],
        stockInItems,
        stockOutItems,
        filters = { search: '' },
    }: {
        konveksi: KonveksiInfo;
        stats?: {
            total_in_qty: number;
            total_in_value: number;
            total_out_qty: number;
            total_out_value: number;
            sisa_qty: number;
            net_debt: number;
            active_sellers_count: number;
        };
        sellerBreakdown?: SellerBreakdownRow[];
        stockInItems: { data: StockInRow[]; links: PaginationLink[] };
        stockOutItems: { data: StockOutRow[]; links: PaginationLink[] };
        filters?: { search?: string };
    } = $props();

    let search = $state(filters.search ?? '');
    let activeTab = $state<'in' | 'out'>('in');

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
        }).format(num || 0);
    }

    function formatNumber(num: number): string {
        return new Intl.NumberFormat('id-ID').format(num || 0);
    }

    function formatDate(dateStr: string | null): string {
        if (!dateStr) return '-';
        return new Date(dateStr).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    }

    function applyFilter() {
        const params: Record<string, string> = {};
        if (search) params.search = search;
        router.get(`/superadmin/finance/hutang-konveksi/${konveksi.id}`, params, {
            preserveState: true,
            replace: true,
        });
    }

    function resetFilter() {
        search = '';
        router.get(`/superadmin/finance/hutang-konveksi/${konveksi.id}`, {}, {
            preserveState: true,
            replace: true,
        });
    }

    function resolveBadgeStyle(color: string | null): string {
        const raw = (color ?? '').trim();
        if (!raw) {
            return 'background-color: #6366f11a; color: #4f46e5; border-color: #6366f140;';
        }
        if (/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(raw)) {
            return `background-color: ${raw}1a; color: ${raw}; border-color: ${raw}4d;`;
        }
        return `background-color: ${raw}; color: #ffffff; border-color: transparent;`;
    }
</script>

<AdminLayout
    title="Detail HPP Konveksi - {konveksi.name}"
    breadcrumbs={[
        { name: 'Keuangan' },
        { name: 'Hutang Konveksi', url: '/superadmin/finance/hutang-konveksi' },
        { name: konveksi.name },
    ]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <Link
                href="/superadmin/finance/hutang-konveksi"
                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-2.5 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shadow-xs"
            >
                <ArrowLeft class="h-5 w-5" />
            </Link>
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                        <Factory class="h-6 w-6 text-amber-500" />
                        {konveksi.name}
                    </h1>
                    {#if konveksi.color}
                        <span
                            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold"
                            style={resolveBadgeStyle(konveksi.color)}
                        >
                            {konveksi.name}
                        </span>
                    {/if}
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                    {konveksi.contact || 'Tanpa Kontak'}
                    {#if konveksi.address}
                        &middot; {konveksi.address}
                    {/if}
                </p>
            </div>
        </div>
    </div>

    <!-- Stat Cards -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800">
            <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">
                Total Barang Masuk (HPP)
            </span>
            <span class="text-xl font-bold text-sky-600 dark:text-sky-400 mt-1 block">
                {formatRupiah(stats.total_in_value)}
            </span>
            <span class="text-xs text-slate-400 mt-1 block">
                {formatNumber(stats.total_in_qty)} Pcs masuk
            </span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800">
            <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">
                Total Barang Keluar (HPP)
            </span>
            <span class="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 block">
                {formatRupiah(stats.total_out_value)}
            </span>
            <span class="text-xs text-slate-400 mt-1 block">
                {formatNumber(stats.total_out_qty)} Pcs keluar
            </span>
        </div>

        <div class="rounded-2xl bg-gradient-to-br from-rose-600 to-rose-700 p-5 text-white shadow-md">
            <span class="block text-xs font-semibold uppercase tracking-wider text-rose-100 flex items-center gap-1.5">
                <Wallet class="h-3.5 w-3.5" />
                Sisa Hutang / HPP Konveksi
            </span>
            <span class="text-xl font-black mt-1 block">
                {formatRupiah(stats.net_debt)}
            </span>
            <span class="text-xs text-rose-100/90 mt-1 block">
                Sisa {formatNumber(stats.sisa_qty)} Pcs
            </span>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 shadow-xs border border-slate-100 dark:border-slate-800">
            <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">
                Seller Aktif di Konveksi
            </span>
            <span class="text-2xl font-bold text-slate-800 dark:text-slate-100 mt-1 block">
                {formatNumber(stats.active_sellers_count)} Seller
            </span>
            <span class="text-xs text-slate-400 mt-1 block">
                Dari {formatNumber(sellerBreakdown.length)} seller terkait
            </span>
        </div>
    </div>

    <!-- Ringkasan per Seller -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-100 dark:border-slate-800 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
            <h2 class="text-base font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                <Users class="h-5 w-5 text-indigo-500" />
                Ringkasan per Seller di Konveksi Ini
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs sm:text-sm">
                <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase text-[11px] tracking-wider">
                    <tr>
                        <th class="px-5 py-3.5">Seller</th>
                        <th class="px-5 py-3.5 text-right">Barang Masuk</th>
                        <th class="px-5 py-3.5 text-right">Barang Keluar</th>
                        <th class="px-5 py-3.5 text-right">Sisa HPP / Hutang</th>
                        <th class="px-5 py-3.5 text-center w-24">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each sellerBreakdown as seller}
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800 dark:text-slate-100">{seller.seller_name}</div>
                                <div class="text-xs text-slate-400">{seller.email || '-'}</div>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="font-semibold text-sky-600 dark:text-sky-400">{formatRupiah(seller.in_value)}</div>
                                <div class="text-[11px] text-slate-400">{formatNumber(seller.in_qty)} Pcs</div>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="font-semibold text-emerald-600 dark:text-emerald-400">{formatRupiah(seller.out_value)}</div>
                                <div class="text-[11px] text-slate-400">{formatNumber(seller.out_qty)} Pcs</div>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class={seller.total_debt > 0 ? 'font-bold text-rose-600 dark:text-rose-400' : 'font-medium text-slate-400'}>
                                    {formatRupiah(seller.total_debt)}
                                </div>
                                <div class="text-[11px] text-slate-400">Sisa {formatNumber(seller.sisa_qty)} Pcs</div>
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                <Link
                                    href={`/superadmin/finance/seller-debt/${seller.route_key}`}
                                    class="inline-flex items-center gap-1 rounded-lg bg-slate-100 dark:bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-indigo-600 hover:text-white transition-colors"
                                >
                                    <Eye class="h-3.5 w-3.5" />
                                    Lihat
                                </Link>
                            </td>
                        </tr>
                    {:else}
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-slate-400">
                                Belum ada transaksi seller untuk konveksi ini.
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    </div>

    <!-- Daftar Item Transaksi (Tab Barang Masuk & Barang Keluar dengan Pagination) -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-100 dark:border-slate-800 overflow-hidden">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
            <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-800 p-1">
                <button
                    type="button"
                    onclick={() => (activeTab = 'in')}
                    class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer
                    {activeTab === 'in'
                        ? 'bg-white dark:bg-slate-900 text-sky-600 dark:text-sky-400 shadow-xs'
                        : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'}"
                >
                    <ArrowDownLeft class="h-4 w-4" />
                    Barang Masuk (Stock In)
                </button>
                <button
                    type="button"
                    onclick={() => (activeTab = 'out')}
                    class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer
                    {activeTab === 'out'
                        ? 'bg-white dark:bg-slate-900 text-emerald-600 dark:text-emerald-400 shadow-xs'
                        : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'}"
                >
                    <ArrowUpRight class="h-4 w-4" />
                    Barang Keluar (Stock Out)
                </button>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative w-full sm:w-64">
                    <Search class="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                    <input
                        type="text"
                        bind:value={search}
                        onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                        placeholder="Cari SKU, produk, invoice..."
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-9 pr-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                </div>
                {#if search}
                    <button
                        type="button"
                        onclick={resetFilter}
                        class="rounded-xl border border-slate-200 dark:border-slate-700 p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                        title="Reset pencarian"
                    >
                        <RotateCcw class="h-4 w-4" />
                    </button>
                {/if}
            </div>
        </div>

        {#if activeTab === 'in'}
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase">
                        <tr>
                            <th class="px-5 py-3">Tanggal & Invoice</th>
                            <th class="px-5 py-3">Gudang & Seller</th>
                            <th class="px-5 py-3">Produk & SKU</th>
                            <th class="px-5 py-3 text-center">Qty</th>
                            <th class="px-5 py-3 text-right">Harga Satuan</th>
                            <th class="px-5 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each stockInItems.data as item}
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30">
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="font-mono font-bold text-sky-600 dark:text-sky-400 block">{item.invoice_number || '-'}</span>
                                    <span class="text-[10px] text-slate-400">{formatDate(item.date)}</span>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="font-semibold text-slate-800 dark:text-slate-100 block">{item.warehouse_name || '-'}</span>
                                    <span class="text-[10px] text-slate-400">{item.seller_name || '-'}</span>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="font-bold text-slate-800 dark:text-slate-100 block">{item.product_name || '-'}</span>
                                    <span class="text-[10px] font-mono text-slate-400">{item.sku || '-'}</span>
                                </td>
                                <td class="px-5 py-3 text-center font-bold">{formatNumber(item.qty)} Pcs</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">{formatRupiah(item.unit_price)}</td>
                                <td class="px-5 py-3 text-right font-bold text-sky-600 dark:text-sky-400 whitespace-nowrap">
                                    {formatRupiah(item.line_value)}
                                </td>
                            </tr>
                        {:else}
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-400">
                                    Belum ada item barang masuk untuk konveksi ini.
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <Pagination links={stockInItems.links} />
        {:else}
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase">
                        <tr>
                            <th class="px-5 py-3">Tanggal</th>
                            <th class="px-5 py-3">Toko / Gudang & Seller</th>
                            <th class="px-5 py-3">Produk & SKU</th>
                            <th class="px-5 py-3 text-center">Qty</th>
                            <th class="px-5 py-3 text-right">Harga Satuan</th>
                            <th class="px-5 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each stockOutItems.data as item}
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30">
                                <td class="px-5 py-3 whitespace-nowrap font-medium">
                                    {formatDate(item.date)}
                                </td>
                                <td class="px-5 py-3">
                                    <span class="font-semibold text-slate-800 dark:text-slate-100 block">
                                        {item.store_name || item.warehouse_name || '-'}
                                    </span>
                                    <span class="text-[10px] text-slate-400">{item.seller_name || '-'}</span>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="font-bold text-slate-800 dark:text-slate-100 block">{item.product_name || '-'}</span>
                                    <span class="text-[10px] font-mono text-slate-400">{item.sku || '-'}</span>
                                </td>
                                <td class="px-5 py-3 text-center font-bold">{formatNumber(item.qty)} Pcs</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">{formatRupiah(item.unit_price)}</td>
                                <td class="px-5 py-3 text-right font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                    {formatRupiah(item.line_value)}
                                </td>
                            </tr>
                        {:else}
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-400">
                                    Belum ada item barang keluar untuk konveksi ini.
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <Pagination links={stockOutItems.links} />
        {/if}
    </div>
</AdminLayout>
