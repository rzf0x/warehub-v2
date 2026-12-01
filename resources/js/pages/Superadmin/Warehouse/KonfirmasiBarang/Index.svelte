<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Modal from '@/components/Modal.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import { Link, router } from '@inertiajs/svelte';
    import {
        PackageCheck,
        Calendar,
        Search,
        Store,
        Users,
        FileText,
        Package,
        DollarSign,
        Eye,
        ChevronDown,
        ChevronUp,
        Building2,
        User,
        RotateCcw,
        ListChecks,
        Plus,
        Trash2,
        Edit2,
        AlertTriangle,
        Loader2,
        CheckCircle2,
        ArrowRightLeft,
        TrendingUp,
        Undo2,
        ExternalLink,
    } from '@lucide/svelte';

    interface PeriodItem {
        id: number;
        name: string;
        start_date: string | null;
        end_date: string | null;
        is_active: boolean;
    }

    interface StockOutReport {
        id: number;
        detail_key: string;
        date: string | null;
        note: string | null;
        qty: number;
        total_hpp: number;
        total_selling_price: number;
        bruto: number;
        applied_konfirmasi_count?: number;
        applied_selisih_profit?: number;
        store: {
            id: number;
            store_name: string;
            marketplace?: string | null;
        } | null;
        warehouse: {
            id: number;
            name: string;
        } | null;
        user: {
            id: number;
            name: string;
        } | null;
    }

    interface SellerGroup {
        seller_key: string;
        seller_id: number | null;
        seller_name: string;
        stores: string[];
        report_count: number;
        total_qty: number;
        total_hpp: number;
        total_selling_price: number;
        reports: StockOutReport[];
    }

    interface SellerOption {
        id: number;
        seller_name: string;
    }

    interface KonfirmasiBarangItemRow {
        id?: string;
        product_variant_id?: number | null;
        barang_konfirmasi: string;
        size: string | null;
        qty: number;
        hpp?: number;
        subtotal_hpp?: number;
    }

    interface KonfirmasiBarangRecord {
        id: string;
        tanggal: string | null;
        period_id: number | null;
        periode: string;
        seller_id: number | null;
        nama_seller: string;
        store_id: number | null;
        toko_seller: string;
        stock_out_id: number | null;
        barang_awal: string;
        size_awal?: string | null;
        barang_awal_variant_id?: number | null;
        hpp_awal?: number;
        total_hpp_awal?: number;
        total_hpp_konfirmasi?: number;
        selisih_profit?: number;
        status?: string;
        applied_at?: string | null;
        applied_stock_out_id?: number | null;
        applied_stock_out_key?: string | null;
        total_qty: number;
        items_count?: number;
        user_name?: string | null;
        items?: KonfirmasiBarangItemRow[];
    }

    interface StockOutCandidate {
        id: number;
        detail_key: string;
        date: string | null;
        store_name: string;
        warehouse_name: string;
        user_name: string;
        note: string | null;
        available_qty: number;
        is_sufficient: boolean;
        hpp_awal_unit: number;
        total_hpp_awal: number;
        total_hpp_konfirmasi: number;
        selisih_profit: number;
        stock_out_total_hpp_before: number;
        stock_out_total_hpp_after: number;
        is_linked_default: boolean;
    }

    let {
        periods = [],
        selectedPeriod = null,
        sellerGroups = [],
        sellers = [],
        konfirmasiBarangs = [],
        konfirmasiMetrics = {
            total_records: 0,
            applied_count: 0,
            draft_count: 0,
            total_hpp_awal: 0,
            total_hpp_konfirmasi: 0,
            total_selisih_profit: 0,
        },
        hasKonfirmasiTable = true,
        hasHppSyncCols = true,
        initialTab = 'periode',
        metrics = {
            total_sellers: 0,
            total_reports: 0,
            total_qty: 0,
            total_hpp: 0,
            total_selling_price: 0,
        },
        filters = { period_id: '', seller_id: '', search: '' },
    }: {
        periods?: PeriodItem[];
        selectedPeriod?: PeriodItem | null;
        sellerGroups?: SellerGroup[];
        sellers?: SellerOption[];
        konfirmasiBarangs?: KonfirmasiBarangRecord[];
        konfirmasiMetrics?: {
            total_records: number;
            applied_count: number;
            draft_count: number;
            total_hpp_awal: number;
            total_hpp_konfirmasi: number;
            total_selisih_profit: number;
        };
        hasKonfirmasiTable?: boolean;
        hasHppSyncCols?: boolean;
        initialTab?: 'periode' | 'list';
        metrics?: {
            total_sellers: number;
            total_reports: number;
            total_qty: number;
            total_hpp: number;
            total_selling_price: number;
        };
        filters?: {
            period_id?: string;
            seller_id?: string;
            search?: string;
        };
    } = $props();

    let activeTab = $state<'periode' | 'list'>('periode');
    let periodId = $state('');
    let sellerId = $state('');
    let search = $state('');
    let collapsedGroups = $state<Record<string, boolean>>({});
    let tabInitialized = $state(false);

    // Detail Items Modal State (lazy loaded on click)
    let isDetailModalOpen = $state(false);
    let detailRecord = $state<KonfirmasiBarangRecord | null>(null);
    let detailItems = $state<KonfirmasiBarangItemRow[]>([]);
    let isLoadingDetail = $state(false);
    let detailError = $state('');

    // Apply / Compare Modal State
    let isApplyModalOpen = $state(false);
    let applyingRecord = $state<KonfirmasiBarangRecord | null>(null);
    let applyCandidates = $state<StockOutCandidate[]>([]);
    let selectedCandidateId = $state<number | null>(null);
    let isLoadingCandidates = $state(false);
    let applyModalMessage = $state('');
    let isApplying = $state(false);

    // Rollback Confirm State
    let isRollbackOpen = $state(false);
    let rollbackRecord = $state<KonfirmasiBarangRecord | null>(null);

    // Delete Confirm State
    let isDeleteOpen = $state(false);
    let deletingRecord = $state<KonfirmasiBarangRecord | null>(null);

    $effect(() => {
        if (!tabInitialized) {
            activeTab = initialTab === 'list' ? 'list' : 'periode';
            tabInitialized = true;
        }
        periodId = filters.period_id ?? '';
        sellerId = filters.seller_id ?? '';
        search = filters.search ?? '';
    });

    let totalKonfirmasiQty = $derived(
        konfirmasiBarangs.reduce(
            (sum, kb) => sum + (Number(kb.total_qty) || 0),
            0
        )
    );

    let createPageHref = $derived(
        selectedPeriod
            ? `/superadmin/warehouse/konfirmasi-barang/create?period_id=${selectedPeriod.id}`
            : '/superadmin/warehouse/konfirmasi-barang/create'
    );

    function buildPrefillCreateHref(
        group: SellerGroup,
        report: StockOutReport
    ): string {
        const params = new URLSearchParams();
        if (selectedPeriod) params.set('period_id', String(selectedPeriod.id));
        if (report.date) params.set('tanggal', report.date);
        if (group.seller_id) params.set('seller_id', String(group.seller_id));
        if (report.store?.id) params.set('store_id', String(report.store.id));
        params.set('stock_out_id', String(report.id));
        return `/superadmin/warehouse/konfirmasi-barang/create?${params.toString()}`;
    }

    function applyFilter(resetSeller = false) {
        router.get(
            '/superadmin/warehouse/konfirmasi-barang',
            {
                period_id: periodId,
                seller_id: resetSeller ? '' : sellerId,
                search,
                tab: activeTab,
            },
            { preserveState: true, replace: true }
        );
    }

    function handlePeriodChange() {
        sellerId = '';
        applyFilter(true);
    }

    function resetFilters() {
        sellerId = '';
        search = '';
        router.get(
            '/superadmin/warehouse/konfirmasi-barang',
            { tab: activeTab },
            { preserveState: false, replace: true }
        );
    }

    function toggleGroup(sellerKey: string) {
        collapsedGroups = {
            ...collapsedGroups,
            [sellerKey]: !collapsedGroups[sellerKey],
        };
    }

    async function openDetailModal(record: KonfirmasiBarangRecord) {
        detailRecord = record;
        detailItems = [];
        detailError = '';
        isDetailModalOpen = true;
        isLoadingDetail = true;

        try {
            const res = await fetch(
                `/superadmin/warehouse/konfirmasi-barang/${encodeURIComponent(record.id)}/items`,
                {
                    headers: {
                        Accept: 'application/json',
                    },
                }
            );
            if (!res.ok) {
                detailError = 'Gagal memuat detail barang konfirmasi.';
                return;
            }
            const data = (await res.json()) as KonfirmasiBarangRecord;
            detailItems = Array.isArray(data.items) ? data.items : [];
        } catch {
            detailError = 'Terjadi kesalahan jaringan saat memuat detail.';
        } finally {
            isLoadingDetail = false;
        }
    }

    function closeDetailModal() {
        isDetailModalOpen = false;
    }

    async function openApplyModal(record: KonfirmasiBarangRecord) {
        applyingRecord = record;
        applyCandidates = [];
        selectedCandidateId = null;
        applyModalMessage = '';
        isApplyModalOpen = true;
        isLoadingCandidates = true;

        try {
            const res = await fetch(
                `/superadmin/warehouse/konfirmasi-barang/${encodeURIComponent(record.id)}/candidates`,
                {
                    headers: { Accept: 'application/json' },
                }
            );
            if (!res.ok) {
                applyModalMessage =
                    'Gagal memuat kandidat transaksi Stock Out.';
                return;
            }
            const data = (await res.json()) as {
                konfirmasi?: KonfirmasiBarangRecord;
                variant_resolved?: boolean;
                message?: string;
                candidates?: StockOutCandidate[];
            };
            if (data.konfirmasi) {
                applyingRecord = data.konfirmasi;
            }
            applyCandidates = Array.isArray(data.candidates)
                ? data.candidates
                : [];
            applyModalMessage = data.message ?? '';

            const defaultCandidate =
                applyCandidates.find(
                    (c) => c.is_linked_default && c.is_sufficient
                ) ?? applyCandidates.find((c) => c.is_sufficient);
            if (defaultCandidate) {
                selectedCandidateId = defaultCandidate.id;
            }
        } catch {
            applyModalMessage =
                'Terjadi kesalahan jaringan saat mencari transaksi Stock Out.';
        } finally {
            isLoadingCandidates = false;
        }
    }

    function submitApply() {
        if (!applyingRecord || !selectedCandidateId) return;
        isApplying = true;
        router.post(
            `/superadmin/warehouse/konfirmasi-barang/${applyingRecord.id}/apply`,
            { stock_out_id: selectedCandidateId },
            {
                preserveScroll: true,
                onSuccess: () => {
                    isApplyModalOpen = false;
                    applyingRecord = null;
                },
                onFinish: () => {
                    isApplying = false;
                },
            }
        );
    }

    function openRollbackModal(record: KonfirmasiBarangRecord) {
        rollbackRecord = record;
        isRollbackOpen = true;
    }

    function confirmRollback() {
        if (!rollbackRecord) return;
        router.post(
            `/superadmin/warehouse/konfirmasi-barang/${rollbackRecord.id}/rollback`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    isRollbackOpen = false;
                    rollbackRecord = null;
                },
            }
        );
    }

    function openDeleteModal(record: KonfirmasiBarangRecord) {
        deletingRecord = record;
        isDeleteOpen = true;
    }

    function confirmDelete() {
        if (!deletingRecord) return;
        router.delete(
            `/superadmin/warehouse/konfirmasi-barang/${deletingRecord.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    isDeleteOpen = false;
                    deletingRecord = null;
                },
            }
        );
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(num || 0);
    }

    function formatDate(dateStr: string | null): string {
        if (!dateStr) return '-';
        const clean = String(dateStr).split('T')[0];
        const parts = clean.split('-');
        if (parts.length === 3) {
            const [year, month, day] = parts;
            const months = [
                'Jan',
                'Feb',
                'Mar',
                'Apr',
                'Mei',
                'Jun',
                'Jul',
                'Agu',
                'Sep',
                'Okt',
                'Nov',
                'Des',
            ];
            const monthName = months[parseInt(month, 10) - 1] || month;
            return `${day} ${monthName} ${year}`;
        }
        return clean;
    }
</script>

<AdminLayout
    title="Konfirmasi Barang"
    breadcrumbs={[
        { name: 'Mutasi Stok & Opname', url: '/superadmin/warehouse/stocks' },
        { name: 'Konfirmasi Barang' },
    ]}
>
    <div class="space-y-6">
        <!-- Header & Active Period Banner -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex items-start gap-3">
                <div
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-violet-500/10 text-violet-600 dark:text-violet-400"
                >
                    <PackageCheck class="h-6 w-6" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1
                            class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white"
                        >
                            Konfirmasi Barang
                        </h1>
                        {#if selectedPeriod}
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {selectedPeriod.is_active
                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                                    : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'}"
                            >
                                <Calendar class="h-3.5 w-3.5" />
                                {selectedPeriod.name}
                                {#if selectedPeriod.is_active}
                                    <span>• Aktif</span>
                                {/if}
                            </span>
                        {/if}
                    </div>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                        Laporan periode barang keluar per seller & pencatatan konfirmasi barang.
                        {#if selectedPeriod?.start_date && selectedPeriod?.end_date}
                            <span
                                class="font-medium text-slate-600 dark:text-slate-300"
                            >
                                ({formatDate(selectedPeriod.start_date)} – {formatDate(selectedPeriod.end_date)})
                            </span>
                        {/if}
                    </p>
                </div>
            </div>

            <Link
                href={createPageHref}
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-violet-600/30 transition-colors hover:bg-violet-700 sm:text-sm"
            >
                <Plus class="h-4 w-4" />
                Tambah Konfirmasi Barang
            </Link>
        </div>

        <!-- Menu Tabs -->
        <div
            class="flex flex-wrap items-center gap-2.5 border-b border-slate-200 pb-3 dark:border-slate-800"
        >
            <button
                type="button"
                onclick={() => (activeTab = 'periode')}
                class="inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition-colors sm:text-sm {activeTab === 'periode'
                    ? 'bg-violet-600 text-white shadow-md shadow-violet-600/20'
                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'}"
            >
                <Calendar class="h-4 w-4" />
                Periode Barang Keluar ({metrics.total_reports})
            </button>

            <button
                type="button"
                onclick={() => (activeTab = 'list')}
                class="inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition-colors sm:text-sm {activeTab === 'list'
                    ? 'bg-violet-600 text-white shadow-md shadow-violet-600/20'
                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'}"
            >
                <ListChecks class="h-4 w-4" />
                List Konfirmasi Barang ({konfirmasiBarangs.length})
            </button>
        </div>

        <!-- Shared Filter Bar -->
        <div
            class="flex flex-col flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs md:flex-row dark:border-slate-800 dark:bg-slate-900"
        >
            <!-- Period Switcher (Default Active Period, bisa pindah periode) -->
            <div class="relative w-full min-w-[220px] flex-1 sm:w-auto">
                <Calendar
                    class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-violet-500"
                />
                <select
                    bind:value={periodId}
                    onchange={handlePeriodChange}
                    class="w-full rounded-xl border border-violet-200 bg-violet-50/60 py-2 pl-8 pr-3 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-violet-900/60 dark:bg-violet-950/30 dark:text-slate-100"
                >
                    {#each periods as p}
                        <option value={String(p.id)}>
                            {p.name}{p.is_active ? ' (Aktif)' : ''}
                        </option>
                    {/each}
                </select>
            </div>

            <!-- Filter Seller -->
            <div class="relative w-full min-w-[200px] flex-1 sm:w-auto">
                <Users
                    class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400"
                />
                <select
                    bind:value={sellerId}
                    onchange={() => applyFilter(false)}
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-8 pr-3 text-xs text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100"
                >
                    <option value="">Semua Seller ({sellers.length})</option>
                    {#each sellers as s}
                        <option value={String(s.id)}>{s.seller_name}</option>
                    {/each}
                </select>
            </div>

            <!-- Search -->
            <div class="relative w-full min-w-[220px] flex-1 sm:w-auto">
                <Search
                    class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400"
                />
                <input
                    type="text"
                    bind:value={search}
                    onkeyup={(e) => e.key === 'Enter' && applyFilter(false)}
                    placeholder="Cari seller, toko, barang awal / konfirmasi..."
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-8 pr-3 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-violet-500 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100"
                />
            </div>

            {#if sellerId || search || (selectedPeriod && !selectedPeriod.is_active)}
                <button
                    type="button"
                    onclick={resetFilters}
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition-colors hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    Reset ke Periode Aktif
                </button>
            {/if}
        </div>

        {#if activeTab === 'periode'}
            <!-- KPI Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Seller Terdata
                        </span>
                        <div
                            class="rounded-xl bg-violet-50 p-2 text-violet-500 dark:bg-violet-950/50"
                        >
                            <Users class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {metrics.total_sellers.toLocaleString('id-ID')}
                        <span class="text-xs font-semibold text-slate-400">
                            seller
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Pemilik toko pada periode ini
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Total Laporan
                        </span>
                        <div
                            class="rounded-xl bg-sky-50 p-2 text-sky-500 dark:bg-sky-950/50"
                        >
                            <FileText class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {metrics.total_reports.toLocaleString('id-ID')}
                        <span class="text-xs font-semibold text-slate-400">
                            laporan
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Transaksi barang keluar periode terpilih
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Total Qty Keluar
                        </span>
                        <div
                            class="rounded-xl bg-rose-50 p-2 text-rose-500 dark:bg-rose-950/50"
                        >
                            <Package class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 text-xl font-extrabold text-rose-600 dark:text-rose-400"
                    >
                        {metrics.total_qty.toLocaleString('id-ID')}
                        <span class="text-xs font-semibold text-slate-400">
                            pcs
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Akumulasi unit barang keluar
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Total HPP Modal
                        </span>
                        <div
                            class="rounded-xl bg-emerald-50 p-2 text-emerald-500 dark:bg-emerald-950/50"
                        >
                            <DollarSign class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 truncate text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {formatRupiah(metrics.total_hpp)}
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Total nilai HPP pada periode terpilih
                    </div>
                </div>
            </div>

            <!-- Laporan Barang Keluar Per Seller -->
            {#if sellerGroups.length === 0}
                <div
                    class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800"
                    >
                        <PackageCheck class="h-6 w-6" />
                    </div>
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        Belum Ada Laporan Barang Keluar
                    </h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Tidak ditemukan laporan barang keluar pada
                        <span
                            class="font-semibold text-slate-700 dark:text-slate-200"
                        >
                            {selectedPeriod?.name ?? 'periode ini'}
                        </span>
                        sesuai filter yang dipilih.
                    </p>
                </div>
            {:else}
                <div class="space-y-4">
                    {#each sellerGroups as group (group.seller_key)}
                        {@const isCollapsed = !!collapsedGroups[group.seller_key]}
                        <div
                            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
                        >
                            <!-- Seller Group Header -->
                            <button
                                type="button"
                                onclick={() => toggleGroup(group.seller_key)}
                                class="flex w-full cursor-pointer flex-col gap-3 border-b border-slate-100 bg-slate-50/70 px-5 py-4 text-left transition-colors hover:bg-slate-100/70 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-800/40 dark:hover:bg-slate-800/70"
                            >
                                <div class="flex items-start gap-3">
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-600 dark:bg-violet-950/60 dark:text-violet-400"
                                    >
                                        <Store class="h-5 w-5" />
                                    </div>
                                    <div>
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <h2
                                                class="text-base font-bold text-slate-900 dark:text-white"
                                            >
                                                {group.seller_name}
                                            </h2>
                                            <span
                                                class="rounded-full bg-violet-100 px-2.5 py-0.5 text-[11px] font-semibold text-violet-700 dark:bg-violet-950/60 dark:text-violet-300"
                                            >
                                                {group.report_count} laporan
                                            </span>
                                        </div>
                                        {#if group.stores.length > 0}
                                            <p
                                                class="mt-0.5 text-xs text-slate-500 dark:text-slate-400"
                                            >
                                                Toko: {group.stores.join(', ')}
                                            </p>
                                        {/if}
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-4">
                                    <div class="text-left sm:text-right">
                                        <div
                                            class="text-[11px] uppercase tracking-wider text-slate-400"
                                        >
                                            Total Qty
                                        </div>
                                        <div
                                            class="text-sm font-extrabold text-rose-600 dark:text-rose-400"
                                        >
                                            {group.total_qty.toLocaleString('id-ID')} pcs
                                        </div>
                                    </div>
                                    <div class="text-left sm:text-right">
                                        <div
                                            class="text-[11px] uppercase tracking-wider text-slate-400"
                                        >
                                            Total HPP
                                        </div>
                                        <div
                                            class="text-sm font-bold text-slate-800 dark:text-slate-100"
                                        >
                                            {formatRupiah(group.total_hpp)}
                                        </div>
                                    </div>
                                    <div
                                        class="rounded-lg p-1 text-slate-400 dark:text-slate-500"
                                    >
                                        {#if isCollapsed}
                                            <ChevronDown class="h-5 w-5" />
                                        {:else}
                                            <ChevronUp class="h-5 w-5" />
                                        {/if}
                                    </div>
                                </div>
                            </button>

                            <!-- Seller Reports Table -->
                            {#if !isCollapsed}
                                <div class="overflow-x-auto">
                                    <table
                                        class="w-full text-left text-xs text-slate-600 dark:text-slate-400"
                                    >
                                        <thead
                                            class="border-b border-slate-200 bg-slate-50/50 font-semibold uppercase text-slate-500 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-400"
                                        >
                                            <tr>
                                                <th class="px-4 py-3">Tanggal</th>
                                                <th class="px-4 py-3">Toko</th>
                                                <th class="px-4 py-3">Gudang</th>
                                                <th class="px-4 py-3">Admin</th>
                                                <th class="px-4 py-3">
                                                    Qty Keluar
                                                </th>
                                                <th class="px-4 py-3">
                                                    HPP (Modal)
                                                </th>
                                                <th class="px-4 py-3">
                                                    Penjualan Bersih
                                                </th>
                                                <th class="px-4 py-3">Catatan</th>
                                                <th class="px-4 py-3 text-right">
                                                    Aksi
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody
                                            class="divide-y divide-slate-100 dark:divide-slate-800"
                                        >
                                            {#each group.reports as report (report.id)}
                                                <tr
                                                    class="transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                                                >
                                                    <td
                                                        class="whitespace-nowrap px-4 py-3 font-medium text-slate-800 dark:text-slate-200"
                                                    >
                                                        {formatDate(report.date)}
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div
                                                            class="font-semibold text-slate-800 dark:text-slate-200"
                                                        >
                                                            {report.store?.store_name ?? '-'}
                                                        </div>
                                                        {#if report.store?.marketplace}
                                                            <div
                                                                class="text-[11px] uppercase text-slate-400"
                                                            >
                                                                {report.store.marketplace}
                                                            </div>
                                                        {/if}
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300"
                                                        >
                                                            <Building2
                                                                class="h-3.5 w-3.5 text-slate-400"
                                                            />
                                                            {report.warehouse?.name ?? '-'}
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300"
                                                        >
                                                            <User
                                                                class="h-3.5 w-3.5 text-slate-400"
                                                            />
                                                            {report.user?.name ?? '-'}
                                                        </span>
                                                    </td>
                                                    <td
                                                        class="whitespace-nowrap px-4 py-3 font-extrabold text-rose-600 dark:text-rose-400"
                                                    >
                                                        -{report.qty.toLocaleString('id-ID')} pcs
                                                    </td>
                                                    <td
                                                        class="whitespace-nowrap px-4 py-3 font-semibold text-slate-700 dark:text-slate-300"
                                                    >
                                                        {formatRupiah(report.total_hpp)}
                                                    </td>
                                                    <td
                                                        class="whitespace-nowrap px-4 py-3 font-bold text-emerald-600 dark:text-emerald-400"
                                                    >
                                                        {formatRupiah(report.total_selling_price)}
                                                    </td>
                                                    <td
                                                        class="max-w-[200px] truncate px-4 py-3 text-slate-500 dark:text-slate-400"
                                                        title={report.note ?? ''}
                                                    >
                                                        {report.note || '-'}
                                                    </td>
                                                    <td
                                                        class="whitespace-nowrap px-4 py-3 text-right"
                                                    >
                                                        <div
                                                            class="inline-flex items-center gap-1.5"
                                                        >
                                                            <Link
                                                                href={buildPrefillCreateHref(
                                                                    group,
                                                                    report
                                                                )}
                                                                class="inline-flex items-center gap-1 rounded-lg bg-violet-50 px-2.5 py-1.5 text-xs font-semibold text-violet-700 transition-colors hover:bg-violet-100 dark:bg-violet-950/50 dark:text-violet-300 dark:hover:bg-violet-900/60"
                                                                title="Buat Konfirmasi Barang dari Laporan Ini"
                                                            >
                                                                <PackageCheck
                                                                    class="h-3.5 w-3.5"
                                                                />
                                                                Konfirmasi
                                                            </Link>
                                                            <Link
                                                                href={`/superadmin/warehouse/stock-out/${report.detail_key}`}
                                                                class="inline-flex items-center gap-1 rounded-lg bg-cyan-50 px-2.5 py-1.5 text-xs font-semibold text-cyan-700 transition-colors hover:bg-cyan-100 dark:bg-cyan-950/50 dark:text-cyan-300 dark:hover:bg-cyan-900/60"
                                                                title="Lihat Detail Barang Keluar"
                                                            >
                                                                <Eye
                                                                    class="h-3.5 w-3.5"
                                                                />
                                                                Detail
                                                            </Link>
                                                        </div>
                                                    </td>
                                                </tr>
                                            {/each}
                                        </tbody>
                                    </table>
                                </div>
                            {/if}
                        </div>
                    {/each}
                </div>
            {/if}
        {:else}
            <!-- TAB 2: List Konfirmasi Barang -->
            {#if !hasKonfirmasiTable || !hasHppSyncCols}
                <div
                    class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-500" />
                    <div>
                        <div class="font-semibold">
                            {!hasKonfirmasiTable
                                ? 'Tabel konfirmasi_barang belum dimigrasi.'
                                : 'Kolom sinkronisasi HPP & Stock Out belum dimigrasi.'}
                        </div>
                        <p class="mt-0.5 text-xs opacity-90">
                            Jalankan
                            <code>php artisan migrate --path=database/migrations/2026_12_01_000001_add_hpp_and_stock_out_sync_to_konfirmasi_barang.php</code>
                            di terminal untuk mengaktifkan komparasi HPP & sinkronisasi ke Stock Out.
                        </p>
                    </div>
                </div>
            {/if}

            <!-- KPI Summary Tab List Konfirmasi -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Status Konfirmasi
                        </span>
                        <div
                            class="rounded-xl bg-violet-50 p-2 text-violet-500 dark:bg-violet-950/50"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {konfirmasiMetrics.applied_count}
                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                            diterapkan
                        </span>
                        <span class="text-xs font-normal text-slate-400">
                            / {konfirmasiMetrics.draft_count} draft
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Total {konfirmasiMetrics.total_records} barang awal tercatat
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            HPP Sebelum
                        </span>
                        <div
                            class="rounded-xl bg-slate-100 p-2 text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                        >
                            <DollarSign class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 truncate text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {formatRupiah(konfirmasiMetrics.total_hpp_awal)}
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Total modal HPP barang awal
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            HPP Sesudah
                        </span>
                        <div
                            class="rounded-xl bg-sky-50 p-2 text-sky-500 dark:bg-sky-950/50"
                        >
                            <ArrowRightLeft class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 truncate text-xl font-extrabold text-slate-800 dark:text-slate-100"
                    >
                        {formatRupiah(konfirmasiMetrics.total_hpp_konfirmasi)}
                    </div>
                    <div class="text-[11px] text-slate-400">
                        Total modal HPP barang konfirmasi
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between text-slate-500 dark:text-slate-400"
                    >
                        <span class="text-xs font-bold uppercase tracking-wider">
                            Selisih Profit / Minus
                        </span>
                        <div
                            class="rounded-xl p-2 {konfirmasiMetrics.total_selisih_profit >=
                            0
                                ? 'bg-emerald-50 text-emerald-500 dark:bg-emerald-950/50'
                                : 'bg-rose-50 text-rose-500 dark:bg-rose-950/50'}"
                        >
                            <TrendingUp class="h-4 w-4" />
                        </div>
                    </div>
                    <div
                        class="mt-1 truncate text-xl font-extrabold {konfirmasiMetrics.total_selisih_profit >
                        0
                            ? 'text-emerald-600 dark:text-emerald-400'
                            : konfirmasiMetrics.total_selisih_profit < 0
                              ? 'text-rose-600 dark:text-rose-400'
                              : 'text-slate-700 dark:text-slate-200'}"
                    >
                        {konfirmasiMetrics.total_selisih_profit > 0
                            ? `+${formatRupiah(konfirmasiMetrics.total_selisih_profit)}`
                            : formatRupiah(
                                  konfirmasiMetrics.total_selisih_profit
                              )}
                    </div>
                    <div class="text-[11px] text-slate-400">
                        HPP Sebelum - HPP Sesudah
                    </div>
                </div>
            </div>

            <div
                class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/70 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-800/40"
                >
                    <div>
                        <h2
                            class="text-sm font-bold text-slate-900 dark:text-white"
                        >
                            Daftar Konfirmasi Barang — {selectedPeriod?.name ?? 'Periode Aktif'}
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Total {konfirmasiBarangs.length.toLocaleString('id-ID')} barang awal • {totalKonfirmasiQty.toLocaleString('id-ID')} pcs barang konfirmasi
                        </p>
                    </div>
                </div>

                {#if konfirmasiBarangs.length === 0}
                    <div class="p-10 text-center">
                        <div
                            class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-violet-50 text-violet-600 dark:bg-violet-950/50 dark:text-violet-400"
                        >
                            <ListChecks class="h-6 w-6" />
                        </div>
                        <h3
                            class="text-base font-semibold text-slate-900 dark:text-white"
                        >
                            Belum Ada Data Konfirmasi Barang
                        </h3>
                        <p
                            class="mt-1 text-sm text-slate-500 dark:text-slate-400"
                        >
                            Klik tombol <strong>Tambah Konfirmasi Barang</strong> atau tombol <strong>Konfirmasi</strong> pada laporan periode barang keluar untuk mencatat data.
                        </p>
                    </div>
                {:else}
                    <div class="overflow-x-auto">
                        <table
                            class="w-full text-left text-xs text-slate-600 dark:text-slate-400"
                        >
                            <thead
                                class="border-b border-slate-200 bg-slate-50 font-semibold uppercase text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400"
                            >
                                <tr>
                                    <th class="px-4 py-3.5">Tanggal</th>
                                    <th class="px-4 py-3.5">
                                        Seller & Toko
                                    </th>
                                    <th class="px-4 py-3.5">Barang Awal</th>
                                    <th class="px-4 py-3.5">
                                        Barang Konfirmasi (Size & Qty)
                                    </th>
                                    <th class="px-4 py-3.5 text-right">
                                        Total Qty
                                    </th>
                                    <th class="px-4 py-3.5 text-right">
                                        Selisih Profit / Minus
                                    </th>
                                    <th class="px-4 py-3.5">Status</th>
                                    <th class="px-4 py-3.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-slate-100 dark:divide-slate-800"
                            >
                                {#each konfirmasiBarangs as kb (kb.id)}
                                    {@const selisih = Number(kb.selisih_profit ?? 0)}
                                    <tr
                                        class="align-top transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                                    >
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <div
                                                class="font-semibold text-slate-800 dark:text-slate-200"
                                            >
                                                {formatDate(kb.tanggal)}
                                            </div>
                                            <div
                                                class="mt-0.5 font-mono text-[10px] text-slate-400"
                                                title={kb.id}
                                            >
                                                {kb.id.slice(0, 8)}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <div
                                                class="font-semibold text-slate-800 dark:text-slate-200"
                                            >
                                                {kb.nama_seller}
                                            </div>
                                            <div
                                                class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400"
                                            >
                                                Toko: {kb.toko_seller}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <div
                                                class="inline-flex flex-wrap items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 dark:bg-slate-800"
                                            >
                                                <span
                                                    class="font-semibold text-slate-800 dark:text-slate-100"
                                                >
                                                    {kb.barang_awal}
                                                </span>
                                                {#if kb.size_awal}
                                                    <span
                                                        class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                                                    >
                                                        {kb.size_awal}
                                                    </span>
                                                {/if}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <button
                                                type="button"
                                                onclick={() =>
                                                    openDetailModal(kb)}
                                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-violet-200 bg-violet-50 px-3 py-1.5 text-xs font-semibold text-violet-700 transition-colors hover:bg-violet-100 dark:border-violet-900/60 dark:bg-violet-950/50 dark:text-violet-300 dark:hover:bg-violet-900/60"
                                            >
                                                <Eye class="h-3.5 w-3.5" />
                                                Lihat Detail ({kb.items_count ?? 0} item)
                                            </button>
                                        </td>
                                        <td
                                            class="whitespace-nowrap px-4 py-3.5 text-right"
                                        >
                                            <span
                                                class="text-sm font-extrabold text-violet-600 dark:text-violet-400"
                                            >
                                                {kb.total_qty.toLocaleString('id-ID')} pcs
                                            </span>
                                        </td>
                                        <td
                                            class="whitespace-nowrap px-4 py-3.5 text-right"
                                        >
                                            <div
                                                class="font-extrabold {selisih > 0
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : selisih < 0
                                                      ? 'text-rose-600 dark:text-rose-400'
                                                      : 'text-slate-500'}"
                                            >
                                                {selisih > 0
                                                    ? `+${formatRupiah(selisih)}`
                                                    : formatRupiah(selisih)}
                                            </div>
                                            <div
                                                class="mt-0.5 text-[10px] text-slate-400"
                                            >
                                                {formatRupiah(Number(kb.total_hpp_awal ?? 0))} → {formatRupiah(Number(kb.total_hpp_konfirmasi ?? 0))}
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            {#if kb.status === 'applied'}
                                                <div class="space-y-1">
                                                    <span
                                                        class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                                                    >
                                                        <CheckCircle2
                                                            class="h-3 w-3"
                                                        />
                                                        Diterapkan
                                                    </span>
                                                    {#if kb.applied_stock_out_key}
                                                        <div>
                                                            <Link
                                                                href={`/superadmin/warehouse/stock-out/${kb.applied_stock_out_key}`}
                                                                class="inline-flex items-center gap-1 text-[10px] font-semibold text-cyan-600 hover:underline dark:text-cyan-400"
                                                            >
                                                                Stock Out #{kb.applied_stock_out_id}
                                                                <ExternalLink
                                                                    class="h-2.5 w-2.5"
                                                                />
                                                            </Link>
                                                        </div>
                                                    {/if}
                                                </div>
                                            {:else}
                                                <span
                                                    class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                                                >
                                                    Draft
                                                </span>
                                            {/if}
                                        </td>
                                        <td
                                            class="whitespace-nowrap px-4 py-3.5 text-right"
                                        >
                                            <div
                                                class="inline-flex items-center gap-1"
                                            >
                                                {#if kb.status === 'applied'}
                                                    <button
                                                        type="button"
                                                        onclick={() =>
                                                            openRollbackModal(
                                                                kb
                                                            )}
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-100 dark:bg-rose-950/50 dark:text-rose-300 dark:hover:bg-rose-900/60"
                                                        title="Batalkan penerapan & kembalikan Stock Out + Stok Fisik"
                                                    >
                                                        <Undo2
                                                            class="h-3.5 w-3.5"
                                                        />
                                                        Rollback
                                                    </button>
                                                {:else}
                                                    {#if hasHppSyncCols}
                                                        <button
                                                            type="button"
                                                            onclick={() =>
                                                                openApplyModal(
                                                                    kb
                                                                )}
                                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 transition-colors hover:bg-emerald-100 dark:bg-emerald-950/50 dark:text-emerald-300 dark:hover:bg-emerald-900/60"
                                                            title="Komparasi & Terapkan ke Stock Out"
                                                        >
                                                            <ArrowRightLeft
                                                                class="h-3.5 w-3.5"
                                                            />
                                                            Terapkan
                                                        </button>
                                                    {/if}
                                                    <Link
                                                        href={`/superadmin/warehouse/konfirmasi-barang/${kb.id}/edit`}
                                                        class="rounded-lg p-2 text-amber-600 transition-colors hover:bg-amber-50 dark:hover:bg-amber-950/50"
                                                        title="Edit Konfirmasi Barang"
                                                    >
                                                        <Edit2 class="h-4 w-4" />
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onclick={() =>
                                                            openDeleteModal(kb)}
                                                        class="cursor-pointer rounded-lg p-2 text-rose-600 transition-colors hover:bg-rose-50 dark:hover:bg-rose-950/50"
                                                        title="Hapus Konfirmasi Barang"
                                                    >
                                                        <Trash2
                                                            class="h-4 w-4"
                                                        />
                                                    </button>
                                                {/if}
                                            </div>
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            </div>
        {/if}
    </div>

    <!-- Modal Detail Barang Konfirmasi (Size & Qty) -->
    <Modal
        show={isDetailModalOpen}
        title="Detail Barang Konfirmasi"
        maxWidth="2xl"
        onclose={closeDetailModal}
    >
        {#if detailRecord}
            <div class="space-y-4">
                <!-- Info Header -->
                <div
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 text-xs sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-950/50"
                >
                    <div>
                        <div class="text-[11px] text-slate-400">
                            Tanggal & Periode
                        </div>
                        <div
                            class="mt-0.5 font-semibold text-slate-800 dark:text-slate-100"
                        >
                            {formatDate(detailRecord.tanggal)} •
                            <span class="text-violet-600 dark:text-violet-400">
                                {detailRecord.periode}
                            </span>
                        </div>
                    </div>
                    <div>
                        <div class="text-[11px] text-slate-400">
                            Seller & Toko
                        </div>
                        <div
                            class="mt-0.5 font-semibold text-slate-800 dark:text-slate-100"
                        >
                            {detailRecord.nama_seller}
                            <span class="font-normal text-slate-500">
                                ({detailRecord.toko_seller})
                            </span>
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <div class="text-[11px] text-slate-400">
                            Barang Awal
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                            <span
                                class="rounded-lg bg-white px-2.5 py-1 font-bold text-slate-800 shadow-2xs ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700"
                            >
                                {detailRecord.barang_awal}
                            </span>
                            {#if detailRecord.size_awal}
                                <span
                                    class="rounded-md bg-amber-100 px-2 py-0.5 text-[11px] font-bold uppercase text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                                >
                                    Size: {detailRecord.size_awal}
                                </span>
                            {/if}
                        </div>
                    </div>
                </div>

                <!-- List Detail Items -->
                {#if isLoadingDetail}
                    <div
                        class="flex flex-col items-center justify-center gap-2 py-10 text-xs text-slate-500 dark:text-slate-400"
                    >
                        <Loader2 class="h-6 w-6 animate-spin text-violet-500" />
                        <span>Memuat daftar barang konfirmasi...</span>
                    </div>
                {:else if detailError}
                    <div
                        class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
                    >
                        {detailError}
                    </div>
                {:else if detailItems.length === 0}
                    <div
                        class="rounded-xl border border-slate-200 py-8 text-center text-xs text-slate-400 dark:border-slate-800"
                    >
                        Belum ada item barang konfirmasi.
                    </div>
                {:else}
                    <div
                        class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800"
                    >
                        <table
                            class="w-full text-left text-xs text-slate-600 dark:text-slate-300"
                        >
                            <thead
                                class="border-b border-slate-200 bg-slate-50 font-semibold uppercase text-slate-500 dark:border-slate-800 dark:bg-slate-800/60 dark:text-slate-400"
                            >
                                <tr>
                                    <th class="w-10 px-3 py-2.5 text-center">
                                        No
                                    </th>
                                    <th class="px-3 py-2.5">
                                        Barang Konfirmasi
                                    </th>
                                    <th class="px-3 py-2.5">Size</th>
                                    <th class="px-3 py-2.5 text-right">Qty</th>
                                    <th class="px-3 py-2.5 text-right">
                                        HPP /pcs
                                    </th>
                                    <th class="px-3 py-2.5 text-right">
                                        Subtotal HPP
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-slate-100 dark:divide-slate-800"
                            >
                                {#each detailItems as item, idx (item.id ?? idx)}
                                    <tr
                                        class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30"
                                    >
                                        <td
                                            class="px-3 py-2.5 text-center font-medium text-slate-400"
                                        >
                                            {idx + 1}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 font-semibold text-slate-800 dark:text-slate-100"
                                        >
                                            {item.barang_konfirmasi}
                                        </td>
                                        <td class="px-3 py-2.5">
                                            {#if item.size}
                                                <span
                                                    class="rounded-md bg-violet-100 px-2 py-0.5 text-[11px] font-bold uppercase text-violet-700 dark:bg-violet-950/60 dark:text-violet-300"
                                                >
                                                    {item.size}
                                                </span>
                                            {:else}
                                                <span class="text-slate-400">
                                                    -
                                                </span>
                                            {/if}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200"
                                        >
                                            {item.qty.toLocaleString('id-ID')} pcs
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right text-slate-600 dark:text-slate-300"
                                        >
                                            {formatRupiah(Number(item.hpp ?? 0))}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right font-bold text-slate-800 dark:text-slate-100"
                                        >
                                            {formatRupiah(
                                                Number(
                                                    item.subtotal_hpp ??
                                                        item.qty *
                                                            Number(
                                                                item.hpp ?? 0
                                                            )
                                                )
                                            )}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                            <tfoot
                                class="border-t border-slate-200 bg-violet-50/60 dark:border-slate-800 dark:bg-violet-950/30"
                            >
                                <tr>
                                    <td
                                        colspan="3"
                                        class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200"
                                    >
                                        Total Konfirmasi
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-extrabold text-violet-600 dark:text-violet-400"
                                    >
                                        {detailRecord.total_qty.toLocaleString('id-ID')} pcs
                                    </td>
                                    <td></td>
                                    <td
                                        class="px-3 py-2.5 text-right font-extrabold text-slate-900 dark:text-white"
                                    >
                                        {formatRupiah(
                                            Number(
                                                detailRecord.total_hpp_konfirmasi ??
                                                    0
                                            )
                                        )}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Before vs After Summary -->
                    {@const detSelisih = Number(detailRecord.selisih_profit ?? 0)}
                    <div
                        class="grid grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50/80 p-3 text-xs sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-950/50"
                    >
                        <div>
                            <div class="text-[10px] uppercase text-slate-400">
                                HPP Sebelum (Barang Awal)
                            </div>
                            <div
                                class="mt-0.5 font-bold text-slate-800 dark:text-slate-100"
                            >
                                {formatRupiah(Number(detailRecord.total_hpp_awal ?? 0))}
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase text-slate-400">
                                HPP Sesudah (Konfirmasi)
                            </div>
                            <div
                                class="mt-0.5 font-bold text-slate-800 dark:text-slate-100"
                            >
                                {formatRupiah(
                                    Number(
                                        detailRecord.total_hpp_konfirmasi ?? 0
                                    )
                                )}
                            </div>
                        </div>
                        <div class="sm:text-right">
                            <div class="text-[10px] uppercase text-slate-400">
                                Selisih Profit / Minus
                            </div>
                            <div
                                class="mt-0.5 text-sm font-extrabold {detSelisih > 0
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : detSelisih < 0
                                      ? 'text-rose-600 dark:text-rose-400'
                                      : 'text-slate-600'}"
                            >
                                {detSelisih > 0
                                    ? `+${formatRupiah(detSelisih)} (Profit Naik)`
                                    : detSelisih < 0
                                      ? `${formatRupiah(detSelisih)} (Minus)`
                                      : 'Rp 0 (Impas)'}
                            </div>
                        </div>
                    </div>
                {/if}

                <div class="flex items-center justify-end gap-2 pt-1">
                    {#if detailRecord.status !== 'applied'}
                        <Link
                            href={`/superadmin/warehouse/konfirmasi-barang/${detailRecord.id}/edit`}
                            class="inline-flex items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-700 transition-colors hover:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-300"
                        >
                            <Edit2 class="h-3.5 w-3.5" />
                            Edit Data
                        </Link>
                    {/if}
                    <button
                        type="button"
                        onclick={closeDetailModal}
                        class="cursor-pointer rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        {/if}
    </Modal>

    <!-- Modal Komparasi & Terapkan ke Stock Out -->
    <Modal
        show={isApplyModalOpen}
        title="Komparasi & Terapkan ke Stock Out"
        maxWidth="3xl"
        onclose={() => (isApplyModalOpen = false)}
    >
        {#if applyingRecord}
            <div class="space-y-4">
                <div
                    class="rounded-xl border border-violet-200/80 bg-violet-50/60 p-3.5 text-xs dark:border-violet-900/60 dark:bg-violet-950/30"
                >
                    <div class="font-bold text-slate-800 dark:text-slate-100">
                        Barang Awal: {applyingRecord.barang_awal}{applyingRecord.size_awal
                            ? ` (Size ${applyingRecord.size_awal})`
                            : ''} — {applyingRecord.total_qty} pcs
                    </div>
                    <div class="mt-0.5 text-slate-500 dark:text-slate-400">
                        Seller: <strong>{applyingRecord.nama_seller}</strong> •
                        Toko: <strong>{applyingRecord.toko_seller}</strong> •
                        Periode: <strong>{applyingRecord.periode}</strong>
                    </div>
                </div>

                {#if isLoadingCandidates}
                    <div
                        class="flex flex-col items-center justify-center gap-2 py-10 text-xs text-slate-500"
                    >
                        <Loader2 class="h-6 w-6 animate-spin text-violet-500" />
                        <span>Mencari transaksi Stock Out yang cocok...</span>
                    </div>
                {:else if applyModalMessage && applyCandidates.length === 0}
                    <div
                        class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs font-medium text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        {applyModalMessage}
                    </div>
                {:else if applyCandidates.length === 0}
                    <div
                        class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-950/50"
                    >
                        Tidak ditemukan transaksi Stock Out pada periode & toko ini yang memiliki SKU <strong>{applyingRecord.barang_awal}</strong> ({applyingRecord.size_awal ?? '-'}).
                    </div>
                {:else}
                    <div class="space-y-2.5">
                        <div
                            class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Pilih Transaksi Stock Out Tujuan ({applyCandidates.length} ditemukan):
                        </div>
                        <div class="max-h-72 space-y-2 overflow-y-auto pr-1">
                            {#each applyCandidates as cand (cand.id)}
                                <label
                                    class="flex cursor-pointer flex-col gap-2 rounded-xl border p-3.5 text-xs transition-colors {selectedCandidateId ===
                                    cand.id
                                        ? 'border-emerald-500 bg-emerald-50/50 ring-1 ring-emerald-500 dark:border-emerald-600 dark:bg-emerald-950/30'
                                        : 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800/50'} {!cand.is_sufficient
                                        ? 'cursor-not-allowed opacity-60'
                                        : ''}"
                                >
                                    <div
                                        class="flex flex-wrap items-center justify-between gap-2"
                                    >
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="radio"
                                                name="apply_stock_out_id"
                                                value={cand.id}
                                                disabled={!cand.is_sufficient}
                                                checked={selectedCandidateId ===
                                                    cand.id}
                                                onchange={() =>
                                                    (selectedCandidateId =
                                                        cand.id)}
                                                class="text-emerald-600 focus:ring-emerald-500"
                                            />
                                            <span
                                                class="font-bold text-slate-800 dark:text-slate-100"
                                            >
                                                Stock Out #{cand.id} • {formatDate(cand.date)}
                                            </span>
                                            <span
                                                class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                            >
                                                {cand.warehouse_name}
                                            </span>
                                        </div>
                                        <span
                                            class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {cand.is_sufficient
                                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                                                : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300'}"
                                        >
                                            Tersedia {cand.available_qty} pcs
                                            {cand.is_sufficient
                                                ? '(Cukup)'
                                                : `(Kurang, butuh ${applyingRecord.total_qty})`}
                                        </span>
                                    </div>

                                    <div
                                        class="grid grid-cols-1 gap-2 rounded-lg bg-slate-50/80 p-2.5 sm:grid-cols-3 dark:bg-slate-950/60"
                                    >
                                        <div>
                                            <div
                                                class="text-[10px] text-slate-400"
                                            >
                                                HPP Awal ({applyingRecord.total_qty} × {formatRupiah(cand.hpp_awal_unit)})
                                            </div>
                                            <div
                                                class="font-bold text-slate-700 dark:text-slate-200"
                                            >
                                                {formatRupiah(cand.total_hpp_awal)}
                                            </div>
                                        </div>
                                        <div>
                                            <div
                                                class="text-[10px] text-slate-400"
                                            >
                                                HPP Konfirmasi Baru
                                            </div>
                                            <div
                                                class="font-bold text-slate-700 dark:text-slate-200"
                                            >
                                                {formatRupiah(
                                                    cand.total_hpp_konfirmasi
                                                )}
                                            </div>
                                        </div>
                                        <div class="sm:text-right">
                                            <div
                                                class="text-[10px] text-slate-400"
                                            >
                                                Selisih Profit / Minus
                                            </div>
                                            <div
                                                class="font-extrabold {cand.selisih_profit >
                                                0
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : cand.selisih_profit < 0
                                                      ? 'text-rose-600 dark:text-rose-400'
                                                      : 'text-slate-500'}"
                                            >
                                                {cand.selisih_profit > 0
                                                    ? `+${formatRupiah(cand.selisih_profit)} (Profit Naik)`
                                                    : cand.selisih_profit < 0
                                                      ? `${formatRupiah(cand.selisih_profit)} (Minus)`
                                                      : 'Rp 0 (Impas)'}
                                            </div>
                                        </div>
                                    </div>
                                </label>
                            {/each}
                        </div>

                        <div
                            class="rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-[11px] text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                        >
                            <strong>Catatan:</strong> Saat diterapkan, baris SKU awal pada Stock Out akan dipecah/diganti sesuai barang konfirmasi, <strong>stok fisik gudang otomatis disesuaikan</strong> (+barang awal, -barang konfirmasi), dan HPP/profit transaksi akan dihitung ulang.
                        </div>
                    </div>
                {/if}

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        onclick={() => (isApplyModalOpen = false)}
                        class="cursor-pointer rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        disabled={!selectedCandidateId || isApplying}
                        onclick={submitApply}
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white shadow-md shadow-emerald-600/20 transition-colors hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                        {isApplying
                            ? 'Menerapkan...'
                            : 'Terapkan ke Stock Out'}
                    </button>
                </div>
            </div>
        {/if}
    </Modal>

    <!-- Rollback Confirmation -->
    <ConfirmDialog
        show={isRollbackOpen}
        title="Rollback Konfirmasi Barang"
        message={`Batalkan penerapan konfirmasi "${rollbackRecord?.barang_awal ?? ''}" dari Stock Out #${rollbackRecord?.applied_stock_out_id ?? ''}? Item Stock Out, HPP, dan stok fisik gudang akan dikembalikan ke kondisi semula.`}
        confirmText="Ya, Rollback"
        onconfirm={confirmRollback}
        oncancel={() => (isRollbackOpen = false)}
    />

    <!-- Delete Confirmation -->
    <ConfirmDialog
        show={isDeleteOpen}
        title="Hapus Data Konfirmasi Barang"
        message={`Apakah Anda yakin ingin menghapus data konfirmasi barang "${deletingRecord?.barang_awal ?? ''}" milik ${deletingRecord?.nama_seller ?? ''}?`}
        confirmText="Hapus Data"
        onconfirm={confirmDelete}
        oncancel={() => (isDeleteOpen = false)}
    />
</AdminLayout>
