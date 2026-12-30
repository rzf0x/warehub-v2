<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import ProductSearchSelect from '@/components/ProductSearchSelect.svelte';
    import { Link, router } from '@inertiajs/svelte';
    import {
        ArrowLeft,
        PackageCheck,
        Plus,
        Trash2,
        Loader2,
        Package,
        Lock,
        Save,
        Store,
        Users,
    } from '@lucide/svelte';

    interface PeriodItem {
        id: number;
        name: string;
        start_date: string | null;
        end_date: string | null;
        is_active: boolean;
    }

    interface SellerStore {
        id: number;
        store_name: string;
        marketplace?: string | null;
    }

    interface SellerWithStores {
        id: number;
        seller_name: string;
        stores: SellerStore[];
    }

    interface ProductVariantOption {
        id: number;
        sku: string;
        size: string;
        color: string;
        price?: number;
    }

    interface SellerProduct {
        id: number;
        product_name: string;
        sku: string;
        sizes: string[];
        variants: ProductVariantOption[];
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
        total_qty: number;
        items: KonfirmasiBarangItemRow[];
    }

    interface PrefillData {
        tanggal: string;
        period_id: number | null;
        seller_id: number | null;
        store_id: number | null;
        stock_out_id: number | null;
    }

    interface FormKonfirmasiItem {
        product_id: string;
        product_variant_id: number | null;
        barang_konfirmasi: string;
        size: string;
        qty: number;
        hpp: number;
    }

    interface FormEntry {
        barang_awal_product_id: string;
        barang_awal_variant_id: number | null;
        barang_awal: string;
        size_awal: string;
        hpp_awal: number;
        items: FormKonfirmasiItem[];
    }

    function createEmptyItem(): FormKonfirmasiItem {
        return {
            product_id: '',
            product_variant_id: null,
            barang_konfirmasi: '',
            size: '',
            qty: 1,
            hpp: 0,
        };
    }

    function createEmptyEntry(): FormEntry {
        return {
            barang_awal_product_id: '',
            barang_awal_variant_id: null,
            barang_awal: '',
            size_awal: '',
            hpp_awal: 0,
            items: [createEmptyItem()],
        };
    }

    let {
        periods = [],
        selectedPeriod = null,
        sellers = [],
        konfirmasiBarang = null,
        prefill = null,
        initialSellerProducts = [],
    }: {
        periods?: PeriodItem[];
        selectedPeriod?: PeriodItem | null;
        sellers?: SellerWithStores[];
        konfirmasiBarang?: KonfirmasiBarangRecord | null;
        prefill?: PrefillData | null;
        initialSellerProducts?: SellerProduct[];
    } = $props();

    const isEdit = $derived(!!konfirmasiBarang);

    let tanggal = $state('');
    let periodId = $state('');
    let sellerId = $state('');
    let storeId = $state('');
    let stockOutId = $state<number | null>(null);

    let sellerProducts = $state<SellerProduct[]>([]);
    let isLoadingProducts = $state(false);
    let entries = $state<FormEntry[]>([createEmptyEntry()]);

    let isSubmitting = $state(false);
    let formError = $state('');
    let initialized = $state(false);

    $effect(() => {
        if (initialized) return;
        initialized = true;

        sellerProducts = initialSellerProducts ?? [];

        if (konfirmasiBarang) {
            tanggal =
                konfirmasiBarang.tanggal ||
                new Date().toISOString().slice(0, 10);
            periodId = konfirmasiBarang.period_id
                ? String(konfirmasiBarang.period_id)
                : selectedPeriod
                  ? String(selectedPeriod.id)
                  : '';
            sellerId = konfirmasiBarang.seller_id
                ? String(konfirmasiBarang.seller_id)
                : '';
            storeId = konfirmasiBarang.store_id
                ? String(konfirmasiBarang.store_id)
                : '';
            stockOutId = konfirmasiBarang.stock_out_id ?? null;

            const matchedAwal = findMatchingProduct(
                konfirmasiBarang.barang_awal ?? '',
                sellerProducts
            );

            entries = [
                {
                    barang_awal_product_id: matchedAwal
                        ? String(matchedAwal.id)
                        : '',
                    barang_awal_variant_id:
                        konfirmasiBarang.barang_awal_variant_id ??
                        resolveVariant(
                            matchedAwal,
                            konfirmasiBarang.size_awal ?? ''
                        )?.id ??
                        null,
                    barang_awal: konfirmasiBarang.barang_awal ?? '',
                    size_awal: konfirmasiBarang.size_awal ?? '',
                    hpp_awal:
                        Number(konfirmasiBarang.hpp_awal ?? 0) ||
                        Number(
                            resolveVariant(
                                matchedAwal,
                                konfirmasiBarang.size_awal ?? ''
                            )?.price ?? 0
                        ),
                    items:
                        konfirmasiBarang.items.length > 0
                            ? konfirmasiBarang.items.map((it) => {
                                  const matched = findMatchingProduct(
                                      it.barang_konfirmasi,
                                      sellerProducts
                                  );
                                  const matchedVar = resolveVariant(
                                      matched,
                                      it.size ?? ''
                                  );
                                  return {
                                      product_id: matched
                                          ? String(matched.id)
                                          : '',
                                      product_variant_id:
                                          it.product_variant_id ??
                                          matchedVar?.id ??
                                          null,
                                      barang_konfirmasi: it.barang_konfirmasi,
                                      size: it.size ?? '',
                                      qty: Number(it.qty) || 1,
                                      hpp:
                                          Number(it.hpp ?? 0) ||
                                          Number(matchedVar?.price ?? 0),
                                  };
                              })
                            : [createEmptyItem()],
                },
            ];
        } else {
            tanggal =
                prefill?.tanggal || new Date().toISOString().slice(0, 10);
            periodId = prefill?.period_id
                ? String(prefill.period_id)
                : selectedPeriod
                  ? String(selectedPeriod.id)
                  : '';
            sellerId = prefill?.seller_id ? String(prefill.seller_id) : '';
            storeId = prefill?.store_id ? String(prefill.store_id) : '';
            stockOutId = prefill?.stock_out_id ?? null;
        }
    });

    function formatProductLabel(p: SellerProduct): string {
        return p.sku ? `${p.product_name} (${p.sku})` : p.product_name;
    }

    function findMatchingProduct(
        text: string,
        products: SellerProduct[]
    ): SellerProduct | null {
        const normalized = text.trim().toLowerCase();
        if (!normalized) return null;
        return (
            products.find(
                (p) =>
                    formatProductLabel(p).toLowerCase() === normalized ||
                    p.product_name.toLowerCase() === normalized ||
                    (p.sku && p.sku.toLowerCase() === normalized)
            ) ?? null
        );
    }

    let selectedSeller = $derived(
        sellers.find((s) => String(s.id) === String(sellerId)) ?? null
    );

    let availableStores = $derived(selectedSeller?.stores ?? []);

    function resolveVariant(
        prod: SellerProduct | null | undefined,
        size: string
    ): ProductVariantOption | null {
        if (!prod || !prod.variants || prod.variants.length === 0) return null;
        const sz = size.trim().toLowerCase();
        if (sz) {
            const exact = prod.variants.find(
                (v) => (v.size || '').trim().toLowerCase() === sz
            );
            if (exact) return exact;
        }
        return prod.variants[0] ?? null;
    }

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(num || 0);
    }

    function getEntryTotalQty(entry: FormEntry): number {
        return entry.items.reduce(
            (sum, item) => sum + (Number(item.qty) || 0),
            0
        );
    }

    function getEntryTotalHppAwal(entry: FormEntry): number {
        return getEntryTotalQty(entry) * (Number(entry.hpp_awal) || 0);
    }

    function getEntryTotalHppKonfirmasi(entry: FormEntry): number {
        return entry.items.reduce(
            (sum, item) => sum + (Number(item.qty) || 0) * (Number(item.hpp) || 0),
            0
        );
    }

    function getEntrySelisihProfit(entry: FormEntry): number {
        return getEntryTotalHppAwal(entry) - getEntryTotalHppKonfirmasi(entry);
    }

    let grandTotalQty = $derived(
        entries.reduce((sum, entry) => sum + getEntryTotalQty(entry), 0)
    );

    let grandTotalHppAwal = $derived(
        entries.reduce((sum, entry) => sum + getEntryTotalHppAwal(entry), 0)
    );

    let grandTotalHppKonfirmasi = $derived(
        entries.reduce(
            (sum, entry) => sum + getEntryTotalHppKonfirmasi(entry),
            0
        )
    );

    let grandSelisihProfit = $derived(
        grandTotalHppAwal - grandTotalHppKonfirmasi
    );

    let grandTotalKonfirmasiItems = $derived(
        entries.reduce((sum, entry) => sum + entry.items.length, 0)
    );

    let backUrl = $derived(
        periodId
            ? `/superadmin/warehouse/konfirmasi-barang?period_id=${periodId}&tab=list`
            : '/superadmin/warehouse/konfirmasi-barang?tab=list'
    );

    async function fetchSellerProducts(targetSellerId: string) {
        if (!targetSellerId) {
            sellerProducts = [];
            return;
        }

        isLoadingProducts = true;
        try {
            const res = await fetch(
                `/superadmin/warehouse/konfirmasi-barang/seller-products?seller_id=${encodeURIComponent(targetSellerId)}`,
                {
                    headers: {
                        Accept: 'application/json',
                    },
                }
            );
            if (res.ok) {
                const data = (await res.json()) as SellerProduct[];
                sellerProducts = Array.isArray(data) ? data : [];
            } else {
                sellerProducts = [];
            }
        } catch {
            sellerProducts = [];
        } finally {
            isLoadingProducts = false;
        }
    }

    async function handleSellerChange() {
        const sellerObj = sellers.find(
            (s) => String(s.id) === String(sellerId)
        );
        if (sellerObj && sellerObj.stores.length === 1) {
            storeId = String(sellerObj.stores[0].id);
        } else {
            storeId = '';
        }

        // Reset pilihan barang saat ganti seller agar sesuai produk seller baru
        entries = [createEmptyEntry()];

        await fetchSellerProducts(sellerId);
    }

    function getSizesForProductId(productId: string): string[] {
        if (!productId) return [];
        const prod = sellerProducts.find(
            (p) => String(p.id) === String(productId)
        );
        return prod?.sizes ?? [];
    }

    function addEntry() {
        entries = [...entries, createEmptyEntry()];
    }

    function removeEntry(entryIndex: number) {
        if (entries.length <= 1) return;
        entries = entries.filter((_, idx) => idx !== entryIndex);
    }

    function syncItemsWithSize(
        items: FormKonfirmasiItem[],
        nextSize: string
    ): FormKonfirmasiItem[] {
        return items.map((it) => {
            if (it.size && it.size.trim() !== '') {
                return it;
            }
            const prod = it.product_id
                ? sellerProducts.find(
                      (p) => String(p.id) === String(it.product_id)
                  )
                : null;
            const matchedVar = resolveVariant(prod, nextSize);
            return {
                ...it,
                size: nextSize,
                product_variant_id: matchedVar?.id ?? it.product_variant_id,
                hpp: matchedVar ? Number(matchedVar.price ?? 0) : it.hpp,
            };
        });
    }

    function handleBarangAwalSelect(
        entryIndex: number,
        selectedProductId: string
    ) {
        const prod = sellerProducts.find(
            (p) => String(p.id) === String(selectedProductId)
        );
        entries = entries.map((entry, idx) => {
            if (idx !== entryIndex) return entry;
            if (!prod) {
                return {
                    ...entry,
                    barang_awal_product_id: '',
                    barang_awal_variant_id: null,
                    hpp_awal: 0,
                };
            }
            const nextSize =
                prod.sizes.length === 1
                    ? prod.sizes[0]
                    : prod.sizes.length > 0 &&
                        !prod.sizes.includes(entry.size_awal)
                      ? prod.sizes[0]
                      : entry.size_awal;
            const matchedVar = resolveVariant(prod, nextSize);
            return {
                ...entry,
                barang_awal_product_id: String(prod.id),
                barang_awal_variant_id: matchedVar?.id ?? null,
                barang_awal: formatProductLabel(prod),
                size_awal: nextSize,
                hpp_awal: Number(matchedVar?.price ?? 0),
                items: syncItemsWithSize(entry.items, nextSize),
            };
        });
    }

    function handleBarangAwalSizeChange(entryIndex: number, nextSize: string) {
        entries = entries.map((entry, idx) => {
            if (idx !== entryIndex) return entry;
            const prod = sellerProducts.find(
                (p) => String(p.id) === String(entry.barang_awal_product_id)
            );
            const matchedVar = resolveVariant(prod, nextSize);
            return {
                ...entry,
                size_awal: nextSize,
                barang_awal_variant_id: matchedVar?.id ?? entry.barang_awal_variant_id,
                hpp_awal: matchedVar ? Number(matchedVar.price ?? 0) : entry.hpp_awal,
                items: syncItemsWithSize(entry.items, nextSize),
            };
        });
    }

    function addKonfirmasiItem(entryIndex: number) {
        entries = entries.map((entry, idx) =>
            idx === entryIndex
                ? {
                      ...entry,
                      items: [
                          ...entry.items,
                          { ...createEmptyItem(), size: entry.size_awal },
                      ],
                  }
                : entry
        );
    }

    function removeKonfirmasiItem(entryIndex: number, itemIndex: number) {
        entries = entries.map((entry, idx) => {
            if (idx !== entryIndex || entry.items.length <= 1) return entry;
            return {
                ...entry,
                items: entry.items.filter((_, i) => i !== itemIndex),
            };
        });
    }

    function handleKonfirmasiProductSelect(
        entryIndex: number,
        itemIndex: number,
        selectedProductId: string
    ) {
        const prod = sellerProducts.find(
            (p) => String(p.id) === String(selectedProductId)
        );
        entries = entries.map((entry, eIdx) => {
            if (eIdx !== entryIndex) return entry;
            return {
                ...entry,
                items: entry.items.map((it, iIdx) => {
                    if (iIdx !== itemIndex) return it;
                    if (!prod) {
                        return {
                            ...it,
                            product_id: '',
                            product_variant_id: null,
                            size: it.size || entry.size_awal,
                            hpp: 0,
                        };
                    }
                    const nextSize =
                        it.size && prod.sizes.includes(it.size)
                            ? it.size
                            : entry.size_awal &&
                                prod.sizes.includes(entry.size_awal)
                              ? entry.size_awal
                              : prod.sizes.length > 0
                                ? prod.sizes[0]
                                : it.size || entry.size_awal;
                    const matchedVar = resolveVariant(prod, nextSize);
                    return {
                        ...it,
                        product_id: String(prod.id),
                        product_variant_id: matchedVar?.id ?? null,
                        barang_konfirmasi: formatProductLabel(prod),
                        size: nextSize,
                        hpp: Number(matchedVar?.price ?? 0),
                    };
                }),
            };
        });
    }

    function handleKonfirmasiSizeChange(
        entryIndex: number,
        itemIndex: number,
        nextSize: string
    ) {
        entries = entries.map((entry, eIdx) => {
            if (eIdx !== entryIndex) return entry;
            return {
                ...entry,
                items: entry.items.map((it, iIdx) => {
                    if (iIdx !== itemIndex) return it;
                    const prod = it.product_id
                        ? sellerProducts.find(
                              (p) => String(p.id) === String(it.product_id)
                          )
                        : null;
                    const matchedVar = resolveVariant(prod, nextSize);
                    return {
                        ...it,
                        size: nextSize,
                        product_variant_id: matchedVar?.id ?? null,
                        hpp: matchedVar ? Number(matchedVar.price ?? 0) : it.hpp,
                    };
                }),
            };
        });
    }

    function handleSubmit(event: SubmitEvent) {
        event.preventDefault();
        formError = '';

        if (!tanggal) {
            formError = 'Tanggal wajib diisi.';
            return;
        }
        if (!periodId) {
            formError = 'Periode wajib dipilih.';
            return;
        }
        if (!sellerId) {
            formError =
                'Seller wajib dipilih terlebih dahulu sebelum memilih barang.';
            return;
        }
        if (!storeId) {
            formError = 'Toko seller wajib dipilih.';
            return;
        }

        const sanitizedEntries: Array<{
            barang_awal: string;
            size_awal: string;
            barang_awal_variant_id: number | null;
            hpp_awal: number;
            items: Array<{
                barang_konfirmasi: string;
                size: string;
                product_variant_id: number | null;
                hpp: number;
                qty: number;
            }>;
        }> = [];

        for (let i = 0; i < entries.length; i++) {
            const entry = entries[i];
            if (!entry.barang_awal.trim()) {
                formError = `Barang Awal pada blok #${i + 1} wajib dipilih atau diisi.`;
                return;
            }

            const validItems = entry.items
                .map((it) => ({
                    barang_konfirmasi: it.barang_konfirmasi.trim(),
                    size: it.size.trim() || entry.size_awal.trim(),
                    product_variant_id: it.product_variant_id ?? null,
                    hpp: Number(it.hpp) || 0,
                    qty: Number(it.qty) || 0,
                }))
                .filter((it) => it.barang_konfirmasi !== '' && it.qty > 0);

            if (validItems.length === 0) {
                formError = `Minimal harus ada 1 barang konfirmasi dengan qty > 0 pada Barang Awal #${i + 1}.`;
                return;
            }

            sanitizedEntries.push({
                barang_awal: entry.barang_awal.trim(),
                size_awal: entry.size_awal.trim(),
                barang_awal_variant_id: entry.barang_awal_variant_id ?? null,
                hpp_awal: Number(entry.hpp_awal) || 0,
                items: validItems,
            });
        }

        const periodObj = periods.find(
            (p) => String(p.id) === String(periodId)
        );
        const sellerObj = sellers.find(
            (s) => String(s.id) === String(sellerId)
        );
        const storeObj = sellerObj?.stores.find(
            (st) => String(st.id) === String(storeId)
        );

        const baseHeader = {
            tanggal,
            period_id: Number(periodId),
            periode: periodObj?.name ?? '',
            seller_id: Number(sellerId),
            nama_seller: sellerObj?.seller_name ?? '',
            store_id: Number(storeId),
            toko_seller: storeObj?.store_name ?? '',
            stock_out_id: stockOutId,
        };

        isSubmitting = true;

        if (konfirmasiBarang) {
            const firstEntry = sanitizedEntries[0];
            router.put(
                `/superadmin/warehouse/konfirmasi-barang/${konfirmasiBarang.id}`,
                {
                    ...baseHeader,
                    barang_awal: firstEntry.barang_awal,
                    size_awal: firstEntry.size_awal,
                    barang_awal_variant_id: firstEntry.barang_awal_variant_id,
                    hpp_awal: firstEntry.hpp_awal,
                    items: firstEntry.items,
                },
                {
                    onError: (errors) => {
                        const firstError = Object.values(errors)[0];
                        formError =
                            typeof firstError === 'string'
                                ? firstError
                                : 'Gagal memperbarui konfirmasi barang.';
                    },
                    onFinish: () => {
                        isSubmitting = false;
                    },
                }
            );
        } else {
            router.post(
                '/superadmin/warehouse/konfirmasi-barang',
                {
                    ...baseHeader,
                    entries: sanitizedEntries,
                },
                {
                    onError: (errors) => {
                        const firstError = Object.values(errors)[0];
                        formError =
                            typeof firstError === 'string'
                                ? firstError
                                : 'Gagal menyimpan konfirmasi barang.';
                    },
                    onFinish: () => {
                        isSubmitting = false;
                    },
                }
            );
        }
    }
