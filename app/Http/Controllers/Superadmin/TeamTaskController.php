<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\TeamTask;
use App\Support\AccessRoles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamTaskController extends Controller
{
    public function index(Request $request): Response
    {
        $scope = trim((string) $request->input('scope', 'all'));
        $priority = trim((string) $request->input('priority', ''));
        $search = trim((string) $request->input('search', ''));
        $currentUserId = (int) auth()->id();

        if (! TeamTask::hasTableExists()) {
            return Inertia::render('Superadmin/Tasks/Index', [
                'tasks' => [],
                'teammates' => [],
                'currentUserId' => $currentUserId,
                'metrics' => [
                    'todo_count' => 0,
                    'in_progress_count' => 0,
                    'done_count' => 0,
                    'my_open_count' => 0,
                    'overdue_or_today_count' => 0,
                    'urgent_open_count' => 0,
                ],
                'filters' => [
                    'scope' => $scope,
                    'priority' => $priority,
                    'search' => $search,
                ],
            ]);
        }

        $todayStr = now()->toDateString();

        return Inertia::render('Superadmin/Tasks/Index', [
            'currentUserId' => $currentUserId,

            'teammates' => fn () => $this->fetchTeammates(),

            'metrics' => function () use ($currentUserId, $todayStr) {
                $agg = DB::table('team_tasks')
                    ->selectRaw("
                        COALESCE(SUM(CASE WHEN status = 'todo' THEN 1 ELSE 0 END), 0) as todo_count,
                        COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count,
                        COALESCE(SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END), 0) as done_count,
                        COALESCE(SUM(CASE
                            WHEN status IN ('todo', 'in_progress') AND (assigned_to IS NULL OR assigned_to = ?)
                            THEN 1 ELSE 0 END), 0) as my_open_count,
                        COALESCE(SUM(CASE
                            WHEN status IN ('todo', 'in_progress') AND due_date IS NOT NULL AND due_date <= ?
                            THEN 1 ELSE 0 END), 0) as overdue_or_today_count,
                        COALESCE(SUM(CASE
                            WHEN status IN ('todo', 'in_progress') AND priority = 'urgent'
                            THEN 1 ELSE 0 END), 0) as urgent_open_count
                    ", [$currentUserId, $todayStr])
                    ->first();

                return [
                    'todo_count' => (int) ($agg->todo_count ?? 0),
                    'in_progress_count' => (int) ($agg->in_progress_count ?? 0),
                    'done_count' => (int) ($agg->done_count ?? 0),
                    'my_open_count' => (int) ($agg->my_open_count ?? 0),
                    'overdue_or_today_count' => (int) ($agg->overdue_or_today_count ?? 0),
                    'urgent_open_count' => (int) ($agg->urgent_open_count ?? 0),
                ];
            },

            'tasks' => function () use ($scope, $priority, $search, $currentUserId, $todayStr) {
                $query = $this->baseJoinedQuery()
                    ->when($search !== '', function ($q) use ($search) {
                        $q->where(function ($sq) use ($search) {
                            $sq->where('t.title', 'like', "%{$search}%")
                                ->orWhere('t.description', 'like', "%{$search}%")
                                ->orWhere('t.linked_label', 'like', "%{$search}%")
                                ->orWhere('au.name', 'like', "%{$search}%");
                        });
                    })
                    ->when($priority !== '', fn ($q) => $q->where('t.priority', $priority))
                    ->when($scope !== '' && $scope !== 'all', function ($q) use ($scope, $currentUserId, $todayStr) {
                        if ($scope === 'mine') {
                            $q->where(function ($sq) use ($currentUserId) {
                                $sq->where('t.assigned_to', $currentUserId)
                                    ->orWhereNull('t.assigned_to');
                            });
                        } elseif ($scope === 'only_me') {
                            $q->where('t.assigned_to', $currentUserId);
                        } elseif ($scope === 'partner') {
                            $q->whereNotNull('t.assigned_to')
                                ->where('t.assigned_to', '!=', $currentUserId);
                        } elseif ($scope === 'shared') {
                            $q->whereNull('t.assigned_to');
                        } elseif ($scope === 'attention') {
                            $q->whereIn('t.status', ['todo', 'in_progress'])
                                ->where(function ($sq) use ($todayStr) {
                                    $sq->where('t.priority', 'urgent')
                                        ->orWhere(function ($dq) use ($todayStr) {
                                            $dq->whereNotNull('t.due_date')->whereDate('t.due_date', '<=', $todayStr);
                                        });
                                });
                        }
                    });

                $rows = $query
                    ->orderByRaw("CASE WHEN t.status = 'in_progress' THEN 0 WHEN t.status = 'todo' THEN 1 ELSE 2 END")
                    ->orderByDesc('t.is_pinned')
                    ->orderByRaw("CASE WHEN t.status != 'done' AND t.due_date IS NOT NULL AND t.due_date <= ? THEN 0 ELSE 1 END", [$todayStr])
                    ->orderByRaw("CASE WHEN t.priority = 'urgent' THEN 0 WHEN t.priority = 'normal' THEN 1 ELSE 2 END")
                    ->orderByDesc('t.updated_at')
                    ->orderByDesc('t.id')
                    ->limit(150)
                    ->get();

                return $rows->map(fn ($row) => $this->formatJoinedTaskRow($row, $todayStr, $currentUserId))->values();
            },

            'filters' => [
                'scope' => $scope,
                'priority' => $priority,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateTaskPayload($request);
        $this->createTaskFromValidated($validated, (int) auth()->id());

        return redirect()->back()->with('success', 'Tugas baru berhasil ditambahkan ke To-Do Tim.');
    }

    public function update(Request $request, TeamTask $task): RedirectResponse
    {
        $validated = $this->validateTaskPayload($request);

        $task->update([
            'title' => trim($validated['title']),
            'description' => $validated['description'] ?? null,
            'priority' => $validated['priority'],
            'assigned_to' => ! empty($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
            'due_date' => $validated['due_date'] ?? null,
            'linked_url' => $this->sanitizeRelativeUrl($validated['linked_url'] ?? null),
            'linked_label' => $validated['linked_label'] ?? null,
            'is_pinned' => (bool) ($validated['is_pinned'] ?? $task->is_pinned),
        ]);

        return redirect()->back()->with('success', 'Detail tugas berhasil diperbarui.');
    }

    public function updateStatus(Request $request, TeamTask $task): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['todo', 'in_progress', 'done'])],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $this->applyStatusAndPinMutation($task, $validated, (int) auth()->id());

        return redirect()->back();
    }

    public function destroy(TeamTask $task): RedirectResponse
    {
        $task->delete();

        return redirect()->back()->with('success', 'Tugas berhasil dihapus.');
    }

    public function clearDone(): RedirectResponse
    {
        if (TeamTask::hasTableExists()) {
            TeamTask::where('status', 'done')->delete();
        }

        return redirect()->back()->with('success', 'Seluruh riwayat tugas yang sudah beres telah dibersihkan.');
    }

    public function seedTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'template' => ['required', 'string', Rule::in(['closing_periode', 'kontrol_gudang'])],
            'due_date' => ['nullable', 'date'],
        ]);

        $userId = (int) auth()->id();
        $dueDate = $validated['due_date'] ?? now()->toDateString();
        $now = now();

        $templates = [
            'closing_periode' => [
                [
                    'title' => 'Cleaning Data Order Shopee & Export JSON',
                    'priority' => 'urgent',
                    'linked_url' => '/superadmin/settings/cleaning-data',
                    'linked_label' => 'Cleaning Data Shopee',
                ],
                [
                    'title' => 'Cleaning Data Order TikTok Shop & Export JSON',
                    'priority' => 'urgent',
                    'linked_url' => '/superadmin/settings/cleaning-data-tiktok',
                    'linked_label' => 'Cleaning Data TikTok',
                ],
                [
                    'title' => 'Input Nota Stock Out & Cek Penggunaan GMV / Ads',
                    'priority' => 'urgent',
                    'linked_url' => '/superadmin/warehouse/stock-out',
                    'linked_label' => 'Stock Out Product',
                ],
                [
                    'title' => 'Cek & Apply Konfirmasi Barang Tukar Size',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/warehouse/konfirmasi-barang',
                    'linked_label' => 'Konfirmasi Barang',
                ],
                [
                    'title' => 'Input Biaya Iklan, ATK & Hitung Estimasi Gaji Asisten',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/warehouse/stock-out/estimasi-gaji',
                    'linked_label' => 'Estimasi Gaji',
                ],
                [
                    'title' => 'Verifikasi Bukti Transfer Pelunasan Hutang Seller',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/finance/proof-transfers',
                    'linked_label' => 'Bukti Transfer',
                ],
            ],
            'kontrol_gudang' => [
                [
                    'title' => 'Catat Surat Jalan Stock In Barang Masuk Konveksi',
                    'priority' => 'urgent',
                    'linked_url' => '/superadmin/warehouse/stock-in',
                    'linked_label' => 'Stock In Product',
                ],
                [
                    'title' => 'Cek Rekonsiliasi Stok Fisik vs Hutang Seller',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/warehouse/stocks/reconciliation',
                    'linked_label' => 'Rekonsiliasi Stok',
                ],
                [
                    'title' => 'Follow-up Barang Inventaris Kantor yang Dipinjam Seller',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/office-inventory/loans',
                    'linked_label' => 'Peminjaman Seller',
                ],
                [
                    'title' => 'Update Pembayaran Tagihan Vendor Konveksi',
                    'priority' => 'normal',
                    'linked_url' => '/superadmin/finance/konveksi-debt',
                    'linked_label' => 'Tagihan Konveksi',
                ],
            ],
        ];

        $items = $templates[$validated['template']] ?? [];
        $rowsToInsert = [];

        foreach ($items as $it) {
            $rowsToInsert[] = [
                'uuid' => (string) Str::uuid(),
                'title' => $it['title'],
                'description' => null,
                'status' => 'todo',
                'priority' => $it['priority'],
                'due_date' => $dueDate,
                'linked_url' => $it['linked_url'],
                'linked_label' => $it['linked_label'],
                'is_pinned' => false,
                'created_by' => $userId,
                'assigned_to' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($rowsToInsert)) {
            TeamTask::insert($rowsToInsert);
        }

        return redirect()->back()->with('success', count($rowsToInsert).' checklist kerjaan rutin berhasil ditambahkan.');
    }

    // =========================================================================
    // JSON Endpoints for Topbar Bell Quick-Drawer (Zero Page Reload)
    // =========================================================================

    public function quickIndex(Request $request): JsonResponse
    {
        return response()->json(
            $this->buildQuickDrawerPayload($request, $request->boolean('with_teammates', true))
        );
    }

    /**
     * Ultra-light polling endpoint (1-2 queries) for live badge sync between teammates.
     */
    public function badge(Request $request): JsonResponse
    {
        $badge = TeamTask::getNavbarBadgeSummary($request);
        $latest = null;

        if (($badge['latest_open_id'] ?? 0) > 0) {
            $row = DB::table('team_tasks as t')
                ->leftJoin('users as cu', 'cu.id', '=', 't.created_by')
                ->where('t.id', $badge['latest_open_id'])
                ->select(['t.id', 't.title', 't.created_by', 'cu.name as creator_name'])
                ->first();

            if ($row) {
                $latest = [
                    'id' => (int) $row->id,
                    'title' => (string) $row->title,
                    'created_by' => $row->created_by !== null ? (int) $row->created_by : null,
                    'creator_name' => $row->creator_name,
                ];
            }
        }

        return response()->json([
            'badge' => $badge,
            'latest' => $latest,
        ]);
    }

    public function quickStore(Request $request): JsonResponse
    {
        if (! TeamTask::hasTableExists()) {
            return response()->json(['message' => 'Tabel team_tasks belum dimigrasi.'], 422);
        }

        $validated = $this->validateTaskPayload($request);
        $this->createTaskFromValidated($validated, (int) auth()->id());

        $request->attributes->remove('team_tasks_badge_summary');

        return response()->json($this->buildQuickDrawerPayload($request));
    }

    public function quickUpdateStatus(Request $request, TeamTask $task): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['todo', 'in_progress', 'done'])],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $this->applyStatusAndPinMutation($task, $validated, (int) auth()->id());
        $request->attributes->remove('team_tasks_badge_summary');

        if ($request->boolean('lite')) {
            return response()->json(['badge' => TeamTask::getNavbarBadgeSummary($request)]);
        }

        return response()->json($this->buildQuickDrawerPayload($request));
    }

    public function quickDestroy(Request $request, TeamTask $task): JsonResponse
    {
        $task->delete();
        $request->attributes->remove('team_tasks_badge_summary');

        if ($request->boolean('lite')) {
            return response()->json(['badge' => TeamTask::getNavbarBadgeSummary($request)]);
        }

        return response()->json($this->buildQuickDrawerPayload($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQuickDrawerPayload(Request $request, bool $withTeammates = false): array
    {
        $currentUserId = (int) auth()->id();

        if (! TeamTask::hasTableExists()) {
            return [
                'openTasks' => [],
                'recentDone' => [],
                'teammates' => [],
                'currentUserId' => $currentUserId,
                'badge' => TeamTask::getNavbarBadgeSummary($request),
            ];
        }

        $todayStr = now()->toDateString();

        $openRows = $this->baseJoinedQuery()
            ->whereIn('t.status', ['todo', 'in_progress'])
            ->orderByRaw("CASE WHEN t.status = 'in_progress' THEN 0 ELSE 1 END")
            ->orderByDesc('t.is_pinned')
            ->orderByRaw('CASE WHEN t.due_date IS NOT NULL AND t.due_date <= ? THEN 0 ELSE 1 END', [$todayStr])
            ->orderByRaw("CASE WHEN t.priority = 'urgent' THEN 0 WHEN t.priority = 'normal' THEN 1 ELSE 2 END")
            ->orderByDesc('t.id')
            ->limit(35)
            ->get();

        $recentDoneRows = $this->baseJoinedQuery()
            ->where('t.status', 'done')
            ->orderByDesc('t.completed_at')
            ->orderByDesc('t.id')
            ->limit(6)
            ->get();

        $payload = [
            'openTasks' => $openRows->map(fn ($r) => $this->formatJoinedTaskRow($r, $todayStr, $currentUserId))->values(),
            'recentDone' => $recentDoneRows->map(fn ($r) => $this->formatJoinedTaskRow($r, $todayStr, $currentUserId))->values(),
            'currentUserId' => $currentUserId,
            'badge' => TeamTask::getNavbarBadgeSummary($request),
        ];

        // Teammates rarely change: only send on first drawer open (client caches it)
        if ($withTeammates) {
            $payload['teammates'] = $this->fetchTeammates();
        }

        return $payload;
    }

    private function baseJoinedQuery()
    {
        return DB::table('team_tasks as t')
            ->leftJoin('users as cu', 'cu.id', '=', 't.created_by')
            ->leftJoin('users as au', 'au.id', '=', 't.assigned_to')
            ->leftJoin('users as su', 'su.id', '=', 't.started_by')
            ->leftJoin('users as du', 'du.id', '=', 't.completed_by')
            ->select([
                't.id',
                't.uuid',
                't.title',
                't.description',
                't.status',
                't.priority',
                't.due_date',
                't.linked_url',
                't.linked_label',
                't.is_pinned',
                't.created_by',
                't.assigned_to',
                't.started_by',
                't.completed_by',
                't.completed_at',
                't.created_at',
                'cu.name as creator_name',
                'au.name as assignee_name',
                'su.name as starter_name',
                'du.name as completer_name',
            ]);
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function fetchTeammates(): array
    {
        $admins = DB::table('users as u')
            ->join('model_has_roles as mhr', function ($join) {
                $join->on('mhr.model_id', '=', 'u.id')
                    ->where('mhr.model_type', '=', \App\Models\User::class);
            })
            ->join('roles as r', 'r.id', '=', 'mhr.role_id')
            ->whereIn('r.name', AccessRoles::ADMIN)
            ->distinct()
            ->orderBy('u.name')
            ->select(['u.id', 'u.name'])
            ->get();

        if ($admins->isEmpty()) {
            $admins = DB::table('users')
                ->orderBy('name')
                ->limit(15)
                ->select(['id', 'name'])
                ->get();
        }

        return $admins->map(fn ($u) => [
            'id' => (int) $u->id,
            'name' => (string) $u->name,
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTaskPayload(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', 'string', Rule::in(['urgent', 'normal', 'low'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'linked_url' => ['nullable', 'string', 'max:500'],
            'linked_label' => ['nullable', 'string', 'max:150'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function createTaskFromValidated(array $validated, int $userId): TeamTask
    {
        return TeamTask::create([
            'title' => trim((string) $validated['title']),
            'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
            'status' => 'todo',
            'priority' => $validated['priority'] ?? 'normal',
            'assigned_to' => ! empty($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
            'due_date' => $validated['due_date'] ?? null,
            'linked_url' => $this->sanitizeRelativeUrl($validated['linked_url'] ?? null),
            'linked_label' => ! empty($validated['linked_label']) ? trim((string) $validated['linked_label']) : null,
            'is_pinned' => (bool) ($validated['is_pinned'] ?? false),
            'created_by' => $userId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function applyStatusAndPinMutation(TeamTask $task, array $validated, int $userId): void
    {
        $updates = [];

        if (array_key_exists('is_pinned', $validated) && $validated['is_pinned'] !== null) {
            $updates['is_pinned'] = (bool) $validated['is_pinned'];
        }

        if (! empty($validated['status'])) {
            $nextStatus = (string) $validated['status'];
            $updates['status'] = $nextStatus;

            if ($nextStatus === 'in_progress') {
                $updates['started_by'] = $userId;
                $updates['completed_by'] = null;
                $updates['completed_at'] = null;
            } elseif ($nextStatus === 'done') {
                $updates['completed_by'] = $userId;
                $updates['completed_at'] = now();
            } else {
                $updates['started_by'] = null;
                $updates['completed_by'] = null;
                $updates['completed_at'] = null;
            }
        }

        if (! empty($updates)) {
            $task->update($updates);
        }
    }

    private function sanitizeRelativeUrl(?string $rawUrl): ?string
    {
        if (! $rawUrl) {
            return null;
        }
        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $parsedPath = parse_url($trimmed, PHP_URL_PATH);
            $parsedQuery = parse_url($trimmed, PHP_URL_QUERY);
            if (! $parsedPath || ! str_starts_with($parsedPath, '/')) {
                return null;
            }

            return $parsedQuery ? "{$parsedPath}?{$parsedQuery}" : $parsedPath;
        }

        return str_starts_with($trimmed, '/') ? $trimmed : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatJoinedTaskRow(object $row, string $todayStr, int $currentUserId): array
    {
        $status = (string) ($row->status ?? 'todo');
        $dueDateStr = $row->due_date ? substr((string) $row->due_date, 0, 10) : null;
        $isOpen = $status !== 'done';
        $isOverdue = $isOpen && $dueDateStr !== null && $dueDateStr < $todayStr;
        $isDueToday = $isOpen && $dueDateStr === $todayStr;

        $assignedTo = $row->assigned_to !== null ? (int) $row->assigned_to : null;

        return [
            'id' => (int) $row->id,
            'uuid' => (string) $row->uuid,
            'title' => (string) $row->title,
            'description' => $row->description,
            'status' => $status,
            'priority' => (string) ($row->priority ?? 'normal'),
            'due_date' => $dueDateStr,
            'is_overdue' => $isOverdue,
            'is_due_today' => $isDueToday,
            'linked_url' => $row->linked_url,
            'linked_label' => $row->linked_label,
            'is_pinned' => (bool) $row->is_pinned,
            'created_by' => $row->created_by !== null ? (int) $row->created_by : null,
            'creator_name' => $row->creator_name,
            'assigned_to' => $assignedTo,
            'assignee_name' => $row->assignee_name,
            'is_for_me' => $assignedTo === null || $assignedTo === $currentUserId,
            'is_shared' => $assignedTo === null,
            'started_by' => $row->started_by !== null ? (int) $row->started_by : null,
            'starter_name' => $row->starter_name,
            'completed_by' => $row->completed_by !== null ? (int) $row->completed_by : null,
            'completer_name' => $row->completer_name,
            'completed_at_human' => $row->completed_at
                ? Carbon::parse((string) $row->completed_at)->timezone('Asia/Jakarta')->format('d M H:i')
                : null,
            'created_at_human' => $row->created_at
                ? Carbon::parse((string) $row->created_at)->timezone('Asia/Jakarta')->format('d M H:i')
                : null,
        ];
    }
}
