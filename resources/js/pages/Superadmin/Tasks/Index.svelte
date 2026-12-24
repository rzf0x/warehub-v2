<script lang="ts">
    import { onDestroy } from 'svelte';
    import AdminLayout from '@/layouts/AdminLayout.svelte';
    import Modal from '@/components/Modal.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import { router, Link } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import {
        ListTodo,
        Plus,
        Search,
        Flame,
        CheckCircle2,
        Circle,
        Play,
        RotateCcw,
        Pin,
        Edit2,
        Trash2,
        ExternalLink,
        Users,
        User,
        Clock,
        Sparkles,
        LayoutGrid,
        List,
        X,
        Loader2,
        AlertTriangle,
    } from '@lucide/svelte';

    interface TaskRecord {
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
        tasks = [],
        teammates = [],
        currentUserId = 0,
        metrics = {
            todo_count: 0,
            in_progress_count: 0,
            done_count: 0,
            my_open_count: 0,
            overdue_or_today_count: 0,
            urgent_open_count: 0,
        },
        filters = {
            scope: 'all',
            priority: '',
            search: '',
        },
    }: {
        tasks: TaskRecord[];
        teammates?: Teammate[];
        currentUserId?: number;
        metrics?: {
            todo_count: number;
            in_progress_count: number;
            done_count: number;
            my_open_count: number;
            overdue_or_today_count: number;
            urgent_open_count: number;
        };
        filters?: {
            scope?: string;
            priority?: string;
            search?: string;
        };
    } = $props();

    let scopeFilter = $state('all');
    let priorityFilter = $state('');
    let search = $state('');
    let viewMode = $state<'board' | 'list'>('board');
    let isFiltering = $state(false);
    let searchTimer: ReturnType<typeof setTimeout> | null = null;

    $effect(() => {
        scopeFilter = String(filters.scope ?? 'all') || 'all';
        priorityFilter = String(filters.priority ?? '');
        search = String(filters.search ?? '');
    });

    onDestroy(() => {
        if (searchTimer) clearTimeout(searchTimer);
    });

    let todoTasks = $derived(tasks.filter((t) => t.status === 'todo'));
    let inProgressTasks = $derived(tasks.filter((t) => t.status === 'in_progress'));
    let doneTasks = $derived(tasks.filter((t) => t.status === 'done'));

    // Inline Quick Add State
    let qTitle = $state('');
    let qAssignedTo = $state('');
    let qPriority = $state<'normal' | 'urgent' | 'low'>('normal');
    let qDueDate = $state(new Date().toISOString().slice(0, 10));
    let isAddingQuick = $state(false);

    // Full Edit/Create Modal State
    let isTaskModalOpen = $state(false);
    let editingTask = $state<TaskRecord | null>(null);
    let isSavingModal = $state(false);
    let mTitle = $state('');
    let mDescription = $state('');
    let mPriority = $state<'normal' | 'urgent' | 'low'>('normal');
    let mAssignedTo = $state('');
    let mDueDate = $state('');
    let mLinkedUrl = $state('');
    let mLinkedLabel = $state('');
    let mIsPinned = $state(false);

    // Template Dropdown & Clear Done Confirm
    let isTemplateMenuOpen = $state(false);
    let isClearDoneOpen = $state(false);
    let deleteTargetTask = $state<TaskRecord | null>(null);
    let isDeleteOpen = $state(false);

    function applyFilter() {
        if (searchTimer) clearTimeout(searchTimer);
        isFiltering = true;
        router.get(
            '/superadmin/tasks',
            {
                scope: scopeFilter !== 'all' ? scopeFilter : undefined,
                priority: priorityFilter || undefined,
                search: search.trim() || undefined,
            },
            {
                only: ['tasks', 'metrics', 'filters'],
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
        searchTimer = setTimeout(() => applyFilter(), 300);
    }

    function setScope(next: string) {
        scopeFilter = next;
        applyFilter();
    }

    function submitQuickAdd(e: SubmitEvent) {
        e.preventDefault();
        if (!qTitle.trim() || isAddingQuick) return;
        isAddingQuick = true;

        router.post(
            '/superadmin/tasks',
            {
                title: qTitle.trim(),
                assigned_to: qAssignedTo ? Number(qAssignedTo) : null,
                priority: qPriority,
                due_date: qDueDate || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    qTitle = '';
                    qPriority = 'normal';
                    toast.success('Tugas ditambahkan ke board tim!');
                },
                onFinish: () => {
                    isAddingQuick = false;
                },
            }
        );
    }

    function openEditModal(task?: TaskRecord) {
        if (task) {
            editingTask = task;
            mTitle = task.title;
            mDescription = task.description ?? '';
            mPriority = (task.priority as any) ?? 'normal';
            mAssignedTo = task.assigned_to ? String(task.assigned_to) : '';
            mDueDate = task.due_date ?? '';
            mLinkedUrl = task.linked_url ?? '';
            mLinkedLabel = task.linked_label ?? '';
            mIsPinned = task.is_pinned;
        } else {
            editingTask = null;
            mTitle = '';
            mDescription = '';
            mPriority = 'normal';
            mAssignedTo = '';
            mDueDate = new Date().toISOString().slice(0, 10);
            mLinkedUrl = '';
            mLinkedLabel = '';
            mIsPinned = false;
        }
        isTaskModalOpen = true;
    }

    function submitModalForm(e: SubmitEvent) {
        e.preventDefault();
        isSavingModal = true;

        const payload = {
            title: mTitle.trim(),
            description: mDescription.trim() || null,
            priority: mPriority,
            assigned_to: mAssignedTo ? Number(mAssignedTo) : null,
            due_date: mDueDate || null,
            linked_url: mLinkedUrl.trim() || null,
            linked_label: mLinkedLabel.trim() || null,
            is_pinned: mIsPinned,
        };

        if (editingTask) {
            router.put(`/superadmin/tasks/${editingTask.uuid}`, payload, {
                preserveScroll: true,
                onSuccess: () => {
                    isTaskModalOpen = false;
                    toast.success('Detail tugas berhasil diperbarui.');
                },
                onFinish: () => {
                    isSavingModal = false;
                },
            });
        } else {
            router.post('/superadmin/tasks', payload, {
                preserveScroll: true,
                onSuccess: () => {
                    isTaskModalOpen = false;
                    toast.success('Tugas baru berhasil ditambahkan.');
                },
                onFinish: () => {
                    isSavingModal = false;
                },
            });
        }
    }

    function changeStatus(task: TaskRecord, status: 'todo' | 'in_progress' | 'done') {
        router.patch(
            `/superadmin/tasks/${task.uuid}/status`,
            { status },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (status === 'done') {
                        toast.success(`Beres: "${task.title}"`);
                    }
                },
            }
        );
    }

    function togglePin(task: TaskRecord) {
        router.patch(
            `/superadmin/tasks/${task.uuid}/status`,
            { is_pinned: !task.is_pinned },
            { preserveScroll: true }
        );
    }

    function applyTemplate(templateKey: 'closing_periode' | 'kontrol_gudang') {
        isTemplateMenuOpen = false;
        router.post(
            '/superadmin/tasks/seed-template',
            { template: templateKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Checklist kerjaan rutin berhasil dibuat!');
                },
            }
        );
    }

    function confirmClearDone() {
        router.post(
            '/superadmin/tasks/clear-done',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    isClearDoneOpen = false;
                    toast.success('Daftar tugas selesai berhasil dibersihkan.');
                },
            }
        );
    }

    function confirmDeleteTask() {
        if (!deleteTargetTask) return;
        router.delete(`/superadmin/tasks/${deleteTargetTask.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                isDeleteOpen = false;
            },
        });
    }

    function formatDate(dateStr: string | null): string {
        if (!dateStr) return '';
        const parts = dateStr.split('-');
        if (parts.length === 3) {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            return `${parts[2]} ${months[parseInt(parts[1], 10) - 1] ?? parts[1]}`;
        }
        return dateStr;
    }

    function getPriorityBadge(priority: string) {
        if (priority === 'urgent') {
            return {
                label: 'Urgent',
                cls: 'bg-rose-100 text-rose-700 border-rose-200 dark:bg-rose-950/70 dark:text-rose-300 dark:border-rose-900/60',
            };
        }
        if (priority === 'low') {
            return {
                label: 'Santai',
                cls: 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700',
            };
        }
        return {
            label: 'Normal',
            cls: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-900/60',
        };
    }
</script>

<AdminLayout
    title="To-Do & Reminder Kerja Tim"
    breadcrumbs={[{ name: 'To-Do & Reminder Tim' }]}
>
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600/10 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                    <ListTodo class="h-5 w-5" />
                </span>
                <span>To-Do & Reminder Kerjaan Tim</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Tracking pembagian kerjaan harian biar nggak kelewat & nggak dikerjain dobel • Buka cepat dari halaman mana pun via tombol <strong>To-Do</strong> di atas (<kbd class="rounded bg-slate-200 dark:bg-slate-800 px-1.5 py-0.5 font-mono text-xs">Alt+T</kbd>)
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 relative">
            <!-- Routine Checklist Template Dropdown -->
            <div class="relative">
                <button
                    type="button"
                    onclick={() => (isTemplateMenuOpen = !isTemplateMenuOpen)}
                    class="inline-flex items-center gap-2 rounded-xl border border-violet-200 dark:border-violet-900/60 bg-violet-50/80 dark:bg-violet-950/40 px-3.5 py-2.5 text-xs font-semibold text-violet-700 dark:text-violet-300 hover:bg-violet-100 transition-colors shadow-xs"
                >
                    <Sparkles class="h-4 w-4 text-violet-600 dark:text-violet-400" />
                    Template Kerjaan Rutin
                </button>

                {#if isTemplateMenuOpen}
                    <div class="absolute right-0 mt-2 w-72 rounded-2xl bg-white dark:bg-slate-900 p-2 shadow-xl border border-slate-200 dark:border-slate-800 z-30 text-xs">
                        <div class="px-3 py-1.5 text-[10px] font-bold uppercase text-slate-400">
                            Generate Checklist Otomatis
                        </div>
                        <button
                            type="button"
                            onclick={() => applyTemplate('closing_periode')}
                            class="w-full text-left rounded-xl px-3 py-2.5 hover:bg-violet-50 dark:hover:bg-violet-950/40 transition-colors"
                        >
                            <div class="font-bold text-slate-800 dark:text-slate-100">Tutup Periode Marketplace (6 Tugas)</div>
                            <div class="text-[11px] text-slate-500">Cleaning Shopee/TikTok, Stock Out, Konfirmasi, Estimasi Gaji, Bukti TF</div>
                        </button>
                        <button
                            type="button"
                            onclick={() => applyTemplate('kontrol_gudang')}
                            class="w-full text-left rounded-xl px-3 py-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition-colors"
                        >
                            <div class="font-bold text-slate-800 dark:text-slate-100">Kontrol Gudang & Aset (4 Tugas)</div>
                            <div class="text-[11px] text-slate-500">Stock In, Rekonsiliasi Seller, Pinjaman Inventaris, Tagihan Konveksi</div>
                        </button>
                    </div>
                {/if}
            </div>

            {#if metrics.done_count > 0}
                <button
                    type="button"
                    onclick={() => (isClearDoneOpen = true)}
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-rose-50 hover:text-rose-600 hover:border-rose-200 transition-colors"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    Bersihkan Selesai ({metrics.done_count})
                </button>
            {/if}

            <button
                type="button"
                onclick={() => openEditModal()}
                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-600/25 hover:bg-indigo-700 transition-colors"
            >
                <Plus class="h-4 w-4" />
                Tambah Detail Tugas
            </button>
        </div>
    </div>

    <!-- Fast Inline Quick-Add Bar -->
    <form
        onsubmit={submitQuickAdd}
        class="mb-6 rounded-2xl bg-white dark:bg-slate-900 p-3.5 border border-indigo-200/80 dark:border-indigo-900/50 shadow-xs flex flex-col lg:flex-row items-stretch lg:items-center gap-2.5"
    >
        <div class="flex-1 relative">
            <Plus class="absolute left-3 top-2.5 h-4 w-4 text-indigo-500" />
            <input
                type="text"
                required
                bind:value={qTitle}
                placeholder="Ketik cepat kerjaan baru di sini lalu tekan Enter (misal: Rekap resi TikTok Mitra Alpha sore ini)..."
                class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 pl-9 pr-3 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select
                bind:value={qAssignedTo}
                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200"
            >
                <option value="">👥 Bareng / Siapa Aja</option>
                {#each teammates as tm}
                    <option value={String(tm.id)}>
                        👤 {tm.id === currentUserId ? `${tm.name} (Gue)` : tm.name}
                    </option>
                {/each}
            </select>

            <select
                bind:value={qPriority}
                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200"
            >
                <option value="normal">Prioritas Normal</option>
                <option value="urgent">🔥 Urgent / Penting</option>
                <option value="low">Santai</option>
            </select>

            <input
                type="date"
                bind:value={qDueDate}
                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-700 dark:text-slate-200"
                title="Target Tanggal Selesai"
            />

            <button
                type="submit"
                disabled={isAddingQuick || !qTitle.trim()}
                class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50 transition-colors"
            >
                <Plus class="h-3.5 w-3.5" />
                {isAddingQuick ? 'Menambah...' : 'Catat'}
            </button>
        </div>
    </form>

    <!-- Filter Scope Pills & Search Bar -->
    <div class="mb-5 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button
                type="button"
                onclick={() => setScope('all')}
                class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-all {scopeFilter === 'all'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50'}"
            >
                Semua Tim ({metrics.todo_count + metrics.in_progress_count})
            </button>
            <button
                type="button"
                onclick={() => setScope('mine')}
                class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-all {scopeFilter === 'mine'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50'}"
            >
                Tugas Gue & Bareng ({metrics.my_open_count})
            </button>
            <button
                type="button"
                onclick={() => setScope('partner')}
                class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-all {scopeFilter === 'partner'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50'}"
            >
                Tugas Partner
            </button>
            <button
                type="button"
                onclick={() => setScope('attention')}
                class="inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-xs font-semibold transition-all {scopeFilter === 'attention'
                    ? 'bg-rose-600 text-white shadow-xs'
                    : 'bg-white dark:bg-slate-900 border border-rose-200 dark:border-rose-900/60 text-rose-600 dark:text-rose-400 hover:bg-rose-50'}"
            >
                <Flame class="h-3.5 w-3.5" />
                Urgent / Hari Ini ({metrics.urgent_open_count + metrics.overdue_or_today_count})
            </button>
        </div>

        <div class="flex items-center gap-2">
            <div class="relative min-w-[200px]">
                {#if isFiltering}
                    <Loader2 class="absolute left-3 top-2.5 h-3.5 w-3.5 text-indigo-500 animate-spin" />
                {:else}
                    <Search class="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
                {/if}
                <input
                    type="text"
                    bind:value={search}
                    oninput={handleSearchInput}
                    placeholder="Cari tugas / nama PIC..."
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 pl-8 pr-7 py-1.5 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
                {#if search}
                    <button
                        type="button"
                        onclick={() => {
                            search = '';
                            applyFilter();
                        }}
                        class="absolute right-2 top-2 text-slate-400 hover:text-slate-600"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                {/if}
            </div>

            <div class="inline-flex rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-0.5">
                <button
                    type="button"
                    onclick={() => (viewMode = 'board')}
                    class="rounded-lg p-1.5 transition-colors {viewMode === 'board'
                        ? 'bg-indigo-600 text-white'
                        : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'}"
                    title="Tampilan Board 3 Kolom"
                >
                    <LayoutGrid class="h-3.5 w-3.5" />
                </button>
                <button
                    type="button"
                    onclick={() => (viewMode = 'list')}
                    class="rounded-lg p-1.5 transition-colors {viewMode === 'list'
                        ? 'bg-indigo-600 text-white'
                        : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'}"
                    title="Tampilan Daftar Checklist"
                >
                    <List class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    </div>

    {#if viewMode === 'board'}
        <!-- 3-COLUMN COLLABORATION BOARD -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-8 transition-opacity duration-150 {isFiltering ? 'opacity-70' : 'opacity-100'}">
            <!-- COLUMN 1: BELUM DIKERJAKAN (TO-DO) -->
            <div class="rounded-2xl bg-slate-100/70 dark:bg-slate-900/60 border border-slate-200/80 dark:border-slate-800 p-3.5 flex flex-col">
                <div class="mb-3 px-1 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                            Belum Dikerjakan
                        </h2>
                    </div>
                    <span class="rounded-full bg-white dark:bg-slate-800 px-2 py-0.5 text-[11px] font-extrabold text-slate-700 dark:text-slate-200 shadow-2xs">
                        {todoTasks.length}
                    </span>
                </div>

                <div class="space-y-2.5 flex-1">
                    {#each todoTasks as item (item.uuid)}
                        {@const prio = getPriorityBadge(item.priority)}
                        <div class="rounded-xl bg-white dark:bg-slate-900 p-3.5 border shadow-2xs transition-all hover:shadow-sm {item.is_overdue
                            ? 'border-rose-300 dark:border-rose-900/70'
                            : 'border-slate-200/90 dark:border-slate-800'}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-start gap-2 min-w-0">
                                    <button
                                        type="button"
                                        onclick={() => changeStatus(item, 'done')}
                                        class="mt-0.5 text-slate-400 hover:text-emerald-600 transition-colors shrink-0"
                                        title="Langsung Tandai Beres"
                                    >
                                        <Circle class="h-4 w-4" />
                                    </button>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-800 dark:text-slate-100 leading-snug break-words">
                                            {item.title}
                                        </div>
                                        {#if item.description}
                                            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2">
                                                {item.description}
                                            </p>
                                        {/if}
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    onclick={() => togglePin(item)}
                                    class="shrink-0 p-1 rounded {item.is_pinned ? 'text-amber-500' : 'text-slate-300 hover:text-slate-500'}"
                                    title={item.is_pinned ? 'Lepas Pin' : 'Pin di Atas'}
                                >
                                    <Pin class="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <!-- Badges -->
                            <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                <span class={`rounded border px-1.5 py-0.5 font-bold uppercase ${prio.cls}`}>
                                    {prio.label}
                                </span>

                                <span class="inline-flex items-center gap-1 rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 font-semibold text-slate-600 dark:text-slate-300">
                                    {#if item.is_shared}
                                        <Users class="h-2.5 w-2.5 text-indigo-500" />
                                        <span>Bareng</span>
                                    {:else}
                                        <User class="h-2.5 w-2.5 text-violet-500" />
                                        <span>{item.assigned_to === currentUserId ? `${item.assignee_name} (Gue)` : item.assignee_name}</span>
                                    {/if}
                                </span>

                                {#if item.due_date}
                                    <span class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 font-semibold {item.is_overdue
                                        ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/70 dark:text-rose-300'
                                        : item.is_due_today
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'
                                            : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'}">
                                        <Clock class="h-2.5 w-2.5" />
                                        {item.is_overdue ? `Telat (${formatDate(item.due_date)})` : item.is_due_today ? 'Hari Ini' : formatDate(item.due_date)}
                                    </span>
                                {/if}

                                {#if item.linked_url}
                                    <Link
                                        href={item.linked_url}
                                        class="inline-flex items-center gap-0.5 rounded bg-indigo-50 dark:bg-indigo-950/60 px-1.5 py-0.5 font-semibold text-indigo-600 dark:text-indigo-300 hover:underline"
                                    >
                                        <ExternalLink class="h-2.5 w-2.5" />
                                        {item.linked_label || 'Buka Halaman'}
                                    </Link>
                                {/if}
                            </div>

                            <!-- Card Footer Actions -->
                            <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                                <button
                                    type="button"
                                    onclick={() => changeStatus(item, 'in_progress')}
                                    class="inline-flex items-center gap-1 rounded-lg bg-sky-50 dark:bg-sky-950/60 px-2.5 py-1 text-[11px] font-bold text-sky-700 dark:text-sky-300 hover:bg-sky-100 transition-colors"
                                >
                                    <Play class="h-3 w-3" />
                                    Ambil & Kerjakan
                                </button>

                                <div class="inline-flex items-center gap-0.5">
                                    <button
                                        type="button"
                                        onclick={() => openEditModal(item)}
                                        class="rounded p-1 text-slate-400 hover:text-amber-600"
                                        title="Edit Tugas"
                                    >
                                        <Edit2 class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => {
                                            deleteTargetTask = item;
                                            isDeleteOpen = true;
                                        }}
                                        class="rounded p-1 text-slate-400 hover:text-rose-600"
                                        title="Hapus Tugas"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    {:else}
                        <div class="py-10 text-center text-xs text-slate-400">
                            Antrian To-Do kosong
                        </div>
                    {/each}
                </div>
            </div>

            <!-- COLUMN 2: LAGI DIKERJAIN (ON PROGRESS) -->
            <div class="rounded-2xl bg-sky-50/50 dark:bg-sky-950/15 border border-sky-200/70 dark:border-sky-900/40 p-3.5 flex flex-col">
                <div class="mb-3 px-1 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-sky-500 animate-pulse"></span>
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-sky-800 dark:text-sky-300">
                            Lagi Dikerjain
                        </h2>
                    </div>
                    <span class="rounded-full bg-white dark:bg-slate-800 px-2 py-0.5 text-[11px] font-extrabold text-sky-700 dark:text-sky-300 shadow-2xs">
                        {inProgressTasks.length}
                    </span>
                </div>

                <div class="space-y-2.5 flex-1">
                    {#each inProgressTasks as item (item.uuid)}
                        {@const prio = getPriorityBadge(item.priority)}
                        <div class="rounded-xl bg-white dark:bg-slate-900 p-3.5 border border-sky-200 dark:border-sky-900/60 shadow-2xs">
                            <div class="mb-2 inline-flex items-center gap-1.5 rounded-lg bg-sky-100/80 dark:bg-sky-950/80 px-2 py-0.5 text-[10px] font-extrabold text-sky-800 dark:text-sky-300">
                                <span class="h-1.5 w-1.5 rounded-full bg-sky-500 animate-ping"></span>
                                Sedang digarap oleh {item.starter_name ?? item.assignee_name ?? 'Tim'}
                            </div>

                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100 leading-snug break-words">
                                {item.title}
                            </div>
                            {#if item.description}
                                <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                                    {item.description}
                                </p>
                            {/if}

                            <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                <span class={`rounded border px-1.5 py-0.5 font-bold uppercase ${prio.cls}`}>
                                    {prio.label}
                                </span>
                                {#if item.linked_url}
                                    <Link
                                        href={item.linked_url}
                                        class="inline-flex items-center gap-0.5 rounded bg-indigo-50 dark:bg-indigo-950/60 px-1.5 py-0.5 font-semibold text-indigo-600 dark:text-indigo-300 hover:underline"
                                    >
                                        <ExternalLink class="h-2.5 w-2.5" />
                                        {item.linked_label || 'Buka Halaman'}
                                    </Link>
                                {/if}
                            </div>

                            <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    onclick={() => changeStatus(item, 'done')}
                                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1 text-[11px] font-bold text-white hover:bg-emerald-700 shadow-xs transition-colors"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                    Tandai Beres
                                </button>

                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        onclick={() => changeStatus(item, 'todo')}
                                        class="rounded px-2 py-1 text-[10px] font-semibold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                                    >
                                        Kembalikan
                                    </button>
                                    <button
                                        type="button"
                                        onclick={() => openEditModal(item)}
                                        class="rounded p-1 text-slate-400 hover:text-amber-600"
                                    >
                                        <Edit2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    {:else}
                        <div class="py-10 text-center text-xs text-slate-400">
                            Klik <strong>Ambil & Kerjakan</strong> saat mulai garap tugas biar partner tau
                        </div>
                    {/each}
                </div>
            </div>

            <!-- COLUMN 3: SELESAI (DONE) -->
            <div class="rounded-2xl bg-emerald-50/40 dark:bg-emerald-950/10 border border-emerald-200/60 dark:border-emerald-900/30 p-3.5 flex flex-col">
                <div class="mb-3 px-1 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">
                            Selesai / Beres
                        </h2>
                    </div>
                    <span class="rounded-full bg-white dark:bg-slate-800 px-2 py-0.5 text-[11px] font-extrabold text-emerald-700 dark:text-emerald-300 shadow-2xs">
                        {doneTasks.length}
                    </span>
                </div>

                <div class="space-y-2 flex-1">
                    {#each doneTasks as item (item.uuid)}
                        <div class="rounded-xl bg-white/80 dark:bg-slate-900/80 p-3 border border-slate-200/70 dark:border-slate-800">
                            <div class="flex items-start justify-between gap-2">
                                <button
                                    type="button"
                                    onclick={() => changeStatus(item, 'todo')}
                                    class="flex items-start gap-2 text-left group"
                                    title="Klik untuk buka kembali tugas ini"
                                >
                                    <CheckCircle2 class="h-4 w-4 text-emerald-500 shrink-0 mt-0.5" />
                                    <span class="text-xs font-medium line-through text-slate-500 dark:text-slate-400 group-hover:text-slate-800">
                                        {item.title}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onclick={() => {
                                        deleteTargetTask = item;
                                        isDeleteOpen = true;
                                    }}
                                    class="text-slate-300 hover:text-rose-500 p-0.5"
                                    title="Hapus"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                            <div class="mt-1.5 pl-6 text-[10px] text-emerald-600 dark:text-emerald-400">
                                Beres oleh <strong>{item.completer_name ?? 'Tim'}</strong>{item.completed_at_human ? ` • ${item.completed_at_human}` : ''}
                            </div>
                        </div>
                    {:else}
                        <div class="py-10 text-center text-xs text-slate-400">
                            Belum ada tugas selesai
                        </div>
                    {/each}
                </div>
            </div>
        </div>
    {:else}
        <!-- COMPACT CHECKLIST TABLE VIEW -->
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden mb-8">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 uppercase text-[11px] font-semibold text-slate-500 border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="px-4 py-3">Tugas & Catatan</th>
                            <th class="px-4 py-3">PIC</th>
                            <th class="px-4 py-3">Prioritas</th>
                            <th class="px-4 py-3">Tenggat</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        {#each tasks as item (item.uuid)}
                            {@const prio = getPriorityBadge(item.priority)}
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                <td class="px-4 py-3">
                                    <div class="flex items-start gap-2.5">
                                        <button
                                            type="button"
                                            onclick={() => changeStatus(item, item.status === 'done' ? 'todo' : 'done')}
                                            class="mt-0.5 shrink-0"
                                        >
                                            {#if item.status === 'done'}
                                                <CheckCircle2 class="h-4 w-4 text-emerald-500" />
                                            {:else}
                                                <Circle class="h-4 w-4 text-slate-400 hover:text-emerald-500" />
                                            {/if}
                                        </button>
                                        <div>
                                            <div class="font-bold {item.status === 'done' ? 'line-through text-slate-400' : 'text-slate-800 dark:text-slate-100'}">
                                                {item.title}
                                            </div>
                                            {#if item.linked_url}
                                                <Link href={item.linked_url} class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline">
                                                    <ExternalLink class="h-3 w-3" />
                                                    {item.linked_label || item.linked_url}
                                                </Link>
                                            {/if}
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap font-semibold">
                                    {item.is_shared ? '👥 Bareng' : `👤 ${item.assignee_name}`}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class={`rounded border px-2 py-0.5 text-[10px] font-bold uppercase ${prio.cls}`}>{prio.label}</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {item.due_date ? formatDate(item.due_date) : '-'}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {#if item.status === 'in_progress'}
                                        <span class="font-bold text-sky-600">Digarap {item.starter_name ?? ''}</span>
                                    {:else if item.status === 'done'}
                                        <span class="font-bold text-emerald-600">Beres ({item.completer_name ?? ''})</span>
                                    {:else}
                                        <span class="text-slate-500">Belum</span>
                                    {/if}
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        {#if item.status === 'todo'}
                                            <button
                                                type="button"
                                                onclick={() => changeStatus(item, 'in_progress')}
                                                class="rounded bg-sky-50 px-2 py-1 text-[11px] font-bold text-sky-700"
                                            >
                                                Garap
                                            </button>
                                        {/if}
                                        <button type="button" onclick={() => openEditModal(item)} class="p-1 text-amber-600">
                                            <Edit2 class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            onclick={() => {
                                                deleteTargetTask = item;
                                                isDeleteOpen = true;
                                            }}
                                            class="p-1 text-rose-600"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        {:else}
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-400">Belum ada daftar kerjaan.</td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </div>
    {/if}

    <!-- Modal Create / Edit Task Detail -->
    <Modal
        show={isTaskModalOpen}
        title={editingTask ? 'Edit Detail Tugas & Reminder' : 'Tambah Tugas & Reminder Tim'}
        maxWidth="xl"
        onclose={() => (isTaskModalOpen = false)}
    >
        <form onsubmit={submitModalForm} class="space-y-4 text-xs">
            <div>
                <label for="mt-title" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Judul Tugas / Reminder *</label>
                <input
                    id="mt-title"
                    type="text"
                    required
                    bind:value={mTitle}
                    placeholder="Contoh: Tagih konfirmasi size balik dari Mitra B"
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                />
            </div>

            <div>
                <label for="mt-desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan / Detail (Opsional)</label>
                <textarea
                    id="mt-desc"
                    rows="3"
                    bind:value={mDescription}
                    placeholder="Rincian langkah atau catatan tambahan untuk partner..."
                    class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                ></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="mt-pic" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PIC / Siapa yang Garap</label>
                    <select
                        id="mt-pic"
                        bind:value={mAssignedTo}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    >
                        <option value="">👥 Bareng / Siapa Aja</option>
                        {#each teammates as tm}
                            <option value={String(tm.id)}>
                                {tm.id === currentUserId ? `${tm.name} (Gue)` : tm.name}
                            </option>
                        {/each}
                    </select>
                </div>

                <div>
                    <label for="mt-prio" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Prioritas</label>
                    <select
                        id="mt-prio"
                        bind:value={mPriority}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    >
                        <option value="normal">Normal</option>
                        <option value="urgent">🔥 Urgent</option>
                        <option value="low">Santai</option>
                    </select>
                </div>

                <div>
                    <label for="mt-due" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Target Tanggal</label>
                    <input
                        id="mt-due"
                        type="date"
                        bind:value={mDueDate}
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="mt-url" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Link Halaman Terkait (Opsional)</label>
                    <input
                        id="mt-url"
                        type="text"
                        bind:value={mLinkedUrl}
                        placeholder="/superadmin/warehouse/stock-out"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-mono text-slate-800 dark:text-slate-100"
                    />
                </div>
                <div>
                    <label for="mt-label" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Tombol Link</label>
                    <input
                        id="mt-label"
                        type="text"
                        bind:value={mLinkedLabel}
                        placeholder="Contoh: Buka Stock Out"
                        class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-800 dark:text-slate-100"
                    />
                </div>
            </div>

            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" bind:checked={mIsPinned} class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                <span class="font-semibold text-slate-700 dark:text-slate-300">Pin tugas ini agar selalu muncul paling atas</span>
            </label>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                <button
                    type="button"
                    onclick={() => (isTaskModalOpen = false)}
                    class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2 font-semibold text-slate-600 dark:text-slate-300"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    disabled={isSavingModal || !mTitle.trim()}
                    class="rounded-xl bg-indigo-600 px-5 py-2 font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
                >
                    {isSavingModal ? 'Menyimpan...' : 'Simpan Tugas'}
                </button>
            </div>
        </form>
    </Modal>

    <ConfirmDialog
        show={isClearDoneOpen}
        title="Bersihkan Tugas yang Sudah Beres"
        message={`Hapus seluruh (${metrics.done_count}) riwayat tugas yang sudah berstatus selesai?`}
        confirmText="Bersihkan Semua"
        onconfirm={confirmClearDone}
        oncancel={() => (isClearDoneOpen = false)}
    />

    <ConfirmDialog
        show={isDeleteOpen}
        title="Hapus Tugas"
        message={`Hapus tugas "${deleteTargetTask?.title ?? ''}" dari board tim?`}
        confirmText="Hapus"
        onconfirm={confirmDeleteTask}
        oncancel={() => (isDeleteOpen = false)}
    />
</AdminLayout>
