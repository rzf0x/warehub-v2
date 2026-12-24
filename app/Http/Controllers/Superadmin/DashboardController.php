<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Stock;
use App\Models\StockIn;
use App\Models\StockOut;
use App\Models\TeamTask;
use App\Support\AccessRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasAnyRole(['super-admin', 'superadmin']) && ($user->hasRole('seller') || $user->sellers()->exists())) {
            return redirect()->route('seller.dashboard');
        }

        // Only admin roles may see the warehouse/finance dashboard metrics
        abort_unless($user && $user->hasAnyRole(AccessRoles::ADMIN), 403);

        $allPeriods = Period::orderBy('start_date', 'desc')->get();

        $selectedPeriodId = $request->query('period_id');
        if ($selectedPeriodId) {
            $selectedPeriod = $allPeriods->firstWhere('id', (int) $selectedPeriodId);
        } else {
            $selectedPeriod = Period::where('is_public', true)->latest()->first() ?? $allPeriods->first();
        }

        $activePeriodId = $selectedPeriod?->id;

        // --- Stock In Metrics for Selected Period ---
        $stockInsQuery = StockIn::where('period_id', $activePeriodId);
        $stockIns = $stockInsQuery->with('items')->get();
        
        $stockInQty = 0;
        $stockInHpp = 0;
        foreach ($stockIns as $si) {
            foreach ($si->items as $item) {
                $stockInQty += (int) $item->qty;
                $stockInHpp += (float) ($item->qty * $item->price);
            }
        }
        $stockInNota = $stockIns->count();

        // --- Stock Out Metrics for Selected Period ---
        $stockOutsQuery = StockOut::where('period_id', $activePeriodId);
        $stockOuts = $stockOutsQuery->with('items')->get();

        $stockOutQty = 0;
        $stockOutHpp = 0;
        $stockOutOmset = 0;
        foreach ($stockOuts as $so) {
            $stockOutHpp += (float) $so->total_amount;
            $stockOutOmset += (float) $so->total_selling_price;
            foreach ($so->items as $item) {
                $stockOutQty += (int) $item->qty;
            }
        }
        $stockOutNota = $stockOuts->count();

        // Net movement & total physical stock
        $netMovementQty = $stockInQty - $stockOutQty;
        $totalPhysicalStock = (int) Stock::sum('qty');

        // --- Recent Stock Ins (Selected Period or Latest 5) ---
        $recentStockInsQuery = StockIn::with(['warehouse', 'items']);
        if ($activePeriodId) {
            $recentStockInsQuery->where('period_id', $activePeriodId);
        }
        $recentStockIns = $recentStockInsQuery->latest('date')
            ->latest('id')
            ->take(5)
            ->get()
            ->map(function ($item) {
                $qty = $item->items->sum('qty');
                $hpp = $item->items->sum(fn($i) => $i->qty * $i->price);
                return [
                    'id' => $item->id,
                    'invoice_number' => $item->invoice_number ?? 'IN-'.$item->id,
                    'date' => $item->date ? $item->date->format('d M Y') : '-',
                    'warehouse_name' => $item->warehouse?->name ?? '-',
                    'qty' => $qty,
                    'total_hpp' => (float) $hpp,
                ];
            });

        // --- Recent Stock Outs (Selected Period or Latest 5) ---
        $recentStockOutsQuery = StockOut::with(['warehouse', 'store', 'items']);
        if ($activePeriodId) {
            $recentStockOutsQuery->where('period_id', $activePeriodId);
        }
        $recentStockOuts = $recentStockOutsQuery->latest('date')
            ->latest('id')
            ->take(5)
            ->get()
            ->map(function ($item) {
                $qty = $item->items->sum('qty');
                return [
                    'id' => $item->id,
                    'store_name' => $item->store?->store_name ?? 'Penjualan Direct',
                    'marketplace' => strtoupper($item->store?->marketplace ?? 'OFFLINE'),
                    'date' => $item->date ? $item->date->format('d M Y') : '-',
                    'warehouse_name' => $item->warehouse?->name ?? '-',
                    'qty' => $qty,
                    'total_omset' => (float) $item->total_selling_price,
                ];
            });

        // --- Financial Trend per Period (Last 8 Periods) ---
        $financialCharts = Period::orderBy('start_date', 'asc')
            ->take(8)
            ->get()
            ->map(function ($p) {
                $soHpp = StockOut::where('period_id', $p->id)->sum('total_amount');
                $soOmset = StockOut::where('period_id', $p->id)->sum('total_selling_price');
                return [
                    'id' => $p->id,
                    'period_name' => $p->name,
                    'total_hpp' => (float) $soHpp,
                    'total_omset' => (float) $soOmset,
                    'est_profit' => (float) ($soOmset - $soHpp),
                ];
            });

        $todayStr = now()->toDateString();
        $reminderTasks = [];
        if (TeamTask::hasTableExists()) {
            $reminderTasks = DB::table('team_tasks as t')
                ->leftJoin('users as au', 'au.id', '=', 't.assigned_to')
                ->leftJoin('users as su', 'su.id', '=', 't.started_by')
                ->whereIn('t.status', ['todo', 'in_progress'])
                ->orderByDesc('t.is_pinned')
                ->orderByRaw('CASE WHEN t.due_date IS NOT NULL AND t.due_date <= ? THEN 0 ELSE 1 END', [$todayStr])
                ->orderByRaw("CASE WHEN t.priority = 'urgent' THEN 0 WHEN t.priority = 'normal' THEN 1 ELSE 2 END")
                ->orderByDesc('t.id')
                ->limit(5)
                ->select([
                    't.uuid',
                    't.title',
                    't.status',
                    't.priority',
                    't.due_date',
                    't.linked_url',
                    't.linked_label',
                    'au.name as assignee_name',
                    'su.name as starter_name',
                ])
                ->get()
                ->map(function ($r) use ($todayStr) {
                    $dueStr = $r->due_date ? substr((string) $r->due_date, 0, 10) : null;

                    return [
                        'uuid' => (string) $r->uuid,
                        'title' => (string) $r->title,
                        'status' => (string) $r->status,
                        'priority' => (string) $r->priority,
                        'due_date' => $dueStr,
                        'is_overdue' => $dueStr !== null && $dueStr < $todayStr,
                        'is_due_today' => $dueStr === $todayStr,
                        'linked_url' => $r->linked_url,
                        'linked_label' => $r->linked_label,
                        'assignee_name' => $r->assignee_name,
                        'starter_name' => $r->starter_name,
                    ];
                })
                ->values()
                ->all();
        }

        return Inertia::render('Superadmin/Dashboard', [
            'allPeriods' => $allPeriods->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'start_date' => $p->start_date ? $p->start_date->format('d M Y') : '',
                'end_date' => $p->end_date ? $p->end_date->format('d M Y') : '',
                'is_public' => (bool) $p->is_public,
            ]),
            'selectedPeriod' => $selectedPeriod ? [
                'id' => $selectedPeriod->id,
                'name' => $selectedPeriod->name,
                'start_date' => $selectedPeriod->start_date ? $selectedPeriod->start_date->format('d M Y') : '',
                'end_date' => $selectedPeriod->end_date ? $selectedPeriod->end_date->format('d M Y') : '',
                'is_public' => (bool) $selectedPeriod->is_public,
            ] : null,
            'metrics' => [
                'stock_in_qty' => $stockInQty,
                'stock_in_hpp' => $stockInHpp,
                'stock_in_nota' => $stockInNota,
                'stock_out_qty' => $stockOutQty,
                'stock_out_hpp' => $stockOutHpp,
                'stock_out_omset' => $stockOutOmset,
                'stock_out_nota' => $stockOutNota,
                'net_movement_qty' => $netMovementQty,
                'total_physical_stock' => $totalPhysicalStock,
            ],
            'recentStockIns' => $recentStockIns,
            'recentStockOuts' => $recentStockOuts,
            'financialCharts' => $financialCharts,
            'reminderTasks' => $reminderTasks,
        ]);
    }
}
