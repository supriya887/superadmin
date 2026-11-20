<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\QuotationController as WebQuotationController;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;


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
        $request->merge(['deal_type' => 'new', 'order_type' => 'new']);
        $quotation = $this->storeQuotation($request);

        return response()->json([
            'success' => true,
            'message' => 'Quotation saved.',
            'data' => ['quotation' => $this->quotationForApi($quotation)],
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
        $data = $this->quotationActivityState($quotation);
        $siblings = $quotation->siblingQuery()->orderBy('id')->get()->unique('id')->values();
        Quotation::attachVersions($siblings);
        if ($siblings->isEmpty()) {
            $siblings = collect([$quotation]);
        }

        $events = $siblings
            ->flatMap(function ($row) {
                return collect($this->quotationTimelineEvents($row))->map(function ($event) use ($row) {
                    $event['quotation_id'] = (int) $row->id;
                    $event['version_no'] = (int) ($row->version_no ?? 1);

                    return $event;
                });
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Quotation activity fetched successfully.',
            'data' => [
                'quotation_status' => $data['quoteStatus'],
                'invoice_status' => $data['invoiceStatus'],
                'quotation_emails' => $this->mailAddressList($data['quoteEmails'])->all(),
                'quotation_cc' => $this->mailAddressList($data['quoteCc'])->all(),
                'invoice_emails' => $this->mailAddressList($data['invoiceEmails'])->all(),
                'invoice_cc' => $this->mailAddressList($data['invoiceCc'])->all(),
                'events' => $events,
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

    protected function quotationForApi($quotation): ?array
{
    if (!$quotation) {
        return null;
    }

    if ($quotation instanceof Quotation) {

        $quotation->loadMissing('lead.contacts', 'lead.services');

        // All quotation columns
        $row = $quotation->getAttributes();

        // Lead details
        $lead = $quotation->lead;
        $leadData = $lead ? $lead->getAttributes() : [];

        // Customer information
        $row['mobile'] = $leadData['mobile'] ?? null;

        $row['mobile_code'] = $row['mobile_code']
            ?? ($leadData['mobile_code'] ?? null);

        $row['designation'] = $row['designation']
            ?? ($leadData['designation'] ?? null);

        // Customer address fallback
        foreach ([
            'company_name',
            'name',
            'salutation',
            'email',
            'gstin',
            'mailing_address',
            'city',
            'state',
            'pincode',
            'country',
        ] as $field) {
            $row[$field] = $row[$field]
                ?? ($leadData[$field] ?? null);
        }

        // Complete lead details
        $row['lead'] = $lead ? [
            ...$leadData,
            'contacts' => $lead->contacts->map(
                fn ($contact) => $contact->getAttributes()
            )->values()->all(),
        ] : null;

        // Domain
        $row['domain_name'] = $quotation->planDomain() ?: null;

        // Plans
        $row['plans'] = $quotation->plans ?? [];

        // Order type
        $row['order_type'] = $quotation->order_type;

        // Status
        [
            $row['quotation_status'],
            $row['invoice_status']
        ] = $this->normalizedQuoteStatuses($quotation);

        return $row;
    }

    return (array) $quotation;
}
}
