<script lang="ts">
    import { onDestroy } from 'svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Modal from '@/components/Modal.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import Pagination from '@/components/Pagination.svelte';
    import { router, Link, usePage } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import {
        MonitorSmartphone,
        Plus,
        Search,
        Edit2,
        Trash2,
        HandHelping,
        Package,
        CheckCircle2,
        AlertTriangle,
        Wrench,
        DollarSign,
        MapPin,
        Tag,
        ArrowRight,
        RotateCcw,
        Image as ImageIcon,
        X,
        Loader2,
    } from '@lucide/svelte';

    interface ActiveBorrower {
        loan_uuid: string;
        loan_code: string;
        seller_id: number;
        seller_name: string;
        borrower_pic: string | null;
        remaining_qty: number;
        borrow_date: string | null;
        due_date: string | null;
        is_overdue: boolean;
    }

    interface AssetRecord {
        id: number;
        uuid: string;
        asset_code: string;
        name: string;
        category: string;
        brand_model: string | null;
        serial_number: string | null;
        total_qty: number;
        available_qty: number;
        borrowed_qty: number;
        damaged_lost_qty: number;
        purchase_price: number;
        total_value: number;
        condition: string;
        location: string | null;
        photo_url: string | null;
        note: string | null;
        is_active: boolean;
        active_borrowers: ActiveBorrower[];
    }

    interface PaginationLink {
        url: string | null;
        label: string;
        active: boolean;
    }

    interface PaginatedAssets {
        data: AssetRecord[];
        links?: PaginationLink[];
        total?: number;
        from?: number | null;
        to?: number | null;
    }

    interface SellerOption {
        id: number;
        seller_name: string;
        phone?: string | null;
    }

    let {
        assets = { data: [], links: [], total: 0, from: null, to: null },
        categories = [],
        sellers = [],
        nextCodeSuggestion = 'INV-0001',
        metrics = {
            total_types: 0,
            total_units: 0,
            available_units: 0,
            borrowed_units: 0,
            damaged_lost_units: 0,
            total_asset_value: 0,
        },
        filters = {
            search: '',
            category: '',
            condition: '',
            availability: '',
        },
    }: {
        assets: PaginatedAssets | AssetRecord[];
        categories?: string[];
        sellers?: SellerOption[];
        nextCodeSuggestion?: string;
        metrics?: {
            total_types: number;
            total_units: number;
            available_units: number;
            borrowed_units: number;
            damaged_lost_units: number;
            total_asset_value: number;
        };
        filters?: {
            search?: string;
            category?: string;
            condition?: string;
            availability?: string;
        };
    } = $props();

    const pageState = usePage();
    let formErrors = $derived((pageState.props.errors ?? {}) as Record<string, string>);

    let assetRows = $derived(Array.isArray(assets) ? assets : (assets?.data ?? []));
    let paginationLinks = $derived(Array.isArray(assets) ? [] : (assets?.links ?? []));
    let totalMatched = $derived(Array.isArray(assets) ? assets.length : (assets?.total ?? assetRows.length));

    let search = $state('');
    let categoryFilter = $state('');
    let conditionFilter = $state('');
    let availabilityFilter = $state('');
    let isFiltering = $state(false);
    let brokenImages = $state<Record<string, boolean>>({});
    let expandedBorrowers = $state<Record<string, boolean>>({});

    let searchTimer: ReturnType<typeof setTimeout> | null = null;

    $effect(() => {
        search = String(filters.search ?? '');
        categoryFilter = String(filters.category ?? '');
        conditionFilter = String(filters.condition ?? '');
        availabilityFilter = String(filters.availability ?? '');
    });

    onDestroy(() => {
        if (searchTimer) clearTimeout(searchTimer);
        revokeAssetPreview();
        revokeLoanPreview();
    });

    // Asset Create/Edit Modal State
    let isAssetModalOpen = $state(false);
    let editingAsset = $state<AssetRecord | null>(null);
    let isSubmittingAsset = $state(false);

    let fAssetCode = $state('');
    let fName = $state('');
    let fCategory = $state('HP / Gadget');
    let fBrandModel = $state('');
    let fSerialNumber = $state('');
    let fTotalQty = $state(1);
    let fDamagedLostQty = $state(0);
    let fPurchasePrice = $state(0);
    let fCondition = $state('baik');
    let fLocation = $state('');
    let fNote = $state('');
    let fPhotoFile = $state<File | null>(null);
    let fPhotoPreviewUrl = $state<string | null>(null);

    // Quick Loan Modal State
    let isQuickLoanOpen = $state(false);
    let loanTargetAsset = $state<AssetRecord | null>(null);
    let isSubmittingLoan = $state(false);
    let lSellerSearch = $state('');
    let lSellerId = $state('');
    let lBorrowerPic = $state('');
    let lBorrowerPhone = $state('');
    let lQty = $state(1);
    let lBorrowDate = $state(new Date().toISOString().slice(0, 10));
    let lDueDate = $state('');
    let lConditionOut = $state('baik');
    let lPurpose = $state('');
    let lNote = $state('');
    let lPhotoFile = $state<File | null>(null);
    let lPhotoPreviewUrl = $state<string | null>(null);

    let filteredSellersForLoan = $derived.by(() => {
        const q = lSellerSearch.trim().toLowerCase();
        if (!q) return sellers;
        return sellers.filter((s) => s.seller_name.toLowerCase().includes(q));
    });

    // Restore Damaged Modal
    let isRestoreOpen = $state(false);
    let restoreTargetAsset = $state<AssetRecord | null>(null);
    let restoreQty = $state(1);
    let isSubmittingRestore = $state(false);

    // Delete Confirm
    let isDeleteOpen = $state(false);
    let deleteTargetAsset = $state<AssetRecord | null>(null);

    function revokeAssetPreview() {
        if (fPhotoPreviewUrl && fPhotoPreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(fPhotoPreviewUrl);
        }
        fPhotoPreviewUrl = null;
    }

    function revokeLoanPreview() {
        if (lPhotoPreviewUrl && lPhotoPreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(lPhotoPreviewUrl);
        }
        lPhotoPreviewUrl = null;
    }

    function applyFilter() {
        if (searchTimer) clearTimeout(searchTimer);
        isFiltering = true;
        router.get(
            '/superadmin/office-inventory/assets',
            {
                search: search.trim() || undefined,
                category: categoryFilter || undefined,
                condition: conditionFilter || undefined,
                availability: availabilityFilter || undefined,
            },
            {
                only: ['assets', 'metrics', 'filters'],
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

    function toggleKpiAvailability(target: string) {
        availabilityFilter = availabilityFilter === target ? '' : target;
        applyFilter();
    }

    function resetFilter() {
        if (searchTimer) clearTimeout(searchTimer);
        search = '';
        categoryFilter = '';
        conditionFilter = '';
        availabilityFilter = '';
        applyFilter();
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(num || 0);
    }

    function formatThousands(num: number): string {
        if (!num || num <= 0) return '';
        return Math.round(num).toLocaleString('id-ID');
    }

    function handlePriceInput(raw: string) {
        const digits = raw.replace(/[^\d]/g, '');
        fPurchasePrice = digits ? parseInt(digits, 10) : 0;
    }

    function getConditionBadge(cond: string) {
        if (cond === 'baik') {
            return {
                label: 'Baik',
                cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-900/60',
            };
        }
        if (cond === 'rusak_ringan') {
            return {
                label: 'Rusak Ringan',
                cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-900/60',
            };
        }
        return {
            label: 'Rusak Berat',
            cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-900/60',
        };
    }

    function openCreateModal() {
        revokeAssetPreview();
        editingAsset = null;
        fAssetCode = nextCodeSuggestion || '';
        fName = '';
        fCategory = categories[0] ?? 'HP / Gadget';
        fBrandModel = '';
        fSerialNumber = '';
        fTotalQty = 1;
        fDamagedLostQty = 0;
        fPurchasePrice = 0;
        fCondition = 'baik';
        fLocation = '';
        fNote = '';
        fPhotoFile = null;
        isAssetModalOpen = true;
    }

    function openEditModal(asset: AssetRecord) {
        revokeAssetPreview();
        editingAsset = asset;
        fAssetCode = asset.asset_code;
        fName = asset.name;
        fCategory = asset.category;
        fBrandModel = asset.brand_model ?? '';
        fSerialNumber = asset.serial_number ?? '';
        fTotalQty = asset.total_qty;
        fDamagedLostQty = asset.damaged_lost_qty;
        fPurchasePrice = asset.purchase_price;
        fCondition = asset.condition;
        fLocation = asset.location ?? '';
        fNote = asset.note ?? '';
        fPhotoFile = null;
        fPhotoPreviewUrl = asset.photo_url;
        isAssetModalOpen = true;
    }

    function handleAssetPhotoChange(e: Event) {
        revokeAssetPreview();
        const files = (e.currentTarget as HTMLInputElement).files;
        const file = files && files.length > 0 ? files[0] : null;
        fPhotoFile = file;
        if (file) {
            fPhotoPreviewUrl = URL.createObjectURL(file);
        } else if (editingAsset?.photo_url) {
            fPhotoPreviewUrl = editingAsset.photo_url;
        }
    }

    function submitAssetForm(e: SubmitEvent) {
        e.preventDefault();
        isSubmittingAsset = true;

        const payload: Record<string, any> = {
            asset_code: fAssetCode,
            name: fName,
            category: fCategory,
            brand_model: fBrandModel || null,
            serial_number: fSerialNumber || null,
            total_qty: Number(fTotalQty || 1),
            purchase_price: Number(fPurchasePrice || 0),
            condition: fCondition,
            location: fLocation || null,
            note: fNote || null,
        };

        if (fPhotoFile) {
            payload.photo = fPhotoFile;
        }

        const url = editingAsset
            ? `/superadmin/office-inventory/assets/${editingAsset.uuid}`
            : '/superadmin/office-inventory/assets';

        if (editingAsset) {
            payload._method = 'PUT';
            payload.damaged_lost_qty = Number(fDamagedLostQty || 0);
        }

        router.post(url, payload, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isAssetModalOpen = false;
                revokeAssetPreview();
                toast.success(editingAsset ? 'Data barang inventaris diperbarui.' : 'Barang inventaris baru ditambahkan.');
            },
            onFinish: () => {
                isSubmittingAsset = false;
            },
        });
    }

    function openQuickLoan(asset: AssetRecord) {
        revokeLoanPreview();
        loanTargetAsset = asset;
        lSellerSearch = '';
        lSellerId = '';
        lBorrowerPic = '';
        lBorrowerPhone = '';
        lQty = 1;
        lBorrowDate = new Date().toISOString().slice(0, 10);
        lDueDate = '';
        lConditionOut = asset.condition === 'rusak_ringan' ? 'rusak_ringan' : 'baik';
        lPurpose = '';
        lNote = '';
        lPhotoFile = null;
        isQuickLoanOpen = true;
    }

    function handleLoanSellerChange() {
        const found = sellers.find((s) => String(s.id) === String(lSellerId));
        if (found) {
            lBorrowerPic = found.seller_name;
            lBorrowerPhone = found.phone ?? '';
        }
    }

    function handleLoanPhotoChange(e: Event) {
        revokeLoanPreview();
        const files = (e.currentTarget as HTMLInputElement).files;
        const file = files && files.length > 0 ? files[0] : null;
        lPhotoFile = file;
        if (file) {
            lPhotoPreviewUrl = URL.createObjectURL(file);
        }
    }

    function submitQuickLoan(e: SubmitEvent) {
        e.preventDefault();
        if (!loanTargetAsset) return;
        isSubmittingLoan = true;

        const payload: Record<string, any> = {
            office_asset_id: loanTargetAsset.id,
            seller_id: Number(lSellerId),
            borrower_pic: lBorrowerPic || null,
            borrower_phone: lBorrowerPhone || null,
            qty: Number(lQty || 1),
            borrow_date: lBorrowDate,
            due_date: lDueDate || null,
            condition_out: lConditionOut,
            purpose: lPurpose || null,
            note: lNote || null,
        };
        if (lPhotoFile) {
            payload.handover_photo = lPhotoFile;
        }

        router.post('/superadmin/office-inventory/loans', payload, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isQuickLoanOpen = false;
                revokeLoanPreview();
                toast.success('Peminjaman barang ke Seller berhasil dicatat.');
            },
            onFinish: () => {
                isSubmittingLoan = false;
            },
        });
    }

    function openRestoreModal(asset: AssetRecord) {
        restoreTargetAsset = asset;
        restoreQty = asset.damaged_lost_qty > 0 ? 1 : 0;
        isRestoreOpen = true;
    }

    function submitRestore(e: SubmitEvent) {
        e.preventDefault();
        if (!restoreTargetAsset) return;
        isSubmittingRestore = true;

        router.post(
            `/superadmin/office-inventory/assets/${restoreTargetAsset.uuid}/restore-damaged`,
            { restore_qty: Number(restoreQty) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    isRestoreOpen = false;
                    toast.success('Unit inventaris berhasil dipulihkan ke stok tersedia.');
                },
                onFinish: () => {
                    isSubmittingRestore = false;
                },
            }
        );
    }

    function openDeleteConfirm(asset: AssetRecord) {
        deleteTargetAsset = asset;
        isDeleteOpen = true;
    }

    function confirmDeleteAsset() {
        if (!deleteTargetAsset) return;
        router.delete(`/superadmin/office-inventory/assets/${deleteTargetAsset.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                isDeleteOpen = false;
            },
        });
    }
</script>

<AdminLayout
    title="Data Barang Inventaris Kantor"
    breadcrumbs={[{ name: 'Inventaris Kantor' }, { name: 'Data Barang Kantor' }]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600/10 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                    <MonitorSmartphone class="h-5 w-5" />
                </span>
                <span>Data Barang Inventaris Kantor</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Kelola master aset operasional kantor & pantau ketersediaan unit secara realtime
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Link
                href="/superadmin/office-inventory/loans"
                class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 dark:border-indigo-900/60 bg-indigo-50/80 dark:bg-indigo-950/40 px-3.5 py-2.5 text-xs font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition-colors shadow-xs"
            >
                <HandHelping class="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                Peminjaman Seller
                {#if metrics.borrowed_units > 0}
                    <span class="rounded-full bg-indigo-600 px-1.5 py-0.5 text-[10px] font-extrabold text-white">
                        {metrics.borrowed_units}
                    </span>
                {/if}
                <ArrowRight class="h-3.5 w-3.5" />
            </Link>

            <button
                type="button"
                onclick={openCreateModal}
                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-600/25 hover:bg-indigo-700 transition-colors"
            >
                <Plus class="h-4 w-4" />
                Tambah Barang Kantor
            </button>
        </div>
    </div>

    <!-- Interactive KPI Quick-Filter Cards -->
    <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
        <!-- 1. Total Unit -->
        <button
            type="button"
            onclick={() => {
                availabilityFilter = '';
                applyFilter();
            }}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {availabilityFilter === ''
                ? 'border-indigo-400 dark:border-indigo-500 ring-2 ring-indigo-500/15'
                : 'border-slate-200 dark:border-slate-800 hover:border-indigo-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Total Unit Kantor</span>
                <div class="p-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400">
                    <Package class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-slate-800 dark:text-slate-100">
                {metrics.total_units.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">unit</span>
            </div>
            <div class="text-[11px] text-slate-400">{metrics.total_types} jenis barang terdaftar</div>
        </button>

        <!-- 2. Tersedia di Kantor -->
        <button
            type="button"
            onclick={() => toggleKpiAvailability('available')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {availabilityFilter === 'available'
                ? 'border-emerald-500 ring-2 ring-emerald-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-emerald-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Tersedia di Kantor</span>
                <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400">
                    <CheckCircle2 class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400">
                {metrics.available_units.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">unit</span>
            </div>
            <div class="text-[11px] text-slate-400">Klik filter stok tersedia</div>
        </button>

        <!-- 3. Sedang Dipinjam Seller -->
        <button
            type="button"
            onclick={() => toggleKpiAvailability('borrowed')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {availabilityFilter === 'borrowed'
                ? 'border-amber-500 ring-2 ring-amber-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-amber-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">Dipinjam Seller</span>
                <div class="p-2 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400">
                    <HandHelping class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-amber-600 dark:text-amber-400">
                {metrics.borrowed_units.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">unit</span>
            </div>
            <div class="text-[11px] text-slate-400">Klik filter sedang dipinjam</div>
        </button>

        <!-- 4. Rusak Berat / Hilang -->
        <button
            type="button"
            onclick={() => toggleKpiAvailability('damaged')}
            class="text-left rounded-2xl bg-white dark:bg-slate-900 p-4 border transition-all shadow-xs space-y-1 {availabilityFilter === 'damaged'
                ? 'border-rose-500 ring-2 ring-rose-500/20'
                : 'border-slate-200 dark:border-slate-800 hover:border-rose-300'}"
        >
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Rusak / Hilang</span>
                <div class="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400">
                    <AlertTriangle class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold {metrics.damaged_lost_units > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400'}">
                {metrics.damaged_lost_units.toLocaleString('id-ID')} <span class="text-xs font-semibold text-slate-400">unit</span>
            </div>
            <div class="text-[11px] text-slate-400">Nonaktif dari stok pinjam</div>
        </button>

        <!-- 5. Nilai Total Aset -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-200 dark:border-slate-800 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400">
                <span class="text-[11px] font-bold uppercase tracking-wider">Total Nilai Aset</span>
                <div class="p-2 rounded-xl bg-violet-50 dark:bg-violet-950/50 text-violet-600 dark:text-violet-400">
                    <DollarSign class="h-4 w-4" />
                </div>
            </div>
            <div class="text-xl font-extrabold text-violet-600 dark:text-violet-400 truncate" title={formatRupiah(metrics.total_asset_value)}>
                {formatRupiah(metrics.total_asset_value)}
            </div>
            <div class="text-[11px] text-slate-400">Estimasi nilai beli inventaris</div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="mb-5 rounded-2xl bg-white dark:bg-slate-900 p-3.5 shadow-xs border border-slate-200 dark:border-slate-800 flex flex-col md:flex-row flex-wrap items-center gap-3">
        <div class="relative w-full sm:w-auto flex-1 min-w-[220px]">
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
                placeholder="Ketik kode, nama barang, merk, SN, lokasi, atau nama seller peminjam..."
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

        <div class="w-full sm:w-auto min-w-[160px]">
            <select
                bind:value={categoryFilter}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Kategori</option>
                {#each categories as cat}
                    <option value={cat}>{cat}</option>
                {/each}
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[155px]">
            <select
                bind:value={availabilityFilter}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Ketersediaan</option>
                <option value="available">Tersedia di Kantor</option>
                <option value="borrowed">Sedang Dipinjam Seller</option>
                <option value="empty">Stok Kantor Habis (0)</option>
                <option value="damaged">Ada Unit Rusak/Hilang</option>
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[140px]">
            <select
                bind:value={conditionFilter}
                onchange={applyFilter}
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Semua Kondisi</option>
                <option value="baik">Baik</option>
                <option value="rusak_ringan">Rusak Ringan</option>
                <option value="rusak_berat">Rusak Berat</option>
            </select>
        </div>

        {#if search || categoryFilter || conditionFilter || availabilityFilter}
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

    <!-- Assets Data Table -->
    <div class="rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-slate-200 dark:border-slate-800 overflow-hidden mb-6 transition-opacity duration-150 {isFiltering ? 'opacity-70' : 'opacity-100'}">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                <thead class="bg-slate-50/80 dark:bg-slate-800/60 uppercase text-[11px] font-semibold text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="px-4 py-3.5">Barang & Kode</th>
                        <th class="px-4 py-3.5">Kategori & SN</th>
                        <th class="px-4 py-3.5 min-w-[175px]">Komposisi Stok</th>
                        <th class="px-4 py-3.5 min-w-[190px]">Peminjam Aktif</th>
                        <th class="px-4 py-3.5">Kondisi & Lokasi</th>
                        <th class="px-4 py-3.5">Nilai Aset</th>
                        <th class="px-4 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    {#each assetRows as asset (asset.uuid)}
                        {@const cond = getConditionBadge(asset.condition)}
                        {@const totalSafe = Math.max(1, asset.total_qty)}
                        {@const availPct = Math.round((asset.available_qty / totalSafe) * 100)}
                        {@const borrowedPct = Math.round((asset.borrowed_qty / totalSafe) * 100)}
                        {@const damagedPct = Math.max(0, 100 - availPct - borrowedPct)}
                        {@const showAllBorrowers = Boolean(expandedBorrowers[asset.uuid])}
                        {@const visibleBorrowers = showAllBorrowers ? asset.active_borrowers : asset.active_borrowers.slice(0, 2)}
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors align-top">
                            <!-- 1. Barang & Kode -->
                            <td class="px-4 py-3.5">
                                <div class="flex items-start gap-3">
                                    {#if asset.photo_url && !brokenImages[asset.uuid]}
                                        <a href={asset.photo_url} target="_blank" class="shrink-0 group">
                                            <img
                                                src={asset.photo_url}
                                                alt={asset.name}
                                                loading="lazy"
                                                onerror={() => (brokenImages[asset.uuid] = true)}
                                                class="h-11 w-11 rounded-xl object-cover border border-slate-200 dark:border-slate-700 group-hover:scale-105 transition-transform"
                                            />
                                        </a>
                                    {:else}
                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 dark:bg-slate-800/80 text-slate-400 border border-slate-200/60 dark:border-slate-700/60">
                                            <ImageIcon class="h-4 w-4" />
                                        </div>
                                    {/if}
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-block rounded-md bg-indigo-50 dark:bg-indigo-950/60 px-1.5 py-0.5 font-mono text-[10px] font-extrabold text-indigo-700 dark:text-indigo-300">
                                                {asset.asset_code}
                                            </span>
                                            {#if asset.brand_model}
                                                <span class="text-[11px] text-slate-400 truncate max-w-[140px]" title={asset.brand_model}>
                                                    • {asset.brand_model}
                                                </span>
                                            {/if}
                                        </div>
                                        <div class="mt-0.5 font-bold text-slate-800 dark:text-slate-100 leading-snug">{asset.name}</div>
                                        {#if asset.note}
                                            <div class="mt-0.5 text-[11px] text-slate-400 truncate max-w-[240px]" title={asset.note}>
                                                {asset.note}
                                            </div>
                                        {/if}
                                    </div>
                                </div>
                            </td>

                            <!-- 2. Kategori & SN -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1 rounded-md bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                                    <Tag class="h-3 w-3 text-indigo-500" />
                                    {asset.category}
                                </div>
                                {#if asset.serial_number}
                                    <div class="mt-1 text-[11px] font-mono text-slate-500">SN: {asset.serial_number}</div>
                                {/if}
                            </td>

                            <!-- 3. Komposisi Stok + Visual Micro-Bar -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="font-extrabold {asset.available_qty > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400'}">
                                        {asset.available_qty} tersedia
                                    </span>
                                    <span class="text-[11px] font-semibold text-slate-400">dari {asset.total_qty}</span>
                                </div>
                                <!-- Multi-segment utilization bar -->
                                <div class="mt-1.5 flex h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    {#if asset.available_qty > 0}
                                        <div class="bg-emerald-500 transition-all" style={`width: ${availPct}%`}></div>
                                    {/if}
                                    {#if asset.borrowed_qty > 0}
                                        <div class="bg-amber-500 transition-all" style={`width: ${borrowedPct}%`}></div>
                                    {/if}
                                    {#if asset.damaged_lost_qty > 0}
                                        <div class="bg-rose-500 transition-all" style={`width: ${damagedPct}%`}></div>
                                    {/if}
                                </div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[10px]">
                                    {#if asset.borrowed_qty > 0}
                                        <span class="font-bold text-amber-600 dark:text-amber-400">
                                            ● {asset.borrowed_qty} dipinjam
                                        </span>
                                    {/if}
                                    {#if asset.damaged_lost_qty > 0}
                                        <span class="inline-flex items-center gap-1 font-bold text-rose-600 dark:text-rose-400">
                                            <span>● {asset.damaged_lost_qty} rusak</span>
                                            <button
                                                type="button"
                                                onclick={() => openRestoreModal(asset)}
                                                class="rounded bg-rose-50 dark:bg-rose-950/60 px-1 py-0.2 underline hover:text-rose-700"
                                                title="Pulihkan unit yang sudah diperbaiki"
                                            >
                                                Pulihkan
                                            </button>
                                        </span>
                                    {/if}
                                </div>
                            </td>

                            <!-- 4. Peminjam Aktif -->
                            <td class="px-4 py-3.5">
                                {#if asset.active_borrowers.length > 0}
                                    <div class="space-y-1">
                                        {#each visibleBorrowers as bw (bw.loan_uuid)}
                                            <Link
                                                href={`/superadmin/office-inventory/loans?seller_id=${bw.seller_id}`}
                                                class="flex items-center justify-between gap-2 rounded-lg border px-2 py-1 transition-colors {bw.is_overdue
                                                    ? 'border-rose-200 bg-rose-50/70 dark:border-rose-900/60 dark:bg-rose-950/30 hover:bg-rose-100/70'
                                                    : 'border-amber-200/70 bg-amber-50/50 dark:border-amber-900/40 dark:bg-amber-950/20 hover:bg-amber-100/60'}"
                                            >
                                                <div class="min-w-0">
                                                    <div class="font-bold text-slate-800 dark:text-slate-100 truncate max-w-[130px]">
                                                        {bw.seller_name}
                                                    </div>
                                                    {#if bw.is_overdue}
                                                        <div class="text-[9px] font-extrabold uppercase text-rose-600 dark:text-rose-400">
                                                            Terlambat
                                                        </div>
                                                    {/if}
                                                </div>
                                                <span class="shrink-0 rounded bg-amber-200/80 dark:bg-amber-900/70 px-1.5 py-0.5 text-[10px] font-extrabold text-amber-900 dark:text-amber-200">
                                                    {bw.remaining_qty}u
                                                </span>
                                            </Link>
                                        {/each}
                                        {#if asset.active_borrowers.length > 2}
                                            <button
                                                type="button"
                                                onclick={() => (expandedBorrowers[asset.uuid] = !showAllBorrowers)}
                                                class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                                            >
                                                {showAllBorrowers
                                                    ? 'Sembunyikan sebagian'
                                                    : `+${asset.active_borrowers.length - 2} peminjam lainnya`}
                                            </button>
                                        {/if}
                                    </div>
                                {:else}
                                    <span class="text-[11px] text-slate-400">— Di kantor</span>
                                {/if}
                            </td>

                            <!-- 5. Kondisi & Lokasi -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class={`inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase ${cond.cls}`}>
                                    {cond.label}
                                </span>
                                {#if asset.location}
                                    <div class="mt-1 flex items-center gap-1 text-[11px] text-slate-500">
                                        <MapPin class="h-3 w-3 shrink-0 text-slate-400" />
                                        <span class="truncate max-w-[140px]" title={asset.location}>{asset.location}</span>
                                    </div>
                                {/if}
                            </td>

                            <!-- 6. Nilai Aset -->
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                {#if asset.purchase_price > 0}
                                    <div class="font-bold text-slate-800 dark:text-slate-200">{formatRupiah(asset.total_value)}</div>
                                    {#if asset.total_qty > 1}
                                        <div class="text-[10px] text-slate-400">@ {formatRupiah(asset.purchase_price)}</div>
                                    {/if}
                                {:else}
                                    <span class="text-slate-400">-</span>
                                {/if}
                            </td>

                            <!-- 7. Aksi -->
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    {#if asset.available_qty > 0}
                                        <button
                                            type="button"
                                            onclick={() => openQuickLoan(asset)}
                                            class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-indigo-700 shadow-xs transition-colors"
                                            title="Pinjamkan barang ini ke Seller"
                                        >
                                            <HandHelping class="h-3.5 w-3.5" />
                                            Pinjamkan
                                        </button>
                                    {/if}
                                    <button
                                        type="button"
                                        onclick={() => openEditModal(asset)}
                                        class="rounded-lg p-1.5 text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-950/50 transition-colors"
                                        title="Edit Barang Inventaris"
                                    >
                                        <Edit2 class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => openDeleteConfirm(asset)}
                                        class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                        title="Hapus Barang Inventaris"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    {:else}
                        <tr>
                            <td colspan="7" class="px-6 py-14 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 mb-3">
                                    <MonitorSmartphone class="h-6 w-6" />
                                </div>
                                <div class="font-semibold text-slate-700 dark:text-slate-200">
                                    {search || categoryFilter || conditionFilter || availabilityFilter
                                        ? 'Tidak ada barang inventaris yang cocok dengan filter'
                                        : 'Belum ada data barang inventaris kantor'}
                                </div>
                                <div class="mt-1 text-xs text-slate-400">
                                    {search || categoryFilter || conditionFilter || availabilityFilter
                                        ? 'Coba ubah kata kunci pencarian atau klik Reset.'
                                        : 'Klik tombol Tambah Barang Kantor di kanan atas untuk mulai mendata aset.'}
                                </div>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>

        {#if paginationLinks.length > 3}
            <Pagination links={paginationLinks} only={['assets', 'filters']} />
        {:else if assetRows.length > 0}
            <div class="px-4 py-2.5 bg-slate-50/60 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400">
                Menampilkan <strong class="text-slate-600 dark:text-slate-300">{totalMatched}</strong> jenis barang inventaris
            </div>
        {/if}
    </div>

    <!-- Modal Create / Edit Asset -->
    <Modal
        show={isAssetModalOpen}
        title={editingAsset ? `Edit Barang Inventaris (${editingAsset.asset_code})` : 'Tambah Barang Inventaris Kantor'}
        maxWidth="2xl"
        onclose={() => (isAssetModalOpen = false)}
    >
        <form onsubmit={submitAssetForm} class="space-y-4 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="f-asset-code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Inventaris</label>
                    <input
                        id="f-asset-code"
                        type="text"
                        bind:value={fAssetCode}
                        placeholder="INV-0001"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 font-mono font-bold uppercase text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                    {#if formErrors.asset_code}
                        <p class="mt-1 text-[11px] text-rose-500">{formErrors.asset_code}</p>
                    {/if}
                </div>

                <div class="sm:col-span-2">
                    <label for="f-asset-name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Barang Kantor *</label>
                    <input
                        id="f-asset-name"
                        type="text"
                        required
                        bind:value={fName}
                        placeholder="Contoh: iPhone 13 Live TikTok / Printer Thermal Blueprint"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                    {#if formErrors.name}
                        <p class="mt-1 text-[11px] text-rose-500">{formErrors.name}</p>
                    {/if}
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="f-category" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori *</label>
                    <select
                        id="f-category"
                        bind:value={fCategory}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    >
                        {#each categories as cat}
                            <option value={cat}>{cat}</option>
                        {/each}
                    </select>
                </div>

                <div>
                    <label for="f-brand" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merk / Tipe</label>
                    <input
                        id="f-brand"
                        type="text"
                        bind:value={fBrandModel}
                        placeholder="Apple / Godox / Epson"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                </div>

                <div>
                    <label for="f-sn" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Serial Number / IMEI</label>
                    <input
                        id="f-sn"
                        type="text"
                        bind:value={fSerialNumber}
                        placeholder="Opsional"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-mono text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="f-total-qty" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Unit Dimiliki *</label>
                    <input
                        id="f-total-qty"
                        type="number"
                        min="1"
                        required
                        bind:value={fTotalQty}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-bold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                    {#if formErrors.total_qty}
                        <p class="mt-1 text-[11px] text-rose-500">{formErrors.total_qty}</p>
                    {/if}
                </div>

                <div>
                    <label for="f-price" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Harga / Nilai per Unit (Rp)</label>
                    <input
                        id="f-price"
                        type="text"
                        inputmode="numeric"
                        value={formatThousands(fPurchasePrice)}
                        oninput={(e) => handlePriceInput((e.currentTarget as HTMLInputElement).value)}
                        placeholder="0"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                </div>

                <div>
                    <label for="f-condition" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kondisi Barang *</label>
                    <select
                        id="f-condition"
                        bind:value={fCondition}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="baik">Baik / Normal</option>
                        <option value="rusak_ringan">Rusak Ringan</option>
                        <option value="rusak_berat">Rusak Berat</option>
                    </select>
                </div>
            </div>

            {#if editingAsset}
                <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3 border border-slate-200 dark:border-slate-800 grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                    <div>
                        <span class="block text-[11px] text-slate-500">Sedang Dipinjam Seller</span>
                        <span class="font-bold text-amber-600 dark:text-amber-400">{editingAsset.borrowed_qty} unit</span>
                    </div>
                    <div>
                        <label for="f-damaged" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Unit Rusak Berat / Hilang</label>
                        <input
                            id="f-damaged"
                            type="number"
                            min="0"
                            bind:value={fDamagedLostQty}
                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                    <div>
                        <span class="block text-[11px] text-slate-500">Estimasi Stok Tersedia</span>
                        <span class="font-extrabold text-emerald-600 dark:text-emerald-400">
                            {Math.max(0, Number(fTotalQty || 0) - editingAsset.borrowed_qty - Number(fDamagedLostQty || 0))} unit
                        </span>
                    </div>
                </div>
            {/if}

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="f-location" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Lokasi Penyimpanan Kantor</label>
                    <input
                        id="f-location"
                        type="text"
                        bind:value={fLocation}
                        placeholder="Contoh: Lemari Studio Lt. 2 / Ruang Admin"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                </div>

                <div>
                    <label for="f-photo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Foto Barang (Opsional, Maks 4MB)</label>
                    <div class="flex items-center gap-2.5">
                        {#if fPhotoPreviewUrl}
                            <img src={fPhotoPreviewUrl} alt="Preview" class="h-9 w-9 rounded-lg object-cover border border-slate-200 dark:border-slate-700 shrink-0" />
                        {/if}
                        <input
                            id="f-photo"
                            type="file"
                            accept="image/*"
                            onchange={handleAssetPhotoChange}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-slate-600 dark:text-slate-300"
                        />
                    </div>
                </div>
            </div>

            <div>
                <label for="f-note" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan / Kelengkapan</label>
                <textarea
                    id="f-note"
                    rows="2"
                    bind:value={fNote}
                    placeholder="Contoh: Termasuk charger original + kabel lightning + casing..."
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                <button
                    type="button"
                    onclick={() => (isAssetModalOpen = false)}
                    class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    disabled={isSubmittingAsset}
                    class="rounded-xl bg-indigo-600 px-5 py-2 font-semibold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 disabled:opacity-60"
                >
                    {isSubmittingAsset ? 'Menyimpan...' : editingAsset ? 'Simpan Perubahan' : 'Simpan Barang'}
                </button>
            </div>
        </form>
    </Modal>

    <!-- Modal Quick Loan (Pinjamkan ke Seller) -->
    <Modal
        show={isQuickLoanOpen}
        title={loanTargetAsset ? `Pinjamkan ke Seller — ${loanTargetAsset.name}` : 'Pinjamkan Barang'}
        maxWidth="xl"
        onclose={() => (isQuickLoanOpen = false)}
    >
        {#if loanTargetAsset}
            <form onsubmit={submitQuickLoan} class="space-y-4 text-xs">
                <div class="rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200/70 dark:border-indigo-900/50 p-3 flex items-center justify-between">
                    <div>
                        <span class="font-mono text-[10px] font-extrabold uppercase text-indigo-600 dark:text-indigo-400">{loanTargetAsset.asset_code}</span>
                        <div class="font-bold text-slate-800 dark:text-slate-100">{loanTargetAsset.name}</div>
                    </div>
                    <div class="text-right">
                        <span class="text-[11px] text-slate-500">Sisa Setelah Pinjam</span>
                        <div class="text-sm font-extrabold text-emerald-600 dark:text-emerald-400">
                            {Math.max(0, loanTargetAsset.available_qty - Number(lQty || 0))} / {loanTargetAsset.available_qty} unit
                        </div>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="ql-seller" class="font-semibold text-slate-700 dark:text-slate-300">Pilih Seller / Mitra Peminjam *</label>
                        {#if sellers.length > 8}
                            <input
                                type="text"
                                bind:value={lSellerSearch}
                                placeholder="Filter nama seller..."
                                class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2 py-0.5 text-[11px]"
                            />
                        {/if}
                    </div>
                    <select
                        id="ql-seller"
                        required
                        bind:value={lSellerId}
                        onchange={handleLoanSellerChange}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">-- Pilih Seller ({filteredSellersForLoan.length}) --</option>
                        {#each filteredSellersForLoan as s}
                            <option value={String(s.id)}>{s.seller_name}</option>
                        {/each}
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="ql-pic" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC Penerima</label>
                        <input
                            id="ql-pic"
                            type="text"
                            bind:value={lBorrowerPic}
                            placeholder="Nama orang yang membawa barang"
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                    <div>
                        <label for="ql-phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. WhatsApp / HP</label>
                        <input
                            id="ql-phone"
                            type="text"
                            bind:value={lBorrowerPhone}
                            placeholder="08xxxxxxxxxx"
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="ql-qty" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Pinjam *</label>
                        <input
                            id="ql-qty"
                            type="number"
                            min="1"
                            max={loanTargetAsset.available_qty}
                            required
                            bind:value={lQty}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-bold text-slate-800 dark:text-slate-100"
                        />
                        {#if formErrors.qty}
                            <p class="mt-1 text-[11px] text-rose-500">{formErrors.qty}</p>
                        {/if}
                    </div>
                    <div>
                        <label for="ql-bdate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Pinjam *</label>
                        <input
                            id="ql-bdate"
                            type="date"
                            required
                            bind:value={lBorrowDate}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                    <div>
                        <label for="ql-ddate" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Batas Kembali (Opsional)</label>
                        <input
                            id="ql-ddate"
                            type="date"
                            min={lBorrowDate}
                            bind:value={lDueDate}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="ql-cond" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kondisi Saat Diserahkan</label>
                        <select
                            id="ql-cond"
                            bind:value={lConditionOut}
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                        >
                            <option value="baik">Baik / Normal</option>
                            <option value="rusak_ringan">Rusak Ringan (Masih Layak Pakai)</option>
                        </select>
                    </div>
                    <div>
                        <label for="ql-photo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Foto Serah Terima (Opsional)</label>
                        <div class="flex items-center gap-2">
                            {#if lPhotoPreviewUrl}
                                <img src={lPhotoPreviewUrl} alt="Preview" class="h-8 w-8 rounded-lg object-cover border border-slate-200 shrink-0" />
                            {/if}
                            <input
                                id="ql-photo"
                                type="file"
                                accept="image/*"
                                onchange={handleLoanPhotoChange}
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-slate-600 dark:text-slate-300"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <label for="ql-purpose" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keperluan Peminjaman</label>
                    <input
                        id="ql-purpose"
                        type="text"
                        bind:value={lPurpose}
                        placeholder="Contoh: Operasional Live Streaming TikTok / Cetak Resi Gudang Mitra"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    />
                </div>

                <div>
                    <label for="ql-note" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan</label>
                    <textarea
                        id="ql-note"
                        rows="2"
                        bind:value={lNote}
                        placeholder="Catatan kelengkapan saat diserahkan..."
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        onclick={() => (isQuickLoanOpen = false)}
                        class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={isSubmittingLoan || !lSellerId}
                        class="rounded-xl bg-indigo-600 px-5 py-2 font-semibold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 disabled:opacity-60"
                    >
                        {isSubmittingLoan ? 'Memproses...' : 'Catat Peminjaman'}
                    </button>
                </div>
            </form>
        {/if}
    </Modal>

    <!-- Modal Pulihkan Barang Rusak -->
    <Modal
        show={isRestoreOpen}
        title="Pulihkan Unit Selesai Diperbaiki"
        maxWidth="md"
        onclose={() => (isRestoreOpen = false)}
    >
        {#if restoreTargetAsset}
            <form onsubmit={submitRestore} class="space-y-4 text-xs">
                <p class="text-slate-600 dark:text-slate-300">
                    Barang <strong>{restoreTargetAsset.name}</strong> memiliki <strong>{restoreTargetAsset.damaged_lost_qty} unit</strong> berstatus rusak berat/hilang. Masukkan jumlah unit yang sudah selesai diperbaiki untuk dikembalikan ke stok tersedia kantor:
                </p>
                <div>
                    <label for="res-qty" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Unit Dipulihkan</label>
                    <input
                        id="res-qty"
                        type="number"
                        min="1"
                        max={restoreTargetAsset.damaged_lost_qty}
                        required
                        bind:value={restoreQty}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-bold text-slate-800 dark:text-slate-100"
                    />
                </div>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        onclick={() => (isRestoreOpen = false)}
                        class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={isSubmittingRestore}
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                    >
                        <Wrench class="h-3.5 w-3.5" />
                        {isSubmittingRestore ? 'Memulihkan...' : 'Pulihkan ke Stok Tersedia'}
                    </button>
                </div>
            </form>
        {/if}
    </Modal>

    <!-- Delete Confirmation -->
    <ConfirmDialog
        show={isDeleteOpen}
        title="Hapus Barang Inventaris Kantor"
        message={`Apakah Anda yakin ingin menghapus barang inventaris "${deleteTargetAsset?.name ?? ''}" (${deleteTargetAsset?.asset_code ?? ''})?`}
        confirmText="Hapus Barang"
        onconfirm={confirmDeleteAsset}
        oncancel={() => (isDeleteOpen = false)}
    />
</AdminLayout>
