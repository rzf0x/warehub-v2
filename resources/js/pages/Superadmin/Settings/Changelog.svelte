<script lang="ts">
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import { History, Search, Sparkles, Wrench, Zap, ShieldCheck, GitCommitHorizontal, Calendar, Tag } from '@lucide/svelte';

    type EntryType = 'feat' | 'fix' | 'perf' | 'security';

    interface ChangelogEntry {
        version: string;
        date: string;
        type: EntryType;
        scope: string;
        hash: string;
        title: string;
        highlights: string[];
    }

    let {
        changelog,
    }: {
        changelog: {
            app_name: string;
            current_version: string;
            last_updated: string;
            entries: ChangelogEntry[];
        };
    } = $props();

    let search = $state('');
    let selectedType = $state<'all' | EntryType>('all');

    const typeMeta: Record<EntryType, { label: string; badgeClass: string; dotClass: string }> = {
        feat: {
            label: 'Fitur Baru',
            badgeClass: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-900',
            dotClass: 'bg-indigo-500 ring-indigo-100 dark:ring-indigo-950',
        },
        fix: {
            label: 'Perbaikan',
            badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-900',
            dotClass: 'bg-emerald-500 ring-emerald-100 dark:ring-emerald-950',
        },
        perf: {
            label: 'Performa',
            badgeClass: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-900',
            dotClass: 'bg-amber-500 ring-amber-100 dark:ring-amber-950',
        },
        security: {
            label: 'Keamanan',
            badgeClass: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-900',
            dotClass: 'bg-rose-500 ring-rose-100 dark:ring-rose-950',
        },
    };

    const counts = $derived.by(() => {
        const result = { all: changelog.entries.length, feat: 0, fix: 0, perf: 0, security: 0 };
        for (const e of changelog.entries) {
            if (e.type in result) result[e.type]++;
        }
        return result;
    });

    const filteredEntries = $derived.by(() => {
        const q = search.trim().toLowerCase();
        return changelog.entries.filter((entry) => {
            if (selectedType !== 'all' && entry.type !== selectedType) return false;
            if (!q) return true;
            return (
                entry.title.toLowerCase().includes(q) ||
                entry.version.toLowerCase().includes(q) ||
                entry.scope.toLowerCase().includes(q) ||
                entry.hash.toLowerCase().includes(q) ||
                entry.highlights.some((h) => h.toLowerCase().includes(q))
            );
        });
    });

    function formatDate(dateStr: string): string {
        const d = new Date(`${dateStr}T00:00:00`);
        if (isNaN(d.getTime())) return dateStr;
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(d);
    }
</script>

<AdminLayout
    title="Changelog Update"
    breadcrumbs={[{ name: 'Pengaturan Sistem' }, { name: 'Changelog Update' }]}
