<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TeamTask extends Model
{
    use HasFactory;

    /**
     * @var array<string, bool>
     */
    protected static array $hasTableCache = [];

    protected $fillable = [
        'uuid',
        'title',
        'description',
        'status',
        'priority',
        'due_date',
        'linked_url',
        'linked_label',
        'is_pinned',
        'created_by',
        'assigned_to',
        'started_by',
        'completed_by',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'is_pinned' => 'boolean',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $task) {
            if (empty($task->uuid)) {
                $task->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public static function hasTableExists(): bool
    {
        try {
            $conn = DB::connection()->getName() ?? 'default';
            if (! array_key_exists($conn, static::$hasTableCache)) {
                static::$hasTableCache[$conn] = Schema::hasTable('team_tasks');
            }

            return static::$hasTableCache[$conn];
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resetSchemaCache(): void
    {
        static::$hasTableCache = [];
    }

    /**
     * Compute lightweight O(1) navbar badge counts once per request (0 duplicate queries).
     *
     * @return array{
     *     actionable_count: int,
     *     total_open_count: int,
     *     in_progress_count: int,
     *     overdue_or_today_count: int,
     *     urgent_open_count: int
     * }
     */
    public static function getNavbarBadgeSummary(Request $request): array
    {
        $empty = [
            'actionable_count' => 0,
            'total_open_count' => 0,
            'in_progress_count' => 0,
            'overdue_or_today_count' => 0,
            'urgent_open_count' => 0,
            'latest_open_id' => 0,
        ];

        $user = $request->user();
        if (! $user || ! $request->is('superadmin*')) {
            return $empty;
        }

        if ($request->attributes->has('team_tasks_badge_summary')) {
            return $request->attributes->get('team_tasks_badge_summary');
        }

        if (! static::hasTableExists()) {
            $request->attributes->set('team_tasks_badge_summary', $empty);

            return $empty;
        }

        $todayStr = now()->toDateString();
        $userId = (int) $user->id;

        $agg = DB::table('team_tasks')
            ->whereIn('status', ['todo', 'in_progress'])
            ->selectRaw("
                COUNT(*) as total_open_count,
                COALESCE(SUM(CASE WHEN assigned_to IS NULL OR assigned_to = ? THEN 1 ELSE 0 END), 0) as actionable_count,
                COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date <= ? THEN 1 ELSE 0 END), 0) as overdue_or_today_count,
                COALESCE(SUM(CASE WHEN priority = 'urgent' THEN 1 ELSE 0 END), 0) as urgent_open_count,
                COALESCE(MAX(id), 0) as latest_open_id
            ", [$userId, $todayStr])
            ->first();

        $summary = [
            'actionable_count' => (int) ($agg->actionable_count ?? 0),
            'total_open_count' => (int) ($agg->total_open_count ?? 0),
            'in_progress_count' => (int) ($agg->in_progress_count ?? 0),
            'overdue_or_today_count' => (int) ($agg->overdue_or_today_count ?? 0),
            'urgent_open_count' => (int) ($agg->urgent_open_count ?? 0),
            'latest_open_id' => (int) ($agg->latest_open_id ?? 0),
        ];

        $request->attributes->set('team_tasks_badge_summary', $summary);

        return $summary;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
