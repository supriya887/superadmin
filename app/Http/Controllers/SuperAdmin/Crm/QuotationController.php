<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\LeadService;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuotationController extends Controller
{
    public function index(Request $request)
    {
        [$quotations, $tab, $status, $statusCounts] = $this->quotationList($request);

        return view('superadmin.crm.quotations.index', compact('quotations', 'tab', 'status', 'statusCounts'));
    }

    public function deals(Request $request)
    {
        $payload = $this->dealsList($request);

        return view('superadmin.crm.quotations.deals', $payload);
    }

    /**
     * Shared deals listing for web + API (search, filters, sort, pagination).
     */
    public function dealsList(Request $request): array
    {
        $this->ensureQuotationColumn('order_id', 'bigint NULL');
        $this->ensureQuotationColumn('crm_order_no', 'varchar(50) NULL');
        $this->ensureCrmOrdersTable();

        // Aliases
        if (!$request->filled('search') && $request->filled('name')) {
            $request->merge(['search' => $request->input('name')]);
        }
        if (!$request->filled('assigned_to') && $request->filled('employee')) {
            $request->merge(['assigned_to' => $request->input('employee')]);
        }
        if (!$request->filled('status') && $request->filled('deal_status')) {
            $request->merge(['status' => $request->input('deal_status')]);
        }

        $query = Quotation::query()
            ->with('lead')
            ->crmDeals();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'ilike', "%{$search}%")
                    ->orWhere('name', 'ilike', "%{$search}%")
                    ->orWhere('quotation_no', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('crm_order_no', 'ilike', "%{$search}%")
                    ->orWhere('assigned_to', 'ilike', "%{$search}%")
                    ->orWhere('plan_name', 'ilike', "%{$search}%")
                    ->orWhere('domain_name', 'ilike', "%{$search}%");
            });
        }

        $status = strtolower(trim((string) $request->input('status', '')));
        if (in_array($status, ['converted', 'activated', 'active'], true)) {
            $query->where('order_id', '>', 0);
        } elseif (in_array($status, ['pending', 'not_converted', 'not_activated'], true)) {
            $query->where(function ($q) {
                $q->whereNull('order_id')->orWhere('order_id', '<=', 0);
            });
        }

        if ($request->filled('deal_type')) {
            $dealType = trim((string) $request->deal_type);
            if (array_key_exists($dealType, Quotation::DEAL_TYPES)) {
                $query->where('deal_type', $dealType);
            }
        }

        if ($request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $query->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
        }

        $poStatus = strtolower(trim((string) $request->input('po_status', '')));
        if ($poStatus === 'pending' || $poStatus === 'pending_po') {
            $query->where(function ($q) {
                $q->whereNull('po_journey_status')
                    ->orWhere('po_journey_status', '')
                    ->orWhereRaw("LOWER(TRIM(COALESCE(po_journey_status, ''))) = 'pending'");
            });
        } elseif (in_array($poStatus, ['po_done', 'done', 'uploaded', 'generated'], true)) {
            $query->whereRaw("LOWER(TRIM(COALESCE(po_journey_status, ''))) IN ('po_done', 'done', 'uploaded', 'generated')");
        } elseif ($poStatus === 'placed') {
            $query->where(function ($q) {
                $q->whereRaw("LOWER(TRIM(COALESCE(po_journey_status, ''))) = 'placed'")
                    ->orWhere('order_id', '>', 0);
            });
        }

        $dateType = strtolower(trim((string) $request->input('date_type', 'created')));
        $dateType = match ($dateType) {
            'update', 'updated', 'updated_at', 'updated date' => 'updated',
            'create', 'created_at', 'created date', '' => 'created',
            default => in_array($dateType, ['created', 'updated'], true) ? $dateType : 'created',
        };
        $dateColumn = $dateType === 'updated' ? 'updated_at' : 'created_at';

        if ($request->filled('from')) {
            $query->whereDate($dateColumn, '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate($dateColumn, '<=', $request->to);
        }

        $sort = strtolower(trim((string) $request->input('sort', 'created_at')));
        $sortMap = [
            'created' => 'created_at',
            'created_at' => 'created_at',
            'updated' => 'updated_at',
            'updated_at' => 'updated_at',
            'company' => 'company_name',
            'company_name' => 'company_name',
            'quotation' => 'quotation_no',
            'quotation_no' => 'quotation_no',
            'amount' => 'total_amount',
            'total_amount' => 'total_amount',
            'employee' => 'assigned_to',
            'assigned_to' => 'assigned_to',
            'deal_type' => 'deal_type',
            'plan' => 'plan_name',
            'plan_name' => 'plan_name',
        ];
        $sortColumn = $sortMap[$sort] ?? 'created_at';
        $sortDir = strtolower(trim((string) $request->input('sort_dir', $request->input('direction', 'desc'))));
        $sortDir = in_array($sortDir, ['asc', 'desc'], true) ? $sortDir : 'desc';
        $query->orderBy($sortColumn, $sortDir)->orderByDesc('id');

        if ($request->attributes->get('deals_show_all')) {
            $perPage = max((clone $query)->count(), 1);
        } else {
            $perPage = (int) $request->input('per_page', 10);
            $perPage = max(1, min($perPage, 100));
        }
        $page = max(1, (int) $request->input('page', 1));

        $deals = $query
            ->paginate($perPage, ['*'], 'page', $page)
            ->withQueryString();

        $employees = $this->dealAssigneeNames();
        $dealTypes = collect(Quotation::DEAL_TYPES)
            ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])
            ->values()
            ->all();

        $filtersOpen = $request->boolean('filter_open')
            || $request->filled('status')
            || $request->filled('deal_type')
            || $request->filled('assigned_to')
            || $request->filled('po_status')
            || $request->filled('from')
            || $request->filled('to')
            || ($request->filled('date_type') && $request->input('date_type') !== 'created')
            || ($request->filled('sort') && $request->input('sort') !== 'created_at');

        return compact(
            'deals',
            'employees',
            'dealTypes',
            'filtersOpen',
            'dateType',
            'sortColumn',
            'sortDir'
        );
    }

    protected function dealAssigneeNames()
    {
        try {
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

    public function showDeal(Quotation $quotation)
    {
        abort_unless($quotation->isCrmDeal(), 404);
        $quotation->loadMissing('lead');
        $this->ensureDealPoColumns();

        $converted = (int) $quotation->order_id > 0;
        $order = null;
        if ($converted) {
            $order = DB::connection('pgsql_crm')->table('crm_orders')->where('id', $quotation->order_id)->first();
            // Do not auto-activate here — PO must be done first, then Activate.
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
                'created_at' => $quotation->created_at,
                'updated_at' => $quotation->updated_at,
            ];
            $converted = false;
        }

        $po = $this->resolveDealPo($quotation, $converted ? $order : null);
        $order->po_mode = $po['po_mode'];
        $order->po_number = $po['po_number'];
        $order->po_date = $po['po_date'];
        $order->po_amount = $po['po_amount'];
        $order->po_document_url = $po['po_document_url'];
        $order->po_journey_status = $po['po_journey_status'];

        $startDefaults = $this->dealStartDefaults($quotation);
        $totals = $this->dealInvoiceTotals($quotation);

        // Keep stored order amount aligned with invoice grand total.
        if ($converted && (int) ($order->id ?? 0) > 0 && ($totals['grand_total'] ?? 0) > 0
            && abs((float) ($order->total_amount ?? 0) - (float) $totals['grand_total']) > 0.009) {
            DB::connection('pgsql_crm')->table('crm_orders')->where('id', (int) $order->id)->update([
                'total_amount' => round((float) $totals['grand_total'], 2),
                'updated_at' => now(),
            ]);
            $order->total_amount = round((float) $totals['grand_total'], 2);
        }

        return view('superadmin.crm.quotations.deal_order', [
            'title' => $converted ? 'Order Details' : 'Order preview',
            'order' => $order,
            'quotation' => $quotation,
            'items' => $this->dealOrderItems($order),
            'converted' => $converted,
            'defaultStart' => $startDefaults['start'],
            'defaultCycle' => $startDefaults['cycle'],
            'totals' => $totals,
        ]);
    }

    /** Same amount / discount / GST / grand total as CRM invoice. */
    protected function dealInvoiceTotals(Quotation $quotation): array
    {
        $data = $this->invoiceViewData($quotation);
        $subTotal = round((float) collect($data['sheets'] ?? [])->sum('sub'), 2);
        $discountAmount = round((float) ($data['discountAmount'] ?? 0), 2);
        $cgst = round((float) ($data['cgstTotal'] ?? 0), 2);
        $sgst = round((float) ($data['sgstTotal'] ?? 0), 2);
        $igst = round((float) ($data['igstTotal'] ?? 0), 2);

        return [
            'sub_total' => $subTotal,
            'discount_percent' => (float) ($quotation->discount ?? 0),
            'discount_amount' => $discountAmount,
            'taxable_amount' => round($subTotal - $discountAmount, 2),
            'tax_type' => (string) ($data['taxType'] ?? 'cgst'),
            'cgst_total' => $cgst,
            'sgst_total' => $sgst,
            'igst_total' => $igst,
            'gst_total' => round($cgst + $sgst + $igst, 2),
            'grand_total' => round((float) ($data['grandTotal'] ?? 0), 2),
        ];
    }

    public function showDealOrder(int $id)
    {
        $this->ensureCrmOrdersTable();
        $row = DB::connection('pgsql_crm')->table('crm_orders')->where('id', $id)->first();
        abort_if(!$row, 404);
        $quotation = Quotation::query()->findOrFail($row->quotation_id);

        return redirect()->route('crm.deals.view', $quotation);
    }

    public function convertToOrder(Request $request, Quotation $quotation)
    {
        if (!$quotation->isCrmDeal()) {
            return back()->with('error', 'Quotation and invoice must both be approved.');
        }

        $this->ensureDealPoColumns();
        if (!$this->dealHasPo($quotation)) {
            return back()->with('error', 'Generate or upload PO first, then activate the order.');
        }

        $request->validate([
            'start_date' => 'required|date',
            'billing_cycle' => 'nullable|in:Monthly,Quarterly,Half Yearly,Yearly,3 Yearly',
        ], [
            'start_date.required' => 'Start date is required to activate the deal.',
        ]);

        try {
            $order = $this->convertDealIfNeeded($quotation, $request->input('start_date'), $request->input('billing_cycle'));
        } catch (\Throwable $e) {
            Log::error('CRM deal convert failed', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Could not create CRM order: ' . $e->getMessage());
        }

        return redirect()
            ->route('crm.deals.view', $quotation)
            ->with('success', 'CRM order ' . $order['order_no'] . ' activated.');
    }

    public function saveDealPo(Request $request, Quotation $quotation)
    {
        if (!$quotation->isCrmDeal()) {
            return back()->with('error', 'Quotation and invoice must both be approved.');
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
        // PDF title only when generating; not stored as PO number unless user entered one.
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

        // Save PO only — do not activate. Activate is a separate step after PO.
        if ($row) {
            DB::connection('pgsql_crm')->table('crm_orders')->where('id', $row->id)->update($poData + [
                'po_journey_status' => 'po_done',
                'updated_at' => now(),
            ]);
        }

        return redirect()
            ->route('crm.deals.view', $quotation)
            ->with('success', ($mode === 'uploaded' ? 'PO uploaded.' : 'PO generated.') . ' Next: Activate the order.');
    }

    protected function dealHasPo(Quotation $quotation): bool
    {
        $row = DB::connection('pgsql_crm')->table('crm_orders')->where('quotation_id', $quotation->id)->first();
        if (!$row && (int) $quotation->order_id > 0) {
            $row = DB::connection('pgsql_crm')->table('crm_orders')->where('id', (int) $quotation->order_id)->first();
        }
        $po = $this->resolveDealPo($quotation, $row);

        return !empty($po['po_mode']) || !empty($po['po_document_url']) || !empty($po['po_number']);
    }

    /** Convert to order = activate the CRM order. */
    protected function activateCrmOrder(int $orderId, ?Quotation $quotation = null): void
    {
        if ($orderId <= 0) {
            return;
        }

        $update = [
            'status' => 'active',
            'po_journey_status' => 'placed',
            'updated_at' => now(),
        ];

        if ($quotation) {
            $grand = (float) ($this->dealInvoiceTotals($quotation)['grand_total'] ?? 0);
            if ($grand > 0) {
                $update['total_amount'] = round($grand, 2);
            }
        }

        DB::connection('pgsql_crm')->table('crm_orders')->where('id', $orderId)->update($update);
    }

    public function dealPoPdf(Quotation $quotation)
    {
        $this->ensureDealPoColumns();
        $row = DB::connection('pgsql_crm')->table('crm_orders')->where('quotation_id', $quotation->id)->first();
        $po = $this->resolveDealPo($quotation, $row);

        abort_if(empty($po['po_mode']) && empty($po['po_document_url']) && empty($po['po_number']), 404, 'PO document not found.');

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($po['po_number'] ?: ('PO-' . ($row->order_no ?? $quotation->quotation_no ?: $quotation->id))));
        $storedPath = (string) ($po['po_document_url'] ?? '');
        if ($storedPath !== '' && Storage::disk('public')->exists($storedPath)) {
            $binary = Storage::disk('public')->get($storedPath);
            if ($binary !== '') {
                return response($binary, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $filename . '.pdf"',
                ]);
            }
        }

        if (($po['po_mode'] ?? '') === 'generated') {
            $poNumber = (string) ($po['po_number'] ?: ('PO-' . ($row->order_no ?? $quotation->id)));
            $binary = $this->renderDealPoPdf($quotation, $poNumber);
            if ($binary) {
                return response($binary, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $filename . '.pdf"',
                ]);
            }
        }

        abort(404, 'PO document not found.');
    }

    public function create(Request $request)
    {
        return view('superadmin.crm.quotations.create', $this->quotationFormState($request));
    }

    public function edit(Quotation $quotation)
    {
        if ($quotation->isLocked()) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', 'This quotation cannot be edited because it is already approved.');
        }
        $leads = Lead::with(['contacts:id,lead_id,name,email,mobile'])
            ->orderBy('company_name')
            ->get([
            'id', 'company_name', 'name', 'salutation', 'email', 'gstin', 'designation', 'mobile', 'mobile_code',
            'domain', 'domain_type', 'domain_rate', 'sac', 'domain_start', 'domain_end',
        ]);
        $lead = $quotation->lead_id ? Lead::with('services.plan')->find($quotation->lead_id) : null;
        $services = $lead
            ? $lead->services->reject(fn ($s) => $s->isCompetitorInfo())->values()
            : collect();
        $providers = Provider::orderBy('name')->get(['id', 'name']);
        $plans = Plan::query()
            ->whereIn('provider_id', $providers->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'provider_id', 'name', 'title', 'slug', 'actual_price', 'price']);
        $providerPlans = $plans
            ->groupBy('provider_id')
            ->map(function ($group) {
                return $group->map(function ($plan) {
                    $rate = $plan->actual_price > 0 ? $plan->actual_price : ($plan->price > 0 ? $plan->price : 0);
                    return [
                        'id' => $plan->id,
                        'name' => $plan->name ?: $plan->title,
                        'sku' => $plan->slug,
                        'slug' => $plan->slug,
                        'actual_price' => (float) $plan->actual_price,
                        'rate' => (float) $rate,
                    ];
                })->values();
            })
            ->toArray();
        $currentServices = $this->currentServicesFor($lead);
        $orderServices = $this->activeOrderServices($lead);
        $domainPlans = $this->domainPlanUsage($lead);
        $activeOrderDomains = $this->activeOrderDomains();

        return view('superadmin.crm.quotations.create', compact('leads', 'lead', 'services', 'providers', 'providerPlans', 'quotation', 'currentServices', 'orderServices', 'domainPlans', 'activeOrderDomains'));
    }

    public function store(Request $request)
    {
        $this->storeQuotation($request);

        return redirect()
            ->route('crm.quotations')
            ->with('success', 'Quotation saved.');
    }

    public function update(Request $request, Quotation $quotation)
    {
        $result = $this->updateQuotation($request, $quotation);

        if (!empty($result['error'])) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', $result['error']);
        }

        return redirect()
            ->route('crm.quotations.show', $result['quotation'])
            ->with('success', $result['message']);
    }

    public function show(Quotation $quotation)
    {
        return view('superadmin.crm.quotations.show', $this->quotationDetail($quotation));
    }

    public function activity(Quotation $quotation)
    {
        return view('superadmin.crm.quotations.activity', $this->quotationActivityState($quotation));
    }

    public function updateStatuses(Request $request, Quotation $quotation)
    {
        $this->saveQuotationStatuses($request, $quotation);

        return back()->with('success', 'Quotation status updated.');
    }

    public function download(Quotation $quotation)
    {
        return $this->quotationFile($quotation);
    }

    public function invoice(Quotation $quotation)
    {
        $data = $this->invoiceState($quotation);
        if (!empty($data['error'])) {
            // Public route — do not redirect into auth-only pages
            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $data['error'],
                ], 422);
            }

            return response($data['error'], 422, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return view('superadmin.crm.quotations.invoice', $data);
    }

    public function downloadInvoice(Quotation $quotation)
    {
        $file = $this->invoiceFile($quotation);
        if (is_array($file)) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', $file['error']);
        }

        return $file;
    }

    public function sendInvoice(Request $request)
    {
        $result = $this->sendInvoiceMail($request);

        return back()->with(!empty($result['error']) ? 'error' : 'success', $result['error'] ?? $result['message']);
    }

    public function send(Request $request)
    {
        $result = $this->sendQuotationMail($request);

        return back()->with(!empty($result['error']) ? 'error' : 'success', $result['error'] ?? $result['message']);
    }

    public function respond(Request $request, Quotation $quotation, string $action)
    {
        return $this->showEmailResponsePage($request, $quotation, $action, 'quotation', false);
    }

    public function respondApply(Request $request, Quotation $quotation, string $action)
    {
        return $this->showEmailResponsePage($request, $quotation, $action, 'quotation', true);
    }

    public function respondInvoice(Request $request, Quotation $quotation, string $action)
    {
        return $this->showEmailResponsePage($request, $quotation, $action, 'invoice', false);
    }

    public function respondInvoiceApply(Request $request, Quotation $quotation, string $action)
    {
        return $this->showEmailResponsePage($request, $quotation, $action, 'invoice', true);
    }

