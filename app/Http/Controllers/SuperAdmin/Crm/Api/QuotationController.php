<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\QuotationController as WebQuotationController;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;


class QuotationController extends WebQuotationController
{
    public function dealsIndex(Request $request)
    {
        if (!$request->filled('page_no') && !$request->filled('item_per_page') && !$request->filled('per_page') && !$request->filled('page')) {
            $request->attributes->set('deals_show_all', true);
        } else {
            $request->merge([
                'page' => max(1, (int) $request->input('page_no', $request->input('page', 1))),
                'per_page' => max(1, min((int) $request->input('item_per_page', $request->input('per_page', 10)), 100)),
            ]);
        }

        $payload = $this->dealsList($request);
        $deals = $payload['deals'];
        $employees = collect($payload['employees'] ?? [])
            ->map(function ($employee) {
                if (is_object($employee)) {
                    return [
                        'id' => $employee->id ?? null,
                        'name' => $employee->name ?? (string) $employee,
                    ];
                }

                return ['id' => null, 'name' => (string) $employee];
            })
            ->values()
            ->all();

        $dealTypes = $payload['dealTypes'] ?? collect(Quotation::DEAL_TYPES)
            ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])
            ->values()
            ->all();

        $statuses = [
            ['value' => '', 'label' => 'All'],
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'converted', 'label' => 'Converted'],
        ];
        $poStatuses = [
            ['value' => '', 'label' => 'All'],
            ['value' => 'pending', 'label' => 'Pending PO'],
            ['value' => 'po_done', 'label' => 'PO Done'],
            ['value' => 'placed', 'label' => 'Placed'],
        ];
        $dateTypes = [
            ['value' => 'created', 'label' => 'Created Date'],
            ['value' => 'updated', 'label' => 'Updated Date'],
        ];
        $sortOptions = [
            ['value' => 'created_at', 'label' => 'Created'],
            ['value' => 'updated_at', 'label' => 'Updated'],
            ['value' => 'company_name', 'label' => 'Company'],
            ['value' => 'quotation_no', 'label' => 'Quotation No'],
            ['value' => 'total_amount', 'label' => 'Amount'],
            ['value' => 'assigned_to', 'label' => 'Employee'],
            ['value' => 'deal_type', 'label' => 'Deal Type'],
            ['value' => 'plan_name', 'label' => 'Plan'],
        ];

        $applied = [
            'search' => $request->input('search') ?: null,
            'name' => $request->input('search') ?: null,
            'status' => $request->input('status') ?: null,
            'deal_status' => $request->input('status') ?: null,
            'deal_type' => $request->input('deal_type') ?: null,
            'assigned_to' => $request->input('assigned_to') ?: null,
            'employee' => $request->input('assigned_to') ?: null,
            'po_status' => $request->input('po_status') ?: null,
            'date_type' => $payload['dateType'] ?? ($request->input('date_type') ?: 'created'),
            'from' => $request->input('from') ?: null,
            'to' => $request->input('to') ?: null,
            'sort' => $payload['sortColumn'] ?? ($request->input('sort') ?: 'created_at'),
            'sort_dir' => $payload['sortDir'] ?? ($request->input('sort_dir') ?: 'desc'),
            'page_no' => $request->filled('page_no') || $request->filled('item_per_page') || $request->filled('per_page') || $request->filled('page')
                ? (int) $request->input('page', $deals->currentPage())
                : null,
            'item_per_page' => $request->filled('page_no') || $request->filled('item_per_page') || $request->filled('per_page') || $request->filled('page')
                ? (int) $request->input('per_page', $deals->perPage())
                : null,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Deals fetched successfully.',
            'data' => [
                'deals' => collect($deals->items())->map(fn ($row) => $this->dealForApi($row))->values(),
                'pagination' => [
                    'page_no' => $deals->currentPage(),
                    'item_per_page' => $deals->perPage(),
                    'current_page' => $deals->currentPage(),
                    'last_page' => $deals->lastPage(),
                    'per_page' => $deals->perPage(),
                    'total' => $deals->total(),
                    'from' => $deals->firstItem(),
                    'to' => $deals->lastItem(),
                ],
                'employees' => $employees,
                'filters' => [
                    'applied' => $applied,
                    'inputs' => [
                        [
                            'key' => 'search',
                            'label' => 'Search',
                            'type' => 'text',
                            'aliases' => ['name'],
                            'placeholder' => 'Company / quote / email / employee / plan / domain',
                            'value' => $applied['search'],
                        ],
                        [
                            'key' => 'date_type',
                            'label' => 'Date Type',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => $dateTypes,
                            'value' => $applied['date_type'],
                        ],
                        [
                            'key' => 'from',
                            'label' => 'From Date',
                            'type' => 'date',
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['from'],
                        ],
                        [
                            'key' => 'to',
                            'label' => 'To Date',
                            'type' => 'date',
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['to'],
                        ],
                        [
                            'key' => 'status',
                            'label' => 'Deal Status',
                            'type' => 'select',
                            'aliases' => ['deal_status'],
                            'options' => $statuses,
                            'value' => $applied['status'] ?? '',
                        ],
                        [
                            'key' => 'deal_type',
                            'label' => 'Deal Type',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => array_merge([['value' => '', 'label' => 'All']], $dealTypes),
                            'value' => $applied['deal_type'] ?? '',
                        ],
                        [
                            'key' => 'assigned_to',
                            'label' => 'Employee',
                            'type' => 'select',
                            'aliases' => ['employee'],
                            'options' => array_merge(
                                [['value' => '', 'label' => 'All', 'id' => null]],
                                array_map(fn ($e) => [
                                    'value' => $e['name'],
                                    'label' => $e['name'],
                                    'id' => $e['id'],
                                ], $employees)
                            ),
                            'value' => $applied['assigned_to'] ?? '',
                        ],
                        [
                            'key' => 'po_status',
                            'label' => 'PO Status',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => $poStatuses,
                            'value' => $applied['po_status'] ?? '',
                        ],
                        [
                            'key' => 'sort',
                            'label' => 'Sort By',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => $sortOptions,
                            'value' => $applied['sort'],
                        ],
                        [
                            'key' => 'sort_dir',
                            'label' => 'Sort Direction',
                            'type' => 'select',
                            'aliases' => ['direction'],
                            'options' => [
                                ['value' => 'desc', 'label' => 'Descending'],
                                ['value' => 'asc', 'label' => 'Ascending'],
                            ],
                            'value' => $applied['sort_dir'],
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
                    'statuses' => $statuses,
                    'deal_types' => $dealTypes,
                    'po_statuses' => $poStatuses,
                    'date_types' => $dateTypes,
                    'sort_options' => $sortOptions,
                    'employees' => $employees,
                    'params' => [
                        'search' => 'company / quote / email / employee / plan / domain (alias: name)',
                        'date_type' => 'created | updated',
                        'from' => 'YYYY-MM-DD',
                        'to' => 'YYYY-MM-DD',
                        'status' => 'pending | converted (alias: deal_status)',
                        'deal_type' => 'new | license_addon | renewal | upgrade | downgrade | partial_upgrade',
                        'assigned_to' => 'employee name (alias: employee)',
                        'po_status' => 'pending | po_done | placed',
                        'sort' => 'created_at | updated_at | company_name | quotation_no | total_amount | assigned_to | deal_type | plan_name',
                        'sort_dir' => 'asc | desc (alias: direction)',
                        'page_no' => 'page number (omit with item_per_page to return all)',
                        'item_per_page' => '1-100',
                    ],
                ],
            ],
        ]);
    }

    public function dealsShow(Quotation $quotation)
    {
        if (!$quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'This quotation is not a deal yet. Quotation and invoice must both be approved.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Deal fetched successfully.',
            'data' => $this->dealDetailForApi($quotation),
        ]);
    }

    /** Activate deal (same as former convert-to-order). Requires PO first. */
    public function dealsConvert(Request $request, Quotation $quotation)
    {
        if (!$quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'Quotation and invoice must both be approved.',
            ], 422);
        }

        $this->ensureDealPoColumns();
        if (!$this->dealHasPo($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Generate or upload PO first, then activate the order.',
            ], 422);
        }

        $request->validate([
            'start_date' => 'required|date',
            'billing_cycle' => 'nullable|in:Monthly,Quarterly,Half Yearly,Yearly,3 Yearly',
        ], [
            'start_date.required' => 'Start date is required to activate the deal.',
        ]);

        try {
            $order = $this->convertDealIfNeeded(
                $quotation,
                $request->input('start_date'),
                $request->input('billing_cycle')
            );
        } catch (\Throwable $e) {
            Log::error('CRM deal activate failed', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not activate CRM order: ' . $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'CRM order ' . $order['order_no'] . ' activated.',
            'data' => $this->dealDetailForApi($quotation->fresh()),
        ]);
    }

    public function dealsActivate(Request $request, Quotation $quotation)
    {
        return $this->dealsConvert($request, $quotation);
    }

    public function dealsSavePo(Request $request, Quotation $quotation)
    {
        if (!$quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'Quotation and invoice must both be approved.',
            ], 422);
        }

        $this->ensureDealPoColumns();
        $mode = $request->input('po_mode') === 'uploaded' ? 'uploaded' : 'generated';

        $request->validate([
            'po_number' => $mode === 'uploaded' ? 'required|string|max:80' : 'nullable|string|max:80',
            'po_date' => 'nullable|date',
            'po_document' => $mode === 'uploaded' ? 'required|file|mimes:pdf|max:5120' : 'nullable|file|mimes:pdf|max:5120',
        ]);

        $row = DB::connection('pgsql_crm')->table('crm_orders')->where('quotation_id', $quotation->id)->first();
        if (!$row && (int) $quotation->order_id > 0) {
            $row = DB::connection('pgsql_crm')->table('crm_orders')->where('id', (int) $quotation->order_id)->first();
        }

        $poNumber = trim((string) $request->input('po_number'));
        // Upload: required. Generate: optional (no auto-prefill).
        $poNumber = $poNumber !== '' ? $poNumber : null;
        $poDate = $request->filled('po_date') ? $request->input('po_date') : now()->toDateString();
        $poAmount = round((float) ($this->dealInvoiceTotals($quotation)['grand_total']
            ?? $row->total_amount
            ?? $quotation->total_amount
            ?? 0), 2);
        $relativePath = null;
        $pdfPoLabel = $poNumber ?: ('PO-' . ($row->order_no ?? $quotation->quotation_no ?: $quotation->id));

        if ($mode === 'uploaded') {
            $file = $request->file('po_document');
            $relativePath = 'crm_pos/q' . $quotation->id . '_upload.pdf';
            Storage::disk('public')->put($relativePath, (string) file_get_contents($file->getRealPath()));
        } else {
            $relativePath = $this->storeGeneratedDealPoPdf($quotation, $pdfPoLabel);
        }

        $poData = [
            'po_mode' => $mode,
            'po_number' => $poNumber,
            'po_date' => $poDate,
            'po_amount' => $poAmount,
            'po_document_url' => $relativePath,
            'po_journey_status' => 'po_done',
        ];

        $quotation->update($poData);

        if ($row) {
            DB::connection('pgsql_crm')->table('crm_orders')->where('id', $row->id)->update($poData + [
                'updated_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => ($mode === 'uploaded' ? 'PO uploaded.' : 'PO generated.') . ' Next: activate the order.',
            'data' => $this->dealDetailForApi($quotation->fresh()),
        ]);
    }

    public function dealsPo(Quotation $quotation)
    {
        return $this->dealPoPdf($quotation);
    }

    public function index(Request $request)
    {
        if ($request->filled('id')) {
            $quotation = Quotation::findOrFail($request->id);

            return response()->json([
                'success' => true,
                'message' => 'Quotation fetched successfully.',
                'data' => $this->quotationDetailPayload($quotation),
            ]);
        }

        // Aliases for React / Postman
        if (!$request->filled('search') && $request->filled('name')) {
            $request->merge(['search' => $request->input('name')]);
        }

        [$quotations, $tab, $status, $statusCounts] = $this->quotationList($request);
        $tab = $tab ?: 'all';
        $status = $status ?: null;

        $tabs = [
            ['value' => 'all', 'label' => 'All'],
            ['value' => 'discount', 'label' => 'Discount Status'],
            ['value' => 'email', 'label' => 'Customer Status'],
        ];

        $dateTypes = [
            ['value' => 'created', 'label' => 'Created Date'],
            ['value' => 'sent', 'label' => 'Shared Date'],
            ['value' => 'follow_up', 'label' => 'Follow Up Date'],
        ];

        // Status options depend on tab (same as web)
        if ($tab === 'discount') {
            $statuses = [
                ['value' => 'pending', 'label' => 'Pending Requests'],
                ['value' => 'approved', 'label' => 'Approved Requests'],
                ['value' => 'all', 'label' => 'All Requests'],
            ];
        } elseif ($tab === 'email') {
            $statuses = [
                ['value' => '', 'label' => 'All'],
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ];
        } else {
            $statuses = [
                ['value' => '', 'label' => 'Select'],
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
                ['value' => 'expired', 'label' => 'Expired'],
                ['value' => 'accepted', 'label' => 'Accepted'],
            ];
        }

        $applied = [
            'tab' => $tab,
            'status' => $status,
            'search' => $request->input('search') ?: null,
            'name' => $request->input('search') ?: null,
            'date_type' => $request->input('date_type') ?: null,
            'from' => $request->input('from') ?: null,
            'to' => $request->input('to') ?: null,
            'page' => $quotations->currentPage(),
            'per_page' => $quotations->perPage(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Quotations fetched successfully.',
            'data' => [
                'quotations' => collect($quotations->items())
                    ->map(fn ($row) => $this->quotationForApi($row))
                    ->values(),
                'pagination' => [
                    'page_no' => $quotations->currentPage(),
                    'item_per_page' => $quotations->perPage(),
                    'current_page' => $quotations->currentPage(),
                    'last_page' => $quotations->lastPage(),
                    'per_page' => $quotations->perPage(),
                    'total' => $quotations->total(),
                    'from' => $quotations->firstItem(),
                    'to' => $quotations->lastItem(),
                ],
                'status_counts' => $statusCounts,
                'filters' => [
                    'applied' => $applied,
                    'inputs' => [
                        [
                            'key' => 'tab',
                            'label' => 'Tab',
                            'type' => 'select',
                            'options' => $tabs,
                            'value' => $applied['tab'],
                        ],
                        [
                            'key' => 'search',
                            'label' => 'Search',
                            'type' => 'text',
                            'aliases' => ['name'],
                            'placeholder' => 'Search by quotation / company / email / lead',
                            'value' => $applied['search'],
                        ],
                        [
                            'key' => 'date_type',
                            'label' => 'Date Type',
                            'type' => 'select',
                            'options' => $dateTypes,
                            'value' => $applied['date_type'],
                        ],
                        [
                            'key' => 'from',
                            'label' => 'From Date',
                            'type' => 'date',
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['from'],
                        ],
                        [
                            'key' => 'to',
                            'label' => 'To Date',
                            'type' => 'date',
                            'format' => 'YYYY-MM-DD',
                            'value' => $applied['to'],
                        ],
                        [
                            'key' => 'status',
                            'label' => 'Status',
                            'type' => 'select',
                            'options' => $statuses,
                            'value' => $applied['status'] ?? '',
                        ],
                    ],
                    'tabs' => $tabs,
                    'date_types' => $dateTypes,
                    'statuses' => $statuses,
                    'params' => [
                        'tab' => 'all | discount | email',
                        'search' => 'quotation / company / email / lead (alias: name)',
                        'date_type' => 'created | sent | follow_up',
                        'from' => 'YYYY-MM-DD',
                        'to' => 'YYYY-MM-DD',
                        'status' => 'depends on tab — all: pending|approved|rejected|expired|accepted; discount: pending|approved|all; email: pending|approved|rejected',
                    ],
                ],
            ],
        ]);
    }

    public function gstin(Request $request)
    {
        return app(\App\Http\Controllers\Auth\AuthController::class)->searchGstinforapi();
    }

    public function create(Request $request)
    {
        $data = $this->quotationFormState($request);

        return response()->json([
            'success' => true,
            'message' => 'Send this body to POST /api/crm/quotation-create (multipart/form-data when needed).',
            'data' => [
                'sample' => [
                    'order_type' => 'new',
                    'lead_id' => null,
                    'salutation' => 'Mr',
                    'name' => '',
                    'company_name' => '',
                    'gstin' => '',
                    'email' => '',
                    'mobile_code' => '91',
                    'mobile' => '',
                    'discount' => 0,
                    'domain_type' => '',
                    'domain_name' => '',
                    'domain_rate' => null,
                    'sac' => '',
                    'domain_start' => '',
                    'domain_end' => '',
                    'plans' => [
                        [
                            'provider_id' => null,
                            'plan_id' => null,
                            'quote_period' => 'Yearly',
                            'billing_start_date' => '',
                            'sku' => '',
                            'quantity' => 1,
                            'rate' => null,
                        ],
                    ],
                ],
                'lead' => $data['lead'],
                'services' => $data['services'],
                'domain_plans' => $data['domainPlans'] ?? [],
                'active_order_domains' => $data['activeOrderDomains'] ?? [],
                'leads' => $data['leads'],
                'providers' => $data['providers'],
                'plans' => $this->planList($data['providerPlans'] ?? []),
                'max_discount' => $this->employeeDiscountCap($this->currentCrmUser()),
                'options' => [
                    'salutation' => ['Mr', 'Mrs', 'Ms'],
                    'domain_type' => ['existing', 'new'],
                    'quote_period' => ['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'],
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'deal_type' => 'new',
            'order_type' => 'new',
        ]);
    
        $lead = $this->resolveQuotationLead($request);
    
        if ($lead) {
            $request->merge([
                'lead_id' => $lead->id,
            ]);
        }
    
        parent::store($request);
    
        $quotation = Quotation::where('email', $request->email)
            ->latest('id')
            ->first();
    
        return response()->json([
            'success' => true,
            'message' => 'Quotation saved.',
            'data' => [
                'quotation' => $this->quotationForApi($quotation),
            ],
        ], 201);
    }

    public function show(Quotation $quotation)
    {
        return response()->json([
            'success' => true,
            'message' => 'Quotation fetched successfully.',
            'data' => $this->quotationDetailPayload($quotation),
        ]);
    }

    public function update(Request $request, Quotation $quotation)
    {
        $request->merge(['deal_type' => 'new', 'order_type' => 'new']);
        $result = $this->updateQuotation($request, $quotation);

        if (!empty($result['error'])) {
            return response()->json(['success' => false, 'message' => $result['error']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => ['quotation' => $this->quotationForApi($result['quotation'])],
        ]);
    }

    public function updateStatuses(Request $request, Quotation $quotation)
    {
        // Accept web words (Not shared / Shared / Approved / …) as well as keys
        if ($request->filled('quotation_status')) {
            $request->merge([
                'quotation_status' => $this->normalizeQuotationStatusInput($request->input('quotation_status')),
            ]);
        }
        if ($request->filled('invoice_status')) {
            $request->merge([
                'invoice_status' => $this->normalizeInvoiceStatusInput($request->input('invoice_status')),
            ]);
        }

        $quotation = $this->saveQuotationStatuses($request, $quotation);
        $quotationData = $this->quotationForApi($quotation);

        return response()->json([
            'success' => true,
            'message' => 'Quotation status updated.',
            'data' => [
                'quotation' => $quotationData,
                'status_options' => $this->quotationStatusOptions(),
            ],
        ]);
    }

   
public function activity(Quotation $quotation)
{
    $respondentName = function ($email) use ($quotation) {
        $email = strtolower(trim((string) $email));
        $customerEmail = strtolower(trim((string) $quotation->email));

        return $email !== '' && $email === $customerEmail
            ? $quotation->name
            : null;
    };

    [$quoteStatus, $invoiceStatus] =
        $this->normalizedQuoteStatuses($quotation);
    $invoiceRespondentEmail = $quotation->invoice_responded_email
        ?: $quotation->responded_email;

    $timelineEvents = collect($this->quotationTimelineEvents($quotation));
    $quotationSendCount = $timelineEvents->contains(function ($event) {
        return in_array($event['type'], ['sent', 'approved', 'rejected'], true);
    }) ? 1 : 0;
    $invoiceSendCount = $timelineEvents->contains(function ($event) {
        return in_array($event['type'], [
            'invoice_sent',
            'invoice_approved',
            'invoice_rejected',
        ], true);
    }) ? 1 : 0;

    $events = $timelineEvents
        ->map(function ($event) use ($quotation, $respondentName) {
            $event['quotation_id'] = (int) $quotation->id;
            $event['quotation_number'] = $quotation->quotation_no;
            $event['quotation_version'] =
                (int) ($quotation->version_no ?? 1);

            if (in_array($event['type'], [
                'approved',
                'rejected',
                'invoice_approved',
                'invoice_rejected',
            ], true)) {
                $event['response'] = str_replace('invoice_', '', $event['type']);
                $event['responded_by_name'] =
                    $respondentName($event['emails'][0] ?? null);
            }

            return $event;
        })
        ->values();

    return response()->json([
        'success' => true,
        'message' => 'Quotation activity history fetched successfully.',
        'data' => [
            'quotation' => [
                'id' => (int) $quotation->id,
                'number' => $quotation->quotation_no,
                'customer' => $quotation->name,
                'status' => $quoteStatus,
                'status_label' => $this->quotationStatusLabel($quoteStatus),
                'send_count' => $quotationSendCount,
                'response' => in_array($quoteStatus, ['approved', 'rejected'], true)
                    ? $quoteStatus
                    : null,
                'responded_by' => in_array($quoteStatus, ['approved', 'rejected'], true) ? [
                    'name' => $respondentName($quotation->responded_email),
                    'email' => $quotation->responded_email,
                ] : null,
                'responded_at' => $quotation->responded_at,
            ],
            'invoice' => [
                'status' => $invoiceStatus,
                'status_label' => $this->invoiceStatusLabel($invoiceStatus),
                'send_count' => $invoiceSendCount,
                'response' => in_array($invoiceStatus, ['approved', 'rejected'], true)
                    ? $invoiceStatus
                    : null,
                'responded_by' => in_array($invoiceStatus, ['approved', 'rejected'], true) ? [
                    'name' => $respondentName($invoiceRespondentEmail),
                    'email' => $invoiceRespondentEmail,
                ] : null,
                'responded_at' => $quotation->invoice_responded_at,
            ],
            'status_options' => $this->quotationStatusOptions(),
            'activity_timeline' => $events->all(),
        ],
    ]);
}

    public function discountRequest(Request $request, Quotation $quotation)
    {
        $result = $this->requestDiscount($request, $quotation);
        if (!empty($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
                'data' => [
                    'employees' => $this->discountApproverOptions(),
                ],
            ], $result['code'] ?? 422);
        }

        $quotation = $result['quotation'];

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'quotation' => $this->quotationForApi($quotation),
                'employees' => $this->discountApproverOptions(),
                'remark' => $quotation->discount_remark,
                'employee' => $quotation->discount_approver_name,
                'employee_id' => $quotation->discount_approver_id ? (int) $quotation->discount_approver_id : null,
                'requested_discount' => $quotation->requested_discount !== null ? (float) $quotation->requested_discount : null,
            ],
        ]);
    }

    public function discountRequestShow(Quotation $quotation)
    {
        $this->ensureDiscountColumns();
        $user = $this->currentCrmUser();
        $cap = $this->employeeDiscountCap($user);
        $employees = $this->discountApproverOptions();

        return response()->json([
            'success' => true,
            'message' => 'Discount request fetched.',
            'data' => [
                'max_discount' => $cap,
                'allowed_discount' => $this->allowedDiscount($quotation, $user),
                'discount' => (float) $quotation->discount,
                'requested_discount' => $quotation->requested_discount !== null ? (float) $quotation->requested_discount : null,
                'approved_discount' => $quotation->approved_discount !== null ? (float) $quotation->approved_discount : null,
                'discount_status' => $quotation->discount_status,
                'remark' => $quotation->discount_remark,
                'employee' => $quotation->discount_approver_name,
                'employee_id' => $quotation->discount_approver_id ? (int) $quotation->discount_approver_id : null,
                'can_approve' => $this->canApproveDiscount($quotation, $user),
                // Same fields as "SEND FOR MORE DISCOUNT" modal
                'form' => [
                    'title' => 'SEND FOR MORE DISCOUNT',
                    'fields' => [
                        [
                            'key' => 'employee',
                            'label' => 'Employee',
                            'type' => 'select',
                            'required' => false,
                            'aliases' => ['approver'],
                            'options' => $employees,
                            'value' => $quotation->discount_approver_id
                                ? (string) $quotation->discount_approver_id
                                : ($quotation->discount_approver_name ?: null),
                        ],
                        [
                            'key' => 'requested_discount',
                            'label' => 'Requested Discount (%)',
                            'type' => 'number',
                            'required' => true,
                            'aliases' => ['discount'],
                            'min' => 0,
                            'max' => 100,
                            'step' => 0.01,
                            'value' => $quotation->requested_discount !== null ? (float) $quotation->requested_discount : null,
                        ],
                        [
                            'key' => 'remark',
                            'label' => 'Remark',
                            'type' => 'textarea',
                            'required' => false,
                            'aliases' => ['note'],
                            'value' => $quotation->discount_remark,
                        ],
                    ],
                ],
                'employees' => $employees,
            ],
        ]);
    }

    /** Alias → full discount request listing. */
    public function discountPending(Request $request)
    {
        if (!$request->filled('status')) {
            $request->merge(['status' => 'pending']);
        }

        return $this->discountRequests($request);
    }

    /**
     * Discount request listing (same as web Discount Status tab).
     * Query: status=pending|approved|rejected|all, search, page_no, item_per_page
     */
    public function discountRequests(Request $request)
    {
        $this->ensureDiscountColumns();
        $user = $this->currentCrmUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if (!$request->filled('search') && $request->filled('name')) {
            $request->merge(['search' => $request->input('name')]);
        }

        $status = strtolower(trim((string) $request->input('status', 'pending')));
        if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
            $status = match ($status) {
                'approve' => 'approved',
                'reject' => 'rejected',
                '' => 'pending',
                default => 'pending',
            };
        }

        $query = Quotation::query()
            ->whereNotNull('requested_discount')
            ->whereNotNull('discount_status')
            ->where('discount_status', '!=', '');

        if ($status !== 'all') {
            $query->whereRaw('LOWER(TRIM(discount_status)) = ?', [$status]);
        } else {
            $query->whereRaw("LOWER(TRIM(discount_status)) IN ('pending', 'approved', 'rejected')");
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'ilike', "%{$search}%")
                    ->orWhere('name', 'ilike', "%{$search}%")
                    ->orWhere('quotation_no', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('assigned_to', 'ilike', "%{$search}%");
            });
        }

        $email = strtolower(trim((string) $user->email));
        $role = strtolower(trim((string) ($user->role ?? '')));
        // Executives only see their own requests; managers/admins see requests they can decide
        $isApproverRole = in_array($role, ['admin', 'manager', 'super_admin', 'superadmin'], true);

        $page = max(1, (int) $request->input('page_no', $request->input('page', 1)));
        $perPage = max(1, min((int) $request->input('item_per_page', $request->input('per_page', 10)), 100));

        // Load a wider window then filter by visibility, then paginate in memory for small volumes
        $rows = (clone $query)->latest('id')->limit(500)->get();

        $items = $rows->filter(function (Quotation $q) use ($user, $email, $isApproverRole) {
            if ((int) $q->discount_requested_by === (int) $user->id) {
                return true;
            }
            if (!$isApproverRole && $email === '') {
                return false;
            }
            $requester = CrmUser::find($q->discount_requested_by);
            if (!$requester) {
                return $isApproverRole;
            }
            $allowed = $this->discountApproverEmails($requester);

            return in_array($email, $allowed, true) || $isApproverRole;
        })->values();

        $total = $items->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $slice = $items->slice(($page - 1) * $perPage, $perPage)->values();

        $mapped = $slice->map(function (Quotation $q) use ($user) {
            $requester = CrmUser::find($q->discount_requested_by);
            $statusKey = strtolower(trim((string) $q->discount_status));

            return [
                'id' => (int) $q->id,
                'quotation_no' => $q->quotation_no,
                'company_name' => $q->company_name,
                'name' => $q->name,
                'email' => $q->email,
                'assigned_to' => $q->assigned_to,
                'discount' => (float) $q->discount,
                'requested_discount' => $q->requested_discount !== null ? (float) $q->requested_discount : null,
                'approved_discount' => $q->approved_discount !== null ? (float) $q->approved_discount : null,
                'remark' => $q->discount_remark,
                'employee' => $q->discount_approver_name,
                'employee_id' => $q->discount_approver_id ? (int) $q->discount_approver_id : null,
                'discount_status' => $statusKey,
                'discount_status_label' => match ($statusKey) {
                    'approved' => 'Approved',
                    'rejected' => 'Rejected',
                    'pending' => 'Pending',
                    default => ucfirst($statusKey ?: 'Pending'),
                },
                'can_approve' => $this->canApproveDiscount($q, $user),
                'requested_by' => $requester ? [
                    'id' => (int) $requester->id,
                    'name' => $requester->name,
                    'email' => $requester->email,
                ] : null,
                'discount_decided_by' => $q->discount_decided_by,
                'discount_decided_at' => optional($q->discount_decided_at)?->toDateTimeString(),
                'created_at' => optional($q->created_at)?->toDateTimeString(),
                'updated_at' => optional($q->updated_at)?->toDateTimeString(),
            ];
        });

        $countsBase = Quotation::query()
            ->whereNotNull('requested_discount')
            ->whereNotNull('discount_status');
        $statusCounts = [
            'pending' => (clone $countsBase)->whereRaw("LOWER(TRIM(discount_status)) = 'pending'")->count(),
            'approved' => (clone $countsBase)->whereRaw("LOWER(TRIM(discount_status)) = 'approved'")->count(),
            'rejected' => (clone $countsBase)->whereRaw("LOWER(TRIM(discount_status)) = 'rejected'")->count(),
            'all' => (clone $countsBase)->whereRaw("LOWER(TRIM(discount_status)) IN ('pending', 'approved', 'rejected')")->count(),
        ];

        $statusOptions = [
            ['value' => 'pending', 'label' => 'Pending Requests'],
            ['value' => 'approved', 'label' => 'Approved Requests'],
            ['value' => 'rejected', 'label' => 'Rejected Requests'],
            ['value' => 'all', 'label' => 'All Requests'],
        ];

        $applied = [
            'status' => $status,
            'search' => $request->input('search') ?: null,
            'page_no' => $page,
            'item_per_page' => $perPage,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Discount requests fetched.',
            'data' => [
                'items' => $mapped,
                'count' => $mapped->count(),
                'pagination' => [
                    'page_no' => $page,
                    'item_per_page' => $perPage,
                    'current_page' => $page,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                ],
                'status_counts' => $statusCounts,
                'filters' => [
                    'applied' => $applied,
                    'inputs' => [
                        [
                            'key' => 'status',
                            'label' => 'Status',
                            'type' => 'select',
                            'options' => $statusOptions,
                            'value' => $status,
                        ],
                        [
                            'key' => 'search',
                            'label' => 'Search',
                            'type' => 'text',
                            'aliases' => ['name'],
                            'placeholder' => 'Quotation / company / email / employee',
                            'value' => $applied['search'],
                        ],
                        [
                            'key' => 'page_no',
                            'label' => 'Page',
                            'type' => 'number',
                            'value' => $page,
                        ],
                        [
                            'key' => 'item_per_page',
                            'label' => 'Items Per Page',
                            'type' => 'number',
                            'value' => $perPage,
                        ],
                    ],
                    'statuses' => $statusOptions,
                    'params' => [
                        'status' => 'pending | approved | rejected | all',
                        'search' => 'quotation / company / email (alias: name)',
                        'page_no' => 'page number',
                        'item_per_page' => '1-100',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Approve or reject discount in one API.
     * Body: { "action": "approve" } or { "action": "reject" }
     * (aliases: status, decision)
     */
    public function discountRespond(Request $request, Quotation $quotation)
    {
        $user = $this->currentCrmUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $raw = strtolower(trim((string) (
            $request->input('action')
            ?? $request->input('status')
            ?? $request->input('decision')
            ?? ''
        )));
        $raw = str_replace(['-', ' '], '_', $raw);

        $action = match ($raw) {
            'approve', 'approved', 'accept', 'accepted', 'yes' => 'approve',
            'reject', 'rejected', 'decline', 'declined', 'no' => 'reject',
            default => null,
        };

        if ($action === null) {
            return response()->json([
                'success' => false,
                'message' => 'action is required: approve or reject.',
            ], 422);
        }

        $email = strtolower(trim((string) $user->email));
        $result = $this->decideDiscount($quotation, $action, $email);
        if (!empty($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $result['code'] ?? 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'action' => $action,
                'quotation' => $this->quotationForApi($result['quotation']),
            ],
        ]);
    }

    protected function canApproveDiscount(Quotation $quotation, ?CrmUser $user): bool
    {
        if (!$user || strtolower((string) $quotation->discount_status) !== 'pending') {
            return false;
        }
        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return false;
        }
        if (!empty($quotation->discount_approver_id) && (int) $quotation->discount_approver_id === (int) $user->id) {
            return true;
        }
        $requester = CrmUser::find($quotation->discount_requested_by);
        if (!$requester) {
            return false;
        }

        return in_array($email, $this->discountApproverEmails($requester), true);
    }

    public function send(Request $request)
    {
        $result = $this->sendQuotationMail($request);

        if (!empty($result['error'])) {
            return response()->json(['success' => false, 'message' => $result['error']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
        ]);
    }

    public function invoice(Quotation $quotation)
    {
        $data = $this->invoiceState($quotation);

        if (!empty($data['error'])) {
            return response()->json(['success' => false, 'message' => $data['error']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Invoice fetched successfully.',
            'data' => [
                'quotation' => $this->quotationForApi($data['quotation']),
                'invoice_no' => $data['invoiceNo'],
                'invoice_date' => $data['invoiceDate'],
                'tax_type' => $data['taxType'],
                'discount_amount' => $data['discountAmount'],
                'igst_total' => $data['igstTotal'],
                'cgst_total' => $data['cgstTotal'],
                'sgst_total' => $data['sgstTotal'],
                'grand_total' => $data['grandTotal'],
                'amount_in_words' => $data['amtWords'],
            ],
        ]);
    }

    public function download(Quotation $quotation)
    {
        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $binary = $this->htmlToPdf($this->quotationPdfHtml($quotation, $sheets));
    
        if (!$binary) {
            return response()->json([
                'success' => false,
                'message' => 'Quotation PDF generation failed.',
            ], 500);
        }
    
        $name = 'quotation-' . preg_replace(
            '/[^A-Za-z0-9\-]+/', '-',
            $quotation->quotation_no ?: (string) $quotation->id
        ) . '.pdf';
    
        Storage::disk('local')->put('quotations/' . $name, $binary);
    
        return response()->json([
            'success' => true,
            'message' => 'Quotation generated successfully.',
            'data' => [
                'quotation_url' => route('crm.quotations.serve', ['quotation' => $quotation->id]),
                'file_name'     => $name,
            ],
        ]);
    }
public function serveQuotation(Quotation $quotation)
{
    $name = 'quotation-' . preg_replace(
        '/[^A-Za-z0-9\-]+/', '-',
        $quotation->quotation_no ?: (string) $quotation->id
    ) . '.pdf';

    $path = 'quotations/' . $name;

    if (!Storage::disk('local')->exists($path)) {
        return response()->json([
            'success' => false,
            'message' => 'Quotation file not found. Generate it first.',
        ], 404);
    }

    return Storage::disk('local')->download($path, $name, [
        'Content-Type' => 'application/pdf',
    ]);
}
    public function downloadInvoice(Quotation $quotation)
    {
        if (!$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice is available after the quotation is approved.',
            ], 422);
        }
    
        $data = $this->invoiceViewData($quotation, true);
        $html = view('superadmin.crm.quotations.invoice', $data)->render();
        $binary = $this->htmlToPdf($html);
    
        if (!$binary) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice PDF generation failed.',
            ], 500);
        }
    
        $name = 'invoice-' . preg_replace(
            '/[^A-Za-z0-9\-]+/',
            '-',
            $quotation->quotation_no ?: (string) $quotation->id
        ) . '.pdf';
    
        // Save the generated PDF temporarily
        $path = 'invoices/' . $name;
    
        Storage::disk('local')->put($path, $binary);
    
        // Return a URL to the API endpoint that serves the PDF
        return response()->json([
            'success' => true,
            'message' => 'Invoice generated successfully.',
            'data' => [
                'invoice_url' => route(
                    'crm.quotations.invoice',
                    ['quotation' => $quotation->id]
                ),
            ],
        ]);
    }
    public function serveInvoice(Quotation $quotation)
    {
        $name = 'invoice-' . preg_replace(
            '/[^A-Za-z0-9\-]+/',
            '-',
            $quotation->quotation_no ?: (string) $quotation->id
        ) . '.pdf';
    
        $path = 'invoices/' . $name;
    
        if (!Storage::disk('local')->exists($path)) {   
            return response()->json([
                'success' => false,
                'message' => 'Invoice file not found. Generate the invoice first.',
            ], 404);
        }
    
        return Storage::disk('local')->download($path, $name, [
            'Content-Type' => 'application/pdf',
        ]);
    }
    public function sendInvoice(Request $request)
    {
        $result = $this->sendInvoiceMail($request);

        if (!empty($result['error'])) {
            return response()->json(['success' => false, 'message' => $result['error']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
        ]);
    }

    protected function planList($grouped): array
    {
        return collect($grouped)
            ->flatMap(function ($group, $providerId) {
                return collect($group)->map(function ($plan) use ($providerId) {
                    $plan = (array) $plan;
                    $plan['provider_id'] = (int) ($plan['provider_id'] ?? $providerId);

                    return $plan;
                });
            })
            ->values()
            ->all();
    }

    protected function quotationDetailPayload(Quotation $quotation): array
    {
        $data = $this->quotationDetail($quotation);
        $siblings = collect($data['siblingQuotes'])->unique('id')->values();
        if ($siblings->isEmpty()) {
            $siblings = collect([$quotation]);
        }

        $rows = $siblings->map(function ($row) {
            $payload = $this->quotationForApi($row) ?? [];
            $payload['version_no'] = (int) ($row->version_no ?? 1);
            $payload['version_total'] = (int) ($row->version_total ?? 1);
            $payload['is_latest_version'] = (bool) ($row->is_latest_version ?? true);
            $payload['is_latest'] = $payload['is_latest_version'];
            $payload['is_locked'] = (bool) $row->isLocked();
            $payload['events'] = $this->quotationTimelineEvents($row);

            return $payload;
        })->values();

        return ['quotation' => $rows];
    }
    public function emailSuggestions(Request $request)
{
    $search = strtolower(trim($request->query('q', '')));

    $leads = Lead::with([
        'contacts:id,lead_id,name,email,mobile'
    ])->get([
        'id',
        'company_name',
        'name',
        'email'
    ]);

    $rows = [];
    $seen = [];

    foreach ($leads as $lead) {

        $leadLabel = collect([
            $lead->company_name,
            $lead->name
        ])->filter()->implode(' — ');

        $leadLabel = $leadLabel ?: 'Lead #' . $lead->id;

        // Lead email
        if (!empty($lead->email)) {
            $rows[] = [
                'value' => trim($lead->email),
                'meta' => $leadLabel,
                'lead_id' => $lead->id,
            ];
        }

        // Contact emails
        foreach ($lead->contacts as $contact) {
            if (!empty($contact->email)) {
                $rows[] = [
                    'value' => trim($contact->email),
                    'meta' => $leadLabel,
                    'lead_id' => $lead->id,
                ];
            }
        }
    }

    // Remove duplicate emails (case-insensitive)
    $rows = collect($rows)
        ->filter(function ($row) use (&$seen) {
            $email = strtolower($row['value']);

            if (isset($seen[$email])) {
                return false;
            }

            $seen[$email] = true;

            return true;
        });

    // Apply optional search
    if ($search !== '') {
        $rows = $rows->filter(function ($row) use ($search) {
            return str_contains(strtolower($row['value']), $search)
                || str_contains(strtolower($row['meta']), $search);
        });
    }

    return response()->json([
        'success' => true,
        'message' => 'Email suggestions fetched successfully.',
        'data' => $rows->values(),
    ]);
}

    protected function quotationForApi($quotation): ?array
    {
        if (!$quotation) {
            return null;
        }
    
        if ($quotation instanceof Quotation) {
            $quotation->loadMissing('lead.contacts');
    
            $row = $quotation->toArray();
    
            $lead = $quotation->lead;
    
            // Customer mobile from Lead or its contacts
            $contact = $lead?->contacts
                ->firstWhere('email', $quotation->email);
    
            $row['mobile'] = $lead?->mobile
                ?: ($contact?->mobile ?? null);
    
            $row['mobile_code'] = $quotation->mobile_code
                ?: ($lead?->mobile_code ?? null);
    
            // Date fields
            $row['date'] = $quotation->created_at?->format('Y-m-d');
            $row['quotation_date'] = $quotation->created_at?->format('Y-m-d');
            $row['valid_date'] = $quotation->valid_date;
    
            // Lead details
            $row['lead'] = $lead ? $lead->toArray() : null;
    
            $row['domain_name'] = $quotation->planDomain() ?: null;
        } else {
            $row = (array) $quotation;
        }
    
        $plans = $row['plans'] ?? [];
    
        if (is_string($plans)) {
            $plans = json_decode($plans, true) ?: [];
        }
    
        $row['plans'] = array_values(is_array($plans) ? $plans : []);

        // Same status words as CRM web (activity / preview selects)
        if ($quotation instanceof Quotation) {
            [$quoteStatus, $invoiceStatus] = $this->normalizedQuoteStatuses($quotation);
        } else {
            $quoteStatus = $this->normalizeQuotationStatusInput($row['quotation_status'] ?? null);
            $invoiceStatus = $this->normalizeInvoiceStatusInput($row['invoice_status'] ?? null);
        }
        $row['quotation_status'] = $quoteStatus;
        $row['quotation_status_label'] = $this->quotationStatusLabel($quoteStatus);
        $row['invoice_status'] = $invoiceStatus;
        $row['invoice_status_label'] = $this->invoiceStatusLabel($invoiceStatus);
        $row['status_options'] = $this->quotationStatusOptions();

        // true = already sent for more discount
        $row['discount_sent'] = $this->isDiscountSent(
            $quotation instanceof Quotation ? $quotation : null,
            $row
        );
    
        return $row;
    }

    /** True if "Send for more discount" was already submitted. */
    protected function isDiscountSent($quotation, array $row = []): bool
    {
        $status = strtolower(trim((string) (
            $quotation instanceof Quotation
                ? ($quotation->discount_status ?? '')
                : ($row['discount_status'] ?? '')
        )));

        return in_array($status, ['pending', 'approved', 'rejected'], true);
    }

    /** Web quotation status words (activity.blade.php). */
    protected function quotationStatusOptions(): array
    {
        return [
            'quotation' => [
                ['value' => 'not_shared', 'label' => 'Not shared'],
                ['value' => 'shared', 'label' => 'Shared'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ],
            'invoice' => [
                ['value' => 'not_sent', 'label' => 'Not sent'],
                ['value' => 'sent', 'label' => 'Sent'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ],
        ];
    }

    protected function quotationStatusLabel(?string $status): string
    {
        $map = [
            'not_shared' => 'Not shared',
            'shared' => 'Shared',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ];
        $key = $this->normalizeQuotationStatusInput($status);

        return $map[$key] ?? 'Not shared';
    }

    protected function invoiceStatusLabel(?string $status): string
    {
        $map = [
            'not_sent' => 'Not sent',
            'sent' => 'Sent',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ];
        $key = $this->normalizeInvoiceStatusInput($status);

        return $map[$key] ?? 'Not sent';
    }

    protected function normalizeQuotationStatusInput($value): string
    {
        $raw = strtolower(trim((string) $value));
        $raw = str_replace(['-', ' '], '_', $raw);

        return match ($raw) {
            'not_shared', 'notshared', 'draft', 'pending', 'new' => 'not_shared',
            'shared', 'sent', 'emailed' => 'shared',
            'approved', 'accept', 'accepted' => 'approved',
            'rejected', 'reject', 'declined' => 'rejected',
            default => in_array($raw, ['not_shared', 'shared', 'approved', 'rejected'], true)
                ? $raw
                : 'not_shared',
        };
    }

    protected function normalizeInvoiceStatusInput($value): string
    {
        $raw = strtolower(trim((string) $value));
        $raw = str_replace(['-', ' '], '_', $raw);

        return match ($raw) {
            'not_sent', 'notsent', 'pending', 'draft', '' => 'not_sent',
            'sent', 'shared', 'emailed' => 'sent',
            'approved', 'accept', 'accepted' => 'approved',
            'rejected', 'reject', 'declined' => 'rejected',
            default => in_array($raw, ['not_sent', 'sent', 'approved', 'rejected'], true)
                ? $raw
                : 'not_sent',
        };
    }

    protected function dealForApi(Quotation $quotation): array
    {
        $quotation->loadMissing('lead');
        $activated = (int) $quotation->order_id > 0;

        return [
            'id' => (int) $quotation->id,
            'quotation_no' => $quotation->quotation_no,
            'company_name' => $quotation->company_name,
            'name' => $quotation->name,
            'email' => $quotation->email,
            'deal_type' => $quotation->deal_type ?: 'new',
            'deal_type_label' => $quotation->dealTypeLabel(),
            'provider_id' => $this->dealProviderId($quotation),
            'plan_name' => $quotation->plan_name,
            'domain_name' => $quotation->planDomain() ?: null,
            'quantity' => $quotation->quantity,
            'quotation_period' => $quotation->quotation_period,
            'total_amount' => (float) $quotation->total_amount,
            'discount' => (float) $quotation->discount,
            'assigned_to' => $quotation->employeeName(),
            'quotation_status' => (($statuses = $this->normalizedQuoteStatuses($quotation))[0]),
            'quotation_status_label' => $this->quotationStatusLabel($statuses[0]),
            'invoice_status' => $statuses[1],
            'invoice_status_label' => $this->invoiceStatusLabel($statuses[1]),
            'discount_sent' => $this->isDiscountSent($quotation),
            'activated' => $activated,
            'converted' => $activated, // legacy alias
            'can_activate' => !$activated,
            'action_label' => $activated ? null : 'Activate',
            'order_id' => $activated ? (int) $quotation->order_id : null,
            'crm_order_no' => $quotation->crm_order_no,
            'po_number' => $quotation->po_number,
            'po_journey_status' => $quotation->po_journey_status,
            'created_at' => optional($quotation->created_at)?->toDateTimeString(),
        ];
    }

    protected function dealProviderId(Quotation $quotation): ?int
    {
        $fromQuote = (int) ($quotation->provider_id ?? 0);
        if ($fromQuote > 0) {
            return $fromQuote;
        }

        $plans = is_array($quotation->plans) ? $quotation->plans : [];
        foreach ($plans as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $pid = (int) ($plan['provider_id'] ?? 0);
            if ($pid > 0) {
                return $pid;
            }
        }

        return null;
    }

    protected function dealDetailForApi(Quotation $quotation): array
    {
        $this->ensureDealPoColumns();
        $quotation->loadMissing('lead');
        $defaults = $this->dealStartDefaults($quotation);

        $activated = (int) $quotation->order_id > 0;
        $order = null;
        if ($activated) {
            $order = DB::connection('pgsql_crm')->table('crm_orders')->where('id', $quotation->order_id)->first();
            // Already activated link but still pending → activate (same as web deal view).
            if ($order && strtolower(trim((string) ($order->status ?? ''))) === 'pending') {
                $this->activateCrmOrder((int) $order->id, $quotation);
                $order = DB::connection('pgsql_crm')->table('crm_orders')->where('id', $order->id)->first();
            }
        }
        if (!$order) {
            $order = (object) [
                'id' => 0,
                'order_no' => $quotation->crm_order_no ?: 'Preview',
                'status' => 'pending',
                'plan_name' => $quotation->plan_name,
                'domain_name' => $quotation->domain_name ?: optional($quotation->lead)->domain,
                'total_amount' => $quotation->total_amount,
                'employee' => $quotation->employeeName(),
                'customer_name' => $quotation->name,
                'company_name' => $quotation->company_name,
                'email' => $quotation->email,
                'quantity' => $quotation->quantity,
                'period' => $quotation->quotation_period,
                'plans' => $quotation->plans,
            ];
            $activated = false;
        }

        $po = $this->resolveDealPo($quotation, $activated ? $order : null);
        $status = strtolower(trim((string) ($order->status ?? 'pending')));
        $statusOk = $activated && in_array($status, ['completed', 'paid', 'success', 'active', 'placed'], true);
        $hasPoData = !empty($po['po_mode']) || !empty($po['po_number']) || !empty($po['po_document_url']);
        $totals = $this->dealInvoiceTotals($quotation);
        if ($activated && (int) ($order->id ?? 0) > 0 && ($totals['grand_total'] ?? 0) > 0
            && abs((float) ($order->total_amount ?? 0) - (float) $totals['grand_total']) > 0.009) {
            DB::connection('pgsql_crm')->table('crm_orders')->where('id', (int) $order->id)->update([
                'total_amount' => round((float) $totals['grand_total'], 2),
                'updated_at' => now(),
            ]);
            $order->total_amount = round((float) $totals['grand_total'], 2);
        }

        return [
            'deal' => $this->dealForApi($quotation),
            'activated' => $activated,
            'converted' => $activated, // legacy alias
            'can_activate' => !$activated,
            'action_label' => $activated ? null : 'Activate',
            'default_start' => $defaults['start'],
            'default_cycle' => $defaults['cycle'],
            'order' => [
                'id' => (int) ($order->id ?? 0),
                'order_no' => $order->order_no ?? null,
                'status' => $order->status ?? null,
                'status_label' => $activated
                    ? ($statusOk ? 'Active' : ucfirst($status ?: 'Pending'))
                    : 'Pending',
                'plan_name' => $order->plan_name ?? null,
                'domain_name' => $order->domain_name ?? null,
                'total_amount' => (float) ($totals['grand_total'] ?? $order->total_amount ?? 0),
                'employee' => $order->employee ?? $quotation->employeeName(),
                'customer_name' => $order->customer_name ?? $quotation->name,
                'company_name' => $order->company_name ?? $quotation->company_name,
                'email' => $order->email ?? $quotation->email,
                'quantity' => $order->quantity ?? $quotation->quantity,
                'period' => $order->period ?? $quotation->quotation_period,
            ],
            'items' => $this->dealOrderItems($order),
            'totals' => $totals,
            'po' => [
                'po_mode' => $po['po_mode'] ?? null,
                'po_number' => $po['po_number'] ?? null,
                'po_date' => $po['po_date'] ?? null,
                'po_amount' => $po['po_amount'] !== null ? (float) $po['po_amount'] : null,
                'po_journey_status' => $activated
                    ? ($po['po_journey_status'] ?: 'placed')
                    : ($po['po_journey_status'] ?? null),
                'po_url' => !empty($po['po_number']) || !empty($po['po_document_url'])
                    ? route('crm.deals.po', $quotation)
                    : null,
            ],
            // Public web URLs (no login) — same as deal page buttons
            'links' => [
                'view_quotation' => route('crm.quotations.serve', $quotation),
                'view_invoice' => route('crm.quotations.invoice', $quotation),
                'view_po' => !empty($po['po_number']) || !empty($po['po_document_url']) || !empty($po['po_mode'])
                    ? route('crm.deals.po', $quotation)
                    : null,
            ],
            'po_journey' => [
                ['label' => 'PO', 'done' => $hasPoData],
                ['label' => 'Placed', 'done' => $activated],
            ],
            'billing_cycle_options' => ['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'],
        ];
    }
}
