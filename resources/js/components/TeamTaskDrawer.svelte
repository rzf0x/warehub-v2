<script lang="ts">
    import { usePage, Link } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import { setTaskBadge, type TaskBadgeSummary } from '@/lib/taskBadge.svelte';
    import { taskRequest } from '@/lib/taskApi';
    import {
        X,
        Plus,
        CheckCircle2,
        Circle,
        Flame,
        Link2,
        Pin,
        Trash2,
        ExternalLink,
        Users,
        User,
        Clock,
        Loader2,
        ListTodo,
        ArrowRight,
    } from '@lucide/svelte';

    export interface QuickTaskItem {
        id: number;
        uuid: string;
        title: string;
        description: string | null;
        status: 'todo' | 'in_progress' | 'done' | string;
        priority: 'urgent' | 'normal' | 'low' | string;
        due_date: string | null;
        is_overdue: boolean;
        is_due_today: boolean;
        linked_url: string | null;
        linked_label: string | null;
        is_pinned: boolean;
        created_by: number | null;
        creator_name: string | null;
        assigned_to: number | null;
        assignee_name: string | null;
        is_for_me: boolean;
        is_shared: boolean;
        started_by: number | null;
        starter_name: string | null;
        completed_by: number | null;
        completer_name: string | null;
        completed_at_human: string | null;
        created_at_human: string | null;
    }

    interface Teammate {
        id: number;
        name: string;
    }

    let {
        open = false,
        currentPageTitle = 'Halaman Ini',
        onclose,
    }: {
        open?: boolean;
        currentPageTitle?: string;
        onclose?: () => void;
    } = $props();

    const pageState = usePage();
    let currentUrl = $derived(pageState.url);
    let authUser = $derived(pageState.props.auth?.user as { id?: number; name?: string } | undefined);

    let isLoading = $state(false);
    let isSubmitting = $state(false);

    let openTasks = $state<QuickTaskItem[]>([]);
    let recentDone = $state<QuickTaskItem[]>([]);
    let teammates = $state<Teammate[]>([]);
    let teammatesLoaded = $state(false);
    let currentUserId = $state<number>(0);

    let drawerFilter = $state<'mine' | 'all' | 'done'>('mine');
    let quickInputEl = $state<HTMLInputElement | null>(null);

    // Quick Add Form State
    let qTitle = $state('');
    let qPriority = $state<'normal' | 'urgent'>('normal');
    let qAssignedTo = $state<string>('');
    let qDuePreset = $state<'none' | 'today' | 'tomorrow' | 'custom'>('today');
    let qCustomDue = $state('');
    let qAttachCurrentPage = $state(false);

    $effect(() => {
        if (open) {
            fetchQuickTasks();
            setTimeout(() => quickInputEl?.focus(), 60);
        }
    });

    function applyDrawerPayload(data: any) {
        if (Array.isArray(data?.openTasks)) openTasks = data.openTasks;
        if (Array.isArray(data?.recentDone)) recentDone = data.recentDone;
        if (Array.isArray(data?.teammates)) {
            teammates = data.teammates;
            teammatesLoaded = true;
        }
        if (data?.currentUserId) currentUserId = Number(data.currentUserId);
        if (data?.badge) {
            setTaskBadge(data.badge as TaskBadgeSummary);
        }
    }

    async function fetchQuickTasks() {
        isLoading = true;
        try {
            const url = teammatesLoaded
                ? '/superadmin/tasks/quick?with_teammates=0'
                : '/superadmin/tasks/quick?with_teammates=1';
            const data = await taskRequest(url, 'GET');
            applyDrawerPayload(data);
        } catch {
            // Silent ignore on transient error
        } finally {
            isLoading = false;
        }
    }

    function resolveDueDate(): string | null {
        const now = new Date();
        if (qDuePreset === 'today') return now.toISOString().slice(0, 10);
        if (qDuePreset === 'tomorrow') return new Date(now.getTime() + 86400000).toISOString().slice(0, 10);
        if (qDuePreset === 'custom' && qCustomDue) return qCustomDue;
        return null;
    }

    async function handleQuickAdd(e: SubmitEvent) {
        e.preventDefault();
        const trimmed = qTitle.trim();
        if (!trimmed || isSubmitting) return;

        isSubmitting = true;
        try {
            const payload = {
                title: trimmed,
                priority: qPriority,
                assigned_to: qAssignedTo ? Number(qAssignedTo) : null,
                due_date: resolveDueDate(),
                linked_url: qAttachCurrentPage ? currentUrl : null,
                linked_label: qAttachCurrentPage ? currentPageTitle : null,
            };

            const data = await taskRequest('/superadmin/tasks/quick', 'POST', payload);
            applyDrawerPayload(data);
            qTitle = '';
            qPriority = 'normal';
            qAttachCurrentPage = false;
            if (drawerFilter === 'done') drawerFilter = 'mine';
            toast.success('Reminder kerjaan dicatat!');
        } catch {
            toast.error('Gagal menyimpan tugas.');
        } finally {
            isSubmitting = false;
            quickInputEl?.focus();
        }
    }

    /**
     * Optimistic 0ms status / pin update with lite server payload & clean rollback on error.
     */
    async function mutateTaskOptimistic(item: QuickTaskItem, body: { status?: string; is_pinned?: boolean }) {
        const prevOpen = [...openTasks];
        const prevDone = [...recentDone];
        const myName = authUser?.name ?? 'Tim';

        // 1. Apply instant optimistic UI update
        if (body.is_pinned !== undefined) {
            openTasks = openTasks
                .map((t) => (t.uuid === item.uuid ? { ...t, is_pinned: Boolean(body.is_pinned) } : t))
                .sort((a, b) => Number(b.is_pinned) - Number(a.is_pinned));
        }

        if (body.status === 'done') {
            openTasks = openTasks.filter((t) => t.uuid !== item.uuid);
            const doneCopy: QuickTaskItem = {
                ...item,
                status: 'done',
                completer_name: myName,
                completed_at_human: 'Baru saja',
            };
            recentDone = [doneCopy, ...recentDone.filter((t) => t.uuid !== item.uuid)].slice(0, 6);
            toast.success('Mantap, 1 kerjaan beres!');
        } else if (body.status === 'in_progress') {
            openTasks = openTasks.map((t) =>
                t.uuid === item.uuid ? { ...t, status: 'in_progress', starter_name: myName } : t
            );
        } else if (body.status === 'todo') {
            if (item.status === 'done') {
                recentDone = recentDone.filter((t) => t.uuid !== item.uuid);
                openTasks = [{ ...item, status: 'todo', starter_name: null, completer_name: null }, ...openTasks];
            } else {
                openTasks = openTasks.map((t) =>
                    t.uuid === item.uuid ? { ...t, status: 'todo', starter_name: null } : t
                );
            }
        }

        // 2. Sync to server in lite mode (returns only fresh badge summary)
        try {
            const res = await taskRequest<{ badge?: TaskBadgeSummary }>(
                `/superadmin/tasks/${item.uuid}/quick-status`,
                'PATCH',
                { ...body, lite: true }
            );
            if (res?.badge) {
                setTaskBadge(res.badge);
            }
        } catch {
            openTasks = prevOpen;
            recentDone = prevDone;
            toast.error('Gagal menyinkronkan perubahan ke server.');
        }
    }

    async function deleteTaskOptimistic(item: QuickTaskItem) {
        const prevOpen = [...openTasks];
        const prevDone = [...recentDone];

        openTasks = openTasks.filter((t) => t.uuid !== item.uuid);
        recentDone = recentDone.filter((t) => t.uuid !== item.uuid);

        try {
            const res = await taskRequest<{ badge?: TaskBadgeSummary }>(
                `/superadmin/tasks/${item.uuid}/quick?lite=1`,
                'DELETE'
            );
            if (res?.badge) {
                setTaskBadge(res.badge);
            }
        } catch {
            openTasks = prevOpen;
            recentDone = prevDone;
            toast.error('Gagal menghapus tugas.');
        }
    }

    let visibleOpenTasks = $derived.by(() => {
        if (drawerFilter === 'mine') {
            return openTasks.filter((t) => t.is_for_me);
        }
        return openTasks;
    });

    function formatShortDate(dateStr: string | null): string {
        if (!dateStr) return '';
        const parts = dateStr.split('-');
        if (parts.length === 3) {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            return `${parts[2]} ${months[parseInt(parts[1], 10) - 1] ?? parts[1]}`;
        }
        return dateStr;
    }

    function handleWindowKeydown(e: KeyboardEvent) {
        if (e.key === 'Escape' && open) {
            onclose?.();
        }
    }
