<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { Link } from '@inertiajs/svelte';
    import {
        BarChart3,
        Eye,
        Factory,
        Users,
        Wallet,
        Trophy,
    } from '@lucide/svelte';

    interface SellerRankRow {
        id: number;
        route_key: string;
        seller_name: string;
        email: string | null;
        total_in: number;
        total_out: number;
        total_debt: number;
    }

    interface KonveksiSummaryRow {
        id: number;
        name: string;
        color: string | null;
        contact: string | null;
        total_in: number;
        total_out: number;
        total_debt: number;
    }

    let {
        sellerRanking = [],
        konveksiSummary = [],
        stats = {
            total_piutang: 0,
            active_sellers_count: 0,
            total_sellers_count: 0,
            active_konveksi_count: 0,
        },
    }: {
        sellerRanking?: SellerRankRow[];
        konveksiSummary?: KonveksiSummaryRow[];
        stats?: {
            total_piutang: number;
            active_sellers_count: number;
            total_sellers_count: number;
            active_konveksi_count: number;
        };
    } = $props();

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

    function resolveDotColor(color: string | null): string {
        const raw = (color ?? '').trim();
        if (!raw) return '#6366f1';
        return raw;
    }
</script>

<AdminLayout
    title="Ringkasan Hutang Seller"
    breadcrumbs={[{ name: 'Keuangan' }, { name: 'Hutang Konveksi' }]}
