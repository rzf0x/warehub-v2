<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { router, Link } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import {
        ArrowLeft,
        Coins,
        Search,
        Calendar,
        Package,
        DollarSign,
        Wallet,
        Sparkles,
        Save,
        CheckCircle2,
        ChevronDown,
        ChevronRight,
        Eye,
        Megaphone,
        Briefcase,
        UserCheck,
        Info,
        AlertCircle,
        Layers,
        List
    } from '@lucide/svelte';

    interface StoreBadge {
        store_name: string;
        marketplace: string | null;
    }

    interface StockOutRow {
        id: number;
        detail_key: string;
        date: string | null;
        note: string | null;
        admin_name: string;
        seller_id: number | null;
        seller_key: string;
        seller_name: string;
        store_name: string;
        marketplace: string | null;
        period_name: string;
        warehouse_name: string;
        qty: number;
        hpp: number;
        bruto: number;
        gmv_ads: number;
        penghasilan_bersih: number;
        est_untung_kotor: number;
        applied_konfirmasi_count: number;
        applied_selisih_profit: number;
    }

    interface MitraSummary {
        seller_key: string;
        seller_id: number | null;
        seller_name: string;
        transaction_count: number;
        admins: string[];
        stores: StoreBadge[];
        total_qty: number;
        total_hpp: number;
        total_bruto: number;
        total_gmv_ads: number;
        penghasilan_bersih: number;
        est_untung_kotor: number;
        applied_konfirmasi_count: number;
        applied_selisih_profit: number;
        ads_expense: number;
        operational_atk_expense: number;
        assistant_percent: number;
        assistant_salary: number;
        total_deductions: number;
        est_profit_bersih: number;
        note: string;
        is_saved: boolean;
        updated_at: string | null;
        updated_by_name: string | null;
        rows: StockOutRow[];
    }

    interface DeductionDraft {
        ads_expense: number;
        operational_atk_expense: number;
        assistant_percent_raw: string;
        assistant_percent: number;
        note: string;
    }

    let {
        stockOuts = [],
        mitraSummaries = [],
        periods = [],
        warehouses = [],
        stores = [],
        sellers = [],
        users = [],
        canPersist = true,
        metrics = {
            total_mitra: 0,
            total_transactions: 0,
            total_qty: 0,
            total_hpp: 0,
            total_bruto: 0,
            total_gmv_ads: 0,
            penghasilan_bersih: 0,
            est_untung_kotor: 0,
            total_ads_expense: 0,
            total_atk_expense: 0,
            total_assistant_salary: 0,
            total_deductions: 0,
            est_profit_bersih: 0,
        },
        filters = {
            search: '',
            warehouse_id: '',
            store_id: '',
            seller_id: '',
            period_id: '',
            user_id: '',
        },
    }: {
        stockOuts: StockOutRow[];
        mitraSummaries: MitraSummary[];
        periods?: Array<{ id: number; name: string; is_active?: boolean; is_public?: boolean }>;
        warehouses?: Array<{ id: number; name: string }>;
        stores?: Array<{ id: number; store_name: string }>;
        sellers?: Array<{ id: number; seller_name: string }>;
        users?: Array<{ id: number; name: string }>;
        canPersist?: boolean;
        metrics?: {
            total_mitra: number;
            total_transactions: number;
            total_qty: number;
            total_hpp: number;
            total_bruto: number;
            total_gmv_ads: number;
            penghasilan_bersih: number;
            est_untung_kotor: number;
            total_ads_expense: number;
            total_atk_expense: number;
            total_assistant_salary: number;
            total_deductions: number;
            est_profit_bersih: number;
        };
        filters?: {
            search?: string;
            warehouse_id?: string | number | null;
            store_id?: string | number | null;
            seller_id?: string | number | null;
            period_id?: string | number | null;
            user_id?: string | number | null;
        };
    } = $props();

    let search = $state('');
    let warehouseId = $state('');
    let storeId = $state('');
    let sellerId = $state('');
    let periodId = $state('');
    let userId = $state('');

    let drafts = $state<Record<string, DeductionDraft>>({});
    let expandedMitra = $state<Record<string, boolean>>({});
    let activeTab = $state<'mitra' | 'transactions'>('mitra');
    let isSavingAll = $state(false);
    let savingSellerKey = $state<string | null>(null);

    function formatPercentRaw(num: number): string {
        if (!num || Number(num) === 0) return '';
        return Number(num).toString();
    }

    // Sync local editable drafts whenever mitraSummaries props arrive or reload
    $effect(() => {
        search = String(filters.search ?? '');
        warehouseId = String(filters.warehouse_id ?? '');
        storeId = String(filters.store_id ?? '');
        sellerId = String(filters.seller_id ?? '');
        periodId = String(filters.period_id ?? '');
        userId = String(filters.user_id ?? '');

        const nextDrafts: Record<string, DeductionDraft> = {};
        for (const m of mitraSummaries) {
            nextDrafts[m.seller_key] = {
                ads_expense: Number(m.ads_expense || 0),
                operational_atk_expense: Number(m.operational_atk_expense || 0),
                assistant_percent_raw: formatPercentRaw(Number(m.assistant_percent || 0)),
                assistant_percent: Number(m.assistant_percent || 0),
                note: m.note ?? '',
            };
        }
        drafts = nextDrafts;
    });

    let selectedPeriodName = $derived(
        periodId === 'all' || !periodId
            ? 'Semua Periode'
            : (periods.find((p) => String(p.id) === String(periodId))?.name ?? 'Periode Terpilih')
    );

    let hasPartialSubFilter = $derived(
        Boolean(warehouseId || storeId || userId || search.trim())
    );

    function getDraft(m: MitraSummary): DeductionDraft {
        return drafts[m.seller_key] ?? {
            ads_expense: Number(m.ads_expense || 0),
            operational_atk_expense: Number(m.operational_atk_expense || 0),
            assistant_percent_raw: formatPercentRaw(Number(m.assistant_percent || 0)),
            assistant_percent: Number(m.assistant_percent || 0),
            note: m.note ?? '',
        };
    }

    function calcMitraNumbers(m: MitraSummary) {
        const d = getDraft(m);
        const ads = Math.max(0, Number(d.ads_expense || 0));
        const atk = Math.max(0, Number(d.operational_atk_expense || 0));
        const pct = Math.min(100, Math.max(0, Number(d.assistant_percent || 0)));
        // Rumus: Gaji Asisten = % x Total Penghasilan Bersih (Omset Penarikan) 1 Mitra
        const assistantSalary = Math.round(m.penghasilan_bersih * (pct / 100));
        const totalDeductions = ads + atk + assistantSalary;
        const netProfit = m.est_untung_kotor - totalDeductions;

        const isDirty =
            Math.round(ads) !== Math.round(Number(m.ads_expense || 0)) ||
            Math.round(atk) !== Math.round(Number(m.operational_atk_expense || 0)) ||
            Math.abs(pct - Number(m.assistant_percent || 0)) > 0.0001 ||
            (d.note ?? '').trim() !== (m.note ?? '').trim();

        return {
            ads,
            atk,
            pct,
            assistantSalary,
            totalDeductions,
            netProfit,
            isDirty,
        };
    }

    let liveTotals = $derived.by(() => {
        let totalAds = 0;
        let totalAtk = 0;
        let totalAssistant = 0;
        let totalDeductions = 0;
        let totalNetProfit = 0;
        let dirtyCount = 0;

        for (const m of mitraSummaries) {
            const c = calcMitraNumbers(m);
            totalAds += c.ads;
            totalAtk += c.atk;
            totalAssistant += c.assistantSalary;
            totalDeductions += c.totalDeductions;
            totalNetProfit += c.netProfit;
            if (c.isDirty) dirtyCount++;
        }

        return {
            totalAds,
            totalAtk,
            totalAssistant,
            totalDeductions,
            totalNetProfit,
            dirtyCount,
        };
    });

    function applyFilter() {
        router.get(
            '/superadmin/warehouse/stock-out/estimasi-gaji',
            {
                period_id: periodId,
                seller_id: sellerId || undefined,
                warehouse_id: warehouseId || undefined,
                store_id: storeId || undefined,
                user_id: userId || undefined,
                search: search.trim() || undefined,
            },
            { preserveState: true, replace: true }
        );
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(num || 0);
    }

    function formatInputThousands(num: number): string {
        if (!num || num <= 0) return '';
        return Math.round(num).toLocaleString('id-ID');
    }

    function handleNominalInput(sellerKey: string, field: 'ads_expense' | 'operational_atk_expense', rawValue: string) {
        const digits = rawValue.replace(/[^\d]/g, '');
        const numeric = digits ? parseInt(digits, 10) : 0;
        if (!drafts[sellerKey]) return;
        drafts[sellerKey][field] = Number.isFinite(numeric) ? numeric : 0;
    }

    function handlePercentInput(sellerKey: string, rawValue: string) {
        if (!drafts[sellerKey]) return;
        const normalized = rawValue.replace(',', '.').replace(/[^0-9.]/g, '');
        const parts = normalized.split('.');
        const cleanStr = parts.length > 2 ? `${parts[0]}.${parts.slice(1).join('')}` : normalized;
        let parsed = cleanStr === '' || cleanStr === '.' ? 0 : parseFloat(cleanStr);
        if (!Number.isFinite(parsed)) parsed = 0;
        if (parsed > 100) parsed = 100;

        drafts[sellerKey].assistant_percent_raw = cleanStr;
        drafts[sellerKey].assistant_percent = parsed;
    }

    function toggleExpandMitra(sellerKey: string) {
        expandedMitra[sellerKey] = !expandedMitra[sellerKey];
    }

    function toggleExpandAll() {
        const allOpen = mitraSummaries.length > 0 && mitraSummaries.every((m) => expandedMitra[m.seller_key]);
        const next: Record<string, boolean> = {};
        if (!allOpen) {
            for (const m of mitraSummaries) {
                next[m.seller_key] = true;
            }
        }
        expandedMitra = next;
    }

    function saveSingleMitra(m: MitraSummary) {
        if (!canPersist || periodId === 'all' || !periodId) {
            toast.error('Pilih satu periode spesifik terlebih dahulu sebelum menyimpan.');
            return;
        }
        const d = getDraft(m);
        savingSellerKey = m.seller_key;

        router.post(
            '/superadmin/warehouse/stock-out/estimasi-gaji',
            {
                period_id: Number(periodId),
                entries: [
                    {
                        seller_key: m.seller_key,
                        seller_id: m.seller_id,
                        ads_expense: Math.max(0, Number(d.ads_expense || 0)),
                        operational_atk_expense: Math.max(0, Number(d.operational_atk_expense || 0)),
                        assistant_percent: Math.min(100, Math.max(0, Number(d.assistant_percent || 0))),
                        note: d.note ?? '',
                    },
                ],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(`Estimasi gaji & potongan ${m.seller_name} tersimpan.`);
                },
                onFinish: () => {
                    savingSellerKey = null;
                },
            }
        );
    }

    function saveAllMitra() {
        if (!canPersist || periodId === 'all' || !periodId) {
            toast.error('Pilih satu periode spesifik terlebih dahulu sebelum menyimpan.');
            return;
        }
        if (mitraSummaries.length === 0) return;

        isSavingAll = true;
        const entries = mitraSummaries.map((m) => {
            const d = getDraft(m);
            return {
                seller_key: m.seller_key,
                seller_id: m.seller_id,
                ads_expense: Math.max(0, Number(d.ads_expense || 0)),
                operational_atk_expense: Math.max(0, Number(d.operational_atk_expense || 0)),
                assistant_percent: Math.min(100, Math.max(0, Number(d.assistant_percent || 0))),
                note: d.note ?? '',
            };
        });

        router.post(
            '/superadmin/warehouse/stock-out/estimasi-gaji',
            {
                period_id: Number(periodId),
                entries,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(`Seluruh data estimasi gaji (${entries.length} mitra) berhasil disimpan.`);
                },
                onFinish: () => {
                    isSavingAll = false;
                },
            }
        );
    }

    function getMarketplaceBadge(marketplace: string | null, storeName: string) {
        const raw = String(marketplace ?? '').trim();
        const key = raw.toLowerCase();

        if (key.includes('shopee')) {
            return {
                label: 'Shopee',
                badgeClass: 'bg-orange-100 text-orange-700 border-orange-200 dark:bg-orange-950/60 dark:text-orange-300 dark:border-orange-900/60',
                storeName: storeName || '-',
            };
        }
        if (key.includes('tiktok')) {
            return {
                label: 'TikTok Shop',
                badgeClass: 'bg-slate-900 text-white border-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:border-slate-200',
                storeName: storeName || '-',
            };
        }
        if (key.includes('tokopedia')) {
            return {
                label: 'Tokopedia',
                badgeClass: 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-900/60',
                storeName: storeName || '-',
            };
        }
        if (key.includes('lazada')) {
            return {
                label: 'Lazada',
                badgeClass: 'bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-900/60',
                storeName: storeName || '-',
            };
        }
        return {
            label: raw ? raw.toUpperCase() : 'Offline / Lainnya',
            badgeClass: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
            storeName: storeName || '-',
        };
    }
