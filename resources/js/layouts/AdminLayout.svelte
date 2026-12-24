<script lang="ts">
    import { onMount, type Snippet } from 'svelte';
    import { usePage, router, Link } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import AdminSidebar from '@/components/AdminSidebar.svelte';
    import Toast from '@/components/Toast.svelte';
    import TeamTaskDrawer from '@/components/TeamTaskDrawer.svelte';
    import {
        taskBadgeState,
        taskSyncMeta,
        setTaskBadge,
        clearTaskBadgeOverride,
        type TaskBadgeSummary,
    } from '@/lib/taskBadge.svelte';
    import { taskRequest } from '@/lib/taskApi';
    import { updateAppearance, initializeTheme } from '@/lib/theme.svelte';
    import {
        Menu,
        User as UserIcon,
        LogOut,
        ChevronRight,
        Home,
        Bell,
        Sun,
        Moon
    } from '@lucide/svelte';

    let {
        title = 'Warehub v2',
        breadcrumbs = [],
        children,
    }: {
        title?: string;
        breadcrumbs?: Array<{ name: string; url?: string }>;
        children?: Snippet;
    } = $props();

    const SIDEBAR_COLLAPSED_KEY = 'warehub:sidebar-collapsed';

    function readSidebarCollapsed(): boolean {
        if (typeof window === 'undefined') return false;
        try {
            return window.localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true';
        } catch {
            return false;
        }
    }

    let isSidebarCollapsed = $state(readSidebarCollapsed());
    let userDropdownOpen = $state(false);
    let isTaskDrawerOpen = $state(false);
    let isDark = $state(false);

    function toggleSidebarCollapsed() {
        isSidebarCollapsed = !isSidebarCollapsed;
        try {
            window.localStorage.setItem(SIDEBAR_COLLAPSED_KEY, String(isSidebarCollapsed));
        } catch {
            // Ignore storage errors
        }
    }

    function checkTheme() {
        if (typeof document !== 'undefined') {
            isDark = document.documentElement.classList.contains('dark');
        }
    }

    function toggleTheme() {
        const nextMode = isDark ? 'light' : 'dark';
        updateAppearance(nextMode);
        checkTheme();
    }

    const pageState = usePage();
    let authUser = $derived(pageState.props.auth?.user as { id?: number; name: string; email: string; avatar_url?: string | null } | undefined);
    let serverTaskBadge = $derived(
        (pageState.props.taskReminder as TaskBadgeSummary | undefined) ?? {
            actionable_count: 0,
            total_open_count: 0,
            in_progress_count: 0,
            overdue_or_today_count: 0,
            urgent_open_count: 0,
            latest_open_id: 0,
        }
    );
    let activeTaskBadge = $derived(taskBadgeState.override ?? serverTaskBadge);

    $effect(() => {
        const serialized = JSON.stringify(serverTaskBadge);
        if (serialized !== taskSyncMeta.lastServerJson) {
            taskSyncMeta.lastServerJson = serialized;
            clearTaskBadgeOverride();
            const latestId = Number(serverTaskBadge.latest_open_id ?? 0);
            if (latestId > taskSyncMeta.lastSeenTaskId) {
                taskSyncMeta.lastSeenTaskId = latestId;
            }
        }
    });

    async function syncBadgeFromPartner(force = false) {
        if (typeof document === 'undefined' || document.visibilityState !== 'visible') return;
        const now = Date.now();
        if (!force && now - taskSyncMeta.lastSyncAt < 15000) return;
        taskSyncMeta.lastSyncAt = now;

        try {
            const res = await taskRequest<{
                badge?: TaskBadgeSummary;
                latest?: { id: number; title: string; created_by: number | null; creator_name: string | null } | null;
            }>('/superadmin/tasks/badge', 'GET');

            if (res?.badge) {
                const prevSeen = taskSyncMeta.lastSeenTaskId;
                setTaskBadge(res.badge);

                if (
                    prevSeen > 0 &&
                    res.latest &&
                    res.latest.id > prevSeen &&
                    res.latest.created_by !== Number(authUser?.id ?? 0)
                ) {
                    toast.info(
                        `Tugas baru dari ${res.latest.creator_name ?? 'Partner'}: ${res.latest.title}`
                    );
                }
            }
        } catch {
            // Silent ignore on transient network hiccup
        }
    }

    onMount(() => {
        initializeTheme();
        checkTheme();

        const intervalId = setInterval(() => {
            syncBadgeFromPartner(false);
        }, 45000);

        const onVisChange = () => {
            if (document.visibilityState === 'visible') {
                syncBadgeFromPartner(false);
            }
        };

        document.addEventListener('visibilitychange', onVisChange);
        return () => {
            clearInterval(intervalId);
            document.removeEventListener('visibilitychange', onVisChange);
        };
    });

    function handleGlobalShortcut(e: KeyboardEvent) {
        if (e.altKey && (e.key === 't' || e.key === 'T')) {
            e.preventDefault();
            isTaskDrawerOpen = !isTaskDrawerOpen;
        }
    }

    function logout() {
        router.post('/logout');
    }
</script>

<svelte:window onkeydown={handleGlobalShortcut} />

<svelte:head>
    <title>{title} - Warehub v2</title>
</svelte:head>