</script>

<svelte:window onkeydown={handleWindowKeydown} />

{#if open}
    <div class="fixed inset-0 z-50 overflow-hidden" role="dialog" aria-modal="true">
        <!-- Backdrop -->
        <button
            type="button"
            aria-label="Tutup panel To-Do"
            onclick={() => onclose?.()}
            class="fixed inset-0 bg-slate-900/50 backdrop-blur-[2px] animate-in fade-in duration-150 cursor-default"
        ></button>

        <!-- Slide-Over Panel -->
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-10">
            <div class="w-screen max-w-md bg-white dark:bg-slate-900 shadow-2xl border-l border-slate-200 dark:border-slate-800 flex flex-col animate-in slide-in-from-right duration-200">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-800/40">
                    <div class="flex items-center gap-2.5">
                        <div class="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                            <ListTodo class="h-4 w-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 leading-tight flex items-center gap-1.5">
                                <span>To-Do & Reminder Tim</span>
                                {#if isLoading && openTasks.length > 0}
                                    <Loader2 class="h-3 w-3 animate-spin text-indigo-500" />
                                {/if}
                            </h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                Catat cepat biar nggak kelewat • Pintasan <kbd class="rounded bg-slate-200 dark:bg-slate-700 px-1 py-0.2 text-[10px] font-mono">Alt+T</kbd>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <Link
                            href="/superadmin/tasks"
                            onclick={() => onclose?.()}
                            class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 dark:border-indigo-900/60 bg-indigo-50 dark:bg-indigo-950/50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 transition-colors"
                        >
                            <span>Board Penuh</span>
                            <ArrowRight class="h-3 w-3" />
                        </Link>
                        <button
                            type="button"
                            onclick={() => onclose?.()}
                            class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-800 hover:text-slate-600 transition-colors"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- Quick Add Form -->
                <form onsubmit={handleQuickAdd} class="p-4 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 space-y-2.5">
                    <div class="flex items-center gap-2">
                        <input
                            bind:this={quickInputEl}
                            type="text"
                            required
                            bind:value={qTitle}
                            placeholder="Tulis kerjaan / reminder lalu Enter..."
                            class="flex-1 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <button
                            type="submit"
                            disabled={isSubmitting || !qTitle.trim()}
                            class="inline-flex h-8.5 w-8.5 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 shadow-sm transition-colors"
                            title="Tambah Tugas"
                        >
                            {#if isSubmitting}
                                <Loader2 class="h-4 w-4 animate-spin" />
                            {:else}
                                <Plus class="h-4 w-4" />
                            {/if}
                        </button>
                    </div>

                    <!-- Quick Chips -->
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <select
                            bind:value={qAssignedTo}
                            class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2 py-1 text-[11px] font-semibold text-slate-700 dark:text-slate-300"
                            title="Siapa yang mengerjakan?"
                        >
                            <option value="">👥 Bareng / Siapa Aja</option>
                            {#each teammates as tm}
                                <option value={String(tm.id)}>
                                    👤 {tm.id === currentUserId ? `${tm.name} (Gue)` : tm.name}
                                </option>
                            {/each}
                        </select>

                        <select
                            bind:value={qDuePreset}
                            class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2 py-1 text-[11px] font-medium text-slate-700 dark:text-slate-300"
                        >
                            <option value="today">📅 Hari Ini</option>
                            <option value="tomorrow">📅 Besok</option>
                            <option value="none">Tanpa Tenggat</option>
                            <option value="custom">Pilih Tanggal...</option>
                        </select>

                        <button
                            type="button"
                            onclick={() => (qPriority = qPriority === 'urgent' ? 'normal' : 'urgent')}
                            class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 font-semibold transition-colors {qPriority === 'urgent'
                                ? 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300'
                                : 'border-slate-200 dark:border-slate-700 text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800'}"
                        >
                            <Flame class="h-3 w-3" />
                            Urgent
                        </button>

                        {#if !currentUrl.startsWith('/superadmin/tasks')}
                            <button
                                type="button"
                                onclick={() => (qAttachCurrentPage = !qAttachCurrentPage)}
                                class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 font-semibold transition-colors {qAttachCurrentPage
                                    ? 'border-indigo-300 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'
                                    : 'border-slate-200 dark:border-slate-700 text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800'}"
                                title={`Simpan link ke halaman ${currentPageTitle}`}
                            >
                                <Link2 class="h-3 w-3" />
                                Kaitkan Halaman
                            </button>
                        {/if}
                    </div>

                    {#if qDuePreset === 'custom'}
                        <input
                            type="date"
                            bind:value={qCustomDue}
                            class="w-full rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-2.5 py-1 text-xs text-slate-700 dark:text-slate-200"
                        />
                    {/if}
                </form>

                <!-- Filter Tabs -->
                <div class="px-4 py-2 bg-slate-50/80 dark:bg-slate-950/40 border-b border-slate-200 dark:border-slate-800 flex items-center gap-1 text-xs">
                    <button
                        type="button"
                        onclick={() => (drawerFilter = 'mine')}
                        class="rounded-lg px-2.5 py-1 font-semibold transition-colors {drawerFilter === 'mine'
                            ? 'bg-indigo-600 text-white'
                            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800'}"
                    >
                        Tugas Gue & Bareng ({openTasks.filter((t) => t.is_for_me).length})
                    </button>
                    <button
                        type="button"
                        onclick={() => (drawerFilter = 'all')}
                        class="rounded-lg px-2.5 py-1 font-semibold transition-colors {drawerFilter === 'all'
                            ? 'bg-indigo-600 text-white'
                            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800'}"
                    >
                        Semua Tim ({openTasks.length})
                    </button>
                    <button
                        type="button"
                        onclick={() => (drawerFilter = 'done')}
                        class="rounded-lg px-2.5 py-1 font-semibold transition-colors {drawerFilter === 'done'
                            ? 'bg-emerald-600 text-white'
                            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800'}"
                    >
                        Beres ({recentDone.length})
                    </button>
                </div>

                <!-- Task List Body -->
                <div class="flex-1 overflow-y-auto p-4 space-y-2.5">
                    {#if isLoading && openTasks.length === 0 && recentDone.length === 0}
                        <div class="py-12 flex flex-col items-center justify-center text-slate-400 gap-2 text-xs">
                            <Loader2 class="h-5 w-5 animate-spin text-indigo-500" />
                            <span>Memuat daftar kerjaan...</span>
                        </div>
                    {:else if drawerFilter === 'done'}
                        {#each recentDone as item (item.uuid)}
                            <div class="rounded-xl border border-slate-200/70 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/20 p-3 text-xs">
                                <div class="flex items-start justify-between gap-2">
                                    <button
                                        type="button"
                                        onclick={() => mutateTaskOptimistic(item, { status: 'todo' })}
                                        class="flex items-start gap-2 text-left group"
                                        title="Klik untuk buka kembali tugas ini"
                                    >
                                        <CheckCircle2 class="h-4 w-4 text-emerald-500 shrink-0 mt-0.5" />
                                        <span class="line-through text-slate-500 dark:text-slate-400 group-hover:text-slate-700">{item.title}</span>
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => deleteTaskOptimistic(item)}
                                        class="text-slate-400 hover:text-rose-500 p-0.5"
                                        title="Hapus"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                                <div class="mt-1.5 pl-6 text-[10px] text-emerald-600 dark:text-emerald-400">
                                    Diselesaikan oleh <strong>{item.completer_name ?? 'Admin'}</strong>{item.completed_at_human ? ` • ${item.completed_at_human}` : ''}
                                </div>
                            </div>
                        {:else}
                            <div class="py-12 text-center text-xs text-slate-400">
                                Belum ada kerjaan yang ditandai selesai.
                            </div>
                        {/each}
                    {:else}
                        {#each visibleOpenTasks as item (item.uuid)}
                            <div class="rounded-xl border p-3 text-xs transition-all {item.is_overdue
                                ? 'border-rose-200 bg-rose-50/40 dark:border-rose-900/60 dark:bg-rose-950/20'
                                : item.status === 'in_progress'
                                    ? 'border-sky-200 bg-sky-50/40 dark:border-sky-900/60 dark:bg-sky-950/20'
                                    : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-indigo-200'}">
                                <div class="flex items-start gap-2.5">
                                    <button
                                        type="button"
                                        onclick={() => mutateTaskOptimistic(item, { status: 'done' })}
                                        class="mt-0.5 text-slate-400 hover:text-emerald-600 transition-colors shrink-0"
                                        title="Tandai Beres!"
                                    >
                                        <Circle class="h-4 w-4" />
                                    </button>

                                    <div class="flex-1 min-w-0">
                                        <div class="font-semibold text-slate-800 dark:text-slate-100 leading-snug break-words">
                                            {item.title}
                                        </div>

                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                            {#if item.priority === 'urgent'}
                                                <span class="inline-flex items-center gap-0.5 rounded bg-rose-100 dark:bg-rose-950/70 px-1.5 py-0.5 font-extrabold text-rose-700 dark:text-rose-300">
                                                    <Flame class="h-2.5 w-2.5" />
                                                    URGENT
                                                </span>
                                            {/if}

                                            {#if item.status === 'in_progress'}
                                                <span class="inline-flex items-center gap-1 rounded bg-sky-100 dark:bg-sky-950/70 px-1.5 py-0.5 font-bold text-sky-700 dark:text-sky-300">
                                                    ● Lagi digarap {item.starter_name ?? 'Tim'}
                                                </span>
                                            {/if}

                                            <span class="inline-flex items-center gap-0.5 rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 font-semibold text-slate-600 dark:text-slate-300">
                                                {#if item.is_shared}
                                                    <Users class="h-2.5 w-2.5 text-indigo-500" />
                                                    <span>Bareng</span>
                                                {:else}
                                                    <User class="h-2.5 w-2.5 text-violet-500" />
                                                    <span>{item.assigned_to === currentUserId ? 'Gue' : item.assignee_name}</span>
                                                {/if}
                                            </span>

                                            {#if item.due_date}
                                                <span class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 font-semibold {item.is_overdue
                                                    ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/70 dark:text-rose-300'
                                                    : item.is_due_today
                                                        ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'
                                                        : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'}">
                                                    <Clock class="h-2.5 w-2.5" />
                                                    {item.is_overdue
                                                        ? `Telat (${formatShortDate(item.due_date)})`
                                                        : item.is_due_today
                                                            ? 'Hari Ini'
                                                            : formatShortDate(item.due_date)}
                                                </span>
                                            {/if}

                                            {#if item.linked_url}
                                                <Link
                                                    href={item.linked_url}
                                                    onclick={() => onclose?.()}
                                                    class="inline-flex items-center gap-0.5 rounded bg-indigo-50 dark:bg-indigo-950/60 px-1.5 py-0.5 font-semibold text-indigo-600 dark:text-indigo-300 hover:underline"
                                                >
                                                    <ExternalLink class="h-2.5 w-2.5" />
                                                    {item.linked_label || 'Buka Halaman'}
                                                </Link>
                                            {/if}
                                        </div>
                                    </div>

                                    <div class="flex flex-col items-end gap-1 shrink-0">
                                        <div class="flex items-center gap-0.5">
                                            {#if item.status === 'todo'}
                                                <button
                                                    type="button"
                                                    onclick={() => mutateTaskOptimistic(item, { status: 'in_progress' })}
                                                    class="rounded-md bg-sky-50 dark:bg-sky-950/60 px-1.5 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300 hover:bg-sky-100 transition-colors"
                                                    title="Tandai sedang gue kerjakan biar partner tau"
                                                >
                                                    Garap
                                                </button>
                                            {:else}
                                                <button
                                                    type="button"
                                                    onclick={() => mutateTaskOptimistic(item, { status: 'todo' })}
                                                    class="rounded-md bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200"
                                                    title="Kembalikan ke antrian To-Do"
                                                >
                                                    Tunda
                                                </button>
                                            {/if}
                                            <button
                                                type="button"
                                                onclick={() => mutateTaskOptimistic(item, { is_pinned: !item.is_pinned })}
                                                class="rounded p-1 transition-colors {item.is_pinned
                                                    ? 'text-amber-500'
                                                    : 'text-slate-300 hover:text-slate-500'}"
                                                title={item.is_pinned ? 'Lepas Pin' : 'Pin di Paling Atas'}
                                            >
                                                <Pin class="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        {:else}
                            <div class="py-12 text-center space-y-2">
                                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-500">
                                    <CheckCircle2 class="h-6 w-6" />
                                </div>
                                <div class="text-xs font-bold text-slate-700 dark:text-slate-200">
                                    Semua kerjaan aman terkendali!
                                </div>
                                <p class="text-[11px] text-slate-400 max-w-xs mx-auto">
                                    Ketik di kotak atas kapan aja kepikiran kerjaan biar kamu & partner nggak kelupaan.
                                </p>
                            </div>
                        {/each}
                    {/if}
                </div>
            </div>
        </div>
    </div>
{/if}
