<script lang="ts">
    import { Search, ChevronDown, Check, X } from '@lucide/svelte';

    export interface SearchableProduct {
        id: number;
        product_name: string;
        sku: string;
        sizes: string[];
        variants: Array<{
            id: number;
            sku: string;
            size: string;
            color: string;
            price?: number;
        }>;
    }

    let {
        id = '',
        products = [],
        value = '',
        placeholder = '-- Cari & Pilih Produk --',
        disabled = false,
        onselect,
    }: {
        id?: string;
        products?: SearchableProduct[];
        value?: string;
        placeholder?: string;
        disabled?: boolean;
        onselect?: (productId: string) => void;
    } = $props();

    let isOpen = $state(false);
    let query = $state('');
    let containerEl = $state<HTMLDivElement | null>(null);
    let searchInputEl = $state<HTMLInputElement | null>(null);

    let selectedProduct = $derived(
        products.find((p) => String(p.id) === String(value)) ?? null
    );

    let filteredProducts = $derived.by(() => {
        const q = query.trim().toLowerCase();
        if (!q) return products.slice(0, 60);
        return products
            .filter(
                (p) =>
                    p.product_name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q) ||
                    p.variants.some((v) => v.sku.toLowerCase().includes(q))
            )
            .slice(0, 60);
    });

    function formatLabel(p: SearchableProduct): string {
        return p.sku ? `${p.product_name} (${p.sku})` : p.product_name;
    }

    function toggleOpen() {
        if (disabled) return;
        isOpen = !isOpen;
        if (isOpen) {
            query = '';
            setTimeout(() => {
                searchInputEl?.focus();
            }, 0);
        }
    }

    function selectProduct(prod: SearchableProduct) {
        onselect?.(String(prod.id));
        isOpen = false;
        query = '';
    }

    function clearSelection(event: MouseEvent) {
        event.stopPropagation();
        onselect?.('');
        query = '';
    }

    function handleWindowClick(event: MouseEvent) {
        if (!isOpen || !containerEl) return;
        if (!containerEl.contains(event.target as Node)) {
            isOpen = false;
        }
    }

    function handleKeydown(event: KeyboardEvent) {
        if (event.key === 'Escape' && isOpen) {
            isOpen = false;
        }
    }
</script>

<svelte:window onclick={handleWindowClick} onkeydown={handleKeydown} />

<div bind:this={containerEl} class="relative w-full">
    <button
        {id}
        type="button"
        onclick={toggleOpen}
        {disabled}
        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-left text-xs text-slate-800 transition-colors focus:outline-none focus:ring-2 focus:ring-violet-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
    >
        <span
            class="truncate {selectedProduct
                ? 'font-semibold text-slate-800 dark:text-slate-100'
                : 'text-slate-400 dark:text-slate-500'}"
        >
            {selectedProduct ? formatLabel(selectedProduct) : placeholder}
        </span>

        <span class="flex shrink-0 items-center gap-1">
            {#if selectedProduct && !disabled}
                <span
                    role="button"
                    tabindex="-1"
                    onclick={clearSelection}
                    onkeydown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            onselect?.('');
                        }
                    }}
                    class="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    title="Hapus pilihan"
                >
                    <X class="h-3.5 w-3.5" />
                </span>
            {/if}
            <ChevronDown
                class="h-3.5 w-3.5 text-slate-400 transition-transform {isOpen
                    ? 'rotate-180'
                    : ''}"
            />
        </span>
    </button>

    {#if isOpen}
        <div
            class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900"
        >
            <div
                class="border-b border-slate-100 p-2 dark:border-slate-800"
            >
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-2.5 top-2 h-3.5 w-3.5 text-slate-400"
                    />
                    <input
                        bind:this={searchInputEl}
                        type="text"
                        bind:value={query}
                        placeholder="Ketik nama produk atau SKU..."
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 py-1.5 pl-8 pr-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>
            </div>

            <div class="max-h-60 overflow-y-auto py-1">
                {#if filteredProducts.length === 0}
                    <div
                        class="px-3 py-4 text-center text-xs text-slate-400 dark:text-slate-500"
                    >
                        {products.length === 0
                            ? 'Seller belum memiliki produk.'
                            : `Produk "${query}" tidak ditemukan.`}
                    </div>
                {:else}
                    {#each filteredProducts as prod (prod.id)}
                        {@const isSelected = String(prod.id) === String(value)}
                        <button
                            type="button"
                            onclick={() => selectProduct(prod)}
                            class="flex w-full cursor-pointer items-start justify-between gap-2 px-3 py-2 text-left text-xs transition-colors {isSelected
                                ? 'bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300'
                                : 'text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800/70'}"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-semibold">
                                    {prod.product_name}
                                </div>
                                <div
                                    class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-400 dark:text-slate-400"
                                >
                                    {#if prod.sku}
                                        <span
                                            class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                        >
                                            {prod.sku}
                                        </span>
                                    {/if}
                                    {#if prod.sizes.length > 0}
                                        <span>
                                            Size: {prod.sizes.join(', ')}
                                        </span>
                                    {/if}
                                </div>
                            </div>
                            {#if isSelected}
                                <Check
                                    class="mt-0.5 h-4 w-4 shrink-0 text-violet-600 dark:text-violet-400"
                                />
                            {/if}
                        </button>
                    {/each}
                    {#if products.length > 60 && !query.trim()}
                        <div
                            class="border-t border-slate-100 px-3 py-1.5 text-center text-[10px] text-slate-400 dark:border-slate-800"
                        >
                            Menampilkan 60 dari {products.length} produk — ketik untuk mencari lebih spesifik
                        </div>
                    {/if}
                {/if}
            </div>
        </div>
    {/if}
</div>
