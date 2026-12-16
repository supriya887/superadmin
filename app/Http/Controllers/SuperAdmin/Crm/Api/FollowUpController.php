<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\FollowUpController as WebFollowUpController;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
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
        if (!$request->filled('assigned_to') && $request->filled('employee_name')) {
            $request->merge(['assigned_to' => $request->input('employee_name')]);
        }
        // Employee API key uses underscore (kapil_maurya); also accepts spaced name / id
        if ($request->filled('assigned_to')) {
            $resolvedEmployee = $this->resolveEmployeeFilterValue($request->input('assigned_to'));
            if ($resolvedEmployee !== null) {
                $request->merge(['assigned_to' => $resolvedEmployee]);
            }
        }
        if (!$request->filled('status') && $request->filled('lead_status')) {
            $request->merge(['status' => $request->input('lead_status')]);
        }
        // API key: quote_send (also accepts spaces / quotation_send / Quote Send)
        if ($request->filled('status') && $this->isQuoteSendStatus($request->input('status'))) {
            $request->merge(['status' => 'Quote Send']);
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

        $employees = $this->followUpEmployeeFilterOptions($data['employees'] ?? []);

        $statusLabels = array_values($data['leadStatuses'] ?? [
            'New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing',
        ]);
        $statuses = array_map(function ($label) {
            $label = (string) $label;
            if ($this->isQuoteSendStatus($label)) {
                return ['value' => 'quote_send', 'label' => 'Quote Send'];
            }

            return [
                'value' => strtolower(str_replace(' ', '_', trim($label))),
                'label' => $label,
            ];
        }, $statusLabels);
        // Keep a single Quote Send option even if DB has Quote Sent / Quotation Sent
        $statuses = collect($statuses)
            ->unique(fn ($row) => $row['value'])
            ->values()
            ->all();

        $filterTabs = [
            ['value' => '', 'label' => 'All Follow-Ups'],
            ['value' => 'overdue', 'label' => 'Overdue'],
            ['value' => 'today', 'label' => 'Today'],
            ['value' => 'upcoming', 'label' => 'Upcoming'],
            ['value' => 'call', 'label' => 'Calls'],
            ['value' => 'meeting', 'label' => 'Meeting'],
        ];

        $appliedFilter = $request->input('filter') ?: null;
        $appliedStatusRaw = $request->input('status') ?: null;
        $quoteSendSelected = $this->isQuoteSendStatus($appliedStatusRaw);
        $appliedStatus = $quoteSendSelected
            ? 'quote_send'
            : ($appliedStatusRaw ? strtolower(str_replace(' ', '_', trim((string) $appliedStatusRaw))) : null);

        $appliedEmployeeName = $request->input('assigned_to') ?: null;
        $appliedEmployeeKey = $appliedEmployeeName
            ? $this->employeeFilterKey($appliedEmployeeName)
            : null;

        $applied = [
            'filter' => $appliedFilter,
            'from' => $request->input('from') ?: null,
            'to' => $request->input('to') ?: null,
            'status' => $appliedStatus,
            'lead_status' => $appliedStatus,
            'search' => $request->input('search') ?: null,
            'name' => $request->input('search') ?: null,
            'employee' => $appliedEmployeeKey,
            'employee_name' => $appliedEmployeeKey,
            'assigned_to' => $appliedEmployeeKey,
            'page_no' => $request->filled('page_no') || $request->filled('item_per_page')
                ? (int) $request->input('page', $leads->currentPage())
                : null,
            'item_per_page' => $request->filled('page_no') || $request->filled('item_per_page')
                ? (int) $request->input('per_page', $leads->perPage())
                : null,
        ];

        $followups = collect($leads->items())
            ->map(fn ($lead) => $this->formatFollowUpLeadRow($lead))
            ->values();

        if ($quoteSendSelected) {
            $followups = $this->attachQuotationSendKeys($followups);
        }

        return response()->json([
            'success' => true,
            'message' => 'Follow-ups fetched successfully.',
            'data' => [
                'followups' => $followups->all(),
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
                            'options' => $statuses,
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
                            'aliases' => ['employee', 'employee_name'],
                            'options' => array_map(fn ($e) => [
                                'value' => $e['value'],
                                'label' => $e['name'],
                                'employee_name' => $e['name'],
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
                        'status' => 'underscore key (alias: lead_status). Use quote_send for Quote Send (also accepts quote send / quotation_send)',
                        'search' => 'name / company / email / mobile (alias: name)',
                        'assigned_to' => 'underscore key e.g. kapil_maurya (aliases: employee, employee_name; also accepts spaced name / id)',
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

        $leadRow = $this->formatFollowUpLeadRow($data['lead'] ?? $lead);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up fetched successfully.',
            'data' => [
                'lead' => $leadRow,
                'history' => $history,
                'assignees' => $data['assignees'],
                'statuses' => ['New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing'],
                'follow_up_types' => [
                    ['value' => 'call', 'label' => 'Call'],
                    ['value' => 'meeting', 'label' => 'Meeting'],
                ],
                'share_meeting' => [
                    'url' => url('/api/crm/followups/' . $lead->id . '/share-meeting'),
                    'options_url' => url('/api/crm/followups/' . $lead->id . '/share-meeting'),
                    'meeting_link' => $leadRow['meeting_link'] ?? null,
                    'primary_email' => strtolower(trim((string) ($lead->email ?? ''))) ?: null,
                    'meeting_shared' => (bool) ($leadRow['meeting_shared'] ?? false),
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
     * GET /api/crm/followups/{lead}/share-meeting
     * Prefill for share popup: locked lead email, meeting link, suggestions.
     */
    public function shareMeetingOptions(Request $request, Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $this->ensureFollowUpTypeColumns();
        $this->ensureMeetingSharedColumns();

        $link = $this->resolveMeetingLink($lead, $request->input('meeting_link'));
        $primary = strtolower(trim((string) ($lead->email ?? '')));
        $primaryValid = $primary !== '' && filter_var($primary, FILTER_VALIDATE_EMAIL);

        $sharedEmails = $lead->meeting_shared_emails ?? [];
        if (!is_array($sharedEmails)) {
            $sharedEmails = [];
        }

        return response()->json([
            'success' => true,
            'message' => 'Share meeting options fetched.',
            'data' => [
                'lead_id' => (int) $lead->id,
                'meeting_link' => $link !== '' ? $link : null,
                'primary_email' => $primaryValid ? $primary : null,
                'primary_locked' => true,
                'meeting_shared' => !empty($lead->meeting_shared_at) || $sharedEmails !== [],
                'meeting_shared_at' => $this->formatFollowUpDate($lead->meeting_shared_at ?? null),
                'meeting_shared_emails' => array_values(array_map(
                    fn ($email) => strtolower(trim((string) $email)),
                    $sharedEmails
                )),
                'suggestions' => $this->meetingEmailSuggestions($primaryValid ? $primary : null),
                'params' => [
                    'emails' => 'extra recipients (string or array); lead email is always included and locked',
                    'meeting_link' => 'optional override URL',
                ],
            ],
        ]);
    }

    /**
     * POST /api/crm/followups/{lead}/share-meeting
     * Body: { "emails": "a@x.com,b@y.com" | ["a@x.com"], "meeting_link": "https://..." }
     * Lead email is always sent and cannot be omitted.
     */
    public function shareMeeting(Request $request, Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $this->ensureFollowUpTypeColumns();
        $this->ensureMeetingSharedColumns();

        if (is_array($request->input('emails'))) {
            $request->merge([
                'emails' => implode(',', array_map(
                    fn ($email) => trim((string) $email),
                    $request->input('emails')
                )),
            ]);
        }

        $data = $request->validate([
            'emails' => 'nullable|string',
            'meeting_link' => 'nullable|string|max:500',
        ]);

        $link = $this->resolveMeetingLink($lead, $data['meeting_link'] ?? null);
        if ($link === '' || !filter_var($link, FILTER_VALIDATE_URL)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid meeting link found for this follow-up.',
                'data' => null,
            ], 422);
        }

        $primary = strtolower(trim((string) ($lead->email ?? '')));
        if ($primary === '' || !filter_var($primary, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'This lead has no valid email address.',
                'data' => null,
            ], 422);
        }

        $extra = collect(preg_split('/[\s,;]+/', (string) ($data['emails'] ?? '')) ?: [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->reject(fn ($email) => $email === $primary)
            ->unique()
            ->values();

        $emails = collect([$primary])->merge($extra)->unique()->values();

        $note = trim((string) ($lead->follow_up_note ?? ''));
        $host = $this->crmUser();
        $hostName = trim((string) optional($host)->name);
        $hostEmail = strtolower(trim((string) optional($host)->email));

        $this->configureCrmSmtp(false, false);
        $batch = $this->dispatchMeetingMails($lead, $emails, $link, $note, $hostName, $hostEmail);
        $sent = count($batch['sent_ok']);
        $failed = $batch['failed'];
        $lastError = $batch['last_error'];

        if ($sent === 0 && $this->isSmtpTimeoutMessage($lastError)) {
            $this->configureCrmSmtp(false, true);
            $batch = $this->dispatchMeetingMails($lead, $emails, $link, $note, $hostName, $hostEmail);
            $sent = count($batch['sent_ok']);
            $failed = $batch['failed'];
            $lastError = $batch['last_error'];
        }

        if ($sent === 0) {
            $hint = $lastError ?: 'Check MAIL_HOST / MAIL_PORT / credentials and laravel.log.';
            if ($this->isSmtpTimeoutMessage($hint)) {
                $hint = 'SMTP timed out connecting to ' . (string) config('mail.mailers.smtp.host')
                    . ':' . (string) config('mail.mailers.smtp.port')
                    . '. Check MAIL_HOST, MAIL_PORT, firewall, and MAIL_TIMEOUT.';
            }

            return response()->json([
                'success' => false,
                'message' => 'Could not send meeting invite. ' . $hint,
                'data' => [
                    'failed' => $failed,
                    'sent' => [],
                ],
            ], 502);
        }

        $this->markMeetingShared($lead, $emails->all(), $link);
        $lead->refresh();

        $msg = 'Meeting invite shared with ' . $sent . ' recipient' . ($sent === 1 ? '' : 's') . '.';
        if ($failed !== []) {
            $msg .= ' Failed: ' . implode(', ', $failed) . '.';
        }

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data' => [
                'sent' => $batch['sent_ok'],
                'failed' => $failed,
                'meeting_link' => $link,
                'lead' => $this->formatFollowUpLeadRow($lead),
            ],
        ]);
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

    /** Resolve meeting URL from request, lead, or latest history row. */
    protected function resolveMeetingLink(Lead $lead, $override = null): string
    {
        $link = trim((string) ($override ?? ''));
        if ($link === '') {
            $link = trim((string) ($lead->meeting_link ?? ''));
        }
        if ($link === '') {
            $latest = $this->entriesFor($lead)->first();
            $link = trim((string) optional($latest)->meeting_link);
        }

        return $link;
    }

    /** Email chip suggestions (leads + CRM users), excluding locked primary. */
    protected function meetingEmailSuggestions(?string $excludeEmail = null): array
    {
        $exclude = strtolower(trim((string) $excludeEmail));
        $rows = collect();

        try {
            $leads = Lead::query()
                ->orderBy('name')
                ->limit(300)
                ->get(['name', 'email', 'company_name'])
                ->filter(fn ($row) => filled($row->email));

            foreach ($leads as $row) {
                $email = strtolower(trim((string) $row->email));
                if ($email === '' || ($exclude !== '' && $email === $exclude)) {
                    continue;
                }
                $rows->push([
                    'email' => $email,
                    'name' => $row->name ?: $row->company_name,
                    'meta' => $row->company_name,
                ]);
            }

            $team = CrmUser::query()
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->orderBy('name')
                ->get(['name', 'email', 'role', 'status']);

            foreach ($team as $member) {
                if (filled($member->status) && strtolower((string) $member->status) === 'inactive') {
                    continue;
                }
                $email = strtolower(trim((string) $member->email));
                if ($email === '' || ($exclude !== '' && $email === $exclude)) {
                    continue;
                }
                if ($rows->contains(fn ($row) => $row['email'] === $email)) {
                    continue;
                }
                $rows->push([
                    'email' => $email,
                    'name' => $member->name ?: $email,
                    'meta' => ucfirst(str_replace('_', ' ', (string) $member->role)),
                ]);
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $rows->unique('email')->values()->all();
    }

    /** API row: trim ISO dates → short date + time. */
    protected function formatFollowUpLeadRow($lead): array
    {
        $row = $lead instanceof Lead ? $lead->toArray() : (array) $lead;
        $row['follow_up_date'] = $this->formatFollowUpDate($row['follow_up_date'] ?? ($lead->follow_up_date ?? null));
        $row['follow_up_label'] = $row['follow_up_date'];
        $note = trim((string) ($row['follow_up_note'] ?? ($lead->follow_up_note ?? '')));
        $row['follow_up_note'] = $note !== '' ? $note : null;
        $row['note'] = $row['follow_up_note'];
        $type = strtolower(trim((string) ($row['follow_up_type'] ?? ($lead->follow_up_type ?? ''))));
        $row['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
        $row['follow_up_type_label'] = $row['follow_up_type'] === 'meeting'
            ? 'Meeting'
            : ($row['follow_up_type'] === 'call' ? 'Call' : null);
        $row['meeting_link'] = $row['follow_up_type'] === 'meeting'
            ? (trim((string) ($row['meeting_link'] ?? ($lead->meeting_link ?? ''))) ?: null)
            : null;

        $sharedEmails = $row['meeting_shared_emails'] ?? ($lead->meeting_shared_emails ?? []);
        if (!is_array($sharedEmails)) {
            $sharedEmails = [];
        }
        $row['meeting_shared_emails'] = array_values(array_map(
            fn ($email) => strtolower(trim((string) $email)),
            $sharedEmails
        ));
        $row['meeting_shared_at'] = $this->formatFollowUpDate(
            $row['meeting_shared_at'] ?? ($lead->meeting_shared_at ?? null)
        );
        $row['meeting_shared'] = !empty($row['meeting_shared_at']) || $row['meeting_shared_emails'] !== [];

        $employeeName = $this->resolveFollowUpAssigneeLabel($row['assigned_to'] ?? ($lead->assigned_to ?? null));
        $row['assigned_to'] = $employeeName ? $this->employeeFilterKey($employeeName) : null;
        $row['employee_name'] = $employeeName;
        $row['employee'] = $employeeName ? $this->employeeFilterKey($employeeName) : null;
        $row['employee_name_label'] = $employeeName;

        $statusRaw = trim((string) ($row['lead_status'] ?? ($lead->lead_status ?? '')));
        if ($this->isQuoteSendStatus($statusRaw)) {
            $row['lead_status'] = 'Quote Send';
            $row['lead_status_key'] = 'quote_send';
            $row['lead_status_label'] = 'Quote Send';
        } else {
            $row['lead_status'] = $statusRaw !== '' ? $statusRaw : null;
            $row['lead_status_key'] = $statusRaw !== ''
                ? strtolower(str_replace(' ', '_', $statusRaw))
                : null;
            $row['lead_status_label'] = $row['lead_status'];
        }

        $row['created_at'] = $this->formatFollowUpDate($row['created_at'] ?? null);
        $row['updated_at'] = $this->formatFollowUpDate($row['updated_at'] ?? null);

        return $row;
    }

    protected function isQuoteSendStatus($status): bool
    {
        $key = strtolower(trim((string) $status));
        $key = str_replace(['-', ' '], '_', $key);

        return in_array($key, [
            'quote_send',
            'quote_sent',
            'quotation_send',
            'quotation_sent',
        ], true);
    }

    /** Underscore key for employee filter (Kapil Maurya → kapil_maurya). */
    protected function employeeFilterKey(?string $name): string
    {
        $key = strtolower(trim((string) $name));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
        $key = trim($key, '_');

        return $key;
    }

    /**
     * Resolve filter value (kapil_maurya / "Kapil Maurya" / id) → real employee name for query.
     */
    protected function resolveEmployeeFilterValue($raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            $name = CrmUser::query()->where('id', (int) $value)->value('name');

            return $name ? trim((string) $name) : $value;
        }

        $users = CrmUser::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->get(['id', 'name']);

        $exact = $users->first(
            fn ($u) => strcasecmp(trim((string) $u->name), $value) === 0
        );
        if ($exact) {
            return trim((string) $exact->name);
        }

        $want = $this->employeeFilterKey($value);
        $byKey = $users->first(
            fn ($u) => $this->employeeFilterKey((string) $u->name) === $want
        );

        return $byKey ? trim((string) $byKey->name) : $value;
    }

    /** Employee filter options: underscore value + spaced label. */
    protected function followUpEmployeeFilterOptions($raw): array
    {
        $names = collect($raw)
            ->map(function ($employee) {
                if (is_object($employee)) {
                    return trim((string) ($employee->name ?? ''));
                }
                if (is_array($employee)) {
                    return trim((string) ($employee['name'] ?? ''));
                }

                return trim((string) $employee);
            })
            ->filter()
            ->unique(fn ($name) => strtolower($name))
            ->values();

        if ($names->isEmpty()) {
            return [];
        }

        $users = CrmUser::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->get(['id', 'name']);

        $byName = $users->keyBy(fn ($u) => strtolower(trim((string) $u->name)));

        return $names->map(function ($name) use ($byName) {
            $match = $byName->get(strtolower($name));
            $key = $this->employeeFilterKey($name);

            return [
                'id' => $match ? (int) $match->id : null,
                'value' => $key,
                'name' => $name,
                'employee_name' => $name,
                'label' => $name,
            ];
        })->values()->all();
    }

    /**
     * When status filter is Quote Send, attach latest quotation keys on each row.
     *
     * @param  \Illuminate\Support\Collection<int, array>  $followups
     * @return \Illuminate\Support\Collection<int, array>
     */
    protected function attachQuotationSendKeys($followups)
    {
        $leadIds = $followups->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($leadIds->isEmpty()) {
            return $followups->map(function (array $row) {
                $row['quotation'] = null;
                $row['quotation_id'] = null;
                $row['quotation_no'] = null;
                $row['quotation_status'] = null;
                $row['quotation_status_label'] = null;
                $row['quotation_sent_at'] = null;
                $row['quotation_total_amount'] = null;

                return $row;
            });
        }

        $latestByLead = Quotation::query()
            ->whereIn('lead_id', $leadIds->all())
            ->orderByDesc('id')
            ->get([
                'id',
                'lead_id',
                'quotation_no',
                'quotation_status',
                'discount_status',
                'total_amount',
                'sent_at',
                'plan_name',
                'domain_name',
                'assigned_to',
            ])
            ->groupBy('lead_id')
            ->map(fn ($group) => $group->first());

        return $followups->map(function (array $row) use ($latestByLead) {
            $quote = $latestByLead->get((int) ($row['id'] ?? 0));
            if (!$quote) {
                $row['quotation'] = null;
                $row['quotation_id'] = null;
                $row['quotation_no'] = null;
                $row['quotation_status'] = null;
                $row['quotation_status_label'] = null;
                $row['quotation_sent_at'] = null;
                $row['quotation_total_amount'] = null;

                return $row;
            }

            $status = strtolower(trim((string) ($quote->quotation_status ?? '')));
            $statusLabel = $status !== '' ? ucwords(str_replace('_', ' ', $status)) : null;
            $sentAt = $this->formatFollowUpDate($quote->sent_at ?? null);

            $payload = [
                'id' => (int) $quote->id,
                'quotation_no' => $quote->quotation_no,
                'quotation_status' => $status !== '' ? $status : null,
                'quotation_status_label' => $statusLabel,
                'discount_status' => $quote->discount_status,
                'total_amount' => $quote->total_amount,
                'sent_at' => $sentAt,
                'plan_name' => $quote->plan_name,
                'domain_name' => $quote->domain_name,
                'assigned_to' => $this->resolveFollowUpAssigneeLabel($quote->assigned_to),
                'employee_name' => $this->resolveFollowUpAssigneeLabel($quote->assigned_to),
            ];

            $row['quotation'] = $payload;
            $row['quotation_id'] = $payload['id'];
            $row['quotation_no'] = $payload['quotation_no'];
            $row['quotation_status'] = $payload['quotation_status'];
            $row['quotation_status_label'] = $payload['quotation_status_label'];
            $row['quotation_sent_at'] = $payload['sent_at'];
            $row['quotation_total_amount'] = $payload['total_amount'];

            return $row;
        });
    }
}
