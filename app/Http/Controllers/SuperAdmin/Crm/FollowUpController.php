<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmUser;
use App\Models\Lead;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FollowUpController extends Controller
{
    public function index(Request $request)
    {
        $today = Carbon::today();
        $query = Lead::whereNotNull('follow_up_date');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        if ($request->filter === 'overdue') {
            $query->whereDate('follow_up_date', '<', $today);
        } elseif ($request->filter === 'today') {
            $query->whereDate('follow_up_date', $today);
        } elseif ($request->filter === 'upcoming') {
            $query->whereDate('follow_up_date', '>', $today);
        }

        if ($request->filled('status')) {
            $query->whereRaw('LOWER(TRIM(COALESCE(lead_status, \'\'))) = ?', [
                strtolower(trim((string) $request->status)),
            ]);
        }

        if ($request->filled('assigned_to')) {
            $query->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [
                strtolower(trim((string) $request->assigned_to)),
            ]);
        }

        if ($request->filled('from')) {
            $query->whereDate('follow_up_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('follow_up_date', '<=', $request->to);
        }

        if ($request->attributes->get('followups_show_all')) {
            $perPage = max((clone $query)->count(), 1);
        } else {
            $perPage = (int) $request->input('per_page', 10);
            $perPage = max(1, min($perPage, 100));
        }
        $page = max(1, (int) $request->input('page', 1));

        $leads = $query
            ->orderBy('follow_up_date', 'asc')
            ->paginate($perPage, ['*'], 'page', $page)
            ->withQueryString();

        $employees = $this->filterAssignees();
        $leadStatuses = [];
        try {
            $leadStatuses = \App\Models\CrmLeadStatus::query()
                ->orderBy('name')
                ->pluck('name')
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $leadStatuses = [];
        }

        $filtersOpen = $request->boolean('filter_open')
            || $request->filled('status')
            || $request->filled('assigned_to')
            || $request->filled('from')
            || $request->filled('to');

        return view('superadmin.crm.followups.index', compact(
            'leads',
            'employees',
            'leadStatuses',
            'filtersOpen'
        ));
    }

    /**
     * Poll due / overdue follow-ups for CRM toast + header notifications.
     */
    public function poll(Request $request)
    {
        $today = Carbon::today();
        $now = Carbon::now();

        $base = Lead::query()
            ->whereNotNull('follow_up_date')
            ->orderBy('follow_up_date')
            ->limit(40);

        $mapLead = function (Lead $lead) use ($today, $now) {
            $due = $lead->follow_up_date ? Carbon::parse($lead->follow_up_date) : null;
            $bucket = 'upcoming';
            if ($due) {
                if ($due->lt($today->copy()->startOfDay())) {
                    $bucket = 'overdue';
                } elseif ($due->isSameDay($today)) {
                    $bucket = 'today';
                }
            }

            return [
                'id' => $lead->id,
                'name' => $lead->name,
                'company_name' => $lead->company_name,
                'assigned_to' => $lead->assigned_to,
                'lead_status' => $lead->lead_status,
                'follow_up_date' => $due ? $due->toIso8601String() : null,
                'follow_up_label' => $due ? $due->format('d M Y g:i A') : null,
                'bucket' => $bucket,
                'is_overdue' => $bucket === 'overdue',
                'is_today' => $bucket === 'today',
                'url' => route('crm.followups.show', $lead),
            ];
        };

        $overdueCount = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<', $today)
            ->count();
        $todayCount = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', $today)
            ->count();

        $items = (clone $base)
            ->where(function ($q) use ($today) {
                $q->whereDate('follow_up_date', '<=', $today);
            })
            ->get([
                'id', 'name', 'company_name', 'assigned_to', 'lead_status', 'follow_up_date',
            ])
            ->map($mapLead)
            ->values();

        // Also surface follow-ups due in the next 2 hours (upcoming soon)
        $soon = Lead::query()
            ->whereNotNull('follow_up_date')
            ->where('follow_up_date', '>', $now)
            ->where('follow_up_date', '<=', $now->copy()->addHours(2))
            ->orderBy('follow_up_date')
            ->limit(10)
            ->get([
                'id', 'name', 'company_name', 'assigned_to', 'lead_status', 'follow_up_date',
            ])
            ->map(function (Lead $lead) use ($mapLead) {
                $row = $mapLead($lead);
                $row['bucket'] = 'soon';
                $row['is_soon'] = true;

                return $row;
            })
            ->values();

        return response()->json([
            'success' => true,
            'counts' => [
                'overdue' => $overdueCount,
                'today' => $todayCount,
                'total' => $overdueCount + $todayCount,
                'soon' => $soon->count(),
            ],
            'items' => $items,
            'soon' => $soon,
            'server_time' => $now->toIso8601String(),
            'list_url' => route('crm.followups'),
            'overdue_url' => route('crm.followups', ['filter' => 'overdue']),
            'today_url' => route('crm.followups', ['filter' => 'today']),
        ]);
    }

    public function show(Lead $lead)
    {
        $this->ensureTable();
        $followups = $this->entriesFor($lead);

        if ($followups->isEmpty() && $lead->follow_up_date) {
            $this->record($lead, [
                'follow_up_date' => $lead->follow_up_date,
                'follow_up_note' => $lead->follow_up_note,
                'lead_status' => $lead->lead_status,
                'assigned_to' => $lead->assigned_to,
            ]);
            $followups = $this->entriesFor($lead);
        }

        $assignees = $this->assignees();

        return view('superadmin.crm.followups.show', compact('lead', 'followups', 'assignees'));
    }

    public function store(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'lead_status' => 'required|string|max:100',
            'assigned_to' => 'nullable|string|max:255',
            'follow_up_date' => 'nullable|date',
            'follow_up_note' => 'nullable|string',
        ], [
            'lead_status.required' => 'Lead Status is required.',
        ]);

        $this->record($lead, $data);
        $lead->update($data);

        return redirect()
            ->route('crm.followups.show', $lead)
            ->with('success', 'Follow-up added.');
    }

    public function record(Lead $lead, array $data): void
    {
        $this->ensureTable();

        DB::connection('pgsql_crm')->table('lead_followups')->insert([
            'lead_id' => $lead->id,
            'follow_up_date' => $data['follow_up_date'] ?? null,
            'note' => $data['follow_up_note'] ?? null,
            'lead_status' => $data['lead_status'] ?? $lead->lead_status,
            'assigned_to' => $data['assigned_to'] ?? $lead->assigned_to,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function entriesFor(Lead $lead)
    {
        return DB::connection('pgsql_crm')
            ->table('lead_followups')
            ->where('lead_id', $lead->id)
            ->orderByDesc('id')
            ->get();
    }

    protected function assignees()
    {
        try {
            return CrmUser::query()
                ->where('role', 'executive')
                ->orderBy('name')
                ->pluck('name')
                ->filter()
                ->unique()
                ->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /** Employees for follow-up list filters (all CRM users). */
    protected function filterAssignees()
    {
        try {
            return CrmUser::query()
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('name')
                ->pluck('name')
                ->filter()
                ->unique()
                ->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    protected function ensureTable(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('lead_followups')) {
            return;
        }

        try {
            DB::connection('pgsql_crm')->statement("
                CREATE TABLE IF NOT EXISTS lead_followups (
                    id serial PRIMARY KEY,
                    lead_id bigint NOT NULL,
                    follow_up_date timestamp NULL,
                    note text NULL,
                    lead_status varchar(100) NULL,
                    assigned_to varchar(255) NULL,
                    created_at timestamp NULL,
                    updated_at timestamp NULL
                )
            ");
        } catch (\Throwable $e) {
            // table may already exist
        }
    }
}
