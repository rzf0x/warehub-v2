export interface TaskBadgeSummary {
    actionable_count: number;
    total_open_count: number;
    in_progress_count: number;
    overdue_or_today_count: number;
    urgent_open_count: number;
    latest_open_id?: number;
}

/**
 * Global reactive badge override shared by Navbar, Sidebar, Quick-Drawer & Dashboard.
 * Lets any component update the To-Do badge instantly without an Inertia page reload.
 */
export const taskBadgeState = $state<{ override: TaskBadgeSummary | null }>({ override: null });

/**
 * Plain (non-reactive) sync metadata persisted across AdminLayout remounts.
 */
export const taskSyncMeta = {
    lastServerJson: '',
    lastSeenTaskId: 0,
    lastSyncAt: 0,
};

export function setTaskBadge(badge: TaskBadgeSummary | null | undefined): void {
    if (!badge) return;
    taskBadgeState.override = badge;
    const latest = Number(badge.latest_open_id ?? 0);
    if (latest > taskSyncMeta.lastSeenTaskId) {
        taskSyncMeta.lastSeenTaskId = latest;
    }
}

export function clearTaskBadgeOverride(): void {
    taskBadgeState.override = null;
}
