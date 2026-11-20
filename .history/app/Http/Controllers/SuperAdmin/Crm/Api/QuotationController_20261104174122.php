<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\QuotationController as WebQuotationController;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\Lead;


class QuotationController extends WebQuotationController
{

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

        [$quotations, , , $statusCounts] = $this->quotationList($request);

        return response()->json([
            'success' => true,
            'message' => 'Quotations fetched successfully.',
            'data' => [
                'quotations' => collect($quotations->items())
                    ->map(fn ($row) => $this->quotationForApi($row))
                    ->values(),
                'pagination' => [
                    'current_page' => $quotations->currentPage(),
                    'last_page' => $quotations->lastPage(),
                    'per_page' => $quotations->perPage(),
                    'total' => $quotations->total(),
                ],
                'status_counts' => $statusCounts,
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
        $quotation = $this->saveQuotationStatuses($request, $quotation);

        return response()->json([
            'success' => true,
            'message' => 'Quotation status updated.',
            'data' => ['quotation' => $this->quotationForApi($quotation->refresh())],
        ]);
    }

   
public function activity(Quotation $quotation)
{
    $siblings = $quotation->siblingQuery()
        ->orderBy('id')
        ->get()
        ->push($quotation)
        ->unique('id')
        ->sortBy('id')
        ->values();

    Quotation::attachVersions($siblings);

    $normalizeEmails = function ($value) {
        if (is_string($value)) {
            $value = json_decode($value, true) ?: [];
        }

        return collect($value ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();
    };

    $versions = $siblings->map(function ($row) use ($normalizeEmails) {

        [$quoteStatus, $invoiceStatus] =
            $this->normalizedQuoteStatuses($row);

        $quoteTo = $normalizeEmails($row->sent_emails);
        $quoteCc = $normalizeEmails($row->sent_cc_emails);

        $invoiceTo = $normalizeEmails($row->invoice_sent_emails);
        $invoiceCc = $normalizeEmails($row->invoice_sent_cc_emails);

        return [
            'quotation_id' => (int) $row->id,
            'quotation_number' => $row->quotation_no,
            'quotation_version' => (int) ($row->version_no ?? 1),
            'is_latest_version' => (bool) ($row->is_latest_version ?? false),

            'customer' => [
                'name' => $row->name,
                'company_name' => $row->company_name,
                'email' => $row->email,
            ],

            'quotation' => [
                'status' => $quoteStatus,
                'total_send_count' => $quoteTo->isNotEmpty()
                    || $row->sent_at ? 1 : 0,
                'sent_to' => $quoteTo->all(),
                'sent_cc' => $quoteCc->all(),
                'sent_at' => $row->sent_at,

                'approval' => [
                    'status' => $quoteStatus,
                    'approved_or_rejected_by_email' => $row->responded_email,
                    'responded_at' => $row->responded_at,
                ],
            ],

            'invoice' => [
                'status' => $invoiceStatus,
                'total_send_count' => $invoiceTo->isNotEmpty()
                    || $row->invoice_sent_at ? 1 : 0,
                'sent_to' => $invoiceTo->all(),
                'sent_cc' => $invoiceCc->all(),
                'sent_at' => $row->invoice_sent_at,

                'approval' => [
                    'status' => $invoiceStatus,
                    'approved_or_rejected_by_email' =>
                        $row->invoice_responded_email
                        ?: $row->responded_email,
                    'responded_at' =>
                        $row->invoice_responded_at,
                ],
            ],
        ];
    })->values();

    $events = $siblings
        ->flatMap(function ($row) {
            return collect($this->quotationTimelineEvents($row))
                ->map(function ($event) use ($row) {
                    $event['quotation_id'] = (int) $row->id;
                    $event['quotation_number'] = $row->quotation_no;
                    $event['quotation_version'] =
                        (int) ($row->version_no ?? 1);

                    return $event;
                });
        })
        ->values();

    $totalQuotationSends = $versions->sum(
        'quotation.total_send_count'
    );

    $totalInvoiceSends = $versions->sum(
        'invoice.total_send_count'
    );

    $allQuotationEmails = $versions
        ->flatMap(fn ($v) => $v['quotation']['sent_to'])
        ->unique()
        ->values();

    $allInvoiceEmails = $versions
        ->flatMap(fn ($v) => $v['invoice']['sent_to'])
        ->unique()
        ->values();

    return response()->json([
        'success' => true,
        'message' => 'Quotation activity history fetched successfully.',

        'data' => [
            'quotation_summary' => [
                'total_versions' => $versions->count(),
                'total_quotation_send_count' => $totalQuotationSends,
                'total_invoice_send_count' => $totalInvoiceSends,
                'total_quotation_recipients' => $allQuotationEmails->count(),
                'total_invoice_recipients' => $allInvoiceEmails->count(),
                'quotation_recipients' => $allQuotationEmails->all(),
                'invoice_recipients' => $allInvoiceEmails->all(),
            ],

            'quotation_versions' => $versions->all(),

            'activity_timeline' => $events->all(),
        ],
    ]);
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
    
        return $row;
    }
}