>
    <!-- Header -->
    <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2.5">
                <History class="h-7 w-7 text-emerald-600 dark:text-emerald-400" />
                Changelog {changelog.app_name}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Riwayat lengkap fitur baru, perbaikan bug, optimasi performa, dan pembaruan keamanan dari awal hingga sekarang.
            </p>
        </div>

        <div class="flex items-center gap-2 self-start sm:self-auto">
            <span class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-bold text-white shadow-md shadow-indigo-600/25">
                <Tag class="h-3.5 w-3.5" />
                {changelog.current_version}
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3.5 py-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                <Calendar class="h-3.5 w-3.5 text-slate-400" />
                Update terakhir: {formatDate(changelog.last_updated)}
            </span>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Total Rilis</p>
            <p class="mt-1 text-2xl font-bold text-slate-800 dark:text-slate-100">{counts.all}</p>
        </div>
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <p class="text-xs font-semibold uppercase text-indigo-500 flex items-center gap-1"><Sparkles class="h-3.5 w-3.5" /> Fitur Baru</p>
            <p class="mt-1 text-2xl font-bold text-slate-800 dark:text-slate-100">{counts.feat}</p>
        </div>
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <p class="text-xs font-semibold uppercase text-emerald-500 flex items-center gap-1"><Wrench class="h-3.5 w-3.5" /> Perbaikan</p>
            <p class="mt-1 text-2xl font-bold text-slate-800 dark:text-slate-100">{counts.fix}</p>
        </div>
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs">
            <p class="text-xs font-semibold uppercase text-amber-500 flex items-center gap-1"><Zap class="h-3.5 w-3.5" /> Performa / Keamanan</p>
            <p class="mt-1 text-2xl font-bold text-slate-800 dark:text-slate-100">{counts.perf + counts.security}</p>
        </div>
    </div>

    <!-- Search & Filter -->
    <div class="mb-8 rounded-2xl bg-white dark:bg-slate-900 p-4 border border-slate-100 dark:border-slate-800 shadow-xs flex flex-col md:flex-row gap-3 md:items-center md:justify-between">
        <div class="relative flex-1 max-w-md">
            <Search class="absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" />
            <input
                type="text"
                bind:value={search}
                placeholder="Cari update, modul, versi, atau hash commit..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-10 pr-4 py-2 text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
            />
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {#each [
                { key: 'all', label: `Semua (${counts.all})` },
                { key: 'feat', label: `Fitur (${counts.feat})` },
                { key: 'fix', label: `Fix (${counts.fix})` },
                { key: 'perf', label: `Performa (${counts.perf})` },
                { key: 'security', label: `Keamanan (${counts.security})` },
            ] as tab}
                <button
                    type="button"
                    onclick={() => (selectedType = tab.key as 'all' | EntryType)}
                    class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition-colors border
                    {selectedType === tab.key
                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                        : 'bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800'}"
                >
                    {tab.label}
                </button>
            {/each}
        </div>
    </div>

    <!-- Timeline -->
    {#if filteredEntries.length === 0}
        <div class="rounded-2xl bg-white dark:bg-slate-900 p-12 text-center border border-slate-100 dark:border-slate-800">
            <History class="h-10 w-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
            <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Tidak ada riwayat update yang cocok.</p>
            <p class="text-xs text-slate-500 mt-1">Coba ubah kata kunci pencarian atau filter kategori.</p>
        </div>
    {:else}
        <div class="relative space-y-6 before:absolute before:left-4 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200 dark:before:bg-slate-800">
            {#each filteredEntries as entry, i}
                {@const meta = typeMeta[entry.type] ?? typeMeta.feat}
                <article class="relative pl-12">
                    <span
                        class="absolute left-[9px] top-6 h-4 w-4 rounded-full ring-4 {meta.dotClass}"
                    ></span>

                    <div class="rounded-2xl bg-white dark:bg-slate-900 p-5 border border-slate-100 dark:border-slate-800 shadow-xs hover:border-indigo-200 dark:hover:border-indigo-900 transition-colors">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="font-mono text-xs font-bold text-slate-900 dark:text-white bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 rounded-lg">
                                {entry.version}
                            </span>

                            {#if i === 0 && selectedType === 'all' && !search.trim()}
                                <span class="rounded-lg bg-emerald-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">
                                    Terbaru
                                </span>
                            {/if}

                            <span class="rounded-lg border px-2.5 py-0.5 text-[11px] font-semibold inline-flex items-center gap-1 {meta.badgeClass}">
                                {#if entry.type === 'feat'}
                                    <Sparkles class="h-3 w-3" />
                                {:else if entry.type === 'fix'}
                                    <Wrench class="h-3 w-3" />
                                {:else if entry.type === 'perf'}
                                    <Zap class="h-3 w-3" />
                                {:else}
                                    <ShieldCheck class="h-3 w-3" />
                                {/if}
                                {meta.label}
                            </span>

                            <span class="text-xs font-mono text-slate-400">
                                {entry.scope}
                            </span>

                            <div class="ml-auto flex items-center gap-3 text-xs text-slate-400">
                                <span class="inline-flex items-center gap-1 font-mono">
                                    <GitCommitHorizontal class="h-3.5 w-3.5" />
                                    {entry.hash}
                                </span>
                                <span>{formatDate(entry.date)}</span>
                            </div>
                        </div>

                        <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                            {entry.title}
                        </h2>

                        <ul class="mt-3 space-y-1.5 text-sm text-slate-600 dark:text-slate-300 list-disc pl-5">
                            {#each entry.highlights as point}
                                <li class="leading-relaxed">{point}</li>
                            {/each}
                        </ul>
                    </div>
                </article>
            {/each}
        </div>
    {/if}
</AdminLayout>
