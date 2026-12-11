<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\FollowUpController as WebFollowUpController;
use App\Models\CrmUser;
use App\Models\Lead;
use Illuminate\Http\Request;

class FollowUpController extends WebFollowUpController
{
    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);

        // Filter aliases used by React / Postman
        if (!$request->filled('search') && $request->filled('name')) {
            $request->merge(['search' => $request->input('name')]);
        }
        if (!$request->filled('assigned_to') && $request->filled('employee')) {
            $request->merge(['assigned_to' => $request->input('employee')]);
        }
        if (!$request->filled('status') && $request->filled('lead_status')) {
            $request->merge(['status' => $request->input('lead_status')]);
        }

        $bucket = strtolower(trim((string) $request->input('filter', '')));
        if ($bucket !== '' && !in_array($bucket, ['all', 'overdue', 'today', 'upcoming', 'call', 'meeting'], true)) {
            $bucket = match ($bucket) {
                'due', 'past', 'late' => 'overdue',
                'todays', 'today\'s' => 'today',
                'next', 'future' => 'upcoming',
                'calls', 'phone' => 'call',
                'meetings', 'meet' => 'meeting',
                default => $bucket,
            };
            $request->merge(['filter' => $bucket === 'all' ? null : $bucket]);
        } elseif ($bucket === 'all') {
            $request->merge(['filter' => null]);
        }

        if (!$request->filled('page_no') && !$request->filled('item_per_page')) {
            $request->attributes->set('followups_show_all', true);
        } else {
            $request->merge([
                'page' => max(1, (int) $request->input('page_no', 1)),
                'per_page' => max(1, min((int) $request->input('item_per_page', 10), 100)),
            ]);
        }

        $data = parent::index($request)->getData();
        $leads = $data['leads'];

        $employees = collect($data['employees'] ?? [])
            ->map(function ($employee) {
                if (is_object($employee)) {
                    return [
                        'id' => $employee->id ?? null,
                        'name' => $employee->name ?? (string) $employee,
                    ];
                }

                return [
                    'id' => null,
                    'name' => (string) $employee,
                ];
            })
            ->values()
            ->all();

        $statuses = array_values($data['leadStatuses'] ?? [
            'New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing',
        ]);

        $filterTabs = [
            ['value' => '', 'label' => 'All Follow-Ups'],
            ['value' => 'overdue', 'label' => 'Overdue'],
            ['value' => 'today', 'label' => 'Today'],
            ['value' => 'upcoming', 'label' => 'Upcoming'],
            ['value' => 'call', 'label' => 'Calls'],
            ['value' => 'meeting', 'label' => 'Meeting'],
        ];

        $appliedFilter = $request->input('filter') ?: null;

        $applied = [
            'filter' => $appliedFilter,
            'from' => $request->input('from') ?: null,
            'to' => $request->input('to') ?: null,
            'status' => $request->input('status') ?: null,
            'lead_status' => $request->input('status') ?: null,
            'search' => $request->input('search') ?: null,
            'name' => $request->input('search') ?: null,
            'employee' => $request->input('assigned_to') ?: null,
            'assigned_to' => $request->input('assigned_to') ?: null,
            'page_no' => $request->filled('page_no') || $request->filled('item_per_page')
                ? (int) $request->input('page', $leads->currentPage())
                : null,
            'item_per_page' => $request->filled('page_no') || $request->filled('item_per_page')
                ? (int) $request->input('per_page', $leads->perPage())
                : null,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Follow-ups fetched successfully.',
            'data' => [
                'followups' => collect($leads->items())
                    ->map(fn ($lead) => $this->formatFollowUpLeadRow($lead))
                    ->values()
                    ->all(),
                'pagination' => [
                    'page_no' => $leads->currentPage(),
                    'item_per_page' => $leads->perPage(),
                    'current_page' => $leads->currentPage(),
                    'last_page' => $leads->lastPage(),
                    'per_page' => $leads->perPage(),
                    'total' => $leads->total(),
                    'from' => $leads->firstItem(),
                    'to' => $leads->lastItem(),
                ],
                'employees' => $employees,
                'filters' => [
                    'applied' => $applied,
                    'inputs' => [
                        [
                            'key' => 'filter',
                            'label' => 'Follow-up Tab',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => $filterTabs,
                            'value' => $applied['filter'] ?? '',
                        ],
                        [
                            'key' => 'from',
                            'label' => 'From Date',
                            'type' => 'date',
                            'aliases' => [],
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['from'],
                        ],
                        [
                            'key' => 'to',
                            'label' => 'To Date',
                            'type' => 'date',
                            'aliases' => [],
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['to'],
                        ],
                        [
                            'key' => 'status',
                            'label' => 'Lead Status',
                            'type' => 'select',
                            'aliases' => ['lead_status'],
                            'options' => array_map(fn ($s) => ['value' => $s, 'label' => $s], $statuses),
                            'value' => $applied['status'],
                        ],
                        [
                            'key' => 'search',
                            'label' => 'Search',
                            'type' => 'text',
                            'aliases' => ['name'],
                            'placeholder' => 'Name / company / email / mobile',
                            'value' => $applied['search'],
                        ],
                        [
                            'key' => 'assigned_to',
                            'label' => 'Employee',
                            'type' => 'select',
                            'aliases' => ['employee'],
                            'options' => array_map(fn ($e) => [
                                'value' => $e['name'],
                                'label' => $e['name'],
                                'id' => $e['id'],
                            ], $employees),
                            'value' => $applied['assigned_to'],
                        ],
                        [
                            'key' => 'page_no',
                            'label' => 'Page',
                            'type' => 'number',
                            'aliases' => ['page'],
                            'value' => $applied['page_no'],
                        ],
                        [
                            'key' => 'item_per_page',
                            'label' => 'Items Per Page',
                            'type' => 'number',
                            'aliases' => ['per_page'],
                            'value' => $applied['item_per_page'],
                        ],
                    ],
                    'tabs' => $filterTabs,
                    'list' => ['all', 'overdue', 'today', 'upcoming', 'call', 'meeting'],
                    'statuses' => $statuses,
                    'follow_up_types' => [
                        ['value' => 'call', 'label' => 'Call'],
                        ['value' => 'meeting', 'label' => 'Meeting'],
                    ],
                    'employees' => $employees,
                    'params' => [
                        'filter' => 'all | overdue | today | upcoming | call | meeting (empty = all)',
                        'from' => 'YYYY-MM-DD (follow_up_date)',
                        'to' => 'YYYY-MM-DD (follow_up_date)',
                        'status' => 'lead status name (alias: lead_status)',
                        'search' => 'name / company / email / mobile (alias: name)',
                        'assigned_to' => 'employee name (alias: employee)',
                        'page_no' => 'page number (omit with item_per_page to return all)',
                        'item_per_page' => '1-100',
                    ],
                ],
            ],
        ]);
    }

    public function poll(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $payload = parent::poll($request)->getData(true);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up notifications fetched.',
            'data' => $payload,
        ]);
    }

    public function show(Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $data = parent::show($lead)->getData();

        $history = collect($data['followups'] ?? [])->map(function ($row) {
            $item = (array) (is_object($row) ? (array) $row : $row);
            $type = strtolower(trim((string) ($item['follow_up_type'] ?? $row->follow_up_type ?? '')));
            $item['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
            $item['follow_up_type_label'] = $item['follow_up_type'] === 'meeting'
                ? 'Meeting'
                : ($item['follow_up_type'] === 'call' ? 'Call' : null);
            $link = trim((string) ($item['meeting_link'] ?? $row->meeting_link ?? ''));
            $item['meeting_link'] = ($item['follow_up_type'] === 'meeting' && $link !== '') ? $link : null;

            return $item;
        })->values()->all();

        return response()->json([
            'success' => true,
            'message' => 'Follow-up fetched successfully.',
            'data' => [
                'lead' => $this->formatFollowUpLeadRow($data['lead'] ?? $lead),
                'history' => $history,
                'assignees' => $data['assignees'],
                'statuses' => ['New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing'],
                'follow_up_types' => [
                    ['value' => 'call', 'label' => 'Call'],
                    ['value' => 'meeting', 'label' => 'Meeting'],
                ],
            ],
        ]);
    }

    public function store(Request $request, Lead $lead)
    {
        $request->validate([
            'follow_up_type' => 'nullable|string|in:call,meeting',
            'meeting_link' => 'nullable|string|max:500',
        ]);

        parent::store($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up added.',
            'data' => [
                'lead' => $this->formatFollowUpLeadRow($lead->refresh()),
                'history' => $this->entriesFor($lead),
            ],
        ], 201);
    }

    /**
     * GET /api/crm/followups/assign-options
     * Employees for bulk assign (team-scoped for SM).
     */
    public function assignOptions(Request $request)
    {
        $this->applyOwnDataFilter($request);

        $names = $this->filterAssignees();
        $employees = CrmUser::query()
            ->whereIn('name', $names->all())
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereIn('status', ['active', 'Active', '1', 1]);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // If name-only filter list (no CrmUser rows), still return names
        if ($employees->isEmpty() && $names->isNotEmpty()) {
            $employees = $names->map(fn ($name) => (object) [
                'id' => null,
                'name' => $name,
                'email' => null,
            ]);
        }

        $counts = Lead::query()
            ->whereNotNull('follow_up_date')
            ->selectRaw('assigned_to, count(*) as total')
            ->whereNotNull('assigned_to')
            ->where('assigned_to', '!=', '')
            ->groupBy('assigned_to')
            ->pluck('total', 'assigned_to');

        $items = collect($employees)->map(function ($emp) use ($counts) {
            $name = (string) ($emp->name ?? '');
            $byName = (int) ($counts[$name] ?? 0);
            $byId = isset($emp->id) ? (int) ($counts[(string) $emp->id] ?? 0) : 0;

            return [
                'id' => isset($emp->id) ? (int) $emp->id : null,
                'name' => $name,
                'email' => $emp->email ?? null,
                'followup_count' => $byName + $byId,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Assign employee options fetched.',
            'data' => [
                'employees' => $items,
                'params' => [
                    'assigned_to' => 'employee name (alias: employee)',
                    'lead_ids' => 'array of lead ids (aliases: followup_ids, ids)',
                ],
            ],
        ]);
    }

    /**
     * POST /api/crm/followups/assign
     * Body: { "lead_ids": [1,2], "assigned_to": "Janvi Singh" }
     */
    public function bulkAssign(Request $request)
    {
        $this->applyOwnDataFilter($request);

        if (!$request->filled('assigned_to') && $request->filled('employee')) {
            $request->merge(['assigned_to' => $request->input('employee')]);
        }

        $ids = $this->normalizeFollowUpLeadIds($request);
        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one follow-up. Pass lead_ids as array.',
                'data' => null,
            ], 422);
        }

        $assignedTo = trim((string) $request->input('assigned_to', ''));
        if ($assignedTo === '') {
            return response()->json([
                'success' => false,
                'message' => 'assigned_to is required (employee name).',
                'data' => null,
            ], 422);
        }

        $query = $this->scopedFollowUpLeadsQuery($request, $ids);
        $allowedIds = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($allowedIds === []) {
            return response()->json([
                'success' => false,
                'message' => 'No accessible follow-ups found for the given ids.',
                'data' => null,
            ], 422);
        }

        $updated = Lead::whereIn('id', $allowedIds)->update([
            'assigned_to' => $assignedTo,
        ]);

        $leads = Lead::whereIn('id', $allowedIds)->orderBy('id')->get()
            ->map(fn ($lead) => $this->formatFollowUpLeadRow($lead))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => $updated . ' follow-up(s) assigned to ' . $assignedTo . '.',
            'data' => [
                'assigned_to' => $assignedTo,
                'updated' => $updated,
                'lead_ids' => $allowedIds,
                'followups' => $leads,
            ],
        ]);
    }

    /**
     * GET|POST /api/crm/followups/download
     * Success → CSV (text/csv). Error → JSON 422.
     */
    public function bulkDownload(Request $request)
    {
        $this->applyOwnDataFilter($request);

        $ids = $this->normalizeFollowUpLeadIds($request);
        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one follow-up. Pass lead_ids as array.',
                'data' => null,
            ], 422);
        }

        $leads = $this->scopedFollowUpLeadsQuery($request, $ids)
            ->orderBy('id')
            ->get();

        if ($leads->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No accessible follow-ups found for the given ids.',
                'data' => null,
            ], 422);
        }

        $filename = 'followups-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($leads) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID', 'Company', 'Name', 'Designation', 'Email', 'Mobile',
                'Status', 'Source', 'Assigned To', 'Follow Up Date', 'Follow Up Note', 'Created',
            ]);
            foreach ($leads as $lead) {
                $followAt = $lead->follow_up_date
                    ? \Carbon\Carbon::parse($lead->follow_up_date)->format('Y-m-d H:i')
                    : '';
                $createdAt = $lead->created_at
                    ? \Carbon\Carbon::parse($lead->created_at)->format('Y-m-d H:i')
                    : '';
                fputcsv($out, [
                    $lead->id,
                    $lead->company_name,
                    $lead->name,
                    $lead->designation,
                    $lead->email,
                    $lead->mobile,
                    $lead->lead_status,
                    $lead->lead_source,
                    $lead->assigned_to,
                    $followAt,
                    $lead->follow_up_note ?? '',
                    $createdAt,
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * POST /api/crm/followups/delete
     * Body: { "lead_ids": [1,2] }
     */
    public function bulkDelete(Request $request)
    {
        $this->applyOwnDataFilter($request);

        $ids = $this->normalizeFollowUpLeadIds($request);
        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one follow-up. Pass lead_ids as array.',
                'data' => null,
            ], 422);
        }

        $allowedIds = $this->scopedFollowUpLeadsQuery($request, $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($allowedIds === []) {
            return response()->json([
                'success' => false,
                'message' => 'No accessible follow-ups found for the given ids.',
                'data' => null,
            ], 422);
        }

        $count = Lead::whereIn('id', $allowedIds)->count();
        Lead::whereIn('id', $allowedIds)->delete();

        return response()->json([
            'success' => true,
            'message' => $count . ' follow-up lead(s) deleted successfully.',
            'data' => [
                'deleted' => $count,
                'lead_ids' => $allowedIds,
            ],
        ]);
    }

    /** Normalize lead_ids / followup_ids / ids from JSON, form, or comma string. */
    protected function normalizeFollowUpLeadIds(Request $request): array
    {
        $raw = $request->input(
            'lead_ids',
            $request->input('followup_ids', $request->input('ids', []))
        );
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($raw)) {
            $raw = [$raw];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
    }

    /** Leads with follow_up_date, limited to own / team scope. */
    protected function scopedFollowUpLeadsQuery(Request $request, array $ids)
    {
        $query = Lead::query()
            ->whereIn('id', $ids)
            ->whereNotNull('follow_up_date');

        if (!$this->applyAssigneeListScope($query, $request)) {
            $user = $this->crmUser();
            if ($user && !$this->crmSeesAll($user)) {
                if ($this->crmSeesTeam($user)) {
                    $query->forTeam($user);
                } else {
                    $query->forEmployee($user);
                }
            }
        }

        return $query;
    }

    /** API row: trim ISO dates → short date + time. */
    protected function formatFollowUpLeadRow($lead): array
    {
        $row = $lead instanceof Lead ? $lead->toArray() : (array) $lead;
        $row['follow_up_date'] = $this->formatFollowUpDate($row['follow_up_date'] ?? ($lead->follow_up_date ?? null));
        $row['follow_up_label'] = $row['follow_up_date'];
        $type = strtolower(trim((string) ($row['follow_up_type'] ?? ($lead->follow_up_type ?? ''))));
        $row['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
        $row['follow_up_type_label'] = $row['follow_up_type'] === 'meeting'
            ? 'Meeting'
            : ($row['follow_up_type'] === 'call' ? 'Call' : null);
        $row['meeting_link'] = $row['follow_up_type'] === 'meeting'
            ? (trim((string) ($row['meeting_link'] ?? ($lead->meeting_link ?? ''))) ?: null)
            : null;
        $row['created_at'] = $this->formatFollowUpDate($row['created_at'] ?? null);
        $row['updated_at'] = $this->formatFollowUpDate($row['updated_at'] ?? null);

        return $row;
    }
}