protected function quotationList(Request $request): array
    {
        $this->ensureDomainColumns();
        $tab = $request->get('tab', 'all');
        $status = $request->get('status');

        $query = Quotation::query()->latest();

        if ($request->filled('from') || $request->filled('to')) {
            $dateColumn = match ($request->get('date_type')) {
                'follow_up' => 'follow_up_date',
                'sent' => 'sent_at',
                default => 'created_at',
            };
            if ($request->filled('from')) {
                $query->whereDate($dateColumn, '>=', $request->from);
            }
            if ($request->filled('to')) {
                $query->whereDate($dateColumn, '<=', $request->to);
            }
        }

        if ($request->filled('search')) {

        $search = trim((string) $request->search);
    
        $query->where(function ($q) use ($search) {
    
            $q->where('company_name', 'ilike', "%{$search}%")
                ->orWhere('name', 'ilike', "%{$search}%")
                ->orWhere('quotation_no', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%")
    
                ->orWhereHas('lead', function ($lead) use ($search) {
    
                    $lead->where('name', 'ilike', "%{$search}%")
                        ->orWhere('company_name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('mobile', 'ilike', "%{$search}%")
                        ->orWhere('gstin', 'ilike', "%{$search}%");
    
                    if (ctype_digit($search)) {
                        $lead->orWhere('id', (int) $search);
                    }
                });
    
            if (ctype_digit($search)) {
                $q->orWhere('lead_id', (int) $search);
            }
        });
    }

        if ($tab === 'email') {
            $query->whereNotNull('sent_at');
        }

        if ($tab === 'discount' && !$status) {
            $status = 'pending';
        }

        if ($status && $status !== 'all') {
            if ($tab === 'discount') {
                $query->where('discount_status', $status);
            } elseif ($tab === 'email' && $status === 'pending') {
                $query->where(function ($q) {
                    $q->whereNull('quotation_status')
                        ->orWhereRaw("lower(quotation_status) not in ('approved', 'rejected')");
                });
            } elseif ($tab === 'email' && in_array($status, ['approved', 'rejected'], true)) {
                $query->whereRaw('lower(quotation_status) = ?', [$status]);
            } elseif ($tab !== 'email') {
                $query->where('invoice_status', $status);
            }
        }

        $quotations = $query->paginate(10)->withQueryString();
        Quotation::attachVersions($quotations->getCollection());

        $statusCounts = [
            'pending' => Quotation::where('discount_status', 'pending')->count(),
            'approved' => Quotation::where('discount_status', 'approved')->count(),
            'rejected' => Quotation::where('discount_status', 'rejected')->count(),
            'all' => Quotation::count(),
        ];

        if ($tab === 'email') {
            $sent = Quotation::query()->whereNotNull('sent_at');
            $statusCounts = [
                'pending' => (clone $sent)->where(function ($q) {
                    $q->whereNull('quotation_status')
                        ->orWhereRaw("lower(quotation_status) not in ('approved', 'rejected')");
                })->count(),
                'approved' => (clone $sent)->whereRaw("lower(quotation_status) = 'approved'")->count(),
                'rejected' => (clone $sent)->whereRaw("lower(quotation_status) = 'rejected'")->count(),
                'all' => (clone $sent)->count(),
            ];
        }

        return [$quotations, $tab, $status, $statusCounts];
    }

    protected function dealOrderItems(object $order): array
    {
        $rawPlans = is_string($order->plans ?? null) ? json_decode($order->plans, true) : ($order->plans ?? []);
        $rawPlans = is_array($rawPlans) ? $rawPlans : [];
        $items = [];
        foreach ($rawPlans as $plan) {
            $qty = max(1, (int) ($plan['quantity'] ?? 1));
            $unit = (float) ($plan['rate'] ?? $plan['unit_price'] ?? 0);
            $items[] = [
                'name' => $plan['plan_name'] ?? $plan['name'] ?? ($order->plan_name ?: 'Plan'),
                'description' => ($plan['quote_period'] ?? $order->period ?? '')
                    . (!empty($plan['next_renewal']) ? ' · Renews ' . Carbon::parse($plan['next_renewal'])->format('d-m-Y') : ''),
                'domain' => $order->domain_name ?: '',
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => round($unit * $qty, 2),
            ];
        }
        if ($items === []) {
            $items[] = [
                'name' => $order->plan_name ?: 'CRM plan',
                'description' => $order->period ?: '',
                'domain' => $order->domain_name ?: '',
                'quantity' => max(1, (int) ($order->quantity ?: 1)),
                'unit_price' => (float) $order->total_amount,
                'total' => (float) $order->total_amount,
            ];
        }

        return $items;
    }

    protected function createCrmOrderFromDeal(Quotation $quotation, Carbon $start, ?string $billingCycle = null): array
    {
        $plans = is_array($quotation->plans) ? array_values($quotation->plans) : [];
        if ($billingCycle) {
            $plans = array_map(fn ($plan) => array_merge($plan, ['quote_period' => $billingCycle]), $plans);
        }
        $plans = $this->orderRenewalDates($quotation, $plans, $start);
        $renewals = array_filter(array_column($plans, 'next_renewal'));
        $this->ensureDomainColumns();
        $this->ensureCrmOrderColumn('start_date', 'date NULL');
        $this->ensureCrmOrderColumn('renewal_date', 'date NULL');
        $orderNo = $this->nextCrmOrderNo();
        $grandTotal = (float) ($this->dealInvoiceTotals($quotation)['grand_total'] ?? $quotation->total_amount ?? 0);

        $id = (int) DB::connection('pgsql_crm')->table('crm_orders')->insertGetId([
            'quotation_id' => $quotation->id,
            'lead_id' => $quotation->lead_id,
            'order_no' => $orderNo,
            'company_name' => $quotation->company_name,
            'customer_name' => $quotation->name,
            'email' => $quotation->email,
            'employee' => $quotation->employeeName(),
            'domain_name' => $quotation->domain_name ?: optional($quotation->lead)->domain,
            'plan_name' => $quotation->plan_name,
            'quantity' => max(1, (int) ($quotation->quantity ?: 1)),
            'total_amount' => round($grandTotal, 2),
            'period' => $billingCycle ?: $quotation->quotation_period,
            'start_date' => $start->toDateString(),
            'renewal_date' => $renewals ? min($renewals) : null,
            'status' => 'active',
            'plans' => json_encode($plans),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'order_no' => $orderNo];
    }

    protected function orderRenewalDates(Quotation $quotation, array $plans, Carbon $start): array
    {
        $type = $quotation->deal_type ?: 'new';

        foreach ($plans as $i => $plan) {
            $period = $plan['quote_period'] ?? null;
            $current = $type !== 'new' && !empty($plan['renewal_date']) ? Carbon::parse($plan['renewal_date']) : null;

            if (!$current) {
                $renewal = $this->nextRenewal($start, $period, $plan['provider_id'] ?? null);
            } elseif (in_array($type, ['renewal', 'downgrade'], true)) {
                $renewal = $current->addMonthsNoOverflow($this->periodMonths($period));
            } else {
                $renewal = $current;
            }

            $plans[$i]['start_date'] = $start->toDateString();
            $plans[$i]['next_renewal'] = $renewal->toDateString();
        }

        return $plans;
    }

    /** Public (no auth): inline quotation PDF — generates if missing. */
    public function serveQuotation(Quotation $quotation)
    {
        $name = 'quotation-' . preg_replace(
            '/[^A-Za-z0-9\-]+/',
            '-',
            $quotation->quotation_no ?: (string) $quotation->id
        ) . '.pdf';

        $path = 'quotations/' . $name;
        $binary = null;

        if (Storage::disk('local')->exists($path)) {
            $binary = Storage::disk('local')->get($path);
        }

        if ($binary === null || $binary === '') {
            $quotation->loadMissing('lead.services');
            $sheets = $this->buildSheets($quotation);
            $html = $this->quotationPdfHtml($quotation, $sheets);
            $binary = $this->htmlToPdf($html);
            if ($binary) {
                try {
                    Storage::disk('local')->put($path, $binary);
                } catch (\Throwable $e) {
                    // ignore store errors; still stream response
                }
            } elseif ($html) {
                return response($html, 200, [
                    'Content-Type' => 'text/html; charset=UTF-8',
                ]);
            }
        }

        if (!$binary) {
            return response('Quotation could not be generated.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $name . '"',
        ]);
    }
    protected function dealStartDefaults(Quotation $quotation): array
    {
        $plans = is_array($quotation->plans) ? array_values($quotation->plans) : [];
        $plan = $plans[0] ?? [];
        $type = $quotation->deal_type ?: 'new';
        $cycle = $quotation->quotation_period ?: 'Yearly';
        $start = !empty($plan['billing_start_date']) ? Carbon::parse($plan['billing_start_date']) : now();

        if ($type !== 'new') {
            $quotation->loadMissing('lead.services');
            $service = null;
            if (!empty($plan['from_service_id']) && $quotation->lead) {
                $service = $quotation->lead->services->firstWhere('id', (int) $plan['from_service_id']);
            }
            $cycle = $this->billingCycleFor($quotation, $plan, $service) ?: $cycle;
            $renewal = $plan['renewal_date'] ?? optional($service)->renewal_date;
            if ($renewal) {
                $providerId = optional($service)->provider_id ?: ($plan['provider_id'] ?? null);
                $renewalDate = Carbon::parse($renewal);
                $start = in_array($type, ['renewal', 'downgrade'], true)
                    ? $renewalDate->copy()->addDay()
                    : $this->periodStart($renewalDate, $cycle, $providerId);
            }
        }

        return ['start' => $start->toDateString(), 'cycle' => $this->canonicalPeriod($cycle)];
    }

    protected function billingCycleFor(Quotation $quotation, array $plan = [], $service = null): string
    {
        $type = $quotation->deal_type ?: 'new';
        if (!$service && !empty($plan['from_service_id'])) {
            $quotation->loadMissing('lead.services');
            $service = optional($quotation->lead)->services?->firstWhere('id', (int) $plan['from_service_id']);
        }
        if (in_array($type, ['license_addon', 'upgrade', 'partial_upgrade', 'renewal', 'downgrade'], true) && !empty(optional($service)->quote_period)) {
            return $this->canonicalPeriod($service->quote_period);
        }

        return $this->canonicalPeriod($plan['quote_period'] ?? $quotation->quotation_period ?: 'Yearly');
    }

    protected function canonicalPeriod(?string $period): string
    {
        $period = trim((string) $period);
        foreach (['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'] as $label) {
            if (strcasecmp($period, $label) === 0) {
                return $label;
            }
        }

        return $period !== '' ? $period : 'Yearly';
    }

    protected function periodStart(Carbon $renewal, ?string $period, $providerId): Carbon
    {
        $isGoogle = stripos((string) optional(Provider::find($providerId))->name, 'google') !== false;
        $anchor = $isGoogle ? $renewal->copy() : $renewal->copy()->addDay();

        return $anchor->subMonthsNoOverflow($this->periodMonths($period));
    }

    protected function periodMonths(?string $period): int
    {
        return ['Monthly' => 1, 'Quarterly' => 3, 'Half Yearly' => 6, 'Yearly' => 12, '3 Yearly' => 36][$period ?: 'Yearly'] ?? 12;
    }

    protected function nextRenewal(Carbon $start, ?string $period, $providerId): Carbon
    {
        $renewal = $start->copy()->addMonthsNoOverflow($this->periodMonths($period));
        $isGoogle = stripos((string) optional(Provider::find($providerId))->name, 'google') !== false;

        return $isGoogle ? $renewal : $renewal->subDay();
    }

    protected function convertDealIfNeeded(Quotation $quotation, ?string $startDate = null, ?string $billingCycle = null): array
    {
        $this->ensureQuotationColumn('order_id', 'bigint NULL');
        $this->ensureQuotationColumn('crm_order_no', 'varchar(50) NULL');
        $this->ensureCrmOrdersTable();
        $this->ensureCrmOrderPoColumns();
        $quotation->refresh();

        if ((int) $quotation->order_id > 0) {
            $existing = DB::connection('pgsql_crm')->table('crm_orders')->where('id', (int) $quotation->order_id)->first();
            if ($existing) {
                $this->copyDealPoToOrder($quotation, (int) $existing->id);
                $this->activateCrmOrder((int) $existing->id, $quotation);

                return ['id' => (int) $existing->id, 'order_no' => (string) $existing->order_no];
            }
        }

        $byQuote = DB::connection('pgsql_crm')->table('crm_orders')->where('quotation_id', $quotation->id)->first();
        if ($byQuote) {
            $this->copyDealPoToOrder($quotation, (int) $byQuote->id);
            $this->activateCrmOrder((int) $byQuote->id, $quotation);
            $quotation->update([
                'order_id' => $byQuote->id,
                'crm_order_no' => $byQuote->order_no,
            ]);

            return ['id' => (int) $byQuote->id, 'order_no' => (string) $byQuote->order_no];
        }

        $order = $this->createCrmOrderFromDeal($quotation, Carbon::parse($startDate ?: now())->startOfDay(), $billingCycle);
        $this->copyDealPoToOrder($quotation, (int) $order['id']);
        $this->activateCrmOrder((int) $order['id'], $quotation);
        $quotation->update([
            'order_id' => $order['id'],
            'crm_order_no' => $order['order_no'],
        ]);

        return $order;
    }

    protected function renderDealPoPdf(Quotation $quotation, string $poNumber): ?string
    {
        $data = $this->invoiceViewData($quotation, true);
        $data['invoiceNo'] = $poNumber;
        $data['docTitle'] = 'Purchase Order';
        $html = view('superadmin.crm.quotations.invoice', $data)->render();

        return $this->htmlToPdf($html);
    }

    protected function storeGeneratedDealPoPdf(Quotation $quotation, string $poNumber): ?string
    {
        $binary = $this->renderDealPoPdf($quotation, $poNumber);
        if (!$binary) {
            return null;
        }
        $relativePath = 'crm_pos/q' . $quotation->id . '.pdf';
        Storage::disk('public')->put($relativePath, $binary);

        return $relativePath;
    }

    protected function resolveDealPo(Quotation $quotation, ?object $order = null): array
    {
        $fromOrder = [
            'po_mode' => $order->po_mode ?? null,
            'po_number' => $order->po_number ?? null,
            'po_date' => $order->po_date ?? null,
            'po_amount' => $order->po_amount ?? null,
            'po_document_url' => $order->po_document_url ?? null,
            'po_journey_status' => $order->po_journey_status ?? null,
        ];
        $fromQuote = [
            'po_mode' => $quotation->po_mode ?? null,
            'po_number' => $quotation->po_number ?? null,
            'po_date' => $quotation->po_date ?? null,
            'po_amount' => $quotation->po_amount ?? null,
            'po_document_url' => $quotation->po_document_url ?? null,
            'po_journey_status' => $quotation->po_journey_status ?? null,
        ];

        $hasOrderPo = !empty($fromOrder['po_mode']) || !empty($fromOrder['po_number']) || !empty($fromOrder['po_document_url']);

        return $hasOrderPo ? $fromOrder : $fromQuote;
    }

    protected function copyDealPoToOrder(Quotation $quotation, int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }
        $po = $this->resolveDealPo($quotation);
        if (empty($po['po_mode']) && empty($po['po_number']) && empty($po['po_document_url'])) {
            return;
        }
        $this->ensureCrmOrderPoColumns();
        DB::connection('pgsql_crm')->table('crm_orders')->where('id', $orderId)->update([
            'po_mode' => $po['po_mode'],
            'po_number' => $po['po_number'],
            'po_date' => $po['po_date'],
            'po_amount' => $po['po_amount'],
            'po_document_url' => $po['po_document_url'],
            'po_journey_status' => $po['po_journey_status'] ?: 'po_done',
            'updated_at' => now(),
        ]);
    }

    protected function ensureDealPoColumns(): void
    {
        $this->ensureQuotationColumn('po_mode', 'varchar(20) NULL');
        $this->ensureQuotationColumn('po_number', 'varchar(80) NULL');
        $this->ensureQuotationColumn('po_date', 'date NULL');
        $this->ensureQuotationColumn('po_amount', 'numeric(14,2) NULL');
        $this->ensureQuotationColumn('po_document_url', 'text NULL');
        $this->ensureQuotationColumn('po_journey_status', 'varchar(40) NULL');
        $this->ensureCrmOrderPoColumns();
    }

    protected function nextCrmOrderNo(): string
    {
        $next = ((int) DB::connection('pgsql_crm')->table('crm_orders')->count()) + 1;
        $orderNo = 'CRM' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        while (DB::connection('pgsql_crm')->table('crm_orders')->where('order_no', $orderNo)->exists()) {
            $next++;
            $orderNo = 'CRM' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        }

        return $orderNo;
    }

    protected function ensureCrmOrdersTable(): void
    {
        try {
            if (Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
                return;
            }
            Schema::connection('pgsql_crm')->create('crm_orders', function ($table) {
                $table->id();
                $table->unsignedBigInteger('quotation_id')->unique();
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->string('order_no')->unique();
                $table->string('company_name')->nullable();
                $table->string('customer_name')->nullable();
                $table->string('email')->nullable();
                $table->string('employee')->nullable();
                $table->string('domain_name')->nullable();
                $table->string('plan_name')->nullable();
                $table->unsignedInteger('quantity')->nullable();
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->string('period')->nullable();
                $table->string('status')->default('pending');
                $table->json('plans')->nullable();
                $table->string('po_mode')->nullable();
                $table->string('po_number')->nullable();
                $table->date('po_date')->nullable();
                $table->decimal('po_amount', 14, 2)->nullable();
                $table->text('po_document_url')->nullable();
                $table->string('po_journey_status')->nullable();
                $table->timestamps();
            });
        } catch (\Throwable $e) {
            // table may already exist
        }
    }

    protected function ensureCrmOrderPoColumns(): void
    {
        $this->ensureCrmOrdersTable();
        $this->ensureCrmOrderColumn('po_mode', 'varchar(20) NULL');
        $this->ensureCrmOrderColumn('po_number', 'varchar(80) NULL');
        $this->ensureCrmOrderColumn('po_date', 'date NULL');
        $this->ensureCrmOrderColumn('po_amount', 'numeric(14,2) NULL');
        $this->ensureCrmOrderColumn('po_document_url', 'text NULL');
        $this->ensureCrmOrderColumn('po_journey_status', 'varchar(40) NULL');
    }

    protected function ensureCrmOrderColumn(string $column, string $type): void
    {
        try {
            if (!Schema::connection('pgsql_crm')->hasColumn('crm_orders', $column)) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE crm_orders ADD COLUMN IF NOT EXISTS ' . $column . ' ' . $type
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function quotationFormState(Request $request): array
    {
        $leads = Lead::with(['contacts:id,lead_id,name,email,mobile'])
            ->orderBy('company_name')
            ->get([
            'id', 'company_name', 'name', 'salutation', 'email', 'gstin', 'designation', 'mobile', 'mobile_code',
            'domain', 'domain_type', 'domain_rate', 'sac', 'domain_start', 'domain_end',
        ]);

        $lead = null;
        $services = collect();

        if ($request->filled('lead_id') || $request->filled('email') || $request->filled('mobile')) {
            $lead = $this->resolveQuotationLead($request);
            $services = $lead
                ? $lead->services->reject(fn ($s) => $s->isCompetitorInfo())->values()
                : collect();
        }

        $providers = Provider::orderBy('name')->get(['id', 'name']);

        $plans = Plan::query()
            ->whereIn('provider_id', $providers->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'provider_id', 'name', 'title', 'slug', 'actual_price', 'price']);

        $providerPlans = $plans
            ->groupBy('provider_id')
            ->map(function ($group) {
                return $group->map(function ($plan) {
                    $rate = $plan->actual_price > 0 ? $plan->actual_price : ($plan->price > 0 ? $plan->price : 0);
                    return [
                        'id' => $plan->id,
                        'name' => $plan->name ?: $plan->title,
                        'sku' => $plan->slug,
                        'slug' => $plan->slug,
                        'actual_price' => (float) $plan->actual_price,
                        'rate' => (float) $rate,
                    ];
                })->values();
            })
            ->toArray();

        $quotation = null;
        $currentServices = $this->currentServicesFor($lead);
        $orderServices = $this->activeOrderServices($lead);
        $domainPlans = $this->domainPlanUsage($lead);
        $activeOrderDomains = $this->activeOrderDomains();

        return compact('leads', 'lead', 'services', 'providers', 'providerPlans', 'quotation', 'currentServices', 'orderServices', 'domainPlans', 'activeOrderDomains');
    }

    protected function currentServicesFor(?Lead $lead)
    {
        if (!$lead) {
            return collect();
        }

        return $lead->services()->with(['provider', 'plan'])->get()
            ->filter(fn ($s) => $s->plan_id)
            ->map(function ($s) {
                $provider = $s->getRelation('provider');
                $plan = $s->getRelation('plan');

                return [
                    'id' => $s->id,
                    'provider_id' => $s->provider_id,
                    'plan_id' => $s->plan_id,
                    'provider_name' => optional($provider)->name ?: ($s->getAttributes()['provider'] ?? ''),
                    'plan_name' => optional($plan)->name ?: (optional($plan)->title ?: ($s->getAttributes()['plan'] ?? '')),
                    'quantity' => (int) $s->quantity,
                    'quote_period' => $s->quote_period ?: 'Yearly',
                    'renewal_date' => optional($s->renewal_date)->toDateString(),
                ];
            })
            ->values();
    }

    protected function activeOrderPlans(?Lead $lead)
    {
        if (!$lead || !Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            return collect();
        }

        $cutoff = Carbon::today()->addDays(30)->toDateString();
        $orders = DB::connection('pgsql_crm')->table('crm_orders')
            ->where('lead_id', $lead->id)
            ->whereNotNull('renewal_date')
            ->whereDate('renewal_date', '>', $cutoff)
            ->whereRaw("lower(coalesce(status, '')) <> 'cancelled'")
            ->orderBy('id')
            ->get();

        $rows = collect();
        foreach ($orders as $order) {
            $plans = json_decode($order->plans ?? '[]', true);
            if (!is_array($plans) || $plans === []) {
                $plans = [[
                    'plan_id' => null,
                    'name' => $order->plan_name,
                    'provider_id' => null,
                    'quantity' => $order->quantity,
                    'quote_period' => $order->period,
                    'renewal_date' => $order->renewal_date,
                ]];
            }
            foreach (array_values($plans) as $i => $plan) {
                $planId = (int) ($plan['plan_id'] ?? 0);
                if (!$planId) {
                    continue;
                }
                $renewal = $plan['next_renewal'] ?? $plan['renewal_date'] ?? $order->renewal_date;
                $rows->push((object) [
                    'id' => 'o' . $order->id . '-' . $i,
                    'order_no' => $order->order_no,
                    'domain_name' => $this->plainDomain($order->domain_name ?: optional($lead)->domain),
                    'provider_id' => (int) ($plan['provider_id'] ?? 0),
                    'plan_id' => $planId,
                    'provider_name' => $plan['provider_name'] ?? '',
                    'plan_name' => $plan['name'] ?? ($plan['plan_name'] ?? ($order->plan_name ?: 'Plan')),
                    'quantity' => (int) ($plan['quantity'] ?? $order->quantity ?? 1),
                    'quote_period' => $plan['quote_period'] ?? ($order->period ?: 'Yearly'),
                    'renewal_date' => $renewal ? Carbon::parse($renewal) : null,
                ]);
            }
        }

        return $rows->values();
    }

    protected function activeOrderServices(?Lead $lead)
    {
        return $this->activeOrderPlans($lead)->map(function ($row) {
            return [
                'id' => $row->id,
                'order_no' => $row->order_no,
                'provider_id' => $row->provider_id,
                'plan_id' => $row->plan_id,
                'provider_name' => $row->provider_name,
                'plan_name' => $row->plan_name,
                'quantity' => $row->quantity,
                'quote_period' => $row->quote_period ?: 'Yearly',
                'renewal_date' => optional($row->renewal_date)->toDateString(),
                'domain_name' => $row->domain_name,
            ];
        })->values();
    }

    protected function plainDomain($domain): string
    {
        $domain = strtolower(trim((string) $domain));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = preg_replace('#^www\.#', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];
        $domain = explode(':', $domain)[0];

        return trim($domain, " \t\n\r\0\x0B.");
    }

    protected function activeOrderQuery()
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            return null;
        }
        if (!Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'renewal_date')) {
            return null;
        }

        $cutoff = Carbon::today()->addDays(30)->toDateString();

        return DB::connection('pgsql_crm')->table('crm_orders')
            ->whereNotNull('renewal_date')
            ->whereDate('renewal_date', '>', $cutoff)
            ->whereRaw("lower(coalesce(status, '')) not in ('cancelled', 'canceled')");
    }

    protected function plansFromOrder(object $order, ?string $fallbackDomain, array $planIdsByName): array
    {
        $plans = $order->plans ?? [];
        if (is_string($plans)) {
            $decoded = json_decode($plans, true);
            $plans = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($plans) || $plans === []) {
            $plans = [[
                'plan_id' => null,
                'name' => $order->plan_name,
            ]];
        }

        $domain = $this->plainDomain($order->domain_name ?: $fallbackDomain);
        $rows = [];
        foreach (array_values($plans) as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $name = trim((string) ($plan['name'] ?? ($plan['plan_name'] ?? ($order->plan_name ?? ''))));
            $planId = (int) ($plan['plan_id'] ?? 0);
            if (!$planId && $name !== '') {
                $planId = (int) ($planIdsByName[strtolower($name)] ?? 0);
            }
            if ($domain === '' || (!$planId && $name === '')) {
                continue;
            }
            $rows[] = [
                'domain' => $domain,
                'plan_id' => $planId,
                'plan_name' => $name !== '' ? $name : 'This plan',
            ];
        }

        return $rows;
    }

    protected function activeDomainPlans(): array
    {
        $query = $this->activeOrderQuery();
        if (!$query) {
            return [];
        }

        $orders = $query->get();
        $leadDomains = Lead::query()
            ->whereIn('id', $orders->pluck('lead_id')->filter()->unique()->values())
            ->pluck('domain', 'id');
        $planIdsByName = [];
        foreach (Plan::query()->get(['id', 'name', 'title']) as $plan) {
            foreach ([$plan->name, $plan->title] as $label) {
                $key = strtolower(trim((string) $label));
                if ($key !== '') {
                    $planIdsByName[$key] = (int) $plan->id;
                }
            }
        }

        $rows = [];
        foreach ($orders as $order) {
            $fallback = $leadDomains[$order->lead_id] ?? null;
            foreach ($this->plansFromOrder($order, $fallback, $planIdsByName) as $row) {
                $rows[$row['domain'] . ':' . $row['plan_id'] . ':' . strtolower($row['plan_name'])] = $row;
            }
        }

        return array_values($rows);
    }

    protected function domainPlanUsage(?Lead $lead): array
    {
        return $this->activeDomainPlans();
    }

    protected function isNewQuotationRequest(): bool
    {
        $type = request()->input('order_type') ?: (request()->input('deal_type') ?: 'new');

        return $type === 'new';
    }

    protected function activeOrderDomains(): array
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            return [];
        }

        $columns = ['lead_id'];
        $hasDomain = Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'domain_name');
        if ($hasDomain) {
            $columns[] = 'domain_name';
        }

        $query = DB::connection('pgsql_crm')->table('crm_orders')
            ->whereRaw("lower(coalesce(status, '')) not in ('cancelled', 'canceled')");

        if (Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'renewal_date')) {
            $today = Carbon::today()->toDateString();
            $query->where(function ($q) use ($today) {
                $q->whereNull('renewal_date')->orWhereDate('renewal_date', '>=', $today);
            });
        }

        $orders = $query->get($columns);
        $leadDomains = Lead::query()
            ->whereIn('id', $orders->pluck('lead_id')->filter()->unique()->values())
            ->pluck('domain', 'id');

        $domains = [];
        foreach ($orders as $order) {
            $orderDomain = $hasDomain ? ($order->domain_name ?? '') : '';
            $domain = $this->plainDomain($orderDomain ?: ($leadDomains[$order->lead_id] ?? ''));
            if ($domain !== '') {
                $domains[$domain] = $domain;
            }
        }

        return array_values($domains);
    }

    protected function rejectDomainForNewQuote(Request $request): void
    {
        if (!$this->isNewQuotationRequest()) {
            return;
        }

        $domain = $this->plainDomain($request->input('domain_name'));
        if ($domain === '' || !str_contains($domain, '.')) {
            throw ValidationException::withMessages([
                'domain_name' => 'Domain is required.',
            ]);
        }

        if (in_array($domain, $this->activeOrderDomains(), true)) {
            throw ValidationException::withMessages([
                'domain_name' => $domain . ' is already used by an active CRM order.',
            ]);
        }
    }

    protected function rejectSamePlanOnDomain(Request $request, ?Lead $lead): void
    {
        $dealType = $request->input('order_type') ?: ($request->input('deal_type') ?: 'new');
        if ($dealType !== 'new') {
            return;
        }

        $domain = $this->plainDomain($request->input('domain_name') ?: optional($lead)->domain);
        if ($domain === '') {
            return;
        }

        $taken = array_values(array_filter(
            $this->activeDomainPlans(),
            fn ($row) => $row['domain'] === $domain
        ));

        foreach (array_values($request->input('plans', [])) as $i => $plan) {
            $planId = (int) ($plan['plan_id'] ?? 0);
            $planModel = $planId ? Plan::find($planId) : null;
            $wantedName = strtolower(trim((string) (optional($planModel)->name ?: (optional($planModel)->title ?: ''))));
            foreach ($taken as $row) {
                $sameId = $planId && (int) $row['plan_id'] === $planId;
                $sameName = $wantedName !== '' && strtolower($row['plan_name']) === $wantedName && !(int) $row['plan_id'];
                if (!$sameId && !$sameName) {
                    continue;
                }
                $name = optional($planModel)->name ?: $row['plan_name'];
                throw ValidationException::withMessages([
                    "plans.$i.plan_id" => $name . ' is already active on ' . $domain . '.',
                ]);
            }
        }
    }

    protected function resolveQuotationLead(Request $request): ?Lead
    {
        $with = ['services.plan', 'contacts'];

        if ($request->filled('lead_id')) {
            return Lead::with($with)->find($request->lead_id);
        }

        $email = strtolower(trim((string) $request->input('email', '')));
        if ($email !== '') {
            $lead = Lead::with($with)->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($lead) {
                return $lead;
            }

            return Lead::with($with)
                ->whereHas('contacts', function ($q) use ($email) {
                    $q->whereRaw('LOWER(email) = ?', [$email]);
                })
                ->first();
        }

        $mobile = preg_replace('/\D+/', '', (string) $request->input('mobile', ''));
        if ($mobile !== '') {
            $lead = Lead::with($with)
                ->whereRaw("regexp_replace(COALESCE(mobile, ''), '[^0-9]', '', 'g') = ?", [$mobile])
                ->first();
            if ($lead) {
                return $lead;
            }

            return Lead::with($with)
                ->whereHas('contacts', function ($q) use ($mobile) {
                    $q->whereRaw("regexp_replace(COALESCE(mobile, ''), '[^0-9]', '', 'g') = ?", [$mobile]);
                })
                ->first();
        }

        return null;
    }

    protected function storeQuotation(Request $request): Quotation
    {
        $this->normalizeQuotationRequest($request);
        $request->validate($this->quotationRules(), [
            'domain_name.required' => 'Domain is required.',
            'domain_type.required' => 'Domain is required.',
            'gstin.regex' => 'Enter a valid GSTIN.',
            'gstin.size' => 'GSTIN must be 15 characters.',
        ]);

        $this->checkPlans($request->input('plans', []));
        $this->assertDiscountAllowed($request, null);

        $lead = $request->filled('lead_id') ? Lead::find($request->lead_id) : null;
        $this->rejectDomainForNewQuote($request);
        $this->rejectSamePlanOnDomain($request, $lead);
        $payload = $this->quotationPayload($request, $lead);
        $plans = $payload['plans'];

        $quotation = Quotation::create($payload + [
            'quotation_no' => 'TMP',
            'valid_date' => Carbon::now()->addDays(15)->toDateString(),
            'discount_status' => 'within_limit',
            'invoice_status' => 'pending',
        ]);

        $this->applyQuotationNumber($quotation, $plans);

        if ($lead) {
            $lead->update(['lead_status' => 'Quote Send']);
            $this->syncLeadPlansFromQuotation($lead, $plans, $payload['deal_type']);
        }

        return $quotation;
    }

    protected function normalizeQuotationRequest(Request $request): void
    {
        if ($request->exists('gstin')) {
            $request->merge([
                'gstin' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin'))),
            ]);
        }
    }

    protected function quotationRules(): array
    {
        return [
            'deal_type' => 'nullable|in:' . implode(',', array_keys(Quotation::DEAL_TYPES)),
            'order_type' => 'nullable|in:' . implode(',', array_keys(Quotation::DEAL_TYPES)),
            'company_name' => 'required|string|max:255',
            'gstin' => ['required', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/'],
            'name' => 'required|string|max:255',
            'salutation' => 'required|in:Mr,Mrs,Ms',
            'mobile' => 'nullable|regex:/^[0-9]{6,15}$/',
            'mobile_code' => 'nullable|string|max:8',
            'email' => 'required|email',
            'discount' => 'required|numeric|min:0|max:100',
            'domain_type' => [$this->isNewQuotationRequest() ? 'required' : 'nullable', 'in:existing,new'],
            'domain_name' => [$this->isNewQuotationRequest() ? 'required' : 'nullable', 'string', 'max:255'],
            'sac' => 'nullable|string|max:50',
            'domain_start' => 'nullable|date',
            'domain_end' => 'nullable|date',
            'domain_rate' => 'nullable|numeric|min:0',
            'plans' => 'required|array|min:1',
            'plans.*.provider_id' => 'required',
            'plans.*.plan_id' => 'required',
            'plans.*.quote_period' => 'required|string',
            'plans.*.sku' => 'required|string',
            'plans.*.quantity' => 'required|integer|min:1',
            'plans.*.rate' => 'required|numeric|min:0',
            'plans.*.from_service_id' => 'nullable|max:40',
            'plans.*.billing_start_date' => 'nullable|date',
            'plans.*.renewal_date' => 'nullable|date',
            'lead_id' => 'nullable|integer',
            
        ];
    }

    protected function quotationWasShared(Quotation $quotation): bool
    {
        $status = strtolower(trim((string) ($quotation->quotation_status ?? '')));
        if (in_array($status, ['not_shared', 'pending'], true)) {
            return false;
        }

        return $status === 'shared' || ($status === '' && $quotation->sent_at !== null);
    }

    protected function updateQuotation(Request $request, Quotation $quotation): array
    {
        $this->normalizeQuotationRequest($request);
        $request->validate($this->quotationRules(), [
            'domain_name.required' => 'Domain is required.',
            'domain_type.required' => 'Domain is required.',
            'gstin.regex' => 'Enter a valid GSTIN.',
            'gstin.size' => 'GSTIN must be 15 characters.',
        ]);

        $this->checkPlans($request->input('plans', []));

        $lead = $request->filled('lead_id') ? Lead::find($request->lead_id) : $quotation->lead;
        $this->rejectDomainForNewQuote($request);
        $this->rejectSamePlanOnDomain($request, $lead);
        $payload = $this->quotationPayload($request, $lead);
        $plans = $payload['plans'];

        if ($quotation->isLocked()) {
            return ['error' => 'This quotation cannot be edited because it is already approved.'];
        }

        if ($this->quotationWasShared($quotation)) {
            $this->assertDiscountAllowed($request, null);
            $this->ensureQuotationColumn('quotation_status', "varchar(20) NULL DEFAULT 'pending'");
            $sourceNo = $quotation->quotation_no;
            $payload['quotation_no'] = 'TMP-' . uniqid();
            $payload['valid_date'] = Carbon::now()->addDays(15)->toDateString();
            $payload['discount_status'] = 'within_limit';
            $payload['invoice_status'] = 'pending';
            $payload['quotation_status'] = 'not_shared';
            $payload['sent_at'] = null;
            $quotation = Quotation::create($payload);
            $this->applyQuotationNumber($quotation, $plans, $sourceNo);
            $this->syncLeadPlansFromQuotation($lead, $plans, $payload['deal_type']);

            return [
                'quotation' => $quotation,
                'message' => 'New quotation saved. Previous shared quotation is kept.',
            ];
        }

        $this->assertDiscountAllowed($request, $quotation);
        $payload['discount_status'] = $this->discountStatusForSave($request, $quotation);
        $quotation->update($payload);
        if (!preg_match('/^TCCPLQ\d+A/i', (string) $quotation->quotation_no)) {
            $this->applyQuotationNumber($quotation, $plans);
        }
        $this->syncLeadPlansFromQuotation($lead, $plans, $payload['deal_type']);

        return [
            'quotation' => $quotation,
            'message' => 'Quotation updated.',
        ];
    }

    protected function quotationDetail(Quotation $quotation): array
    {
        $this->ensureDomainColumns();
        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $domainType = optional($quotation->lead)->domain_type ?? '';
        $siblingQuotes = $quotation->siblingQuery()->orderBy('id')->get()->unique('id')->values();
        Quotation::attachVersions($siblingQuotes);
        $sentSiblings = $siblingQuotes->filter(fn ($row) => $row->sent_at)->unique('id')->values();
        $isLatest = (int) $siblingQuotes->max('id') === (int) $quotation->id;
        $isLocked = $quotation->isLocked();

        $approvedRows = $siblingQuotes
            ->filter(fn ($row) => $this->quotationIsApproved($row))
            ->unique('id')
            ->values();

        if ($approvedRows->isNotEmpty()) {
            $opened = $approvedRows->first(fn ($row) => (int) $row->id === (int) $quotation->id);
            $displayQuotes = collect([$opened ?: $approvedRows->sortByDesc('id')->first()]);
        } else {
            $displayQuotes = $sentSiblings->isNotEmpty()
                ? $sentSiblings->sortByDesc('id')->values()
                : collect([$quotation]);

            if (!$displayQuotes->contains(fn ($row) => (int) $row->id === (int) $quotation->id)) {
                $displayQuotes->push($quotation);
                $displayQuotes = $displayQuotes->sortByDesc('id')->unique('id')->values();
            }
        }

        $quotePages = $displayQuotes->map(function ($row) {
            $row->loadMissing('lead.services');
            return [
                'quotation' => $row,
                'sheets' => $this->buildSheets($row),
            ];
        })->values();

        return compact(
            'quotation',
            'sheets',
            'domainType',
            'isLatest',
            'isLocked',
            'siblingQuotes',
            'sentSiblings',
            'quotePages'
        );
    }

    protected function quotationActivityState(Quotation $quotation): array
    {
        $quotation->loadMissing('lead');
        $quoteEmails = collect($quotation->sent_emails ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();
        $quoteCc = collect($quotation->sent_cc_emails ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();
        $invoiceEmails = collect($quotation->invoice_sent_emails ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();
        $invoiceCc = collect($quotation->invoice_sent_cc_emails ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();

        [$quoteStatus, $invoiceStatus] = $this->normalizedQuoteStatuses($quotation);
        $events = $this->quotationTimelineEvents($quotation);

        return compact(
            'quotation',
            'quoteEmails',
            'quoteCc',
            'invoiceEmails',
            'invoiceCc',
            'quoteStatus',
            'invoiceStatus',
            'events'
        );
    }

    protected function mailAddressList($raw): \Illuminate\Support\Collection
    {
        if (is_string($raw)) {
            $text = trim($raw);
            if ($text !== '' && (str_starts_with($text, '[') || str_starts_with($text, '{'))) {
                $decoded = json_decode($text, true);
                $raw = is_array($decoded) ? $decoded : $text;
            }
        }

        $parts = is_array($raw)
            ? $raw
            : (preg_split('/[\s,;]+/', (string) $raw) ?: []);

        return collect($parts)
            ->flatten()
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();
    }

    protected function quotationTimelineEvents(Quotation $quotation): array
    {
        $quoteEmails = $this->mailAddressList($quotation->sent_emails);
        $quoteCc = $this->mailAddressList($quotation->sent_cc_emails);
        $invoiceEmails = $this->mailAddressList($quotation->invoice_sent_emails);
        $invoiceCc = $this->mailAddressList($quotation->invoice_sent_cc_emails);
        $rawQuote = strtolower(trim((string) ($quotation->quotation_status ?? '')));
        $rawInvoice = strtolower(trim((string) ($quotation->invoice_status ?? '')));

        $events = [];
        $events[] = [
            'type' => 'created',
            'tone' => 'blue',
            'title' => 'Quotation created',
            'when' => optional($quotation->created_at)->format('d M Y, h:i A'),
            'text' => 'Created for ' . ($quotation->email ?: '—'),
            'emails' => array_values(array_filter([$quotation->email])),
            'cc' => [],
        ];

        if ($quotation->sent_at || $quoteEmails->isNotEmpty() || $rawQuote === 'shared') {
            $list = $quoteEmails->isNotEmpty() ? $quoteEmails : collect([$quotation->email])->filter()->values();
            $text = 'Sent to ' . $list->count() . ' address' . ($list->count() === 1 ? '' : 'es') . ': ' . $list->implode(', ');
            if ($quoteCc->isNotEmpty()) {
                $text .= '. CC (' . $quoteCc->count() . '): ' . $quoteCc->implode(', ');
            }
            $events[] = [
                'type' => 'sent',
                'tone' => 'teal',
                'title' => 'Quotation sent',
                'when' => optional($quotation->sent_at)->format('d M Y, h:i A'),
                'text' => $text,
                'emails' => $list->all(),
                'cc' => $quoteCc->all(),
            ];
        }

        if (in_array($rawQuote, ['approved', 'rejected'], true) || $quotation->responded_at) {
            $status = in_array($rawQuote, ['approved', 'rejected'], true) ? $rawQuote : 'approved';
            $who = $quotation->responded_email ?: '—';
            $events[] = [
                'type' => $status,
                'tone' => $status === 'approved' ? 'green' : 'orange',
                'title' => 'Quotation ' . $status,
                'when' => optional($quotation->responded_at)->format('d M Y, h:i A'),
                'text' => ucfirst($status) . ' by ' . $who,
                'emails' => array_values(array_filter([$quotation->responded_email])),
                'cc' => [],
            ];
        }

        if ($quotation->invoice_sent_at || $invoiceEmails->isNotEmpty() || $rawInvoice === 'sent') {
            $list = $invoiceEmails->isNotEmpty()
                ? $invoiceEmails
                : collect([$quotation->responded_email ?: $quotation->email])->filter()->values();
            $text = 'Sent to ' . $list->count() . ' address' . ($list->count() === 1 ? '' : 'es') . ': ' . $list->implode(', ');
            if ($invoiceCc->isNotEmpty()) {
                $text .= '. CC (' . $invoiceCc->count() . '): ' . $invoiceCc->implode(', ');
            }
            $events[] = [
                'type' => 'invoice_sent',
                'tone' => 'purple',
                'title' => 'Invoice sent',
                'when' => optional($quotation->invoice_sent_at)->format('d M Y, h:i A'),
                'text' => $text,
                'emails' => $list->all(),
                'cc' => $invoiceCc->all(),
            ];
        }

        if (in_array($rawInvoice, ['approved', 'rejected'], true) || $quotation->invoice_responded_at) {
            $status = in_array($rawInvoice, ['approved', 'rejected'], true) ? $rawInvoice : 'approved';
            $who = $quotation->invoice_responded_email ?: ($quotation->responded_email ?: '—');
            $events[] = [
                'type' => 'invoice_' . $status,
                'tone' => $status === 'approved' ? 'green' : 'orange',
                'title' => 'Invoice ' . $status,
                'when' => optional($quotation->invoice_responded_at)->format('d M Y, h:i A'),
                'text' => ucfirst($status) . ' by ' . $who,
                'emails' => array_values(array_filter([$quotation->invoice_responded_email ?: $quotation->responded_email])),
                'cc' => [],
            ];
        }

        return $events;
    }

    protected function normalizedQuoteStatuses(Quotation $quotation): array
    {
        $quote = strtolower(trim((string) ($quotation->quotation_status ?? '')));
        $invoice = strtolower(trim((string) ($quotation->invoice_status ?? '')));
        $explicitlyNotShared = $quote === 'not_shared';
        $shared = $quote === 'shared'
            || (!$explicitlyNotShared && (bool) $quotation->sent_at);

        if (!in_array($quote, ['approved', 'rejected'], true)) {
            if (
                in_array($invoice, ['approved', 'rejected'], true)
                && !in_array($quote, ['shared', 'not_shared'], true)
            ) {
                $quote = $invoice;
                $invoice = 'not_sent';
            } elseif ($shared) {
                $quote = 'shared';
            } else {
                $quote = 'not_shared';
            }
        }

        if ($quote !== 'approved') {
            $invoice = 'not_sent';
        } elseif (!in_array($invoice, ['not_sent', 'sent', 'approved', 'rejected'], true)) {
            $invoice = 'not_sent';
        }

        return [$quote, $invoice];
    }

    protected function saveQuotationStatuses(Request $request, Quotation $quotation): Quotation
    {
        $data = $request->validate([
            'quotation_status' => 'required|in:not_shared,shared,approved,rejected',
            'invoice_status' => 'nullable|in:not_sent,sent,approved,rejected',
        ]);

        $this->ensureQuotationColumn('quotation_status', "varchar(20) NULL DEFAULT 'pending'");
        $this->ensureQuotationColumn('invoice_responded_email', 'varchar(255) NULL');

        $quoteNow = strtolower((string) ($quotation->quotation_status ?? ''));
        $invoiceNow = strtolower((string) ($quotation->invoice_status ?? ''));
        $alreadyApproved = $quoteNow === 'approved'
            || (!in_array($quoteNow, ['approved', 'rejected', 'shared'], true) && $invoiceNow === 'approved');

        $invoiceStatus = $data['invoice_status'] ?? 'not_sent';
        if ($data['quotation_status'] !== 'approved') {
            $invoiceStatus = 'not_sent';
        } elseif (!$alreadyApproved) {
            $invoiceStatus = 'not_sent';
        }

        $payload = [
            'quotation_status' => $data['quotation_status'],
            'invoice_status' => $invoiceStatus,
        ];

        $quoteDecided = in_array($data['quotation_status'], ['approved', 'rejected'], true)
            && !in_array($quoteNow, ['approved', 'rejected'], true);
        if ($quoteDecided && trim((string) $quotation->responded_email) === '') {
            $this->ensureQuotationColumn('responded_email', 'varchar(255) NULL');
            $this->ensureQuotationColumn('responded_at', 'timestamp NULL');
            $payload['responded_email'] = $quotation->email;
            $payload['responded_at'] = now();
        }

        $invoiceDecided = in_array($invoiceStatus, ['approved', 'rejected'], true)
            && !in_array($invoiceNow, ['approved', 'rejected'], true);
        if ($invoiceDecided && trim((string) ($quotation->invoice_responded_email ?? '')) === '') {
            $this->ensureQuotationColumn('invoice_responded_at', 'timestamp NULL');
            $payload['invoice_responded_email'] = $quotation->email;
            $payload['invoice_responded_at'] = now();
        }

        $quotation->update($payload);
        $quotation->refresh();

        if ($quotation->lead_id && in_array($data['quotation_status'], ['approved', 'rejected'], true)) {
            Lead::where('id', $quotation->lead_id)->update([
                'lead_status' => $data['quotation_status'] === 'approved' ? 'Quote Send' : 'Lost',
            ]);
        }

        if ($quoteDecided) {
            $this->notifySenderOfDecision($quotation, 'quotation', $data['quotation_status'], $quotation->email);
        }
        if ($invoiceDecided) {
            $this->notifySenderOfDecision($quotation, 'invoice', $invoiceStatus, $quotation->email);
        }

        return $quotation;
    }

    protected function quotationFile(Quotation $quotation)
    {
        $quotation->load('lead');
        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $html = $this->quotationPdfHtml($quotation, $sheets);
        $binary = $this->htmlToPdf($html);
        $name = preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: 'quotation-' . $quotation->id) . '.pdf';

        if ($binary) {
            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $name . '"',
            ]);
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . str_replace('.pdf', '.html', $name) . '"',
        ]);
    }

    protected function invoiceState(Quotation $quotation): array
    {
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }

        return $this->invoiceViewData($quotation);
    }

    protected function invoiceFile(Quotation $quotation)
    {
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }

        $data = $this->invoiceViewData($quotation, true);
        $html = view('superadmin.crm.quotations.invoice', $data)->render();
        $binary = $this->htmlToPdf($html);
        $name = 'invoice-' . preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: (string) $quotation->id) . '.pdf';

        if ($binary) {
            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $name . '"',
            ]);
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . str_replace('.pdf', '.html', $name) . '"',
        ]);
    }

    protected function sendInvoiceMail(Request $request)
    {
        $this->prepareMailAddressInput($request);
        $request->validate([
            'quotation_id' => 'required|integer',
            'emails' => 'required',
            'cc' => 'nullable',
        ]);

        $quotation = Quotation::find($request->quotation_id);
        if (!$quotation) {
            return ['error' => 'Quotation not found.'];
        }
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice can be sent after the quotation is approved.'];
        }

        $emails = $this->parseMailAddresses($request->emails);
        $ccEmails = $this->parseMailAddresses($request->cc)
            ->reject(fn ($email) => $emails->contains($email))
            ->values();
        if ($emails->isEmpty()) {
            return ['error' => 'Enter at least one valid email address.'];
        }

        try {
            $viewData = $this->invoiceViewData($quotation, true);
            $html = view('superadmin.crm.quotations.invoice', $viewData)->render();
            $pdfBinary = $this->htmlToPdf($html);
        } catch (\Throwable $e) {
            Log::error('Invoice email failed before send', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return ['error' => 'Could not send invoice email. ' . $e->getMessage()];
        }
        $pdfName = 'invoice-' . preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: (string) $quotation->id) . '.pdf';
        $invoiceNo = $viewData['invoiceNo'];
        $mailData = $viewData['data'];

        config([
            'mail.mailers.smtp.stream.ssl.verify_peer' => false,
            'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
        ]);

        $failed = [];
        $lastError = null;
        $sentOk = [];
        $ccAttached = false;
        foreach ($emails as $email) {
            try {
                $approveUrl = URL::signedRoute('crm.quotations.invoice.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'approve',
                    'email' => $email,
                ]);
                $rejectUrl = URL::signedRoute('crm.quotations.invoice.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'reject',
                    'email' => $email,
                ]);
                $attachCc = !$ccAttached && $ccEmails->isNotEmpty();
                Mail::send('superadmin.crm.quotations.invoice_mail', [
                    'quotation' => $quotation,
                    'invoiceNo' => $invoiceNo,
                    'data' => $mailData,
                    'approveUrl' => $approveUrl,
                    'rejectUrl' => $rejectUrl,
                    'brochureUrl' => $this->brochurePublicUrl(),
                ], function ($message) use ($email, $invoiceNo, $pdfBinary, $pdfName, $attachCc, $ccEmails) {
                    $message->to($email)->subject('Tax Invoice ' . $invoiceNo);
                    if ($attachCc) {
                        $message->cc($ccEmails->all());
                    }
                    if ($pdfBinary) {
                        $message->attachData($pdfBinary, $pdfName, ['mime' => 'application/pdf']);
                    }
                });
                $sentOk[] = $email;
                if ($attachCc) {
                    $ccAttached = true;
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                $failed[] = $email;
                Log::error('Invoice email failed', [
                    'quotation_id' => $quotation->id,
                    'email' => $email,
                    'error' => $lastError,
                ]);
            }
        }

        if ($sentOk !== []) {
            $this->ensureQuotationColumn('invoice_sent_at', 'timestamp NULL');
            $this->ensureQuotationColumn('invoice_sent_emails', 'jsonb NULL');
            $this->ensureQuotationColumn('invoice_sent_cc_emails', 'jsonb NULL');
            $this->ensureQuotationColumn('sent_by_email', 'varchar(255) NULL');
            $payload = [
                'invoice_status' => 'sent',
                'invoice_sent_at' => now(),
                'invoice_sent_emails' => $this->mergeAddressList($quotation->invoice_sent_emails, $sentOk),
            ];
            $sender = $this->currentSenderEmail($quotation);
            if ($sender) {
                $payload['sent_by_email'] = $sender;
            }
            if ($ccAttached) {
                $payload['invoice_sent_cc_emails'] = $this->mergeAddressList($quotation->invoice_sent_cc_emails, $ccEmails->all());
            }
            try {
                $quotation->update($payload);
            } catch (\Throwable $e) {
                Log::error('Invoice sent but status was not saved', [
                    'quotation_id' => $quotation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (count($failed) === $emails->count()) {
            return ['error' => 'Could not send invoice email. ' . ($lastError ?: 'Check mail settings.')];
        }

        $sent = count($sentOk);

        $msg = 'Invoice emailed to ' . $sent . ' address' . ($sent === 1 ? '' : 'es');
        if ($ccAttached) {
            $msg .= ', CC ' . $ccEmails->count();
        }

        return ['message' => $msg . '.'];
    }

    protected function quotationIsApproved(Quotation $quotation): bool
    {
        $quote = strtolower((string) ($quotation->quotation_status ?? ''));
        $invoice = strtolower((string) ($quotation->invoice_status ?? ''));

        return $quote === 'approved'
            || (!in_array($quote, ['rejected', 'shared'], true) && $invoice === 'approved');
    }

    protected function invoiceViewData(Quotation $quotation, bool $forPdf = false): array
    {
        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $discountAmount = round((float) collect($sheets)->sum('discountAmt'), 2);
        $gstTotal = round((float) collect($sheets)->sum('gstAmt'), 2);
        $grandTotal = round((float) collect($sheets)->sum('grand'), 2);
        $state = strtolower(trim((string) $quotation->state));
        $taxType = ($state === '' || str_contains($state, 'maharashtra') || $state === 'mh') ? 'cgst' : 'igst';
        $logoPath = public_path('superadmin/crm/images/logo.png');
        $logoSrc = is_file($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : '';
        $words = trim((string) numberTowords($grandTotal));
        $amtWords = 'INR ' . ucwords($words !== '' ? $words : 'Zero') . ' Only';

        return [
            'quotation' => $quotation,
            'sheets' => $sheets,
            'invoiceNo' => 'INV-' . ($quotation->quotation_no ?: $quotation->id),
            'invoiceDate' => now()->format('d-m-Y'),
            'forPdf' => $forPdf,
            'logoSrc' => $logoSrc,
            'discountAmount' => $discountAmount,
            'taxType' => $taxType,
            'igstTotal' => $taxType === 'igst' ? $gstTotal : 0,
            'cgstTotal' => $taxType === 'igst' ? 0 : round($gstTotal / 2, 2),
            'sgstTotal' => $taxType === 'igst' ? 0 : round($gstTotal / 2, 2),
            'grandTotal' => $grandTotal,
            'amtWords' => $amtWords,
            'data' => [
                'invoiceDate' => now()->format('d-m-Y'),
                'grandTotal' => $grandTotal,
            ],
        ];
    }

    protected function sendQuotationMail(Request $request)
    {
        Log::info('Quotation mail requested', [
            'quotation_id' => $request->quotation_id,
            'emails_raw' => $request->emails,
        ]);

        $this->prepareMailAddressInput($request);
        $request->validate([
            'quotation_id' => 'required|integer',
            'emails' => 'required',
            'cc' => 'nullable',
        ]);

        $quotation = Quotation::find($request->quotation_id);
        if (!$quotation) {
            Log::error('Quotation mail aborted: quotation not found', ['quotation_id' => $request->quotation_id]);
            return ['error' => 'Quotation not found.'];
        }

        if ($quotation->isLocked()) {
            return ['error' => 'This quotation cannot be sent because a version is already approved.'];
        }

        if (strtolower((string) $quotation->discount_status) === 'pending') {
            return ['error' => 'This quotation has a discount waiting for approval.'];
        }

        $latest = $quotation->siblingQuery()->orderByDesc('id')->first();
        if ($latest && (int) $latest->id !== (int) $quotation->id) {
            $quotation = $latest;
        }

        if ($quotation->isLocked()) {
            return ['error' => 'This quotation cannot be sent because a version is already approved.'];
        }

        $quotation->refresh();
        if (strtolower((string) $quotation->discount_status) === 'pending') {
            return ['error' => 'This quotation has a discount waiting for approval.'];
        }
        $quotation->load('lead');
        $sheets = $this->buildSheets($quotation);
        $pdfHtml = $this->quotationPdfHtml($quotation, $sheets);
        $pdfBinary = $this->htmlToPdf($pdfHtml);
        $pdfName = preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: 'quotation-' . $quotation->id) . '.pdf';

        $emails = $this->parseMailAddresses($request->emails);
        $ccEmails = $this->parseMailAddresses($request->cc)
            ->reject(fn ($email) => $emails->contains($email))
            ->values();

        if ($emails->isEmpty()) {
            Log::warning('Quotation mail aborted: no valid emails', [
                'quotation_id' => $quotation->id,
                'emails_raw' => $request->emails,
            ]);
            return ['error' => 'Enter at least one valid email address, one per line.'];
        }

        config([
            'mail.mailers.smtp.stream.ssl.verify_peer' => false,
            'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
        ]);

        $failed = [];
        $lastError = null;
        $sentOk = [];
        $ccAttached = false;
        foreach ($emails as $email) {
            try {
                $approveUrl = URL::signedRoute('crm.quotations.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'approve',
                    'email' => $email,
                ]);
                $rejectUrl = URL::signedRoute('crm.quotations.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'reject',
                    'email' => $email,
                ]);
                $attachCc = !$ccAttached && $ccEmails->isNotEmpty();
                Mail::send('superadmin.crm.quotations.mail', [
                    'quotation' => $quotation,
                    'sheets' => $sheets,
                    'approveUrl' => $approveUrl,
                    'rejectUrl' => $rejectUrl,
                    'brochureUrl' => $this->brochurePublicUrl(),
                ], function ($message) use ($email, $quotation, $pdfBinary, $pdfName, $attachCc, $ccEmails) {
                    $message->to($email)->subject('Quotation ' . ($quotation->quotation_no ?: '#' . $quotation->id));
                    if ($attachCc) {
                        $message->cc($ccEmails->all());
                    }
                    if ($pdfBinary) {
                        $message->attachData($pdfBinary, $pdfName, ['mime' => 'application/pdf']);
                    }
                });
                $sentOk[] = $email;
                if ($attachCc) {
                    $ccAttached = true;
                }
                Log::info('Quotation mail sent', [
                    'quotation_id' => $quotation->id,
                    'email' => $email,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::error('Quotation email failed', [
                    'quotation_id' => $quotation->id,
                    'email' => $email,
                    'error' => $lastError,
                ]);
                $failed[] = $email;
            }
        }

        $this->ensureQuotationColumn('quotation_status', "varchar(20) NULL DEFAULT 'pending'");
        $quotation->update(['quotation_status' => 'shared']);

        try {
            $this->ensureQuotationColumn('sent_at', 'timestamp NULL');
            $this->ensureQuotationColumn('sent_emails', 'jsonb NULL');
            $this->ensureQuotationColumn('sent_cc_emails', 'jsonb NULL');
            $this->ensureQuotationColumn('responded_email', 'varchar(255) NULL');
            $this->ensureQuotationColumn('responded_at', 'timestamp NULL');
            $this->ensureQuotationColumn('sent_by_email', 'varchar(255) NULL');
            $payload = [
                'sent_at' => now(),
                'sent_emails' => $this->mergeAddressList($quotation->sent_emails, $sentOk),
            ];
            $sender = $this->currentSenderEmail($quotation);
            if ($sender) {
                $payload['sent_by_email'] = $sender;
            }
            if ($ccAttached) {
                $payload['sent_cc_emails'] = $this->mergeAddressList($quotation->sent_cc_emails, $ccEmails->all());
            }
            $quotation->update($payload);
        } catch (\Throwable $e) {
            Log::warning('Could not save quotation sent_at', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);
        }

        if (count($failed) === $emails->count()) {
            return ['error' => 'Could not send quotation email. ' . ($lastError ?: 'Check mail settings and laravel.log.')];
        }

        $sent = $emails->count() - count($failed);
        $msg = 'Quotation emailed to ' . $sent . ' address' . ($sent === 1 ? '' : 'es');
        if ($ccAttached) {
            $msg .= ', CC ' . $ccEmails->count();
        }

        return ['message' => $msg . '.'];
    }

    protected function showEmailResponsePage(
        Request $request,
        Quotation $quotation,
        string $action,
        string $kind,
        bool $apply
    ) {
        $email = strtolower(trim((string) $request->query('email', '')));
        $current = $this->currentEmailDecision($quotation, $kind);
        $alreadyProcessed = in_array($current, ['approved', 'rejected'], true);
        $status = $action === 'approve' ? 'approved' : 'rejected';
        $needsConfirm = false;
        $applyUrl = null;

        if ($alreadyProcessed) {
            $status = $current;
            $action = $current === 'approved' ? 'approve' : 'reject';
        } elseif ($apply) {
            $this->applyEmailDecision($quotation, $kind, $status, $action, $email);
            $quotation->refresh();
        } else {
            $needsConfirm = true;
            $route = $kind === 'invoice'
                ? 'crm.quotations.invoice.respond.apply'
                : 'crm.quotations.respond.apply';
            $applyUrl = URL::signedRoute($route, [
                'quotation' => $quotation->id,
                'action' => $action,
                'email' => $email,
            ]);
        }

        $view = $kind === 'invoice'
            ? 'superadmin.crm.quotations.respond_invoice'
            : 'superadmin.crm.quotations.respond';

        return view($view, compact(
            'quotation',
            'action',
            'status',
            'alreadyProcessed',
            'needsConfirm',
            'applyUrl',
            'kind'
        ));
    }

    protected function currentEmailDecision(Quotation $quotation, string $kind): string
    {
        if ($kind === 'invoice') {
            return strtolower((string) ($quotation->invoice_status ?? ''));
        }

        $current = strtolower((string) ($quotation->quotation_status ?? ''));
        if (!in_array($current, ['approved', 'rejected'], true)) {
            $legacy = strtolower((string) ($quotation->invoice_status ?? ''));
            if (in_array($legacy, ['approved', 'rejected'], true) && !in_array($current, ['shared'], true)) {
                return $legacy;
            }
        }

        return $current;
    }

    protected function applyEmailDecision(
        Quotation $quotation,
        string $kind,
        string $status,
        string $action,
        string $email
    ): void {
        if ($kind === 'invoice') {
            $this->ensureQuotationColumn('invoice_responded_email', 'varchar(255) NULL');
            $this->ensureQuotationColumn('invoice_responded_at', 'timestamp NULL');
            $quotation->update([
                'invoice_status' => $status,
                'invoice_responded_email' => $email !== '' ? $email : null,
                'invoice_responded_at' => now(),
            ]);
            $this->notifySenderOfDecision($quotation->refresh(), 'invoice', $status, $email);

            return;
        }

        $this->ensureQuotationColumn('responded_email', 'varchar(255) NULL');
        $this->ensureQuotationColumn('responded_at', 'timestamp NULL');
        $this->ensureQuotationColumn('quotation_status', "varchar(20) NULL DEFAULT 'pending'");
        $payload = [
            'quotation_status' => $status,
        ];
        if ($status === 'approved') {
            $payload['invoice_status'] = 'not_sent';
        }
        if (Schema::connection('pgsql_crm')->hasColumn('quotations', 'responded_email')) {
            $payload['responded_email'] = $email !== '' ? $email : null;
        }
        if (Schema::connection('pgsql_crm')->hasColumn('quotations', 'responded_at')) {
            $payload['responded_at'] = now();
        }
        $quotation->update($payload);

        if ($quotation->lead_id) {
            Lead::where('id', $quotation->lead_id)->update([
                'lead_status' => $action === 'approve' ? 'Quote Send' : 'Lost',
            ]);
        }

        $this->notifySenderOfDecision($quotation->refresh(), 'quotation', $status, $email);
    }

    protected function currentSenderEmail(?Quotation $quotation = null): ?string
    {
        $crm = auth('crm')->user();
        if ($crm && filter_var($crm->email, FILTER_VALIDATE_EMAIL)) {
            return strtolower(trim((string) $crm->email));
        }

        $sessionName = trim((string) session('userName', ''));
        if ($sessionName !== '') {
            $email = CrmUser::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($sessionName)])
                ->value('email');
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return strtolower(trim((string) $email));
            }
        }

        return $this->assignedSenderEmail($quotation);
    }

    protected function assignedSenderEmail(?Quotation $quotation): ?string
    {
        if (!$quotation) {
            return null;
        }

        $assigned = trim((string) ($quotation->assigned_to ?: optional($quotation->lead)->assigned_to));
        if ($assigned === '') {
            return null;
        }

        $query = CrmUser::query();
        $email = ctype_digit($assigned)
            ? $query->where('id', (int) $assigned)->value('email')
            : $query->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)])->value('email');

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower(trim((string) $email)) : null;
    }

    protected function notifySenderOfDecision(Quotation $quotation, string $kind, string $status, string $byEmail): void
    {
        $to = trim((string) ($quotation->sent_by_email ?: $this->assignedSenderEmail($quotation) ?: $this->currentSenderEmail($quotation)));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $label = $kind === 'invoice' ? 'Invoice' : 'Quotation';
        $decision = $status === 'approved' ? 'approved' : 'rejected';
        $ref = $kind === 'invoice'
            ? ($quotation->quotation_no ?: ('#' . $quotation->id))
            : ($quotation->quotation_no ?: ('#' . $quotation->id));

        try {
            config([
                'mail.mailers.smtp.stream.ssl.verify_peer' => false,
                'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
            ]);
            Mail::send('superadmin.crm.quotations.decision_mail', [
                'quotation' => $quotation,
                'kind' => $kind,
                'status' => $decision,
                'byEmail' => $byEmail,
                'label' => $label,
            ], function ($message) use ($to, $label, $decision, $ref) {
                $message->to($to)->subject($label . ' ' . $ref . ' was ' . $decision);
            });
        } catch (\Throwable $e) {
            Log::warning('Could not mail sender about ' . $kind . ' decision', [
                'quotation_id' => $quotation->id,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function syncLeadPlansFromQuotation(?Lead $lead, array $plans, string $dealType = 'new'): void
    {
        if (!$lead || $dealType !== 'new') {
            return;
        }

        $quoteServices = LeadService::query()
            ->where('lead_id', $lead->id)
            ->get()
            ->reject(fn ($row) => $row->isCompetitorInfo())
            ->values();

        $keepIds = [];
        foreach (array_values($plans) as $plan) {
            $planId = (int) ($plan['plan_id'] ?? 0);
            $providerId = (int) ($plan['provider_id'] ?? 0);
            if (!$planId || !$providerId) {
                continue;
            }

            $existing = $quoteServices->first(function ($row) use ($planId, $keepIds) {
                return (int) $row->plan_id === $planId && !in_array((int) $row->id, $keepIds, true);
            });

            $payload = [
                'provider_id' => $providerId,
                'plan_id' => $planId,
                'quote_period' => $plan['quote_period'] ?? null,
                'sku' => $plan['sku'] ?? null,
                'quantity' => $plan['quantity'] ?? 1,
                'rate' => $plan['rate'] ?? 0,
                'is_info' => false,
            ];

            if ($existing) {
                $existing->update($payload);
                $keepIds[] = (int) $existing->id;
                continue;
            }

            $created = LeadService::create(array_merge($payload, [
                'lead_id' => $lead->id,
            ]));
            $keepIds[] = (int) $created->id;
        }

        foreach ($quoteServices as $row) {
            if (!in_array((int) $row->id, $keepIds, true)) {
                $row->delete();
            }
        }
    }

    protected function applyQuotationNumber(Quotation $quotation, array $plans, ?string $sourceNo = null): void
    {
        if ($sourceNo === null) {
            $number = 'TCCPLQ' . str_pad((string) $quotation->id, 5, '0', STR_PAD_LEFT) . 'A';
            $quotation->update(['quotation_no' => $number]);
            $quotation->quotation_no = $number;

            return;
        }

        $name = $this->baseQuotationName($sourceNo, $quotation);
        $revisions = $quotation->siblingQuery()
            ->where('id', '!=', $quotation->id)
            ->pluck('quotation_no')
            ->filter(function ($no) use ($name) {
                $no = strtoupper((string) $no);

                return $no === $name || str_starts_with($no, $name . '-');
            })
            ->count();
        $versionLetters = range('A', 'Z');
        $letter = $versionLetters[max($revisions - 1, 0)] ?? 'Z';
        $number = $name . '-' . $letter;

        $quotation->update(['quotation_no' => $number]);
        $quotation->quotation_no = $number;
    }

    protected function baseQuotationName(?string $quotationNo, Quotation $fallback): string
    {
        $no = strtoupper((string) $quotationNo);
        if (preg_match('/^(TCCPLQ\d+A)/', $no, $match)) {
            return $match[1];
        }

        return 'TCCPLQ' . str_pad((string) $fallback->id, 5, '0', STR_PAD_LEFT) . 'A';
    }

    protected function quotationPayload(Request $request, ?Lead $lead): array
    {
        $dealType = $request->input('order_type') ?: ($request->input('deal_type') ?: 'new');
        $isChange = $dealType !== 'new';
        $plans = array_values($request->plans);
        if ($isChange) {
            $plans = $this->changePlans($plans, $lead, $dealType);
        }

        $planTotal = 0;
        foreach ($plans as $i => $plan) {
            $planModel = Plan::find($plan['plan_id']);
            $provider = Provider::find($plan['provider_id']);
            $plans[$i]['name'] = optional($planModel)->name ?: (optional($planModel)->title ?? '');
            $plans[$i]['provider_name'] = optional($provider)->name ?? '';
            $plans[$i]['billing_end_date'] = in_array($dealType, ['license_addon', 'upgrade', 'partial_upgrade'], true) && !empty($plans[$i]['renewal_date'])
                ? $plans[$i]['renewal_date']
                : (!empty($plan['billing_start_date']) ? $this->nextRenewal(Carbon::parse($plan['billing_start_date']), $plan['quote_period'] ?? null, $plan['provider_id'] ?? null)->toDateString() : null);
            $planTotal += ((float) $plan['quantity']) * ((float) $plans[$i]['rate']);
        }

        $domainRate = !$isChange && $request->input('domain_type') === 'new' ? (float) $request->domain_rate : 0;
        $subTotal = $planTotal + $domainRate;
        $discount = (float) $request->discount;
        $total = $subTotal * (1 - ($discount / 100));
        $first = $plans[0];
        $firstProvider = Provider::find($first['provider_id']);

        $this->ensureDomainColumns();
        $this->ensureQuotationColumn('salutation', 'varchar(10) NULL');
        $this->ensureQuotationColumn('mobile_code', 'varchar(8) NULL');
        $this->ensureQuotationColumn('deal_type', "varchar(30) NULL DEFAULT 'new'");

        return [
            'deal_type' => $dealType,
            'lead_id' => $lead?->id,
            'company_name' => $request->company_name,
            'gstin' => $request->gstin,
            'name' => $request->name,
            'salutation' => $request->salutation,
            'email' => $request->email,
            'mobile_code' => $request->mobile_code ?: ($lead?->mobile_code),
            'designation' => $lead?->designation,
            'mailing_address' => $request->filled('mailing_address') ? $request->mailing_address : $lead?->mailing_address,
            'city' => $request->filled('city') ? $request->city : $lead?->city,
            'state' => $request->filled('state') ? $request->state : $lead?->state,
            'pincode' => $request->filled('pincode') ? $request->pincode : $lead?->pincode,
            'country' => $request->filled('country') ? $request->country : $lead?->country,
            'provider_id' => $firstProvider?->id,
            'service_name' => $firstProvider?->name,
            'discount' => $discount,
            'quotation_period' => $first['quote_period'] ?? 'Yearly',
            'domain_name' => $this->quotationDomain($request, $lead, $plans, $isChange),
            'sac' => $isChange ? null : $request->sac,
            'domain_start' => $isChange ? null : $request->domain_start,
            'domain_end' => $isChange ? null : $request->domain_end,
            'domain_rate' => $domainRate ?: null,
            'plans' => $plans,
            'plan_name' => $first['name'],
            'quantity' => $first['quantity'],
            'total_amount' => round($total, 2),
            'assigned_to' => $lead?->assigned_to,
            'follow_up_date' => $lead?->follow_up_date,
            'mobile' => $request->mobile ?: ($lead?->mobile),
'mobile_code' => $request->mobile_code ?: ($lead?->mobile_code),
'quotation_date' => $request->quotation_date ?: now()->toDateString(),
        ];
    }

    protected function changePlans(array $plans, ?Lead $lead, string $dealType): array
    {
        if (!$lead) {
            throw ValidationException::withMessages(['lead_id' => 'Select a lead to create a ' . Quotation::DEAL_TYPES[$dealType] . ' quotation.']);
        }

        $current = $this->activeOrderPlans($lead)->keyBy('id')
            ->union($lead->services()->get()->keyBy(fn ($row) => (string) $row->id));

        foreach ($plans as $i => $plan) {
            $fail = fn (string $field, string $message) => throw ValidationException::withMessages(["plans.$i.$field" => $message]);

            $service = $current->get((string) ($plan['from_service_id'] ?? ''));
            if (!$service) {
                $fail('from_service_id', 'Select the current plan.');
            }

            $fromPlan = Plan::find($service->plan_id);
            $fromName = optional($fromPlan)->name ?: (optional($fromPlan)->title ?: 'current plan');
            $fromRate = $this->planYearlyRate($fromPlan);
            $toRate = $this->planYearlyRate(Plan::find($plan['plan_id']));
            $fromQty = (int) $service->quantity;
            $qty = (int) $plan['quantity'];
            $samePlan = (int) $service->plan_id === (int) $plan['plan_id'];
            $sameProvider = (int) $service->provider_id === (int) $plan['provider_id'];

            if (in_array($dealType, ['license_addon', 'renewal'], true) && !$samePlan) {
                $fail('plan_id', 'Plan must be the same as the current plan.');
            }
            if (in_array($dealType, ['upgrade', 'partial_upgrade'], true) && !($sameProvider && $toRate > $fromRate)) {
                $fail('plan_id', 'Select a higher plan than ' . $fromName . '.');
            }
            if ($dealType === 'downgrade' && !($sameProvider && $toRate < $fromRate)) {
                $fail('plan_id', 'Select a lower plan than ' . $fromName . '.');
            }
            if (in_array($dealType, ['upgrade', 'downgrade'], true) && $qty !== $fromQty) {
                $fail('quantity', 'Licences must be the same as current (' . $fromQty . ').');
            }
            if ($dealType === 'partial_upgrade' && $qty >= $fromQty) {
                $fail('quantity', 'Partial upgrade must move fewer than the current ' . $fromQty . ' licences.');
            }

            $renewal = !empty($plan['renewal_date']) ? Carbon::parse($plan['renewal_date']) : $service->renewal_date;
            $from = !empty($plan['billing_start_date']) ? Carbon::parse($plan['billing_start_date'])->startOfDay() : Carbon::today();
            $days = $renewal && $renewal->copy()->startOfDay()->gt($from)
                ? (int) $from->diffInDays($renewal->copy()->startOfDay())
                : 0;
            $till = $renewal ? $renewal->format('d-m-Y') : null;
            $proratedFor = $days > 0 ? ', prorated ' . $days . ' days till ' . $till : '';
            $enteredRate = round((float) $plan['rate'], 2);

            $row = [
                'from_plan_id' => $service->plan_id,
                'from_plan_name' => $fromName,
                'from_quantity' => $fromQty,
                'renewal_date' => optional($renewal)->toDateString(),
                'remaining_days' => $days,
            ];

            if ($dealType === 'license_addon') {
                $row += [
                    'quote_period' => $service->quote_period ?: ($plan['quote_period'] ?? 'Yearly'),
                    'annual_rate' => $enteredRate,
                    'rate' => $this->prorate($enteredRate, $days),
                    'note' => 'Add-on ' . $qty . ' licences (current ' . $fromQty . ' → total ' . ($fromQty + $qty) . ')' . $proratedFor,
                ];
            } elseif (in_array($dealType, ['upgrade', 'partial_upgrade'], true)) {
                $row += [
                    'quote_period' => $service->quote_period ?: ($plan['quote_period'] ?? 'Yearly'),
                    'annual_rate' => $enteredRate,
                    'current_rate' => $fromRate,
                    'rate' => $this->prorate(max(0, $enteredRate - $fromRate), $days),
                    'note' => $dealType === 'upgrade'
                        ? 'Upgrade from ' . $fromName . ' (' . $qty . ' licences), price difference' . $proratedFor
                        : 'Partial upgrade of ' . $qty . ' of ' . $fromQty . ' licences from ' . $fromName . ' (' . ($fromQty - $qty) . ' stay), price difference' . $proratedFor,
                ];
            } elseif ($dealType === 'renewal') {
                $row['note'] = 'Renewal of ' . $qty . ' licences' . ($till ? ' from ' . $till : '');
            } else {
                $row['note'] = 'Downgrade from ' . $fromName . ' (' . $fromQty . ' licences)' . ($till ? ', effective from renewal ' . $till : '');
            }

            $plans[$i] = array_merge($plan, $row);
        }

        return $plans;
    }

    protected function quotationDomain(Request $request, ?Lead $lead, array $plans, bool $isChange): ?string
    {
        $domain = trim((string) $request->input('domain_name'));
        if ($domain === '' && $isChange && $lead) {
            $picked = (string) ($plans[0]['from_service_id'] ?? '');
            $service = $this->activeOrderPlans($lead)->first(fn ($row) => (string) $row->id === $picked);
            if (!$service && ctype_digit($picked)) {
                $service = $lead->services()->find((int) $picked);
            }
            $domain = trim((string) (optional($service)->domain_name ?: optional($service)->domain));
        }
        if ($domain === '') {
            $domain = trim((string) optional($lead)->domain);
        }

        return $domain !== '' ? $domain : null;
    }

    protected function planYearlyRate(?Plan $plan): float
    {
        if (!$plan) {
            return 0.0;
        }

        return (float) ($plan->actual_price > 0 ? $plan->actual_price : ($plan->price > 0 ? $plan->price : 0));
    }

    protected function prorate(float $yearlyRate, int $days): float
    {
        return $days > 0 ? round($yearlyRate / 365 * $days, 2) : round($yearlyRate, 2);
    }

    protected function quotationPlans(Quotation $quotation): array
    {
        $plans = $quotation->plans ?? [];
        if (is_string($plans)) {
            $decoded = json_decode($plans, true);
            $plans = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($plans)) {
            $plans = [];
        }
        $plans = array_values($plans);

        if (!empty($plans)) {
            return $plans;
        }

        $lead = $quotation->lead;
        if ($lead) {
            $lead->loadMissing('services.plan', 'services.provider');
            $fromLead = $lead->services
                ->reject(fn ($s) => method_exists($s, 'isCompetitorInfo') && $s->isCompetitorInfo())
                ->values()
                ->map(function ($s) {
                    $planRel = $s->relationLoaded('plan') ? $s->getRelation('plan') : $s->plan()->first();
                    $providerRel = $s->relationLoaded('provider') ? $s->getRelation('provider') : $s->provider()->first();
                    return [
                        'provider_id' => $s->provider_id,
                        'plan_id' => $s->plan_id,
                        'name' => optional($planRel)->name ?: (optional($planRel)->title ?: (string) ($s->getAttributes()['plan'] ?? '')),
                        'provider_name' => optional($providerRel)->name ?: (string) ($s->getAttributes()['provider'] ?? ''),
                        'sku' => $s->sku,
                        'quantity' => $s->quantity ?: 1,
                        'rate' => $s->rate,
                        'quote_period' => $s->quote_period ?: 'Yearly',
                    ];
                })
                ->all();
            if (!empty($fromLead)) {
                return $fromLead;
            }
        }

        if ($quotation->plan_name) {
            return [[
                'name' => $quotation->plan_name,
                'sku' => '',
                'quantity' => $quotation->quantity,
                'rate' => 0,
                'quote_period' => $quotation->quotation_period ?: 'Yearly',
            ]];
        }

        return [];
    }

    protected function buildSheets(Quotation $quotation): array
    {
        $plans = $this->quotationPlans($quotation);

        $domainType = optional($quotation->lead)->domain_type ?? '';
        $chargeDomain = $quotation->domain_name
            && $domainType !== 'existing'
            && ($domainType === 'new' || (float) $quotation->domain_rate > 0);

        $letters = range('A', 'Z');
        $sheets = [];

            $leadPeriods = [];
        $servicePeriods = [];
        $lead = $quotation->lead;
        if ($lead) {
            $lead->loadMissing('services');
            foreach ($lead->services as $service) {
                if (method_exists($service, 'isCompetitorInfo') && $service->isCompetitorInfo()) {
                    continue;
                }
                if (!empty($service->quote_period)) {
                    $servicePeriods[(int) $service->id] = $service->quote_period;
                }
                $pid = (int) $service->plan_id;
                if ($pid && !empty($service->quote_period)) {
                    $leadPeriods[$pid] = $service->quote_period;
                }
            }
        }

        foreach ($plans as $i => $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $qty = (float) ($plan['quantity'] ?? 0);
            $rate = (float) ($plan['rate'] ?? 0);
            $sub = $qty * $rate;
            $showDomain = $i === 0 && $chargeDomain;
            if ($showDomain) {
                $sub += (float) $quotation->domain_rate;
            }
            $discountAmt = $sub * ((float) $quotation->discount / 100);
            $afterDiscount = $sub - $discountAmt;
            $gstAmt = $afterDiscount * 0.18;
            $planId = (int) ($plan['plan_id'] ?? 0);
            $fromServiceId = (int) ($plan['from_service_id'] ?? 0);
            $period = trim((string) ($plan['quote_period'] ?? ''));
            $type = $quotation->deal_type ?: 'new';
            if (in_array($type, ['license_addon', 'upgrade', 'partial_upgrade', 'renewal', 'downgrade'], true) && $fromServiceId && !empty($servicePeriods[$fromServiceId])) {
                $period = $servicePeriods[$fromServiceId];
            } elseif ($planId && !empty($leadPeriods[$planId])) {
                $period = $leadPeriods[$planId];
            }
            if ($period === '') {
                $period = (string) ($quotation->quotation_period ?: 'Yearly');
            }
            $periodMeta = $this->quotePeriodLabels($period);

            $sheets[] = [
                'letter' => $letters[$i] ?? (string) ($i + 1),
                'plan' => $plan,
                'qty' => $qty,
                'sub' => $sub,
                'discountAmt' => $discountAmt,
                'gstAmt' => $gstAmt,
                'grand' => $afterDiscount + $gstAmt,
                'showDomain' => $showDomain,
                'period' => $period,
                'periodMeta' => $periodMeta,
            ];
        }

        return $sheets;
    }

    protected function quotePeriodLabels(?string $period): array
    {
        $period = trim((string) $period);
        if ($period === '') {
            $period = 'Yearly';
        }

        $map = [
            'Monthly' => ['unit' => 'Per Month', 'total' => 'For Month'],
            'Quarterly' => ['unit' => 'Per Quarter', 'total' => 'For Quarter'],
            'Half Yearly' => ['unit' => 'Per Half Year', 'total' => 'For Half Year'],
            'Yearly' => ['unit' => 'Per Annual', 'total' => 'For Year'],
            '3 Yearly' => ['unit' => 'Per 3 Years', 'total' => 'For 3 Years'],
        ];
        $labels = $map[$period] ?? ['unit' => $period, 'total' => $period];
        $labels['period'] = $period;

        return $labels;
    }

    protected function quotationPdfHtml(Quotation $quotation, array $sheets): string
    {
        $logoPath = public_path('superadmin/crm/images/logo.png');
        $logoSrc = '';
        if (is_file($logoPath)) {
            $logoSrc = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath));
        }

        return view('superadmin.crm.quotations.pdf', compact('quotation', 'sheets', 'logoSrc'))->render();
    }

    protected function brochurePath(): ?string
    {
        $candidates = [
            public_path('superadmin/crm/TIZZY-GROUP-Brochure.pdf'),
            base_path('TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
            public_path('superadmin/crm/TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
            public_path('TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
        ];

        foreach (glob(base_path('*Brochure*.pdf')) ?: [] as $match) {
            $candidates[] = $match;
        }

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    protected function brochurePublicUrl(): ?string
    {
        $relative = 'superadmin/crm/TIZZY-GROUP-Brochure.pdf';
        $publicPath = public_path($relative);
        $source = $this->brochurePath();

        if ($source && realpath($source) !== realpath($publicPath) && !is_file($publicPath)) {
            @mkdir(dirname($publicPath), 0755, true);
            @copy($source, $publicPath);
        }

        if (!is_file($publicPath)) {
            return null;
        }

        return asset($relative);
    }

    protected function htmlToPdf(string $html): ?string
    {
        $options = [
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => true,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => false,
        ];

        if (app()->bound('dompdf.wrapper')) {
            try {
                return app('dompdf.wrapper')->loadHtml($html)->setPaper('a4', 'portrait')->setOptions($options)->output();
            } catch (\Throwable $e) {
                Log::warning('Quotation PDF wrapper failed', ['error' => $e->getMessage()]);
            }
        }

        if (class_exists(\Dompdf\Dompdf::class)) {
            try {
                $dompdf = new \Dompdf\Dompdf($options);
                $dompdf->loadHtml($html);
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();

                return $dompdf->output();
            } catch (\Throwable $e) {
                Log::warning('Quotation PDF failed', ['error' => $e->getMessage()]);
            }
        }

        return null;
    }

    protected function prepareMailAddressInput(Request $request): void
    {
        $emails = $request->input('emails', $request->input('mail_ids', $request->input('email_ids')));
        $cc = $request->input('cc', $request->input('cc_emails', $request->input('cc_mails')));

        $request->merge([
            'emails' => $emails,
            'cc' => $cc,
        ]);
    }

    protected function parseMailAddresses($raw): \Illuminate\Support\Collection
    {
        if (is_string($raw)) {
            $text = trim($raw);
            if ($text !== '' && str_starts_with($text, '[')) {
                $decoded = json_decode($text, true);
                $raw = is_array($decoded) ? $decoded : $text;
            }
        }

        $parts = is_array($raw)
            ? $raw
            : (preg_split('/[\s,;]+/', (string) $raw) ?: []);

        return collect($parts)
            ->flatten()
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();
    }

    protected function mergeAddressList($previous, array $added): array
    {
        if (!is_array($previous)) {
            $previous = [];
        }

        return collect($previous)
            ->merge($added)
            ->map(fn ($item) => strtolower(trim((string) $item)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function ensureDomainColumns(): void
    {
        $this->ensureQuotationColumn('domain_name', 'varchar(255) NULL');
        $this->ensureQuotationColumn('sac', 'varchar(50) NULL');
        $this->ensureQuotationColumn('domain_start', 'date NULL');
        $this->ensureQuotationColumn('domain_end', 'date NULL');
        $this->ensureQuotationColumn('domain_rate', 'numeric(12,2) NULL');
        if (Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            $this->ensureCrmOrderColumn('domain_name', 'varchar(255) NULL');
        }

        try {
            if (Schema::connection('pgsql_crm')->hasColumn('quotations', 'domain_name')
                && Schema::connection('pgsql_crm')->hasColumn('leads', 'domain')) {
                DB::connection('pgsql_crm')->statement("
                    UPDATE quotations q
                    SET domain_name = NULLIF(BTRIM(l.domain), '')
                    FROM leads l
                    WHERE q.lead_id = l.id
                      AND (q.domain_name IS NULL OR BTRIM(q.domain_name) = '')
                      AND l.domain IS NOT NULL
                      AND BTRIM(l.domain) <> ''
                ");
            }
            if (Schema::connection('pgsql_crm')->hasTable('crm_orders')
                && Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'domain_name')
                && Schema::connection('pgsql_crm')->hasColumn('quotations', 'domain_name')) {
                DB::connection('pgsql_crm')->statement("
                    UPDATE crm_orders o
                    SET domain_name = NULLIF(BTRIM(q.domain_name), '')
                    FROM quotations q
                    WHERE o.quotation_id = q.id
                      AND (o.domain_name IS NULL OR BTRIM(o.domain_name) = '')
                      AND q.domain_name IS NOT NULL
                      AND BTRIM(q.domain_name) <> ''
                ");
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public function requestDiscount(Request $request, Quotation $quotation): array
    {
        $this->ensureDiscountColumns();

        // Modal aliases: requested_discount, employee, remark
        if (!$request->filled('discount') && $request->filled('requested_discount')) {
            $request->merge(['discount' => $request->input('requested_discount')]);
        }
        if (!$request->filled('employee') && $request->filled('approver')) {
            $request->merge(['employee' => $request->input('approver')]);
        }
        if (!$request->filled('remark') && $request->filled('note')) {
            $request->merge(['remark' => $request->input('note')]);
        }

        $data = $request->validate([
            'discount' => 'required|numeric|min:0|max:100',
            'employee' => 'nullable|string|max:255',
            'remark' => 'nullable|string|max:2000',
        ]);

        $user = $this->currentCrmUser();
        if (!$user) {
            return ['error' => 'Login required.', 'code' => 401];
        }

        $cap = $this->employeeDiscountCap($user);
        $percent = round((float) $data['discount'], 2);
        $remark = trim((string) ($data['remark'] ?? ''));
        $approver = $this->resolveDiscountApprover($data['employee'] ?? null);

        if ($percent <= $cap) {
            return ['error' => 'This discount is within your limit of ' . $this->percentLabel($cap) . '%. No approval is needed.'];
        }
        if (strtolower((string) $quotation->discount_status) === 'pending') {
            return ['error' => 'A discount request is already pending for this quotation.'];
        }
        if ($percent <= (float) $quotation->approved_discount) {
            return ['error' => 'This quotation is already approved for ' . $this->percentLabel((float) $quotation->approved_discount) . '%.'];
        }

        $previous = [
            'discount_status' => $quotation->discount_status,
            'requested_discount' => $quotation->requested_discount,
            'discount_requested_by' => $quotation->discount_requested_by,
            'discount_remark' => $quotation->discount_remark ?? null,
            'discount_approver_id' => $quotation->discount_approver_id ?? null,
            'discount_approver_name' => $quotation->discount_approver_name ?? null,
        ];
        $quotation->update([
            'requested_discount' => $percent,
            'discount_status' => 'pending',
            'discount_requested_by' => $user->id,
            'discount_remark' => $remark !== '' ? $remark : null,
            'discount_approver_id' => $approver?->id,
            'discount_approver_name' => $approver?->name ?: ($data['employee'] ?? null),
            'discount_decided_by' => null,
            'discount_decided_at' => null,
        ]);

        $sent = $this->mailDiscountRequest($quotation->fresh(), $user, $percent, $cap, $approver, $remark);
        if ($sent === 0) {
            $quotation->update($previous);
            return ['error' => 'No approver email could be sent. Check Super Admin, CRM Admin, Manager, or selected employee emails.'];
        }

        return [
            'message' => 'Discount of ' . $this->percentLabel($percent) . '% sent for approval.',
            'quotation' => $quotation->refresh(),
        ];
    }

    /** Resolve Employee dropdown selection (id or name) to CRM user. */
    protected function resolveDiscountApprover($employee): ?CrmUser
    {
        $raw = trim((string) $employee);
        if ($raw === '') {
            return null;
        }

        $query = CrmUser::query()->where('status', 'active');
        if (ctype_digit($raw)) {
            return (clone $query)->where('id', (int) $raw)->first();
        }

        return (clone $query)
            ->where(function ($q) use ($raw) {
                $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($raw)])
                    ->orWhereRaw('LOWER(TRIM(email)) = ?', [strtolower($raw)]);
            })
            ->first();
    }

    /** Employees shown in "Send for more discount" Employee dropdown. */
    public function discountApproverOptions(): array
    {
        try {
            // Same people as CRM employee list / modal — prefer approver roles first
            $users = CrmUser::query()
                ->where(function ($q) {
                    $q->where('status', 'active')
                        ->orWhereNull('status')
                        ->orWhere('status', '');
                })
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderByRaw("CASE
                    WHEN LOWER(TRIM(COALESCE(role,''))) IN ('super_admin','superadmin','admin') THEN 0
                    WHEN LOWER(TRIM(COALESCE(role,''))) IN ('manager','sales_manager') THEN 1
                    ELSE 2 END")
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']);

            return $users->map(function ($u) {
                $role = strtolower(trim((string) $u->role));
                $roleLabel = match ($role) {
                    'super_admin', 'superadmin' => 'Super Admin',
                    'admin' => 'Admin',
                    'manager', 'sales_manager' => 'Manager',
                    'executive' => 'Executive',
                    default => $u->role ? ucwords(str_replace('_', ' ', $u->role)) : 'Employee',
                };

                return [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'role_label' => $roleLabel,
                    'value' => (string) $u->id,
                    'label' => $u->name . ($roleLabel ? ' (' . $roleLabel . ')' : ''),
                ];
            })->values()->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function respondDiscount(Request $request, Quotation $quotation, string $action)
    {
        $email = strtolower(trim((string) $request->query('email', '')));
        $result = $this->decideDiscount($quotation, $action === 'approve' ? 'approve' : 'reject', $email);

        if (!empty($result['error'])) {
            return response('<p>' . e($result['error']) . '</p>', $result['code'] ?? 422);
        }

        return response('<p>' . e($result['message']) . '</p>');
    }

    /**
     * Approve or reject a pending discount request.
     * $actorEmail = approver email (from signed mail link or logged-in CRM user).
     */
    public function decideDiscount(Quotation $quotation, string $action, string $actorEmail): array
    {
        $this->ensureDiscountColumns();
        $action = $action === 'approve' ? 'approve' : 'reject';
        $actorEmail = strtolower(trim($actorEmail));
        $status = strtolower((string) $quotation->discount_status);

        if ($status !== 'pending') {
            return [
                'error' => ($status === 'approved' || $status === 'rejected')
                    ? 'This discount request is already ' . $status . '.'
                    : 'There is no pending discount request.',
                'code' => 422,
            ];
        }

        if ($actorEmail === '' || !filter_var($actorEmail, FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'Approver email is required.', 'code' => 422];
        }

        $requester = CrmUser::find($quotation->discount_requested_by);
        $allowed = $requester ? $this->discountApproverEmails($requester) : [];
        // Selected Employee from "Send for more discount" modal can also decide
        if (!empty($quotation->discount_approver_id)) {
            $selected = CrmUser::find($quotation->discount_approver_id);
            $selectedEmail = strtolower(trim((string) ($selected->email ?? '')));
            if (filter_var($selectedEmail, FILTER_VALIDATE_EMAIL)) {
                $allowed[] = $selectedEmail;
            }
        }
        $allowed = array_values(array_unique($allowed));
        if (!in_array($actorEmail, $allowed, true)) {
            return ['error' => 'You cannot decide this discount.', 'code' => 403];
        }

        $percent = (float) $quotation->requested_discount;
        if ($action === 'approve') {
            $quotation->update([
                'discount' => $percent,
                'approved_discount' => $percent,
                'discount_status' => 'approved',
                'discount_decided_by' => $actorEmail,
                'discount_decided_at' => now(),
                'total_amount' => $this->totalAfterDiscount($quotation, $percent),
            ]);
            $this->mailDiscountDecision($quotation->fresh(), $requester, 'approved', $actorEmail);

            return [
                'message' => 'Discount of ' . $this->percentLabel($percent) . '% approved for this quotation only.',
                'quotation' => $quotation->fresh(),
            ];
        }

        $quotation->update([
            'discount_status' => 'rejected',
            'discount_decided_by' => $actorEmail,
            'discount_decided_at' => now(),
        ]);
        $this->mailDiscountDecision($quotation->fresh(), $requester, 'rejected', $actorEmail);

        return [
            'message' => 'Discount request rejected. The employee limit still applies.',
            'quotation' => $quotation->fresh(),
        ];
    }

    protected function assertDiscountAllowed(Request $request, ?Quotation $quotation): void
    {
        $user = $this->currentCrmUser();
        if (!$user) {
            return;
        }

        $this->ensureDiscountColumns();
        $discount = (float) $request->input('discount', 0);
        $allowed = $this->allowedDiscount($quotation, $user);
        if ($discount > $allowed + 0.001) {
            throw ValidationException::withMessages([
                'discount' => 'Your discount limit is ' . $this->percentLabel($allowed) . '%. Request approval to use a higher discount on this quotation.',
            ]);
        }
    }

    protected function discountStatusForSave(Request $request, Quotation $quotation): string
    {
        $user = $this->currentCrmUser();
        $cap = $user ? $this->employeeDiscountCap($user) : 100;
        $discount = (float) $request->input('discount', 0);
        if (strtolower((string) $quotation->discount_status) === 'pending'
            && (float) $quotation->requested_discount > $cap
            && abs($discount - (float) $quotation->discount) < 0.001) {
            return 'pending';
        }

        return $discount > $cap + 0.001 ? 'approved' : 'within_limit';
    }

    protected function currentCrmUser(): ?CrmUser
    {
        $user = auth('crm')->user();
        if ($user instanceof CrmUser) {
            return $user;
        }

        $name = trim((string) session('userName', ''));
        if ($name === '') {
            return null;
        }

        return CrmUser::query()->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($name)])->first();
    }

    protected function employeeDiscountCap(?CrmUser $user): float
    {
        $number = (float) preg_replace('/[^0-9.]/', '', (string) ($user->max_quot_discount ?? '0'));

        return max(0, min(100, $number));
    }

    protected function allowedDiscount(?Quotation $quotation, ?CrmUser $user): float
    {
        $cap = $this->employeeDiscountCap($user);
        $approved = $quotation ? (float) ($quotation->approved_discount ?? 0) : 0;

        return max($cap, $approved);
    }

    protected function discountApproverEmails(CrmUser $employee): array
    {
        $emails = CrmUser::query()
            ->where('status', 'active')
            ->whereIn('role', ['super_admin', 'admin'])
            ->pluck('email')
            ->all();

        $manager = trim((string) $employee->manager);
        if ($manager !== '') {
            $emails[] = CrmUser::query()
                ->where('status', 'active')
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($manager)])
                ->value('email');
        }

        return collect($emails)
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }

    protected function mailDiscountRequest(
        Quotation $quotation,
        CrmUser $employee,
        float $percent,
        float $cap,
        ?CrmUser $approver = null,
        string $remark = ''
    ): int {
        $sent = 0;
        config([
            'mail.mailers.smtp.stream.ssl.verify_peer' => false,
            'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
        ]);

        $emails = $this->discountApproverEmails($employee);
        if ($approver) {
            $approverEmail = strtolower(trim((string) $approver->email));
            if (filter_var($approverEmail, FILTER_VALIDATE_EMAIL)) {
                // Prefer selected Employee from modal; still allow if not in default list
                $emails = [$approverEmail];
            }
        }

        foreach ($emails as $email) {
            $approveUrl = URL::signedRoute('crm.quotations.discount.respond', [
                'quotation' => $quotation->id,
                'action' => 'approve',
                'email' => $email,
            ]);
            $rejectUrl = URL::signedRoute('crm.quotations.discount.respond', [
                'quotation' => $quotation->id,
                'action' => 'reject',
                'email' => $email,
            ]);
            $ref = $quotation->quotation_no ?: ('#' . $quotation->id);

            try {
                Mail::send('superadmin.crm.quotations.discount_mail', [
                    'quotation' => $quotation,
                    'employee' => $employee,
                    'percentLabel' => $this->percentLabel($percent),
                    'capLabel' => $this->percentLabel($cap),
                    'remark' => $remark,
                    'approverName' => $approver?->name,
                    'approveUrl' => $approveUrl,
                    'rejectUrl' => $rejectUrl,
                ], function ($message) use ($email, $ref) {
                    $message->to($email)->subject('Discount approval ' . $ref);
                });
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('Discount approval mail failed', [
                    'quotation_id' => $quotation->id,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    protected function mailDiscountDecision(Quotation $quotation, ?CrmUser $employee, string $status, string $byEmail): void
    {
        $to = strtolower(trim((string) ($employee->email ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $ref = $quotation->quotation_no ?: ('#' . $quotation->id);

        try {
            config([
                'mail.mailers.smtp.stream.ssl.verify_peer' => false,
                'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
            ]);
            Mail::send('superadmin.crm.quotations.decision_mail', [
                'quotation' => $quotation,
                'label' => 'Discount',
                'status' => $status,
                'byEmail' => $byEmail,
            ], function ($message) use ($to, $ref, $status) {
                $message->to($to)->subject('Discount ' . $status . ' for ' . $ref);
            });
        } catch (\Throwable $e) {
            Log::warning('Discount decision mail failed', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function totalAfterDiscount(Quotation $quotation, float $discount): float
    {
        $plans = is_array($quotation->plans) ? $quotation->plans : [];
        $subTotal = (float) ($quotation->domain_rate ?? 0);
        foreach ($plans as $plan) {
            $subTotal += ((float) ($plan['quantity'] ?? 0)) * ((float) ($plan['rate'] ?? 0));
        }

        return round($subTotal * (1 - ($discount / 100)), 2);
    }

    protected function percentLabel(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }

    protected function ensureDiscountColumns(): void
    {
        $this->ensureQuotationColumn('requested_discount', 'numeric(8,2) NULL');
        $this->ensureQuotationColumn('approved_discount', 'numeric(8,2) NULL');
        $this->ensureQuotationColumn('discount_requested_by', 'bigint NULL');
        $this->ensureQuotationColumn('discount_decided_by', 'varchar(255) NULL');
        $this->ensureQuotationColumn('discount_decided_at', 'timestamp NULL');
        $this->ensureQuotationColumn('discount_remark', 'text NULL');
        $this->ensureQuotationColumn('discount_approver_id', 'bigint NULL');
        $this->ensureQuotationColumn('discount_approver_name', 'varchar(255) NULL');
    }

    protected function ensureQuotationColumn(string $column, string $type): void
    {
        try {
            if (!Schema::connection('pgsql_crm')->hasColumn('quotations', $column)) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE quotations ADD COLUMN IF NOT EXISTS ' . $column . ' ' . $type
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function checkPlans($plans)
    {
        $pairs = [];
        $otherProviders = [];
        foreach ($plans as $row) {
            $id = (int) ($row['provider_id'] ?? 0);
            $planId = (int) ($row['plan_id'] ?? 0);
            if (!$id) {
                continue;
            }
            $pair = $id . ':' . $planId;
            if (in_array($pair, $pairs, true)) {
                throw ValidationException::withMessages(['plans' => 'This plan is already added.']);
            }
            $pairs[] = $pair;
            $name = optional(Provider::find($id))->name;
            if ($name && stripos($name, 'google') !== false) {
                continue;
            }
            if (in_array($id, $otherProviders, true)) {
                throw ValidationException::withMessages(['plans' => 'Same provider can only be added once.']);
            }
            $otherProviders[] = $id;
        }
    }
}
