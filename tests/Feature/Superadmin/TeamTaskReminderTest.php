<?php

namespace Tests\Feature\Superadmin;

use App\Models\TeamTask;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamTaskReminderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TeamTask::resetSchemaCache();

        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        foreach ($files as $file) {
            if (basename($file) === '2026_01_01_000031_add_prices_to_variant_template_items_table.php') {
                continue;
            }

            $migration = require $file;
            if ($migration instanceof Migration) {
                $migration->up();
            }
        }
    }

    public function test_two_person_team_todo_workflow_quick_drawer_templates_and_zero_duplicate_queries(): void
    {
        $partnerA = $this->createAdminUser(['name' => 'Rizky']);
        $partnerB = $this->createAdminUser(['name' => 'Partner Admin']);

        // 1. Partner A creates an urgent task via Quick-Drawer JSON endpoint linked to Stock Out
        $quickStoreRes = $this->actingAs($partnerA)
            ->postJson(route('superadmin.tasks.quick.store'), [
                'title' => 'Rekap Stock Out Shopee & GMV sore ini',
                'priority' => 'urgent',
                'assigned_to' => $partnerB->id,
                'due_date' => now()->toDateString(),
                'linked_url' => 'https://warehub-v2.test/superadmin/warehouse/stock-out?period_id=5',
                'linked_label' => 'Stock Out Product',
            ]);

        $quickStoreRes->assertOk()
            ->assertJsonPath('openTasks.0.title', 'Rekap Stock Out Shopee & GMV sore ini')
            ->assertJsonPath('openTasks.0.linked_url', '/superadmin/warehouse/stock-out?period_id=5')
            ->assertJsonPath('openTasks.0.assignee_name', 'Partner Admin')
            ->assertJsonPath('badge.total_open_count', 1)
            ->assertJsonPath('badge.urgent_open_count', 1);

        $task = TeamTask::firstOrFail();

        // 2. Partner A also creates a shared ("Bareng") task
        $this->actingAs($partnerA)
            ->post(route('superadmin.tasks.store'), [
                'title' => 'Cek pinjaman HP Live seller',
                'priority' => 'normal',
                'assigned_to' => null,
            ])
            ->assertRedirect();

        // For Partner A: actionable_count = 1 (only the shared task; the first task is assigned specifically to Partner B)
        // For Partner B: actionable_count = 2 (both Partner B's task + shared task)
        $this->actingAs($partnerA)
            ->get(route('superadmin.tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Superadmin/Tasks/Index')
                ->where('taskReminder.actionable_count', 1)
                ->where('taskReminder.total_open_count', 2)
            );

        $this->actingAs($partnerB)
            ->get(route('superadmin.tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('taskReminder.actionable_count', 2)
            );

        // 3. Partner B picks up the task ("Lagi Dikerjain") via Quick Drawer -> starter_name recorded
        $this->actingAs($partnerB)
            ->patchJson(route('superadmin.tasks.quick.status', $task->uuid), [
                'status' => 'in_progress',
            ])
            ->assertOk()
            ->assertJsonPath('openTasks.0.status', 'in_progress')
            ->assertJsonPath('openTasks.0.starter_name', 'Partner Admin');

        // 4. Partner B completes the task -> completer_name & completed_at recorded
        $this->actingAs($partnerB)
            ->patchJson(route('superadmin.tasks.quick.status', $task->uuid), [
                'status' => 'done',
            ])
            ->assertOk()
            ->assertJsonPath('recentDone.0.completer_name', 'Partner Admin')
            ->assertJsonPath('badge.total_open_count', 1);

        // 5. Generate Routine Closing Template (6 tasks)
        $this->actingAs($partnerA)
            ->post(route('superadmin.tasks.seed-template'), [
                'template' => 'closing_periode',
            ])
            ->assertRedirect();

        $this->assertSame(8, TeamTask::count());

        // 6. Strict check: 0 duplicate SQL queries on /superadmin/tasks
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($partnerA)->get(route('superadmin.tasks.index'))->assertOk();
        $queries = array_map(
            fn (array $q) => $q['query'].'|'.json_encode($q['bindings']),
            DB::getQueryLog()
        );
        $this->assertSame(
            count($queries),
            count(array_unique($queries)),
            'Expected 0 duplicate SQL queries on /superadmin/tasks, got: '.implode("\n", $queries)
        );
        DB::disableQueryLog();

        // 7. Clear done tasks removes completed items cleanly
        $this->actingAs($partnerA)
            ->post(route('superadmin.tasks.clear-done'))
            ->assertRedirect();
        $this->assertSame(0, TeamTask::where('status', 'done')->count());
    }

    public function test_seller_role_cannot_access_team_tasks(): void
    {
        $seller = $this->createUserWithRole('seller');

        $this->actingAs($seller)
            ->get(route('superadmin.tasks.index'))
            ->assertForbidden();

        $this->actingAs($seller)
            ->getJson(route('superadmin.tasks.quick'))
            ->assertForbidden();
    }
}
