<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Auth\AuthController as PortalAuthController;
use App\Http\Controllers\SuperAdmin\Crm\QuotationController as WebQuotationController;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;


class QuotationController extends WebQuotationController
{
    public function dealsIndex(Request $request)
    {
        $this->applyOwnDataFilter($request);

        if (!$request->filled('page_no') && !$request->filled('item_per_page') && !$request->filled('per_page') && !$request->filled('page')) {
            $request->attributes->set('deals_show_all', true);
        } else {
            $request->merge([
                'page' => max(1, (int) $request->input('page_no', $request->input('page', 1))),
                'per_page' => max(1, min((int) $request->input('item_per_page', $request->input('per_page', 10)), 100)),
            ]);
        }

        $payload = $this->dealsList($request);
        $progress = $this->dealsPaymentProgress($request, $payload['monthFilter'] ?? null);
        $deals = $payload['deals'];
        $accountDealsActiveOnly = (bool) ($payload['accountDealsActiveOnly'] ?? false);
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

        $statuses = $accountDealsActiveOnly
            ? [['value' => 'active', 'label' => 'Active']]
            : [
                ['value' => '', 'label' => 'All'],
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'refunded', 'label' => 'Refunded'],
            ];
        $paymentStatuses = [
            ['value' => '', 'label' => 'All'],
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'paid', 'label' => 'Paid'],
            ['value' => 'refunded', 'label' => 'Refunded'],
        ];
        $poStatuses = [
            ['value' => '', 'label' => 'All'],
            ['value' => 'pending', 'label' => 'Pending PO'],
            ['value' => 'po_done', 'label' => 'PO Done'],
            ['value' => 'placed', 'label' => 'Order Placed'],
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
        $monthOptions = $payload['monthOptions'] ?? [];

        $applied = [
            'search' => $request->input('search') ?: null,
            'name' => $request->input('search') ?: null,
            'status' => $request->input('status') ?: null,
            'deal_status' => $request->input('status') ?: null,
            'deal_type' => $request->input('deal_type') ?: null,
            'assigned_to' => $request->input('assigned_to') ?: null,
            'employee' => $request->input('assigned_to') ?: null,
            'po_status' => $request->input('po_status') ?: null,
            'payment_status' => $request->input('payment_status') ?: null,
            'month' => $payload['monthFilter'] ?? ($request->input('month') ?: null),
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
                // Employee progress: paid / pending / refunded for selected|current month + overall
                'progress' => $progress,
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
                            'key' => 'month',
                            'label' => 'Month',
                            'type' => 'select',
                            'format' => 'YYYY-MM',
                            'aliases' => [],
                            'options' => array_merge(
                                [['value' => '', 'label' => 'All months']],
                                $monthOptions
                            ),
                            'value' => $applied['month'] ?? '',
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
                            'key' => 'payment_status',
                            'label' => 'Payment Status',
                            'type' => 'select',
                            'aliases' => [],
                            'options' => $paymentStatuses,
                            'value' => $applied['payment_status'] ?? '',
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
                    'payment_statuses' => $paymentStatuses,
                    'deal_types' => $dealTypes,
                    'po_statuses' => $poStatuses,
                    'date_types' => $dateTypes,
                    'months' => $monthOptions,
                    'sort_options' => $sortOptions,
                    'employees' => $employees,
                    'params' => [
                        'search' => 'company / quote / email / employee / plan / domain (alias: name)',
                        'month' => 'YYYY-MM (month-wise deals by created/updated date_type)',
                        'date_type' => 'created | updated',
                        'from' => 'YYYY-MM-DD',
                        'to' => 'YYYY-MM-DD',
                        'status' => 'pending | active | refunded (alias: deal_status)',
                        'payment_status' => 'pending | paid | refunded',
                        'deal_type' => 'new',
                        'assigned_to' => 'employee name (alias: employee)',
                        'po_status' => 'pending | po_done | placed',
                        'sort' => 'created_at | updated_at | company_name | quotation_no | total_amount | assigned_to | deal_type | plan_name',
                        'sort_dir' => 'asc | desc (alias: direction)',
                        'page_no' => 'page number (omit with item_per_page to return all)',
                        'item_per_page' => '1-100',
                        'progress' => 'data.progress.this_month + data.progress.overall (paid/pending/refunded counts + amounts; scoped to employee)',
                    ],
                ],
                'invoice_send' => [
                    'endpoint' => '/api/crm/deals/send-invoice',
                    'method' => 'POST',
                    'types' => [
                        ['value' => 'tax', 'label' => 'Tax Invoice'],
                        ['value' => 'proforma', 'label' => 'Proforma Invoice'],
                    ],
                    'payment_statuses' => [
                        ['value' => 'pending', 'label' => 'Pending'],
                        ['value' => 'paid', 'label' => 'Paid'],
                        ['value' => 'refunded', 'label' => 'Refunded'],
                    ],
                    'defaults' => [
                        'type' => 'tax',
                        'payment_status' => 'pending',
                    ],
                    'body' => [
                        'deal_id' => 'required integer',
                        'emails' => 'optional (defaults to deal email)',
                        'cc' => 'optional',
                        'type' => 'tax | proforma',
                        'payment_status' => 'pending | paid | refunded',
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

        if ($this->crmAccountTeamSeesActiveDealsOnly() && (int) $quotation->order_id <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Account Manager can only view active orders.',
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
        $this->applyOwnDataFilter($request);

        if ($request->filled('id')) {
            $quotation = Quotation::findOrFail($request->id);
            if (!$this->crmOwnsQuotation($quotation)) {
                return $this->crmForbiddenOwnData();
            }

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
                ['value' => 'all', 'label' => 'All Requests'],
                ['value' => 'pending', 'label' => 'Pending Requests'],
                ['value' => 'approved', 'label' => 'Approved Requests'],
                ['value' => 'rejected', 'label' => 'Rejected Requests'],
            ];
        } else {
            // All + Customer Status: quotation customer status labels
            $statuses = [
                ['value' => '', 'label' => 'Select'],
                ['value' => 'not_shared', 'label' => 'Not shared'],
                ['value' => 'shared', 'label' => 'Shared'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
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
                        'status' => 'depends on tab — all/email: not_shared|shared|approved|rejected; discount: omit/all = all requests, or pending|approved|rejected',
                    ],
                ],
            ],
        ]);
    }

    /**
     * GSTIN validate + fetch (same rules/API as web search-gstin).
     * GET/POST: gstin=
     */
    public function gstin(Request $request)
    {
        $gstin = strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin', '')));
        $request->merge(['gstin' => $gstin]);

        $validator = Validator::make(['gstin' => $gstin], [
            'gstin' => ['required', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/'],
        ], [
            'gstin.required' => 'GSTIN is required.',
            'gstin.size' => 'GSTIN must be exactly 15 characters.',
            'gstin.regex' => 'Please enter a valid GSTIN (e.g. 22AAAAA0000A1Z5).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first('gstin'),
                'data' => [
                    'valid' => false,
                    'gstin' => $gstin,
                ],
            ], 422);
        }

        // Reuse portal GST lookup (same Sandbox credentials / response as web)
        $response = app(PortalAuthController::class)->searchGstinforapi();
        $payload = method_exists($response, 'getData') ? (array) $response->getData(true) : [];

        if (!empty($payload['success']) && !empty($payload['data']) && is_array($payload['data'])) {
            $data = $payload['data'];
            // Aliases used by web quotation form after GST fetch
            $data['mailing_address'] = $data['company_address'] ?? ($data['mailing_address'] ?? null);
            $data['valid'] = true;
            $data['gstin'] = $gstin;
            $payload['data'] = $data;
        }

        return response()->json($payload, $response->getStatusCode());
    }

    public function create(Request $request)
    {
        $data = $this->quotationFormState($request);
        $lead = $data['lead'] ?? null;
        $locations = app(LocationController::class)->locations();
        $authUser = $this->currentCrmUser() ?: $this->crmUser();
        $maxQuotDiscount = $authUser
            ? trim((string) ($authUser->max_quot_discount ?? ''))
            : '';
        $maxDiscount = $this->employeeDiscountCap($authUser);
        $leadPayload = $lead?->toArray();
        $domainRenewalDate = $lead?->domain_renewal_date
            ? \Carbon\Carbon::parse($lead->domain_renewal_date)->format('d-m-Y')
            : null;
        $domainStartDate = $lead?->domain_start
            ? \Carbon\Carbon::parse($lead->domain_start)->format('Y-m-d')
            : null;
        $domainEndDate = $lead?->domain_end
            ? \Carbon\Carbon::parse($lead->domain_end)->format('Y-m-d')
            : null;
        if (is_array($leadPayload)) {
            $leadPayload['domain_renewal_date'] = $domainRenewalDate;
            $leadPayload['domain_start'] = $domainStartDate;
            $leadPayload['domain_end'] = $domainEndDate;
        }
        $prefill = $lead
            ? $this->quotationLeadPrefill($lead, $request->input('email'))
            : null;
        if (is_array($prefill)) {
            $prefill['domain_renewal_date'] = $domainRenewalDate;
            $prefill['domain_start'] = $domainStartDate;
            $prefill['domain_end'] = $domainEndDate;
        }

        return response()->json([
            'success' => true,
            'message' => 'Submit this body to POST /api/crm/quotations or /api/crm/quotations/create (multipart/form-data when needed). Each plans[] row must include its own provider_id and plan_id. Pass lead_id or email to prefill like web.',
            'data' => [
                'sample' => [
                    'order_type' => 'new',
                    'lead_id' => $lead?->id,
                    'salutation' => $lead?->salutation ?: 'Mr',
                    'name' => $lead?->name ?: '',
                    'company_name' => $lead?->company_name ?: '',
                    'gstin' => $lead?->gstin ?: '',
                    'email' => $lead?->email ?: '',
                    'mobile_code' => $lead?->mobile_code ?: '91',
                    'mobile' => $lead?->mobile ?: '',
                    'mailing_address' => $lead?->mailing_address ?: '',
                    'country' => $lead?->country ?: '',
                    'state' => $lead?->state ?: '',
                    'city' => $lead?->city ?: '',
                    'pincode' => $lead?->pincode ?: '',
                    'discount' => 0,
                    'domain_type' => '',
                    'domain_name' => '',
                    'domain_rate' => null,
                    'sac' => '',
                    'domain_start' => $domainStartDate ?? '',
                    'domain_end' => $domainEndDate ?? '',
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
                'prefill' => $prefill,
                'lead' => $leadPayload,
                'date_formats' => [
                    'lead.domain_renewal_date' => 'DD-MM-YYYY',
                    'domain_start' => 'YYYY-MM-DD',
                    'domain_end' => 'YYYY-MM-DD',
                ],
                'services' => $data['services'],
                'domain_plans' => $data['domainPlans'] ?? [],
                'active_order_domains' => $data['activeOrderDomains'] ?? [],
                'leads' => $data['leads'],
                'providers' => $data['providers'],
                'plans' => $this->planList($data['providerPlans'] ?? []),
                'user' => $authUser ? [
                    'id' => (int) $authUser->id,
                    'name' => $authUser->name,
                    'email' => $authUser->email,
                    'role' => $authUser->role,
                    'max_quot_discount' => $maxQuotDiscount !== '' ? $maxQuotDiscount : '0',
                    'max_discount' => $maxDiscount,
                ] : null,
                'max_quot_discount' => $maxQuotDiscount !== '' ? $maxQuotDiscount : '0',
                'max_discount' => $maxDiscount,
                // Send validity_days and/or valid_date on save (only applied when can_edit_validity)
                'validity' => $data['validity'] ?? $this->quotationValidityFormState(),
                'emails_url' => url('/api/crm/quotations/emails'),
                'options' => [
                    'salutation' => ['Mr', 'Mrs', 'Ms'],
                    'domain_type' => ['existing', 'new'],
                    'quote_period' => ['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'],
                    'countries' => array_keys($locations),
                    'mobile_codes' => collect(Lead::orderedDialCodes())
                        ->map(fn ($country, $code) => [
                            'code' => (string) $code,
                            'label' => '+' . $code . ' ' . $country,
                            'country' => $country,
                        ])
                        ->values()
                        ->all(),
                    'gstin_pattern' => '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$',
                ],
            ],
        ]);
    }

    /**
     * One API for quotation email dropdown + lead details (same as web).
     *
     * GET /api/crm/quotations/emails
     * - ?q=acme                 → dropdown suggestions
     * - ?email=a@b.com          → prefill + lead details
     * - ?lead_id=12             → prefill + lead details
     * - ?mobile=9876543210      → prefill + lead details
     */
    /** Alias of emails() for React paths that still call /email-suggestions. */
    public function emailSuggestions(Request $request)
    {
        $response = $this->emails($request);
        $payload = $response->getData(true);

        // Legacy clients expect data = [ { value, meta, lead_id }, ... ]
        if (($payload['data']['level'] ?? null) === 'suggestions') {
            $emails = $payload['data']['emails'] ?? [];

            return response()->json([
                'success' => (bool) ($payload['success'] ?? true),
                'message' => $payload['message'] ?? 'Email suggestions fetched successfully.',
                'data' => $emails,
                'emails' => $emails,
                'level' => 'suggestions',
            ], $response->getStatusCode());
        }

        return $response;
    }

    public function emails(Request $request)
    {
        $wantsDetails = $request->filled('email')
            || $request->filled('lead_id')
            || $request->filled('mobile');

        if ($wantsDetails) {
            $lead = $this->resolveQuotationLead($request);
            if (!$lead) {
                return response()->json([
                    'success' => false,
                    'message' => 'No lead found for the given email/mobile/lead_id.',
                    'data' => [
                        'level' => 'details',
                        'prefill' => null,
                    ],
                ], 404);
            }

            $form = $this->quotationFormState($request->merge(['lead_id' => $lead->id]));

            return response()->json([
                'success' => true,
                'message' => 'Lead details fetched for quotation.',
                'data' => [
                    'level' => 'details',
                    'prefill' => $this->quotationLeadPrefill($lead, $request->input('email')),
                    'lead' => $form['lead'],
                    'services' => $form['services'],
                    'domain_plans' => $form['domainPlans'] ?? [],
                    'active_order_domains' => $form['activeOrderDomains'] ?? [],
                    'current_services' => $form['currentServices'] ?? [],
                    'order_services' => $form['orderServices'] ?? [],
                ],
            ]);
        }

        // Dropdown suggestions
        $search = strtolower(trim((string) $request->query('q', $request->query('search', ''))));
        $limit = max(1, min((int) $request->query('limit', 50), 200));

        $query = $this->quotationLeadsQuery()
            ->with(['contacts:id,lead_id,name,email,mobile,designation'])
            ->orderBy('company_name')
            ->select([
                'id', 'company_name', 'name', 'salutation', 'email', 'gstin',
                'designation', 'mobile', 'mobile_code',
                'mailing_address', 'city', 'state', 'pincode', 'country',
                'domain', 'domain_type', 'assigned_to',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(email) LIKE ?', ['%' . $search . '%'])
                    ->orWhereRaw('LOWER(company_name) LIKE ?', ['%' . $search . '%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%' . $search . '%'])
                    ->orWhereHas('contacts', function ($c) use ($search) {
                        $c->whereRaw('LOWER(email) LIKE ?', ['%' . $search . '%'])
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                    });
            });
        }

        $leads = $query->limit(300)->get();
        $rows = collect($this->quotationEmailOptions($leads));

        if ($search !== '') {
            $rows = $rows->filter(function ($row) use ($search) {
                return str_contains(strtolower((string) $row['value']), $search)
                    || str_contains(strtolower((string) ($row['meta'] ?? '')), $search)
                    || str_contains(strtolower((string) ($row['company_name'] ?? '')), $search)
                    || str_contains(strtolower((string) ($row['name'] ?? '')), $search);
            })->values();
        }

        return response()->json([
            'success' => true,
            'message' => 'Email suggestions fetched successfully.',
            'data' => [
                'level' => 'suggestions',
                'emails' => $rows->take($limit)->values(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'deal_type' => 'new',
            'order_type' => 'new',
        ]);

        if ($request->filled('gstin')) {
            $request->merge([
                'gstin' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin'))),
            ]);
        }

        // Optional address cascade when client sends country/state/city
        $country = trim((string) $request->input('country', ''));
        $state = trim((string) $request->input('state', ''));
        $city = trim((string) $request->input('city', ''));
        if ($country !== '' || $state !== '' || $city !== '') {
            $check = app(LocationController::class)->checkLocation(
                $country,
                $state !== '' ? $state : null,
                $city !== '' ? $city : null
            );
            if (!$check['valid']) {
                return response()->json([
                    'success' => false,
                    'message' => $check['message'],
                    'data' => $check,
                ], 422);
            }
            $request->merge(array_filter([
                'country' => $check['country'] ?? null,
                'state' => $check['state'] ?? null,
                'city' => $check['city'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''));
        }
    
        $lead = $this->resolveQuotationLead($request);
    
        if ($lead) {
            $request->merge([
                'lead_id' => $lead->id,
            ]);
        }

        $domain = $this->plainDomain($request->input('domain_name') ?: $lead?->domain);
        $deal = $this->findCrmDealForDomain($domain);
        if ($deal) {
            $message = 'This domain is already used by CRM deal ' . ($deal->quotation_no ?: '#' . $deal->id) . '.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['domain_name' => [$message]],
            ], 422);
        }
    
        parent::store($request);
    
        $quotation = Quotation::where('email', $request->email)
            ->latest('id')
            ->first();

        if ($quotation) {
            $this->stampQuotationCreator($quotation);
            $quotation->refresh();
        }
    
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
        if (!$this->crmOwnsQuotation($quotation)) {
            return $this->crmForbiddenOwnData();
        }

        return response()->json([
            'success' => true,
            'message' => 'Quotation fetched successfully.',
            'data' => $this->quotationDetailPayload($quotation),
        ]);
    }

    public function update(Request $request, Quotation $quotation)
    {
        if (!$this->crmOwnsQuotation($quotation)) {
            return $this->crmForbiddenOwnData();
        }

        $request->merge(['deal_type' => 'new', 'order_type' => 'new']);
        $domain = $this->plainDomain(
            $request->filled('domain_name') ? $request->input('domain_name') : $quotation->planDomain()
        );
        $deal = $this->findCrmDealForDomain($domain, (int) $quotation->id);
        if ($deal) {
            $message = 'This domain is already used by CRM deal ' . ($deal->quotation_no ?: '#' . $deal->id) . '.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['domain_name' => [$message]],
            ], 422);
        }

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

    protected function findCrmDealForDomain(string $domain, ?int $ignoreQuotationId = null): ?Quotation
    {
        if ($domain === '') {
            return null;
        }

        $query = Quotation::crmDeals()->forDomain($domain);
        if ($ignoreQuotationId) {
            $query->where('id', '<>', $ignoreQuotationId);
        }

        return $query->orderBy('id')->first(['id', 'quotation_no', 'domain_name']);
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
    $quotation->loadMissing('lead.contacts');
    Quotation::attachVersions(collect([$quotation]));

    $nameByEmail = [];
    $customerEmail = strtolower(trim((string) $quotation->email));
    if ($customerEmail !== '') {
        $nameByEmail[$customerEmail] = trim((string) ($quotation->contactNameWithSalutation() ?: $quotation->name)) ?: null;
    }
    $lead = $quotation->lead;
    if ($lead) {
        $leadEmail = strtolower(trim((string) $lead->email));
        if ($leadEmail !== '' && empty($nameByEmail[$leadEmail])) {
            $nameByEmail[$leadEmail] = trim((string) ($lead->name ?? '')) ?: null;
        }
        foreach ($lead->contacts ?? [] as $contact) {
            $email = strtolower(trim((string) ($contact->email ?? '')));
            if ($email === '') {
                continue;
            }
            $label = trim((string) ($contact->name ?? ''));
            $salutation = trim((string) ($contact->salutation ?? ''));
            if ($salutation !== '' && $label !== '') {
                if (!str_ends_with($salutation, '.')) {
                    $salutation .= '.';
                }
                $label = trim($salutation . ' ' . $label);
            }
            if ($label !== '') {
                $nameByEmail[$email] = $label;
            }
        }
    }

    $resolveName = function ($email) use ($nameByEmail) {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return null;
        }

        return $nameByEmail[$email] ?? null;
    };

    $mapRecipients = function ($emails) use ($resolveName) {
        return collect($emails ?? [])
            ->map(function ($email) use ($resolveName) {
                $email = strtolower(trim((string) $email));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return null;
                }

                return [
                    'email' => $email,
                    'name' => $resolveName($email),
                ];
            })
            ->filter()
            ->unique('email')
            ->values()
            ->all();
    };

    [$quoteStatus, $invoiceStatus] =
        $this->normalizedQuoteStatuses($quotation);
    $invoiceRespondentEmail = $quotation->invoice_responded_email
        ?: $quotation->responded_email;

    $quoteEmails = $this->mailAddressList($quotation->sent_emails);
    if ($quoteEmails->isEmpty() && ($quotation->sent_at || $quoteStatus === 'shared')) {
        $quoteEmails = collect([$quotation->email])->filter()->values();
    }
    $quoteCc = $this->mailAddressList($quotation->sent_cc_emails);
    $invoiceEmails = $this->mailAddressList($quotation->invoice_sent_emails);
    if ($invoiceEmails->isEmpty() && $quotation->invoice_sent_at) {
        $invoiceEmails = collect([$quotation->responded_email ?: $quotation->email])->filter()->values();
    }
    $invoiceCc = $this->mailAddressList($quotation->invoice_sent_cc_emails);

    $sharedTo = $mapRecipients($quoteEmails);
    $sharedCc = $mapRecipients($quoteCc);
    $invoiceSharedTo = $mapRecipients($invoiceEmails);
    $invoiceSharedCc = $mapRecipients($invoiceCc);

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
        ->map(function ($event) use ($quotation, $resolveName, $mapRecipients) {
            $event['quotation_id'] = (int) $quotation->id;
            $event['quotation_number'] = $quotation->quotation_no;
            $event['quotation_version'] =
                (int) ($quotation->version_no ?? 1);
            $event['recipients'] = $mapRecipients($event['emails'] ?? []);
            $event['cc_recipients'] = $mapRecipients($event['cc'] ?? []);

            if (in_array($event['type'], [
                'approved',
                'rejected',
                'invoice_approved',
                'invoice_rejected',
            ], true)) {
                $event['response'] = str_replace('invoice_', '', $event['type']);
                $event['responded_by_name'] =
                    $resolveName($event['emails'][0] ?? null);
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
                'version_no' => (int) ($quotation->version_no ?? 1),
                'customer' => $quotation->name,
                'customer_name' => $quotation->contactNameWithSalutation() ?: $quotation->name,
                'status' => $quoteStatus,
                'status_label' => $this->quotationStatusLabel($quoteStatus),
                'send_count' => max(count($sharedTo), $quotationSendCount),
                'shared_to' => $sharedTo,
                'shared_cc' => $sharedCc,
                'shared_emails' => array_column($sharedTo, 'email'),
                'shared_names' => array_values(array_filter(array_column($sharedTo, 'name'))),
                'response' => in_array($quoteStatus, ['approved', 'rejected'], true)
                    ? $quoteStatus
                    : null,
                'responded_by' => in_array($quoteStatus, ['approved', 'rejected'], true) ? [
                    'name' => $resolveName($quotation->responded_email),
                    'email' => $quotation->responded_email,
                ] : null,
                'responded_at' => $this->formatApiDateTime($quotation->responded_at),
            ],
            'invoice' => [
                'status' => $invoiceStatus,
                'status_label' => $this->invoiceStatusLabel($invoiceStatus),
                'send_count' => max(count($invoiceSharedTo), $invoiceSendCount),
                'shared_to' => $invoiceSharedTo,
                'shared_cc' => $invoiceSharedCc,
                'shared_emails' => array_column($invoiceSharedTo, 'email'),
                'shared_names' => array_values(array_filter(array_column($invoiceSharedTo, 'name'))),
                'response' => in_array($invoiceStatus, ['approved', 'rejected'], true)
                    ? $invoiceStatus
                    : null,
                'responded_by' => in_array($invoiceStatus, ['approved', 'rejected'], true) ? [
                    'name' => $resolveName($invoiceRespondentEmail),
                    'email' => $invoiceRespondentEmail,
                ] : null,
                'responded_at' => $this->formatApiDateTime($quotation->invoice_responded_at),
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
                'quotation' => $this->discountQuotationPayload($quotation),
                'employees' => $this->discountApproverOptions(),
                'remark' => $quotation->discount_remark,
                'rejection_reason' => $quotation->discount_rejection_reason,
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
                'rejection_reason' => $quotation->discount_rejection_reason,
                'employee' => $quotation->discount_approver_name,
                'employee_id' => $quotation->discount_approver_id ? (int) $quotation->discount_approver_id : null,
                'can_approve' => $this->canApproveDiscount($quotation, $user),
                // Same fields as "SEND FOR MORE DISCOUNT" modal
                'form' => [
                    'title' => 'SEND FOR MORE DISCOUNT',
                    'fields' => [
                        [
                            'key' => 'employee',
                            'label' => 'Admin Approver',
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

        // Own requests always; full inbox only with Quotations → Discount Approval permission
        $canApproveInbox = $this->crmUserCanDiscountApproval($user);

        $page = max(1, (int) $request->input('page_no', $request->input('page', 1)));
        $perPage = max(1, min((int) $request->input('item_per_page', $request->input('per_page', 10)), 100));

        // Load a wider window then filter by visibility, then paginate in memory for small volumes
        $rows = (clone $query)->latest('id')->limit(500)->get();

        $items = $rows->filter(function (Quotation $q) use ($user, $canApproveInbox) {
            if ((int) $q->discount_requested_by === (int) $user->id) {
                return true;
            }

            return $canApproveInbox;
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
                'rejection_reason' => $q->discount_rejection_reason,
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
     * Body: { "action": "approve" } or { "action": "reject", "reason": "..." }.
     * A rejection reason is required; "rejection_reason" is accepted as an alias.
     * (action aliases: status, decision)
     */
    public function discountRespond(Request $request, Quotation $quotation)
    {
        $user = $this->currentCrmUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if (!$this->crmUserCanDiscountApproval($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have Discount Approval permission.',
            ], 403);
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

        if (!$request->filled('reason') && $request->filled('rejection_reason')) {
            $request->merge(['reason' => $request->input('rejection_reason')]);
        }
        $data = $request->validate([
            'reason' => $action === 'reject'
                ? 'required|string|max:2000'
                : 'nullable|string|max:2000',
        ]);

        $email = strtolower(trim((string) $user->email));
        $result = $this->decideDiscount($quotation, $action, $email, $data['reason'] ?? null);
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
                'reason' => $result['quotation']->discount_rejection_reason,
                'rejection_reason' => $result['quotation']->discount_rejection_reason,
                'quotation' => $this->discountQuotationPayload($result['quotation']),
            ],
        ]);
    }

    protected function canApproveDiscount(Quotation $quotation, ?CrmUser $user): bool
    {
        if (!$user || strtolower((string) $quotation->discount_status) !== 'pending') {
            return false;
        }

        return $this->crmUserCanDiscountApproval($user);
    }

    public function send(Request $request)
    {
        $this->prepareMailAddressInput($request);
        $request->validate([
            'quotation_id' => 'required|integer',
            'emails' => 'required',
            'cc' => 'nullable',
        ]);

        $quotationId = (int) $request->input('quotation_id');
        $quotation = Quotation::find($quotationId);
        if (!$quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 422);
        }
        if ($quotation->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'This quotation cannot be sent because a version is already approved.',
            ], 422);
        }
        if (strtolower((string) $quotation->discount_status) === 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'This quotation has a discount waiting for approval.',
            ], 422);
        }
        $latest = $quotation->siblingQuery()->orderByDesc('id')->first();
        if ($latest) {
            $quotation = $latest;
        }
        if ($quotation->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'This quotation cannot be sent because a version is already approved.',
            ], 422);
        }
        if (strtolower((string) $quotation->discount_status) === 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'This quotation has a discount waiting for approval.',
            ], 422);
        }
        if ($this->parseMailAddresses($request->input('emails'))->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Enter at least one valid email address, one per line.',
            ], 422);
        }

        try {
            $result = $this->sendQuotationMail($request);
        } catch (\Throwable $e) {
            Log::error('Quotation email dispatch failed', [
                'quotation_id' => $quotationId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not send quotation email. Please try again later.',
            ], 502);
        }

        if (!empty($result['error'])) {
            $status = strpos($result['error'], 'Could not send') === 0 ? 502 : 422;

            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $status);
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
                'type' => $data['invoiceType'] ?? 'tax',
                'invoice_type' => $data['invoiceType'] ?? 'tax',
                'doc_title' => $data['docTitle'] ?? 'Tax Invoice',
                'invoice_no' => $data['invoiceNo'],
                'invoice_date' => $data['invoiceDate'],
                'payment_due_date' => $data['paymentDueDate'] ?? null,
                'payment_due_days' => $data['paymentDueDays'] ?? null,
                'payment_status' => $data['paymentStatus'] ?? 'pending',
                'payment_status_label' => $data['paymentStatusLabel'] ?? 'Pending',
                'tax_type' => $data['taxType'],
                'discount_amount' => $data['discountAmount'],
                'igst_total' => $data['igstTotal'],
                'cgst_total' => $data['cgstTotal'],
                'sgst_total' => $data['sgstTotal'],
                'grand_total' => $data['grandTotal'],
                'amount_in_words' => $data['amtWords'],
                'view_url' => route('crm.quotations.invoice', [
                    'quotation' => $quotation->id,
                    'type' => $data['invoiceType'] ?? 'tax',
                ]),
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
        // Same pattern as quotation download: JSON response + link (no binary PDF here)
        if (!$quotation->isCrmDeal() && !$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice is available after the quotation is approved.',
            ], 422);
        }

        $defaultType = $this->crmUserIsAccountTeam() ? 'tax' : 'proforma';
        $type = $this->normalizeInvoiceDocType(
            request()->input('type', request()->input('invoice_type', $defaultType))
        );
        // Direct PDF (public) for app; view_url = HTML for web
        $pdfUrl = route('crm.quotations.invoice.pdf', [
            'quotation' => $quotation->id,
            'type' => $type,
            'inline' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Invoice PDF ready.',
            'data' => [
                'pdf_url' => $pdfUrl,
                'invoice_url' => $pdfUrl,
                'link' => $pdfUrl,
                'view_url' => route('crm.quotations.invoice', [
                    'quotation' => $quotation->id,
                    'type' => $type,
                ]),
                'type' => $type,
            ],
        ]);
    }

    public function serveInvoice(Quotation $quotation)
    {
        return $this->dealsInvoicePdf(request(), $quotation);
    }

    /** Direct invoice PDF for React Native (Content-Type: application/pdf). */
    public function dealsInvoicePdf(Request $request, Quotation $quotation)
    {
        if (!$quotation->isCrmDeal() && !$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice is available after the quotation is approved.',
            ], 422);
        }

        if ($this->crmAccountTeamSeesActiveDealsOnly() && (int) $quotation->order_id <= 0 && $quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'Account Manager can only open invoices for active orders.',
            ], 422);
        }

        $request->merge([
            'type' => $request->input('type', $request->input('invoice_type', $this->defaultInvoiceTypeForUser())),
            'payment_status' => $request->input('payment_status', $quotation->payment_status ?? 'pending'),
            'inline' => $request->input('inline', 1),
        ]);

        $file = $this->invoiceFile($quotation);
        if (is_array($file) && !empty($file['error'])) {
            return response()->json(['success' => false, 'message' => $file['error']], 422);
        }

        return $file;
    }

    /** Direct quotation PDF for React Native. */
    public function dealsQuotationPdf(Quotation $quotation)
    {
        if (!$quotation->isCrmDeal() && !$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Quotation PDF is not available yet.',
            ], 422);
        }

        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $binary = $this->htmlToPdf($this->quotationPdfHtml($quotation, $sheets));
        $name = 'quotation-' . preg_replace(
            '/[^A-Za-z0-9\-]+/',
            '-',
            $quotation->quotation_no ?: (string) $quotation->id
        ) . '.pdf';

        if (!$binary) {
            return response()->json([
                'success' => false,
                'message' => 'Quotation PDF generation failed.',
            ], 500);
        }

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $name . '"',
        ]);
    }
    public function sendInvoice(Request $request)
    {
        $user = $this->currentCrmUser() ?: $this->crmUser();
        if ($user && !$this->crmCanSendInvoice($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have Send Invoice permission.',
            ], 403);
        }

        $this->prepareMailAddressInput($request);
        $request->validate([
            'quotation_id' => 'required|integer',
            'emails' => 'required',
            'cc' => 'nullable',
            'type' => 'nullable|string',
            'invoice_type' => 'nullable|string',
            'payment_status' => 'nullable|string',
        ]);

        $quotationId = (int) $request->input('quotation_id');
        $quotation = Quotation::find($quotationId);
        if (!$quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 422);
        }
        if (!$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice can be sent after the quotation is approved.',
            ], 422);
        }
        if ($this->parseMailAddresses($request->input('emails'))->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Enter at least one valid email address.',
            ], 422);
        }

        try {
            $result = $this->sendInvoiceMail($request);
        } catch (\Throwable $e) {
            Log::error('Invoice email dispatch failed', [
                'quotation_id' => $quotationId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not send invoice email. Please try again later.',
            ], 502);
        }

        if (!empty($result['error'])) {
            $status = strpos($result['error'], 'Could not send') === 0 ? 502 : 422;

            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $status);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
        ]);
    }

    /**
     * Update deal payment status.
     * POST /api/crm/deals/payment-status  body: deal_id, payment_status=pending|paid
     * POST /api/crm/deals/{quotation}/payment-status  body: payment_status=pending|paid
     */
    public function dealsUpdatePaymentStatus(Request $request, ?Quotation $quotation = null)
    {
        $user = $this->currentCrmUser() ?: $this->crmUser();
        if ($user && !$this->crmCanSendInvoice($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to update payment status.',
            ], 403);
        }

        $validated = $request->validate([
            'deal_id' => 'nullable|integer',
            'quotation_id' => 'nullable|integer',
            'payment_status' => 'required|string|in:pending,paid,success,completed,refunded,refund',
        ]);

        if (!$quotation) {
            $dealId = (int) ($validated['deal_id'] ?? $validated['quotation_id'] ?? 0);
            if ($dealId <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'deal_id is required.',
                ], 422);
            }
            $quotation = Quotation::query()->find($dealId);
        }

        if (!$quotation || !$quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'Deal not found.',
            ], 404);
        }

        if ($this->crmAccountTeamSeesActiveDealsOnly($user) && (int) $quotation->order_id <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Account Manager can only update payment status for active orders.',
            ], 422);
        }

        $paymentStatus = $this->normalizeInvoicePaymentStatus($validated['payment_status']);
        $this->ensureQuotationColumn('payment_status', 'varchar(20) NULL');
        $previousStatus = $this->normalizeInvoicePaymentStatus($quotation->payment_status ?? 'pending');

        try {
            $quotation->update(['payment_status' => $paymentStatus]);
            if ($paymentStatus === 'refunded') {
                $this->cancelCrmOrderForRefund($quotation);
            }
        } catch (\Throwable $e) {
            Log::error('Deal payment status update failed', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not update payment status.',
            ], 422);
        }

        $quotation->refresh();
        $statusLabel = $this->paymentStatusLabel($paymentStatus);

        if ($previousStatus !== $paymentStatus) {
            $this->notifyDealAssignee(
                $quotation,
                'deal_payment_status',
                'Payment status updated',
                'Payment status for deal ' . ($quotation->quotation_no ?: ('#' . $quotation->id))
                    . ' (' . ($quotation->company_name ?: 'company') . ') is now ' . $statusLabel . '.'
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Payment status updated to ' . $statusLabel . '.',
            'data' => [
                'deal_id' => (int) $quotation->id,
                'quotation_id' => (int) $quotation->id,
                'quotation_no' => $quotation->quotation_no,
                'crm_order_no' => $quotation->crm_order_no,
                'payment_status' => $paymentStatus,
                'payment_status_label' => $statusLabel,
                'order_status' => $paymentStatus === 'refunded' ? 'cancelled' : null,
                'deal' => $this->dealForApi($quotation),
            ],
        ]);
    }

    /**
     * Deals list: send tax / proforma invoice by deal_id.
     * Body: deal_id, emails?, cc?, type=tax|proforma, payment_status=pending|paid
     */
    public function dealsSendInvoice(Request $request)
    {
        $user = $this->currentCrmUser() ?: $this->crmUser();
        if ($user && !$this->crmCanSendInvoice($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have Send Invoice permission.',
            ], 403);
        }

        $validated = $request->validate([
            'deal_id' => 'required|integer',
            'emails' => 'nullable',
            'email' => 'nullable|string',
            'cc' => 'nullable',
            'type' => 'nullable|string|in:tax,proforma,tax_invoice,proforma_invoice,pi',
            'invoice_type' => 'nullable|string|in:tax,proforma,tax_invoice,proforma_invoice,pi',
            'payment_status' => 'nullable|string|in:pending,paid,refunded,refund',
        ]);

        $dealId = (int) $validated['deal_id'];
        $quotation = Quotation::query()->find($dealId);
        if (!$quotation || !$quotation->isCrmDeal()) {
            return response()->json([
                'success' => false,
                'message' => 'Deal not found.',
            ], 404);
        }

        if ($this->crmAccountTeamSeesActiveDealsOnly($user) && (int) $quotation->order_id <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Account Manager can only send invoices for active orders.',
            ], 422);
        }
        if (!$this->quotationIsApproved($quotation)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice can be sent after the quotation is approved.',
            ], 422);
        }

        $emails = $request->input('emails', $request->input('email'));
        if ($emails === null || trim((string) $emails) === '') {
            $emails = (string) ($quotation->email ?: '');
        }
        if (trim((string) $emails) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Enter at least one valid email address.',
            ], 422);
        }

        // Account Manager/Admin → tax; everyone else → proforma (unless type sent)
        $defaultType = $this->crmUserIsAccountTeam($user) ? 'tax' : 'proforma';
        $invoiceType = $this->normalizeInvoiceDocType(
            $request->input('type', $request->input('invoice_type', $defaultType))
        );
        $paymentStatus = $this->normalizeInvoicePaymentStatus(
            $request->input('payment_status', 'pending')
        );

        $request->merge([
            'quotation_id' => $quotation->id,
            'emails' => $emails,
            'cc' => $request->input('cc'),
            'type' => $invoiceType,
            'payment_status' => $paymentStatus,
        ]);

        if ($this->parseMailAddresses($emails)->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Enter at least one valid email address.',
            ], 422);
        }

        try {
            $result = $this->sendInvoiceMail($request);
        } catch (\Throwable $e) {
            Log::error('Deal invoice email dispatch failed', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not send invoice email. Please try again later.',
            ], 502);
        }

        if (!empty($result['error'])) {
            $status = strpos($result['error'], 'Could not send') === 0 ? 502 : 422;

            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $status);
        }

        $docTitle = $invoiceType === 'proforma' ? 'Proforma Invoice' : 'Tax Invoice';
        $invoiceNo = ($invoiceType === 'proforma' ? 'PI-' : 'INV-')
            . ($quotation->quotation_no ?: $quotation->id);

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'deal_id' => (int) $quotation->id,
                'quotation_id' => (int) $quotation->id,
                'quotation_no' => $quotation->quotation_no,
                'crm_order_no' => $quotation->crm_order_no,
                'type' => $invoiceType,
                'invoice_type' => $invoiceType,
                'doc_title' => $docTitle,
                'invoice_no' => $invoiceNo,
                'payment_status' => $paymentStatus,
            ],
        ]);
    }

    protected function planList($grouped): array
    {
        return collect($grouped)
            ->flatMap(function ($group, $providerId) {
                return collect($group)->map(function ($plan) use ($providerId) {
                    $plan = (array) $plan;
                    $id = (int) ($plan['id'] ?? $plan['plan_id'] ?? 0);
                    $plan['id'] = $id ?: null;
                    $plan['plan_id'] = $id ?: null;
                    $plan['provider_id'] = (int) ($plan['provider_id'] ?? $providerId);
                    $plan['quote_period'] = $this->canonicalPeriod(
                        $plan['quote_period'] ?? $plan['billing_cycle'] ?? null
                    );

                    return $plan;
                });
            })
            ->values()
            ->all();
    }

    /** Ensure each quotation plan row has id (+ plan_id alias). */
    protected function normalizePlansWithId($plans): array
    {
        if (is_string($plans)) {
            $plans = json_decode($plans, true) ?: [];
        }
        if (!is_array($plans)) {
            return [];
        }

        return array_values(array_map(function ($plan) {
            $plan = (array) $plan;
            $id = (int) ($plan['id'] ?? $plan['plan_id'] ?? 0);
            $plan['id'] = $id ?: null;
            $plan['plan_id'] = $id ?: null;
            $plan['line_total'] = round(
                (float) ($plan['quantity'] ?? 0) * (float) ($plan['rate'] ?? 0),
                2
            );
            if (isset($plan['provider_id'])) {
                $plan['provider_id'] = (int) $plan['provider_id'] ?: null;
            }

            return $plan;
        }, $plans));
    }

    protected function quotationDetailPayload(Quotation $quotation): array
    {
        $data = $this->quotationDetail($quotation);

        // Same versions as web detail pages (quotePages), not every sibling on the lead
        $displayQuotes = collect($data['quotePages'] ?? [])
            ->map(fn ($page) => $page['quotation'] ?? null)
            ->filter()
            ->unique('id')
            ->sortByDesc('id')
            ->values();
        if ($displayQuotes->isEmpty()) {
            $displayQuotes = collect([$quotation]);
        }

        // Version numbers are relative to the full sibling set (same as web attachVersions)
        $siblings = collect($data['siblingQuotes'] ?? []);
        if ($siblings->isNotEmpty()) {
            Quotation::attachVersions($siblings);
            $byId = $siblings->keyBy(fn ($row) => (int) $row->id);
            $displayQuotes = $displayQuotes->map(function ($row) use ($byId) {
                $meta = $byId->get((int) $row->id);
                if ($meta) {
                    $row->setAttribute('version_no', $meta->version_no);
                    $row->setAttribute('version_total', $meta->version_total);
                    $row->setAttribute('is_latest_version', $meta->is_latest_version);
                    $row->setAttribute('is_locked', $meta->is_locked);
                }

                return $row;
            });
        } else {
            Quotation::attachVersions($displayQuotes);
        }

        // Arrow always — one version or many (same as web detail)
        $showArrow = true;
        $openedId = (int) $quotation->id;
        $versionCount = $displayQuotes->count();

        $rows = $displayQuotes->map(function ($row) use ($showArrow, $openedId, $versionCount) {
            $payload = $this->quotationForApi($row) ?? [];
            $totals = $this->dealInvoiceTotals($row);
            $discountPercent = round((float) ($row->discount ?? 0), 2);
            $payload['discount'] = $discountPercent;
            $payload['discount_percent'] = $discountPercent;
            $payload['discount_amount'] = round((float) $totals['discount_amount'], 2);
            $payload['gst_amount'] = $totals['gst_total'];
            $payload['version_no'] = (int) ($row->version_no ?? 1);
            $payload['version_total'] = (int) ($row->version_total ?? max(1, $versionCount));
            $payload['is_latest_version'] = (bool) ($row->is_latest_version ?? true);
            $payload['is_latest'] = $payload['is_latest_version'];
            $payload['is_locked'] = (bool) $row->isLocked();
            $payload['show_arrow'] = true;
            $payload['is_open'] = (int) $row->id === $openedId;
            $payload['events'] = $this->quotationTimelineEvents($row);

            return $payload;
        })->values();

        return [
            'quotation' => $rows,
            'show_arrow' => true,
            'version_count' => $versionCount,
            'opened_quotation_id' => $openedId,
            // Edit form prefill: validity_days, valid_date, quotation_date, can_edit_validity
            'validity' => $this->quotationValidityFormState($quotation),
        ];
    }
    /** @param  \Illuminate\Support\Collection|iterable  $leads */
    protected function quotationEmailOptions($leads): array
    {
        $rows = [];
        $seen = [];

        foreach ($leads as $lead) {
            $label = collect([$lead->company_name, $lead->name])->filter()->implode(' — ')
                ?: ('Lead #' . $lead->id);

            $push = function (string $email, ?string $contactName = null) use (&$rows, &$seen, $lead, $label) {
                $email = trim($email);
                if ($email === '') {
                    return;
                }
                $key = strtolower($email);
                if (isset($seen[$key])) {
                    return;
                }
                $seen[$key] = true;
                $rows[] = [
                    'value' => $email,
                    'email' => $email,
                    'label' => $email,
                    'meta' => $label,
                    'lead_id' => (int) $lead->id,
                    'company_name' => $lead->company_name,
                    'name' => $contactName ?: $lead->name,
                    'salutation' => $lead->salutation,
                    'gstin' => $lead->gstin,
                    'mobile' => $lead->mobile,
                    'mobile_code' => $lead->mobile_code,
                ];
            };

            if (!empty($lead->email)) {
                $push((string) $lead->email, $lead->name);
            }
            foreach ($lead->contacts ?? [] as $contact) {
                if (!empty($contact->email)) {
                    $push((string) $contact->email, $contact->name);
                }
            }
        }

        return $rows;
    }

    protected function quotationLeadPrefill(Lead $lead, $selectedEmail = null): array
    {
        $email = trim((string) ($selectedEmail ?: $lead->email));
        $contact = null;
        if ($email !== '') {
            $contact = ($lead->contacts ?? collect())
                ->first(fn ($c) => strtolower(trim((string) $c->email)) === strtolower($email));
        }

        return [
            'lead_id' => (int) $lead->id,
            'salutation' => $lead->salutation,
            'name' => $contact?->name ?: $lead->name,
            'company_name' => $lead->company_name,
            'gstin' => $lead->gstin,
            'email' => $email !== '' ? $email : $lead->email,
            'mobile' => $contact?->mobile ?: $lead->mobile,
            'mobile_code' => $lead->mobile_code ?: '91',
            'designation' => null,
            'mailing_address' => $lead->mailing_address,
            'city' => $lead->city,
            'state' => $lead->state,
            'pincode' => $lead->pincode,
            'country' => $lead->country,
            'domain_type' => $lead->domain_type,
            'domain_name' => $lead->domain,
            'domain' => $lead->domain,
        ];
    }

    protected function discountQuotationPayload(Quotation $quotation): array
    {
        return [
            'id' => (int) $quotation->id,
            'quotation_no' => $quotation->quotation_no,
            'discount' => (float) $quotation->discount,
            'requested_discount' => $quotation->requested_discount !== null
                ? (float) $quotation->requested_discount
                : null,
            'approved_discount' => $quotation->approved_discount !== null
                ? (float) $quotation->approved_discount
                : null,
            'discount_status' => $quotation->discount_status,
            'discount_remark' => $quotation->discount_remark,
            'discount_rejection_reason' => $quotation->discount_rejection_reason,
            'discount_approver_id' => $quotation->discount_approver_id
                ? (int) $quotation->discount_approver_id
                : null,
            'discount_approver_name' => $quotation->discount_approver_name,
            'discount_decided_by' => $quotation->discount_decided_by,
            'discount_decided_at' => $quotation->discount_decided_at?->toDateTimeString(),
        ];
    }

    protected function quotationForApi($quotation): ?array
    {
        if (!$quotation) {
            return null;
        }
    
        if ($quotation instanceof Quotation) {
            $quotation->loadMissing('lead.contacts');
    
            $row = $quotation->toArray();
            $row['rejection_reason'] = $quotation->discount_rejection_reason;
    
            $lead = $quotation->lead;
    
            // Customer mobile from Lead or its contacts
            $contact = $lead?->contacts
                ->firstWhere('email', $quotation->email);
    
            $row['mobile'] = $lead?->mobile
                ?: ($contact?->mobile ?? null);
    
            $row['mobile_code'] = $quotation->mobile_code
                ?: ($lead?->mobile_code ?? null);

            // Resolved employee label (id → name); keep raw too
            $row['assigned_to_raw'] = $quotation->assigned_to;
            $row['assigned_to'] = $quotation->employeeName();
    
            // Date fields — short date + time (no ISO T / ms / Z)
            $row['date'] = $quotation->created_at?->format('Y-m-d');
            $row['quotation_date'] = $quotation->created_at?->format('Y-m-d');
            $row['created_at'] = $this->formatApiDateTime($quotation->created_at);
            $row['updated_at'] = $this->formatApiDateTime($quotation->updated_at);
            $row['sent_at'] = $this->formatApiDateTime($quotation->sent_at);
            $row['valid_date'] = $this->formatApiDateTime($quotation->valid_date, false);
            $row['expiry_date'] = $row['valid_date'];
            $row['validity_days'] = $quotation->validityDays();
            $row['is_expired'] = $quotation->isValidityExpired();
            $row['follow_up_date'] = $this->formatApiDateTime($quotation->follow_up_date);
            $row['domain_start'] = $this->formatApiDateTime($quotation->domain_start, false);
            $row['domain_end'] = $this->formatApiDateTime($quotation->domain_end, false);
    
            // Lead details
            $row['lead'] = $lead ? $lead->toArray() : null;
            if (is_array($row['lead'])) {
                $row['lead']['created_at'] = $this->formatApiDateTime($row['lead']['created_at'] ?? null);
                $row['lead']['updated_at'] = $this->formatApiDateTime($row['lead']['updated_at'] ?? null);
                $row['lead']['follow_up_date'] = $this->formatApiDateTime($row['lead']['follow_up_date'] ?? null);
            }
    
            $row['domain_name'] = $quotation->planDomain() ?: null;
        } else {
            $row = (array) $quotation;
        }
    
        $row['plans'] = $this->normalizePlansWithId($row['plans'] ?? []);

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

        if ($quotation instanceof Quotation) {
            $row['salutation'] = trim((string) ($quotation->salutation ?: optional($quotation->lead)->salutation ?: '')) ?: null;
            $row['contact_name'] = $quotation->contactNameWithSalutation() ?: ($quotation->name ?: null);
            $row['name_with_salutation'] = $row['contact_name'];
            $row['is_tizzy_plan'] = $quotation->isTizzyPlan();
            $row['plan_brand'] = $quotation->planBrand();
            $row['plan_icon_url'] = $quotation->planIconUrl();
            $row['version_no'] = (int) ($quotation->version_no ?? $row['version_no'] ?? 1);
            $row['version_total'] = (int) ($quotation->version_total ?? $row['version_total'] ?? 1);
            $row['is_latest_version'] = (bool) ($quotation->is_latest_version ?? $row['is_latest_version'] ?? true);
            $row['is_latest'] = $row['is_latest_version'];
            $row['is_locked'] = (bool) $quotation->isLocked();
        }

        // true = already sent for more discount
        $row['discount_sent'] = $this->isDiscountSent(
            $quotation instanceof Quotation ? $quotation : null,
            $row
        );
    
        return $row;
    }

    /** Short datetime for API: "23 Nov 2026 4:36 PM" (withTime=false → date only). */
    protected function formatApiDateTime($value, bool $withTime = true): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $dt = \Carbon\Carbon::parse($value)
                ->timezone(config('app.timezone', 'Asia/Kolkata'));

            return $withTime
                ? $dt->format('d M Y g:i A')
                : $dt->format('d M Y');
        } catch (\Throwable $e) {
            $clean = preg_replace('/\.\d+/', '', str_replace('T', ' ', rtrim((string) $value, 'Z'))) ?? (string) $value;

            return trim(substr($clean, 0, $withTime ? 16 : 10));
        }
    }

    /** True if "Send for more discount" was already submitted. */
    protected function isDiscountSent($quotation, array $row = []): bool
    {
        $status = strtolower(trim((string) (
            $quotation instanceof Quotation
                ? ($quotation->discount_status ?? '')
                : ($row['discount_status'] ?? '')
        )));

        return in_array($status, ['pending', 'approved'], true);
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
        $quotation->loadMissing('lead.contacts');
        $lead = $quotation->lead;
        $contact = $lead?->contacts->firstWhere('email', $quotation->email);
        $activated = (int) $quotation->order_id > 0;
        $paymentStatus = $this->normalizeInvoicePaymentStatus($quotation->payment_status ?: 'pending');
        $isRefunded = $paymentStatus === 'refunded';
        // List/detail: total_amount = GST-inclusive grand total (same as invoice / active order)
        $totalAmount = $this->dealGrandTotalAmount($quotation);
        $mobile = $quotation->mobile ?: ($contact?->mobile ?: $lead?->mobile);
        $mobileCode = $quotation->mobile_code ?: ($contact?->mobile_code ?: $lead?->mobile_code);
        $gstin = $quotation->gstin ?: $lead?->gstin;
        $billingAddress = $quotation->mailing_address ?: $lead?->mailing_address;
        $dealStatus = $isRefunded ? 'refunded' : ($activated ? 'active' : 'pending');
        $dealStatusLabel = $isRefunded ? 'Refunded' : ($activated ? 'Active' : 'Pending');

        return [
            'id' => (int) $quotation->id,
            'quotation_no' => $quotation->quotation_no,
            'company_name' => $quotation->company_name,
            'gstin' => $gstin,
            'mobile' => $mobile,
            'mobile_code' => $mobileCode,
            'billing_address' => $billingAddress,
            'mailing_address' => $billingAddress,
            'city' => $quotation->city ?: $lead?->city,
            'state' => $quotation->state ?: $lead?->state,
            'pincode' => $quotation->pincode ?: $lead?->pincode,
            'country' => $quotation->country ?: $lead?->country,
            'salutation' => trim((string) ($quotation->salutation ?: optional($quotation->lead)->salutation ?: '')) ?: null,
            'name' => $quotation->name,
            'contact_name' => $quotation->contactNameWithSalutation() ?: $quotation->name,
            'email' => $quotation->email,
            'invoice_type' => $quotation->invoice_type ?: null,
            'payment_status' => $paymentStatus,
            'payment_status_label' => $this->paymentStatusLabel($paymentStatus),
            'can_send_invoice' => $this->crmCanSendInvoice(),
            'invoice_send_options' => [
                'types' => [
                    ['value' => 'tax', 'label' => 'Tax Invoice'],
                    ['value' => 'proforma', 'label' => 'Proforma Invoice'],
                ],
                'payment_statuses' => [
                    ['value' => 'pending', 'label' => 'Pending'],
                    ['value' => 'paid', 'label' => 'Paid'],
                    ['value' => 'refunded', 'label' => 'Refunded'],
                ],
                'defaults' => [
                    'type' => 'tax',
                    'payment_status' => 'pending',
                ],
            ],
            'deal_type' => $quotation->deal_type ?: 'new',
            'deal_type_label' => $quotation->dealTypeLabel(),
            'provider_id' => $this->dealProviderId($quotation),
            'plan_name' => $quotation->plan_name,
            'domain_name' => $quotation->planDomain() ?: null,
            'quantity' => $quotation->quantity,
            'quotation_period' => $quotation->quotation_period,
            'renewal_date' => $this->dealRenewalDate($quotation),
            'total_amount' => $totalAmount,
            'discount' => (float) $quotation->discount,
            'assigned_to' => $quotation->employeeName(),
            'quotation_status' => (($statuses = $this->normalizedQuoteStatuses($quotation))[0]),
            'quotation_status_label' => $this->quotationStatusLabel($statuses[0]),
            'invoice_status' => $statuses[1],
            'invoice_status_label' => $this->invoiceStatusLabel($statuses[1]),
            'discount_sent' => $this->isDiscountSent($quotation),
            'status' => $dealStatus,
            'status_label' => $dealStatusLabel,
            'order_status' => $dealStatus,
            'order_status_label' => $dealStatusLabel,
            'activated' => $activated,
            'converted' => $activated, // legacy alias
            'can_activate' => !$activated && !$isRefunded,
            'action_label' => (!$activated && !$isRefunded) ? 'Activate' : null,
            'order_id' => $activated ? (int) $quotation->order_id : null,
            'crm_order_no' => $quotation->crm_order_no,
            'po_number' => $quotation->po_number,
            'po_journey_status' => $quotation->po_journey_status,
            'created_at' => optional($quotation->created_at)?->toDateTimeString(),
        ];
    }

    /** GST-inclusive amount for deals list/detail `total_amount`. */
    protected function dealGrandTotalAmount(Quotation $quotation): float
    {
        try {
            if ((int) $quotation->order_id > 0) {
                $orderAmount = DB::connection('pgsql_crm')->table('crm_orders')
                    ->where('id', (int) $quotation->order_id)
                    ->value('total_amount');
                if ($orderAmount !== null && (float) $orderAmount > 0) {
                    return round((float) $orderAmount, 2);
                }
            }

            $grand = (float) ($this->dealInvoiceTotals($quotation)['grand_total'] ?? 0);
            if ($grand > 0) {
                return round($grand, 2);
            }
        } catch (\Throwable $e) {
            // fall through
        }

        return round((float) ($quotation->total_amount ?? 0), 2);
    }

    /** Next renewal date for a deal (order first, then plan dates). */
    protected function dealRenewalDate(Quotation $quotation, $order = null): ?string
    {
        if ($order && !empty($order->renewal_date)) {
            try {
                return \Carbon\Carbon::parse($order->renewal_date)->toDateString();
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if ((int) $quotation->order_id > 0 && !$order) {
            try {
                $row = DB::connection('pgsql_crm')->table('crm_orders')
                    ->where('id', (int) $quotation->order_id)
                    ->value('renewal_date');
                if ($row) {
                    return \Carbon\Carbon::parse($row)->toDateString();
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $plans = is_array($quotation->plans) ? $quotation->plans : [];
        $dates = [];
        foreach ($plans as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            foreach (['next_renewal', 'renewal_date', 'billing_end_date'] as $key) {
                if (empty($plan[$key])) {
                    continue;
                }
                try {
                    $dates[] = \Carbon\Carbon::parse($plan[$key])->toDateString();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        return $dates ? min($dates) : null;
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

        $deal = $this->dealForApi($quotation);

        return [
            'deal' => $deal,
            'activated' => $activated,
            'converted' => $activated, // legacy alias
            'can_activate' => !$activated,
            'can_send_invoice' => $this->crmCanSendInvoice(),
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
                'renewal_date' => $this->dealRenewalDate($quotation, $order),
                'total_amount' => (float) ($totals['grand_total'] ?? $order->total_amount ?? 0),
                'employee' => $order->employee ?? $quotation->employeeName(),
                'salutation' => trim((string) ($quotation->salutation ?: optional($quotation->lead)->salutation ?: '')) ?: null,
                'customer_name' => $quotation->contactNameWithSalutation()
                    ?: ($order->customer_name ?? $quotation->name),
                'company_name' => $order->company_name ?? $quotation->company_name,
                'email' => $order->email ?? $quotation->email,
                'mobile' => $deal['mobile'],
                'mobile_code' => $deal['mobile_code'],
                'gstin' => $deal['gstin'],
                'billing_address' => $deal['billing_address'],
                'mailing_address' => $deal['mailing_address'],
                'city' => $deal['city'],
                'state' => $deal['state'],
                'pincode' => $deal['pincode'],
                'country' => $deal['country'],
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
            'links' => $this->dealDetailLinksForApi($quotation, $po),
            'invoices' => $this->dealInvoicesForApi($quotation),
            'po_journey' => [
                ['label' => 'PO', 'done' => $hasPoData],
                ['label' => 'Order Placed', 'done' => $activated],
            ],
            'billing_cycle_options' => ['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'],
        ];
    }

    /** Tax + Proforma invoice pair is for Account Team only. */
    protected function crmUserIsAccountTeam(?CrmUser $user = null): bool
    {
        $user = $user ?: ($this->currentCrmUser() ?: $this->crmUser());
        if (!$user) {
            return false;
        }

        return \App\Support\CrmPermissions::roleFamily($user->role ?? null) === 'account_team'
            || \App\Support\CrmPermissions::isAdminRole($user->role ?? null);
    }

    /** Account Manager/Admin → tax; others → proforma. */
    protected function defaultInvoiceTypeForUser(?CrmUser $user = null): string
    {
        return $this->crmUserIsAccountTeam($user) ? 'tax' : 'proforma';
    }

    protected function dealDetailLinksForApi(Quotation $quotation, array $po): array
    {
        $defaultType = $this->defaultInvoiceTypeForUser();
        $pdfInvoice = function (string $type) use ($quotation) {
            return route('crm.quotations.invoice.pdf', [
                'quotation' => $quotation,
                'type' => $type,
                'inline' => 1,
            ]);
        };

        $links = [
            // Web HTML (browser) — same as CRM deal page
            'view_quotation' => route('crm.quotations.serve', $quotation),
            'view_invoice' => route('crm.quotations.invoice', [
                'quotation' => $quotation,
                'type' => $defaultType,
            ]),
            'view_po' => !empty($po['po_number']) || !empty($po['po_document_url']) || !empty($po['po_mode'])
                ? route('crm.deals.po', $quotation)
                : null,
            // Direct PDF for React Native / Next.js (application/pdf, public)
            'quotation_pdf_url' => route('crm.quotations.serve', $quotation),
            'invoice_pdf_url' => $pdfInvoice($defaultType),
            'pdf_url' => $pdfInvoice($defaultType),
            // Same keys apps already use
            'quotation_url' => route('crm.quotations.serve', $quotation),
            'invoice_url' => $pdfInvoice($defaultType),
            'link' => $pdfInvoice($defaultType),
        ];

        if ($this->crmUserIsAccountTeam()) {
            $links['view_tax_invoice'] = route('crm.quotations.invoice', ['quotation' => $quotation, 'type' => 'tax']);
            $links['view_proforma_invoice'] = route('crm.quotations.invoice', ['quotation' => $quotation, 'type' => 'proforma']);
            $links['tax_invoice_pdf_url'] = $pdfInvoice('tax');
            $links['proforma_invoice_pdf_url'] = $pdfInvoice('proforma');
            $links['tax_invoice_url'] = $pdfInvoice('tax');
            $links['proforma_invoice_url'] = $pdfInvoice('proforma');
        }

        return $links;
    }

    /**
     * Account Manager/Admin → Tax + Proforma.
     * Others → empty (use links.pdf_url / links.invoice_pdf_url = proforma PDF).
     */
    protected function dealInvoicesForApi(Quotation $quotation): array
    {
        if (!$this->crmUserIsAccountTeam()) {
            return [];
        }

        $paymentStatus = $this->normalizeInvoicePaymentStatus($quotation->payment_status ?? 'pending');
        $lastType = $this->normalizeInvoiceDocType($quotation->invoice_type ?: 'tax');

        $build = function (string $type) use ($quotation, $paymentStatus, $lastType) {
            $data = $this->invoiceViewData($quotation, false, [
                'type' => $type,
                'payment_status' => $paymentStatus,
            ]);
            $pdfUrl = route('crm.quotations.invoice.pdf', [
                'quotation' => $quotation->id,
                'type' => $type,
                'inline' => 1,
            ]);

            return [
                'type' => $type,
                'invoice_type' => $type,
                'label' => $type === 'proforma' ? 'Proforma Invoice' : 'Tax Invoice',
                'doc_title' => $data['docTitle'] ?? ($type === 'proforma' ? 'Proforma Invoice' : 'Tax Invoice'),
                'invoice_no' => $data['invoiceNo'] ?? null,
                'invoice_date' => $data['invoiceDate'] ?? null,
                'payment_due_date' => $data['paymentDueDate'] ?? null,
                'payment_due_days' => $data['paymentDueDays'] ?? null,
                'payment_status' => $paymentStatus,
                'payment_status_label' => $this->paymentStatusLabel($paymentStatus),
                'grand_total' => (float) ($data['grandTotal'] ?? 0),
                'last_sent' => $lastType === $type && !empty($quotation->invoice_sent_at),
                'invoice_sent_at' => $lastType === $type
                    ? optional($quotation->invoice_sent_at)->toIso8601String()
                    : null,
                // Web HTML
                'view_url' => route('crm.quotations.invoice', [
                    'quotation' => $quotation->id,
                    'type' => $type,
                ]),
                // Direct PDF for React Native
                'pdf_url' => $pdfUrl,
                'link' => $pdfUrl,
                'invoice_url' => $pdfUrl,
            ];
        };

        return [
            $build('tax'),
            $build('proforma'),
        ];
    }

    protected function crmCanSendInvoice(?CrmUser $user = null): bool
    {
        $user = $user ?: ($this->currentCrmUser() ?: $this->crmUser());

        return \App\Support\CrmPermissions::canSendInvoice($user);
    }
}
