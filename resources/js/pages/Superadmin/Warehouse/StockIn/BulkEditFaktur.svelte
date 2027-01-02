<script lang="ts">
    import AdminLayout from "@/layouts/AdminLayout.svelte";
    import { router, Link } from "@inertiajs/svelte";
    import { toast } from "svelte-sonner";
    import {
        ArrowLeft,
        Save,
        Search,
        RotateCcw,
        FileText,
        CheckCircle2,
        X,
        Edit2,
        Wand2,
    } from "@lucide/svelte";

    interface InvoiceRow {
        id: number;
        invoice_number: string;
        no_faktur: string;
        date: string;
        note: string;
        period_name: string;
        total_qty: number;
        total_hpp: number;
    }

    let {
        sellers = [],
        periods = [],
        invoices = [],
        hasNoFakturCol = true,
        filters = { seller_id: "", period_id: "all", faktur_status: "all", search: "" },
    }: {
        sellers?: Array<{ id: number; seller_name: string }>;
        periods?: Array<{ id: number; name: string; is_active?: boolean }>;
        invoices?: InvoiceRow[];
        hasNoFakturCol?: boolean;
        filters?: {
            seller_id?: string;
            period_id?: string;
            faktur_status?: string;
            search?: string;
        };
    } = $props();

    let sellerId = $state(String(filters.seller_id ?? ""));
    let periodId = $state(String(filters.period_id ?? "all"));
    let fakturStatus = $state(String(filters.faktur_status ?? "all"));
    let searchQuery = $state(String(filters.search ?? ""));

    // Local editable map: invoice.id -> current input string
    let draftMap = $state<Record<number, string>>({});
    let selectedIds = $state<Record<number, boolean>>({});
    let quickFillValue = $state("");
    let isSaving = $state(false);
    let savingRowId = $state<number | null>(null);

    // Sync local draft values whenever invoices reload from server
    $effect(() => {
        const next: Record<number, string> = {};
        for (const inv of invoices) {
            next[inv.id] = inv.no_faktur ?? "";
        }
        draftMap = next;
        selectedIds = {};
    });

    function formatRupiah(num: number): string {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
        }).format(num || 0);
    }

    function formatDate(dateStr: string): string {
        if (!dateStr) return "-";
        return new Date(dateStr).toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
    }

    function applyFilter() {
        const params: Record<string, string> = {};
        if (sellerId) params.seller_id = sellerId;
        if (periodId && periodId !== "all") params.period_id = periodId;
        if (fakturStatus && fakturStatus !== "all") params.faktur_status = fakturStatus;
        if (searchQuery.trim()) params.search = searchQuery.trim();

        router.get("/superadmin/warehouse/stock-in/bulk-edit-faktur", params, {
            preserveState: true,
            replace: true,
        });
    }

    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    function handleSearchInput() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => applyFilter(), 350);
    }

    function resetFilters() {
        sellerId = "";
        periodId = "all";
        fakturStatus = "all";
        searchQuery = "";
        applyFilter();
    }

    let allSelected = $derived(
        invoices.length > 0 && invoices.every((inv) => !!selectedIds[inv.id])
    );

    let selectedCount = $derived(
        invoices.filter((inv) => !!selectedIds[inv.id]).length
    );

    function toggleSelectAll() {
        if (allSelected) {
            selectedIds = {};
        } else {
            const next: Record<number, boolean> = {};
            for (const inv of invoices) {
                next[inv.id] = true;
            }
            selectedIds = next;
        }
    }

    function applyQuickFill() {
        const val = quickFillValue.trim();
        const targets = invoices.filter((inv) => !!selectedIds[inv.id]);
        if (targets.length === 0) {
            toast.error("Centang minimal 1 invoice terlebih dahulu.");
            return;
        }
        const next = { ...draftMap };
        for (const inv of targets) {
            next[inv.id] = val;
        }
        draftMap = next;
        toast.success(`Mengisi No. Faktur pada ${targets.length} invoice terpilih.`);
    }

    let changedRows = $derived.by(() => {
        return invoices
            .filter((inv) => {
                const orig = (inv.no_faktur ?? "").trim();
                const curr = (draftMap[inv.id] ?? "").trim();
                return orig !== curr;
            })
            .map((inv) => ({
                id: inv.id,
                no_faktur: (draftMap[inv.id] ?? "").trim() || null,
            }));
    });

    function saveSingleRow(inv: InvoiceRow) {
        const val = (draftMap[inv.id] ?? "").trim() || null;
        if ((inv.no_faktur ?? "").trim() === (val ?? "")) {
            return;
        }

        savingRowId = inv.id;
        router.post(
            "/superadmin/warehouse/stock-in/bulk-edit-faktur",
            { updates: [{ id: inv.id, no_faktur: val }] },
            {
                preserveScroll: true,
                onFinish: () => {
                    savingRowId = null;
                },
                onError: (errors) => {
                    const firstErr = Object.values(errors)[0] || "Gagal menyimpan No. Faktur.";
                    toast.error(String(firstErr));
                },
            }
        );
    }

    function saveChanges() {
        if (changedRows.length === 0) {
            toast.info("Belum ada perubahan No. Faktur yang perlu disimpan.");
            return;
        }

        isSaving = true;
        router.post(
            "/superadmin/warehouse/stock-in/bulk-edit-faktur",
            { updates: changedRows },
            {
                preserveScroll: true,
                onFinish: () => {
                    isSaving = false;
                },
                onError: (errors) => {
                    const firstErr = Object.values(errors)[0] || "Gagal menyimpan No. Faktur.";
                    toast.error(String(firstErr));
                },
            }
        );
    }

    const selectedSellerName = $derived(
        sellers.find((s) => String(s.id) === String(sellerId))?.seller_name ?? ""
    );