</script>

<AdminLayout
    title="Estimasi Gaji & Profit Bersih"
    breadcrumbs={[
        { name: 'Mutasi Stok' },
        { name: 'Pengeluaran (Stock Out)', url: '/superadmin/warehouse/stock-out' },
        { name: 'Estimasi Gaji' },
    ]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <Link
                    href={`/superadmin/warehouse/stock-out?period_id=${periodId}`}
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-2.5 py-1 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    Kembali ke Stock Out
                </Link>
                <span class="inline-flex items-center rounded-lg bg-violet-100 dark:bg-violet-950/60 px-2.5 py-1 text-[11px] font-bold text-violet-700 dark:text-violet-300">
                    {selectedPeriodName}
                </span>
            </div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <Coins class="h-7 w-7 text-violet-600 dark:text-violet-400" />
                Estimasi Gaji Asisten & Profit Bersih Mitra
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Kalkulasi pengurang Penggunaan Iklan, ATK Operasional, dan Gaji Asisten (% dari Omset Penarikan) terhadap Est. Untung Kotor
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {#if canPersist && periodId !== 'all' && mitraSummaries.length > 0}
                <button
                    type="button"
                    onclick={saveAllMitra}
                    disabled={isSavingAll}
                    class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-violet-600/30 hover:bg-violet-700 disabled:opacity-60 transition-colors"
                >
                    <Save class="h-4 w-4" />
                    {isSavingAll ? 'Menyimpan...' : 'Simpan Semua Perubahan'}
                    {#if liveTotals.dirtyCount > 0}
                        <span class="rounded-full bg-white/20 px-1.5 py-0.5 text-[10px] font-extrabold">
                            {liveTotals.dirtyCount}
                        </span>
                    {/if}
                </button>
            {/if}
        </div>
    </div>

    <!-- Formula Guide Banner -->
    <div class="mb-6 rounded-2xl border border-violet-200/80 dark:border-violet-900/50 bg-violet-50/60 dark:bg-violet-950/25 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-start sm:items-center gap-2.5 text-slate-700 dark:text-slate-300">
            <Info class="h-4 w-4 text-violet-600 dark:text-violet-400 shrink-0 mt-0.5 sm:mt-0" />
            <div class="space-y-0.5">
                <div>
                    <strong class="text-violet-700 dark:text-violet-300">Rumus Gaji Asisten:</strong>
                    <span class="font-medium">% Bagian Asisten × Total Penghasilan Bersih (Omset Penarikan) 1 Mitra</span>
                    <span class="text-slate-500 dark:text-slate-400">(bukan dari profit seller)</span>
                </div>
                <div>
                    <strong class="text-emerald-700 dark:text-emerald-400">Est. Profit Bersih:</strong>
                    <span class="font-medium">Est. Untung Kotor − Penggunaan Iklan − ATK Operasional − Gaji Asisten</span>
                </div>
            </div>
        </div>
        {#if periodId === 'all'}
            <div class="inline-flex items-center gap-1.5 rounded-lg bg-amber-100 dark:bg-amber-950/60 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300 shrink-0">
                <AlertCircle class="h-3.5 w-3.5" />
                Pilih periode spesifik untuk menyimpan perubahan ke database
            </div>
        {:else if hasPartialSubFilter}
            <div class="inline-flex items-center gap-1.5 rounded-lg bg-blue-100 dark:bg-blue-950/60 px-2.5 py-1.5 text-[11px] font-semibold text-blue-800 dark:text-blue-300 shrink-0">
                <AlertCircle class="h-3.5 w-3.5" />
                Filter tambahan aktif — angka omset mengikuti filter saat ini
            </div>
        {/if}
    </div>

    <!-- KPI Summary Cards (Live Reactive) -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <!-- 1. Penghasilan Bersih (Omset Penarikan) -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Omset Penarikan</span>
                <div class="p-2 rounded-xl bg-cyan-50 dark:bg-cyan-950/50 text-cyan-600 dark:text-cyan-400">
                    <Wallet class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-cyan-600 dark:text-cyan-400 truncate">
                {formatRupiah(metrics.penghasilan_bersih)}
            </div>
            <div class="text-[11px] text-slate-400 flex items-center justify-between gap-1">
                <span>Qty: <strong class="text-slate-600 dark:text-slate-300">{metrics.total_qty.toLocaleString('id-ID')} pcs</strong></span>
                <span>Bruto: {formatRupiah(metrics.total_bruto)}</span>
            </div>
        </div>

        <!-- 2. Est. Untung Kotor -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Est. Untung (Kotor)</span>
                <div class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                    <DollarSign class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-slate-800 dark:text-slate-100 truncate">
                {formatRupiah(metrics.est_untung_kotor)}
            </div>
            <div class="text-[11px] text-slate-400 truncate">
                HPP: <span class="font-semibold text-slate-600 dark:text-slate-300">{formatRupiah(metrics.total_hpp)}</span>
            </div>
        </div>

        <!-- 3. Iklan + ATK Operasional -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider">Iklan & ATK Ops</span>
                <div class="p-2 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400">
                    <Megaphone class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-amber-600 dark:text-amber-400 truncate">
                -{formatRupiah(liveTotals.totalAds + liveTotals.totalAtk)}
            </div>
            <div class="text-[11px] text-slate-400 truncate">
                Iklan: {formatRupiah(liveTotals.totalAds)} • ATK: {formatRupiah(liveTotals.totalAtk)}
            </div>
        </div>

        <!-- 4. Total Gaji Asisten -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-violet-200 dark:border-violet-900/60 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-violet-600 dark:text-violet-400">Est. Gaji Asisten</span>
                <div class="p-2 rounded-xl bg-violet-50 dark:bg-violet-950/50 text-violet-600 dark:text-violet-400">
                    <UserCheck class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-violet-600 dark:text-violet-400 truncate">
                {formatRupiah(liveTotals.totalAssistant)}
            </div>
            <div class="text-[11px] text-slate-400">
                Dari {metrics.total_mitra} mitra di periode ini
            </div>
        </div>

        <!-- 5. Est. Profit Bersih -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-emerald-200 dark:border-emerald-900/60 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Est. Profit Bersih</span>
                <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400">
                    <Sparkles class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold truncate {liveTotals.totalNetProfit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}">
                {formatRupiah(liveTotals.totalNetProfit)}
            </div>
            <div class="text-[11px] text-slate-400 truncate">
                Total Pengurang: -{formatRupiah(liveTotals.totalDeductions)}
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-4 shadow-xs border border-slate-200 dark:border-slate-800 flex flex-col md:flex-row flex-wrap items-center gap-3">
        <!-- Period filter (Default active period) -->
        <div class="w-full sm:w-auto flex-1 min-w-[180px] relative">
            <Calendar class="absolute left-3 top-2.5 h-3.5 w-3.5 text-violet-500 pointer-events-none" />
            <select
                bind:value={periodId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-violet-200 dark:border-violet-900/60 bg-violet-50/60 dark:bg-violet-950/30 pl-8 pr-3 py-2 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-violet-500"
            >
                {#each periods as p}
                    <option value={String(p.id)}>
                        {p.name}{p.is_active || p.is_public ? ' (Aktif)' : ''}
                    </option>
                {/each}
                <option value="all">Semua Periode</option>
            </select>
        </div>

        <!-- Seller / Mitra filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[160px]">
            <select
                bind:value={sellerId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-violet-500"
            >
                <option value="">Semua Mitra / Seller</option>
                {#each sellers as s}
                    <option value={String(s.id)}>{s.seller_name}</option>
                {/each}
            </select>
        </div>

        <!-- Warehouse filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[140px]">
            <select
                bind:value={warehouseId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-violet-500"
            >
                <option value="">Semua Gudang</option>
                {#each warehouses as w}
                    <option value={String(w.id)}>{w.name}</option>
                {/each}
            </select>
        </div>

        <!-- Store filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[150px]">
            <select
                bind:value={storeId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-violet-500"
            >
                <option value="">Semua Toko Marketplace</option>
                {#each stores as st}
                    <option value={String(st.id)}>{st.store_name}</option>
                {/each}
            </select>
        </div>

        <!-- Admin filter -->
        <div class="w-full sm:w-auto flex-1 min-w-[140px]">
            <select
                bind:value={userId}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-violet-500"
            >
                <option value="">Semua Admin</option>
                {#each users as u}
                    <option value={String(u.id)}>{u.name}</option>
                {/each}
            </select>
        </div>

        <!-- Search -->
        <div class="relative w-full sm:w-auto flex-1 min-w-[170px]">
            <Search class="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
            <input
                type="text"
                bind:value={search}
                onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                placeholder="Cari mitra / toko / resi..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-8 pr-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-violet-500"
            />
        </div>
    </div>

    <!-- View Mode Switcher -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-1 shadow-xs">
            <button
                type="button"
                onclick={() => (activeTab = 'mitra')}
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors {activeTab === 'mitra'
                    ? 'bg-violet-600 text-white shadow-xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'}"
            >
                <Layers class="h-3.5 w-3.5" />
                Kalkulasi Per Mitra ({mitraSummaries.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = 'transactions')}
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors {activeTab === 'transactions'
                    ? 'bg-violet-600 text-white shadow-xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'}"
            >
                <List class="h-3.5 w-3.5" />
                Semua Transaksi Stock Out ({stockOuts.length})
            </button>
        </div>

        {#if activeTab === 'mitra' && mitraSummaries.length > 0}
            <button
                type="button"
                onclick={toggleExpandAll}
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
            >
                <ChevronDown class="h-3.5 w-3.5" />
                {mitraSummaries.every((m) => expandedMitra[m.seller_key]) ? 'Tutup Rincian Toko' : 'Buka Semua Rincian Toko'}
            </button>
        {/if}
    </div>

    {#if activeTab === 'mitra'}
        <!-- TAB 1: Per-Mitra Salary & Net Profit Calculator Table (with Expandable StockOut Rows) -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-200 dark:border-slate-800 overflow-hidden mb-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 uppercase font-semibold text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="px-3 py-3.5">Admin</th>
                            <th class="px-3 py-3.5">Seller / Mitra</th>
                            <th class="px-3 py-3.5">Marketplace</th>
                            <th class="px-3 py-3.5">QTY Keluar</th>
                            <th class="px-3 py-3.5">HPP (Modal)</th>
                            <th class="px-3 py-3.5">Bruto</th>
                            <th class="px-3 py-3.5">Penggunaan GMV</th>
                            <th class="px-3 py-3.5 bg-cyan-50/50 dark:bg-cyan-950/20 text-cyan-800 dark:text-cyan-300">Penghasilan Bersih</th>
                            <th class="px-3 py-3.5">Est. Untung (Kotor)</th>
                            <th class="px-3 py-3.5 bg-amber-50/50 dark:bg-amber-950/20 text-amber-800 dark:text-amber-300 min-w-[140px]">Penggunaan Iklan</th>
                            <th class="px-3 py-3.5 bg-amber-50/50 dark:bg-amber-950/20 text-amber-800 dark:text-amber-300 min-w-[140px]">ATK Operasional</th>
                            <th class="px-3 py-3.5 bg-violet-50/60 dark:bg-violet-950/30 text-violet-800 dark:text-violet-300 min-w-[165px]">Asisten (% Omset)</th>
                            <th class="px-3 py-3.5 bg-emerald-50/60 dark:bg-emerald-950/25 text-emerald-800 dark:text-emerald-300">Est. Profit Bersih</th>
                            <th class="px-3 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each mitraSummaries as m (m.seller_key)}
                            {@const calc = calcMitraNumbers(m)}
                            {@const draft = getDraft(m)}
                            {@const gmvPct = m.total_bruto > 0 && m.total_gmv_ads > 0 ? ((m.total_gmv_ads / m.total_bruto) * 100).toFixed(1) : null}
                            {@const isOpen = Boolean(expandedMitra[m.seller_key])}
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors align-top">
                                <!-- 1. Admin -->
                                <td class="px-3 py-3.5 text-xs text-slate-600 dark:text-slate-300 font-medium whitespace-nowrap">
                                    {#if m.admins.length > 0}
                                        {#each m.admins as adm}
                                            <div>{adm}</div>
                                        {/each}
                                    {:else}
                                        -
                                    {/if}
                                </td>

                                <!-- 2. Seller / Mitra -->
                                <td class="px-3 py-3.5 text-xs">
                                    <button
                                        type="button"
                                        onclick={() => toggleExpandMitra(m.seller_key)}
                                        class="inline-flex items-center gap-1.5 font-bold text-slate-800 dark:text-slate-100 hover:text-violet-600 dark:hover:text-violet-400 text-left"
                                        title="Klik untuk lihat rincian nota/toko mitra ini"
                                    >
                                        {#if isOpen}
                                            <ChevronDown class="h-4 w-4 text-violet-500 shrink-0" />
                                        {:else}
                                            <ChevronRight class="h-4 w-4 text-slate-400 shrink-0" />
                                        {/if}
                                        <span>{m.seller_name}</span>
                                    </button>
                                    <div class="mt-1 flex flex-wrap items-center gap-1 pl-5">
                                        <span class="rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                            {m.transaction_count} nota
                                        </span>
                                        {#if calc.isDirty}
                                            <span class="rounded bg-amber-100 dark:bg-amber-950/60 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                                                Belum disimpan
                                            </span>
                                        {:else if m.is_saved}
                                            <span class="inline-flex items-center gap-0.5 rounded bg-emerald-100 dark:bg-emerald-950/60 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">
                                                <CheckCircle2 class="h-2.5 w-2.5" />
                                                Tersimpan
                                            </span>
                                        {/if}
                                    </div>
                                    {#if m.applied_konfirmasi_count > 0}
                                        {@const delta = m.applied_selisih_profit}
                                        <div class="mt-1 ml-5 inline-flex flex-wrap items-center gap-1 rounded-md bg-violet-100 px-1.5 py-0.5 text-[10px] font-bold text-violet-700 dark:bg-violet-950/60 dark:text-violet-300">
                                            <span>Dikonfirmasi ({m.applied_konfirmasi_count})</span>
                                            <span class={delta > 0 ? 'text-emerald-600 dark:text-emerald-400' : delta < 0 ? 'text-rose-600 dark:text-rose-400' : ''}>
                                                {delta > 0 ? `+${formatRupiah(delta)}` : formatRupiah(delta)}
                                            </span>
                                        </div>
                                    {/if}
                                </td>

                                <!-- 3. Marketplace -->
                                <td class="px-3 py-3.5 text-xs">
                                    <div class="space-y-1.5">
                                        {#each m.stores as st}
                                            {@const mp = getMarketplaceBadge(st.marketplace, st.store_name)}
                                            <div>
                                                <span class={`inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide ${mp.badgeClass}`}>
                                                    {mp.label}
                                                </span>
                                                {#if mp.storeName && mp.storeName !== '-'}
                                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[140px]" title={mp.storeName}>
                                                        {mp.storeName}
                                                    </div>
                                                {/if}
                                            </div>
                                        {/each}
                                    </div>
                                </td>

                                <!-- 4. QTY Keluar -->
                                <td class="px-3 py-3.5 text-xs font-extrabold text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                    -{m.total_qty.toLocaleString('id-ID')} pcs
                                </td>

                                <!-- 5. HPP (Modal) -->
                                <td class="px-3 py-3.5 text-xs font-semibold text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                    {formatRupiah(m.total_hpp)}
                                </td>

                                <!-- 6. Bruto -->
                                <td class="px-3 py-3.5 text-xs font-semibold text-cyan-600 dark:text-cyan-400 whitespace-nowrap">
                                    {formatRupiah(m.total_bruto)}
                                </td>

                                <!-- 7. Penggunaan GMV -->
                                <td class="px-3 py-3.5 text-xs whitespace-nowrap">
                                    <div class="font-semibold {m.total_gmv_ads > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500'}">
                                        {formatRupiah(m.total_gmv_ads)}
                                    </div>
                                    {#if gmvPct}
                                        <div class="text-[10px] text-slate-400">{gmvPct}% dari Bruto</div>
                                    {/if}
                                </td>

                                <!-- 8. Penghasilan Bersih (Omset Penarikan) -->
                                <td class="px-3 py-3.5 text-xs font-extrabold text-cyan-700 dark:text-cyan-300 bg-cyan-50/30 dark:bg-cyan-950/10 whitespace-nowrap">
                                    <div>{formatRupiah(m.penghasilan_bersih)}</div>
                                    <div class="text-[10px] font-normal text-slate-400">Basis % Asisten</div>
                                </td>

                                <!-- 9. Est. Untung (Kotor) -->
                                <td class="px-3 py-3.5 text-xs font-bold text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                    {formatRupiah(m.est_untung_kotor)}
                                </td>

                                <!-- 10. Input Penggunaan Iklan -->
                                <td class="px-3 py-3 bg-amber-50/25 dark:bg-amber-950/10">
                                    <div class="relative">
                                        <span class="pointer-events-none absolute left-2.5 top-2 text-[11px] font-semibold text-slate-400">Rp</span>
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            disabled={!canPersist || periodId === 'all'}
                                            value={formatInputThousands(draft.ads_expense)}
                                            oninput={(e) => handleNominalInput(m.seller_key, 'ads_expense', (e.currentTarget as HTMLInputElement).value)}
                                            placeholder="0"
                                            class="w-full rounded-lg border border-amber-200 dark:border-amber-900/60 bg-white dark:bg-slate-950 pl-7 pr-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-amber-500 disabled:opacity-60"
                                        />
                                    </div>
                                </td>

                                <!-- 11. Input ATK Operasional -->
                                <td class="px-3 py-3 bg-amber-50/25 dark:bg-amber-950/10">
                                    <div class="relative">
                                        <span class="pointer-events-none absolute left-2.5 top-2 text-[11px] font-semibold text-slate-400">Rp</span>
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            disabled={!canPersist || periodId === 'all'}
                                            value={formatInputThousands(draft.operational_atk_expense)}
                                            oninput={(e) => handleNominalInput(m.seller_key, 'operational_atk_expense', (e.currentTarget as HTMLInputElement).value)}
                                            placeholder="0"
                                            class="w-full rounded-lg border border-amber-200 dark:border-amber-900/60 bg-white dark:bg-slate-950 pl-7 pr-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-amber-500 disabled:opacity-60"
                                        />
                                    </div>
                                </td>

                                <!-- 12. Input % Asisten + Nominal Gaji Asisten -->
                                <td class="px-3 py-3 bg-violet-50/30 dark:bg-violet-950/15">
                                    <div class="relative">
                                        <input
                                            type="text"
                                            inputmode="decimal"
                                            disabled={!canPersist || periodId === 'all'}
                                            value={draft.assistant_percent_raw}
                                            oninput={(e) => handlePercentInput(m.seller_key, (e.currentTarget as HTMLInputElement).value)}
                                            placeholder="0"
                                            class="w-full rounded-lg border border-violet-200 dark:border-violet-900/60 bg-white dark:bg-slate-950 pl-2.5 pr-7 py-1.5 text-xs font-bold text-violet-700 dark:text-violet-300 focus:outline-none focus:ring-2 focus:ring-violet-500 disabled:opacity-60"
                                        />
                                        <span class="pointer-events-none absolute right-2.5 top-2 text-[11px] font-bold text-violet-500">%</span>
                                    </div>
                                    <div class="mt-1 text-[11px] font-bold text-violet-700 dark:text-violet-300 whitespace-nowrap">
                                        Gaji: {formatRupiah(calc.assistantSalary)}
                                    </div>
                                    {#if drafts[m.seller_key]}
                                        <input
                                            type="text"
                                            disabled={!canPersist || periodId === 'all'}
                                            bind:value={drafts[m.seller_key].note}
                                            placeholder="Nama asisten / ket..."
                                            class="mt-1 w-full rounded border border-slate-200 dark:border-slate-800 bg-white/80 dark:bg-slate-950/80 px-2 py-1 text-[10px] text-slate-600 dark:text-slate-300 focus:outline-none focus:ring-1 focus:ring-violet-500 disabled:opacity-60"
                                        />
                                    {/if}
                                </td>

                                <!-- 13. Est. Profit Bersih -->
                                <td class="px-3 py-3.5 bg-emerald-50/30 dark:bg-emerald-950/15 whitespace-nowrap">
                                    <div class="text-xs font-extrabold {calc.netProfit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}">
                                        {formatRupiah(calc.netProfit)}
                                    </div>
                                    {#if calc.totalDeductions > 0}
                                        <div class="mt-0.5 text-[10px] text-rose-500 dark:text-rose-400">
                                            Potongan: -{formatRupiah(calc.totalDeductions)}
                                        </div>
                                    {/if}
                                </td>

                                <!-- 14. Aksi -->
                                <td class="px-3 py-3.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        {#if canPersist && periodId !== 'all'}
                                            <button
                                                type="button"
                                                onclick={() => saveSingleMitra(m)}
                                                disabled={savingSellerKey === m.seller_key || isSavingAll}
                                                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-semibold transition-colors {calc.isDirty
                                                    ? 'bg-violet-600 text-white hover:bg-violet-700 shadow-xs'
                                                    : 'border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'} disabled:opacity-60"
                                                title="Simpan potongan mitra ini"
                                            >
                                                <Save class="h-3.5 w-3.5" />
                                                {savingSellerKey === m.seller_key ? '...' : 'Simpan'}
                                            </button>
                                        {/if}
                                        <button
                                            type="button"
                                            onclick={() => toggleExpandMitra(m.seller_key)}
                                            class="inline-flex items-center rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                            title="Rincian Transaksi Mitra"
                                        >
                                            {#if isOpen}
                                                <ChevronDown class="h-4 w-4" />
                                            {:else}
                                                <ChevronRight class="h-4 w-4" />
                                            {/if}
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Expandable Per-Store / Per-Transaction Breakdown for this Mitra -->
                            {#if isOpen}
                                <tr class="bg-slate-50/80 dark:bg-slate-950/60">
                                    <td colspan="14" class="px-6 py-3">
                                        <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                                            <div class="px-3.5 py-2 bg-slate-100/70 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                                <span>Rincian Nota Pengeluaran Barang — <strong>{m.seller_name}</strong> ({m.rows.length} transaksi)</span>
                                                {#if m.updated_at}
                                                    <span class="text-[10px] text-slate-400">
                                                        Terakhir disimpan: {m.updated_at}{m.updated_by_name ? ` oleh ${m.updated_by_name}` : ''}
                                                    </span>
                                                {/if}
                                            </div>
                                            <div class="overflow-x-auto">
                                                <table class="w-full text-left text-[11px] text-slate-600 dark:text-slate-400">
                                                    <thead class="bg-slate-50 dark:bg-slate-900 uppercase text-[10px] font-semibold text-slate-500 border-b border-slate-100 dark:border-slate-800">
                                                        <tr>
                                                            <th class="px-3 py-2">Admin</th>
                                                            <th class="px-3 py-2">Seller</th>
                                                            <th class="px-3 py-2">Marketplace</th>
                                                            <th class="px-3 py-2">QTY Keluar</th>
                                                            <th class="px-3 py-2">HPP (Modal)</th>
                                                            <th class="px-3 py-2">Bruto</th>
                                                            <th class="px-3 py-2">Penggunaan GMV</th>
                                                            <th class="px-3 py-2">Penghasilan Bersih</th>
                                                            <th class="px-3 py-2">Est. Untung (Kotor)</th>
                                                            <th class="px-3 py-2 text-right">Detail</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                        {#each m.rows as r (r.id)}
                                                            {@const rMp = getMarketplaceBadge(r.marketplace, r.store_name)}
                                                            {@const rGmvPct = r.bruto > 0 && r.gmv_ads > 0 ? ((r.gmv_ads / r.bruto) * 100).toFixed(1) : null}
                                                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                                <td class="px-3 py-2 whitespace-nowrap">{r.admin_name}</td>
                                                                <td class="px-3 py-2 font-semibold text-slate-700 dark:text-slate-200">{r.seller_name}</td>
                                                                <td class="px-3 py-2 whitespace-nowrap">
                                                                    <span class={`inline-flex items-center rounded border px-1.5 py-0.5 text-[9px] font-bold uppercase ${rMp.badgeClass}`}>
                                                                        {rMp.label}
                                                                    </span>
                                                                    <span class="ml-1 text-slate-500">{rMp.storeName}</span>
                                                                </td>
                                                                <td class="px-3 py-2 font-bold text-rose-600 dark:text-rose-400 whitespace-nowrap">-{r.qty.toLocaleString('id-ID')} pcs</td>
                                                                <td class="px-3 py-2 whitespace-nowrap">{formatRupiah(r.hpp)}</td>
                                                                <td class="px-3 py-2 text-cyan-600 dark:text-cyan-400 whitespace-nowrap">{formatRupiah(r.bruto)}</td>
                                                                <td class="px-3 py-2 whitespace-nowrap">
                                                                    <span class={r.gmv_ads > 0 ? 'font-semibold text-amber-600 dark:text-amber-400' : 'text-slate-400'}>
                                                                        {formatRupiah(r.gmv_ads)}
                                                                    </span>
                                                                    {#if rGmvPct}
                                                                        <span class="text-[10px] text-slate-400"> ({rGmvPct}%)</span>
                                                                    {/if}
                                                                </td>
                                                                <td class="px-3 py-2 font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">{formatRupiah(r.penghasilan_bersih)}</td>
                                                                <td class="px-3 py-2 font-bold text-violet-600 dark:text-violet-400 whitespace-nowrap">{formatRupiah(r.est_untung_kotor)}</td>
                                                                <td class="px-3 py-2 text-right">
                                                                    <Link
                                                                        href={`/superadmin/warehouse/stock-out/${r.detail_key}`}
                                                                        class="inline-flex items-center gap-1 rounded p-1 text-cyan-600 hover:bg-cyan-50 dark:hover:bg-cyan-950/50"
                                                                        title="Lihat Detail Nota Stock Out"
                                                                    >
                                                                        <Eye class="h-3.5 w-3.5" />
                                                                    </Link>
                                                                </td>
                                                            </tr>
                                                        {/each}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            {/if}
                        {:else}
                            <tr>
                                <td colspan="14" class="px-6 py-12 text-center text-slate-400">
                                    Belum ada data transaksi pengeluaran barang pada periode ini.
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                    {#if mitraSummaries.length > 0}
                        <tfoot class="bg-slate-50 dark:bg-slate-800/70 border-t-2 border-slate-200 dark:border-slate-700 font-bold text-xs text-slate-800 dark:text-slate-100">
                            <tr>
                                <td colspan="3" class="px-3 py-3.5 uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                    Grand Total ({mitraSummaries.length} Mitra)
                                </td>
                                <td class="px-3 py-3.5 text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                    -{metrics.total_qty.toLocaleString('id-ID')} pcs
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap">{formatRupiah(metrics.total_hpp)}</td>
                                <td class="px-3 py-3.5 text-cyan-600 dark:text-cyan-400 whitespace-nowrap">{formatRupiah(metrics.total_bruto)}</td>
                                <td class="px-3 py-3.5 text-amber-600 dark:text-amber-400 whitespace-nowrap">{formatRupiah(metrics.total_gmv_ads)}</td>
                                <td class="px-3 py-3.5 text-cyan-700 dark:text-cyan-300 whitespace-nowrap">{formatRupiah(metrics.penghasilan_bersih)}</td>
                                <td class="px-3 py-3.5 whitespace-nowrap">{formatRupiah(metrics.est_untung_kotor)}</td>
                                <td class="px-3 py-3.5 text-amber-600 dark:text-amber-400 whitespace-nowrap">-{formatRupiah(liveTotals.totalAds)}</td>
                                <td class="px-3 py-3.5 text-amber-600 dark:text-amber-400 whitespace-nowrap">-{formatRupiah(liveTotals.totalAtk)}</td>
                                <td class="px-3 py-3.5 text-violet-600 dark:text-violet-400 whitespace-nowrap">-{formatRupiah(liveTotals.totalAssistant)}</td>
                                <td class="px-3 py-3.5 whitespace-nowrap {liveTotals.totalNetProfit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}">
                                    {formatRupiah(liveTotals.totalNetProfit)}
                                </td>
                                <td class="px-3 py-3.5"></td>
                            </tr>
                        </tfoot>
                    {/if}
                </table>
            </div>
        </div>
    {:else}
        <!-- TAB 2: Flat Stock Out Transactions Table (Exact Stock Out Columns) -->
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
                            <th class="px-4 py-3.5">Est. Untung (Kotor)</th>
                            <th class="px-4 py-3.5 text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each stockOuts as item (item.id)}
                            {@const mpInfo = getMarketplaceBadge(item.marketplace, item.store_name)}
                            {@const rowGmvPct = item.bruto > 0 && item.gmv_ads > 0 ? ((item.gmv_ads / item.bruto) * 100).toFixed(1) : null}
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="px-4 py-3.5 text-xs text-slate-600 dark:text-slate-300 font-medium whitespace-nowrap">{item.admin_name}</td>
                                <td class="px-4 py-3.5 text-xs font-semibold text-slate-800 dark:text-slate-200">
                                    <div>{item.seller_name}</div>
                                    {#if item.applied_konfirmasi_count > 0}
                                        {@const delta = item.applied_selisih_profit}
                                        <div class="mt-1 inline-flex flex-wrap items-center gap-1 rounded-md bg-violet-100 px-1.5 py-0.5 text-[10px] font-bold text-violet-700 dark:bg-violet-950/60 dark:text-violet-300">
                                            <span>Dikonfirmasi ({item.applied_konfirmasi_count})</span>
                                            <span class={delta > 0 ? 'text-emerald-600 dark:text-emerald-400' : delta < 0 ? 'text-rose-600 dark:text-rose-400' : ''}>
                                                {delta > 0 ? `+${formatRupiah(delta)}` : formatRupiah(delta)}
                                            </span>
                                        </div>
                                    {/if}
                                </td>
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
                                <td class="px-4 py-3.5 text-xs font-extrabold text-rose-600 dark:text-rose-400 whitespace-nowrap">-{item.qty.toLocaleString('id-ID')} pcs</td>
                                <td class="px-4 py-3.5 text-xs font-semibold text-slate-700 dark:text-slate-300 whitespace-nowrap">{formatRupiah(item.hpp)}</td>
                                <td class="px-4 py-3.5 text-xs font-semibold text-cyan-600 dark:text-cyan-400 whitespace-nowrap">{formatRupiah(item.bruto)}</td>
                                <td class="px-4 py-3.5 text-xs whitespace-nowrap">
                                    <div class="font-semibold {item.gmv_ads > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500'}">
                                        {formatRupiah(item.gmv_ads)}
                                    </div>
                                    {#if rowGmvPct}
                                        <div class="text-[10px] text-slate-400">{rowGmvPct}% dari Bruto</div>
                                    {/if}
                                </td>
                                <td class="px-4 py-3.5 text-xs font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">{formatRupiah(item.penghasilan_bersih)}</td>
                                <td class="px-4 py-3.5 text-xs font-bold text-violet-600 dark:text-violet-400 whitespace-nowrap">{formatRupiah(item.est_untung_kotor)}</td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <Link
                                        href={`/superadmin/warehouse/stock-out/${item.detail_key}`}
                                        class="inline-flex items-center gap-1 rounded-lg p-2 text-cyan-600 hover:bg-cyan-50 dark:hover:bg-cyan-950/50 transition-colors"
                                        title="Lihat Detail Barang Keluar"
                                    >
                                        <Eye class="h-4 w-4" />
                                    </Link>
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
        </div>
    {/if}
</AdminLayout>