>
    <!-- Header Halaman -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight">
                Ringkasan Hutang Seller
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Piutang neto: subtotal barang masuk − subtotal barang keluar
            </p>
        </div>

        <Link
            href="/superadmin/finance/seller-debt/chart"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/25 hover:bg-indigo-700 transition-colors"
        >
            <BarChart3 class="h-4 w-4" />
            Lihat Grafik
        </Link>
    </div>

    <!-- 3 Kartu Statistik (Grid 3 Kolom Responsif) -->
    <div class="mb-8 grid grid-cols-1 md:grid-cols-3 gap-5">
        <!-- 1. Total Seluruh Piutang (Merah / Danger) -->
        <div class="rounded-2xl bg-gradient-to-br from-rose-600 to-rose-700 p-6 text-white shadow-md shadow-rose-600/20">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="block text-xs font-semibold uppercase tracking-wider text-rose-100">
                        Total Seluruh Piutang
                    </span>
                    <span class="mt-2 block text-2xl sm:text-3xl font-black tracking-tight">
                        {formatRupiah(stats.total_piutang)}
                    </span>
                    <span class="mt-2 inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-medium text-rose-50">
                        {formatNumber(stats.active_sellers_count)} seller aktif (hutang &gt; 0)
                    </span>
                </div>
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/15">
                    <Wallet class="h-6 w-6 text-white" />
                </div>
            </div>
        </div>

        <!-- 2. Total Seller (Biru / Primary) -->
        <div class="rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-700 p-6 text-white shadow-md shadow-blue-600/20">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="block text-xs font-semibold uppercase tracking-wider text-blue-100">
                        Total Seller
                    </span>
                    <span class="mt-2 block text-2xl sm:text-3xl font-black tracking-tight">
                        {formatNumber(stats.total_sellers_count)}
                    </span>
                    <span class="mt-2 block text-xs text-blue-100/90">
                        Seluruh mitra seller terdaftar
                    </span>
                </div>
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/15">
                    <Users class="h-6 w-6 text-white" />
                </div>
            </div>
        </div>

        <!-- 3. Konveksi Aktif (Kuning / Warning) -->
        <div class="rounded-2xl bg-gradient-to-br from-amber-500 to-amber-600 p-6 text-white shadow-md shadow-amber-500/20">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="block text-xs font-semibold uppercase tracking-wider text-amber-100">
                        Konveksi Aktif
                    </span>
                    <span class="mt-2 block text-2xl sm:text-3xl font-black tracking-tight">
                        {formatNumber(stats.active_konveksi_count)}
                    </span>
                    <span class="mt-2 block text-xs text-amber-50/90">
                        Konveksi dengan hutang / HPP &gt; 0
                    </span>
                </div>
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/15">
                    <Factory class="h-6 w-6 text-white" />
                </div>
            </div>
        </div>
    </div>

    <!-- 2 Tabel Utama Berdampingan (7:5 di Desktop) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Kiri (7 kolom): Ranking Hutang Seller -->
        <div class="lg:col-span-7 rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-100 dark:border-slate-800 overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-2.5">
                    <Trophy class="h-5 w-5 text-rose-500" />
                    <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                        Ranking Hutang Seller
                    </h2>
                </div>
                <span class="inline-flex items-center rounded-full bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 px-3 py-1 text-xs font-bold text-rose-600 dark:text-rose-300">
                    {formatNumber(stats.active_sellers_count)} Aktif
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase text-[11px] tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5 w-12 text-center">#</th>
                            <th class="px-5 py-3.5">Seller</th>
                            <th class="px-5 py-3.5 text-right">Total Hutang</th>
                            <th class="px-5 py-3.5 text-center w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each sellerRanking as seller, index}
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="px-5 py-3.5 text-center">
                                    <span
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold
                                        {index === 0
                                            ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300'
                                            : index === 1
                                              ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
                                              : index === 2
                                                ? 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300'
                                                : 'text-slate-400'}"
                                    >
                                        {index + 1}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="font-bold text-slate-800 dark:text-slate-100">
                                        {seller.seller_name}
                                    </div>
                                    <div class="text-xs text-slate-400">
                                        {seller.email || '-'}
                                    </div>
                                </td>
                                <td
                                    class="px-5 py-3.5 text-right whitespace-nowrap
                                    {seller.total_debt > 0
                                        ? 'font-bold text-rose-600 dark:text-rose-400'
                                        : 'font-medium text-slate-400 dark:text-slate-500'}"
                                >
                                    {formatRupiah(seller.total_debt)}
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
                                <td colspan="4" class="px-6 py-12 text-center text-slate-400">
                                    Belum ada data seller terdaftar.
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Kanan (5 kolom): HPP per Konveksi -->
        <div class="lg:col-span-5 rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-100 dark:border-slate-800 overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-2.5">
                    <Factory class="h-5 w-5 text-amber-500" />
                    <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                        HPP per Konveksi
                    </h2>
                </div>
                <span class="inline-flex items-center rounded-full bg-amber-50 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800 px-3 py-1 text-xs font-bold text-amber-700 dark:text-amber-300">
                    {formatNumber(stats.active_konveksi_count)} Aktif
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase text-[11px] tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5">Konveksi</th>
                            <th class="px-5 py-3.5 text-right">Total HPP</th>
                            <th class="px-5 py-3.5 text-center w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each konveksiSummary as konveksi}
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="px-5 py-3.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-bold"
                                        style={resolveBadgeStyle(konveksi.color)}
                                    >
                                        <span
                                            class="h-2 w-2 rounded-full shrink-0"
                                            style="background-color: {resolveDotColor(konveksi.color)};"
                                        ></span>
                                        {konveksi.name}
                                    </span>
                                </td>
                                <td
                                    class="px-5 py-3.5 text-right whitespace-nowrap
                                    {konveksi.total_debt > 0
                                        ? 'font-bold text-rose-600 dark:text-rose-400'
                                        : 'font-medium text-slate-400 dark:text-slate-500'}"
                                >
                                    {formatRupiah(konveksi.total_debt)}
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <Link
                                        href={`/superadmin/finance/hutang-konveksi/${konveksi.id}`}
                                        class="inline-flex items-center gap-1 rounded-lg bg-slate-100 dark:bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-amber-600 hover:text-white transition-colors"
                                    >
                                        <Eye class="h-3.5 w-3.5" />
                                        Lihat
                                    </Link>
                                </td>
                            </tr>
                        {:else}
                            <tr>
                                <td colspan="3" class="px-6 py-12 text-center text-slate-400">
                                    Belum ada data konveksi terdaftar.
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</AdminLayout>