</script>

<AdminLayout
    title="Bulk Edit Faktur Stock In"
    breadcrumbs={[
        { name: "Warehouse" },
        { name: "Stock In", href: "/superadmin/warehouse/stock-in" },
        { name: "Bulk Edit Faktur" },
    ]}
>
    <div class="space-y-5">
        <!-- Header Banner -->
        <div
            class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 rounded-2xl bg-white/95 dark:bg-slate-900/95 p-6 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25"
        >
            <div class="flex items-start gap-4">
                <Link
                    href="/superadmin/warehouse/stock-in"
                    class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 p-2.5 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shadow-xs shrink-0"
                    title="Kembali ke Stock In"
                >
                    <ArrowLeft class="h-5 w-5" />
                </Link>

                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900 dark:text-slate-50 tracking-tight flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border border-indigo-500/25">
                            <Edit2 class="h-5 w-5" />
                        </span>
                        Bulk Edit No. Faktur Stock In
                    </h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Hanya mengubah kolom <strong>No. Faktur</strong> pada header invoice (detail barang & stok fisik tidak disentuh).
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onclick={saveChanges}
                    disabled={isSaving || changedRows.length === 0 || !hasNoFakturCol}
                    class="inline-flex items-center gap-2 rounded-xl bg-[#E6007A] px-4 py-2.5 text-xs font-bold text-white shadow-md shadow-[#E6007A]/25 hover:bg-[#c9006b] disabled:opacity-50 disabled:cursor-not-allowed transition-all"
                >
                    <Save class="h-4 w-4" />
                    {isSaving
                        ? "Menyimpan..."
                        : `Simpan Perubahan (${changedRows.length})`}
                </button>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-4 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-3">
                    <label for="bulk-seller" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                        Pilih Mitra (Seller) *
                    </label>
                    <select
                        id="bulk-seller"
                        bind:value={sellerId}
                        onchange={applyFilter}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-[#E6007A]/40"
                    >
                        <option value="">-- Pilih Mitra Seller --</option>
                        {#each sellers as s}
                            <option value={String(s.id)}>{s.seller_name}</option>
                        {/each}
                    </select>
                </div>

                <div class="lg:col-span-3">
                    <label for="bulk-period" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                        Periode
                    </label>
                    <select
                        id="bulk-period"
                        bind:value={periodId}
                        onchange={applyFilter}
                        disabled={!sellerId}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-[#E6007A]/40 disabled:opacity-60"
                    >
                        <option value="all">Semua Periode</option>
                        {#each periods as p}
                            <option value={String(p.id)}>{p.name}{p.is_active ? " (Aktif)" : ""}</option>
                        {/each}
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="bulk-status" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                        Status Faktur
                    </label>
                    <select
                        id="bulk-status"
                        bind:value={fakturStatus}
                        onchange={applyFilter}
                        disabled={!sellerId}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-[#E6007A]/40 disabled:opacity-60"
                    >
                        <option value="all">Semua</option>
                        <option value="empty">Belum Ada Faktur</option>
                        <option value="filled">Sudah Ada Faktur</option>
                    </select>
                </div>

                <div class="lg:col-span-3">
                    <label for="bulk-search" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                        Cari Invoice / Faktur
                    </label>
                    <div class="relative">
                        <Search class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" />
                        <input
                            id="bulk-search"
                            type="text"
                            bind:value={searchQuery}
                            oninput={handleSearchInput}
                            disabled={!sellerId}
                            placeholder="Cari no. invoice / faktur..."
                            class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-9 pr-8 py-2.5 text-xs text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-[#E6007A]/40 disabled:opacity-60"
                        />
                        {#if searchQuery}
                            <button
                                type="button"
                                onclick={() => {
                                    searchQuery = "";
                                    applyFilter();
                                }}
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        {/if}
                    </div>
                </div>

                <div class="lg:col-span-1">
                    <button
                        type="button"
                        onclick={resetFilters}
                        class="w-full inline-flex items-center justify-center rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                        title="Reset filter"
                    >
                        <RotateCcw class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>

        {#if !sellerId}
            <div class="rounded-2xl bg-white/95 dark:bg-slate-900/95 p-12 text-center border border-dashed border-slate-300 dark:border-slate-700">
                <FileText class="h-10 w-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
                <p class="text-sm font-bold text-slate-700 dark:text-slate-200">
                    Pilih Mitra (Seller) terlebih dahulu
                </p>
                <p class="text-xs text-slate-400 mt-1">
                    Daftar invoice Stock In milik mitra tersebut akan muncul di sini untuk diisi No. Faktur secara massal.
                </p>
            </div>
        {:else}
            <!-- Quick Fill Bar -->
            {#if invoices.length > 0}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200/80 dark:border-indigo-900 px-4 py-3">
                    <div class="text-xs text-indigo-800 dark:text-indigo-200">
                        Menampilkan <strong>{invoices.length}</strong> invoice milik <strong>{selectedSellerName}</strong>
                        {#if selectedCount > 0}
                            · <span class="font-bold">{selectedCount} dicentang</span>
                        {/if}
                        {#if changedRows.length > 0}
                            · <span class="font-bold text-[#E6007A] dark:text-pink-400">{changedRows.length} diubah</span>
                        {/if}
                    </div>

                    <div class="flex items-center gap-2">
                        <input
                            type="text"
                            bind:value={quickFillValue}
                            placeholder="Isi massal No. Faktur..."
                            maxlength="100"
                            class="w-44 rounded-lg border border-indigo-200 dark:border-indigo-800 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-mono text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/40"
                        />
                        <button
                            type="button"
                            onclick={applyQuickFill}
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 transition-colors"
                        >
                            <Wand2 class="h-3.5 w-3.5" />
                            Terapkan ({selectedCount})
                        </button>
                    </div>
                </div>
            {/if}

            <!-- Header-Only Invoice Table -->
            <div class="rounded-2xl bg-white/95 dark:bg-slate-900/95 shadow-xs border border-[#E6007A]/15 dark:border-[#E6007A]/25 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-950 text-slate-500 font-semibold uppercase text-[10px] border-b border-slate-200/80 dark:border-slate-800">
                            <tr>
                                <th class="p-3.5 w-10 text-center">
                                    <input
                                        type="checkbox"
                                        checked={allSelected}
                                        onchange={toggleSelectAll}
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                </th>
                                <th class="p-3.5">No. Invoice</th>
                                <th class="p-3.5">Tanggal</th>
                                <th class="p-3.5">Periode</th>
                                <th class="p-3.5 min-w-[180px]">Catatan</th>
                                <th class="p-3.5 text-right">Qty</th>
                                <th class="p-3.5 text-right">Total HPP</th>
                                <th class="p-3.5 min-w-[200px]">No. Faktur (Editable)</th>
                                <th class="p-3.5 text-center w-28">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            {#each invoices as inv (inv.id)}
                                {@const isChanged = (inv.no_faktur ?? "").trim() !== (draftMap[inv.id] ?? "").trim()}
                                <tr class="transition-colors {isChanged ? 'bg-pink-50/60 dark:bg-[#E6007A]/10' : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/30'}">
                                    <td class="p-3.5 text-center">
                                        <input
                                            type="checkbox"
                                            bind:checked={selectedIds[inv.id]}
                                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                        />
                                    </td>
                                    <td class="p-3.5 font-mono font-bold text-[#E6007A] dark:text-pink-400 whitespace-nowrap">
                                        {#if (inv.no_faktur ?? "").trim() !== ""}
                                            <Link
                                                href={`/superadmin/warehouse/stock-in/detail-per-periode?no_faktur=${encodeURIComponent(inv.no_faktur.trim())}&period_id=all&seller_id=${sellerId}`}
                                                class="hover:underline decoration-[#E6007A]/60 underline-offset-2"
                                                title={`Lihat detail faktur ${inv.no_faktur}`}
                                            >
                                                {inv.invoice_number}
                                            </Link>
                                        {:else}
                                            <span title="Isi No. Faktur terlebih dahulu untuk melihat detail per-faktur">
                                                {inv.invoice_number}
                                            </span>
                                        {/if}
                                    </td>
                                    <td class="p-3.5 whitespace-nowrap text-slate-700 dark:text-slate-200">
                                        {formatDate(inv.date)}
                                    </td>
                                    <td class="p-3.5 text-slate-500 dark:text-slate-400">
                                        {inv.period_name}
                                    </td>
                                    <td class="p-3.5 text-slate-600 dark:text-slate-300 max-w-xs">
                                        {inv.note || "-"}
                                    </td>
                                    <td class="p-3.5 text-right font-bold text-sky-600 dark:text-sky-400 whitespace-nowrap">
                                        {inv.total_qty.toLocaleString("id-ID")} pcs
                                    </td>
                                    <td class="p-3.5 text-right font-bold text-slate-800 dark:text-slate-100 whitespace-nowrap">
                                        {formatRupiah(inv.total_hpp)}
                                    </td>
                                    <td class="p-2.5">
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="text"
                                                bind:value={draftMap[inv.id]}
                                                placeholder="Kosong (opsional)"
                                                maxlength="100"
                                                class="w-full rounded-lg border px-3 py-1.5 text-xs font-mono font-semibold focus:ring-2 focus:ring-[#E6007A]/40 {isChanged
                                                    ? 'border-[#E6007A] bg-white dark:bg-slate-900 text-[#E6007A] dark:text-pink-300'
                                                    : 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100'}"
                                            />
                                            {#if isChanged}
                                                <span class="text-[10px] font-bold text-[#E6007A] shrink-0">Diubah</span>
                                            {:else if (inv.no_faktur ?? "") !== ""}
                                                <CheckCircle2 class="h-4 w-4 text-emerald-500 shrink-0" />
                                            {/if}
                                        </div>
                                    </td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <button
                                            type="button"
                                            onclick={() => saveSingleRow(inv)}
                                            disabled={!isChanged || savingRowId === inv.id || isSaving || !hasNoFakturCol}
                                            class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-[11px] font-bold transition-all {isChanged
                                                ? 'bg-[#E6007A] text-white hover:bg-[#c9006b] shadow-xs cursor-pointer'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'}"
                                        >
                                            <Save class="h-3 w-3" />
                                            {savingRowId === inv.id ? "..." : "Simpan"}
                                        </button>
                                    </td>
                                </tr>
                            {:else}
                                <tr>
                                    <td colspan="9" class="p-10 text-center text-slate-400">
                                        Tidak ada invoice Stock In ditemukan untuk filter ini.
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            </div>
        {/if}
    </div>
</AdminLayout>
