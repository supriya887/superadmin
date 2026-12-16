<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Models\Lead;
use App\Models\LeadContact;
use App\Models\LeadService;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Quotation;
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
    // Sales Executive → only their leads
    $this->applyOwnDataFilter($request);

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
            'leads' => collect($leads->items())->map(function ($lead) {
                $row = $lead instanceof \App\Models\Lead ? $lead->toArray() : (array) $lead;
                if ($lead instanceof \App\Models\Lead) {
                    $row['documents'] = $this->documentsWithUrl($lead);
                } else {
                    $row['documents'] = $row['documents'] ?? [];
                }
                unset($row['document']);
                $row['follow_up_date'] = $this->formatApiFollowUpDate($row['follow_up_date'] ?? null);
                $row['created_at'] = $this->formatApiFollowUpDate($row['created_at'] ?? null);
                $row['updated_at'] = $this->formatApiFollowUpDate($row['updated_at'] ?? null);

                return $row;
            })->values()->all(),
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
            'message' => 'Send this body to POST /api/crm/lead-create. Provider and plan accept IDs or names. For binary files, use documents[] or attachments[]; responses use documents. A blank assigned_to defaults to the authenticated CRM user ID.',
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
                            'provider_name' => '',
                            'plan_id' => null,
                            'plan_name' => '',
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
                            'mobile_code' => '91',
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
                        'follow_up_time' => '',
                        'follow_up_note' => '',
                        'follow_up_type' => '',
                        'meeting_link' => '',
                    ],
                    'documents' => [],
                    'document_types' => [],
                ],
                'options' => array_merge($this->leadDropdowns(), [
                    'countries' => array_keys(app(LocationController::class)->locations()),
                    'mobile_codes' => collect(Lead::orderedDialCodes())
                        ->map(fn ($country, $code) => [
                            'code' => (string) $code,
                            'label' => '+' . $code . ' ' . $country,
                            'country' => $country,
                        ])
                        ->values()
                        ->all(),
                    'follow_up_types' => [
                        ['value' => 'call', 'label' => 'Call'],
                        ['value' => 'meeting', 'label' => 'Meeting'],
                    ],
                    'gstin_pattern' => '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$',
                    'locations_url' => url('/api/crm/locations'),
                ]),
            ],
        ]);
    }

    protected function assertValidLeadLocation(Request $request): void
    {
        $country = trim((string) $request->input('country', ''));
        $state = trim((string) $request->input('state', ''));
        $city = trim((string) $request->input('city', ''));

        if ($country === '' && $state === '' && $city === '') {
            return;
        }

        $check = app(LocationController::class)->checkLocation(
            $country,
            $state !== '' ? $state : null,
            $city !== '' ? $city : null
        );

        if (!$check['valid']) {
            $field = 'country';
            if ($check['country'] && !$check['state'] && $state !== '') {
                $field = 'state';
            } elseif ($check['state'] && !$check['city'] && $city !== '') {
                $field = 'city';
            }
            throw ValidationException::withMessages([
                $field => [$check['message']],
            ]);
        }

        // Normalize to canonical labels from the map
        $request->merge(array_filter([
            'country' => $check['country'] ?? null,
            'state' => $check['state'] ?? null,
            'city' => $check['city'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    public function store(Request $request)
    {
        $this->normalizeDocumentUploads($request);
        $this->flattenLeadPayload($request);
        $this->normalizeServiceProviderIdentifiers($request);
        $this->normalizeDocumentUploads($request); // again after flatten (aliases / JSON)
        if ($request->hasFile('documents')) {
            $request->validate([
                'documents' => 'array|max:10',
                'documents.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            ]);
        }

        if (!$request->filled('assigned_to') && ($crmUser = $this->crmUser())) {
            $request->merge(['assigned_to' => (string) $crmUser->getKey()]);
        }

        // Normalize before any uniqueness checks / insert
        if ($request->filled('email')) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }
        if ($request->filled('mobile')) {
            $request->merge(['mobile' => preg_replace('/\D+/', '', (string) $request->input('mobile'))]);
        }
        if ($request->filled('gstin')) {
            $request->merge([
                'gstin' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin'))),
            ]);
        }

        // Country → state → city cascade (same map as web)
        $this->assertValidLeadLocation($request);

        if ($request->filled('gstin')) {
            $gstin = (string) $request->input('gstin');
            $gstOk = (bool) preg_match(
                '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/',
                $gstin
            );
            if (strlen($gstin) !== 15 || !$gstOk) {
                throw ValidationException::withMessages([
                    'gstin' => ['Enter a valid 15-character GSTIN.'],
                ]);
            }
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

        $this->ensureLeadContactColumn('mobile_code', 'varchar(8) NULL');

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

        // If files were sent but parent didn't persist (wrong key / single file), attach now
        $documentsSubmitted = $request->hasFile('documents') || $this->sectionSent($request, 'documents');
        if ($lead && $documentsSubmitted && empty($lead->document)) {
            $this->saveDocuments($lead, $request);
            $lead->refresh();
        }

        $leadPayload = $lead ? $this->leadDetail($lead->fresh()) : null;
        return response()->json([
            'success' => true,
            'message' => 'Lead added successfully.',
            'data' => [
                'lead' => $leadPayload,
                'documents' => $leadPayload['documents'] ?? [],
            ],
        ], 201);
    }

    public function show(Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $data = parent::show($lead)->getData();
        $lead = $data['lead'] ?? $lead;
        $options = $this->leadDropdowns($lead);
        $detail = $this->leadDetail($lead, $options);
        $domainRenewal = $this->formatApiDateOnly($lead->domain_renewal_date);
        $detail['domain'] = [
            'domain_type' => $lead->domain_type,
            'domain' => $lead->domain,
            'domain_period' => $lead->domain_period,
            'domain_rate' => $lead->domain_rate !== null ? (float) $lead->domain_rate : null,
            'sac' => $lead->sac,
            'domain_start' => $this->formatApiDateOnly($lead->domain_start),
            'domain_end' => $this->formatApiDateOnly($lead->domain_end),
            'domain_renewal_date' => $domainRenewal,
        ];
        $detail['domain_renewal_date'] = $domainRenewal;
        if (!is_array($detail['renewal_detail'] ?? null)) {
            $detail['renewal_detail'] = [
                'domain_renewal_date' => $domainRenewal,
                'domain' => $lead->domain,
                'domain_type' => $lead->domain_type,
                'services' => [],
            ];
        } else {
            $detail['renewal_detail']['domain_renewal_date'] = $domainRenewal;
            $detail['renewal_detail']['domain'] = $lead->domain;
            $detail['renewal_detail']['domain_type'] = $lead->domain_type;
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead fetched successfully.',
            'data' => [
                'lead' => $detail,
                'documents' => $detail['documents'],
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
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $this->normalizeDocumentUploads($request);
        $this->flattenLeadPayload($request, $lead);
        $this->normalizeServiceProviderIdentifiers($request);
        $this->normalizeDocumentUploads($request);
        $this->normalizeFollowUpInput($request);
        $request->validate([
            'additional_contact' => 'nullable|array',
            'additional_contact.*.name' => 'nullable|string|max:255',
            'additional_contact.*.designation' => 'nullable|string|max:255',
            'additional_contact.*.email' => 'nullable|email|max:255',
            'additional_contact.*.mobile' => 'nullable|regex:/^[0-9]{6,15}$/',
            'additional_contact.*.mobile_code' => 'nullable|string|max:8',
            'current_service_info' => 'nullable|array',
            'current_service_info.*.provider_id' => 'nullable|integer',
            'current_service_info.*.provider_name' => 'nullable|string|max:255',
            'current_service_info.*.plan_id' => 'nullable|integer',
            'current_service_info.*.plan_name' => 'nullable|string|max:255',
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
            'documents' => 'nullable|array',
            'document_types' => 'nullable|array',
            'document_types.*' => 'nullable|string|max:100',
            'follow_up_date' => 'nullable|string|max:50',
            'follow_up_time' => 'nullable|string|max:20',
            'follow_up_note' => 'nullable|string',
            'follow_up_type' => 'nullable|string|in:call,meeting',
            'meeting_link' => 'nullable|string|max:500',
            'lead_source' => 'nullable|string|max:100',
            'domain_renewal_date' => 'nullable|date',
        ]);
        if ($request->hasFile('documents')) {
            $request->validate([
                'documents' => 'array|max:10',
                'documents.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            ]);
        }

        $touchDocuments = $request->hasFile('documents')
            || $this->sectionSent($request, 'documents')
            || (bool) $request->attributes->get('documents_sync');
        $touchFollowUp = $this->followUpInputPresent($request);

        DB::connection('pgsql_crm')->transaction(function () use ($request, $lead, $touchDocuments, $touchFollowUp) {
            parent::update($request, $lead);

            if ($touchFollowUp) {
                $this->persistFollowUpOnLead($lead, $request);
            }
            if ($this->sectionSent($request, 'current_service_info') || $request->exists('vendor_services')) {
                $this->saveServices($lead, $this->rows($request, 'current_service_info'), true);
            }
            if ($this->sectionSent($request, 'our_service_plan_detail') || $request->exists('plans')) {
                $this->saveServices($lead, $this->rows($request, 'our_service_plan_detail'), false);
            }
            if ($this->sectionSent($request, 'additional_contact') || $request->exists('contacts')) {
                $this->saveContacts($lead, $this->rows($request, 'additional_contact'));
            }
            // Only rewrite documents when client sends document list / new files
            if ($touchDocuments) {
                $this->saveDocuments($lead->refresh(), $request);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Lead details saved successfully.',
            'data' => ['lead' => $this->leadDetail($lead->refresh())],
        ]);
    }

    protected function normalizeServiceProviderIdentifiers(Request $request): void
    {
        foreach (['current_service_info', 'vendor_services', 'plans'] as $section) {
            $rows = $request->input($section);
            if (!is_array($rows)) {
                continue;
            }

            foreach ($rows as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $providerValue = trim((string) ($row['provider_id'] ?? $row['provider_name'] ?? $row['provider'] ?? ''));
                if ($providerValue !== '') {
                    $provider = ctype_digit($providerValue)
                        ? Provider::query()->find((int) $providerValue)
                        : null;

                    if (!$provider) {
                        $provider = Provider::query()
                            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($providerValue)])
                            ->first();
                    }

                    if ($provider) {
                        $row['provider_id'] = (int) $provider->getKey();
                        $row['provider_name'] = $provider->name;
                    } elseif (ctype_digit($providerValue)) {
                        throw ValidationException::withMessages([
                            $section . '.' . $index . '.provider_id' => ['Select a valid provider ID or provider name.'],
                        ]);
                    } else {
                        $row['provider_id'] = null;
                        $row['provider_name'] = $providerValue;
                    }
                }

                $planValue = trim((string) ($row['plan_id'] ?? $row['plan_name'] ?? $row['plan'] ?? ''));
                if ($planValue !== '' && !ctype_digit($planValue)) {
                    $planName = mb_strtolower($planValue);
                    $plans = Plan::query()
                        ->where(function ($query) use ($planName) {
                            $query->whereRaw('LOWER(TRIM(name)) = ?', [$planName])
                                ->orWhereRaw('LOWER(TRIM(title)) = ?', [$planName]);
                        })
                        ->when(!empty($row['provider_id']), fn ($query) => $query->where('provider_id', $row['provider_id']))
                        ->limit(2)
                        ->get(['id']);

                    if ($plans->count() === 1) {
                        $row['plan_id'] = (int) $plans->first()->getKey();
                    } else {
                        $row['plan_id'] = null;
                        $row['plan_name'] = $planValue;
                    }
                }

                $rows[$index] = $row;
            }

            $request->merge([$section => $rows]);
        }

        if ($request->exists('current_service_info')) {
            $request->merge(['vendor_services' => $request->input('current_service_info')]);
        }
    }

    public function updateFollowUp(Request $request, Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $this->flattenLeadPayload($request, $lead);
        $this->normalizeFollowUpInput($request);

        if (!$request->filled('lead_category') && $request->filled('lead_priority')) {
            $request->merge(['lead_category' => $request->input('lead_priority')]);
        }

        $data = $request->validate([
            'lead_category' => 'nullable|string|max:100',
            'lead_source' => 'nullable|string|max:100',
            'lead_bifurcation' => 'nullable|string|max:100',
            'lead_status' => 'nullable|string|max:100',
            'assigned_to' => 'nullable|string|max:255',
            'follow_up_date' => 'nullable|string|max:50',
            'follow_up_time' => 'nullable|string|max:20',
            'follow_up_note' => 'nullable|string',
            'follow_up_type' => 'nullable|string|in:call,meeting',
            'meeting_link' => 'nullable|string|max:500',
        ]);

        // Keep existing status when FE only patches follow-up / source
        if (empty($data['lead_status'])) {
            $data['lead_status'] = $lead->lead_status ?: 'New';
        }
        if (!array_key_exists('lead_source', $data) || $data['lead_source'] === null) {
            unset($data['lead_source']);
        }
        if (array_key_exists('lead_source', $data) && trim((string) $data['lead_source']) === '') {
            $data['lead_source'] = null;
        }

        unset($data['follow_up_time']);
        // Re-normalize after validate (string rule) so datetime is canonical
        $this->normalizeFollowUpInput($request);
        if ($request->filled('follow_up_date')) {
            $data['follow_up_date'] = $request->input('follow_up_date');
        } else {
            unset($data['follow_up_date']);
        }
        if ($request->filled('follow_up_type')) {
            $data['follow_up_type'] = strtolower(trim((string) $request->input('follow_up_type')));
        } elseif (array_key_exists('follow_up_type', $data) && trim((string) ($data['follow_up_type'] ?? '')) === '') {
            $data['follow_up_type'] = null;
        }

        $fuType = strtolower(trim((string) ($data['follow_up_type'] ?? $lead->follow_up_type ?? '')));
        if ($request->exists('meeting_link') || array_key_exists('meeting_link', $data)) {
            $link = trim((string) ($data['meeting_link'] ?? $request->input('meeting_link', '')));
            $data['meeting_link'] = ($fuType === 'meeting' && $link !== '') ? $link : null;
        }

        $this->ensureLeadColumn('lead_bifurcation', 'varchar(100) NULL');
        $this->ensureLeadColumn('follow_up_type', 'varchar(20) NULL');
        $this->ensureLeadColumn('meeting_link', 'varchar(500) NULL');
        $this->ensureFollowUpDateColumn();

        if (array_key_exists('follow_up_date', $data)
            || array_key_exists('follow_up_note', $data)
            || array_key_exists('follow_up_type', $data)
            || array_key_exists('meeting_link', $data)) {
            $this->persistFollowUpOnLead($lead, $request, $data);
        } else {
            $lead->update(collect($data)->except(['follow_up_date', 'follow_up_note', 'follow_up_time', 'follow_up_type', 'meeting_link'])->all());
            $this->saveLeadBifurcation($lead, $request);
        }

        return response()->json([
            'success' => true,
            'message' => 'Follow-up saved successfully.',
            'data' => ['lead' => $this->leadDetail($lead->refresh())],
        ]);
    }

    /** Employees available for bulk assign (same list as web Assign Employee popup). */
    public function assignOptions(Request $request)
    {
        $employees = \App\Models\CrmUser::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereIn('status', ['active', 'Active', '1', 1]);
            })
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

        try {
            $previousLeads = Lead::whereIn('id', $data['lead_ids'])->get();
            $updated = Lead::whereIn('id', $data['lead_ids'])->update([
                'assigned_to' => $data['assigned_to'],
            ]);
            $updatedLeads = Lead::whereIn('id', $data['lead_ids'])->get();
        } catch (\Throwable $e) {
            error_log('CRM API bulk lead assignment failed: ' . json_encode([
                'assigned_to' => $data['assigned_to'],
                'lead_ids' => $data['lead_ids'],
                'error' => $e->getMessage(),
            ], JSON_PARTIAL_OUTPUT_ON_ERROR));

            return response()->json([
                'success' => false,
                'code' => 'assignment_failed',
                'message' => 'The leads could not be updated. Check the PHP server error log.',
            ], 500);
        }

        try {
            $this->notifyLeadAssignmentChanges($previousLeads, $data['assigned_to']);
        } catch (\Throwable $e) {
            error_log('CRM API lead assignment succeeded but notification processing failed: ' . json_encode([
                'assigned_to' => $data['assigned_to'],
                'lead_ids' => $data['lead_ids'],
                'error' => $e->getMessage(),
            ], JSON_PARTIAL_OUTPUT_ON_ERROR));
        }

        return response()->json([
            'success' => true,
            'message' => $updated . ' lead(s) assigned to ' . $data['assigned_to'] . '.',
            'data' => [
                'assigned_to' => $data['assigned_to'],
                'updated' => $updated,
                'lead_ids' => $data['lead_ids'],
                'leads' => $updatedLeads,
            ],
        ]);
    }

    protected function assertLeadDomainAllowed(Request $request, $ignoreId = null): void
    {
        $this->assertDomainFormat($request);

        $type = (string) $request->input('domain_type', '');
        $domain = $this->normalizeDomain($request->input('domain'));
        if ($type === '' || !$domain) {
            return;
        }

        $deal = $this->findCrmDealForDomain($domain, $ignoreId);
        if ($deal) {
            throw ValidationException::withMessages([
                'domain' => ['This domain is already used by CRM deal ' . ($deal->quotation_no ?: '#' . $deal->id) . '.'],
            ]);
        }

        if ($type === 'new') {
            $this->lookupDomainAvailability($domain);
        }
    }

    public function checkDomain(Request $request)
    {
        $domain = $this->normalizeDomain(
            $request->query('domain', $request->input('domain', $request->query('domain_name', $request->input('domain_name'))))
        );
        $ignoreId = $this->resolveDomainIgnoreLeadId($request);
        $forQuotation = $this->isQuotationDomainCheck($request);
        $ignoreQuotationId = $forQuotation ? $this->resolveDomainIgnoreQuotationId($request) : null;

        if (!$this->isValidDomainFormat($domain)) {
            return response()->json([
                'success' => false,
                'message' => $this->domainFormatErrorMessage(),
                'data' => [
                    'available' => false,
                    'registered' => false,
                    'invalid' => true,
                    'on_other_lead' => false,
                    'existing_lead_id' => null,
                    'existing_lead' => null,
                    'on_crm_deal' => false,
                    'existing_crm_deal_id' => null,
                    'existing_crm_deal_no' => null,
                    'ignored_lead_id' => $ignoreId,
                    'ignored_quotation_id' => $ignoreQuotationId,
                ],
            ]);
        }

        $payload = $this->lookupDomainAvailability($domain);
        $deal = $this->findCrmDealForDomain(
            $domain,
            $forQuotation ? null : $ignoreId,
            $ignoreQuotationId
        );
        $onCrmDeal = $deal !== null;
        $message = $payload['message'] ?? 'Domain checked.';
        if ($onCrmDeal) {
            $message = 'This domain is already used by CRM deal ' . ($deal->quotation_no ?: '#' . $deal->id) . '.';
        } elseif (!empty($payload['registered'])) {
            $message = 'This domain is registered with the domain registry. You can continue with the selected domain type.';
        }

        return response()->json([
            'success' => (bool) ($payload['ok'] ?? false),
            'message' => $message,
            'data' => [
                'available' => (bool) ($payload['available'] ?? false),
                'registered' => (bool) ($payload['registered'] ?? false),
                'invalid' => (bool) ($payload['invalid'] ?? false),
                'on_other_lead' => false,
                'existing_lead_id' => null,
                'existing_lead' => null,
                'on_crm_deal' => $onCrmDeal,
                'existing_crm_deal_id' => $deal?->id,
                'existing_crm_deal_no' => $deal?->quotation_no,
                'ignored_lead_id' => $ignoreId,
                'ignored_quotation_id' => $ignoreQuotationId,
            ],
        ]);
    }

    protected function findCrmDealForDomain(?string $domain, ?int $ignoreLeadId = null, ?int $ignoreQuotationId = null): ?Quotation
    {
        $domain = $this->normalizeDomain($domain);
        if (!$domain) {
            return null;
        }

        $query = Quotation::crmDeals()->forDomain($domain);
        if ($ignoreLeadId) {
            $query->where(function ($subQuery) use ($ignoreLeadId) {
                $subQuery->whereNull('lead_id')->orWhere('lead_id', '<>', $ignoreLeadId);
            });
        }
        if ($ignoreQuotationId) {
            $query->where('id', '<>', $ignoreQuotationId);
        }

        return $query->orderBy('id')->first(['id', 'quotation_no', 'lead_id', 'domain_name']);
    }

    protected function resolveDomainIgnoreQuotationId(Request $request): ?int
    {
        foreach ([
            $request->query('ignore_quotation_id'),
            $request->input('ignore_quotation_id'),
            $request->query('ignoreQuotationId'),
            $request->input('ignoreQuotationId'),
            $request->query('quotation_id'),
            $request->input('quotation_id'),
            $request->query('quotationId'),
            $request->input('quotationId'),
        ] as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    /** True when domain check is for quotation create (not lead create/edit). */
    protected function isQuotationDomainCheck(Request $request): bool
    {
        $routeName = (string) optional($request->route())->getName();
        if ($routeName !== '' && str_contains($routeName, 'quotations') && str_contains($routeName, 'check-domain')) {
            return true;
        }

        $path = '/' . ltrim((string) $request->path(), '/');
        if (str_contains($path, '/quotations/check-domain')) {
            return true;
        }

        $context = strtolower(trim((string) $request->query(
            'context',
            $request->input('context', $request->query('for', $request->input('for', '')))
        )));

        return in_array($context, ['quotation', 'quotations', 'quote', 'add-quotation', 'create-quotation'], true);
    }

    public function storeContact(Request $request, Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $data = $this->validatedContactPayload($request);
        $this->ensureLeadContactColumn('mobile_code', 'varchar(8) NULL');
        $lead->contacts()->create($data);

        return response()->json([
            'success' => true,
            'message' => 'Contact added successfully.',
            'data' => [
                'contacts' => $lead->contacts()->orderBy('id')->get()->map(
                    fn (LeadContact $c) => $this->contactForApi($c)
                )->values()->all(),
            ],
        ]);
    }

    public function updateContact(Request $request, Lead $lead, LeadContact $contact)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }
        if ((int) $contact->lead_id !== (int) $lead->id) {
            abort(404);
        }

        $data = $this->validatedContactPayload($request);
        $this->ensureLeadContactColumn('mobile_code', 'varchar(8) NULL');
        $contact->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Contact updated successfully.',
            'data' => [
                'contacts' => $lead->contacts()->orderBy('id')->get()->map(
                    fn (LeadContact $c) => $this->contactForApi($c)
                )->values()->all(),
            ],
        ]);
    }

    public function destroyContact(Lead $lead, LeadContact $contact)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }
        if ((int) $contact->lead_id !== (int) $lead->id) {
            abort(404);
        }

        $contact->delete();

        return response()->json([
            'success' => true,
            'message' => 'Contact removed successfully.',
            'data' => [
                'contacts' => $lead->contacts()->orderBy('id')->get()->map(
                    fn (LeadContact $c) => $this->contactForApi($c)
                )->values()->all(),
            ],
        ]);
    }

    public function storeService(Request $request, Lead $lead)
    {
        parent::storeService($request, $lead);

        return response()->json([
            'success' => true,
            'message' => 'Service added successfully.',
            'data' => ['services' => $this->servicesForApi($lead)],
        ]);
    }

    public function updateService(Request $request, Lead $lead, LeadService $leadService)
    {
        parent::updateService($request, $lead, $leadService);

        return response()->json([
            'success' => true,
            'message' => 'Service updated successfully.',
            'data' => ['services' => $this->servicesForApi($lead)],
        ]);
    }

    public function destroyService(Lead $lead, LeadService $leadService)
    {
        parent::destroyService($lead, $leadService);

        return response()->json([
            'success' => true,
            'message' => 'Service removed successfully.',
            'data' => ['services' => $this->servicesForApi($lead)],
        ]);
    }

    /** Lead services with plan.id always present. */
    protected function servicesForApi(Lead $lead): array
    {
        return $lead->services()
            ->with(['provider', 'plan'])
            ->orderBy('id')
            ->get()
            ->map(function ($service) {
                $row = $service->toArray();
                $planId = (int) ($service->plan_id ?? 0);
                $row['plan_id'] = $planId ?: null;
                $row['line_total'] = round((float) ($service->quantity ?? 0) * (float) ($service->rate ?? 0), 2);
                if (!empty($row['plan']) && is_array($row['plan'])) {
                    $row['plan']['id'] = (int) ($row['plan']['id'] ?? $planId);
                    $row['plan']['plan_id'] = (int) ($row['plan']['id'] ?? $planId);
                } elseif ($planId > 0) {
                    $row['plan'] = [
                        'id' => $planId,
                        'plan_id' => $planId,
                        'name' => $service->plan?->name ?: $service->plan?->title,
                        'sku' => $service->plan?->slug,
                        'provider_id' => (int) ($service->provider_id ?? 0) ?: null,
                    ];
                }

                return $row;
            })
            ->values()
            ->all();
    }

    public function storeDocuments(Request $request, Lead $lead)
    {
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

        $this->normalizeDocumentUploads($request);
        $this->flattenLeadPayload($request, $lead);
        $this->normalizeDocumentUploads($request);

        if ($request->filled('document_types')) {
            $types = $request->input('document_types');
            if (is_array($types) && isset($types[0])) {
                $request->merge(['document_type' => $types[0]]);
            } elseif (is_string($types)) {
                $request->merge(['document_type' => $types]);
            }
        }

        parent::storeDocuments($request, $lead);
        $lead->refresh();
        $documents = $this->documentsWithUrl($lead);

        return response()->json([
            'success' => true,
            'message' => 'Document added successfully.',
            'data' => [
                'documents' => $documents,
                'lead' => $this->leadDetail($lead),
            ],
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

    /**
     * Lead upload APIs (same flow as web):
     * 1) GET  /api/crm/leads/uploads/sample     → CSV sample
     * 2) POST /api/crm/leads/uploads/preview    → file + column mapping preview
     * 3) POST /api/crm/leads/uploads/confirm    → import_token + mapping → import
     * Or one-shot: POST /api/crm/leads/upload   → file (direct import when no mapping step)
     */
    public function downloadSample()
    {
        return parent::downloadSample();
    }

    public function uploadPreview(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        return parent::uploadPreview($request);
    }

    public function uploadConfirm(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        // Accept token aliases from mobile / React clients
        if (!$request->filled('import_token')) {
            foreach (['token', 'upload_token', 'session_token'] as $alias) {
                if ($request->filled($alias)) {
                    $request->merge(['import_token' => $request->input($alias)]);
                    break;
                }
            }
        }

        if ($request->filled('mapping') && is_string($request->input('mapping'))) {
            $decoded = json_decode((string) $request->input('mapping'), true);
            if (is_array($decoded)) {
                $request->merge(['mapping' => $decoded]);
            }
        }

        return parent::uploadConfirm($request);
    }

    public function upload(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        // Mapping confirm in one call
        if ($request->filled('import_token') && ($request->filled('mapping') || $request->has('mapping'))) {
            return $this->uploadConfirm($request);
        }

        // If client wants preview-first flow, reuse preview when ?preview=1
        if ($request->boolean('preview') || $request->input('mode') === 'preview') {
            return $this->uploadPreview($request);
        }

        $response = parent::upload($request);

        // Parent may return JSON already (api/*)
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            return $response;
        }

        $session = $response instanceof RedirectResponse ? $response->getSession() : null;
        $error = $session?->get('error');
        $bag = $session?->get('errors');
        if (!$error && $bag) {
            $error = method_exists($bag, 'first') ? $bag->first() : null;
        }

        $imported = (int) ($session?->get('success_count') ?? 0);
        $skipped = (int) ($session?->get('skipped_count') ?? 0);
        $rowErrors = $session?->get('import_errors') ?? [];

        if ($error || ($imported === 0 && $skipped > 0)) {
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
                'skipped' => $skipped,
                'errors' => $rowErrors,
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
        if (!$this->crmOwnsLead($lead)) {
            return $this->crmForbiddenOwnData();
        }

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
            $plan = !empty($row['plan_id'])
                ? Plan::where('id', $row['plan_id'])->where('provider_id', $row['provider_id'] ?? null)->first()
                : null;
            if (!$plan) {
                if (!$isInfo || (empty($row['provider_name']) && empty($row['plan_name']))) {
                    if (!empty($row['plan_id'])) {
                        throw ValidationException::withMessages(['plan_id' => 'Selected plan does not belong to the selected provider.']);
                    }
                    continue;
                }

                $service = !empty($row['id']) ? $lead->services()->find($row['id']) : null;
                $data = [
                    'lead_id' => $lead->id,
                    'provider_id' => $row['provider_id'] ?? null,
                    'plan_id' => null,
                    'provider_name' => $row['provider_name'] ?? null,
                    'plan_name' => $row['plan_name'] ?? null,
                    'quote_period' => null,
                    'sku' => $row['sku'] ?? null,
                    'quantity' => $row['quantity'] ?? 1,
                    'rate' => $row['rate'] ?? null,
                    'renewal_date' => $row['renewal_date'] ?? null,
                    'domain' => $this->normalizeDomain($row['domain'] ?? null),
                    'is_info' => true,
                ];

                if ($service) {
                    $service->update($data);
                } else {
                    $service = LeadService::create($data);
                }
                $keep[] = (int) $service->id;
                continue;
            }
            $service = !empty($row['id']) ? $lead->services()->find($row['id']) : null;
            $data = array_filter([
                'quote_period' => $isInfo ? null : ($row['quote_period'] ?? null),
                'sku' => $row['sku'] ?? null,
                'quantity' => $row['quantity'] ?? null,
                'rate' => $row['rate'] ?? null,
                'renewal_date' => $isInfo ? ($row['renewal_date'] ?? null) : null,
                'domain' => $isInfo ? $this->normalizeDomain($row['domain'] ?? null) : null,
                'provider_name' => $isInfo ? (optional($plan->provider)->name) : null,
                'plan_name' => $isInfo ? ($plan->name ?: $plan->title) : null,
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

    protected function validatedContactPayload(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|regex:/^[0-9]{6,15}$/',
            'mobile_code' => 'nullable|string|max:8',
        ]);

        if (!empty($data['mobile'])) {
            $data['mobile'] = preg_replace('/\D+/', '', (string) $data['mobile']);
        }
        $mobileCode = preg_replace('/[^0-9]/', '', (string) ($data['mobile_code'] ?? '91'));
        $data['mobile_code'] = $mobileCode !== '' ? $mobileCode : '91';

        return $data;
    }

    protected function contactForApi(LeadContact $contact): array
    {
        $mobileCode = preg_replace('/[^0-9]/', '', (string) ($contact->mobile_code ?? '91'));
        if ($mobileCode === '') {
            $mobileCode = '91';
        }

        return [
            'id' => (int) $contact->id,
            'lead_id' => (int) $contact->lead_id,
            'name' => $contact->name,
            'designation' => $contact->designation,
            'email' => $contact->email,
            'mobile_code' => $mobileCode,
            'mobile' => $contact->mobile,
            'created_at' => $this->formatApiFollowUpDate($contact->created_at),
            'updated_at' => $this->formatApiFollowUpDate($contact->updated_at),
        ];
    }

    protected function saveContacts(Lead $lead, array $rows): void
    {
        $old = $lead->contacts()->get();
        $keep = [];

        $this->ensureLeadContactColumn('mobile_code', 'varchar(8) NULL');

        foreach ($rows as $row) {
            $mobile = preg_replace('/\D+/', '', (string) ($row['mobile'] ?? '')) ?: null;
            $data = array_filter([
                'name' => trim((string) ($row['name'] ?? '')) ?: null,
                'designation' => trim((string) ($row['designation'] ?? '')) ?: null,
                'email' => trim((string) ($row['email'] ?? '')) ?: null,
                'mobile' => $mobile,
            ]);
            if (!$data) {
                continue;
            }
            $mobileCode = preg_replace('/[^0-9]/', '', (string) ($row['mobile_code'] ?? '91'));
            $data['mobile_code'] = $mobileCode !== '' ? $mobileCode : '91';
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

        foreach ($this->rows($request, 'documents') as $row) {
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
                if (!is_string($stored) || $stored === '') {
                    throw new \RuntimeException('Unable to store uploaded lead document.');
                }
                $documents[] = [
                    'type' => $request->input("document_types.$index", $request->input('document_types.0')) ?: 'Other',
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
        // Nested { "lead": { ... } } bodies from React
        if (is_array($request->input('lead'))) {
            $request->merge($request->input('lead'));
        }

        foreach (['customer_detail', 'address_information', 'domain', 'lead_specification', 'follow_up_detail', 'current_service_info', 'our_service_plan_detail', 'additional_contact', 'documents', 'attachments'] as $key) {
            $decoded = is_string($request->input($key)) ? json_decode($request->input($key), true) : null;
            if (is_array($decoded)) {
                array_walk_recursive($decoded, function (&$value) {
                    $value = $value === '' ? null : $value;
                });
                $request->merge([$key => $decoded]);
            }
        }

        $documentsInput = $request->input('documents');
        $attachmentsInput = $request->input('attachments');
        if (is_array($attachmentsInput) && ($documentsInput === null || $documentsInput === [])) {
            $request->merge(['documents' => $attachmentsInput]);
        }

        // Aliases for follow-up date
        foreach (['follow_up_date_raw', 'followUpDate', 'followup_date', 'next_follow_up'] as $alias) {
            if (!$request->filled('follow_up_date') && $request->filled($alias)) {
                $request->merge(['follow_up_date' => $request->input($alias)]);
            }
        }
        foreach (['follow_up_time_raw', 'followUpTime', 'followup_time'] as $alias) {
            if (!$request->filled('follow_up_time') && $request->filled($alias)) {
                $request->merge(['follow_up_time' => $request->input($alias)]);
            }
        }

        // Documents metadata and uploads both use the public "documents" key.
        if (!$request->hasFile('documents') && $this->sectionSent($request, 'documents')) {
            $request->attributes->set('documents_sync', true);
        }

        foreach (['customer_detail', 'address_information', 'domain', 'lead_specification', 'follow_up_detail'] as $key) {
            if (is_array($request->input($key))) {
                $request->merge($request->input($key));
            }
        }

        foreach (['current_service_info', 'our_service_plan_detail', 'additional_contact', 'documents'] as $key) {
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
            $contacts = $request->input('additional_contact');
            if (is_array($contacts)) {
                $contacts = array_map(function ($row) {
                    if (!is_array($row)) {
                        return $row;
                    }
                    if (array_key_exists('mobile', $row) && $row['mobile'] !== null && $row['mobile'] !== '') {
                        $row['mobile'] = preg_replace('/\D+/', '', (string) $row['mobile']);
                    }
                    $code = preg_replace('/[^0-9]/', '', (string) ($row['mobile_code'] ?? '91'));
                    $row['mobile_code'] = $code !== '' ? $code : '91';

                    return $row;
                }, $contacts);
                $request->merge([
                    'additional_contact' => $contacts,
                    'contacts' => $contacts,
                ]);
            } else {
                $request->merge(['contacts' => $request->additional_contact]);
            }
        }

        if ($request->filled('lead_priority') && ! $request->filled('lead_category')) {
            $request->merge(['lead_category' => $request->lead_priority]);
        }

        foreach ($lead ? ['salutation', 'name', 'designation', 'email', 'mobile', 'mobile_code', 'company_name', 'industry', 'no_of_employees', 'gstin', 'mailing_address', 'country', 'state', 'city', 'pincode', 'assigned_to', 'lead_category', 'lead_source', 'lead_bifurcation', 'lead_status', 'business_type', 'domain_type', 'domain', 'domain_period', 'domain_rate', 'sac', 'domain_start', 'domain_end', 'domain_renewal_date'] : [] as $field) {
            if (blank($request->input($field))) {
                $value = $lead->getAttribute($field);
                if (in_array($field, ['domain_start', 'domain_end', 'domain_renewal_date'], true)) {
                    $value = $this->formatApiDateOnly($value);
                } elseif ($field === 'follow_up_date' && $value) {
                    $value = \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
                }
                $request->merge([$field => $value]);
            }
        }

        if ($request->has('domain_type') && !is_null($request->input('domain_type'))) {
            $type = strtolower(is_string($request->input('domain_type')) ? $request->input('domain_type') : '');
            $request->merge(['domain_type' => str_contains($type, 'new') ? 'new' : (str_contains($type, 'exist') || str_contains($type, 'already') ? 'existing' : null)]);
        }

        // Nested domain.domain_renewal_date → top-level for validate/update
        if (!$request->filled('domain_renewal_date') && is_array($request->input('domain'))) {
            $nestedRenewal = $request->input('domain.domain_renewal_date');
            if ($nestedRenewal !== null && $nestedRenewal !== '') {
                $request->merge(['domain_renewal_date' => $nestedRenewal]);
            }
        }
        if ($request->filled('domain_renewal_date')) {
            try {
                $request->merge([
                    'domain_renewal_date' => \Carbon\Carbon::parse($request->input('domain_renewal_date'))->format('Y-m-d'),
                ]);
            } catch (\Throwable $e) {
                $request->merge([
                    'domain_renewal_date' => substr((string) $request->input('domain_renewal_date'), 0, 10),
                ]);
            }
        }

        $this->normalizeDocumentUploads($request);
    }

    /**
     * Normalize document uploads and document_types.
     */
    protected function normalizeDocumentUploads(Request $request): void
    {
        if ($request->exists('document') || $request->files->has('document')) {
            throw ValidationException::withMessages([
                'documents' => ['Use documents or attachments[] for uploaded files.'],
            ]);
        }

        $collected = [];
        foreach (['documents', 'documents[]', 'attachments', 'attachments[]', 'lead.documents', 'lead.documents[]', 'lead.attachments', 'lead.attachments[]'] as $key) {
            $files = $request->files->get($key);
            if ($files === null) {
                continue;
            }
            foreach (is_array($files) ? $files : [$files] as $file) {
                if ($file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile
                    && !($file instanceof \Illuminate\Http\UploadedFile)) {
                    $file = \Illuminate\Http\UploadedFile::createFromBase($file);
                }
                if (!($file instanceof \Illuminate\Http\UploadedFile)) {
                    continue;
                }
                if (!$file->isValid()) {
                    throw ValidationException::withMessages([
                        'documents' => ['One or more documents failed to upload. Check the server upload size limits and retry.'],
                    ]);
                }
                $collected[] = $file;
            }
        }

        if ($collected !== []) {
            $request->files->set('documents', array_values($collected));
        }
        $request->files->remove('documents[]');
        $request->files->remove('attachments');
        $request->files->remove('attachments[]');
        $leadFiles = $request->files->get('lead');
        if (is_array($leadFiles)) {
            unset($leadFiles['documents'], $leadFiles['attachments'], $leadFiles['documents[]'], $leadFiles['attachments[]']);
            if ($leadFiles === []) {
                $request->files->remove('lead');
            } else {
                $request->files->set('lead', $leadFiles);
            }
        }

        if (!$request->exists('document_types') && $request->filled('document_type')) {
            $request->merge(['document_types' => [$request->input('document_type')]]);
        }

        if (is_string($request->input('document_types'))) {
            $raw = $request->input('document_types');
            $types = json_decode($raw, true);
            $request->merge(['document_types' => is_array($types) ? $types : [$raw]]);
        }
    }

    protected function leadDetail(Lead $lead, ?array $options = null): array
    {
        $lead->load([
            'contacts' => fn ($query) => $query->orderBy('id'),
            'services' => fn ($query) => $query->with(['provider', 'plan'])->orderBy('id'),
        ]);
        $detail = $lead->toArray();
        unset($detail['document']);
        $followRaw = $lead->follow_up_date;
        $detail['follow_up_date'] = $this->formatApiFollowUpDate($followRaw);
        $detail['follow_up_date_raw'] = $followRaw
            ? \Carbon\Carbon::parse($followRaw)->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d H:i:s')
            : null;
        $detail['follow_up_time'] = $followRaw
            ? \Carbon\Carbon::parse($followRaw)->timezone(config('app.timezone', 'Asia/Kolkata'))->format('H:i')
            : null;
        $fuType = strtolower(trim((string) ($lead->follow_up_type ?? '')));
        $detail['follow_up_type'] = in_array($fuType, ['call', 'meeting'], true) ? $fuType : null;
        $detail['follow_up_type_label'] = $detail['follow_up_type'] === 'meeting'
            ? 'Meeting'
            : ($detail['follow_up_type'] === 'call' ? 'Call' : null);
        $detail['meeting_link'] = $detail['follow_up_type'] === 'meeting'
            ? (trim((string) ($lead->meeting_link ?? '')) ?: null)
            : null;
        $detail['follow_up_detail'] = [
            'follow_up_date' => $detail['follow_up_date_raw'],
            'follow_up_time' => $detail['follow_up_time'],
            'follow_up_note' => $lead->follow_up_note,
            'follow_up_type' => $detail['follow_up_type'],
            'follow_up_type_label' => $detail['follow_up_type_label'],
            'meeting_link' => $detail['meeting_link'],
            'follow_up_label' => $detail['follow_up_date'],
        ];
        $detail['created_at'] = $this->formatApiFollowUpDate($detail['created_at'] ?? null);
        $detail['updated_at'] = $this->formatApiFollowUpDate($detail['updated_at'] ?? null);
        $detail['domain_start'] = $this->formatApiDateOnly($lead->domain_start);
        $detail['domain_end'] = $this->formatApiDateOnly($lead->domain_end);
        $detail['domain_renewal_date'] = $this->formatApiDateOnly($lead->domain_renewal_date);
        $detail['additional_contact'] = [];
        $detail['current_service_info'] = [];
        $detail['our_service_plan_detail'] = [];

        foreach ($lead->contacts as $contact) {
            $detail['additional_contact'][] = $this->contactForApi($contact);
        }
        foreach ($lead->services as $service) {
            $row = $service->toArray();
            $planId = (int) ($service->plan_id ?? 0);
            $row['plan_id'] = $planId ?: null;
            $row['provider_id'] = (int) ($service->provider_id ?? 0) ?: null;
            $row['renewal_date'] = $this->formatApiDateOnly($service->renewal_date);
            $row['line_total'] = round((float) ($service->quantity ?? 0) * (float) ($service->rate ?? 0), 2);
            // Nested plan always exposes id for FE selects
            if (!empty($row['plan']) && is_array($row['plan'])) {
                $row['plan']['id'] = (int) ($row['plan']['id'] ?? $planId);
                $row['plan']['plan_id'] = (int) ($row['plan']['id'] ?? $planId);
            } elseif ($planId > 0) {
                $row['plan'] = [
                    'id' => $planId,
                    'plan_id' => $planId,
                    'name' => $service->plan?->name ?: $service->plan?->title,
                    'sku' => $service->plan?->slug,
                    'provider_id' => (int) ($service->provider_id ?? 0) ?: null,
                ];
            }
            if ($service->isCompetitorInfo()) {
                $detail['current_service_info'][] = $row;
            } else {
                $detail['our_service_plan_detail'][] = $row;
            }
        }
        $documents = $this->documentsWithUrl($lead);
        $detail['documents'] = $documents;

        $detail['renewal_detail'] = [
            'domain_renewal_date' => $detail['domain_renewal_date'],
            'domain' => $lead->domain,
            'domain_type' => $lead->domain_type,
            'services' => collect($detail['current_service_info'])
                ->filter(fn ($row) => !empty($row['renewal_date']))
                ->map(fn ($row) => [
                    'id' => $row['id'] ?? null,
                    'provider_id' => $row['provider_id'] ?? null,
                    'plan_id' => $row['plan_id'] ?? null,
                    'plan_name' => $row['plan']['name'] ?? null,
                    'domain' => $row['domain'] ?? null,
                    'renewal_date' => $row['renewal_date'] ?? null,
                ])
                ->values()
                ->all(),
        ];

        // Map CRM Setting names → ids (source, status, bifurcation, priority, designation)
        $options = $options ?? $this->leadDropdowns($lead);
        $detail['lead_source'] = $lead->lead_source;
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

    protected function followUpInputPresent(Request $request): bool
    {
        if ($this->sectionSent($request, 'follow_up_detail')) {
            return true;
        }
        foreach (['follow_up_date', 'follow_up_time', 'follow_up_note', 'follow_up_type', 'meeting_link', 'follow_up_date_raw', 'followUpDate', 'followup_date'] as $key) {
            if ($request->exists($key)) {
                return true;
            }
        }

        return false;
    }

    /** Ensure leads.follow_up_date stores date + time. */
    protected function ensureFollowUpDateColumn(): void
    {
        $this->ensureLeadColumn('follow_up_date', 'timestamp NULL');
        try {
            $type = DB::connection('pgsql_crm')->selectOne(
                "SELECT data_type FROM information_schema.columns
                 WHERE table_schema = current_schema()
                   AND table_name = 'leads'
                   AND column_name = 'follow_up_date'"
            );
            $dataType = strtolower((string) ($type->data_type ?? ''));
            if ($dataType === 'date') {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE leads ALTER COLUMN follow_up_date TYPE timestamp USING follow_up_date::timestamp'
                );
            }
        } catch (\Throwable $e) {
            // ignore — column may already be timestamp
        }
    }

    /** Always write follow-up fields (no isDirty skip). */
    protected function persistFollowUpOnLead(Lead $lead, Request $request, ?array $extra = null): void
    {
        $this->ensureFollowUpDateColumn();
        $this->normalizeFollowUpInput($request);

        $payload = $extra ?? [];
        if ($request->exists('follow_up_date') || $request->filled('follow_up_time') || $this->sectionSent($request, 'follow_up_detail')) {
            $raw = $request->input('follow_up_date');
            if ($raw === null || $raw === '') {
                $payload['follow_up_date'] = null;
            } else {
                try {
                    $payload['follow_up_date'] = \Carbon\Carbon::parse(
                        $raw,
                        config('app.timezone', 'Asia/Kolkata')
                    )->format('Y-m-d H:i:s');
                } catch (\Throwable $e) {
                    $payload['follow_up_date'] = $raw;
                }
            }
        }
        if ($request->exists('follow_up_note') || array_key_exists('follow_up_note', $payload)) {
            $payload['follow_up_note'] = $request->exists('follow_up_note')
                ? $request->input('follow_up_note')
                : ($payload['follow_up_note'] ?? $lead->follow_up_note);
        }

        $this->ensureLeadColumn('follow_up_type', 'varchar(20) NULL');
        $this->ensureLeadColumn('meeting_link', 'varchar(500) NULL');
        if ($request->exists('follow_up_type') || array_key_exists('follow_up_type', $payload)) {
            $type = strtolower(trim((string) (
                $request->exists('follow_up_type')
                    ? $request->input('follow_up_type')
                    : ($payload['follow_up_type'] ?? '')
            )));
            $payload['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
        }

        if ($request->exists('meeting_link') || array_key_exists('meeting_link', $payload)) {
            $type = strtolower(trim((string) ($payload['follow_up_type'] ?? $lead->follow_up_type ?? '')));
            $link = trim((string) (
                $request->exists('meeting_link')
                    ? $request->input('meeting_link')
                    : ($payload['meeting_link'] ?? '')
            ));
            $payload['meeting_link'] = ($type === 'meeting' && $link !== '') ? $link : null;
        }

        // Also keep status / source / assignee when provided (follow-up endpoint)
        foreach (['lead_status', 'lead_source', 'lead_category', 'lead_bifurcation', 'assigned_to'] as $field) {
            if (array_key_exists($field, $payload)) {
                continue;
            }
            if ($request->filled($field)) {
                $payload[$field] = $request->input($field);
            }
        }

        $lead->fill($payload);
        $lead->save();
        $this->saveLeadBifurcation($lead, $request);
        app(FollowUpController::class)->record($lead, [
            'follow_up_date' => $lead->follow_up_date,
            'follow_up_note' => $lead->follow_up_note,
            'follow_up_type' => $lead->follow_up_type,
            'meeting_link' => $lead->meeting_link,
            'lead_status' => $lead->lead_status,
            'assigned_to' => $lead->assigned_to,
        ]);
    }

    /** Combine follow_up_date + follow_up_time into one datetime before save. */
    protected function normalizeFollowUpInput(Request $request): void
    {
        $date = trim((string) $request->input('follow_up_date', ''));
        $time = trim((string) $request->input('follow_up_time', ''));
        if ($date === '' && $time === '') {
            return;
        }

        $tz = config('app.timezone', 'Asia/Kolkata');

        // Display format from API round-trip: "27 Nov 2026 3:21 PM"
        if ($date !== '' && preg_match('/[A-Za-z]/', $date)) {
            try {
                $parsed = \Carbon\Carbon::parse($date, $tz);
                if ($time !== '' && preg_match('/^\d{1,2}:\d{2}/', $time)) {
                    [$h, $m] = array_map('intval', explode(':', $time));
                    $parsed->setTime($h, $m, 0);
                }
                $request->merge(['follow_up_date' => $parsed->format('Y-m-d H:i:s')]);

                return;
            } catch (\Throwable $e) {
                // continue
            }
        }

        if ($date !== '' && str_contains($date, 'T')) {
            $date = str_replace('T', ' ', $date);
        }

        if ($time !== '') {
            if (preg_match('/^\d{1,2}:\d{2}/', $time)) {
                $timePart = strlen($time) >= 8 ? substr($time, 0, 8) : (strlen($time) === 5 ? $time . ':00' : $time . ':00');
            } else {
                try {
                    $timePart = \Carbon\Carbon::parse($time)->format('H:i:s');
                } catch (\Throwable $e) {
                    $timePart = '00:00:00';
                }
            }
            $datePart = $date !== '' ? substr($date, 0, 10) : now($tz)->format('Y-m-d');
            $request->merge(['follow_up_date' => $datePart . ' ' . $timePart]);

            return;
        }

        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $request->merge(['follow_up_date' => $date . ' 00:00:00']);
        } elseif ($date !== '') {
            try {
                $parsed = \Carbon\Carbon::parse($date, $tz);
                $request->merge(['follow_up_date' => $parsed->format('Y-m-d H:i:s')]);
            } catch (\Throwable $e) {
                // leave as-is
            }
        }
    }

    protected function formatApiDateOnly($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return is_string($value) ? substr($value, 0, 10) : null;
        }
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
        $raw = $lead->document;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }
        if (!is_array($raw)) {
            $raw = $raw ? [$raw] : [];
        }

        $documents = [];
        foreach (array_values($raw) as $doc) {
            if ($doc === null || $doc === '') {
                continue;
            }
            if (is_string($doc)) {
                $decoded = json_decode($doc, true);
                $doc = is_array($decoded) ? $decoded : ['type' => 'Other', 'path' => $doc, 'name' => basename($doc)];
            }
            if (!is_array($doc)) {
                continue;
            }
            $path = $this->plainDocumentPath((string) ($doc['path'] ?? ''));
            if ($path === '' && empty($doc['name'])) {
                continue;
            }
            $doc['path'] = $path !== '' ? $path : ($doc['path'] ?? '');
            $doc['name'] = $doc['name'] ?? ($path !== '' ? basename($path) : 'document');
            $doc['type'] = $doc['type'] ?? 'Other';
            $doc['url'] = $path !== '' ? asset('storage/' . ltrim($path, '/')) : null;
            $documents[] = $doc;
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

    /** Short date + time (no ISO T / ms / Z). */
    protected function formatApiFollowUpDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($value)
                ->timezone(config('app.timezone', 'Asia/Kolkata'))
                ->format('d M Y g:i A');
        } catch (\Throwable $e) {
            $clean = preg_replace('/\.\d+/', '', str_replace('T', ' ', rtrim((string) $value, 'Z'))) ?? (string) $value;

            return trim(substr($clean, 0, 16));
        }
    }
}