</script>

<AdminLayout
    title={isEdit ? 'Edit Konfirmasi Barang' : 'Tambah Konfirmasi Barang'}
    breadcrumbs={[
        { name: 'Mutasi Stok & Opname', url: '/superadmin/warehouse/stocks' },
        {
            name: 'Konfirmasi Barang',
            url: '/superadmin/warehouse/konfirmasi-barang',
        },
        { name: isEdit ? 'Edit Data' : 'Tambah Data' },
    ]}
>
    <div class="mx-auto max-w-5xl space-y-6">
        <!-- Back & Title -->
        <div class="space-y-3">
            <Link
                href={backUrl}
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 transition-colors hover:text-violet-600 dark:text-slate-400 dark:hover:text-violet-400"
            >
                <ArrowLeft class="h-4 w-4" />
                Kembali ke Konfirmasi Barang
            </Link>

            <div class="flex items-start gap-3">
                <div
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-violet-500/10 text-violet-600 dark:text-violet-400"
                >
                    <PackageCheck class="h-6 w-6" />
                </div>
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white"
                    >
                        {isEdit
                            ? 'Edit Konfirmasi Barang'
                            : 'Tambah Konfirmasi Barang'}
                    </h1>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                        Pilih seller terlebih dahulu untuk menampilkan daftar produk milik seller. Anda dapat menambahkan lebih dari satu <strong>Barang Awal</strong> (lengkap dengan size awal) dan masing-masing dapat memiliki beberapa <strong>Barang Konfirmasi</strong>.
                    </p>
                </div>
            </div>
        </div>

        {#if formError}
            <div
                class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
            >
                {formError}
            </div>
        {/if}

        <form onsubmit={handleSubmit} class="space-y-6">
            <!-- SECTION 1: Informasi Dasar & Pilih Seller -->
            <div
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="mb-4 flex items-center gap-2 border-b border-slate-100 pb-3 dark:border-slate-800"
                >
                    <span
                        class="flex h-6 w-6 items-center justify-center rounded-full bg-violet-600 text-xs font-bold text-white"
                    >
                        1
                    </span>
                    <h2
                        class="text-sm font-bold text-slate-800 dark:text-slate-100"
                    >
                        Informasi Periode & Seller
                    </h2>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            for="kb-tanggal"
                            class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Tanggal <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="kb-tanggal"
                            type="date"
                            bind:value={tanggal}
                            required
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                    </div>

                    <div>
                        <label
                            for="kb-periode"
                            class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Periode <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="kb-periode"
                            bind:value={periodId}
                            required
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        >
                            <option value="">Pilih Periode</option>
                            {#each periods as p}
                                <option value={String(p.id)}>
                                    {p.name}{p.is_active ? ' (Aktif)' : ''}
                                </option>
                            {/each}
                        </select>
                    </div>

                    <div>
                        <label
                            for="kb-seller"
                            class="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            <Users class="h-3.5 w-3.5 text-violet-500" />
                            Nama Seller <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="kb-seller"
                            bind:value={sellerId}
                            onchange={handleSellerChange}
                            required
                            class="w-full rounded-xl border border-violet-200 bg-violet-50/50 px-3.5 py-2.5 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-violet-900/60 dark:bg-violet-950/30 dark:text-slate-100"
                        >
                            <option value="">
                                -- Pilih Seller Terlebih Dahulu --
                            </option>
                            {#each sellers as s}
                                <option value={String(s.id)}>
                                    {s.seller_name}
                                </option>
                            {/each}
                        </select>
                    </div>

                    <div>
                        <label
                            for="kb-store"
                            class="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            <Store class="h-3.5 w-3.5 text-slate-400" />
                            Toko Seller <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="kb-store"
                            bind:value={storeId}
                            required
                            disabled={!sellerId}
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-800 focus:ring-2 focus:ring-violet-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        >
                            <option value="">
                                {sellerId
                                    ? 'Pilih Toko Seller'
                                    : 'Pilih Seller Terlebih Dahulu'}
                            </option>
                            {#each availableStores as st}
                                <option value={String(st.id)}>
                                    {st.store_name}{st.marketplace
                                        ? ` (${st.marketplace})`
                                        : ''}
                                </option>
                            {/each}
                        </select>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Daftar Barang Awal & Barang Konfirmasi -->
            {#if !sellerId}
                <div
                    class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900"
                >
                    <div
                        class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800"
                    >
                        <Lock class="h-6 w-6" />
                    </div>
                    <h3
                        class="text-sm font-bold text-slate-800 dark:text-slate-100"
                    >
                        Pilih Seller Terlebih Dahulu
                    </h3>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Daftar produk milik seller untuk <strong>Barang Awal</strong> dan <strong>Barang Konfirmasi</strong> akan muncul otomatis setelah Anda memilih seller di atas.
                    </p>
                </div>
            {:else}
                <!-- Toolbar Produk Seller & Filter Cepat -->
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="flex h-6 w-6 items-center justify-center rounded-full bg-violet-600 text-xs font-bold text-white"
                            >
                                2
                            </span>
                            <div>
                                <h2
                                    class="text-sm font-bold text-slate-800 dark:text-slate-100"
                                >
                                    Barang Awal & Barang Konfirmasi — {selectedSeller?.seller_name ?? 'Seller'}
                                </h2>
                                <p
                                    class="text-[11px] text-slate-500 dark:text-slate-400"
                                >
                                    {#if isLoadingProducts}
                                        Memuat produk seller...
                                    {:else}
                                        {sellerProducts.length} produk seller tersedia.
                                    {/if}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            {#if isLoadingProducts}
                                <span
                                    class="inline-flex items-center gap-1.5 text-xs font-medium text-violet-600 dark:text-violet-400"
                                >
                                    <Loader2 class="h-3.5 w-3.5 animate-spin" />
                                    Memuat...
                                </span>
                            {:else}
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2.5 py-1 text-xs font-semibold text-violet-700 dark:bg-violet-950/60 dark:text-violet-300"
                                >
                                    <Package class="h-3.5 w-3.5" />
                                    {entries.length} Barang Awal
                                </span>
                            {/if}

                            {#if !isEdit}
                                <button
                                    type="button"
                                    onclick={addEntry}
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-violet-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-violet-700"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    Tambah Barang Awal
                                </button>
                            {/if}
                        </div>
                    </div>
                </div>

                <!-- Repeater Blok Barang Awal -->
                <div class="space-y-5">
                    {#each entries as entry, entryIdx (entryIdx)}
                        {@const awalSizes = getSizesForProductId(
                            entry.barang_awal_product_id
                        )}
                        {@const entryQty = getEntryTotalQty(entry)}
                        <div
                            class="rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
                        >
                            <!-- Header Blok Barang Awal -->
                            <div
                                class="flex flex-wrap items-center justify-between gap-2 rounded-t-2xl border-b border-slate-200 bg-slate-50/80 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-800/40"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded-lg bg-violet-600 px-2.5 py-1 text-xs font-bold text-white"
                                    >
                                        Barang Awal #{entryIdx + 1}
                                    </span>
                                    <span
                                        class="text-xs font-semibold text-slate-600 dark:text-slate-300"
                                    >
                                        {entry.items.length} barang konfirmasi • {entryQty.toLocaleString('id-ID')} pcs
                                    </span>
                                </div>

                                {#if !isEdit && entries.length > 1}
                                    <button
                                        type="button"
                                        onclick={() => removeEntry(entryIdx)}
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold text-rose-600 transition-colors hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/50"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                        Hapus Barang Awal
                                    </button>
                                {/if}
                            </div>

                            <div class="space-y-5 p-5">
                                <!-- Input Barang Awal + Size Awal -->
                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-12"
                                >
                                    <div class="sm:col-span-5">
                                        <label
                                            for={`kb-awal-prod-${entryIdx}`}
                                            class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300"
                                        >
                                            Pilih Produk Barang Awal
                                        </label>
                                        <ProductSearchSelect
                                            id={`kb-awal-prod-${entryIdx}`}
                                            products={sellerProducts}
                                            value={entry.barang_awal_product_id}
                                            placeholder={isLoadingProducts
                                                ? 'Memuat produk...'
                                                : '-- Cari & Pilih Produk Barang Awal --'}
                                            disabled={isLoadingProducts}
                                            onselect={(val) =>
                                                handleBarangAwalSelect(
                                                    entryIdx,
                                                    val
                                                )}
                                        />
                                    </div>

                                    <div class="sm:col-span-5">
                                        <label
                                            for={`kb-awal-name-${entryIdx}`}
                                            class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300"
                                        >
                                            Nama / SKU Barang Awal <span
                                                class="text-rose-500">*</span
                                            >
                                        </label>
                                        <input
                                            id={`kb-awal-name-${entryIdx}`}
                                            type="text"
                                            bind:value={entry.barang_awal}
                                            required
                                            placeholder="Contoh: STG23"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                        />
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label
                                            for={`kb-awal-size-${entryIdx}`}
                                            class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300"
                                        >
                                            Size Awal
                                        </label>
                                        {#if awalSizes.length > 0}
                                            <select
                                                id={`kb-awal-size-${entryIdx}`}
                                                value={entry.size_awal}
                                                onchange={(e) =>
                                                    handleBarangAwalSizeChange(
                                                        entryIdx,
                                                        (
                                                            e.currentTarget as HTMLSelectElement
                                                        ).value
                                                    )}
                                                class="w-full rounded-xl border border-violet-200 bg-violet-50/50 px-3 py-2.5 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-violet-900/60 dark:bg-violet-950/30 dark:text-slate-100"
                                            >
                                                <option value="">Pilih Size</option>
                                                {#each awalSizes as sz}
                                                    <option value={sz}>
                                                        {sz}
                                                    </option>
                                                {/each}
                                            </select>
                                        {:else}
                                            <input
                                                id={`kb-awal-size-${entryIdx}`}
                                                type="text"
                                                value={entry.size_awal}
                                                oninput={(e) =>
                                                    handleBarangAwalSizeChange(
                                                        entryIdx,
                                                        (
                                                            e.currentTarget as HTMLInputElement
                                                        ).value
                                                    )}
                                                placeholder="M / L / XL"
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                            />
                                        {/if}
                                        {#if entry.hpp_awal > 0}
                                            <div
                                                class="mt-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400"
                                            >
                                                HPP: {formatRupiah(entry.hpp_awal)}/pcs
                                            </div>
                                        {/if}
                                    </div>
                                </div>

                                <!-- Daftar Barang Konfirmasi untuk Barang Awal ini -->
                                <div
                                    class="space-y-3 rounded-2xl border border-slate-200/80 bg-slate-50/60 p-4 dark:border-slate-800 dark:bg-slate-950/40"
                                >
                                    <div
                                        class="flex flex-wrap items-center justify-between gap-2"
                                    >
                                        <h3
                                            class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200"
                                        >
                                            Barang Konfirmasi untuk {entry.barang_awal || `Barang Awal #${entryIdx + 1}`}{entry.size_awal ? ` (Size ${entry.size_awal})` : ''}
                                        </h3>
                                        <button
                                            type="button"
                                            onclick={() =>
                                                addKonfirmasiItem(entryIdx)}
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-violet-100 px-3 py-1.5 text-xs font-semibold text-violet-700 transition-colors hover:bg-violet-200 dark:bg-violet-950/60 dark:text-violet-300 dark:hover:bg-violet-900/60"
                                        >
                                            <Plus class="h-3.5 w-3.5" />
                                            Tambah Barang Konfirmasi
                                        </button>
                                    </div>

                                    <div class="space-y-2.5">
                                        {#each entry.items as item, itemIdx (itemIdx)}
                                            <div
                                                class="rounded-xl border border-slate-200 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900"
                                            >
                                                <div
                                                    class="mb-2 flex items-center justify-between"
                                                >
                                                    <span
                                                        class="text-[11px] font-bold uppercase tracking-wider text-violet-600 dark:text-violet-400"
                                                    >
                                                        Konfirmasi #{itemIdx + 1}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onclick={() =>
                                                            removeKonfirmasiItem(
                                                                entryIdx,
                                                                itemIdx
                                                            )}
                                                        disabled={entry.items
                                                            .length <= 1}
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-0.5 text-[11px] font-semibold text-rose-600 transition-colors hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-30 dark:text-rose-400 dark:hover:bg-rose-950/50"
                                                    >
                                                        <Trash2
                                                            class="h-3 w-3"
                                                        />
                                                        Hapus
                                                    </button>
                                                </div>

                                                <div
                                                    class="grid grid-cols-1 gap-3 sm:grid-cols-12"
                                                >
                                                    <div class="sm:col-span-4">
                                                        <label
                                                            for={`kb-item-prod-${entryIdx}-${itemIdx}`}
                                                            class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-400"
                                                        >
                                                            Pilih Produk Seller
                                                        </label>
                                                        <ProductSearchSelect
                                                            id={`kb-item-prod-${entryIdx}-${itemIdx}`}
                                                            products={sellerProducts}
                                                            value={item.product_id}
                                                            placeholder={isLoadingProducts
                                                                ? 'Memuat produk...'
                                                                : '-- Cari & Pilih Produk Seller --'}
                                                            disabled={isLoadingProducts}
                                                            onselect={(val) =>
                                                                handleKonfirmasiProductSelect(
                                                                    entryIdx,
                                                                    itemIdx,
                                                                    val
                                                                )}
                                                        />
                                                    </div>

                                                    <div class="sm:col-span-4">
                                                        <label
                                                            for={`kb-item-name-${entryIdx}-${itemIdx}`}
                                                            class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-400"
                                                        >
                                                            Barang Konfirmasi <span
                                                                class="text-rose-500"
                                                                >*</span
                                                            >
                                                        </label>
                                                        <input
                                                            id={`kb-item-name-${entryIdx}-${itemIdx}`}
                                                            type="text"
                                                            bind:value={
                                                                item.barang_konfirmasi
                                                            }
                                                            required
                                                            placeholder="Contoh: STG22 / STG24"
                                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                                        />
                                                    </div>

                                                    <div class="sm:col-span-2">
                                                        <label
                                                            for={`kb-item-size-${entryIdx}-${itemIdx}`}
                                                            class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-400"
                                                        >
                                                            Size
                                                        </label>
                                                        {#if getSizesForProductId(item.product_id).length > 0}
                                                            <select
                                                                id={`kb-item-size-${entryIdx}-${itemIdx}`}
                                                                value={item.size}
                                                                onchange={(e) =>
                                                                    handleKonfirmasiSizeChange(
                                                                        entryIdx,
                                                                        itemIdx,
                                                                        (
                                                                            e.currentTarget as HTMLSelectElement
                                                                        ).value
                                                                    )}
                                                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                                            >
                                                                <option value="">
                                                                    Pilih Size
                                                                </option>
                                                                {#each getSizesForProductId(item.product_id) as sz}
                                                                    <option value={sz}>
                                                                        {sz}
                                                                    </option>
                                                                {/each}
                                                            </select>
                                                        {:else}
                                                            <input
                                                                id={`kb-item-size-${entryIdx}-${itemIdx}`}
                                                                type="text"
                                                                value={item.size}
                                                                oninput={(e) =>
                                                                    handleKonfirmasiSizeChange(
                                                                        entryIdx,
                                                                        itemIdx,
                                                                        (
                                                                            e.currentTarget as HTMLInputElement
                                                                        ).value
                                                                    )}
                                                                placeholder="Contoh: 3XL"
                                                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                                            />
                                                        {/if}
                                                        {#if item.hpp > 0}
                                                            <div
                                                                class="mt-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400"
                                                            >
                                                                HPP: {formatRupiah(item.hpp)}
                                                            </div>
                                                        {/if}
                                                    </div>

                                                    <div class="sm:col-span-2">
                                                        <label
                                                            for={`kb-item-qty-${entryIdx}-${itemIdx}`}
                                                            class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-400"
                                                        >
                                                            Qty <span
                                                                class="text-rose-500"
                                                                >*</span
                                                            >
                                                        </label>
                                                        <input
                                                            id={`kb-item-qty-${entryIdx}-${itemIdx}`}
                                                            type="number"
                                                            min="1"
                                                            bind:value={item.qty}
                                                            required
                                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        {/each}
                                    </div>

                                    <!-- Live HPP Comparison Bar for this Barang Awal -->
                                    {#if entry.hpp_awal > 0 || getEntryTotalHppKonfirmasi(entry) > 0}
                                        {@const hppAwalTotal = getEntryTotalHppAwal(entry)}
                                        {@const hppKonfTotal = getEntryTotalHppKonfirmasi(entry)}
                                        {@const selisih = getEntrySelisihProfit(entry)}
                                        <div
                                            class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-900"
                                        >
                                            <div class="flex flex-wrap items-center gap-4">
                                                <div>
                                                    <span class="text-[11px] text-slate-400">HPP Sebelum:</span>
                                                    <span class="ml-1 font-bold text-slate-700 dark:text-slate-200">
                                                        {formatRupiah(hppAwalTotal)}
                                                    </span>
                                                </div>
                                                <div>
                                                    <span class="text-[11px] text-slate-400">HPP Sesudah:</span>
                                                    <span class="ml-1 font-bold text-slate-700 dark:text-slate-200">
                                                        {formatRupiah(hppKonfTotal)}
                                                    </span>
                                                </div>
                                            </div>
                                            <div
                                                class="font-extrabold {selisih > 0
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : selisih < 0
                                                      ? 'text-rose-600 dark:text-rose-400'
                                                      : 'text-slate-500'}"
                                            >
                                                {selisih > 0
                                                    ? `+${formatRupiah(selisih)} (Profit Naik)`
                                                    : selisih < 0
                                                      ? `${formatRupiah(selisih)} (Minus)`
                                                      : 'Rp 0 (Impas)'}
                                            </div>
                                        </div>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    {/each}
                </div>

                <!-- Tombol Tambah Barang Awal di Bawah + Grand Total Summary -->
                <div
                    class="flex flex-col gap-3 rounded-2xl border border-violet-200/80 bg-violet-50/70 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-violet-900/60 dark:bg-violet-950/30"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        {#if !isEdit}
                            <button
                                type="button"
                                onclick={addEntry}
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-violet-300 bg-white px-3.5 py-2 text-xs font-semibold text-violet-700 shadow-xs transition-colors hover:bg-violet-50 dark:border-violet-800 dark:bg-slate-900 dark:text-violet-300 dark:hover:bg-slate-800"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Tambah Barang Awal Lainnya
                            </button>
                        {/if}
                        <span
                            class="text-xs font-semibold text-slate-600 dark:text-slate-300"
                        >
                            {entries.length} Barang Awal • {grandTotalKonfirmasiItems} Item Konfirmasi
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-5 text-left sm:text-right">
                        <div>
                            <div
                                class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Estimasi Selisih Profit
                            </div>
                            <div
                                class="text-base font-extrabold {grandSelisihProfit > 0
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : grandSelisihProfit < 0
                                      ? 'text-rose-600 dark:text-rose-400'
                                      : 'text-slate-600 dark:text-slate-300'}"
                            >
                                {grandSelisihProfit > 0
                                    ? `+${formatRupiah(grandSelisihProfit)}`
                                    : formatRupiah(grandSelisihProfit)}
                            </div>
                        </div>
                        <div>
                            <div
                                class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Total Qty Keseluruhan
                            </div>
                            <div
                                class="text-lg font-extrabold text-violet-600 dark:text-violet-400"
                            >
                                {grandTotalQty.toLocaleString('id-ID')} pcs
                            </div>
                        </div>
                    </div>
                </div>
            {/if}

            <!-- Form Footer Actions -->
            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <Link
                    href={backUrl}
                    class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
                >
                    Batal
                </Link>
                <button
                    type="submit"
                    disabled={isSubmitting || !sellerId}
                    class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-violet-600 px-6 py-2.5 text-xs font-semibold text-white shadow-lg shadow-violet-600/30 transition-colors hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <Save class="h-4 w-4" />
                    {isSubmitting
                        ? 'Menyimpan...'
                        : isEdit
                          ? 'Simpan Perubahan'
                          : entries.length > 1
                            ? `Simpan ${entries.length} Konfirmasi Barang`
                            : 'Simpan Konfirmasi Barang'}
                </button>
            </div>
        </form>
    </div>
</AdminLayout>