<div class="min-h-screen bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 font-sans">
    <!-- Sidebar -->
    <AdminSidebar isCollapsed={isSidebarCollapsed} />

    <!-- Main Wrapper -->
    <div class="flex flex-col transition-all duration-300 {isSidebarCollapsed ? 'pl-20' : 'pl-64'} min-h-screen">
        <!-- Topbar Navbar -->
        <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/80 px-6 backdrop-blur-md">
            <div class="flex items-center gap-4">
                <!-- Sidebar Toggle -->
                <button
                    onclick={toggleSidebarCollapsed}
                    class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 dark:text-slate-400 transition-colors"
                >
                    <Menu class="h-5 w-5" />
                </button>

                <!-- Breadcrumbs -->
                <nav class="hidden md:flex items-center gap-2 text-sm font-medium text-slate-500 dark:text-slate-400">
                    <a href="/superadmin/dashboard" class="flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                        <Home class="h-4 w-4" />
                        <span>Home</span>
                    </a>
                    {#each breadcrumbs as item}
                        <ChevronRight class="h-4 w-4 text-slate-300 dark:text-slate-600 shrink-0" />
                        {#if item.url}
                            <a href={item.url} class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">{item.name}</a>
                        {:else}
                            <span class="text-slate-800 dark:text-slate-100 font-semibold">{item.name}</span>
                        {/if}
                    {/each}
                </nav>
            </div>

            <!-- Right Header Actions -->
            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Theme Mode Toggle Button -->
                <button
                    onclick={toggleTheme}
                    type="button"
                    title={isDark ? "Beralih ke Mode Terang" : "Beralih ke Mode Gelap"}
                    aria-label="Toggle theme mode"
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors border border-slate-200/60 dark:border-slate-700/60 shadow-xs cursor-pointer"
                >
                    {#if isDark}
                        <Sun class="h-4 w-4 text-amber-400 fill-amber-400/20" />
                    {:else}
                        <Moon class="h-4 w-4 text-slate-700 dark:text-slate-200 fill-slate-700/20" />
                    {/if}
                </button>

                <button
                    type="button"
                    onclick={() => (isTaskDrawerOpen = true)}
                    title="To-Do & Reminder Tim (Alt+T)"
                    aria-label="Buka To-Do & Reminder Tim"
                    class="relative flex h-9 items-center gap-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 px-2.5 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-slate-700 dark:hover:text-indigo-400 transition-colors border border-slate-200/60 dark:border-slate-700/60 shadow-xs cursor-pointer"
                >
                    <Bell class="h-4 w-4" />
                    <span class="hidden sm:inline text-xs font-semibold">To-Do</span>
                    {#if activeTaskBadge.actionable_count > 0}
                        <span class="inline-flex h-4.5 min-w-[18px] items-center justify-center rounded-full px-1 text-[10px] font-extrabold text-white {activeTaskBadge.urgent_open_count > 0 || activeTaskBadge.overdue_or_today_count > 0
                            ? 'bg-rose-600 animate-pulse'
                            : 'bg-indigo-600'}">
                            {activeTaskBadge.actionable_count}
                        </span>
                    {/if}
                </button>

                <!-- User Dropdown -->
                <div class="relative">
                    <button
                        onclick={() => userDropdownOpen = !userDropdownOpen}
                        class="flex items-center gap-3 rounded-xl p-1.5 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                    >
                        {#if authUser?.avatar_url}
                            <img
                                src={authUser.avatar_url}
                                alt={authUser.name}
                                class="h-9 w-9 rounded-xl object-cover ring-1 ring-slate-200 dark:ring-slate-700"
                            />
                        {:else}
                            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700 font-bold dark:bg-indigo-950 dark:text-indigo-300">
                                {authUser?.name?.charAt(0).toUpperCase() ?? 'A'}
                            </div>
                        {/if}
                        <div class="hidden sm:block text-left">
                            <p class="text-xs font-semibold text-slate-800 dark:text-slate-100 leading-tight">{authUser?.name ?? 'Super Admin'}</p>
                            <p class="text-[10px] text-slate-500 dark:text-slate-400">{authUser?.email ?? 'admin@warehub.test'}</p>
                        </div>
                    </button>

                    {#if userDropdownOpen}
                        <div class="absolute right-0 mt-2 w-60 rounded-2xl bg-white dark:bg-slate-900 p-2 shadow-xl ring-1 ring-slate-900/5 border border-slate-100 dark:border-slate-800 z-50 animate-in fade-in slide-in-from-top-2 duration-200">
                            <div class="flex items-center gap-3 px-3 py-2.5 border-b border-slate-100 dark:border-slate-800 mb-1">
                                {#if authUser?.avatar_url}
                                    <img
                                        src={authUser.avatar_url}
                                        alt={authUser.name}
                                        class="h-10 w-10 rounded-xl object-cover shrink-0 ring-1 ring-slate-200 dark:ring-slate-700"
                                    />
                                {:else}
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700 font-bold dark:bg-indigo-950 dark:text-indigo-300">
                                        {authUser?.name?.charAt(0).toUpperCase() ?? 'A'}
                                    </div>
                                {/if}
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate">{authUser?.name}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{authUser?.email}</p>
                                </div>
                            </div>
                            <Link
                                href="/settings/profile"
                                onclick={() => (userDropdownOpen = false)}
                                class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                <UserIcon class="h-4 w-4 text-indigo-500" />
                                <span>My Profile</span>
                            </Link>
                            <button
                                onclick={logout}
                                class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors cursor-pointer"
                            >
                                <LogOut class="h-4 w-4" />
                                <span>Keluar Aplikasi</span>
                            </button>
                        </div>
                    {/if}
                </div>
            </div>
        </header>

        <!-- Main Page Content -->
        <main class="flex-1 w-full p-6 sm:p-8">
            {@render children?.()}
        </main>
    </div>

    <!-- Quick Slide-Over To-Do & Reminder Drawer -->
    <TeamTaskDrawer
        open={isTaskDrawerOpen}
        currentPageTitle={title}
        onclose={() => (isTaskDrawerOpen = false)}
    />

    <!-- Global Toast Notifier -->
    <Toast />
</div>
