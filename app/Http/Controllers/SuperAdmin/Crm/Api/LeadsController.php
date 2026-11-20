<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Models\Lead;
use App\Models\LeadContact;
use App\Models\LeadService;
use App\Models\Plan;
use App\Http\Controllers\SuperAdmin\Crm\FollowUpController;
use App\Http\Controllers\SuperAdmin\Crm\LeadsController as WebLeadsController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeadsController extends WebLeadsController
{
   
public function index(Request $request)
{
    $source = strtolower(trim((string) $request->input('source', '')));

    if (in_array($source, ['', 'all'], true)) {
        $request->merge(['source' => null]);
    } elseif (in_array($source, ['justdial', 'jd', 'just dial'], true)) {
        $request->merge(['source' => 'JustDial']);
    } elseif ($source === 'exhibition') {
        $request->merge(['source' => 'Exhibition']);
    }

    // Filter aliases used by mobile / Postman / React
    if (!$request->filled('search') && $request->filled('name')) {
        $request->merge(['search' => $request->input('name')]);
    }
    if (!$request->filled('assigned_to') && $request->filled('employee')) {
        $request->merge(['assigned_to' => $request->input('employee')]);
    }
    if (!$request->filled('status') && $request->filled('lead_status')) {
        $request->merge(['status' => $request->input('lead_status')]);
    }
    if (!$request->filled('lead_category') && $request->filled('lead_priority')) {
        $request->merge(['lead_category' => $request->input('lead_priority')]);
    }
    if (!$request->filled('source') && $request->filled('lead_source')) {
        $request->merge(['source' => $request->input('lead_source')]);
    }

    $dateType = trim((string) $request->input('date_type', ''));
    if ($dateType !== '' && !in_array($dateType, ['created', 'follow_up', 'updated'], true)) {
        $dateType = match (strtolower($dateType)) {
            'create', 'created_at', 'created date' => 'created',
            'followup', 'follow-up', 'follow_up_date', 'follow up' => 'follow_up',
            'update', 'updated_at', 'updated date' => 'updated',
            default => $dateType,
        };
        $request->merge(['date_type' => $dateType]);
    }

    if (!$request->filled('page_no') && !$request->filled('item_per_page')) {
        $request->attributes->set('leads_show_all', true);
    } else {
        $request->merge([
            'page' => max(1, (int) $request->input('page_no', 1)),
            'per_page' => max(1, min((int) $request->input('item_per_page', 10), 100)),
        ]);
    }

    $data = parent::index($request)->getData();
    $leads = $data['leads'];
    $dropdowns = $this->leadDropdowns();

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

    $statuses = array_values($data['leadStatuses'] ?? ($dropdowns['lead_status'] ?? [
        'New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing',
    ]));
    $sources = array_values($data['leadSources'] ?? ($dropdowns['lead_source'] ?? ['JustDial', 'Exhibition']));
    $priorities = array_values($data['leadPriorities'] ?? $data['leadCategories'] ?? ($dropdowns['lead_priority'] ?? []));
    $bifurcations = array_values($dropdowns['lead_bifurcation'] ?? []);

    $applied = [
        'date_type' => $request->input('date_type') ?: null,
        'from' => $request->input('from') ?: null,
        'to' => $request->input('to') ?: null,
        'status' => $request->input('status') ?: null,
        'lead_status' => $request->input('status') ?: null,
        'search' => $request->input('search') ?: null,
        'name' => $request->input('search') ?: null,
        'employee' => $request->input('assigned_to') ?: null,
        'assigned_to' => $request->input('assigned_to') ?: null,
        'source' => $request->input('source') ?: null,
        'lead_source' => $request->input('source') ?: null,
        'lead_category' => $request->input('lead_category') ?: null,
        'lead_priority' => $request->input('lead_category') ?: null,
        'lead_bifurcation' => $request->input('lead_bifurcation') ?: null,
        'page_no' => $request->filled('page_no') || $request->filled('item_per_page')
            ? (int) $request->input('page', $leads->currentPage())
            : null,
        'item_per_page' => $request->filled('page_no') || $request->filled('item_per_page')
            ? (int) $request->input('per_page', $leads->perPage())
            : null,
    ];

    return response()->json([
        'success' => true,
        'message' => 'Leads fetched successfully.',
        'data' => [
            'leads' => $leads->items(),
            'pagination' => [
                'page_no' => $leads->currentPage(),
                'item_per_page' => $leads->perPage(),
                'last_page' => $leads->lastPage(),
                'total' => $leads->total(),
                'from' => $leads->firstItem(),
                'to' => $leads->lastItem(),
            ],
            'stats' => $data['leadStats'] ?? [],
            'employees' => $employees,
            'sources' => array_values(array_unique(array_merge(['All'], $sources))),
            'options' => $dropdowns,
            'filters' => [
                'applied' => $applied,
                'inputs' => [
                    [
                        'key' => 'date_type',
                        'label' => 'Date Type',
                        'type' => 'select',
                        'aliases' => [],
                        'options' => [
                            ['value' => 'created', 'label' => 'Created Date'],
                            ['value' => 'follow_up', 'label' => 'Follow Up Date'],
                            ['value' => 'updated', 'label' => 'Updated Date'],
                        ],
                        'value' => $applied['date_type'],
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
                        'placeholder' => 'Name / company / email / mobile / GSTIN',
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
                        'key' => 'source',
                        'label' => 'Lead Source',
                        'type' => 'select',
                        'aliases' => ['lead_source'],
                        'options' => array_map(
                            fn ($s) => ['value' => $s === 'All' ? '' : $s, 'label' => $s],
                            array_values(array_unique(array_merge(['All'], $sources)))
                        ),
                        'value' => $applied['source'],
                    ],
                    [
                        'key' => 'lead_category',
                        'label' => 'Lead Priority',
                        'type' => 'select',
                        'aliases' => ['lead_priority'],
                        'options' => array_map(fn ($p) => ['value' => $p, 'label' => $p], $priorities),
                        'value' => $applied['lead_category'],
                    ],
                    [
                        'key' => 'lead_bifurcation',
                        'label' => 'Lead Bifurcation',
                        'type' => 'select',
                        'aliases' => [],
                        'options' => array_map(fn ($b) => ['value' => $b, 'label' => $b], $bifurcations),
                        'value' => $applied['lead_bifurcation'],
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
                'date_types' => [
                    ['key' => 'created', 'label' => 'Created Date'],
                    ['key' => 'follow_up', 'label' => 'Follow Up Date'],
                    ['key' => 'updated', 'label' => 'Updated Date'],
                ],
                'statuses' => $statuses,
                'sources' => array_values(array_unique(array_merge(['All'], $sources))),
                'employees' => $employees,
                'priorities' => $priorities,
                'categories' => $priorities,
                'bifurcations' => $bifurcations,
                'params' => [
                    'date_type' => 'created | follow_up | updated',
                    'from' => 'YYYY-MM-DD',
                    'to' => 'YYYY-MM-DD',
                    'status' => 'lead status name (alias: lead_status)',
                    'search' => 'name / company / email / mobile / GSTIN (alias: name)',
                    'assigned_to' => 'employee name or id (alias: employee)',
                    'source' => 'lead source name, or All / empty (alias: lead_source)',
                    'lead_category' => 'priority name (alias: lead_priority)',
                    'lead_bifurcation' => 'bifurcation name',
                    'page_no' => 'page number (omit with item_per_page to return all)',
                    'item_per_page' => '1-100',
                ],
            ],
        ],
    ]);
}


    public function create()
    {
        return response()->json([
            'success' => true,
            'message' => 'Send this body to POST /api/crm/lead-create (multipart/form-data when sending documents).',
            'data' => [
                'sample' => [
                    'customer_detail' => [
                        'salutation' => 'Mr',
                        'name' => '',
                        'designation' => '',
                        'email' => '',
                        'mobile_code' => '91',
                        'mobile' => '',
                        'company_name' => '',
                        'industry' => '',
                        'no_of_employees' => null,
                        'gstin' => '',
                        'business_type' => 'new',
                    ],
                    'address_information' => [
                        'mailing_address' => '',
                        'country' => '',
                        'state' => '',
                        'city' => '',
                        'pincode' => '',
                    ],
                    'domain' => [
                        'domain_type' => '',
                        'domain' => '',
                        'domain_period' => '',
                        'domain_rate' => null,
                        'sac' => '',
                        'domain_start' => '',
                        'domain_end' => '',
                        'domain_renewal_date' => '',
                    ],
                    'current_service_info' => [
                        [
                            'domain' => '',
                            'provider_id' => null,
                            'plan_id' => null,
                            'quantity' => 1,
                            'rate' => null,
                            'renewal_date' => '',
                        ],
                    ],
                    'our_service_plan_detail' => [
                        [
                            'provider_id' => null,
                            'plan_id' => null,
                            'quote_period' => '',
                            'sku' => '',
                            'quantity' => 1,
                            'rate' => null,
                        ],
                    ],
                    'additional_contact' => [
                        [
                            'name' => '',
                            'designation' => '',
                            'email' => '',
                            'mobile' => '',
                        ],
                    ],
                    'lead_specification' => [
                        'lead_priority' => '',
                        'lead_status' => 'New',
                        'lead_source' => '',
                        'lead_bifurcation' => '',
                        'assigned_to' => '',
                    ],
                    'follow_up_detail' => [
                        'follow_up_date' => '',
                        'follow_up_note' => '',
                    ],
                    'documents' => [],
                    'document_types' => [],
                ],
                'options' => $this->leadDropdowns(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->flattenLeadPayload($request);

        // Normalize before any uniqueness checks / insert
        if ($request->filled('email')) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }
        if ($request->filled('mobile')) {
            $request->merge(['mobile' => preg_replace('/\D+/', '', (string) $request->input('mobile'))]);
        }

        // Fail both email + mobile duplicates before create (no partial insert)
        $dupErrors = [];
        $email = strtolower(trim((string) $request->input('email', '')));
        $mobile = trim((string) $request->input('mobile', ''));
        if ($email !== '' && Lead::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $dupErrors['email'] = ['A lead with this email already exists.'];
        }
        if ($mobile !== '' && Lead::query()->where('mobile', $mobile)->exists()) {
            $dupErrors['mobile'] = ['A lead with this mobile number already exists.'];
        }
        if ($dupErrors !== []) {
            throw ValidationException::withMessages($dupErrors);
        }

        try {
            parent::store($request);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Safety: if parent somehow inserted then failed, remove orphan for this email
            if ($email !== '') {
                Lead::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->where('created_at', '>=', now()->subMinutes(2))
                    ->orderByDesc('id')
                    ->limit(1)
                    ->get()
                    ->each(function (Lead $orphan) {
                        try {
                            $orphan->contacts()->delete();
                        } catch (\Throwable $ignored) {
                        }
                        try {
                            $orphan->services()->delete();
                        } catch (\Throwable $ignored) {
                        }
                        $orphan->delete();
                    });
            }

            throw $e;
        }

        $lead = Lead::query()
            ->whereRaw('LOWER(email) = ?', [$email !== '' ? $email : strtolower((string) $request->email)])
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Lead added successfully.',
            'data' => ['lead' => $lead ? $this->leadDetail($lead) : null],
        ], 201);
    }

    public function show(Lead $lead)
    {
        $data = parent::show($lead)->getData();
        $lead = $data['lead'] ?? $lead;
        $options = $this->leadDropdowns($lead);
        $detail = $this->leadDetail($lead, $options);
        $detail['domain'] = [
            'domain_type' => $lead->domain_type,
            'domain' => $lead->domain,
            'domain_period' => $lead->domain_period,
            'domain_rate' => $lead->domain_rate,
            'sac' => $lead->sac,
            'domain_start' => $lead->domain_start,
            'domain_end' => $lead->domain_end,
            'domain_renewal_date' => $lead->domain_renewal_date,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Lead fetched successfully.',
            'data' => [
                'lead' => $detail,
                // CRM Settings dropdowns (source / status / bifurcation / priority / designation)
                'options' => $options,
                // Objects with id — render item.name in React, never the whole object
                'crm_settings' => [
                    'lead_source' => $options['lead_source_options'] ?? [],
                    'lead_status' => $options['lead_status_options'] ?? [],
                    'lead_bifurcation' => $options['lead_bifurcation_options'] ?? [],
                    'lead_priority' => $options['lead_priority_options'] ?? [],
                    'designation' => $options['designation_options'] ?? [],
                ],
            ],
        ]);
    }

    /** View All — full activity list. */
    public function timeline(Lead $lead)
    {
        $activities = $this->formatLeadActivities($lead);

        return response()->json([
            'success' => true,
            'message' => 'Lead activities fetched successfully.',
            'data' => [
                'lead_id' => (int) $lead->id,
                'title' => 'Recent Activities',
                'count' => $activities->count(),
                'recent_activities' => $activities,
                'timeline' => $activities,
            ],
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        $this->flattenLeadPayload($request, $lead);
        $request->validate([
            'additional_contact' => 'nullable|array',
            'additional_contact.*.name' => 'nullable|string|max:255',
            'additional_contact.*.designation' => 'nullable|string|max:255',
            'additional_contact.*.email' => 'nullable|email|max:255',
            'additional_contact.*.mobile' => 'nullable|regex:/^[0-9]{6,15}$/',
            'current_service_info' => 'nullable|array',
            'current_service_info.*.provider_id' => 'nullable|integer',
            'current_service_info.*.plan_id' => 'nullable|integer',
            'current_service_info.*.quantity' => 'nullable|integer|min:1',
            'current_service_info.*.rate' => 'nullable|numeric|min:0',
            'current_service_info.*.renewal_date' => 'nullable|date',
            'current_service_info.*.domain' => 'nullable|string|max:255',
            'our_service_plan_detail' => 'nullable|array',
            'our_service_plan_detail.*.provider_id' => 'nullable|integer',
            'our_service_plan_detail.*.plan_id' => 'nullable|integer',
            'our_service_plan_detail.*.quote_period' => 'nullable|string|max:100',
            'our_service_plan_detail.*.quantity' => 'nullable|integer|min:1',
            'our_service_plan_detail.*.rate' => 'nullable|numeric|min:0',
            'document' => 'nullable|array',
            'document_types' => 'nullable|array',
            'document_types.*' => 'nullable|string|max:100',
            'follow_up_date' => 'nullable|date',
            'follow_up_note' => 'nullable|string',
        ]);
        if ($request->hasFile('documents')) {
            $request->validate([
                'documents' => 'array|max:10',
                'documents.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            ]);
        }

        DB::connection('pgsql_crm')->transaction(function () use ($request, $lead) {
            parent::update($request, $lead);

            $followUp = array_filter($request->only('follow_up_date', 'follow_up_note'));
            $lead->fill($followUp);
            if ($lead->isDirty(['follow_up_date', 'follow_up_note'])) {
                $lead->save();
                app(FollowUpController::class)->record($lead, $followUp);
            }
            $this->saveServices($lead, $this->rows($request, 'current_service_info'), true);
            $this->saveServices($lead, $this->rows($request, 'our_service_plan_detail'), false);
            $this->saveContacts($lead, $this->rows($request, 'additional_contact'));
            if (!$request->hasFile('documents') && !$this->sectionSent($request, 'document') && !$request->attributes->get('document_sync')) {
                $request->merge(['document' => []]);
                $request->attributes->set('document_sync', true);
            }
            $this->saveDocuments($lead->refresh(), $request);
        });

        return response()->json([
            'success' => true,
            'message' => 'Lead details saved successfully.',
            'data' => ['lead' => $this->leadDetail($lead->refresh())],
        ]);
    }

    public function updateFollowUp(Request $request, Lead $lead)
    {
        $this->flattenLeadPayload($request);
        parent::updateFollowUp($request, $lead);    

        return response()->json([
            'success' => true,
            'message' => 'Follow-up saved successfully.',
            'data' => ['lead' => $lead->refresh()],
        ]);
    }

    /** Employees available for bulk assign (same list as web Assign Employee popup). */
    public function assignOptions(Request $request)
    {
        $employees = \App\Models\CrmUser::query()
            ->where('role', 'executive')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $counts = Lead::query()
            ->selectRaw('assigned_to, count(*) as total')
            ->whereNotNull('assigned_to')
            ->where('assigned_to', '!=', '')
            ->groupBy('assigned_to')
            ->pluck('total', 'assigned_to');

        $items = $employees->map(function ($emp) use ($counts) {
            $byName = (int) ($counts[$emp->name] ?? 0);
            $byId = (int) ($counts[(string) $emp->id] ?? 0);

            return [
                'id' => (int) $emp->id,
                'name' => $emp->name,
                'email' => $emp->email,
                'lead_count' => $byName + $byId,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Assign employee options fetched.',
            'data' => [
                'employees' => $items,
                'params' => [
                    'assigned_to' => 'employee name (alias: employee)',
                    'lead_ids' => 'array of lead ids',
                ],
            ],
        ]);
    }

    public function assignEmployees(Request $request)
    {
        if (!$request->filled('assigned_to') && $request->filled('employee')) {
            $request->merge(['assigned_to' => $request->input('employee')]);
        }

        $ids = $this->normalizeLeadIds($request);
        $request->merge(['lead_ids' => $ids]);

        $data = $request->validate([
            'assigned_to' => 'required|string|max:255',
            'lead_ids' => 'required|array|min:1',
            'lead_ids.*' => 'integer',
        ]);

        $updated = Lead::whereIn('id', $data['lead_ids'])->update([
            'assigned_to' => $data['assigned_to'],
        ]);

        return response()->json([
            'success' => true,
            'message' => $updated . ' lead(s) assigned to ' . $data['assigned_to'] . '.',
            'data' => [
                'assigned_to' => $data['assigned_to'],
                'updated' => $updated,
                'lead_ids' => $data['lead_ids'],
                'leads' => Lead::whereIn('id', $data['lead_ids'])->get(),
            ],
        ]);
    }

    public function checkDomain(Request $request)
    {
        $payload = parent::checkDomain($request)->getData(true);

        return response()->json([
            'success' => (bool) ($payload['ok'] ?? false),
            'message' => $payload['message'] ?? 'Could not check domain.',
            'data' => [
                'available' => (bool) ($payload['available'] ?? false),
                'registered' => (bool) ($payload['registered'] ?? false),
                'invalid' => (bool) ($payload['invalid'] ?? false),
            ],
        ]);
    }

    public function storeContact(Request $request, Lead $lead)
    {
        parent::storeContact($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Contact added successfully.',
            'data' => ['contacts' => $lead->contacts()->get()],
        ]);
    }

    public function updateContact(Request $request, Lead $lead, LeadContact $contact)
    {
        parent::updateContact($request, $lead, $contact);

        return response()->json([
            'success' => true,
            'message' => 'Contact updated successfully.',
            'data' => ['contacts' => $lead->contacts()->get()],
        ]);
    }

    public function destroyContact(Lead $lead, LeadContact $contact)
    {
        parent::destroyContact($lead, $contact);

        return response()->json([
            'success' => true,
            'message' => 'Contact removed successfully.',
            'data' => ['contacts' => $lead->contacts()->get()],
        ]);
    }

    public function storeService(Request $request, Lead $lead)
    {
        parent::storeService($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Service added successfully.',
            'data' => ['services' => $lead->services()->with(['provider', 'plan'])->get()],
        ]);
    }

    public function updateService(Request $request, Lead $lead, LeadService $leadService)
    {
        parent::updateService($request, $lead, $leadService);

        return response()->json([
            'success' => true,
            'message' => 'Service updated successfully.',
            'data' => ['services' => $lead->services()->with(['provider', 'plan'])->get()],
        ]);
    }

    public function destroyService(Lead $lead, LeadService $leadService)
    {
        parent::destroyService($lead, $leadService);

        return response()->json([
            'success' => true,
            'message' => 'Service removed successfully.',
            'data' => ['services' => $lead->services()->with(['provider', 'plan'])->get()],
        ]);
    }

    public function storeDocuments(Request $request, Lead $lead)
    {
        $this->flattenLeadPayload($request);
        parent::storeDocuments($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Document added successfully.',
            'data' => ['documents' => $this->documentsWithUrl($lead->refresh())],
        ]);
    }

    public function destroyDocument(Request $request, Lead $lead)
    {
        parent::destroyDocument($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Document removed successfully.',
            'data' => ['documents' => $this->documentsWithUrl($lead->refresh())],
        ]);
    }

    public function download(Request $request)
    {
        $ids = $this->normalizeLeadIds($request);
        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one lead. Pass lead_ids as array.',
            ], 422);
        }
        $request->merge(['lead_ids' => $ids]);

        return parent::download($request);
    }

    public function downloadSample()
    {
        return parent::downloadSample();
    }

    public function uploadPreview(Request $request)
    {
        return parent::uploadPreview($request);
    }

    public function uploadConfirm(Request $request)
    {
        return parent::uploadConfirm($request);
    }

    public function upload(Request $request)
    {
        if ($request->filled('import_token') && $request->filled('mapping')) {
            return $this->uploadConfirm($request);
        }

        $response = parent::upload($request);
        $session = $response instanceof RedirectResponse ? $response->getSession() : null;
        $error = $session?->get('error');
        $bag = $session?->get('errors');
        if (!$error && $bag) {
            $error = $bag->first();
        }

        $imported = (int) ($session?->get('success_count') ?? 0);
        $skipped = (int) ($session?->get('skipped_count') ?? 0);
        $rowErrors = $session?->get('import_errors') ?? [];

        if ($error || $skipped > 0 || $imported === 0) {
            return response()->json([
                'success' => false,
                'message' => $error ?: ($session?->get('success') ?: 'Lead import failed.'),
                'data' => [
                    'imported' => $imported,
                    'skipped' => $skipped,
                    'errors' => $rowErrors,
                ],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $session?->get('success') ?: 'Lead import completed successfully.',
            'data' => [
                'imported' => $imported,
                'skipped' => 0,
            ],
        ]);
    }

    public function bulkDelete(Request $request)
    {
        $ids = $this->normalizeLeadIds($request);
        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one lead. Pass lead_ids as array.',
            ], 422);
        }

        $count = Lead::whereIn('id', $ids)->count();
        Lead::whereIn('id', $ids)->delete();

        return response()->json([
            'success' => true,
            'message' => $count . ' lead(s) deleted successfully.',
            'data' => [
                'deleted' => $count,
                'lead_ids' => $ids,
            ],
        ]);
    }

    /** Normalize lead_ids from JSON array, form array, or comma-separated string. */
    protected function normalizeLeadIds(Request $request): array
    {
        $raw = $request->input('lead_ids', $request->input('ids', []));
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($raw)) {
            $raw = [$raw];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
    }

    public function destroy(Lead $lead)
    {
        $id = $lead->id;
        $lead->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lead deleted successfully.',
            'data' => ['deleted_id' => $id],
        ]);
    }

    protected function sectionSent(Request $request, string $key): bool
    {
        return array_key_exists($key, $request->all());
    }

    protected function rows(Request $request, string $key): array
    {
        $rows = $request->input($key);
        if (!is_array($rows)) {
            return [];
        }
        if ($rows && !isset($rows[0]) && !is_array(reset($rows))) {
            $rows = [$rows];
        }

        return array_values($rows);
    }

    protected function saveServices(Lead $lead, array $rows, bool $isInfo): void
    {
        $this->ensureLeadServiceColumns();
        $old = $lead->services()->get()->filter(fn ($service) => $service->isCompetitorInfo() === $isInfo);
        $keep = [];

        foreach ($rows as $row) {
            if (empty($row['plan_id'])) {
                continue;
            }
            $plan = Plan::where('id', $row['plan_id'])->where('provider_id', $row['provider_id'] ?? null)->first();
            if (!$plan) {
                throw ValidationException::withMessages(['plan_id' => 'Selected plan does not belong to the selected provider.']);
            }
            $service = !empty($row['id']) ? $lead->services()->find($row['id']) : null;
            $data = array_filter([
                'quote_period' => $isInfo ? null : ($row['quote_period'] ?? null),
                'sku' => $row['sku'] ?? null,
                'quantity' => $row['quantity'] ?? null,
                'rate' => $row['rate'] ?? null,
                'renewal_date' => $isInfo ? ($row['renewal_date'] ?? null) : null,
                'domain' => $isInfo ? $this->normalizeDomain($row['domain'] ?? null) : null,
            ], fn ($value) => $value !== null && $value !== '') + [
                'lead_id' => $lead->id,
                'provider_id' => $plan->provider_id,
                'plan_id' => $plan->id,
                'is_info' => $isInfo,
            ];

            if ($service) {
                $service->update($data);
            } else {
                $service = LeadService::create($data + [
                    'sku' => $plan->slug,
                    'quantity' => 1,
                    'rate' => $plan->actual_price > 0 ? $plan->actual_price : $plan->price,
                ]);
            }
            $keep[] = (int) $service->id;
        }

        foreach ($old as $service) {
            if (!in_array((int) $service->id, $keep, true)) {
                $service->delete();
            }
        }
    }

    protected function saveContacts(Lead $lead, array $rows): void
    {
        $old = $lead->contacts()->get();
        $keep = [];

        foreach ($rows as $row) {
            $data = array_filter([
                'name' => trim((string) ($row['name'] ?? '')) ?: null,
                'designation' => trim((string) ($row['designation'] ?? '')) ?: null,
                'email' => trim((string) ($row['email'] ?? '')) ?: null,
                'mobile' => trim((string) ($row['mobile'] ?? '')) ?: null,
            ]);
            if (!$data) {
                continue;
            }
            $contact = $lead->contacts()->find($row['id'] ?? 0);
            if ($contact) {
                $contact->update($data);
            } else {
                $contact = $lead->contacts()->create($data);
            }
            $keep[] = (int) $contact->id;
        }

        foreach ($old as $contact) {
            if (!in_array((int) $contact->id, $keep, true)) {
                $contact->delete();
            }
        }
    }

    protected function saveDocuments(Lead $lead, Request $request): void
    {
        $existing = array_values((array) ($lead->document ?? []));
        $documents = [];
        $kept = [];

        foreach ($this->rows($request, 'document') as $row) {
            $doc = $this->matchDocument($existing, $row);
            if (!$doc) {
                $path = $this->documentPath(is_array($row) ? $row : []) ?? '';
                $name = trim((string) (is_array($row) ? ($row['name'] ?? '') : ''));
                $type = trim((string) (is_array($row) ? ($row['type'] ?? '') : $row));
                if ($path === '' && $name === '' && $type === '') {
                    continue;
                }
                $doc = [
                    'type' => $type !== '' ? $type : 'Other',
                    'path' => $path,
                    'name' => $name !== '' ? $name : basename($path),
                ];
            }
            $path = $this->plainDocumentPath((string) ($doc['path'] ?? ''));
            if ($path !== '' && isset($kept[$path])) {
                continue;
            }
            $documents[] = $doc;
            if ($path !== '') {
                $kept[$path] = true;
            }
        }

        if ($request->hasFile('documents')) {
            $names = array_column($documents, 'name');
            foreach ($request->file('documents') as $index => $file) {
                if (!$file || !$file->isValid() || in_array($file->getClientOriginalName(), $names, true)) {
                    continue;
                }
                $stored = $file->storeAs('crm/leads/documents', 'lead_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension(), 'public');
                $documents[] = [
                    'type' => $request->input("document_types.$index") ?: 'Other',
                    'path' => $stored,
                    'name' => $file->getClientOriginalName(),
                ];
                $names[] = $file->getClientOriginalName();
                $kept[$this->plainDocumentPath($stored)] = true;
            }
        }

        foreach ($existing as $doc) {
            $path = is_array($doc) ? (string) ($doc['path'] ?? '') : (string) $doc;
            $plain = $this->plainDocumentPath($path);
            if ($plain === '' || isset($kept[$plain])) {
                continue;
            }
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $e) {
            }
        }

        $lead->forceFill(['document' => array_values($documents) ?: null])->save();
    }

    protected function matchDocument(array $existing, $row): ?array
    {
        if (is_numeric($row)) {
            $row = ['index' => (int) $row];
        } elseif (is_string($row)) {
            $row = str_contains($row, '/') ? ['path' => $row] : ['type' => $row, 'name' => $row];
        } elseif (!is_array($row)) {
            return null;
        }

        $storedDocs = [];
        foreach ($existing as $doc) {
            $storedDocs[] = is_array($doc) ? $doc : ['type' => 'Other', 'path' => $doc, 'name' => basename((string) $doc)];
        }

        $path = $this->documentPath($row);
        $name = trim((string) ($row['name'] ?? ''));
        $type = trim((string) ($row['type'] ?? ''));

        if ($path) {
            foreach ($storedDocs as $stored) {
                if ($this->plainDocumentPath((string) ($stored['path'] ?? '')) === $path) {
                    return $this->withDocumentType($stored, $type);
                }
            }
        }

        if ($name !== '') {
            foreach ($storedDocs as $stored) {
                $docName = (string) ($stored['name'] ?? basename((string) ($stored['path'] ?? '')));
                if ($docName === $name) {
                    return $this->withDocumentType($stored, $type);
                }
            }
        }

        if ($type !== '') {
            $typed = array_values(array_filter($storedDocs, fn ($stored) => strcasecmp((string) ($stored['type'] ?? ''), $type) === 0));
            if (count($typed) === 1) {
                return $typed[0];
            }
        }

        if ($path === '' && $name === '' && isset($row['index']) && isset($storedDocs[(int) $row['index']])) {
            return $this->withDocumentType($storedDocs[(int) $row['index']], $type);
        }

        return null;
    }

    protected function withDocumentType(array $doc, string $type): array
    {
        if ($type !== '') {
            $doc['type'] = $type;
        }

        return $doc;
    }

    protected function documentPath(array $row): ?string
    {
        $path = $this->plainDocumentPath((string) ($row['path'] ?? ''));
        if ($path !== '') {
            return $path;
        }

        return $this->plainDocumentPath((string) ($row['url'] ?? '')) ?: null;
    }

    protected function plainDocumentPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if (preg_match('#/storage/(.+?)(?:\?|$)#', $path, $match)) {
            $path = urldecode($match[1]);
        }
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return $path;
    }

    protected function flattenLeadPayload(Request $request, ?Lead $lead = null): void
    {
        foreach (['customer_detail', 'address_information', 'domain', 'lead_specification', 'follow_up_detail', 'current_service_info', 'our_service_plan_detail', 'additional_contact', 'document', 'documents'] as $key) {
            $decoded = is_string($request->input($key)) ? json_decode($request->input($key), true) : null;
            if (is_array($decoded)) {
                array_walk_recursive($decoded, function (&$value) {
                    $value = $value === '' ? null : $value;
                });
                $request->merge([$key => $decoded]);
            }
        }

        // documents JSON is the list to keep. It replaces document when the app sends the updated list.
        if (!$request->hasFile('documents') && $request->exists('documents')) {
            $list = $request->input('documents');
            $list = is_array($list) ? $list : [];
            if ($list || !$this->sectionSent($request, 'document')) {
                $request->merge(['document' => $list]);
            }
            $request->request->remove('documents');
            $request->attributes->set('document_sync', true);
        }
        if ($this->sectionSent($request, 'document')) {
            $request->attributes->set('document_sync', true);
        }

        foreach (['customer_detail', 'address_information', 'domain', 'lead_specification', 'follow_up_detail'] as $key) {
            if (is_array($request->input($key))) {
                $request->merge($request->input($key));
            }
        }

        foreach (['current_service_info', 'our_service_plan_detail', 'additional_contact', 'document'] as $key) {
            if ($request->exists($key) && !is_array($request->input($key))) {
                $request->merge([$key => []]);
            }
        }

        if ($request->exists('current_service_info')) {
            $request->merge(['vendor_services' => $request->current_service_info]);
        }

        if ($request->exists('our_service_plan_detail')) {
            $request->merge(['plans' => $request->our_service_plan_detail]);
        }

        if ($request->exists('additional_contact')) {
            $request->merge(['contacts' => $request->additional_contact]);
        }

        if ($request->filled('lead_priority') && ! $request->filled('lead_category')) {
            $request->merge(['lead_category' => $request->lead_priority]);
        }

        foreach ($lead ? ['salutation', 'name', 'designation', 'email', 'mobile', 'mobile_code', 'company_name', 'industry', 'no_of_employees', 'gstin', 'mailing_address', 'country', 'state', 'city', 'pincode', 'assigned_to', 'lead_category', 'lead_source', 'lead_bifurcation', 'lead_status', 'business_type', 'domain_type', 'domain', 'domain_period', 'domain_rate', 'sac', 'domain_start', 'domain_end', 'domain_renewal_date'] : [] as $field) {
            if (blank($request->input($field))) {
                $request->merge([$field => $lead->getAttribute($field)]);
            }
        }

        if ($request->has('domain_type') && !is_null($request->input('domain_type'))) {
            $type = strtolower(is_string($request->input('domain_type')) ? $request->input('domain_type') : '');
            $request->merge(['domain_type' => str_contains($type, 'new') ? 'new' : (str_contains($type, 'exist') || str_contains($type, 'already') ? 'existing' : null)]);
        }

        $file = $request->files->get('documents');
        if ($file && !is_array($file)) {
            $request->files->set('documents', [$file]);
        }

        if (is_string($request->input('document_types'))) {
            $types = json_decode($request->input('document_types'), true);
            $request->merge(['document_types' => is_array($types) ? $types : [$request->input('document_types')]]);
        }
    }

    protected function leadDetail(Lead $lead, ?array $options = null): array
    {
        $lead->load([
            'contacts' => fn ($query) => $query->orderBy('id'),
            'services' => fn ($query) => $query->with(['provider', 'plan'])->orderBy('id'),
        ]);
        $detail = $lead->toArray();
        $detail['additional_contact'] = [];
        $detail['current_service_info'] = [];
        $detail['our_service_plan_detail'] = [];

        foreach ($lead->contacts as $contact) {
            $detail['additional_contact'][] = $contact->toArray();
        }
        foreach ($lead->services as $service) {
            $row = $service->toArray();
            if ($service->isCompetitorInfo()) {
                $detail['current_service_info'][] = $row;
            } else {
                $detail['our_service_plan_detail'][] = $row;
            }
        }
        $detail['document'] = $this->documentsWithUrl($lead);

        // Map CRM Setting names → ids (source, status, bifurcation, priority, designation)
        $options = $options ?? $this->leadDropdowns($lead);
        $detail['lead_source_id'] = $this->matchCrmSettingId($options['lead_source_options'] ?? [], $lead->lead_source);
        $detail['lead_status_id'] = $this->matchCrmSettingId($options['lead_status_options'] ?? [], $lead->lead_status);
        $detail['lead_bifurcation_id'] = $this->matchCrmSettingId($options['lead_bifurcation_options'] ?? [], $lead->lead_bifurcation);
        $detail['lead_priority_id'] = $this->matchCrmSettingId($options['lead_priority_options'] ?? [], $lead->lead_category);
        $detail['designation_id'] = $this->matchCrmSettingId($options['designation_options'] ?? [], $lead->designation);
        $detail['lead_priority'] = $lead->lead_category; // alias for FE

        // Same "Recent Activities" card as web lead details (limited; View All = /timeline)
        $allActivities = $this->formatLeadActivities($lead);
        $detail['recent_activities'] = $allActivities->take(5)->values();
        $detail['recent_activities_total'] = $allActivities->count();
        $detail['recent_activities_view_all'] = url('/api/crm/leads/' . $lead->id . '/timeline');

        return $detail;
    }

    /**
     * Format lead timeline like web "Recent Activities" list.
     */
    protected function formatLeadActivities(Lead $lead): \Illuminate\Support\Collection
    {
        return $this->buildLeadTimeline($lead)->map(function (array $row) {
            $text = (string) ($row['text'] ?? '');
            $label = $text;
            $highlight = '';

            if (preg_match('/^(.*?):\s*(.+)$/', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            } elseif (preg_match('/^(Lead created from)\s+(.+)$/i', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            } elseif (preg_match('/^(Follow-up set for)\s+(.+)$/i', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            } elseif (preg_match('/^(Assigned to)\s+(.+)$/i', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            } elseif (preg_match('/^(Contact added)\s+(.+)$/i', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            } elseif (preg_match('/^(Service added)\s+(.+)$/i', $text, $m)) {
                $label = $m[1];
                $highlight = $m[2];
            }

            $at = !empty($row['at']) ? \Carbon\Carbon::parse($row['at']) : null;
            $type = $row['type'] ?? null;
            $tone = $row['tone'] ?? 'blue';
            $iconName = $row['icon'] ?? 'clock-3';
            $icon = $this->activityIconPayload($type, $iconName, $tone);

            return [
                'type' => $type,
                'tone' => $tone,
                'icon' => $icon['name'],          // lucide name (same as web)
                'icon_emoji' => $icon['emoji'],   // fallback for apps without lucide
                'icon_meta' => $icon,             // full icon object
                'title' => $row['title'] ?? $label,
                'text' => $text,
                'label' => $label,
                'highlight' => $highlight,
                'display' => trim($label . ($highlight !== '' ? ' ' . $highlight : '')),
                'time_ago' => $at ? $at->diffForHumans() : null,
                'at' => $at ? $at->toIso8601String() : null,
                'meta' => $row['meta'] ?? null,
            ];
        })->values();
    }

    protected function activityIconPayload(?string $type, string $iconName, string $tone): array
    {
        $emoji = match ($type) {
            'created', 'contact' => '👤',
            'follow_up' => '📞',
            'service', 'competitor_service' => '✅',
            'quotation' => '📄',
            'assigned' => '🧑‍💼',
            default => '🕒',
        };

        return [
            'name' => $iconName,
            'library' => 'lucide',
            'tone' => $tone,
            'emoji' => $emoji,
        ];
    }

    protected function documentsWithUrl(Lead $lead): array
    {
        $documents = [];
        foreach (array_values((array) ($lead->document ?? [])) as $doc) {
            if ($doc === null || $doc === '') {
                continue;
            }
            $doc = is_array($doc) ? $doc : ['type' => 'Other', 'path' => $doc, 'name' => basename((string) $doc)];
            $documents[] = $doc + ['url' => asset('storage/' . ($doc['path'] ?? ''))];
        }

        return $documents;
    }

    /** Map CRM Setting option name → id. */
    protected function matchCrmSettingId(array $options, $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        foreach ($options as $opt) {
            if (strcasecmp((string) ($opt['name'] ?? ''), $name) === 0) {
                return isset($opt['id']) ? (int) $opt['id'] : null;
            }
        }

        return null;
    }
}
