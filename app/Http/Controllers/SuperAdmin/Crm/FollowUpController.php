<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmNotification;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Traits\ScopesCrmOwnData;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FollowUpController extends Controller
{
    use ScopesCrmOwnData;

    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $this->ensureFollowUpTypeColumns();

        [$todayStart, $todayEnd] = $this->followUpDayBounds();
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

        $filter = strtolower(trim((string) $request->input('filter', '')));
        // aliases (same idea as API)
        $filter = match ($filter) {
            'calls', 'phone' => 'call',
            'meetings', 'meet' => 'meeting',
            default => $filter,
        };

        if ($filter === 'overdue') {
            $query->where('follow_up_date', '<', $todayStart);
        } elseif ($filter === 'today') {
            $query->whereBetween('follow_up_date', [$todayStart, $todayEnd]);
        } elseif ($filter === 'upcoming') {
            $query->where('follow_up_date', '>', $todayEnd);
        } elseif ($filter === 'call') {
            $query->whereRaw('LOWER(TRIM(COALESCE(follow_up_type, \'\'))) = ?', ['call']);
        } elseif ($filter === 'meeting') {
            $query->whereRaw('LOWER(TRIM(COALESCE(follow_up_type, \'\'))) = ?', ['meeting']);
        }

        if ($request->filled('status')) {
            $query->whereRaw('LOWER(TRIM(COALESCE(lead_status, \'\'))) = ?', [
                strtolower(trim((string) $request->status)),
            ]);
        }

        if (!$this->applyAssigneeListScope($query, $request) && $request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $employee = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
            if ($employee) {
                $query->forEmployee($employee);
            } else {
                $query->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
            }
        }

        if ($request->filled('from')) {
            $query->where('follow_up_date', '>=', Carbon::parse($request->from, $this->followUpTimezone())->startOfDay());
        }

        if ($request->filled('to')) {
            $query->where('follow_up_date', '<=', Carbon::parse($request->to, $this->followUpTimezone())->endOfDay());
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
        $this->applyOwnDataFilter($request);

        [$todayStart, $todayEnd] = $this->followUpDayBounds();
        $now = Carbon::now($this->followUpTimezone());

        $teamManager = $request->attributes->get('crm_team_scope_user');
        $scopeOwner = null;
        if ($teamManager instanceof CrmUser) {
            // keep team manager for forTeam below
        } elseif ($request->attributes->get('crm_own_scope_user') instanceof CrmUser) {
            $scopeOwner = $request->attributes->get('crm_own_scope_user');
        } elseif ($request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $scopeOwner = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
        }

        $scoped = function () use ($teamManager, $scopeOwner, $request) {
            $q = Lead::query()->whereNotNull('follow_up_date');
            if ($teamManager instanceof CrmUser) {
                $this->applyAssigneeListScope($q, $request);
            } elseif ($scopeOwner instanceof CrmUser) {
                $q->forEmployee($scopeOwner);
            }

            return $q;
        };

        $base = $scoped()->orderBy('follow_up_date')->limit(40);

        $mapLead = function (Lead $lead) use ($todayStart, $todayEnd) {
            $due = $lead->follow_up_date
                ? Carbon::parse($lead->follow_up_date)->timezone($this->followUpTimezone())
                : null;
            $bucket = 'upcoming';
            if ($due) {
                if ($due->lt($todayStart)) {
                    $bucket = 'overdue';
                } elseif ($due->lte($todayEnd)) {
                    $bucket = 'today';
                }
            }

            $assignee = $this->resolveFollowUpAssigneeLabel($lead->assigned_to);
            $type = strtolower(trim((string) ($lead->follow_up_type ?? '')));
            $type = in_array($type, ['call', 'meeting'], true) ? $type : null;
            $link = trim((string) ($lead->meeting_link ?? ''));

            return [
                'id' => $lead->id,
                'name' => $lead->name,
                'company_name' => $lead->company_name,
                'assigned_to' => $assignee,
                'lead_status' => $lead->lead_status,
                'follow_up_date' => $due ? $this->formatFollowUpDate($due) : null,
                'follow_up_label' => $due ? $this->formatFollowUpDate($due) : null,
                'follow_up_type' => $type,
                'follow_up_type_label' => $type === 'meeting' ? 'Meeting' : ($type === 'call' ? 'Call' : null),
                'meeting_link' => ($type === 'meeting' && $link !== '') ? $link : null,
                'bucket' => $bucket,
                'is_overdue' => $bucket === 'overdue',
                'is_today' => $bucket === 'today',
                'url' => route('crm.followups.show', $lead),
            ];
        };

        $overdueCount = $scoped()->where('follow_up_date', '<', $todayStart)->count();
        $todayCount = $scoped()->whereBetween('follow_up_date', [$todayStart, $todayEnd])->count();

        $this->ensureFollowUpTypeColumns();
        $pollCols = [
            'id', 'name', 'company_name', 'assigned_to', 'lead_status', 'follow_up_date',
        ];
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'follow_up_type')) {
            $pollCols[] = 'follow_up_type';
        }
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_link')) {
            $pollCols[] = 'meeting_link';
        }

        $items = (clone $base)
            ->where('follow_up_date', '<=', $todayEnd)
            ->get($pollCols)
            ->map($mapLead)
            ->values();

        // Also surface follow-ups due in the next 2 hours (upcoming soon)
        $soon = $scoped()
            ->where('follow_up_date', '>', $now)
            ->where('follow_up_date', '<=', $now->copy()->addHours(2))
            ->orderBy('follow_up_date')
            ->limit(10)
            ->get($pollCols)
            ->map(function (Lead $lead) use ($mapLead) {
                $row = $mapLead($lead);
                $row['bucket'] = 'soon';
                $row['is_soon'] = true;

                return $row;
            })
            ->values();

        $notificationFeed = $this->crmNotificationFeed();
        $notificationCount = $notificationFeed['unread_count'];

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
            'notifications' => $notificationFeed['items'],
            'notification_count' => $notificationCount,
            'badge_count' => $overdueCount + $todayCount + $notificationCount,
            'server_time' => $now->toIso8601String(),
            'list_url' => route('crm.followups'),
            'overdue_url' => route('crm.followups', ['filter' => 'overdue']),
            'today_url' => route('crm.followups', ['filter' => 'today']),
        ]);
    }

    public function markCrmNotificationsRead(Request $request)
    {
        CrmNotification::ensureTable();
        $ids = $this->requestedCrmNotificationIds($request);
        $query = CrmNotification::query()->where('is_read', false);
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $updated = $query->update([
            'is_read' => true,
            'read_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read.',
            'updated' => $updated,
        ]);
    }

    public function deleteCrmNotification(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer|min:1',
        ]);

        CrmNotification::ensureTable();
        $deleted = CrmNotification::query()
            ->where('id', (int) $data['id'])
            ->delete();

        return response()->json([
            'success' => true,
            'message' => $deleted ? 'Notification deleted.' : 'Notification was not found.',
            'deleted' => $deleted,
        ]);
    }

    protected function crmNotificationFeed(): array
    {
        try {
            CrmNotification::ensureTable();
            $query = CrmNotification::query();

            return [
                'items' => (clone $query)
                    ->orderBy('is_read')
                    ->latest()
                    ->get()
                    ->map(fn (CrmNotification $notification) => $notification->toApiArray())
                    ->all(),
                'unread_count' => (clone $query)->where('is_read', false)->count(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Could not load CRM notifications for the web feed.', [
                'error' => $e->getMessage(),
            ]);

            return ['items' => [], 'unread_count' => 0];
        }
    }

    protected function requestedCrmNotificationIds(Request $request): array
    {
        $raw = $request->input('notification_ids', $request->input('id'));
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            $raw = preg_split('/[\s,;]+/', (string) $raw) ?: [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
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
            'follow_up_type' => 'nullable|string|in:call,meeting',
            'meeting_link' => 'nullable|string|max:500',
        ], [
            'lead_status.required' => 'Lead Status is required.',
        ]);

        $data = $this->normalizeMeetingLink($data);

        $this->record($lead, $data);
        $this->ensureFollowUpTypeColumns();
        $leadUpdate = $data;
        if (!Schema::connection('pgsql_crm')->hasColumn('leads', 'follow_up_type')) {
            unset($leadUpdate['follow_up_type']);
        }
        if (!Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_link')) {
            unset($leadUpdate['meeting_link']);
        }
        $lead->update($leadUpdate);

        return redirect()
            ->route('crm.followups.show', $lead)
            ->with('success', 'Follow-up added.');
    }

    public function record(Lead $lead, array $data): void
    {
        $this->ensureTable();
        $this->ensureFollowUpTypeColumns();

        $row = [
            'lead_id' => $lead->id,
            'follow_up_date' => $data['follow_up_date'] ?? null,
            'note' => $data['follow_up_note'] ?? null,
            'lead_status' => $data['lead_status'] ?? $lead->lead_status,
            'assigned_to' => $data['assigned_to'] ?? $lead->assigned_to,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'follow_up_type')) {
            $type = strtolower(trim((string) ($data['follow_up_type'] ?? '')));
            $row['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
        }

        if (Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_link')) {
            $row['meeting_link'] = $data['meeting_link'] ?? null;
        }

        DB::connection('pgsql_crm')->table('lead_followups')->insert($row);
    }

    /** Keep meeting_link only when type is meeting; normalize empty → null. */
    protected function normalizeMeetingLink(array $data): array
    {
        $type = strtolower(trim((string) ($data['follow_up_type'] ?? '')));
        $link = trim((string) ($data['meeting_link'] ?? ''));
        if ($type !== 'meeting' || $link === '') {
            $data['meeting_link'] = null;
        } else {
            $data['meeting_link'] = $link;
        }

        return $data;
    }

    protected function entriesFor(Lead $lead)
    {
        return DB::connection('pgsql_crm')
            ->table('lead_followups')
            ->where('lead_id', $lead->id)
            ->orderByDesc('id')
            ->get()
            ->map(function ($row) {
                // Keep stdClass for Blade ($row->follow_up_date); format for display
                $row->follow_up_date = $this->formatFollowUpDate($row->follow_up_date ?? null);
                $row->created_at = $this->formatFollowUpDate($row->created_at ?? null);

                return $row;
            })
            ->values();
    }

    /** Trim ISO → short date + time, e.g. "23 Nov 2026 12:00 AM". */
    protected function formatFollowUpDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $dt = $value instanceof Carbon ? $value->copy() : Carbon::parse($value);

            return $dt->timezone($this->followUpTimezone())->format('d M Y g:i A');
        } catch (\Throwable $e) {
            if (!is_string($value)) {
                return null;
            }
            // Strip T / ms / Z → "2026-11-22 18:30"
            $clean = preg_replace('/\.\d+/', '', str_replace('T', ' ', rtrim($value, 'Z'))) ?? $value;

            return trim(substr($clean, 0, 16));
        }
    }

    protected function followUpTimezone(): string
    {
        return (string) (config('app.timezone') ?: 'Asia/Kolkata');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function followUpDayBounds(): array
    {
        $tz = $this->followUpTimezone();
        $start = Carbon::now($tz)->startOfDay();
        $end = Carbon::now($tz)->endOfDay();

        return [$start, $end];
    }

    protected function resolveFollowUpAssigneeLabel($assigned): ?string
    {
        $raw = trim((string) ($assigned ?? ''));
        if ($raw === '') {
            return null;
        }
        if (ctype_digit($raw)) {
            $name = CrmUser::query()->where('id', (int) $raw)->value('name');

            return $name ? trim((string) $name) : ('Employee #' . $raw);
        }

        return $raw;
    }

    protected function assignees()
    {
        return $this->filterAssignees();
    }

    /** Employees for follow-up list filters. SM → team only. */
    protected function filterAssignees()
    {
        try {
            $user = $this->crmUser();
            if ($user && $this->crmSeesTeam($user) && !$this->crmSeesAll($user)) {
                return $user->teamMemberUsers()
                    ->pluck('name')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values();
            }
            if ($user && !$this->crmSeesAll($user)) {
                return collect([trim((string) $user->name)])->filter()->values();
            }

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
            $this->ensureFollowUpTypeColumns();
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
                    follow_up_type varchar(20) NULL,
                    created_at timestamp NULL,
                    updated_at timestamp NULL
                )
            ");
        } catch (\Throwable $e) {
            // table may already exist
        }

        $this->ensureFollowUpTypeColumns();
    }

    /** Add follow_up_type (call|meeting) + meeting_link on leads + lead_followups. */
    protected function ensureFollowUpTypeColumns(): void
    {
        foreach (['leads', 'lead_followups'] as $table) {
            try {
                if (Schema::connection('pgsql_crm')->hasTable($table)
                    && !Schema::connection('pgsql_crm')->hasColumn($table, 'follow_up_type')) {
                    DB::connection('pgsql_crm')->statement(
                        "ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS follow_up_type varchar(20) NULL"
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }

            try {
                if (Schema::connection('pgsql_crm')->hasTable($table)
                    && !Schema::connection('pgsql_crm')->hasColumn($table, 'meeting_link')) {
                    DB::connection('pgsql_crm')->statement(
                        "ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS meeting_link varchar(500) NULL"
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }
}
