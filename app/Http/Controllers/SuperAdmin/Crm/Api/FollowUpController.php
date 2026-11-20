<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\FollowUpController as WebFollowUpController;
use App\Models\Lead;
use Illuminate\Http\Request;

class FollowUpController extends WebFollowUpController
{
    public function index(Request $request)
    {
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
        if ($bucket !== '' && !in_array($bucket, ['all', 'overdue', 'today', 'upcoming'], true)) {
            $bucket = match ($bucket) {
                'due', 'past', 'late' => 'overdue',
                'todays', 'today\'s' => 'today',
                'next', 'future' => 'upcoming',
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
                'followups' => $leads->items(),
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
                    'list' => ['all', 'overdue', 'today', 'upcoming'],
                    'statuses' => $statuses,
                    'employees' => $employees,
                    'params' => [
                        'filter' => 'all | overdue | today | upcoming (empty = all)',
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
        $payload = parent::poll($request)->getData(true);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up notifications fetched.',
            'data' => $payload,
        ]);
    }

    public function show(Lead $lead)
    {
        $data = parent::show($lead)->getData();

        return response()->json([
            'success' => true,
            'message' => 'Follow-up fetched successfully.',
            'data' => [
                'lead' => $data['lead'],
                'history' => $data['followups'],
                'assignees' => $data['assignees'],
                'statuses' => ['New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing'],
            ],
        ]);
    }

    public function store(Request $request, Lead $lead)
    {
        parent::store($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up added.',
            'data' => [
                'lead' => $lead->refresh(),
                'history' => $this->entriesFor($lead),
            ],
        ], 201);
    }
}
