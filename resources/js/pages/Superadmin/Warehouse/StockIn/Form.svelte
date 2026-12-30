<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { router, Link, usePage } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import {
        Plus,
        Trash2,
        ArrowLeft,
        Save,
        Loader2,
        Search,
        X,
        Lock,
        AlertCircle,
        Check,
    } from '@lucide/svelte';

    interface OptionItem {
        id: number;
        name?: string;
        seller_name?: string;
        is_active?: boolean;
        is_public?: boolean;
    }

    interface VariantOption {
        id: number;
        product_id: number;
        sku: string;
        size: string;
        color: string;
        price: number;
    }

    interface ProductItem {
        id: number;
        seller_id: number;
        product_name: string;
        sku: string;
        variants: VariantOption[];
    }

    interface VariantRowInput {
        product_variant_id: number;
        sku: string;
        size: string;
        color: string;
        qty: number;
        price: number;
        konveksi_id: number | string;
        selected: boolean;
    }

    interface ProductMasterRow {
        id: string;
        product_id: number | string;
        bulk_konveksi_id: number | string;
        selectedProduct: ProductItem | null;
        variants: VariantRowInput[];
        selectedOrder: number[];
    }

    interface SellerGroup {
        id: string;
        seller_id: number | string;
        sellerProducts: ProductItem[];
        loadingSeller: boolean;
        productRows: ProductMasterRow[];
    }

    interface ExistingStockInItem {
        id: number;
        product_variant_id: number;
        product_id: number | null;
        seller_id: number | null;
        konveksi_id: number | null;
        qty: number;
        price: number;
    }

    interface ExistingStockIn {
        id: number;
        warehouse_id: number;
        period_id: number | null;
        invoice_number: string;
        no_faktur?: string | null;
        date: string;
        note: string | null;
        items: ExistingStockInItem[];
    }

    let {
        warehouses = [],
        periods = [],
        defaultPeriodId = null,
        sellers = [],
        konveksis = [],
        defaultKonveksiId = null,
        defaultInvoiceNumber = '',
        stockIn = null,
        initialSellerProducts = {},
    }: {
        warehouses?: OptionItem[];
        periods?: OptionItem[];
        defaultPeriodId?: number | null;
        sellers?: OptionItem[];
        konveksis?: OptionItem[];
        defaultKonveksiId?: number | null;
        defaultInvoiceNumber?: string;
        stockIn?: ExistingStockIn | null;
        initialSellerProducts?: Record<number, ProductItem[]>;
    } = $props();

    const pageState = usePage();
    const isEdit = $derived(!!stockIn);

    let submitting = $state(false);
    let clientError = $state<string | null>(null);
    let serverErrors = $derived((pageState.props.errors ?? {}) as Record<string, string>);
    let serverErrorList = $derived(Object.entries(serverErrors).filter(([, msg]) => Boolean(msg)));

    let productModal = $state<{
        open: boolean;
        groupId: string;
        rowId: string;
        query: string;
    }>({
        open: false,
        groupId: '',
        rowId: '',
        query: '',
    });
    let modalSearchInput = $state<HTMLInputElement | null>(null);

    $effect(() => {
        if (productModal.open && modalSearchInput) {
            modalSearchInput.focus();
        }
    });

    function generateFallbackInvoice(): string {
        const now = new Date();
        const yyyy = now.getFullYear();
        const mm = String(now.getMonth() + 1).padStart(2, '0');
        const dd = String(now.getDate()).padStart(2, '0');
        const rand = Math.floor(1000 + Math.random() * 9000);
        return `WHB/IN/${yyyy}${mm}${dd}/${rand}`;
    }

    function resolveInitialPeriodId(): number | string {
        if (stockIn) return stockIn.period_id ?? '';
        if (defaultPeriodId) return defaultPeriodId;
        const active = periods.find((p) => Boolean(p.is_active ?? p.is_public));
        return active?.id ?? periods[0]?.id ?? '';
    }

    function resolveDefaultKonveksiId(): number | string {
        if (defaultKonveksiId) return defaultKonveksiId;
        const aaGym = konveksis.find((k) => (k.name || '').toLowerCase().includes('aa gym'));
        return aaGym?.id ?? konveksis[0]?.id ?? '';
    }

    let headerForm = $state({
        warehouse_id: stockIn?.warehouse_id ?? warehouses[0]?.id ?? '',
        period_id: resolveInitialPeriodId(),
        invoice_number: stockIn?.invoice_number || defaultInvoiceNumber || generateFallbackInvoice(),
        no_faktur: stockIn?.no_faktur ?? '',
        date: stockIn?.date ?? new Date().toISOString().split('T')[0],
        note: stockIn?.note ?? '',
    });

    function createEmptyProductRow(): ProductMasterRow {
        return {
            id: Math.random().toString(36).substring(2, 9),
            product_id: '',
            bulk_konveksi_id: resolveDefaultKonveksiId(),
            selectedProduct: null,
            variants: [],
            selectedOrder: [],
        };
    }

    function createEmptySellerGroup(): SellerGroup {
        return {
            id: Math.random().toString(36).substring(2, 9),
            seller_id: '',
            sellerProducts: [],
            loadingSeller: false,
            productRows: [createEmptyProductRow()],
        };
    }

    function buildInitialSellerGroups(): SellerGroup[] {
        if (!stockIn || !stockIn.items || stockIn.items.length === 0) {
            return [createEmptySellerGroup()];
        }

        const sellerMap = new Map<number, Map<number, ExistingStockInItem[]>>();

        for (const item of stockIn.items) {
            const sId = Number(item.seller_id || 0);
            const pId = Number(item.product_id || 0);
            if (!sId || !pId) continue;

            if (!sellerMap.has(sId)) {
                sellerMap.set(sId, new Map());
            }
            const prodMap = sellerMap.get(sId)!;
            if (!prodMap.has(pId)) {
                prodMap.set(pId, []);
            }
            prodMap.get(pId)!.push(item);
        }

        if (sellerMap.size === 0) {
            return [createEmptySellerGroup()];
        }

        const groups: SellerGroup[] = [];
        const fallbackKonveksi = resolveDefaultKonveksiId();

        for (const [sId, prodMap] of sellerMap.entries()) {
            const catalog = initialSellerProducts[sId] || [];
            const productRows: ProductMasterRow[] = [];

            for (const [pId, existingItems] of prodMap.entries()) {
                const prod = catalog.find((p) => Number(p.id) === Number(pId)) || null;
                const firstKonveksi = existingItems[0]?.konveksi_id ?? fallbackKonveksi;

                const variants: VariantRowInput[] = (prod?.variants || []).map((v) => {
                    const matched = existingItems.find((ei) => Number(ei.product_variant_id) === Number(v.id));
                    return {
                        product_variant_id: v.id,
                        sku: v.sku,
                        size: v.size,
                        color: v.color,
                        qty: matched ? Number(matched.qty) : 0,
                        price: matched ? Number(matched.price) : Number(v.price) || 0,
                        konveksi_id: matched ? (matched.konveksi_id ?? '') : firstKonveksi,
                        selected: !!matched,
                    };
                });

                const validVariantIds = new Set(variants.map((v) => v.product_variant_id));
                const selectedOrder: number[] = [];
                for (const ei of existingItems) {
                    const vId = Number(ei.product_variant_id);
                    if (validVariantIds.has(vId) && !selectedOrder.includes(vId)) {
                        selectedOrder.push(vId);
                    }
                }

                productRows.push({
                    id: Math.random().toString(36).substring(2, 9),
                    product_id: pId,
                    bulk_konveksi_id: firstKonveksi,
                    selectedProduct: prod,
                    variants,
                    selectedOrder,
                });
            }

            groups.push({
                id: Math.random().toString(36).substring(2, 9),
                seller_id: sId,
                sellerProducts: catalog,
                loadingSeller: false,
                productRows: productRows.length > 0 ? productRows : [createEmptyProductRow()],
            });
        }

        return groups;
    }

    let sellerGroups = $state<SellerGroup[]>(buildInitialSellerGroups());

    async function fetchSellerProducts(group: SellerGroup, sellerId: number) {
        if (!sellerId) {
            group.sellerProducts = [];
            group.productRows = [createEmptyProductRow()];
            return;
        }

        group.loadingSeller = true;
        try {
            const res = await fetch(`/superadmin/warehouse/stock-in/seller-products?seller_id=${sellerId}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (res.ok) {
                const data: ProductItem[] = await res.json();
                group.sellerProducts = data;
            }
        } catch (err) {
            console.error('Failed to load seller products', err);
        } finally {
            group.loadingSeller = false;
        }
    }

    function isSellerUsedInOtherGroup(sellerId: number, currentGroupId: string): boolean {
        return sellerGroups.some((g) => g.id !== currentGroupId && Number(g.seller_id) === Number(sellerId));
    }

    function isProductUsedInOtherRow(group: SellerGroup, productId: number, currentRowId: string): boolean {
        return group.productRows.some((r) => r.id !== currentRowId && Number(r.product_id) === Number(productId));
    }

    function onSellerChange(group: SellerGroup, sellerIdValue: string) {
        const parsedId = sellerIdValue ? Number(sellerIdValue) : '';
        if (parsedId && isSellerUsedInOtherGroup(Number(parsedId), group.id)) {
            const msg = 'Seller tersebut sudah dipilih pada blok seller lain dalam invoice ini.';
            clientError = msg;
            toast.error(msg);
            return;
        }

        clientError = null;
        group.seller_id = parsedId;
        group.productRows = [createEmptyProductRow()];

        if (group.seller_id) {
            fetchSellerProducts(group, Number(group.seller_id));
        } else {
            group.sellerProducts = [];
        }
    }

    function addSellerGroup() {
        sellerGroups.push(createEmptySellerGroup());
    }

    function removeSellerGroup(gIdx: number) {
        if (sellerGroups.length > 1) {
            sellerGroups.splice(gIdx, 1);
        }
    }

    function addProductRow(group: SellerGroup) {
        group.productRows.push(createEmptyProductRow());
    }

    function removeProductRow(group: SellerGroup, pIdx: number) {
        if (group.productRows.length > 1) {
            group.productRows.splice(pIdx, 1);
        }
    }

    let modalGroup = $derived(sellerGroups.find((g) => g.id === productModal.groupId) ?? null);
    let modalRow = $derived(modalGroup?.productRows.find((r) => r.id === productModal.rowId) ?? null);
    let modalFilteredProducts = $derived.by(() => {
        if (!modalGroup) return [];
        const q = productModal.query.trim().toLowerCase();
        if (!q) return modalGroup.sellerProducts;
        return modalGroup.sellerProducts.filter((p) => {
            const nameMatch = (p.product_name || '').toLowerCase().includes(q);
            const masterSkuMatch = (p.sku || '').toLowerCase().includes(q);
            const variantSkuMatch = (p.variants || []).some((v) => (v.sku || '').toLowerCase().includes(q));
            return nameMatch || masterSkuMatch || variantSkuMatch;
        });
    });

    function openProductModal(group: SellerGroup, row: ProductMasterRow) {
        if (group.loadingSeller) return;
        productModal.groupId = group.id;
        productModal.rowId = row.id;
        productModal.query = '';
        productModal.open = true;
    }

    function closeProductModal() {
        productModal.open = false;
        productModal.query = '';
    }

    function selectProduct(group: SellerGroup, row: ProductMasterRow, product: ProductItem) {
        if (isProductUsedInOtherRow(group, product.id, row.id)) {
            const msg = `Produk "${product.product_name}" sudah dipilih pada baris lain untuk seller ini.`;
            clientError = msg;
            toast.error(msg);
            return;
        }

        const defaultKonveksi = row.bulk_konveksi_id !== '' ? row.bulk_konveksi_id : resolveDefaultKonveksiId();
        clientError = null;
        row.product_id = product.id;
        row.selectedProduct = product;
        row.selectedOrder = [];

        if (product.variants && product.variants.length > 0) {
            row.variants = product.variants.map((v) => ({
                product_variant_id: v.id,
                sku: v.sku,
                size: v.size,
                color: v.color,
                qty: 0,
                price: Number(v.price) || 0,
                konveksi_id: defaultKonveksi,
                selected: false,
            }));
        } else {
            row.variants = [];
        }

        closeProductModal();
    }

    function applyBulkKonveksi(row: ProductMasterRow, konveksiIdValue: string) {
        row.bulk_konveksi_id = konveksiIdValue ? Number(konveksiIdValue) : '';
        for (const v of row.variants) {
            v.konveksi_id = row.bulk_konveksi_id;
        }
    }

    function clearProduct(row: ProductMasterRow) {
        row.product_id = '';
        row.selectedProduct = null;
        row.variants = [];
        row.selectedOrder = [];
    }

    function toggleVariantSku(row: ProductMasterRow, variant: VariantRowInput) {
        variant.selected = !variant.selected;
        if (variant.selected) {
            if (!row.selectedOrder.includes(variant.product_variant_id)) {
                row.selectedOrder.push(variant.product_variant_id);
            }
            if (!variant.qty || variant.qty <= 0) {
                variant.qty = 1;
            }
        } else {
            const idx = row.selectedOrder.indexOf(variant.product_variant_id);
            if (idx !== -1) {
                row.selectedOrder.splice(idx, 1);
            }
            variant.qty = 0;
        }
    }

    function selectAllVariants(row: ProductMasterRow, selectAll: boolean) {
        if (selectAll) {
            for (const v of row.variants) {
                v.selected = true;
                if (!row.selectedOrder.includes(v.product_variant_id)) {
                    row.selectedOrder.push(v.product_variant_id);
                }
                if (!v.qty || v.qty <= 0) {
                    v.qty = 1;
                }
            }
        } else {
            row.selectedOrder = [];
            for (const v of row.variants) {
                v.selected = false;
                v.qty = 0;
            }
        }
    }

    function getOrderedSelectedVariants(row: ProductMasterRow): VariantRowInput[] {
        const byId = new Map<number, VariantRowInput>();
        for (const v of row.variants) {
            byId.set(v.product_variant_id, v);
        }

        const ordered: VariantRowInput[] = [];
        const seen = new Set<number>();

        for (const id of row.selectedOrder) {
            const v = byId.get(id);
            if (v && v.selected && !seen.has(id)) {
                ordered.push(v);
                seen.add(id);
            }
        }

        // Safety fallback if a variant is marked selected but not yet in selectedOrder
        for (const v of row.variants) {
            if (v.selected && !seen.has(v.product_variant_id)) {
                ordered.push(v);
                seen.add(v.product_variant_id);
            }
        }

        return ordered;
    }

    function getSellerName(sellerId: number | string): string {
        if (!sellerId) return '';
        const found = sellers.find((s) => Number(s.id) === Number(sellerId));
        return found?.seller_name || found?.name || '';
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(num || 0);
    }

    function getRowQtySum(variants: VariantRowInput[]): number {
        return (variants || []).reduce((a, b) => a + (b.selected && b.qty > 0 ? Number(b.qty) : 0), 0);
    }

    function getRowNominalSum(variants: VariantRowInput[]): number {
        return (variants || []).reduce((a, b) => a + (b.selected && b.qty > 0 ? Number(b.qty) * Number(b.price) : 0), 0);
    }

    function getGroupQtySum(group: SellerGroup): number {
        return group.productRows.reduce((acc, r) => acc + getRowQtySum(r.variants), 0);
    }

    function getGroupNominalSum(group: SellerGroup): number {
        return group.productRows.reduce((acc, r) => acc + getRowNominalSum(r.variants), 0);
    }

    let grandTotalQty = $derived(
        sellerGroups.reduce((gAcc, group) => {
            return (
                gAcc +
                group.productRows.reduce((rAcc, row) => {
                    return rAcc + row.variants.reduce((vAcc, v) => vAcc + (v.selected && v.qty > 0 ? Number(v.qty) : 0), 0);
                }, 0)
            );
        }, 0)
    );

    let grandTotalNominal = $derived(
        sellerGroups.reduce((gAcc, group) => {
            return (
                gAcc +
                group.productRows.reduce((rAcc, row) => {
                    return rAcc + row.variants.reduce((vAcc, v) => vAcc + (v.selected && v.qty > 0 ? Number(v.qty) * Number(v.price) : 0), 0);
                }, 0)
            );
        }, 0)
    );

    let grandTotalActiveVariants = $derived(
        sellerGroups.reduce((gAcc, group) => {
            return (
                gAcc +
                group.productRows.reduce((rAcc, row) => {
                    return rAcc + row.variants.filter((v) => v.selected && v.qty > 0).length;
                }, 0)
            );
        }, 0)
    );

    function handleSubmit() {
        if (submitting) {
            return;
        }

        clientError = null;

        const payloadItems: Array<{
            product_variant_id: number;
            konveksi_id: number | string | null;
            qty: number;
            price: number;
        }> = [];
        const seenVariantIds = new Set<number>();
        const duplicateSkus: string[] = [];

        for (const group of sellerGroups) {
            for (const row of group.productRows) {
                for (const v of getOrderedSelectedVariants(row)) {
                    if (v.qty > 0) {
                        if (seenVariantIds.has(v.product_variant_id)) {
                            duplicateSkus.push(v.sku);
                            continue;
                        }
                        seenVariantIds.add(v.product_variant_id);
                        payloadItems.push({
                            product_variant_id: v.product_variant_id,
                            konveksi_id: v.konveksi_id ? Number(v.konveksi_id) : null,
                            qty: Number(v.qty),
                            price: Number(v.price) || 0,
                        });
                    }
                }
            }
        }

        if (duplicateSkus.length > 0) {
            const msg = `Terdapat SKU duplikat dalam 1 invoice: ${duplicateSkus.slice(0, 5).join(', ')}. Mohon gabungkan ke 1 baris produk.`;
            clientError = msg;
            toast.error(msg);
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        if (payloadItems.length === 0) {
            const msg = 'Mohon pilih minimal 1 SKU varian dan isi Qty barang masuk (> 0).';
            clientError = msg;
            toast.error(msg);
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        const payload = {
            warehouse_id: headerForm.warehouse_id,
            period_id: headerForm.period_id || null,
            invoice_number: headerForm.invoice_number,
            no_faktur: headerForm.no_faktur?.trim() || null,
            date: headerForm.date,
            note: headerForm.note || null,
            items: payloadItems,
        };

        const visitOptions = {
            preserveScroll: true,
            onStart: () => {
                submitting = true;
            },
            onFinish: () => {
                submitting = false;
            },
            onError: (errors: Record<string, string>) => {
                const firstErr = Object.values(errors)[0] || 'Gagal menyimpan transaksi Stock In. Periksa kembali isian form.';
                toast.error(firstErr);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            },
        };

        if (isEdit && stockIn) {
            router.put(`/superadmin/warehouse/stock-in/${stockIn.id}`, payload, visitOptions);
        } else {
            router.post('/superadmin/warehouse/stock-in', payload, visitOptions);
        }
    }
</script>

<AdminLayout
    title={isEdit ? `Edit Stock In #${headerForm.invoice_number}` : 'Input Stock In'}
    breadcrumbs={[
        { name: 'Mutasi Stok' },
        { name: 'Penerimaan (Stock In)', url: '/superadmin/warehouse/stock-in' },
        { name: isEdit ? 'Edit Stock In' : 'Input Stock In' },
    ]}
>
    <!-- Top Bar -->
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-3">
            <Link
                href="/superadmin/warehouse/stock-in"
                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-2 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                title="Kembali"
            >
                <ArrowLeft class="h-4 w-4" />
            </Link>
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 tracking-tight">
                    {isEdit ? 'Edit Stock In' : 'Input Stock In'}
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Penerimaan barang masuk — mendukung multi seller, multi produk &amp; varian SKU.
                </p>
            </div>
        </div>

        <button
            type="button"
            onclick={handleSubmit}
            disabled={submitting}
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60 disabled:cursor-not-allowed transition-colors"
        >
            {#if submitting}
                <Loader2 class="h-4 w-4 animate-spin" />
                Menyimpan...
            {:else}
                <Save class="h-4 w-4" />
                {isEdit ? 'Simpan Perubahan' : 'Simpan Stock In'}
            {/if}
        </button>
    </div>

    <!-- Validation Alert Banner -->
    {#if clientError || serverErrorList.length > 0}
        <div
            role="alert"
            class="mb-5 rounded-xl border border-rose-200 dark:border-rose-900/70 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-rose-800 dark:text-rose-200"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-2.5 text-xs">
                    <AlertCircle class="h-4 w-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                    <div class="space-y-1">
                        <p class="font-semibold text-rose-900 dark:text-rose-100">Periksa kembali data Stock In</p>
                        {#if clientError}
                            <p>{clientError}</p>
                        {/if}
                        {#if serverErrorList.length > 0}
                            <ul class="list-disc pl-4 space-y-0.5">
                                {#each serverErrorList as [field, message] (field)}
                                    <li>{message}</li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                </div>
                {#if clientError}
                    <button
                        type="button"
                        onclick={() => { clientError = null; }}
                        class="rounded-lg p-1 text-rose-500 hover:bg-rose-100 dark:hover:bg-rose-900/50"
                        title="Tutup"
                    >
                        <X class="h-4 w-4" />
                    </button>
                {/if}
            </div>
        </div>
    {/if}

    <form onsubmit={(e) => { e.preventDefault(); handleSubmit(); }} class="space-y-5">
        <!-- Header Surat Jalan -->
        <section class="rounded-2xl bg-white dark:bg-slate-900 p-5 border border-slate-200/80 dark:border-slate-800 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="invoice_number" class="text-xs font-medium text-slate-600 dark:text-slate-400">No. Invoice</label>
                        <span class="inline-flex items-center gap-1 text-[10px] text-slate-400">
                            <Lock class="h-3 w-3" /> Auto
                        </span>
                    </div>
                    <input
                        id="invoice_number"
                        type="text"
                        value={headerForm.invoice_number}
                        readonly
                        class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-slate-950 px-3 py-2 text-sm font-mono font-semibold text-slate-700 dark:text-slate-200 cursor-not-allowed select-all focus:outline-none"
                    />
                    {#if serverErrors.invoice_number}
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{serverErrors.invoice_number}</p>
                    {/if}
                </div>

                <div>
                    <label for="no_faktur" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">
                        No. Faktur <span class="text-[10px] text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        id="no_faktur"
                        type="text"
                        bind:value={headerForm.no_faktur}
                        placeholder="Contoh: FKT-001"
                        maxlength="100"
                        class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 px-3 py-2 text-sm font-mono text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    />
                    {#if serverErrors.no_faktur}
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{serverErrors.no_faktur}</p>
                    {/if}
                </div>

                <div>
                    <label for="warehouse_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Gudang</label>
                    <select
                        id="warehouse_id"
                        bind:value={headerForm.warehouse_id}
                        required
                        class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    >
                        {#each warehouses as w}
                            <option value={w.id}>{w.name}</option>
                        {/each}
                    </select>
                    {#if serverErrors.warehouse_id}
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{serverErrors.warehouse_id}</p>
                    {/if}
                </div>

                <div>
                    <label for="period_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Periode</label>
                    <select
                        id="period_id"
                        bind:value={headerForm.period_id}
                        class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    >
                        <option value="">Auto Periode Berjalan</option>
                        {#each periods as p}
                            <option value={p.id}>
                                {p.name}{p.is_active || p.is_public ? ' (Aktif)' : ''}
                            </option>
                        {/each}
                    </select>
                    {#if serverErrors.period_id}
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{serverErrors.period_id}</p>
                    {/if}
                </div>

                <div>
                    <label for="date" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Tanggal</label>
                    <input
                        id="date"
                        type="date"
                        bind:value={headerForm.date}
                        required
                        class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    />
                    {#if serverErrors.date}
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{serverErrors.date}</p>
                    {/if}
                </div>
            </div>

            <div>
                <label for="note" class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Catatan (Opsional)</label>
                <input
                    id="note"
                    type="text"
                    bind:value={headerForm.note}
                    placeholder="Contoh: Penerimaan PO kloter ke-1..."
                    class="w-full rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                />
            </div>
        </section>

        <!-- Daftar Item Per Seller -->
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100">Daftar Barang Masuk</h2>
                <button
                    type="button"
                    onclick={addSellerGroup}
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                >
                    <Plus class="h-3.5 w-3.5" />
                    Tambah Seller
                </button>
            </div>

            {#each sellerGroups as group, gIdx (group.id)}
                {@const sellerName = getSellerName(group.seller_id)}
                {@const groupQty = getGroupQtySum(group)}
                {@const groupNominal = getGroupNominalSum(group)}

                <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 overflow-hidden">
                    <!-- Seller Bar -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-3.5 bg-slate-50/80 dark:bg-slate-950/60 border-b border-slate-200/80 dark:border-slate-800">
                        <div class="flex items-center gap-3 flex-1 min-w-0">
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400 shrink-0">
                                Seller #{gIdx + 1}
                            </span>
                            <select
                                id="seller_select_{group.id}"
                                value={group.seller_id}
                                onchange={(e) => onSellerChange(group, (e.target as HTMLSelectElement).value)}
                                required
                                class="w-full max-w-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-sm font-semibold text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                            >
                                <option value="">-- Pilih Seller --</option>
                                {#each sellers as s}
                                    {@const usedElsewhere = isSellerUsedInOtherGroup(s.id, group.id)}
                                    <option value={s.id} disabled={usedElsewhere}>
                                        {s.seller_name || s.name}{usedElsewhere ? ' (Sudah dipilih)' : ''}
                                    </option>
                                {/each}
                            </select>

                            {#if group.loadingSeller}
                                <Loader2 class="h-4 w-4 animate-spin text-indigo-500 shrink-0" />
                            {/if}
                        </div>

                        <div class="flex items-center gap-3 text-xs">
                            {#if group.seller_id && !group.loadingSeller}
                                <span class="text-slate-500 dark:text-slate-400">
                                    {group.sellerProducts.length} produk
                                </span>
                                {#if groupQty > 0}
                                    <span class="font-semibold text-emerald-600 dark:text-emerald-400">
                                        {groupQty.toLocaleString('id-ID')} pcs &middot; {formatRupiah(groupNominal)}
                                    </span>
                                {/if}
                            {/if}

                            {#if sellerGroups.length > 1}
                                <button
                                    type="button"
                                    onclick={() => removeSellerGroup(gIdx)}
                                    class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                    title="Hapus Seller"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    Hapus
                                </button>
                            {/if}
                        </div>
                    </div>

                    <!-- Products Inside Seller -->
                    {#if !group.seller_id}
                        <div class="px-5 py-8 text-center text-xs text-slate-400">
                            Pilih seller di atas untuk mulai memilih produk dan SKU.
                        </div>
                    {:else}
                        <div class="divide-y divide-slate-100 dark:divide-slate-800">
                            {#each group.productRows as row, pIdx (row.id)}
                                {@const orderedSelected = getOrderedSelectedVariants(row)}

                                <div class="p-5 space-y-4">
                                    <!-- Product Picker Trigger + Bulk Konveksi -->
                                    <div class="flex flex-col md:flex-row md:items-center gap-3">
                                        <div class="flex-1 flex items-center gap-2 min-w-0">
                                            <button
                                                type="button"
                                                disabled={group.loadingSeller}
                                                onclick={() => openProductModal(group, row)}
                                                class="flex-1 min-w-0 flex items-center justify-between gap-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-950 px-3.5 py-2 text-left hover:border-indigo-400 dark:hover:border-indigo-600 hover:bg-white dark:hover:bg-slate-900 transition-colors disabled:opacity-50"
                                            >
                                                <div class="flex items-center gap-2.5 min-w-0">
                                                    <Search class="h-4 w-4 text-slate-400 shrink-0" />
                                                    {#if row.selectedProduct}
                                                        <div class="min-w-0">
                                                            <div class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">
                                                                {row.selectedProduct.product_name}
                                                            </div>
                                                            <div class="text-[11px] font-mono text-slate-500 truncate">
                                                                {row.selectedProduct.sku || 'Master SKU'} &middot; {row.variants.length} SKU
                                                            </div>
                                                        </div>
                                                    {:else}
                                                        <span class="text-sm text-slate-400 truncate">
                                                            Cari &amp; pilih produk #{pIdx + 1} milik {sellerName}...
                                                        </span>
                                                    {/if}
                                                </div>

                                                <span class="shrink-0 rounded-md bg-indigo-50 dark:bg-indigo-950/70 px-2 py-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-300">
                                                    {row.selectedProduct ? 'Ganti' : 'Cari Produk'}
                                                </span>
                                            </button>

                                            {#if row.selectedProduct}
                                                <button
                                                    type="button"
                                                    onclick={() => clearProduct(row)}
                                                    class="rounded-lg border border-slate-200 dark:border-slate-700 p-2 text-slate-400 hover:text-rose-500 hover:border-rose-200 dark:hover:border-rose-900 transition-colors shrink-0"
                                                    title="Kosongkan pilihan produk"
                                                >
                                                    <X class="h-4 w-4" />
                                                </button>
                                            {/if}
                                        </div>

                                        {#if row.product_id && row.variants.length > 0}
                                            <div class="flex items-center gap-2 shrink-0">
                                                <label for="bulk_konveksi_{row.id}" class="text-xs text-slate-500 whitespace-nowrap">
                                                    Konveksi:
                                                </label>
                                                <select
                                                    id="bulk_konveksi_{row.id}"
                                                    value={row.bulk_konveksi_id}
                                                    onchange={(e) => applyBulkKonveksi(row, (e.target as HTMLSelectElement).value)}
                                                    class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-medium text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                                                >
                                                    <option value="">Internal / Tanpa Konveksi</option>
                                                    {#each konveksis as k}
                                                        <option value={k.id}>{k.name}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                        {/if}

                                        {#if group.productRows.length > 1}
                                            <button
                                                type="button"
                                                onclick={() => removeProductRow(group, pIdx)}
                                                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors shrink-0 self-end md:self-auto"
                                                title="Hapus Produk"
                                            >
                                                <Trash2 class="h-3.5 w-3.5" />
                                                Hapus
                                            </button>
                                        {/if}
                                    </div>

                                    <!-- SKU Picker & Ordered Input Table -->
                                    {#if row.product_id && row.selectedProduct}
                                        {#if row.variants.length > 0}
                                            <!-- Compact SKU Chip Picker -->
                                            <div class="space-y-2">
                                                <div class="flex items-center justify-between gap-2 text-xs">
                                                    <span class="font-medium text-slate-600 dark:text-slate-400">
                                                        Pilih SKU ({orderedSelected.length} dari {row.variants.length} dipilih &mdash; urutan tabel mengikuti urutan klik)
                                                    </span>
                                                    <div class="flex items-center gap-2.5">
                                                        <button
                                                            type="button"
                                                            onclick={() => selectAllVariants(row, true)}
                                                            class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                                                        >
                                                            Pilih Semua
                                                        </button>
                                                        {#if orderedSelected.length > 0}
                                                            <button
                                                                type="button"
                                                                onclick={() => selectAllVariants(row, false)}
                                                                class="text-slate-500 hover:text-rose-600 hover:underline"
                                                            >
                                                                Reset
                                                            </button>
                                                        {/if}
                                                    </div>
                                                </div>

                                                <div class="flex flex-wrap gap-2">
                                                    {#each row.variants as v}
                                                        {@const clickOrderIndex = row.selectedOrder.indexOf(v.product_variant_id)}
                                                        <button
                                                            type="button"
                                                            onclick={() => toggleVariantSku(row, v)}
                                                            class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs transition-colors {v.selected
                                                                ? 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:border-indigo-500 dark:bg-indigo-950/60 dark:text-indigo-200 font-semibold'
                                                                : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-700 dark:text-slate-300 hover:border-indigo-300 dark:hover:border-indigo-700'}"
                                                        >
                                                            {#if v.selected && clickOrderIndex !== -1}
                                                                <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white">
                                                                    {clickOrderIndex + 1}
                                                                </span>
                                                            {/if}
                                                            <span class="font-mono">{v.sku}</span>
                                                            {#if v.size}
                                                                <span class="text-[11px] opacity-75">({v.size})</span>
                                                            {/if}
                                                            {#if v.selected}
                                                                <Check class="h-3.5 w-3.5 text-indigo-600 dark:text-indigo-400" />
                                                            {/if}
                                                        </button>
                                                    {/each}
                                                </div>
                                            </div>

                                            <!-- Input Table (Ordered by Click Sequence) -->
                                            {#if orderedSelected.length > 0}
                                                <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                                                    <table class="w-full text-left text-xs">
                                                        <thead class="bg-slate-50 dark:bg-slate-950/80 text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                                                            <tr>
                                                                <th class="px-3 py-2.5 w-10 text-center">#</th>
                                                                <th class="px-3 py-2.5 whitespace-nowrap">SKU &amp; Ukuran</th>
                                                                <th class="px-3 py-2.5 min-w-[170px] whitespace-nowrap">Konveksi</th>
                                                                <th class="px-3 py-2.5 w-28 whitespace-nowrap">Qty (Pcs)</th>
                                                                <th class="px-3 py-2.5 w-36 whitespace-nowrap">Harga / Pcs</th>
                                                                <th class="px-3 py-2.5 w-36 text-right whitespace-nowrap">Subtotal</th>
                                                                <th class="px-3 py-2.5 w-10"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                            {#each orderedSelected as v, idx (v.product_variant_id)}
                                                                {@const rowSubtotal = (v.qty > 0 ? Number(v.qty) : 0) * (v.price > 0 ? Number(v.price) : 0)}
                                                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                                    <td class="px-3 py-2 text-center font-mono text-slate-400">
                                                                        {idx + 1}
                                                                    </td>
                                                                    <td class="px-3 py-2 whitespace-nowrap">
                                                                        <div class="font-mono font-semibold text-slate-800 dark:text-slate-100">{v.sku}</div>
                                                                        <div class="text-[11px] text-slate-500">
                                                                            {v.size || '-'}{#if v.color} &middot; {v.color}{/if}
                                                                        </div>
                                                                    </td>
                                                                    <td class="px-3 py-2">
                                                                        <select
                                                                            bind:value={v.konveksi_id}
                                                                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                                                                        >
                                                                            <option value="">Internal / Tanpa Konveksi</option>
                                                                            {#each konveksis as k}
                                                                                <option value={k.id}>{k.name}</option>
                                                                            {/each}
                                                                        </select>
                                                                    </td>
                                                                    <td class="px-3 py-2">
                                                                        <input
                                                                            type="number"
                                                                            bind:value={v.qty}
                                                                            min="1"
                                                                            placeholder="0"
                                                                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400 focus:border-indigo-500 focus:outline-none"
                                                                        />
                                                                    </td>
                                                                    <td class="px-3 py-2">
                                                                        <input
                                                                            type="number"
                                                                            bind:value={v.price}
                                                                            min="0"
                                                                            step="500"
                                                                            placeholder="0"
                                                                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none"
                                                                        />
                                                                    </td>
                                                                    <td class="px-3 py-2 text-right font-semibold text-slate-800 dark:text-slate-100 whitespace-nowrap">
                                                                        {formatRupiah(rowSubtotal)}
                                                                    </td>
                                                                    <td class="px-3 py-2 text-center">
                                                                        <button
                                                                            type="button"
                                                                            onclick={() => toggleVariantSku(row, v)}
                                                                            class="rounded-md p-1 text-slate-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors"
                                                                            title="Hapus SKU"
                                                                        >
                                                                            <X class="h-3.5 w-3.5" />
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            {/each}
                                                        </tbody>
                                                        <tfoot class="bg-slate-50/70 dark:bg-slate-950/60 border-t border-slate-200 dark:border-slate-800 font-semibold">
                                                            <tr>
                                                                <td colspan="3" class="px-3 py-2 text-right text-slate-500">
                                                                    Subtotal {row.selectedProduct.product_name}
                                                                </td>
                                                                <td class="px-3 py-2 text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                                                    {getRowQtySum(row.variants).toLocaleString('id-ID')} pcs
                                                                </td>
                                                                <td colspan="3" class="px-3 py-2 text-right text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                                                    {formatRupiah(getRowNominalSum(row.variants))}
                                                                </td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                            {/if}
                                        {:else}
                                            <p class="text-xs text-slate-400 italic">Tidak ada SKU varian terdaftar pada produk ini.</p>
                                        {/if}
                                    {/if}
                                </div>
                            {/each}
                        </div>

                        <!-- Add Product Button -->
                        <div class="px-5 py-3 bg-slate-50/50 dark:bg-slate-950/40 border-t border-slate-100 dark:border-slate-800">
                            <button
                                type="button"
                                onclick={() => addProductRow(group)}
                                class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Tambah Produk untuk {sellerName}
                            </button>
                        </div>
                    {/if}
                </div>
            {/each}
        </section>

        <!-- Compact Summary & Submit Bar -->
        <section class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs">
                <div>
                    <span class="text-slate-500 dark:text-slate-400">SKU Dipilih</span>
                    <div class="text-base font-bold text-slate-900 dark:text-slate-100">{grandTotalActiveVariants} SKU</div>
                </div>
                <div class="h-7 w-px bg-slate-200 dark:bg-slate-800 hidden sm:block"></div>
                <div>
                    <span class="text-slate-500 dark:text-slate-400">Total Qty</span>
                    <div class="text-base font-bold text-emerald-600 dark:text-emerald-400">{grandTotalQty.toLocaleString('id-ID')} Pcs</div>
                </div>
                <div class="h-7 w-px bg-slate-200 dark:bg-slate-800 hidden sm:block"></div>
                <div>
                    <span class="text-slate-500 dark:text-slate-400">Total Nominal</span>
                    <div class="text-base font-bold text-indigo-600 dark:text-indigo-400">{formatRupiah(grandTotalNominal)}</div>
                </div>
            </div>

            <button
                type="submit"
                disabled={submitting}
                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60 disabled:cursor-not-allowed transition-colors"
            >
                {#if submitting}
                    <Loader2 class="h-4 w-4 animate-spin" />
                    Menyimpan...
                {:else}
                    <Save class="h-4 w-4" />
                    {isEdit ? 'Simpan Perubahan' : 'Simpan Stock In'} ({grandTotalQty.toLocaleString('id-ID')} Pcs)
                {/if}
            </button>
        </section>
    </form>

    <!-- Product Picker Modal (Di luar card agar leluasa mencari) -->
    {#if productModal.open && modalGroup && modalRow}
        {@const modalSellerName = getSellerName(modalGroup.seller_id)}
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Cari Produk"
            tabindex="-1"
            onclick={(e) => {
                if (e.target === e.currentTarget) closeProductModal();
            }}
            onkeydown={(e) => {
                if (e.key === 'Escape') closeProductModal();
            }}
        >
            <div class="w-full max-w-2xl rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
                <!-- Modal Header -->
                <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 dark:border-slate-800">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">
                            Pilih Produk &mdash; {modalSellerName}
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Menampilkan {modalFilteredProducts.length} dari {modalGroup.sellerProducts.length} produk
                        </p>
                    </div>
                    <button
                        type="button"
                        onclick={closeProductModal}
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-600 dark:hover:text-slate-200 transition-colors"
                        title="Tutup"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Modal Search Input -->
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/50">
                    <div class="relative">
                        <Search class="absolute left-3.5 top-3 h-4 w-4 text-slate-400 pointer-events-none" />
                        <input
                            bind:this={modalSearchInput}
                            type="text"
                            bind:value={productModal.query}
                            placeholder="Ketik nama produk, SKU master, atau SKU varian..."
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pl-10 pr-9 py-2.5 text-sm text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                        />
                        {#if productModal.query}
                            <button
                                type="button"
                                onclick={() => { productModal.query = ''; }}
                                class="absolute right-3 top-2.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                                title="Hapus pencarian"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        {/if}
                    </div>
                </div>

                <!-- Modal Product List -->
                <div class="overflow-y-auto flex-1 divide-y divide-slate-100 dark:divide-slate-800">
                    {#if modalGroup.sellerProducts.length === 0}
                        <div class="py-12 px-6 text-center text-sm text-slate-400">
                            Belum ada produk terdaftar untuk seller {modalSellerName}.
                        </div>
                    {:else if modalFilteredProducts.length === 0}
                        <div class="py-12 px-6 text-center text-sm text-slate-400">
                            Tidak ada produk yang cocok dengan "<span class="font-semibold text-slate-600 dark:text-slate-300">{productModal.query}</span>".
                        </div>
                    {:else}
                        {#each modalFilteredProducts as p (p.id)}
                            {@const productAlreadyUsed = isProductUsedInOtherRow(modalGroup, p.id, modalRow.id)}
                            {@const isCurrentlySelected = Number(modalRow.product_id) === p.id}
                            <button
                                type="button"
                                disabled={productAlreadyUsed}
                                onclick={() => selectProduct(modalGroup, modalRow, p)}
                                class="w-full text-left px-5 py-3.5 transition-colors flex items-center justify-between gap-4 {productAlreadyUsed
                                    ? 'opacity-50 cursor-not-allowed bg-slate-50 dark:bg-slate-950/60'
                                    : isCurrentlySelected
                                        ? 'bg-indigo-50/70 dark:bg-indigo-950/40'
                                        : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'}"
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">
                                        {p.product_name}
                                    </div>
                                    <div class="text-xs font-mono text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <span class="font-semibold text-slate-600 dark:text-slate-300">{p.sku || '-'}</span>
                                        {#if p.variants?.length}
                                            <span>&middot;</span>
                                            <span class="truncate">
                                                {p.variants.map((v) => v.size || v.sku).slice(0, 8).join(', ')}{p.variants.length > 8 ? '...' : ''}
                                            </span>
                                        {/if}
                                    </div>
                                </div>

                                {#if productAlreadyUsed}
                                    <span class="shrink-0 text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 px-2.5 py-1 rounded-lg border border-amber-200 dark:border-amber-800">
                                        Sudah dipilih
                                    </span>
                                {:else if isCurrentlySelected}
                                    <span class="shrink-0 inline-flex items-center gap-1 text-[11px] font-semibold bg-indigo-100 dark:bg-indigo-900/60 text-indigo-700 dark:text-indigo-200 px-2.5 py-1 rounded-lg">
                                        <Check class="h-3.5 w-3.5" />
                                        Terpilih
                                    </span>
                                {:else}
                                    <span class="shrink-0 text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 px-2.5 py-1 rounded-lg">
                                        {p.variants?.length || 0} SKU
                                    </span>
                                {/if}
                            </button>
                        {/each}
                    {/if}
                </div>
            </div>
        </div>
    {/if}
</AdminLayout>
