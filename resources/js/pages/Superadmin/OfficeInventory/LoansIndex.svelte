<script lang="ts">
    import { onDestroy } from 'svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Modal from '@/components/Modal.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import Pagination from '@/components/Pagination.svelte';
    import { router, Link, usePage } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import {
        HandHelping,
        Plus,
        Search,
        MonitorSmartphone,
        CornerDownLeft,
        FileText,
        Trash2,
        Eye,
        Users,
        AlertTriangle,
        CheckCircle2,
        DollarSign,
        RotateCcw,
        Layers,
        List,
        Clock,
        Phone,
        User,
        ChevronDown,
        ChevronRight,
        X,
        Loader2,
        MessageCircle,
    } from '@lucide/svelte';

    interface LoanRecord {
        id: number;
        uuid: string;
        loan_code: string;
        office_asset_id: number;
        asset_code: string;
        asset_name: string;
        asset_category: string;
        brand_model: string | null;
        serial_number: string | null;
        unit_price: number;
        seller_id: number;
        seller_name: string;
        seller_phone: string | null;
        borrower_pic: string | null;
        borrower_phone: string | null;
        qty: number;
        returned_qty: number;
        remaining_qty: number;
        borrow_date: string | null;
        due_date: string | null;
        return_date: string | null;
        days_borrowed?: number;
        days_until_due?: number | null;
        status: string;
        is_active: boolean;
        is_overdue: boolean;
        condition_out: string;
        condition_in: string | null;
        purpose: string | null;
        note: string | null;
        return_note: string | null;
        handover_photo_url: string | null;
        return_photo_url: string | null;
        handed_by_name: string;
        received_by_name: string | null;
        pdf_url: string;
    }

    interface PaginationLink {
        url: string | null;
        label: string;
        active: boolean;
    }

    interface PaginatedLoans {
        data: LoanRecord[];
        links?: PaginationLink[];
        total?: number;
        from?: number | null;
        to?: number | null;
    }

    interface SellerHolding {
        seller_id: number;
        seller_name: string;
        seller_phone: string | null;
        active_loan_count: number;
        total_held_units: number;
        overdue_count: number;
        total_held_value: number;
        items: LoanRecord[];
    }

    interface AssetOption {
        id: number;
        uuid: string;
        asset_code: string;
        name: string;
        category: string;
        brand_model: string | null;
        serial_number: string | null;
        available_qty: number;
        total_qty: number;
        condition: string;
    }

    interface SellerOption {
        id: number;
        seller_name: string;
        phone?: string | null;
    }

    let {
        loans = { data: [], links: [], total: 0, from: null, to: null },
        sellerHoldings = [],
        assets = [],
        sellers = [],
        metrics = {
            active_borrowed_units: 0,
            active_borrower_sellers: 0,
            overdue_loans: 0,
            returned_loans: 0,
            problem_loans: 0,
            active_asset_value: 0,
        },
        filters = {
            search: '',
            status: '',
            seller_id: '',
            office_asset_id: '',
        },
    }: {
        loans: PaginatedLoans | LoanRecord[];
        sellerHoldings: SellerHolding[];
        assets?: AssetOption[];
        sellers?: SellerOption[];
        metrics?: {
            active_borrowed_units: number;
            active_borrower_sellers: number;
            overdue_loans: number;
            returned_loans: number;
            problem_loans: number;
            active_asset_value: number;
        };
        filters?: {
            search?: string;
            status?: string;
            seller_id?: string | number | null;
            office_asset_id?: string | number | null;
        };
    } = $props();

    const pageState = usePage();
    let formErrors = $derived((pageState.props.errors ?? {}) as Record<string, string>);

    let loanRows = $derived(Array.isArray(loans) ? loans : (loans?.data ?? []));
    let paginationLinks = $derived(Array.isArray(loans) ? [] : (loans?.links ?? []));
    let totalLoanRecords = $derived(Array.isArray(loans) ? loans.length : (loans?.total ?? loanRows.length));

    let search = $state('');
    let statusFilter = $state('');
    let sellerIdFilter = $state('');
    let assetIdFilter = $state('');
    let activeTab = $state<'holdings' | 'all'>('holdings');
    let isFiltering = $state(false);
    let collapsedSellers = $state<Record<number, boolean>>({});

    let searchTimer: ReturnType<typeof setTimeout> | null = null;

    $effect(() => {
        search = String(filters.search ?? '');
        statusFilter = String(filters.status ?? '');
        sellerIdFilter = String(filters.seller_id ?? '');
        assetIdFilter = String(filters.office_asset_id ?? '');
        if (filters.status === 'returned' || filters.status === 'problem') {
            activeTab = 'all';
        }
    });

    onDestroy(() => {
        if (searchTimer) clearTimeout(searchTimer);
        revokeCreatePreview();
        revokeReturnPreview();
    });

    // Create Loan Modal State
    let isCreateLoanOpen = $state(false);
    let isSubmittingCreate = $state(false);
    let cSellerSearch = $state('');
    let cAssetSearch = $state('');
    let cAssetId = $state('');
    let cSellerId = $state('');
    let cBorrowerPic = $state('');
    let cBorrowerPhone = $state('');
    let cQty = $state(1);
    let cBorrowDate = $state(new Date().toISOString().slice(0, 10));
    let cDueDate = $state('');
    let cConditionOut = $state('baik');
    let cPurpose = $state('');
    let cNote = $state('');
    let cPhotoFile = $state<File | null>(null);
    let cPhotoPreviewUrl = $state<string | null>(null);

    let borrowableAssets = $derived(assets.filter((a) => a.available_qty > 0));
    let filteredModalSellers = $derived.by(() => {
        const q = cSellerSearch.trim().toLowerCase();
        if (!q) return sellers;
        return sellers.filter((s) => s.seller_name.toLowerCase().includes(q));
    });
    let filteredModalAssets = $derived.by(() => {
        const q = cAssetSearch.trim().toLowerCase();
        if (!q) return borrowableAssets;
        return borrowableAssets.filter(
            (a) =>
                a.name.toLowerCase().includes(q) ||
                a.asset_code.toLowerCase().includes(q) ||
                (a.serial_number ?? '').toLowerCase().includes(q)
        );
    });
    let selectedCreateAsset = $derived(assets.find((a) => String(a.id) === String(cAssetId)) ?? null);

    // Return Loan Modal State
    let isReturnOpen = $state(false);
    let returnTargetLoan = $state<LoanRecord | null>(null);
    let isSubmittingReturn = $state(false);
    let rQty = $state(1);
    let rDate = $state(new Date().toISOString().slice(0, 10));
    let rConditionIn = $state('baik');
    let rNote = $state('');
    let rPhotoFile = $state<File | null>(null);
    let rPhotoPreviewUrl = $state<string | null>(null);

    const RETURN_CONDITIONS = [
        {
            value: 'baik',
            title: 'Baik / Normal',
            desc: 'Stok kembali siap pakai',
            activeCls: 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 ring-2 ring-emerald-500/20',
        },
        {
            value: 'rusak_ringan',
            title: 'Rusak Ringan',
            desc: 'Masih layak dipakai',
            activeCls: 'border-amber-500 bg-amber-50/70 dark:bg-amber-950/40 text-amber-800 dark:text-amber-200 ring-2 ring-amber-500/20',
        },
        {
            value: 'rusak_berat',
            title: 'Rusak Berat',
            desc: 'Masuk stok rusak/servis',
            activeCls: 'border-rose-500 bg-rose-50/70 dark:bg-rose-950/40 text-rose-800 dark:text-rose-200 ring-2 ring-rose-500/20',
        },
        {
            value: 'hilang',
            title: 'Hilang',
            desc: 'Masuk catatan hilang',
            activeCls: 'border-rose-600 bg-rose-100/70 dark:bg-rose-950/60 text-rose-900 dark:text-rose-200 ring-2 ring-rose-600/20',
        },
    ];

    // Detail Modal State
    let isDetailOpen = $state(false);
    let detailLoan = $state<LoanRecord | null>(null);

    // Delete / Cancel Modal
    let isDeleteOpen = $state(false);
    let deleteTargetLoan = $state<LoanRecord | null>(null);

    function revokeCreatePreview() {
        if (cPhotoPreviewUrl && cPhotoPreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(cPhotoPreviewUrl);
        }
        cPhotoPreviewUrl = null;
    }

    function revokeReturnPreview() {
        if (rPhotoPreviewUrl && rPhotoPreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(rPhotoPreviewUrl);
        }
        rPhotoPreviewUrl = null;
    }

    function applyFilter() {
        if (searchTimer) clearTimeout(searchTimer);
        isFiltering = true;
        router.get(
            '/superadmin/office-inventory/loans',
            {
                search: search.trim() || undefined,
                status: statusFilter || undefined,
                seller_id: sellerIdFilter || undefined,
                office_asset_id: assetIdFilter || undefined,
            },
            {
                only: ['loans', 'sellerHoldings', 'metrics', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => {
                    isFiltering = false;
                },
            }
        );
    }

    function handleSearchInput() {
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            applyFilter();
        }, 300);
    }

    function clearSearch() {
        search = '';
        applyFilter();
    }

    function selectKpiStatus(nextStatus: string, targetTab: 'holdings' | 'all') {
        statusFilter = statusFilter === nextStatus ? '' : nextStatus;
        activeTab = statusFilter === '' ? 'holdings' : targetTab;
        applyFilter();
    }

    function resetFilter() {
        if (searchTimer) clearTimeout(searchTimer);
        search = '';
        statusFilter = '';
        sellerIdFilter = '';
        assetIdFilter = '';
        applyFilter();
    }

    function toggleAllSellerCards() {
        const anyOpen = sellerHoldings.some((sh) => !collapsedSellers[sh.seller_id]);
        const next: Record<number, boolean> = {};
        if (anyOpen) {
            for (const sh of sellerHoldings) {
                next[sh.seller_id] = true;
            }
        }
        collapsedSellers = next;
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
        const parts = dateStr.split('-');
        if (parts.length === 3) {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            return `${parts[2]} ${months[parseInt(parts[1], 10) - 1] ?? parts[1]} ${parts[0]}`;
        }
        return dateStr;
    }

    function formatWhatsappUrl(rawPhone: string | null | undefined, sellerName: string, overdueCount = 0): string | null {
        if (!rawPhone) return null;
        let digits = rawPhone.replace(/[^\d]/g, '');
        if (digits.length < 8) return null;
        if (digits.startsWith('0')) {
            digits = '62' + digits.slice(1);
        } else if (!digits.startsWith('62')) {
            digits = '62' + digits;
        }
        const msg = overdueCount > 0
            ? `Halo Kak ${sellerName}, izin konfirmasi terkait peminjaman inventaris kantor yang sudah melewati batas tanggal pengembalian.`
            : `Halo Kak ${sellerName}, izin konfirmasi terkait peminjaman barang inventaris kantor.`;
        return `https://wa.me/${digits}?text=${encodeURIComponent(msg)}`;
    }

    function getDueTimingText(item: LoanRecord): { text: string; cls: string } | null {
        if (!item.is_active) return null;
        if (item.days_until_due !== null && item.days_until_due !== undefined) {
            if (item.days_until_due < 0) {
                return {
                    text: `Terlambat ${Math.abs(item.days_until_due)} hari`,
                    cls: 'bg-rose-100 text-rose-700 dark:bg-rose-950/70 dark:text-rose-300 font-bold',
                };
            }
            if (item.days_until_due === 0) {
                return {
                    text: 'Jatuh tempo hari ini',
                    cls: 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 font-bold',
                };
            }
            if (item.days_until_due <= 3) {
                return {
                    text: `Sisa ${item.days_until_due} hari`,
                    cls: 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300 font-semibold',
                };
            }
            return {
                text: `Sisa ${item.days_until_due} hari`,
                cls: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            };
        }
        if (item.days_borrowed !== undefined && item.days_borrowed > 0) {
            return {
                text: `${item.days_borrowed} hari dipinjam`,
                cls: 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
            };
        }
        return null;
    }

    function getStatusBadge(loan: LoanRecord) {
        if (loan.is_overdue) {
            return {
                label: 'Jatuh Tempo',
                cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-900/60',
            };
        }
        if (loan.status === 'borrowed') {
            return {
                label: 'Dipinjam',
                cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-900/60',
            };
        }
        if (loan.status === 'partial_returned') {
            return {
                label: `Kembali ${loan.returned_qty}/${loan.qty}`,
                cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-900/60',
            };
        }
        if (loan.status === 'returned') {
            return {
                label: 'Dikembalikan',
                cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-900/60',
            };
        }
        return {
            label: 'Rusak / Hilang',
            cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-900/60',
        };
    }

    function formatConditionLabel(cond: string | null): string {
        if (!cond) return '-';
        if (cond === 'baik') return 'Baik';
        if (cond === 'rusak_ringan') return 'Rusak Ringan';
        if (cond === 'rusak_berat') return 'Rusak Berat';
        if (cond === 'hilang') return 'Hilang';
        return cond;
    }

    function openCreateModal(preselectedSellerId?: number) {
        revokeCreatePreview();
        cSellerSearch = '';
        cAssetSearch = '';
        cAssetId = borrowableAssets[0] ? String(borrowableAssets[0].id) : '';
        cSellerId = preselectedSellerId ? String(preselectedSellerId) : '';
        cBorrowerPic = '';
        cBorrowerPhone = '';
        if (preselectedSellerId) {
            const found = sellers.find((s) => s.id === preselectedSellerId);
            if (found) {
                cBorrowerPic = found.seller_name;
                cBorrowerPhone = found.phone ?? '';
            }
        }
        cQty = 1;
        cBorrowDate = new Date().toISOString().slice(0, 10);
        cDueDate = '';
        cConditionOut = 'baik';
        cPurpose = '';
        cNote = '';
        cPhotoFile = null;
        isCreateLoanOpen = true;
    }

    function handleCreateSellerChange() {
        const found = sellers.find((s) => String(s.id) === String(cSellerId));
        if (found) {
            cBorrowerPic = found.seller_name;
            cBorrowerPhone = found.phone ?? '';
        }
    }

    function handleCreatePhotoChange(e: Event) {
        revokeCreatePreview();
        const files = (e.currentTarget as HTMLInputElement).files;
        const file = files && files.length > 0 ? files[0] : null;
        cPhotoFile = file;
        if (file) {
            cPhotoPreviewUrl = URL.createObjectURL(file);
        }
    }

    function submitCreateLoan(e: SubmitEvent) {
        e.preventDefault();
        isSubmittingCreate = true;

        const payload: Record<string, any> = {
            office_asset_id: Number(cAssetId),
            seller_id: Number(cSellerId),
            borrower_pic: cBorrowerPic || null,
            borrower_phone: cBorrowerPhone || null,
            qty: Number(cQty || 1),
            borrow_date: cBorrowDate,
            due_date: cDueDate || null,
            condition_out: cConditionOut,
            purpose: cPurpose || null,
            note: cNote || null,
        };
        if (cPhotoFile) {
            payload.handover_photo = cPhotoFile;
        }

        router.post('/superadmin/office-inventory/loans', payload, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isCreateLoanOpen = false;
                revokeCreatePreview();
                toast.success('Peminjaman barang inventaris berhasil dicatat.');
            },
            onFinish: () => {
                isSubmittingCreate = false;
            },
        });
    }

    function openReturnModal(loan: LoanRecord) {
        revokeReturnPreview();
        returnTargetLoan = loan;
        rQty = loan.remaining_qty;
        rDate = new Date().toISOString().slice(0, 10);
        rConditionIn = 'baik';
        rNote = '';
        rPhotoFile = null;
        isReturnOpen = true;
    }

    function handleReturnPhotoChange(e: Event) {
        revokeReturnPreview();
        const files = (e.currentTarget as HTMLInputElement).files;
        const file = files && files.length > 0 ? files[0] : null;
        rPhotoFile = file;
        if (file) {
            rPhotoPreviewUrl = URL.createObjectURL(file);
        }
    }

    function submitReturnLoan(e: SubmitEvent) {
        e.preventDefault();
        if (!returnTargetLoan) return;
        isSubmittingReturn = true;

        const payload: Record<string, any> = {
            return_qty: Number(rQty || 1),
            return_date: rDate,
            condition_in: rConditionIn,
            return_note: rNote || null,
        };
        if (rPhotoFile) {
            payload.return_photo = rPhotoFile;
        }

        router.post(`/superadmin/office-inventory/loans/${returnTargetLoan.uuid}/return`, payload, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isReturnOpen = false;
                revokeReturnPreview();
                toast.success('Pengembalian barang inventaris kantor berhasil disimpan.');
            },
            onFinish: () => {
                isSubmittingReturn = false;
            },
        });
    }

    function openDetailModal(loan: LoanRecord) {
        detailLoan = loan;
        isDetailOpen = true;
    }

    function openDeleteModal(loan: LoanRecord) {
        deleteTargetLoan = loan;
        isDeleteOpen = true;
    }

    function confirmDeleteLoan() {
        if (!deleteTargetLoan) return;
        router.delete(`/superadmin/office-inventory/loans/${deleteTargetLoan.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                isDeleteOpen = false;
            },
        });
    }
</script>

<AdminLayout
    title="Peminjaman Inventaris Kantor oleh Seller"
    breadcrumbs={[{ name: 'Inventaris Kantor' }, { name: 'Peminjaman Seller' }]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600/10 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                    <HandHelping class="h-5 w-5" />
                </span>
                <span>Peminjaman Barang Kantor oleh Seller</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Pantau aset kantor di tangan Seller, durasi & jatuh tempo pengembalian, serta cetak Berita Acara PDF
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Link
                href="/superadmin/office-inventory/assets"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3.5 py-2.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
            >
                <MonitorSmartphone class="h-4 w-4 text-indigo-500" />
                Data Barang Kantor
            </Link>

            <button
                type="button"
                onclick={() => openCreateModal()}
                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-600/25 hover:bg-indigo-700 transition-colors"
            >
                <Plus class="h-4 w-4" />
                Catat Peminjaman Seller
            </button>
        </div>
    </div>

    <!-- Interactive KPI Quick-Filter Cards -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
        <!-- 1. Unit Sedang Dipinjam -->
        <button
            type="button"
            onclick={() => selectKpiStatus('active', 'holdings')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {statusFilter === 'active'
                ? 'border-amber-500 ring-2 ring-amber-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-amber-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">Sedang Dipinjam</span>
                <div class="p-2 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400">
                    <HandHelping class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-amber-600 dark:text-amber-400">
                {metrics.active_borrowed_units.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">unit</span>
            </div>
            <div class="text-[11px] text-slate-400">Aktif di tangan seller</div>
        </button>

        <!-- 2. Jumlah Seller Peminjam -->
        <button
            type="button"
            onclick={() => {
                statusFilter = '';
                activeTab = 'holdings';
                applyFilter();
            }}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {statusFilter === '' && activeTab === 'holdings'
                ? 'border-indigo-400 dark:border-indigo-500 ring-2 ring-indigo-500/15'
                : 'border-slate-200 dark:border-slate-800 hover:border-indigo-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Seller Peminjam</span>
                <div class="p-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400">
                    <Users class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-slate-800 dark:text-slate-100">
                {metrics.active_borrower_sellers} <span class="text-xs font-semibold text-slate-400">mitra</span>
            </div>
            <div class="text-[11px] text-slate-400">Lihat rekap per seller</div>
        </button>

        <!-- 3. Lewat Jatuh Tempo -->
        <button
            type="button"
            onclick={() => selectKpiStatus('overdue', 'holdings')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {statusFilter === 'overdue'
                ? 'border-rose-500 ring-2 ring-rose-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-rose-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Jatuh Tempo</span>
                <div class="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400">
                    <Clock class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold {metrics.overdue_loans > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400'}">
                {metrics.overdue_loans} <span class="text-xs font-semibold text-slate-400">pinjaman</span>
            </div>
            <div class="text-[11px] text-slate-400">Klik filter terlambat</div>
        </button>

        <!-- 4. Selesai Dikembalikan -->
        <button
            type="button"
            onclick={() => selectKpiStatus('returned', 'all')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {statusFilter === 'returned'
                ? 'border-emerald-500 ring-2 ring-emerald-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-emerald-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Sudah Kembali</span>
                <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400">
                    <CheckCircle2 class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400">
                {metrics.returned_loans} <span class="text-xs font-semibold text-slate-400">transaksi</span>
            </div>
            <div class="text-[11px] text-slate-400">
                {#if metrics.problem_loans > 0}
                    <span class="text-rose-500 font-semibold">{metrics.problem_loans} catatan rusak/hilang</span>
                {:else}
                    Riwayat selesai kembali
                {/if}
            </div>
        </button>

        <!-- 5. Nilai Aset Dipinjam -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Nilai Aset Dipinjam</span>
                <div class="p-2 rounded-xl bg-violet-50 dark:bg-violet-950/50 text-violet-600 dark:text-violet-400">
                    <DollarSign class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-violet-600 dark:text-violet-400 truncate" title={formatRupiah(metrics.active_asset_value)}>
                {formatRupiah(metrics.active_asset_value)}
            </div>
            <div class="text-[11px] text-slate-400">Nilai barang aktif di seller</div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="mb-5 rounded-2xl bg-white dark:bg-slate-900 p-3.5 shadow-xs border border-slate-200 dark:border-slate-800 flex flex-col md:flex-row flex-wrap items-center gap-3">
        <div class="relative w-full sm:w-auto flex-1 min-w-[210px]">
            {#if isFiltering}
                <Loader2 class="absolute left-3 top-2.5 h-3.5 w-3.5 text-indigo-500 animate-spin" />
            {:else}
                <Search class="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
            {/if}
            <input
                type="text"
                bind:value={search}
                oninput={handleSearchInput}
                onkeyup={(e) => e.key === 'Enter' && applyFilter()}
                placeholder="Ketik No. BA, nama seller, PIC, barang, atau SN..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-8 pr-8 py-2 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-shadow"
            />
            {#if search}
                <button
                    type="button"
                    onclick={clearSearch}
                    class="absolute right-2.5 top-2 rounded p-0.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                    title="Bersihkan pencarian"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            {/if}
        </div>

        <div class="w-full sm:w-auto min-w-[165px]">
            <select
                bind:value={sellerIdFilter}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Seller / Mitra</option>
                {#each sellers as s}
                    <option value={String(s.id)}>{s.seller_name}</option>
                {/each}
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[175px]">
            <select
                bind:value={assetIdFilter}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Barang Kantor</option>
                {#each assets as a}
                    <option value={String(a.id)}>{a.asset_code} — {a.name}</option>
                {/each}
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[160px]">
            <select
                bind:value={statusFilter}
                onchange={() => {
                    if (statusFilter === 'returned' || statusFilter === 'problem') {
                        activeTab = 'all';
                    }
                    applyFilter();
                }}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Status</option>
                <option value="active">Masih Dipinjam (Aktif)</option>
                <option value="overdue">Terlambat / Jatuh Tempo</option>
                <option value="returned">Sudah Dikembalikan</option>
                <option value="problem">Bermasalah (Rusak / Hilang)</option>
            </select>
        </div>

        {#if search || statusFilter || sellerIdFilter || assetIdFilter}
            <button
                type="button"
                onclick={resetFilter}
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 px-3 py-2 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
            >
                <RotateCcw class="h-3.5 w-3.5" />
                Reset
            </button>
        {/if}
    </div>

    <!-- View Mode Tabs -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-1 shadow-xs">
            <button
                type="button"
                onclick={() => (activeTab = 'holdings')}
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors {activeTab === 'holdings'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'}"
            >
                <Layers class="h-3.5 w-3.5" />
                Siapa Pegang Apa ({sellerHoldings.length} Seller)
            </button>
            <button
                type="button"
                onclick={() => (activeTab = 'all')}
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors {activeTab === 'all'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'}"
            >
                <List class="h-3.5 w-3.5" />
                Semua Riwayat Transaksi ({totalLoanRecords})
            </button>
        </div>

        {#if activeTab === 'holdings' && sellerHoldings.length > 1}
            <button
                type="button"
                onclick={toggleAllSellerCards}
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
            >
                <ChevronDown class="h-3.5 w-3.5" />
                {sellerHoldings.some((sh) => !collapsedSellers[sh.seller_id]) ? 'Ringkas Semua Kartu' : 'Buka Semua Kartu'}
            </button>
        {/if}
    </div>

    <div class="transition-opacity duration-150 {isFiltering ? 'opacity-70' : 'opacity-100'}">
        {#if activeTab === 'holdings'}
            <!-- TAB 1: Rekap Per Seller ("Siapa Pegang Apa") -->
            {#if sellerHoldings.length > 0}
                <div class="space-y-3.5 mb-6">
                    {#each sellerHoldings as sh (sh.seller_id)}
                        {@const isCollapsed = Boolean(collapsedSellers[sh.seller_id])}
                        {@const waUrl = formatWhatsappUrl(sh.seller_phone, sh.seller_name, sh.overdue_count)}
                        <div class="rounded-2xl bg-white dark:bg-slate-900 border {sh.overdue_count > 0
                            ? 'border-rose-200 dark:border-rose-900/60'
                            : 'border-slate-200 dark:border-slate-800'} shadow-xs overflow-hidden">
                            <!-- Card Header -->
                            <div class="px-5 py-3.5 bg-slate-50/70 dark:bg-slate-800/40 flex flex-wrap items-center justify-between gap-3 {isCollapsed ? '' : 'border-b border-slate-200/80 dark:border-slate-800'}">
                                <button
                                    type="button"
                                    onclick={() => (collapsedSellers[sh.seller_id] = !isCollapsed)}
                                    class="flex items-center gap-3 text-left group"
                                >
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {sh.overdue_count > 0
                                        ? 'bg-rose-600'
                                        : 'bg-indigo-600'} text-white font-bold text-xs shadow-xs">
                                        {sh.seller_name.slice(0, 2).toUpperCase()}
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold text-slate-800 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 flex flex-wrap items-center gap-2">
                                            <span>{sh.seller_name}</span>
                                            {#if sh.overdue_count > 0}
                                                <span class="rounded-md bg-rose-100 dark:bg-rose-950/70 px-2 py-0.5 text-[10px] font-extrabold text-rose-700 dark:text-rose-300">
                                                    {sh.overdue_count} Terlambat
                                                </span>
                                            {/if}
                                            {#if isCollapsed}
                                                <ChevronRight class="h-4 w-4 text-slate-400" />
                                            {:else}
                                                <ChevronDown class="h-4 w-4 text-slate-400" />
                                            {/if}
                                        </div>
                                        {#if sh.seller_phone}
                                            <div class="text-[11px] text-slate-500 flex items-center gap-1">
                                                <Phone class="h-3 w-3" />
                                                <span>{sh.seller_phone}</span>
                                            </div>
                                        {/if}
                                    </div>
                                </button>

                                <div class="flex flex-wrap items-center gap-2.5 text-xs">
                                    <div class="rounded-xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-700 px-3 py-1.5 flex items-center gap-3">
                                        <div>
                                            <span class="block text-[10px] uppercase text-slate-400">Dipegang</span>
                                            <span class="font-extrabold text-amber-600 dark:text-amber-400">{sh.total_held_units} unit</span>
                                        </div>
                                        {#if sh.total_held_value > 0}
                                            <div class="border-l border-slate-200 dark:border-slate-700 pl-3">
                                                <span class="block text-[10px] uppercase text-slate-400">Nilai Aset</span>
                                                <span class="font-extrabold text-violet-600 dark:text-violet-400">{formatRupiah(sh.total_held_value)}</span>
                                            </div>
                                        {/if}
                                    </div>

                                    {#if waUrl}
                                        <a
                                            href={waUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 rounded-xl border border-emerald-200 dark:border-emerald-900/60 bg-emerald-50/80 dark:bg-emerald-950/40 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 transition-colors"
                                            title="Hubungi Seller via WhatsApp"
                                        >
                                            <MessageCircle class="h-3.5 w-3.5" />
                                            WA
                                        </a>
                                    {/if}

                                    <button
                                        type="button"
                                        onclick={() => openCreateModal(sh.seller_id)}
                                        class="inline-flex items-center gap-1 rounded-xl border border-indigo-200 dark:border-indigo-900/60 bg-indigo-50/80 dark:bg-indigo-950/40 px-2.5 py-1.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 transition-colors"
                                        title="Tambah pinjaman barang lain untuk seller ini"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                        Pinjam Lagi
                                    </button>
                                </div>
                            </div>

                            {#if !isCollapsed}
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                                        <thead class="bg-slate-50/40 dark:bg-slate-900 uppercase text-[10px] font-semibold text-slate-500 border-b border-slate-100 dark:border-slate-800">
                                            <tr>
                                                <th class="px-4 py-2.5">No. BA</th>
                                                <th class="px-4 py-2.5">Barang Kantor</th>
                                                <th class="px-4 py-2.5">PIC Penerima</th>
                                                <th class="px-4 py-2.5">Sisa Unit</th>
                                                <th class="px-4 py-2.5">Tgl Pinjam & Durasi</th>
                                                <th class="px-4 py-2.5">Keperluan</th>
                                                <th class="px-4 py-2.5 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                            {#each sh.items as item (item.uuid)}
                                                {@const timing = getDueTimingText(item)}
                                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                                    <td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-400 whitespace-nowrap">
                                                        {item.loan_code}
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="font-bold text-slate-800 dark:text-slate-100">{item.asset_name}</div>
                                                        <div class="text-[11px] text-slate-400">
                                                            <span class="font-mono">{item.asset_code}</span> • {item.asset_category}{item.serial_number ? ` • SN: ${item.serial_number}` : ''}
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap">
                                                        <div class="font-medium text-slate-700 dark:text-slate-200">{item.borrower_pic || item.seller_name}</div>
                                                        {#if item.borrower_phone}
                                                            <div class="text-[10px] text-slate-400">{item.borrower_phone}</div>
                                                        {/if}
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap">
                                                        <span class="rounded-md bg-amber-100 dark:bg-amber-950/60 px-2 py-0.5 font-extrabold text-amber-800 dark:text-amber-300">
                                                            {item.remaining_qty} unit
                                                        </span>
                                                        {#if item.returned_qty > 0}
                                                            <div class="mt-0.5 text-[10px] text-sky-600 dark:text-sky-400">
                                                                Dicicil {item.returned_qty}/{item.qty}
                                                            </div>
                                                        {/if}
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap">
                                                        <div class="text-slate-700 dark:text-slate-200 font-medium">{formatDate(item.borrow_date)}</div>
                                                        <div class="mt-0.5 flex items-center gap-1.5">
                                                            {#if timing}
                                                                <span class={`rounded px-1.5 py-0.5 text-[10px] ${timing.cls}`}>
                                                                    {timing.text}
                                                                </span>
                                                            {/if}
                                                            {#if item.due_date}
                                                                <span class="text-[10px] text-slate-400">s/d {formatDate(item.due_date)}</span>
                                                            {:else}
                                                                <span class="text-[10px] text-slate-400">Selama bermitra</span>
                                                            {/if}
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 max-w-[190px] truncate" title={item.purpose ?? ''}>
                                                        {item.purpose || '-'}
                                                    </td>
                                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                                        <div class="inline-flex items-center gap-1">
                                                            <button
                                                                type="button"
                                                                onclick={() => openReturnModal(item)}
                                                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700 shadow-xs transition-colors"
                                                            >
                                                                <CornerDownLeft class="h-3.5 w-3.5" />
                                                                Kembalikan
                                                            </button>
                                                            <a
                                                                href={item.pdf_url}
                                                                target="_blank"
                                                                class="rounded-lg p-1.5 text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                                                title="Cetak PDF Berita Acara Serah Terima"
                                                            >
                                                                <FileText class="h-4 w-4" />
                                                            </a>
                                                            <button
                                                                type="button"
                                                                onclick={() => openDetailModal(item)}
                                                                class="rounded-lg p-1.5 text-cyan-600 hover:bg-cyan-50 dark:hover:bg-cyan-950/50 transition-colors"
                                                                title="Lihat Detail & Foto Bukti"
                                                            >
                                                                <Eye class="h-4 w-4" />
                                                            </button>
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
            {:else}
                <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-6 py-14 text-center mb-6">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 mb-3">
                        <HandHelping class="h-6 w-6" />
                    </div>
                    <div class="font-semibold text-sm text-slate-700 dark:text-slate-200">
                        Tidak ada barang kantor yang sedang dipinjam aktif
                    </div>
                    <div class="mt-1 text-xs text-slate-400">
                        Klik <strong>Catat Peminjaman Seller</strong> untuk meminjamkan barang, atau buka tab <strong>Semua Riwayat Transaksi</strong> untuk melihat histori pengembalian.
                    </div>
                </div>
            {/if}
        {:else}
            <!-- TAB 2: Semua Riwayat Transaksi Peminjaman (Paginated) -->
            <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-200 dark:border-slate-800 overflow-hidden mb-6">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/60 uppercase text-[11px] font-semibold text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="px-4 py-3.5">No. BA & Tanggal</th>
                                <th class="px-4 py-3.5">Seller & PIC</th>
                                <th class="px-4 py-3.5">Barang Kantor</th>
                                <th class="px-4 py-3.5">Qty</th>
                                <th class="px-4 py-3.5">Status</th>
                                <th class="px-4 py-3.5">Kondisi (Keluar → Masuk)</th>
                                <th class="px-4 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            {#each loanRows as item (item.uuid)}
                                {@const badge = getStatusBadge(item)}
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors align-top">
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-mono font-bold text-indigo-600 dark:text-indigo-400">{item.loan_code}</div>
                                        <div class="text-[11px] text-slate-500">Pinjam: {formatDate(item.borrow_date)}</div>
                                        {#if item.return_date}
                                            <div class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">Kembali: {formatDate(item.return_date)}</div>
                                        {:else if item.due_date}
                                            <div class="text-[11px] {item.is_overdue ? 'font-bold text-rose-600' : 'text-slate-400'}">
                                                Batas: {formatDate(item.due_date)}
                                            </div>
                                        {/if}
                                    </td>

                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-800 dark:text-slate-100">{item.seller_name}</div>
                                        {#if item.borrower_pic}
                                            <div class="text-[11px] text-slate-500 flex items-center gap-1">
                                                <User class="h-3 w-3" />
                                                <span>{item.borrower_pic}</span>
                                            </div>
                                        {/if}
                                        {#if item.purpose}
                                            <div class="mt-0.5 text-[10px] text-slate-400 truncate max-w-[180px]" title={item.purpose}>{item.purpose}</div>
                                        {/if}
                                    </td>

                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-800 dark:text-slate-100">{item.asset_name}</div>
                                        <div class="text-[11px] text-slate-400">
                                            <span class="font-mono">{item.asset_code}</span>{item.serial_number ? ` • SN: ${item.serial_number}` : ''}
                                        </div>
                                    </td>

                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-extrabold text-slate-800 dark:text-slate-100">{item.qty} unit</div>
                                        {#if item.is_active && item.returned_qty > 0}
                                            <div class="text-[10px] text-sky-600">Sisa: {item.remaining_qty} unit</div>
                                        {/if}
                                    </td>

                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <span class={`inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase ${badge.cls}`}>
                                            {badge.label}
                                        </span>
                                        <div class="mt-1 text-[10px] text-slate-400">Admin: {item.handed_by_name}</div>
                                    </td>

                                    <td class="px-4 py-3.5 whitespace-nowrap text-[11px]">
                                        <span>{formatConditionLabel(item.condition_out)}</span>
                                        <span class="mx-1 text-slate-400">→</span>
                                        <span class="font-bold {item.condition_in === 'hilang' || item.condition_in === 'rusak_berat'
                                            ? 'text-rose-600 dark:text-rose-400'
                                            : item.condition_in
                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                : 'text-slate-400'}">
                                            {formatConditionLabel(item.condition_in)}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            {#if item.is_active}
                                                <button
                                                    type="button"
                                                    onclick={() => openReturnModal(item)}
                                                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700 transition-colors"
                                                >
                                                    <CornerDownLeft class="h-3.5 w-3.5" />
                                                    Kembalikan
                                                </button>
                                            {/if}
                                            <button
                                                type="button"
                                                onclick={() => openDetailModal(item)}
                                                class="rounded-lg p-1.5 text-cyan-600 hover:bg-cyan-50 dark:hover:bg-cyan-950/50 transition-colors"
                                                title="Lihat Detail"
                                            >
                                                <Eye class="h-4 w-4" />
                                            </button>
                                            <a
                                                href={item.pdf_url}
                                                target="_blank"
                                                class="rounded-lg p-1.5 text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                                title="Cetak Berita Acara PDF"
                                            >
                                                <FileText class="h-4 w-4" />
                                            </a>
                                            <button
                                                type="button"
                                                onclick={() => openDeleteModal(item)}
                                                class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                                title="Hapus Data Peminjaman"
                                            >
                                                <Trash2 class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            {:else}
                                <tr>
                                    <td colspan="7" class="px-6 py-14 text-center text-slate-400">
                                        Belum ada riwayat transaksi peminjaman inventaris kantor yang sesuai filter.
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>

                {#if paginationLinks.length > 3}
                    <Pagination links={paginationLinks} only={['loans', 'filters']} />
                {:else if loanRows.length > 0}
                    <div class="px-4 py-2.5 bg-slate-50/60 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400">
                        Menampilkan <strong class="text-slate-600 dark:text-slate-300">{totalLoanRecords}</strong> riwayat transaksi peminjaman
                    </div>
                {/if}
            </div>
        {/if}
    </div>

    <!-- Modal Catat Peminjaman Baru -->
    <Modal
        show={isCreateLoanOpen}
        title="Catat Peminjaman Barang Kantor oleh Seller"
        maxWidth="2xl"
        onclose={() => (isCreateLoanOpen = false)}
    >
        <form onsubmit={submitCreateLoan} class="space-y-4 text-xs">
            {#if borrowableAssets.length === 0}
                <div class="rounded-xl border border-amber-200 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/40 p-4 text-amber-800 dark:text-amber-300">
                    Belum ada barang inventaris kantor dengan stok tersedia (&gt; 0). Silakan tambahkan barang terlebih dahulu di menu <Link href="/superadmin/office-inventory/assets" class="underline font-bold">Data Barang Kantor</Link>.
                </div>
            {:else}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="cl-seller" class="font-semibold text-slate-700 dark:text-slate-300">Seller / Mitra Peminjam *</label>
                            {#if sellers.length > 8}
                                <input
                                    type="text"
                                    bind:value={cSellerSearch}
                                    placeholder="Filter seller..."
                                    class="w-28 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2 py-0.5 text-[10px]"
                                />
                            {/if}
                        </div>
                        <select
                            id="cl-seller"
                            required
                            bind:value={cSellerId}
                            onchange={handleCreateSellerChange}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                        >
                            <option value="">-- Pilih Seller --</option>
                            {#each filteredModalSellers as s}
                                <option value={String(s.id)}>{s.seller_name}</option>
                            {/each}
                        </select>
                        {#if formErrors.seller_id}
                            <p class="mt-1 text-[11px] text-rose-500">{formErrors.seller_id}</p>
                        {/if}
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="cl-asset" class="font-semibold text-slate-700 dark:text-slate-300">Barang Inventaris Kantor *</label>
                            {#if borrowableAssets.length > 8}
                                <input
                                    type="text"
                                    bind:value={cAssetSearch}
                                    placeholder="Filter barang..."
                                    class="w-28 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2 py-0.5 text-[10px]"
                                />
                            {/if}
                        </div>
                        <select
                            id="cl-asset"
                            required
                            bind:value={cAssetId}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                        >
                            {#each filteredModalAssets as a}
                                <option value={String(a.id)}>
                                    [{a.asset_code}] {a.name} (Tersedia: {a.available_qty})
                                </option>
                            {/each}
                        </select>
                        {#if formErrors.office_asset_id}
                            <p class="mt-1 text-[11px] text-rose-500">{formErrors.office_asset_id}</p>
                        {/if}
                    </div>
                </div>

                {#if selectedCreateAsset}
                    <div class="rounded-xl bg-indigo-50/60 dark:bg-indigo-950/30 border border-indigo-200/60 dark:border-indigo-900/50 px-3.5 py-2 flex items-center justify-between text-[11px]">
                        <span class="text-slate-600 dark:text-slate-300">
                            Kategori: <strong>{selectedCreateAsset.category}</strong>{selectedCreateAsset.serial_number ? ` • SN: ${selectedCreateAsset.serial_number}` : ''}
                        </span>
                        <span class="font-bold text-emerald-600 dark:text-emerald-400">
                            Sisa stok kantor setelah pinjam: {Math.max(0, selectedCreateAsset.available_qty - Number(cQty || 0))} unit
                        </span>
                    </div>
                {/if}

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="cl-pic" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC Penerima</label>
                        <input
                            id="cl-pic"
                            type="text"
                            bind:value={cBorrowerPic}
                            placeholder="Nama penerima barang dari pihak seller"
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                    <div>
                        <label for="cl-phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. WhatsApp / HP Penerima</label>
                        <input
                            id="cl-phone"
                            type="text"
                            bind:value={cBorrowerPhone}
                            placeholder="08xxxxxxxxxx"
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="cl-qty" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Qty Pinjam * {#if selectedCreateAsset}<span class="text-emerald-600">(Maks {selectedCreateAsset.available_qty})</span>{/if}
                        </label>
                        <input
                            id="cl-qty"
                            type="number"
                            min="1"
                            max={selectedCreateAsset?.available_qty ?? 1}
                            required
                            bind:value={cQty}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-bold text-slate-800 dark:text-slate-100"
                        />
                        {#if formErrors.qty}
                            <p class="mt-1 text-[11px] text-rose-500">{formErrors.qty}</p>
                        {/if}
                    </div>
                    <div>
                        <label for="cl-bdate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Pinjam *</label>
                        <input
                            id="cl-bdate"
                            type="date"
                            required
                            bind:value={cBorrowDate}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                    <div>
                        <label for="cl-ddate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Batas Kembali (Opsional)</label>
                        <input
                            id="cl-ddate"
                            type="date"
                            min={cBorrowDate}
                            bind:value={cDueDate}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="cl-cond" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kondisi Saat Diserahkan *</label>
                        <select
                            id="cl-cond"
                            bind:value={cConditionOut}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        >
                            <option value="baik">Baik / Normal</option>
                            <option value="rusak_ringan">Rusak Ringan</option>
                        </select>
                    </div>
                    <div>
                        <label for="cl-photo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Foto Serah Terima (Opsional)</label>
                        <div class="flex items-center gap-2">
                            {#if cPhotoPreviewUrl}
                                <img src={cPhotoPreviewUrl} alt="Preview" class="h-8 w-8 rounded-lg object-cover border border-slate-200 shrink-0" />
                            {/if}
                            <input
                                id="cl-photo"
                                type="file"
                                accept="image/*"
                                onchange={handleCreatePhotoChange}
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-slate-600 dark:text-slate-300"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <label for="cl-purpose" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keperluan Peminjaman</label>
                    <input
                        id="cl-purpose"
                        type="text"
                        bind:value={cPurpose}
                        placeholder="Contoh: Dipakai live streaming studio mitra / operasional packing"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    />
                </div>

                <div>
                    <label for="cl-note" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Kelengkapan</label>
                    <textarea
                        id="cl-note"
                        rows="2"
                        bind:value={cNote}
                        placeholder="Contoh: Lengkap dengan dus, adaptor charger, kabel data..."
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        onclick={() => (isCreateLoanOpen = false)}
                        class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={isSubmittingCreate || !cSellerId || !cAssetId}
                        class="rounded-xl bg-indigo-600 px-5 py-2 font-semibold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 disabled:opacity-60"
                    >
                        {isSubmittingCreate ? 'Menyimpan...' : 'Simpan Peminjaman'}
                    </button>
                </div>
            {/if}
        </form>
    </Modal>

    <!-- Modal Pengembalian Barang -->
    <Modal
        show={isReturnOpen}
        title={returnTargetLoan ? `Pengembalian Barang — ${returnTargetLoan.loan_code}` : 'Pengembalian Barang'}
        maxWidth="xl"
        onclose={() => (isReturnOpen = false)}
    >
        {#if returnTargetLoan}
            <form onsubmit={submitReturnLoan} class="space-y-4 text-xs">
                <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 p-3 space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800 dark:text-slate-100">{returnTargetLoan.asset_name}</span>
                        <span class="rounded bg-amber-100 dark:bg-amber-950/60 px-2 py-0.5 text-[10px] font-extrabold text-amber-800 dark:text-amber-300">
                            Sisa Dipinjam: {returnTargetLoan.remaining_qty} unit
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-500">
                        Peminjam: <strong>{returnTargetLoan.seller_name}</strong>{returnTargetLoan.borrower_pic ? ` (PIC: ${returnTargetLoan.borrower_pic})` : ''}
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="ret-qty" class="font-semibold text-slate-700 dark:text-slate-300">Jumlah Dikembalikan *</label>
                            {#if returnTargetLoan.remaining_qty > 1}
                                <div class="inline-flex gap-1">
                                    <button
                                        type="button"
                                        onclick={() => (rQty = 1)}
                                        class="rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold hover:bg-slate-200"
                                    >
                                        1 unit
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => {
                                            if (returnTargetLoan) rQty = returnTargetLoan.remaining_qty;
                                        }}
                                        class="rounded bg-emerald-100 dark:bg-emerald-950/60 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"
                                    >
                                        Semua ({returnTargetLoan.remaining_qty})
                                    </button>
                                </div>
                            {/if}
                        </div>
                        <input
                            id="ret-qty"
                            type="number"
                            min="1"
                            max={returnTargetLoan.remaining_qty}
                            required
                            bind:value={rQty}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-bold text-slate-800 dark:text-slate-100"
                        />
                        {#if formErrors.return_qty}
                            <p class="mt-1 text-[11px] text-rose-500">{formErrors.return_qty}</p>
                        {/if}
                    </div>
                    <div>
                        <label for="ret-date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Dikembalikan *</label>
                        <input
                            id="ret-date"
                            type="date"
                            required
                            bind:value={rDate}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                </div>

                <!-- Visual Condition Cards -->
                <div>
                    <span class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Kondisi Barang Saat Dikembalikan *</span>
                    <div class="grid grid-cols-2 gap-2">
                        {#each RETURN_CONDITIONS as opt}
                            <button
                                type="button"
                                onclick={() => (rConditionIn = opt.value)}
                                class="rounded-xl border p-2.5 text-left transition-all {rConditionIn === opt.value
                                    ? opt.activeCls
                                    : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 hover:bg-slate-50 dark:hover:bg-slate-900'}"
                            >
                                <div class="font-bold">{opt.title}</div>
                                <div class="text-[10px] opacity-80">{opt.desc}</div>
                            </button>
                        {/each}
                    </div>
                </div>

                {#if rConditionIn === 'rusak_berat' || rConditionIn === 'hilang'}
                    <div class="rounded-xl border border-rose-200 bg-rose-50 dark:border-rose-900/60 dark:bg-rose-950/30 p-3 text-[11px] text-rose-700 dark:text-rose-300 flex items-start gap-2">
                        <AlertTriangle class="h-4 w-4 shrink-0 mt-0.5" />
                        <span>Unit ini akan ditandai sebagai <strong>Rusak Berat / Hilang</strong> dan tidak akan masuk ke stok siap pinjam kantor sampai dipulihkan oleh Admin.</span>
                    </div>
                {/if}

                <div>
                    <label for="ret-photo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Foto Bukti Pengembalian (Opsional)</label>
                    <div class="flex items-center gap-2">
                        {#if rPhotoPreviewUrl}
                            <img src={rPhotoPreviewUrl} alt="Preview" class="h-9 w-9 rounded-lg object-cover border border-slate-200 shrink-0" />
                        {/if}
                        <input
                            id="ret-photo"
                            type="file"
                            accept="image/*"
                            onchange={handleReturnPhotoChange}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-slate-600 dark:text-slate-300"
                        />
                    </div>
                </div>

                <div>
                    <label for="ret-note" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Pengembalian</label>
                    <textarea
                        id="ret-note"
                        rows="2"
                        bind:value={rNote}
                        placeholder="Catatan kondisi fisik, kelengkapan aksesoris, atau kesepakatan ganti rugi..."
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        onclick={() => (isReturnOpen = false)}
                        class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={isSubmittingReturn}
                        class="rounded-xl bg-emerald-600 px-5 py-2 font-semibold text-white shadow-md shadow-emerald-600/20 hover:bg-emerald-700 disabled:opacity-60"
                    >
                        {isSubmittingReturn ? 'Memproses...' : 'Konfirmasi Pengembalian'}
                    </button>
                </div>
            </form>
        {/if}
    </Modal>

    <!-- Modal Detail Peminjaman -->
    <Modal
        show={isDetailOpen}
        title={detailLoan ? `Detail Peminjaman #${detailLoan.loan_code}` : 'Detail Peminjaman'}
        maxWidth="2xl"
        onclose={() => (isDetailOpen = false)}
    >
        {#if detailLoan}
            {@const dBadge = getStatusBadge(detailLoan)}
            <div class="space-y-4 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
                    <span class={`inline-flex items-center rounded-md border px-2.5 py-1 text-[11px] font-bold uppercase ${dBadge.cls}`}>
                        {dBadge.label}
                    </span>
                    <a
                        href={detailLoan.pdf_url}
                        target="_blank"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700"
                    >
                        <FileText class="h-3.5 w-3.5" />
                        Cetak PDF Berita Acara
                    </a>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3.5 space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Informasi Barang Kantor</div>
                        <div class="font-bold text-sm text-slate-800 dark:text-slate-100">{detailLoan.asset_name}</div>
                        <div>Kode: <strong class="font-mono">{detailLoan.asset_code}</strong> • {detailLoan.asset_category}</div>
                        {#if detailLoan.serial_number}
                            <div>Serial Number: <span class="font-mono">{detailLoan.serial_number}</span></div>
                        {/if}
                        <div>Qty Dipinjam: <strong>{detailLoan.qty} unit</strong> (Sudah kembali: {detailLoan.returned_qty} unit)</div>
                    </div>

                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3.5 space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Informasi Peminjam</div>
                        <div class="font-bold text-sm text-slate-800 dark:text-slate-100">{detailLoan.seller_name}</div>
                        <div>PIC Penerima: <strong>{detailLoan.borrower_pic || '-'}</strong></div>
                        <div>No. HP / WA: <strong>{detailLoan.borrower_phone || detailLoan.seller_phone || '-'}</strong></div>
                        <div>Diserahkan Admin: <strong>{detailLoan.handed_by_name}</strong></div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-xl border border-slate-200 dark:border-slate-800 p-3.5">
                    <div>
                        <span class="block text-[10px] uppercase text-slate-400">Tanggal Pinjam</span>
                        <strong>{formatDate(detailLoan.borrow_date)}</strong>
                    </div>
                    <div>
                        <span class="block text-[10px] uppercase text-slate-400">Batas Waktu Kembali</span>
                        <strong>{detailLoan.due_date ? formatDate(detailLoan.due_date) : 'Selama Aktif Bermitra'}</strong>
                    </div>
                    <div>
                        <span class="block text-[10px] uppercase text-slate-400">Tanggal Kembali</span>
                        <strong>{formatDate(detailLoan.return_date)}</strong>
                    </div>
                </div>

                {#if detailLoan.purpose || detailLoan.note}
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 p-3.5 space-y-1">
                        {#if detailLoan.purpose}
                            <div><strong>Keperluan:</strong> {detailLoan.purpose}</div>
                        {/if}
                        {#if detailLoan.note}
                            <div><strong>Catatan Serah Terima:</strong> {detailLoan.note}</div>
                        {/if}
                    </div>
                {/if}

                {#if detailLoan.return_note}
                    <div class="rounded-xl border border-emerald-200 dark:border-emerald-900/50 bg-emerald-50/40 dark:bg-emerald-950/20 p-3.5">
                        <div class="font-bold text-emerald-800 dark:text-emerald-300 mb-1">Catatan Pengembalian:</div>
                        <pre class="whitespace-pre-wrap font-sans text-xs text-slate-700 dark:text-slate-300">{detailLoan.return_note}</pre>
                    </div>
                {/if}

                {#if detailLoan.handover_photo_url || detailLoan.return_photo_url}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        {#if detailLoan.handover_photo_url}
                            <div>
                                <div class="font-semibold mb-1.5">Foto Bukti Saat Pinjam</div>
                                <a href={detailLoan.handover_photo_url} target="_blank">
                                    <img src={detailLoan.handover_photo_url} alt="Bukti Serah Terima" class="rounded-xl border border-slate-200 dark:border-slate-700 max-h-48 object-cover w-full" />
                                </a>
                            </div>
                        {/if}
                        {#if detailLoan.return_photo_url}
                            <div>
                                <div class="font-semibold mb-1.5">Foto Bukti Saat Kembali</div>
                                <a href={detailLoan.return_photo_url} target="_blank">
                                    <img src={detailLoan.return_photo_url} alt="Bukti Pengembalian" class="rounded-xl border border-slate-200 dark:border-slate-700 max-h-48 object-cover w-full" />
                                </a>
                            </div>
                        {/if}
                    </div>
                {/if}
            </div>
        {/if}
    </Modal>

    <!-- Delete / Cancel Confirmation -->
    <ConfirmDialog
        show={isDeleteOpen}
        title="Hapus Data Peminjaman Inventaris"
        message={`Apakah Anda yakin ingin menghapus data peminjaman #${deleteTargetLoan?.loan_code ?? ''} (${deleteTargetLoan?.asset_name ?? ''} - ${deleteTargetLoan?.seller_name ?? ''})? Jika statusnya masih aktif dipinjam, sisa unit akan otomatis dikembalikan ke stok tersedia kantor.`}
        confirmText="Hapus Data"
        onconfirm={confirmDeleteLoan}
        oncancel={() => (isDeleteOpen = false)}
    />
</AdminLayout>
