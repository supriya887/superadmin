<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmNotification;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\LeadService;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Quotation;
use App\Traits\ScopesCrmOwnData;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
    use ScopesCrmOwnData;

    protected static ?array $quotationColumns = null;

    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);
        if ($request->input('tab') === 'discount'
            && !\App\Support\CrmPermissions::canViewDiscountStatus($this->currentCrmUser())) {
            return redirect()
                ->route('crm.quotations')
                ->with('error', 'You do not have access to Discount Status.');
        }
        [$quotations, $tab, $status, $statusCounts] = $this->quotationList($request);

        return view('superadmin.crm.quotations.index', compact('quotations', 'tab', 'status', 'statusCounts'));
    }

    /** Sidebar: Discount Approval — Admin / Super Admin or explicitly permitted. */
    public function discountApproval(Request $request)
    {
        if (!\App\Support\CrmPermissions::canApproveDiscount($this->currentCrmUser())) {
            return redirect()
                ->route('crm.quotations')
                ->with('error', 'You do not have Discount Approval permission.');
        }

        if (!$request->filled('tab')) {
            $request->merge(['tab' => 'discount']);
        }
        if (!$request->filled('status')) {
            $request->merge(['status' => 'pending']);
        }

        [$quotations, $tab, $status, $statusCounts] = $this->quotationList($request);
        $discountPage = true;

        return view('superadmin.crm.quotations.index', compact(
            'quotations',
            'tab',
            'status',
            'statusCounts',
            'discountPage'
        ));
    }

    public function deals(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $payload = $this->dealsList($request);
        $payload['progress'] = $this->dealsPaymentProgress($request, $payload['monthFilter'] ?? null);

        return view('superadmin.crm.quotations.deals', $payload);
    }

    /**
     * Shared deals listing for web + API (search, filters, sort, pagination).
     */
    public function dealsList(Request $request): array
    {
        $this->ensureQuotationColumn('order_id', 'bigint NULL');
        $this->ensureQuotationColumn('crm_order_no', 'varchar(50) NULL');
        $this->ensureQuotationColumn('payment_status', 'varchar(20) NULL');
        $this->ensureCrmOrdersTable();
        $this->repairDealsDemotedByInvoiceSend();
        $this->repairStolenQuotationAssignees();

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

        // Month shortcut (YYYY-MM) for SE/SM month-wise deals
        $monthFilter = trim((string) $request->input('month', ''));
        if ($monthFilter !== '' && preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
            try {
                $monthStart = Carbon::createFromFormat('Y-m', $monthFilter)->startOfMonth();
                $monthEnd = (clone $monthStart)->endOfMonth();
                $request->merge([
                    'from' => $monthStart->toDateString(),
                    'to' => $monthEnd->toDateString(),
                ]);
            } catch (\Throwable $e) {
                $monthFilter = '';
            }
        } else {
            $monthFilter = '';
        }

        $query = Quotation::query()
            ->with('lead')
            ->crmDeals();

        // Account Manager / Account Team: active orders only (no pending deals).
        $accountDealsActiveOnly = $this->crmAccountTeamSeesActiveDealsOnly();

        if ($request->filled('search')) {
            $search = trim(preg_replace('/\s+/', ' ', (string) $request->search));
            $like = '%' . $search . '%';
            $fullName = "TRIM(CONCAT(CASE WHEN COALESCE(salutation, '') = '' THEN '' ELSE RTRIM(salutation, '.') || '. ' END, COALESCE(name, '')))";
            $query->where(function ($q) use ($search, $like, $fullName) {
                $q->where('company_name', 'ilike', $like)
                    ->orWhere('name', 'ilike', $like)
                    ->orWhere('salutation', 'ilike', $like)
                    ->orWhereRaw($fullName . ' ILIKE ?', [$like])
                    ->orWhere('quotation_no', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('crm_order_no', 'ilike', $like)
                    ->orWhere('assigned_to', 'ilike', $like)
                    ->orWhere('plan_name', 'ilike', $like)
                    ->orWhere('domain_name', 'ilike', $like)
                    ->orWhere(function ($fallback) use ($like, $fullName) {
                        $fallback->where(function ($missing) {
                            $missing->whereNull('name')->orWhere('name', '')
                                ->orWhereNull('salutation')->orWhere('salutation', '');
                        })->whereHas('lead', function ($lead) use ($like, $fullName) {
                            $lead->where('salutation', 'ilike', $like)
                                ->orWhereRaw($fullName . ' ILIKE ?', [$like]);
                        });
                    });

                if (preg_match('/^(mrs|mr|ms)\.?(?:\s+(.*))?$/i', $search, $match)) {
                    $title = strtolower($match[1]);
                    $rest = trim($match[2] ?? '');
                    $q->orWhere(function ($person) use ($title, $rest) {
                        $person->where(function ($titleMatch) use ($title) {
                            $titleMatch->whereRaw("LOWER(RTRIM(COALESCE(salutation, ''), '.')) = ?", [$title])
                                ->orWhere(function ($fromLead) use ($title) {
                                    $fromLead->where(function ($empty) {
                                        $empty->whereNull('salutation')->orWhere('salutation', '');
                                    })->whereHas('lead', function ($lead) use ($title) {
                                        $lead->whereRaw("LOWER(RTRIM(COALESCE(salutation, ''), '.')) = ?", [$title]);
                                    });
                                });
                        });
                        if ($rest !== '') {
                            $person->where(function ($named) use ($rest) {
                                $named->where('name', 'ilike', '%' . $rest . '%')
                                    ->orWhere(function ($fromLead) use ($rest) {
                                        $fromLead->where(function ($empty) {
                                            $empty->whereNull('name')->orWhere('name', '');
                                        })->whereHas('lead', function ($lead) use ($rest) {
                                            $lead->where('name', 'ilike', '%' . $rest . '%');
                                        });
                                    });
                            });
                        }
                    });
                }
            });
        }

        $status = strtolower(trim((string) $request->input('status', '')));
        if ($accountDealsActiveOnly) {
            $query->where('order_id', '>', 0);
        } elseif (in_array($status, ['converted', 'activated', 'active'], true)) {
            $query->where('order_id', '>', 0);
        } elseif (in_array($status, ['pending', 'not_converted', 'not_activated'], true)) {
            $query->where(function ($q) {
                $q->whereNull('order_id')->orWhere('order_id', '<=', 0);
            });
        } elseif ($status === 'refunded') {
            // Refunded deals stay visible to the assignee / team
            $query->whereRaw("LOWER(TRIM(COALESCE(payment_status, ''))) = 'refunded'");
        }

        if ($request->filled('deal_type')) {
            $dealType = trim((string) $request->deal_type);
            if (array_key_exists($dealType, Quotation::DEAL_TYPES)) {
                $query->where('deal_type', $dealType);
            }
        }

        if (!$this->applyAssigneeListScope($query, $request) && $request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $employee = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
            if ($employee) {
                $query->forEmployee($employee);
            } else {
                $query->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
            }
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

        $paymentStatusFilter = strtolower(trim((string) $request->input('payment_status', '')));
        if ($paymentStatusFilter === 'paid') {
            $query->whereRaw("LOWER(TRIM(COALESCE(payment_status, ''))) IN ('paid', 'success', 'completed')");
        } elseif ($paymentStatusFilter === 'pending') {
            $query->where(function ($q) {
                $q->whereNull('payment_status')
                    ->orWhereRaw("LOWER(TRIM(COALESCE(payment_status, ''))) IN ('', 'pending')");
            });
        } elseif ($paymentStatusFilter === 'refunded') {
            $query->whereRaw("LOWER(TRIM(COALESCE(payment_status, ''))) = 'refunded'");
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
        // Deals filter: only New (other deal types are not used on this list yet)
        $dealTypes = [
            ['value' => 'new', 'label' => Quotation::DEAL_TYPES['new'] ?? 'New'],
        ];

        $filtersOpen = $request->boolean('filter_open')
            || $request->filled('status')
            || $request->filled('deal_type')
            || $request->filled('assigned_to')
            || $request->filled('po_status')
            || $request->filled('payment_status')
            || $request->filled('month')
            || $request->filled('from')
            || $request->filled('to')
            || ($request->filled('date_type') && $request->input('date_type') !== 'created')
            || ($request->filled('sort') && $request->input('sort') !== 'created_at');

        $monthOptions = [];
        for ($i = 0; $i < 18; $i++) {
            $m = now()->startOfMonth()->subMonths($i);
            $monthOptions[] = [
                'value' => $m->format('Y-m'),
                'label' => $m->format('M Y'),
            ];
        }

        return compact(
            'deals',
            'employees',
            'dealTypes',
            'filtersOpen',
            'dateType',
            'sortColumn',
            'sortDir',
            'accountDealsActiveOnly',
            'monthFilter',
            'monthOptions'
        );
    }

    /**
     * Scoped paid / pending / refunded counts for selected|current month + overall.
     * Ignores list payment_status / status filters so progress stays complete.
     */
    protected function dealsPaymentProgress(Request $request, ?string $monthFilter = null): array
    {
        $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
        $monthKey = trim((string) ($monthFilter ?: $request->input('month', '')));
        if ($monthKey === '' || !preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
            $monthKey = Carbon::now($tz)->format('Y-m');
        }
        try {
            $monthStart = Carbon::createFromFormat('Y-m', $monthKey, $tz)->startOfMonth();
            $monthEnd = (clone $monthStart)->endOfMonth();
        } catch (\Throwable $e) {
            $monthStart = Carbon::now($tz)->startOfMonth();
            $monthEnd = (clone $monthStart)->endOfMonth();
            $monthKey = $monthStart->format('Y-m');
        }

        $base = Quotation::query()->crmDeals();
        if (!$this->applyAssigneeListScope($base, $request) && $request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $employee = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
            if ($employee) {
                $base->forEmployee($employee);
            } else {
                $base->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
            }
        }
        if ($this->crmAccountTeamSeesActiveDealsOnly()) {
            $base->where('order_id', '>', 0);
        }

        $bucket = function ($query) {
            $row = (clone $query)->toBase()->selectRaw("
                COUNT(*)::int AS total,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(payment_status, ''))) IN ('paid', 'success', 'completed') THEN 1 ELSE 0 END), 0)::int AS paid,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(payment_status, ''))) = 'refunded' THEN 1 ELSE 0 END), 0)::int AS refunded,
                COALESCE(SUM(CASE
                    WHEN LOWER(TRIM(COALESCE(payment_status, ''))) IN ('paid', 'success', 'completed', 'refunded') THEN 0
                    ELSE 1
                END), 0)::int AS pending,
                COALESCE(SUM(CASE
                    WHEN COALESCE(order_id, 0) > 0 AND LOWER(TRIM(COALESCE(payment_status, ''))) <> 'refunded' THEN 1
                    ELSE 0
                END), 0)::int AS active,
                COALESCE(SUM(CASE
                    WHEN COALESCE(order_id, 0) <= 0 AND LOWER(TRIM(COALESCE(payment_status, ''))) <> 'refunded' THEN 1
                    ELSE 0
                END), 0)::int AS pending_activation,
                COALESCE(SUM(COALESCE(total_amount, 0)), 0)::float AS amount_total,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(payment_status, ''))) IN ('paid', 'success', 'completed') THEN COALESCE(total_amount, 0) ELSE 0 END), 0)::float AS amount_paid,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(payment_status, ''))) = 'refunded' THEN COALESCE(total_amount, 0) ELSE 0 END), 0)::float AS amount_refunded,
                COALESCE(SUM(CASE
                    WHEN LOWER(TRIM(COALESCE(payment_status, ''))) IN ('paid', 'success', 'completed', 'refunded') THEN 0
                    ELSE COALESCE(total_amount, 0)
                END), 0)::float AS amount_pending
            ")->first();

            $total = (int) ($row->total ?? 0);
            $paid = (int) ($row->paid ?? 0);
            $pending = (int) ($row->pending ?? 0);
            $refunded = (int) ($row->refunded ?? 0);

            return [
                'total' => $total,
                'paid' => $paid,
                'pending' => $pending,
                'refunded' => $refunded,
                'active' => (int) ($row->active ?? 0),
                'pending_activation' => (int) ($row->pending_activation ?? 0),
                'amount_total' => round((float) ($row->amount_total ?? 0), 2),
                'amount_paid' => round((float) ($row->amount_paid ?? 0), 2),
                'amount_pending' => round((float) ($row->amount_pending ?? 0), 2),
                'amount_refunded' => round((float) ($row->amount_refunded ?? 0), 2),
                'paid_percent' => $total > 0 ? round(($paid / $total) * 100, 1) : 0.0,
                'pending_percent' => $total > 0 ? round(($pending / $total) * 100, 1) : 0.0,
                'refunded_percent' => $total > 0 ? round(($refunded / $total) * 100, 1) : 0.0,
            ];
        };

        $monthQuery = (clone $base)->whereBetween('created_at', [
            $monthStart->toDateTimeString(),
            $monthEnd->toDateTimeString(),
        ]);

        return [
            'month' => $monthKey,
            'month_label' => $monthStart->format('M Y'),
            'from' => $monthStart->toDateString(),
            'to' => $monthEnd->toDateString(),
            'this_month' => $bucket($monthQuery),
            'overall' => $bucket($base),
            'payment_statuses' => [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'paid', 'label' => 'Paid'],
                ['value' => 'refunded', 'label' => 'Refunded'],
            ],
        ];
    }

    /** Account Manager / Account Team only work with activated (active) deals. */
    protected function crmAccountTeamSeesActiveDealsOnly(?CrmUser $user = null): bool
    {
        $user = $user ?: ($this->requestCrmUser());
        if (!$user) {
            return false;
        }

        return \App\Support\CrmPermissions::roleFamily($user->role ?? null) === 'account_team';
    }

    /**
     * Sending invoice used to set invoice_status=sent and hide the deal from account panel.
     * Restore approved status for those rows (active order or already responded).
     */
    protected function repairDealsDemotedByInvoiceSend(): void
    {
        try {
            DB::connection('pgsql_crm')->update(
                "UPDATE quotations
                 SET invoice_status = 'approved'
                 WHERE LOWER(TRIM(COALESCE(quotation_status, ''))) = 'approved'
                   AND LOWER(TRIM(COALESCE(invoice_status, ''))) = 'sent'
                   AND (
                        COALESCE(order_id, 0) > 0
                        OR invoice_responded_at IS NOT NULL
                   )"
            );
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function requestCrmUser(): ?CrmUser
    {
        $user = request()->user('crm') ?: auth('crm')->user();

        return $user instanceof CrmUser ? $user : null;
    }

    protected function dealAssigneeNames()
    {
        try {
            $user = $this->crmUser();
            if ($user && $this->crmSeesTeam($user) && !$this->crmSeesAll($user)) {
                return $user->teamMemberUsers()
                    ->pluck('name')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values();
            }
            if ($user && !$this->crmSeesAll($user)) {
                return collect([trim((string) $user->name)])->filter()->values();
            }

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
        if ($this->crmAccountTeamSeesActiveDealsOnly() && (int) $quotation->order_id <= 0) {
            abort(404);
        }
        $quotation->loadMissing('lead.contacts');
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

    /** Refunded deal → mark linked CRM order cancelled (drops from SE monthly target). */
    protected function cancelCrmOrderForRefund(Quotation $quotation): void
    {
        $this->ensureCrmOrdersTable();
        $orderId = (int) ($quotation->order_id ?? 0);
        $query = DB::connection('pgsql_crm')->table('crm_orders');
        if ($orderId > 0) {
            $query->where(function ($q) use ($orderId, $quotation) {
                $q->where('id', $orderId)->orWhere('quotation_id', (int) $quotation->id);
            });
        } else {
            $query->where('quotation_id', (int) $quotation->id);
        }

        $query->update([
            'status' => 'cancelled',
            'updated_at' => now(),
        ]);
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

    /** CRM Settings → Quotation & Invoice (default validity + payment due days). */
    public function settings()
    {
        return view('superadmin.crm.crmsetting.quotation-settings.index', [
            'pageTitle' => 'Quotation & Invoice',
            'quotationSettings' => Quotation::validitySettings(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate(Quotation::validitySettingsRules(), [], [
            'quotation_validity_days' => 'quotation validity',
            'invoice_payment_due_days' => 'payment due days',
        ]);

        Quotation::saveValiditySettings((int) $data['quotation_validity_days'], (int) $data['invoice_payment_due_days']);

        return redirect()
            ->route('crm.quotation-settings.index')
            ->with('success', 'Quotation & invoice settings saved.');
    }

    public function edit(Quotation $quotation)
    {
        if ($quotation->isLocked()) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', 'This quotation cannot be edited because it is already approved.');
        }
        $leads = $this->quotationLeadsQuery()
            ->with(['contacts:id,lead_id,name,email,mobile,designation'])
            ->orderBy('company_name')
            ->get([
            'id', 'company_name', 'name', 'salutation', 'email', 'gstin', 'designation', 'mobile', 'mobile_code',
            'mailing_address', 'city', 'state', 'pincode', 'country',
            'domain', 'domain_type', 'domain_rate', 'sac', 'domain_start', 'domain_end',
            'assigned_to',
        ]);
        $lead = $quotation->lead_id
            ? $this->quotationLeadsQuery()->with('services.plan')->find($quotation->lead_id)
            : null;
        $services = $lead
            ? $lead->services->reject(fn ($s) => $s->isCompetitorInfo())->values()
            : collect();
        $providers = Provider::orderBy('name')->get(['id', 'name']);
        $plans = Plan::query()
            ->whereIn('provider_id', $providers->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'provider_id', 'name', 'title', 'slug', 'actual_price', 'price', 'billing_cycle']);
        $plansById = $plans->keyBy('id');
        $providerIdsByName = $providers->mapWithKeys(function ($provider) {
            return [strtolower(trim($provider->name)) => (int) $provider->id];
        });
        $quotationPlans = is_array($quotation->plans) ? $quotation->plans : [];
        foreach ($quotationPlans as &$quotationPlan) {
            if (!is_array($quotationPlan)) {
                continue;
            }

            $planId = (int) ($quotationPlan['plan_id'] ?? $quotationPlan['id'] ?? 0);
            $providerId = (int) ($quotationPlan['provider_id'] ?? 0);
            $providerName = strtolower(trim((string) ($quotationPlan['provider_name'] ?? '')));
            $namedProviderId = $providerName !== '' ? (int) ($providerIdsByName[$providerName] ?? 0) : 0;
            if ($namedProviderId) {
                $providerId = $namedProviderId;
            }

            $planName = trim((string) ($quotationPlan['plan_name'] ?? ''));
            if ($planName === '') {
                $planName = trim((string) ($quotationPlan['name'] ?? ''));
            }
            $plan = $planId ? $plansById->get($planId) : null;
            if (!$plan && $planName !== '' && $providerId) {
                $plan = $plans->first(function ($candidate) use ($planName, $providerId) {
                    $candidateName = trim((string) ($candidate->name ?: $candidate->title));
                    return (int) $candidate->provider_id === $providerId
                        && strtolower($candidateName) === strtolower($planName);
                });
            }

            if ($plan) {
                $quotationPlan['plan_id'] = (int) $plan->id;
                $quotationPlan['provider_id'] = (int) $plan->provider_id;
                $quotationPlan['plan_name'] = $quotationPlan['plan_name'] ?? ($plan->name ?: $plan->title);
            } elseif ($providerId) {
                $quotationPlan['provider_id'] = $providerId;
            }
        }
        unset($quotationPlan);
        $quotation->plans = $quotationPlans;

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

        $validity = $this->quotationValidityFormState($quotation);

        return view('superadmin.crm.quotations.create', compact('leads', 'lead', 'services', 'providers', 'providerPlans', 'quotation', 'currentServices', 'orderServices', 'domainPlans', 'activeOrderDomains', 'validity'));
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

    /**
     * Public invoice PDF (no login) — opens inline in browser/Next.js like quotation serve.
     * Also used by /invoice/download (public).
     */
    public function serveInvoicePdf(Quotation $quotation)
    {
        request()->merge([
            'type' => request()->input('type', request()->input('invoice_type', 'tax')),
            'payment_status' => request()->input('payment_status', $quotation->payment_status ?? 'pending'),
            // Always open (not force-download) unless caller sends download=1
            'inline' => request()->boolean('download') ? 0 : 1,
        ]);

        $file = $this->invoiceFile($quotation);
        if (is_array($file) && !empty($file['error'])) {
            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $file['error'],
                ], 422);
            }

            return response($file['error'], 422, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return $file;
    }

    public function downloadInvoice(Quotation $quotation)
    {
        return $this->serveInvoicePdf($quotation);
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
        $this->repairStolenQuotationAssignees();
        $tab = $request->get('tab', 'all');
        $status = $request->get('status');

        $query = Quotation::query()->latest();

        // Own / team scope (SE / Sales Manager) or explicit employee filter (Admin)
        if (!$this->applyAssigneeListScope($query, $request)
            && ($request->filled('assigned_to') || $request->filled('employee'))) {
            $assigned = trim((string) ($request->input('assigned_to') ?: $request->input('employee')));
            $employee = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
            if ($employee) {
                $query->forEmployee($employee);
            } else {
                $query->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
            }
        }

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

        // tab=discount with no status → All Requests (pending + approved + rejected)
        if ($tab === 'discount' && ($status === null || $status === '')) {
            $status = 'all';
        }

        if ($tab === 'discount' && (!$status || $status === 'all')) {
            $query->whereIn('discount_status', ['pending', 'approved', 'rejected']);
        }

        if ($status && $status !== 'all') {
            if ($tab === 'discount') {
                $query->where('discount_status', $status);
            } else {
                // All / Customer Status tabs: quotation customer status
                // (Shared / Not shared / Approved / Rejected) — not invoice_status.
                $this->applyQuotationCustomerStatusFilter($query, $status);
            }
        }

        $quotations = $query->paginate(10)->withQueryString();
        Quotation::attachVersions($quotations->getCollection());

        $countBase = Quotation::query();
        $this->applyAssigneeListScope($countBase, $request);

        $statusCounts = [
            'pending' => (clone $countBase)->where('discount_status', 'pending')->count(),
            'approved' => (clone $countBase)->where('discount_status', 'approved')->count(),
            'rejected' => (clone $countBase)->where('discount_status', 'rejected')->count(),
            'all' => $tab === 'discount'
                ? (clone $countBase)->whereIn('discount_status', ['pending', 'approved', 'rejected'])->count()
                : (clone $countBase)->count(),
        ];

        if ($tab === 'email') {
            $sent = (clone $countBase)->whereNotNull('sent_at');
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
            $renewal = $plan['next_renewal'] ?? $plan['renewal_date'] ?? ($order->renewal_date ?? null);
            try {
                $renewal = $renewal ? Carbon::parse($renewal)->toDateString() : null;
            } catch (\Throwable $e) {
                $renewal = null;
            }
            $items[] = [
                'name' => $plan['plan_name'] ?? $plan['name'] ?? ($order->plan_name ?: 'Plan'),
                'description' => ($plan['quote_period'] ?? $order->period ?? '')
                    . ($renewal ? ' · Renews ' . Carbon::parse($renewal)->format('d-m-Y') : ''),
                'domain' => $order->domain_name ?: '',
                'renewal_date' => $renewal,
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => round($unit * $qty, 2),
            ];
        }
        if ($items === []) {
            $renewal = null;
            try {
                $renewal = !empty($order->renewal_date)
                    ? Carbon::parse($order->renewal_date)->toDateString()
                    : null;
            } catch (\Throwable $e) {
                $renewal = null;
            }
            $items[] = [
                'name' => $order->plan_name ?: 'CRM plan',
                'description' => $order->period ?: '',
                'domain' => $order->domain_name ?: '',
                'renewal_date' => $renewal,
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
        $wasActive = (int) $quotation->order_id > 0;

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
            if (!$wasActive) {
                $this->notifyDealAssignee(
                    $quotation->fresh(),
                    'deal_activated',
                    'Deal activated',
                    'Your deal ' . ($quotation->quotation_no ?: ('#' . $quotation->id)) . ' for '
                        . ($quotation->company_name ?: 'the company') . ' is now active'
                        . ($byQuote->order_no ? (' (Order ' . $byQuote->order_no . ').') : '.')
                );
            }

            return ['id' => (int) $byQuote->id, 'order_no' => (string) $byQuote->order_no];
        }

        $order = $this->createCrmOrderFromDeal($quotation, Carbon::parse($startDate ?: now())->startOfDay(), $billingCycle);
        $this->copyDealPoToOrder($quotation, (int) $order['id']);
        $this->activateCrmOrder((int) $order['id'], $quotation);
        $quotation->update([
            'order_id' => $order['id'],
            'crm_order_no' => $order['order_no'],
        ]);
        if (!$wasActive) {
            $this->notifyDealAssignee(
                $quotation->fresh(),
                'deal_activated',
                'Deal activated',
                'Your deal ' . ($quotation->quotation_no ?: ('#' . $quotation->id)) . ' for '
                    . ($quotation->company_name ?: 'the company') . ' is now active'
                    . (!empty($order['order_no']) ? (' (Order ' . $order['order_no'] . ').') : '.')
            );
        }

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
        $leads = $this->quotationLeadsQuery()
            ->with(['contacts:id,lead_id,name,email,mobile,designation'])
            ->orderBy('company_name')
            ->get([
            'id', 'company_name', 'name', 'salutation', 'email', 'gstin', 'designation', 'mobile', 'mobile_code',
            'mailing_address', 'city', 'state', 'pincode', 'country',
            'domain', 'domain_type', 'domain_rate', 'sac', 'domain_start', 'domain_end',
            'assigned_to',
        ]);

        $lead = null;
        $services = collect();

        if ($request->filled('lead_id') || $request->filled('email') || $request->filled('mobile')) {
            $lead = $this->resolveQuotationLead($request);
            if ($lead) {
                $lead->loadMissing('services.plan', 'services.provider');
                $services = $lead->services
                    ->reject(fn ($s) => $s->isCompetitorInfo())
                    ->filter(function ($s) {
                        $hasIds = (int) ($s->plan_id ?: 0) > 0 || (int) ($s->provider_id ?: 0) > 0;
                        $hasNames = trim((string) ($s->plan_name ?? $s->getAttributes()['plan'] ?? '')) !== ''
                            || trim((string) ($s->provider_name ?? $s->getAttributes()['provider'] ?? '')) !== '';

                        return $hasIds || $hasNames;
                    })
                    ->values();
            }
        }

        $providers = Provider::orderBy('name')->get(['id', 'name']);

        $plans = Plan::query()
            ->whereIn('provider_id', $providers->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'provider_id', 'name', 'title', 'slug', 'actual_price', 'price', 'billing_cycle']);

        $providerPlans = $plans
            ->groupBy('provider_id')
            ->map(function ($group) {
                return $group->map(function ($plan) {
                    $rate = $plan->actual_price > 0 ? $plan->actual_price : ($plan->price > 0 ? $plan->price : 0);
                    $id = (int) $plan->id;
                    $billingCycle = trim((string) ($plan->billing_cycle ?: 'yearly'));

                    return [
                        'id' => $id,
                        'plan_id' => $id,
                        'provider_id' => (int) $plan->provider_id,
                        'name' => $plan->name ?: $plan->title,
                        'sku' => $plan->slug,
                        'slug' => $plan->slug,
                        'actual_price' => (float) $plan->actual_price,
                        'rate' => (float) $rate,
                        'billing_cycle' => $billingCycle,
                        'quote_period' => $this->canonicalPeriod($billingCycle),
                    ];
                })->values();
            })
            ->toArray();

        $quotation = null;
        $currentServices = $this->currentServicesFor($lead);
        $orderServices = $this->activeOrderServices($lead);
        $domainPlans = $this->domainPlanUsage($lead);
        $activeOrderDomains = $this->activeOrderDomains();

        $validity = $this->quotationValidityFormState();

        return compact('leads', 'lead', 'services', 'providers', 'providerPlans', 'quotation', 'currentServices', 'orderServices', 'domainPlans', 'activeOrderDomains', 'validity');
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
        $domain = explode('?', $domain)[0];
        $domain = explode(':', $domain)[0];

        return trim($domain, " \t\n\r\0\x0B.");
    }

    /** Hostname with TLD (.com, .in, .co.in, …). Rejects bare names like "spm". */
    protected function isValidDomainFormat(?string $domain): bool
    {
        $domain = $this->plainDomain($domain);
        if ($domain === '') {
            return false;
        }

        return (bool) preg_match(
            '/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
            $domain
        );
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
        if ($domain === '') {
            throw ValidationException::withMessages([
                'domain_name' => 'Domain is required.',
            ]);
        }
        if (!$this->isValidDomainFormat($domain)) {
            throw ValidationException::withMessages([
                'domain_name' => 'Enter a valid domain (example.com / example.in).',
            ]);
        }

        if (in_array($domain, $this->activeOrderDomains(), true)) {
            throw ValidationException::withMessages([
                'domain_name' => $domain . ' is already used by an active CRM order.',
            ]);
        }
    }

    /** Externally registered domains cannot be saved as Need new domain. */
    protected function rejectExternallyRegisteredAsNewDomain(Request $request): void
    {
        if (strtolower(trim((string) $request->input('domain_type'))) !== 'new') {
            return;
        }

        $domain = $this->plainDomain($request->input('domain_name'));
        if ($domain === '' || !$this->isValidDomainFormat($domain)) {
            return;
        }

        try {
            $checkReq = Request::create('/', 'GET', [
                'domain' => $domain,
                'lead_id' => $request->input('lead_id'),
                'ignore_id' => $request->input('lead_id'),
            ]);
            $payload = app(LeadsController::class)->checkDomain($checkReq)->getData(true);
        } catch (\Throwable $e) {
            return;
        }

        if (!empty($payload['available']) || empty($payload['registered'])) {
            return;
        }

        throw ValidationException::withMessages([
            'domain_type' => 'This domain is already registered externally, so Need new domain cannot be selected. Use Already have domain.',
        ]);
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
        $base = $this->quotationLeadsQuery()->with($with);

        if ($request->filled('lead_id')) {
            return (clone $base)->find($request->lead_id);
        }

        $email = strtolower(trim((string) $request->input('email', '')));
        if ($email !== '') {
            $lead = (clone $base)->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($lead) {
                return $lead;
            }

            return (clone $base)
                ->whereHas('contacts', function ($q) use ($email) {
                    $q->whereRaw('LOWER(email) = ?', [$email]);
                })
                ->first();
        }

        $mobile = preg_replace('/\D+/', '', (string) $request->input('mobile', ''));
        if ($mobile !== '') {
            $lead = (clone $base)
                ->whereRaw("regexp_replace(COALESCE(mobile, ''), '[^0-9]', '', 'g') = ?", [$mobile])
                ->first();
            if ($lead) {
                return $lead;
            }

            return (clone $base)
                ->whereHas('contacts', function ($q) use ($mobile) {
                    $q->whereRaw("regexp_replace(COALESCE(mobile, ''), '[^0-9]', '', 'g') = ?", [$mobile]);
                })
                ->first();
        }

        return null;
    }

    /**
     * Leads available on quotation create — own leads for SE; all for admin/manager.
     */
    protected function quotationLeadsQuery()
    {
        $query = Lead::query();
        $user = $this->currentCrmUser();
        if ($user instanceof CrmUser && !$this->quotationUserSeesAll($user)) {
            $query->forEmployee($user);
        }

        return $query;
    }

    protected function quotationUserSeesAll(?CrmUser $user = null): bool
    {
        $user = $user ?: $this->currentCrmUser();
        if (!$user) {
            return false;
        }

        if (method_exists($this, 'crmSeesAll')) {
            return (bool) $this->crmSeesAll($user);
        }

        return \App\Support\CrmPermissions::seesAllRecords($user);
    }

    protected function storeQuotation(Request $request): Quotation
    {
        $this->normalizeQuotationRequest($request);
        $this->normalizePlanQuotePeriods($request);
        $request->validate($this->quotationRules(), [
            'domain_name.required' => 'Domain is required.',
            'domain_name.regex' => 'Enter a valid domain (example.com / example.in).',
            'domain_type.required' => 'Domain is required.',
            'gstin.regex' => 'Enter a valid GSTIN.',
            'gstin.size' => 'GSTIN must be 15 characters.',
        ]);

        $this->checkPlans($request->input('plans', []));
        $this->assertDiscountAllowed($request, null);

        $lead = $request->filled('lead_id')
            ? $this->quotationLeadsQuery()->find($request->lead_id)
            : null;
        if ($request->filled('lead_id') && !$lead) {
            throw ValidationException::withMessages([
                'lead_id' => 'You can only create a quotation for your own leads.',
            ]);
        }
        $lead = $this->claimLeadForQuotationCreator($lead);
        $this->rejectExternallyRegisteredAsNewDomain($request);
        $this->rejectDomainForNewQuote($request);
        $this->rejectSamePlanOnDomain($request, $lead);
        $payload = $this->quotationPayload($request, $lead);
        $plans = $payload['plans'];
        $validity = $this->quotationValidityFromRequest($request, Carbon::today());

        $quotation = Quotation::create($payload + $validity + [
            'quotation_no' => 'TMP',
            'discount_status' => 'within_limit',
            'invoice_status' => 'pending',
        ]);

        $this->applyQuotationNumber($quotation, $plans);
        $this->stampQuotationCreator($quotation);

        if ($lead) {
            $leadPatch = ['lead_status' => 'Quote Send'];
            // Persist GSTIN / company / address onto lead when GSTIN was missing
            $gstin = strtoupper(preg_replace('/\s+/', '', (string) ($payload['gstin'] ?? '')));
            $leadHadNoGstin = trim((string) ($lead->gstin ?? '')) === '';
            if ($gstin !== '' && $leadHadNoGstin) {
                $leadPatch['gstin'] = $gstin;
                $company = trim((string) ($payload['company_name'] ?? ''));
                if ($company !== '') {
                    $leadPatch['company_name'] = $company;
                }
                foreach (['mailing_address', 'city', 'state', 'pincode', 'country'] as $addrKey) {
                    $val = trim((string) ($payload[$addrKey] ?? ''));
                    if ($val !== '') {
                        $leadPatch[$addrKey] = $val;
                    }
                }
            }
            $lead->update($leadPatch);
            $this->syncLeadPlansFromQuotation($lead, $plans, $payload['deal_type']);
        }

        return $quotation;
    }

    /**
     * Validity days + expiry date for save.
     * Allowed users may send validity_days and/or valid_date (expiry_date alias); validity_days wins.
     * Others get the Settings default (new quote) or keep the current values (edit).
     */
    protected function quotationValidityFromRequest(Request $request, Carbon $baseDate, ?Quotation $existing = null): array
    {
        $this->ensureQuotationColumn('validity_days', 'integer NULL');

        $canEdit = $this->canEditQuotationValidity();
        $expiry = trim((string) ($request->input('valid_date') ?: $request->input('expiry_date', '')));
        $days = trim((string) $request->input('validity_days', ''));

        if ($canEdit && $days !== '') {
            $max = Quotation::MAX_VALIDITY_DAYS;
            if (!ctype_digit($days) || (int) $days < 1 || (int) $days > $max) {
                throw ValidationException::withMessages([
                    'validity_days' => "Validity must be between 1 and {$max} days.",
                ]);
            }

            return [
                'validity_days' => (int) $days,
                'valid_date' => $baseDate->copy()->addDays((int) $days)->toDateString(),
            ];
        }

        if ($canEdit && $expiry !== '') {
            try {
                $expiryDate = Carbon::parse($expiry)->startOfDay();
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['valid_date' => 'Enter a valid expiry date.']);
            }
            if ($expiryDate->lt($baseDate)) {
                throw ValidationException::withMessages([
                    'valid_date' => 'Expiry date cannot be before the quotation date (' . $baseDate->format('d-m-Y') . ').',
                ]);
            }

            return [
                'validity_days' => (int) $baseDate->diffInDays($expiryDate),
                'valid_date' => $expiryDate->toDateString(),
            ];
        }

        if ($existing && $existing->valid_date) {
            return [];
        }

        $default = Quotation::defaultValidityDays();

        return [
            'validity_days' => $default,
            'valid_date' => $baseDate->copy()->addDays($default)->toDateString(),
        ];
    }

    /** Defaults for the quotation form / create API. */
    protected function quotationValidityFormState(?Quotation $quotation = null): array
    {
        $default = Quotation::defaultValidityDays();
        // Editing a shared quote saves a new version dated today.
        $inPlace = $quotation && $quotation->created_at && !$this->quotationWasShared($quotation);
        $baseDate = $inPlace ? $quotation->created_at->copy()->startOfDay() : Carbon::today();
        $days = $quotation ? ($quotation->validityDays() ?: $default) : $default;
        $expiry = $inPlace && $quotation->valid_date
            ? $quotation->valid_date->copy()
            : $baseDate->copy()->addDays($days);

        return [
            'default_validity_days' => $default,
            'validity_days' => $days,
            'valid_date' => $expiry->toDateString(),
            'quotation_date' => $baseDate->toDateString(),
            'can_edit_validity' => $this->canEditQuotationValidity(),
        ];
    }

    /** Admin / Super Admin, or role granted "Change Quotation Validity". */
    protected function canEditQuotationValidity(): bool
    {
        if (\App\Support\CrmPermissions::isPanelSuperAdmin()) {
            return true;
        }

        $user = $this->currentCrmUser();
        if (!$user) {
            return false;
        }
        if (\App\Support\CrmPermissions::isAdminRole($user->role ?? null)) {
            return true;
        }

        return \App\Support\CrmPermissions::allows($user, 'quotation_validity', 'add')
            || \App\Support\CrmPermissions::allows($user, 'quotation_validity', 'edit');
    }

    protected function normalizeQuotationRequest(Request $request): void
    {
        if ($request->exists('gstin')) {
            $request->merge([
                'gstin' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin'))),
            ]);
        }
        if ($request->exists('domain_name')) {
            $request->merge([
                'domain_name' => $this->plainDomain($request->input('domain_name')) ?: null,
            ]);
        }
    }

    protected function normalizePlanQuotePeriods(Request $request): void
    {
        $plans = $request->input('plans');
        if (!is_array($plans)) {
            return;
        }

        $planIds = collect($plans)
            ->map(fn ($plan) => is_array($plan) ? (int) ($plan['plan_id'] ?? $plan['id'] ?? 0) : 0)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        $billingCycles = $planIds->isNotEmpty()
            ? Plan::query()->whereIn('id', $planIds)->pluck('billing_cycle', 'id')
            : collect();

        foreach ($plans as $index => $plan) {
            if (!is_array($plan)) {
                continue;
            }

            $period = trim((string) ($plan['quote_period'] ?? ''));
            if ($period === '') {
                $planId = (int) ($plan['plan_id'] ?? $plan['id'] ?? 0);
                $period = (string) ($billingCycles->get($planId) ?: 'Yearly');
            }
            $plan['quote_period'] = $this->canonicalPeriod($period);
            $plans[$index] = $plan;
        }

        $request->merge(['plans' => $plans]);
    }

    protected function quotationRules(): array
    {
        $domainNameRules = [
            $this->isNewQuotationRequest() ? 'required' : 'nullable',
            'string',
            'max:255',
            'regex:/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
        ];

        return [
            'deal_type' => 'nullable|in:' . implode(',', array_keys(Quotation::DEAL_TYPES)),
            'order_type' => 'nullable|in:' . implode(',', array_keys(Quotation::DEAL_TYPES)),
            'company_name' => 'required|string|max:255',
            'gstin' => ['required', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/'],
            'name' => 'required|string|max:255',
            'salutation' => 'required|in:Mr,Mrs,Ms',
            'mobile' => 'nullable|regex:/^[0-9]{6,15}$/',
            'mobile_code' => 'nullable|string|max:8',
            'designation' => 'nullable|string|max:255',
            'email' => 'required|email',
            'discount' => 'required|numeric|min:0|max:100',
            'domain_type' => [$this->isNewQuotationRequest() ? 'required' : 'nullable', 'in:existing,new'],
            'domain_name' => $domainNameRules,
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
            'domain_name.regex' => 'Enter a valid domain (example.com / example.in).',
            'domain_type.required' => 'Domain is required.',
            'gstin.regex' => 'Enter a valid GSTIN.',
            'gstin.size' => 'GSTIN must be 15 characters.',
        ]);

        $this->checkPlans($request->input('plans', []));

        if ($request->filled('lead_id')) {
            $lead = $this->quotationLeadsQuery()->find($request->lead_id);
            if (!$lead) {
                return ['error' => 'You can only use your own leads on a quotation.'];
            }
        } else {
            $lead = $quotation->lead;
        }
        $lead = $this->claimLeadForQuotationCreator($lead);
        $this->rejectExternallyRegisteredAsNewDomain($request);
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
            // Keep previous version's assignee (do not stamp current lead owner)
            $prevAssignee = trim((string) ($quotation->assigned_to ?? ''));
            $payload['quotation_no'] = 'TMP-' . uniqid();
            $payload = $this->quotationValidityFromRequest($request, Carbon::today()) + $payload;
            $payload['discount_status'] = 'within_limit';
            $payload['invoice_status'] = 'pending';
            $payload['quotation_status'] = 'not_shared';
            $payload['sent_at'] = null;
            if ($prevAssignee !== '') {
                $payload['assigned_to'] = $prevAssignee;
            }
            $quotation = Quotation::create($payload);
            $this->applyQuotationNumber($quotation, $plans, $sourceNo);
            $this->stampQuotationCreator($quotation);
            $this->syncLeadPlansFromQuotation($lead, $plans, $payload['deal_type']);

            return [
                'quotation' => $quotation->fresh(),
                'message' => 'New quotation saved. Previous shared quotation is kept.',
            ];
        }

        $this->assertDiscountAllowed($request, $quotation);
        $payload['discount_status'] = $this->discountStatusForSave($request, $quotation);
        $quoteDate = Carbon::parse($quotation->created_at ?: now())->startOfDay();
        $payload = $this->quotationValidityFromRequest($request, $quoteDate, $quotation) + $payload;
        // Never move quote ownership on edit / lead reassignment
        unset($payload['assigned_to']);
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

        // Always keep the URL / API target quote — never swap in a different sibling
        // (old bug: opening #136 with approved sibling #131 showed TCCPLQ00131A instead).
        if ($approvedRows->contains(fn ($row) => (int) $row->id === (int) $quotation->id)) {
            $displayQuotes = collect([
                $approvedRows->first(fn ($row) => (int) $row->id === (int) $quotation->id),
            ]);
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

    /**
     * Filter by customer quotation status (same labels as list badges).
     * Accepts: not_shared|pending, shared|sent, approved, rejected.
     */
    protected function applyQuotationCustomerStatusFilter($query, string $status): void
    {
        $key = match (strtolower(trim($status))) {
            'pending', 'not_shared', 'notshared', 'draft', 'new' => 'not_shared',
            'shared', 'sent', 'emailed' => 'shared',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => null,
        };

        if ($key === null) {
            return;
        }

        if ($key === 'approved' || $key === 'rejected') {
            $query->where(function ($q) use ($key) {
                $q->whereRaw('LOWER(TRIM(COALESCE(quotation_status, \'\'))) = ?', [$key])
                    ->orWhere(function ($q2) use ($key) {
                        $q2->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) NOT IN ('approved', 'rejected', 'shared', 'not_shared')")
                            ->whereRaw('LOWER(TRIM(COALESCE(invoice_status, \'\'))) = ?', [$key]);
                    });
            });

            return;
        }

        if ($key === 'shared') {
            $query->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) NOT IN ('approved', 'rejected')")
                ->where(function ($q) {
                    $q->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) = 'shared'")
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('sent_at')
                                ->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) NOT IN ('not_shared')");
                        });
                });

            return;
        }

        // not_shared
        $query->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) NOT IN ('approved', 'rejected', 'shared')")
            ->whereRaw("LOWER(TRIM(COALESCE(invoice_status, ''))) NOT IN ('approved', 'rejected')")
            ->where(function ($q) {
                $q->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) = 'not_shared'")
                    ->orWhere(function ($q2) {
                        $q2->whereNull('sent_at')
                            ->where(function ($q3) {
                                $q3->whereNull('quotation_status')
                                    ->orWhereRaw("TRIM(COALESCE(quotation_status, '')) = ''")
                                    ->orWhereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) IN ('pending', 'draft', 'new')");
                            });
                    });
            });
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
        // CRM deals stay viewable on the public invoice link
        if (!$quotation->isCrmDeal() && !$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }

        $type = $this->normalizeInvoiceDocType(
            request()->input('type', request()->input('invoice_type', 'tax'))
        );
        $paymentStatus = $this->normalizeInvoicePaymentStatus(
            request()->input('payment_status', $quotation->payment_status ?? 'pending')
        );

        return $this->invoiceViewData($quotation, false, [
            'type' => $type,
            'payment_status' => $paymentStatus,
        ]);
    }

    protected function invoiceFile(Quotation $quotation)
    {
        if (!$quotation->isCrmDeal() && !$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }

        $type = $this->normalizeInvoiceDocType(
            request()->input('type', request()->input('invoice_type', 'tax'))
        );
        $paymentStatus = $this->normalizeInvoicePaymentStatus(
            request()->input('payment_status', $quotation->payment_status ?? 'pending')
        );
        $data = $this->invoiceViewData($quotation, true, [
            'type' => $type,
            'payment_status' => $paymentStatus,
        ]);
        $html = view('superadmin.crm.quotations.invoice', $data)->render();
        $binary = $this->htmlToPdf($html);
        $slug = $type === 'proforma' ? 'proforma' : 'tax-invoice';
        $name = $slug . '-' . preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: (string) $quotation->id) . '.pdf';

        if ($binary) {
            // Default: open in browser (public Next.js). attachment only when inline=0 / download=1
            $inline = request()->boolean('inline', true) && !request()->boolean('download');
            $disposition = $inline ? 'inline' : 'attachment';

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition . '; filename="' . $name . '"',
                'Cache-Control' => 'private, max-age=0, must-revalidate',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // PDF engine failed — still show HTML inline (do not force .html download)
        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="' . str_replace('.pdf', '.html', $name) . '"',
        ]);
    }

    protected function sendInvoiceMail(Request $request)
    {
        $this->prepareMailAddressInput($request);
        $request->validate([
            'quotation_id' => 'required|integer',
            'emails' => 'required',
            'cc' => 'nullable',
            'type' => 'nullable|string',
            'invoice_type' => 'nullable|string',
            'payment_status' => 'nullable|string',
        ]);

        $quotation = Quotation::find($request->quotation_id);
        if (!$quotation) {
            return ['error' => 'Quotation not found.'];
        }
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice can be sent after the quotation is approved.'];
        }

        $invoiceType = $this->normalizeInvoiceDocType(
            $request->input('type', $request->input('invoice_type', 'tax'))
        );
        $paymentStatus = $this->normalizeInvoicePaymentStatus(
            $request->input('payment_status', 'pending')
        );

        $emails = $this->parseMailAddresses($request->emails);
        $ccEmails = $this->parseMailAddresses($request->cc)
            ->reject(fn ($email) => $emails->contains($email))
            ->values();
        if ($emails->isEmpty()) {
            return ['error' => 'Enter at least one valid email address.'];
        }

        if ($this->canDeliverAfterResponse()) {
            $senderEmail = $this->currentSenderEmail($quotation);
            $label = ($invoiceType === 'proforma' ? 'Proforma invoice' : 'Tax invoice') . ' for ' . ($quotation->quotation_no ?: '#' . $quotation->id);
            app()->terminating(function () use ($quotation, $emails, $ccEmails, $invoiceType, $paymentStatus, $senderEmail, $label) {
                ignore_user_abort(true);
                try {
                    $result = $this->deliverInvoiceMail($quotation, $emails, $ccEmails, $invoiceType, $paymentStatus);
                } catch (\Throwable $e) {
                    Log::error('Invoice background send failed', ['quotation_id' => $quotation->id, 'error' => $e->getMessage()]);
                    $result = ['error' => 'Could not send invoice email. ' . $e->getMessage()];
                }
                $this->notifySenderOfDelivery($senderEmail, $label, $result, $quotation);
            });

            return ['message' => $label . ' is being sent to ' . $emails->count() . ' address' . ($emails->count() === 1 ? '' : 'es')
                . ($ccEmails->isNotEmpty() ? ' (CC ' . $ccEmails->count() . ')' : '')
                . '. You will get a notification once it is delivered.', 'queued' => true];
        }

        return $this->deliverInvoiceMail($quotation, $emails, $ccEmails, $invoiceType, $paymentStatus);
    }

    /** Build invoice PDF + send over SMTP + mark sent. */
    protected function deliverInvoiceMail(Quotation $quotation, $emails, $ccEmails, string $invoiceType, string $paymentStatus): array
    {
        try {
            $viewData = $this->invoiceViewData($quotation, true, [
                'type' => $invoiceType,
                'payment_status' => $paymentStatus,
            ]);
            $html = view('superadmin.crm.quotations.invoice', $viewData)->render();
            $pdfBinary = $this->htmlToPdf($html);
        } catch (\Throwable $e) {
            Log::error('Invoice email failed before send', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return ['error' => 'Could not send invoice email. ' . $e->getMessage()];
        }
        $docTitle = (string) ($viewData['docTitle'] ?? 'Tax Invoice');
        $slug = $invoiceType === 'proforma' ? 'proforma' : 'tax-invoice';
        $pdfName = $slug . '-' . preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: (string) $quotation->id) . '.pdf';
        $invoiceNo = $viewData['invoiceNo'];
        $mailData = $viewData['data'];

        // Large company brochure over SMTP often exceeds nginx 60s → 504. Link only when too big.
        $profilePath = $this->brochurePath();
        $profileBytes = ($profilePath && is_file($profilePath)) ? (int) @filesize($profilePath) : 0;
        $smtpAttachMax = 3 * 1024 * 1024;
        $this->configureCrmSmtp($profileBytes > 0 && $profileBytes <= $smtpAttachMax && $profileBytes > 2 * 1024 * 1024);

        $batch = $this->dispatchInvoiceMails(
            $quotation,
            $emails,
            $ccEmails,
            $invoiceNo,
            $docTitle,
            $paymentStatus,
            $mailData,
            $pdfBinary,
            $pdfName
        );
        $failed = $batch['failed'];
        $lastError = $batch['last_error'];
        $sentOk = $batch['sent_ok'];
        $ccAttached = $batch['cc_attached'];
        $profileAttached = $batch['profile_attached'];

        // Retry once on timeout via 465/ssl (common when outbound 587 is blocked).
        if ($sentOk === [] && $this->isSmtpTimeoutMessage($lastError)) {
            $this->configureCrmSmtp(false, true);
            $batch = $this->dispatchInvoiceMails(
                $quotation,
                $emails,
                $ccEmails,
                $invoiceNo,
                $docTitle,
                $paymentStatus,
                $mailData,
                $pdfBinary,
                $pdfName
            );
            $failed = $batch['failed'];
            $lastError = $batch['last_error'];
            $sentOk = $batch['sent_ok'];
            $ccAttached = $batch['cc_attached'];
            $profileAttached = $batch['profile_attached'];
        }

        if ($sentOk !== []) {
            $this->markInvoiceMailSent($quotation, $sentOk, $ccEmails, $ccAttached, $invoiceType, $paymentStatus);
        }

        if (count($failed) === $emails->count()) {
            $hint = $lastError ?: 'Check mail settings.';
            if ($this->isSmtpTimeoutMessage($hint)) {
                $hint = 'SMTP timed out connecting to ' . (string) config('mail.mailers.smtp.host')
                    . ':' . (string) config('mail.mailers.smtp.port')
                    . '. Open outbound 587/465 on the server, or set MAIL_HOST to a reachable relay.';
            }

            return ['error' => 'Could not send invoice email. ' . $hint];
        }

        $sent = count($sentOk);

        $msg = $docTitle . ' emailed to ' . $sent . ' address' . ($sent === 1 ? '' : 'es')
            . ' (payment: ' . ucfirst($paymentStatus) . ')';
        if ($failed !== []) {
            $msg .= ' (' . count($failed) . ' failed)';
        }
        if ($ccAttached) {
            $msg .= ', CC ' . $ccEmails->count();
        }
        if ($profileAttached) {
            $msg .= ', company profile attached';
        } elseif ($profileBytes > $smtpAttachMax) {
            $msg .= ' (company profile linked in email — file too large to attach)';
        } elseif ($profilePath) {
            $msg .= ' (company profile not attached — check laravel.log)';
        }

        return [
            'message' => $msg . '.',
            'company_profile_attached' => $profileAttached,
            'invoice_type' => $invoiceType,
            'payment_status' => $paymentStatus,
            'doc_title' => $docTitle,
            'invoice_no' => $invoiceNo,
        ];
    }

    /** tax | proforma */
    protected function normalizeInvoiceDocType(?string $type): string
    {
        $raw = strtolower(trim((string) $type));
        $raw = str_replace([' ', '-', '_'], '', $raw);

        return match ($raw) {
            'proforma', 'proformainvoice', 'pi', 'proforma_invoice' => 'proforma',
            default => 'tax',
        };
    }

    /** pending | paid | refunded — default pending */
    protected function normalizeInvoicePaymentStatus(?string $status): string
    {
        $raw = strtolower(trim((string) $status));
        $raw = str_replace(['-', ' '], '_', $raw);

        if (in_array($raw, ['refunded', 'refund'], true) || str_starts_with($raw, 'refund')) {
            return 'refunded';
        }

        return in_array($raw, ['paid', 'success', 'completed'], true) ? 'paid' : 'pending';
    }

    protected function paymentStatusLabel(?string $status): string
    {
        return match ($this->normalizeInvoicePaymentStatus($status)) {
            'paid' => 'Paid',
            'refunded' => 'Refunded',
            default => 'Pending',
        };
    }

    /** Notify SE (assignee) and their Sales Manager about deal updates. */
    protected function notifyDealAssignee(
        Quotation $quotation,
        string $type,
        string $title,
        string $message
    ): void {
        $link = null;
        try {
            $link = route('crm.deals.view', $quotation);
        } catch (\Throwable $e) {
            $link = '/crm/deals/' . $quotation->id;
        }

        $recipientIds = [];
        $assignee = $this->resolveQuotationAssigneeUser($quotation);
        if ($assignee) {
            $recipientIds[(int) $assignee->id] = true;

            $managerName = trim((string) ($assignee->manager ?? ''));
            if ($managerName !== '') {
                $manager = CrmUser::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($managerName)])
                    ->first();
                if ($manager && (int) $manager->id !== (int) $assignee->id) {
                    $recipientIds[(int) $manager->id] = true;
                }
            }
        }

        foreach (array_keys($recipientIds) as $userId) {
            $this->pushCrmNotification(
                (int) $userId,
                $title,
                $message,
                $type,
                $link,
                'deal',
                (int) $quotation->id
            );
        }
    }

    protected function resolveQuotationAssigneeUser(Quotation $quotation): ?CrmUser
    {
        $raw = trim((string) ($quotation->assigned_to ?? ''));
        if ($raw === '') {
            $raw = trim((string) (optional($quotation->lead)->assigned_to ?? ''));
        }
        if ($raw === '') {
            return null;
        }

        if (ctype_digit($raw)) {
            return CrmUser::query()->find((int) $raw);
        }

        return CrmUser::query()
            ->where(function ($q) use ($raw) {
                $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($raw)])
                    ->orWhereRaw('LOWER(TRIM(email)) = ?', [strtolower($raw)]);
            })
            ->first();
    }

    protected function amountInIndianWords(float $amount): string
    {
        $amountInPaise = (int) round(abs($amount) * 100);
        $rupees = intdiv($amountInPaise, 100);
        $paise = $amountInPaise % 100;
        $words = $rupees > 0 ? $this->indianIntegerToWords($rupees) : '';

        if ($paise > 0) {
            $paiseWords = $this->indianIntegerToWords($paise) . ' paise';
            $words = $words !== '' ? $words . ' and ' . $paiseWords : $paiseWords;
        }
        if ($amount < 0) {
            $words = 'minus ' . $words;
        }

        return 'INR ' . ucwords($words !== '' ? $words : 'zero') . ' Only';
    }

    protected function indianIntegerToWords(int $number): string
    {
        $ones = [
            0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four',
            5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine',
            10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen',
            14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen',
            18 => 'eighteen', 19 => 'nineteen',
        ];
        $tens = [
            2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty',
            6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety',
        ];
        $parts = [];

        foreach ([10000000 => 'crore', 100000 => 'lakh', 1000 => 'thousand'] as $value => $label) {
            if ($number >= $value) {
                $parts[] = $this->indianIntegerToWords(intdiv($number, $value)) . ' ' . $label;
                $number %= $value;
            }
        }

        if ($number >= 100) {
            $parts[] = $ones[intdiv($number, 100)] . ' hundred';
            $number %= 100;
        }
        if ($number >= 20) {
            $parts[] = $tens[intdiv($number, 10)] . ($number % 10 > 0 ? ' ' . $ones[$number % 10] : '');
        } elseif ($number > 0 || $parts === []) {
            $parts[] = $ones[$number];
        }

        return implode(' ', $parts);
    }

    protected function quotationIsApproved(Quotation $quotation): bool
    {
        $quote = strtolower((string) ($quotation->quotation_status ?? ''));
        $invoice = strtolower((string) ($quotation->invoice_status ?? ''));

        return $quote === 'approved'
            || (!in_array($quote, ['rejected', 'shared'], true) && $invoice === 'approved');
    }

    protected function invoiceViewData(Quotation $quotation, bool $forPdf = false, array $options = []): array
    {
        $quotation->loadMissing('lead.services');
        $sheets = $this->buildSheets($quotation);
        $discountAmount = round((float) collect($sheets)->sum('discountAmt'), 2);
        $gstTotal = round((float) collect($sheets)->sum('gstAmt'), 2);
        $grandTotal = round((float) collect($sheets)->sum('grand'), 2);
        $state = strtolower(trim((string) $quotation->state));
        $taxType = ($state === '' || str_contains($state, 'maharashtra') || $state === 'mh') ? 'cgst' : 'igst';
        $logoSrc = \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::logoDataUri();
        $amtWords = $this->amountInIndianWords($grandTotal);

        $invoiceType = $this->normalizeInvoiceDocType($options['type'] ?? 'tax');
        $paymentStatus = $this->normalizeInvoicePaymentStatus(
            $options['payment_status'] ?? ($quotation->payment_status ?? 'pending')
        );
        $docTitle = $invoiceType === 'proforma' ? 'Proforma Invoice' : 'Tax Invoice';
        $prefix = $invoiceType === 'proforma' ? 'PI-' : 'INV-';
        $invoiceNo = $prefix . ($quotation->quotation_no ?: $quotation->id);
        $paymentDueDays = Quotation::paymentDueDays();
        $paymentDueDate = now()->addDays($paymentDueDays)->format('d-m-Y');

        return [
            'quotation' => $quotation,
            'sheets' => $sheets,
            'docTitle' => $docTitle,
            'invoiceType' => $invoiceType,
            'paymentStatus' => $paymentStatus,
            'paymentStatusLabel' => $this->paymentStatusLabel($paymentStatus),
            'invoiceNo' => $invoiceNo,
            'invoiceDate' => now()->format('d-m-Y'),
            'paymentDueDays' => $paymentDueDays,
            'paymentDueDate' => $paymentDueDate,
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
                'paymentDueDays' => $paymentDueDays,
                'paymentDueDate' => $paymentDueDate,
                'grandTotal' => $grandTotal,
                'docTitle' => $docTitle,
                'paymentStatus' => $paymentStatus,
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

        if ($this->canDeliverAfterResponse()) {
            $senderEmail = $this->currentSenderEmail($quotation);
            $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
            app()->terminating(function () use ($quotation, $emails, $ccEmails, $senderEmail, $ref) {
                ignore_user_abort(true);
                try {
                    $result = $this->deliverQuotationMail($quotation, $emails, $ccEmails);
                } catch (\Throwable $e) {
                    Log::error('Quotation background send failed', ['quotation_id' => $quotation->id, 'error' => $e->getMessage()]);
                    $result = ['error' => 'Could not send quotation email. ' . $e->getMessage()];
                }
                $this->notifySenderOfDelivery($senderEmail, 'Quotation ' . $ref, $result, $quotation);
            });

            return ['message' => 'Quotation ' . $ref . ' is being sent to ' . $emails->count() . ' address' . ($emails->count() === 1 ? '' : 'es')
                . ($ccEmails->isNotEmpty() ? ' (CC ' . $ccEmails->count() . ')' : '')
                . '. You will get a notification once it is delivered.', 'queued' => true];
        }

        return $this->deliverQuotationMail($quotation, $emails, $ccEmails);
    }

    /** Build PDF + send over SMTP + save sent status. */
    protected function deliverQuotationMail(Quotation $quotation, $emails, $ccEmails): array
    {
        $sheets = $this->buildSheets($quotation);
        $pdfName = preg_replace('/[^A-Za-z0-9\-]+/', '-', $quotation->quotation_no ?: 'quotation-' . $quotation->id) . '.pdf';
        $pdfBinary = null;
        try {
            $started = microtime(true);
            $pdfHtml = $this->quotationPdfHtml($quotation, $sheets);
            $pdfBinary = $this->htmlToPdf($pdfHtml);
            Log::info('Quotation PDF built for mail', [
                'quotation_id' => $quotation->id,
                'bytes' => $pdfBinary ? strlen($pdfBinary) : 0,
                'ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Quotation PDF skipped for mail', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);
        }

        $profilePath = $this->brochurePath();
        $largeProfile = $profilePath && is_file($profilePath) && ((int) @filesize($profilePath) > 2 * 1024 * 1024);
        // PDF + profile needs more than the default 15s connect/write window.
        $this->configureCrmSmtp($largeProfile || ($pdfBinary && strlen($pdfBinary) > 200000));

        $batch = $this->dispatchQuotationMails($quotation, $emails, $ccEmails, $sheets, $pdfBinary, $pdfName);
        $failed = $batch['failed'];
        $lastError = $batch['last_error'];
        $sentOk = $batch['sent_ok'];
        $ccAttached = $batch['cc_attached'];
        $profileAttached = $batch['profile_attached'];

        // Same as invoice: retry once on timeout via 465/ssl (common when 587 is slow/blocked).
        if ($sentOk === [] && $this->isSmtpTimeoutMessage($lastError)) {
            Log::warning('Quotation SMTP timeout — retrying on 465/ssl', [
                'quotation_id' => $quotation->id,
                'host' => config('mail.mailers.smtp.host'),
                'error' => $lastError,
            ]);
            $this->configureCrmSmtp(false, true);
            $batch = $this->dispatchQuotationMails($quotation, $emails, $ccEmails, $sheets, $pdfBinary, $pdfName);
            $failed = $batch['failed'];
            $lastError = $batch['last_error'];
            $sentOk = $batch['sent_ok'];
            $ccAttached = $batch['cc_attached'];
            $profileAttached = $batch['profile_attached'];
        }

        if ($sentOk === []) {
            $hint = $lastError ?: 'Check MAIL_HOST / MAIL_PORT / credentials and laravel.log.';
            if ($this->isSmtpTimeoutMessage($hint)) {
                $hint = 'SMTP timed out connecting to ' . (string) config('mail.mailers.smtp.host')
                    . ':' . (string) config('mail.mailers.smtp.port')
                    . '. Check MAIL_HOST, MAIL_PORT, firewall, and MAIL_TIMEOUT.';
            }

            return ['error' => 'Could not send quotation email. ' . $hint];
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

        $sent = count($sentOk);
        $msg = 'Quotation emailed to ' . $sent . ' address' . ($sent === 1 ? '' : 'es');
        if (count($failed) > 0) {
            $msg .= ' (' . count($failed) . ' failed)';
        }
        if ($ccAttached) {
            $msg .= ', CC ' . $ccEmails->count();
        }
        if (!$pdfBinary) {
            $msg .= ' (quotation PDF skipped)';
        }
        if ($profileAttached) {
            $msg .= ', company profile attached';
        } elseif ($this->brochurePath()) {
            $msg .= ' (company profile not attached — check laravel.log)';
        }

        return ['message' => $msg . '.', 'company_profile_attached' => $profileAttached];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, string>  $emails
     * @param  \Illuminate\Support\Collection<int, string>  $ccEmails
     * @return array{sent_ok: list<string>, failed: list<string>, last_error: ?string, cc_attached: bool, profile_attached: bool}
     */
    protected function dispatchQuotationMails(
        Quotation $quotation,
        $emails,
        $ccEmails,
        array $sheets,
        ?string $pdfBinary,
        string $pdfName
    ): array {
        $failed = [];
        $lastError = null;
        $sentOk = [];
        $ccAttached = false;
        $profileAttached = false;
        $brochureUrl = $this->brochurePublicUrl();
        $subject = 'Quotation ' . ($quotation->quotation_no ?: '#' . $quotation->id);

        $designatedEmail = $this->designatedClientEmail($quotation);
        $clientEmail = $designatedEmail && $emails->contains($designatedEmail) ? $designatedEmail : null;
        $infoTo = $emails->reject(fn ($email) => $email === $clientEmail)->values()->all();
        $jobs = [];
        if ($clientEmail) {
            $jobs[] = ['to' => [$clientEmail], 'cc' => [], 'client' => $clientEmail, 'sent' => [$clientEmail]];
        }
        if ($infoTo !== [] || $ccEmails->isNotEmpty()) {
            $jobs[] = [
                'to' => $infoTo,
                'cc' => $ccEmails->all(),
                'client' => null,
                'sent' => $infoTo,
            ];
        }

        foreach ($jobs as $job) {
            $email = $job['client'];
            try {
                $approveUrl = $email ? URL::signedRoute('crm.quotations.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'approve',
                    'email' => $email,
                ]) : null;
                $rejectUrl = $email ? URL::signedRoute('crm.quotations.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'reject',
                    'email' => $email,
                ]) : null;
                $mailStarted = microtime(true);
                $didAttachProfile = false;
                Mail::mailer('smtp')->send('superadmin.crm.quotations.mail', [
                    'quotation' => $quotation,
                    'sheets' => $sheets,
                    'approveUrl' => $approveUrl,
                    'rejectUrl' => $rejectUrl,
                    'brochureUrl' => $brochureUrl,
                ], function ($message) use ($job, $subject, $pdfBinary, $pdfName, &$didAttachProfile) {
                    if ($job['to'] !== []) {
                        $message->to($job['to']);
                    }
                    if ($job['cc'] !== []) {
                        $message->cc($job['cc']);
                    }
                    $message->subject($subject);
                    if ($pdfBinary) {
                        $message->attachData($pdfBinary, $pdfName, ['mime' => 'application/pdf']);
                    }
                    $didAttachProfile = $this->attachCompanyProfile($message);
                });
                $sentOk = array_merge($sentOk, $job['sent']);
                if ($job['cc'] !== []) {
                    $ccAttached = true;
                }
                if ($didAttachProfile) {
                    $profileAttached = true;
                }
                Log::info('Quotation mail sent', [
                    'quotation_id' => $quotation->id,
                    'to' => $job['to'],
                    'cc' => $job['cc'],
                    'cc_copy' => $email === null,
                    'company_profile' => $didAttachProfile,
                    'ms' => (int) ((microtime(true) - $mailStarted) * 1000),
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::error('Quotation email failed', [
                    'quotation_id' => $quotation->id,
                    'to' => $job['to'],
                    'host' => config('mail.mailers.smtp.host'),
                    'port' => config('mail.mailers.smtp.port'),
                    'error' => $lastError,
                ]);
                if ($email) {
                    $failed[] = $email;
                } else {
                    $failed = array_merge($failed, $job['sent']);
                }
            }
        }

        return [
            'sent_ok' => $sentOk,
            'failed' => $failed,
            'last_error' => $lastError,
            'cc_attached' => $ccAttached,
            'profile_attached' => $profileAttached,
        ];
    }

    protected function isSmtpTimeoutMessage(?string $message): bool
    {
        $message = (string) $message;

        return $message !== ''
            && (stripos($message, 'timed out') !== false || stripos($message, 'timeout') !== false);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, string>  $emails
     * @param  \Illuminate\Support\Collection<int, string>  $ccEmails
     * @return array{sent_ok: list<string>, failed: list<string>, last_error: ?string, cc_attached: bool, cc_failed: bool, profile_attached: bool}
     */
    protected function dispatchInvoiceMails(
        Quotation $quotation,
        $emails,
        $ccEmails,
        string $invoiceNo,
        string $docTitle,
        string $paymentStatus,
        array $mailData,
        ?string $pdfBinary,
        string $pdfName
    ): array {
        $failed = [];
        $lastError = null;
        $sentOk = [];
        $ccAttached = false;
        $profileAttached = false;
        $brochureUrl = $this->brochurePublicUrl();

        $designatedEmail = $this->designatedClientEmail($quotation);
        $clientEmail = $designatedEmail && $emails->contains($designatedEmail) ? $designatedEmail : null;
        $infoTo = $emails->reject(fn ($email) => $email === $clientEmail)->values()->all();
        $jobs = [];
        if ($clientEmail) {
            $jobs[] = ['to' => [$clientEmail], 'cc' => [], 'client' => $clientEmail, 'sent' => [$clientEmail]];
        }
        if ($infoTo !== [] || $ccEmails->isNotEmpty()) {
            $jobs[] = [
                'to' => $infoTo,
                'cc' => $ccEmails->all(),
                'client' => null,
                'sent' => $infoTo,
            ];
        }

        foreach ($jobs as $job) {
            $email = $job['client'];
            try {
                $approveUrl = $email ? URL::signedRoute('crm.quotations.invoice.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'approve',
                    'email' => $email,
                ]) : null;
                $rejectUrl = $email ? URL::signedRoute('crm.quotations.invoice.respond', [
                    'quotation' => $quotation->id,
                    'action' => 'reject',
                    'email' => $email,
                ]) : null;
                $didAttachProfile = false;
                Mail::mailer('smtp')->send('superadmin.crm.quotations.invoice_mail', [
                    'quotation' => $quotation,
                    'invoiceNo' => $invoiceNo,
                    'docTitle' => $docTitle,
                    'paymentStatus' => $paymentStatus,
                    'data' => $mailData,
                    'approveUrl' => $approveUrl,
                    'rejectUrl' => $rejectUrl,
                    'brochureUrl' => $brochureUrl,
                ], function ($message) use ($job, $invoiceNo, $docTitle, $pdfBinary, $pdfName, &$didAttachProfile) {
                    if ($job['to'] !== []) {
                        $message->to($job['to']);
                    }
                    if ($job['cc'] !== []) {
                        $message->cc($job['cc']);
                    }
                    $message->subject($docTitle . ' ' . $invoiceNo);
                    if ($pdfBinary) {
                        $message->attachData($pdfBinary, $pdfName, ['mime' => 'application/pdf']);
                    }
                    $didAttachProfile = $this->attachCompanyProfile($message);
                });
                $sentOk = array_merge($sentOk, $job['sent']);
                if ($job['cc'] !== []) {
                    $ccAttached = true;
                }
                if ($didAttachProfile) {
                    $profileAttached = true;
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($email) {
                    $failed[] = $email;
                } else {
                    $failed = array_merge($failed, $job['sent']);
                }
                Log::error('Invoice email failed', [
                    'quotation_id' => $quotation->id,
                    'to' => $job['to'],
                    'cc' => $job['cc'],
                    'error' => $lastError,
                    'smtp_host' => config('mail.mailers.smtp.host'),
                    'smtp_port' => config('mail.mailers.smtp.port'),
                ]);
            }
        }

        return [
            'sent_ok' => $sentOk,
            'failed' => $failed,
            'last_error' => $lastError,
            'cc_attached' => $ccAttached,
            'profile_attached' => $profileAttached,
        ];
    }

    /** Persist invoice email metadata without demoting approved deals to "sent". */
    protected function markInvoiceMailSent(
        Quotation $quotation,
        array $sentOk,
        $ccEmails,
        bool $ccAttached,
        string $invoiceType,
        string $paymentStatus
    ): void {
        $this->ensureQuotationColumn('invoice_sent_at', 'timestamp NULL');
        $this->ensureQuotationColumn('invoice_sent_emails', 'jsonb NULL');
        $this->ensureQuotationColumn('invoice_sent_cc_emails', 'jsonb NULL');
        $this->ensureQuotationColumn('sent_by_email', 'varchar(255) NULL');
        $this->ensureQuotationColumn('invoice_type', 'varchar(20) NULL');
        $this->ensureQuotationColumn('payment_status', 'varchar(20) NULL');

        $currentInvoice = strtolower(trim((string) ($quotation->invoice_status ?? '')));
        $payload = [
            'invoice_sent_at' => now(),
            'invoice_sent_emails' => $this->mergeAddressList($quotation->invoice_sent_emails, $sentOk),
            'invoice_type' => $invoiceType,
            'payment_status' => $paymentStatus,
        ];
        if ($currentInvoice !== 'approved') {
            $payload['invoice_status'] = 'sent';
        }
        $sender = $this->currentSenderEmail($quotation);
        if ($sender) {
            $payload['sent_by_email'] = $sender;
        }
        if ($ccAttached) {
            $payload['invoice_sent_cc_emails'] = $this->mergeAddressList($quotation->invoice_sent_cc_emails, $ccEmails->all());
        }
        try {
            $quotation->update($payload);
            if ($this->normalizeInvoicePaymentStatus($paymentStatus) === 'refunded') {
                $this->cancelCrmOrderForRefund($quotation);
            }
            $quotation->refresh();
            $this->notifyDealAssignee(
                $quotation,
                'deal_invoice_sent',
                'Invoice sent',
                'Invoice was sent for your deal ' . ($quotation->quotation_no ?: ('#' . $quotation->id))
                    . ' (' . ($quotation->company_name ?: 'company') . ').'
                    . ' Payment: ' . $this->paymentStatusLabel($paymentStatus) . '.'
            );
        } catch (\Throwable $e) {
            Log::error('Invoice sent but status was not saved', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * SMTP setup. Longer timeout when attaching a mid-size profile; optional 465/ssl fallback.
     */
    protected function configureCrmSmtp(bool $largeAttachment = false, bool $forceSsl465 = false): void
    {
        // Keep under typical nginx gateway timeout (~60s) so API returns JSON, not 504.
        $configured = (int) config('mail.mailers.smtp.timeout', 15);
        $timeout = $largeAttachment ? max($configured, 45) : max($configured, 25);
        if ($timeout > 50) {
            $timeout = 50;
        }

        @ini_set('default_socket_timeout', (string) $timeout);
        @set_time_limit(max(60, $timeout + 15));
        @ini_set('max_execution_time', (string) max(60, $timeout + 15));

        $mailConfig = [
            'mail.mailers.smtp.timeout' => $timeout,
            'mail.mailers.smtp.stream.ssl.verify_peer' => false,
            'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
        ];
        if ($forceSsl465) {
            $mailConfig['mail.mailers.smtp.port'] = 465;
            $mailConfig['mail.mailers.smtp.encryption'] = 'ssl';
        } else {
            // Restore env defaults when retrying after a 465 attempt in the same request.
            $mailConfig['mail.mailers.smtp.port'] = (int) env('MAIL_PORT', 587);
            $mailConfig['mail.mailers.smtp.encryption'] = env('MAIL_ENCRYPTION', 'tls');
        }

        config($mailConfig);

        try {
            Mail::purge('smtp');
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function showEmailResponsePage(
        Request $request,
        Quotation $quotation,
        string $action,
        string $kind,
        bool $apply
    ) {
        $email = strtolower(trim((string) $request->query('email', '')));
        $designatedEmail = $this->designatedClientEmail($quotation);
        abort_unless($designatedEmail !== null && hash_equals($designatedEmail, $email), 403);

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

    protected function designatedClientEmail(Quotation $quotation): ?string
    {
        $email = strtolower(trim((string) $quotation->email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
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
            $quotation = $quotation->refresh();
            $this->notifySenderOfDecision($quotation, 'invoice', $status, $email);
            $this->mailCustomerDecisionConfirmation($quotation, 'invoice', $status);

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

        $quotation = $quotation->refresh();
        $this->notifySenderOfDecision($quotation, 'quotation', $status, $email);
        $this->mailCustomerDecisionConfirmation($quotation, 'quotation', $status);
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
            Log::warning('CRM decision sender email skipped because no valid sender email was resolved.', [
                'quotation_id' => $quotation->id,
                'kind' => $kind,
            ]);
            return;
        }

        $label = $kind === 'invoice' ? 'Invoice' : 'Quotation';
        $decision = $status === 'approved' ? 'approved' : 'rejected';
        $ref = $kind === 'invoice'
            ? ($quotation->quotation_no ?: ('#' . $quotation->id))
            : ($quotation->quotation_no ?: ('#' . $quotation->id));

        try {
            app()->terminating(function () use ($quotation, $kind, $decision, $byEmail, $to, $label, $ref) {
                try {
                    config([
                        'mail.mailers.smtp.stream.ssl.verify_peer' => false,
                        'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
                    ]);
                    Mail::mailer('smtp')->send('superadmin.crm.quotations.decision_mail', [
                        'quotation' => $quotation,
                        'kind' => $kind,
                        'status' => $decision,
                        'byEmail' => $byEmail,
                        'label' => $label,
                    ], function ($message) use ($to, $label, $decision, $ref) {
                        $message->to($to)->subject($label . ' ' . $ref . ' was ' . $decision);
                    });
                    Log::info('CRM sender decision email sent through SMTP.', [
                        'quotation_id' => $quotation->id,
                        'kind' => $kind,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Could not mail sender about ' . $kind . ' decision', [
                        'quotation_id' => $quotation->id,
                        'to' => $to,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Could not schedule sender email for ' . $kind . ' decision', [
                'quotation_id' => $quotation->id,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);
        }

        $this->pushCrmNoticeByEmail(
            $to,
            $label . ' ' . ($decision === 'approved' ? 'Approved' : 'Rejected'),
            $label . ' ' . $decision . ' by ' . ($byEmail ?: 'customer') . ' — ' . $this->approvalNoticeDetails($quotation),
            $kind === 'invoice' ? 'invoice_decision' : 'quotation_decision',
            route('crm.quotations.show', $quotation),
            'quotation',
            (int) $quotation->id
        );
    }

    protected function mailCustomerDecisionConfirmation(Quotation $quotation, string $kind, string $status): void
    {
        $to = strtolower(trim((string) $quotation->email));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Customer decision confirmation email skipped because the quotation has no valid customer email.', [
                'quotation_id' => $quotation->id,
                'kind' => $kind,
            ]);

            return;
        }

        $label = $kind === 'invoice' ? 'Invoice' : 'Quotation';
        $decision = $status === 'approved' ? 'approved' : 'rejected';
        $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
        $company = trim((string) ($quotation->company_name ?: $quotation->name)) ?: 'your account';
        $subject = $label . ' ' . $ref . ' was ' . $decision;
        $body = "Hello,\n\n"
            . 'Thank you for reviewing ' . strtolower($label) . ' ' . $ref . ".\n"
            . $label . ' for ' . $company . ' has been ' . $decision . ".\n\n"
            . "If you have questions, please reply to this email.\n";

        try {
            app()->terminating(function () use ($to, $subject, $body, $quotation, $kind) {
                try {
                    Mail::mailer('smtp')->raw($body, function ($message) use ($to, $subject) {
                        $message->to($to)->subject($subject);
                    });
                    Log::info('CRM customer decision confirmation sent through SMTP.', [
                        'quotation_id' => $quotation->id,
                        'kind' => $kind,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Customer decision confirmation email failed.', [
                        'quotation_id' => $quotation->id,
                        'kind' => $kind,
                        'to' => $to,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Could not schedule customer decision confirmation email.', [
                'quotation_id' => $quotation->id,
                'kind' => $kind,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** php-fpm can close the response first and send mail after (fast confirmation for the user). */
    protected function canDeliverAfterResponse(): bool
    {
        return function_exists('fastcgi_finish_request') && !app()->runningInConsole();
    }

    /** Tell the sender (CRM notification + popup) how the background send went. */
    protected function notifySenderOfDelivery(?string $senderEmail, string $label, array $result, Quotation $quotation): void
    {
        $failed = !empty($result['error']);
        $this->pushCrmNoticeByEmail(
            $senderEmail,
            $label . ($failed ? ' — Not Sent' : ' — Sent'),
            $failed ? (string) $result['error'] : (string) ($result['message'] ?? 'Email sent.'),
            $failed ? 'document_send_failed' : 'document_sent',
            route('crm.quotations.show', $quotation),
            'quotation',
            (int) $quotation->id
        );
    }

    /** In-app CRM notification for a user found by email. */
    protected function pushCrmNoticeByEmail(
        ?string $email,
        string $title,
        string $message,
        string $type = 'general',
        ?string $link = null,
        ?string $refType = null,
        ?int $refId = null
    ): void {
        $email = strtolower(trim((string) $email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::warning('CRM notification skipped because recipient email is invalid.', [
                'type' => $type,
                'ref_type' => $refType,
                'ref_id' => $refId,
            ]);
            return;
        }

        try {
            $userId = (int) CrmUser::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->value('id');
            if ($userId > 0) {
                $this->pushCrmNotification($userId, $title, $message, $type, $link, $refType, $refId);
            } else {
                Log::warning('CRM notification recipient email has no matching user.', [
                    'type' => $type,
                    'ref_type' => $refType,
                    'ref_id' => $refId,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not resolve CRM notification recipient.', [
                'type' => $type,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function pushCrmNotification(
        int $userId,
        string $title,
        ?string $message = null,
        string $type = 'general',
        ?string $link = null,
        ?string $refType = null,
        ?int $refId = null
    ): void {
        if ($userId <= 0 || trim($title) === '') {
            return;
        }

        try {
            $notification = CrmNotification::createForUser($userId, $title, $message, $type, $link, $refType, $refId);
            if (!$notification) {
                Log::warning('CRM notification was not created.', [
                    'user_id' => $userId,
                    'type' => $type,
                    'ref_type' => $refType,
                    'ref_id' => $refId,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Could not create CRM notification.', [
                'user_id' => $userId,
                'type' => $type,
                'ref_type' => $refType,
                'ref_id' => $refId,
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
            'designation' => $request->input('designation') ?: null,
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
            'assigned_to' => $this->resolveQuotationAssignee($lead),
            'follow_up_date' => $lead?->follow_up_date,
            'mobile' => $request->mobile ?: ($lead?->mobile),
'mobile_code' => $request->mobile_code ?: ($lead?->mobile_code),
'quotation_date' => $request->quotation_date ?: now()->toDateString(),
        ];
    }

    /** Logged-in CRM user stamp (name preferred) for quotation / lead ownership. */
    protected function currentCrmAssigneeStamp(): ?string
    {
        $user = request()->user('crm') ?: auth('crm')->user();
        if (!$user instanceof CrmUser) {
            return null;
        }
        $name = trim((string) ($user->name ?? ''));
        if ($name !== '') {
            return $name;
        }

        return !empty($user->id) ? (string) $user->id : null;
    }

    /**
     * New quotations only — stamped to logged-in creator.
     * Do not fall back to lead.assigned_to (that steals credit after reassignment).
     */
    protected function resolveQuotationAssignee(?Lead $lead): ?string
    {
        $creator = $this->currentCrmAssigneeStamp();
        if ($creator !== null && $creator !== '') {
            return $creator;
        }

        return null;
    }

    /** If lead has no assignee, assign it to the quote creator (SE own-data). */
    protected function claimLeadForQuotationCreator(?Lead $lead): ?Lead
    {
        if (!$lead) {
            return null;
        }

        $stamp = $this->currentCrmAssigneeStamp();
        if ($stamp === null || $stamp === '') {
            return $lead;
        }

        if (trim((string) ($lead->assigned_to ?? '')) === '') {
            try {
                $lead->update(['assigned_to' => $stamp]);
                $lead->refresh();
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return $lead;
    }

    protected function stampQuotationCreator(Quotation $quotation): void
    {
        $stamp = $this->currentCrmAssigneeStamp();
        if ($stamp === null || $stamp === '') {
            return;
        }
        if (trim((string) ($quotation->assigned_to ?? '')) !== '') {
            return;
        }
        try {
            $quotation->update(['assigned_to' => $stamp]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Repair quotes wrongly stamped to the current lead owner after reassignment.
     * Restores assigned_to from an older sibling that still has the original employee.
     */
    protected function repairStolenQuotationAssignees(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            DB::connection('pgsql_crm')->statement("
                UPDATE quotations q
                SET assigned_to = older.assigned_to
                FROM quotations older
                INNER JOIN leads l ON l.id = q.lead_id AND l.deleted_at IS NULL
                WHERE q.lead_id = older.lead_id
                  AND older.id < q.id
                  AND older.assigned_to IS NOT NULL
                  AND BTRIM(older.assigned_to) <> ''
                  AND q.assigned_to IS NOT NULL
                  AND BTRIM(q.assigned_to) <> ''
                  AND LOWER(BTRIM(q.assigned_to)) = LOWER(BTRIM(COALESCE(l.assigned_to, '')))
                  AND LOWER(BTRIM(older.assigned_to)) <> LOWER(BTRIM(q.assigned_to))
                  AND older.id = (
                      SELECT MAX(o2.id) FROM quotations o2
                      WHERE o2.lead_id = q.lead_id
                        AND o2.id < q.id
                        AND o2.assigned_to IS NOT NULL
                        AND BTRIM(o2.assigned_to) <> ''
                        AND LOWER(BTRIM(o2.assigned_to)) <> LOWER(BTRIM(COALESCE(l.assigned_to, '')))
                  )
            ");
        } catch (\Throwable $e) {
            // ignore
        }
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
        $logoSrc = \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::logoDataUri();
        $amtWords = $this->amountInIndianWords((float) collect($sheets)->sum('grand'));

        return view('superadmin.crm.quotations.pdf', compact('quotation', 'sheets', 'logoSrc', 'amtWords'))->render();
    }

    protected function brochurePath(): ?string
    {
        // Prefer company profile uploaded from CRM Settings (Admin / Super Admin)
        $uploaded = \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::absolutePath();
        if ($uploaded) {
            return $uploaded;
        }

        $candidates = [
            public_path('superadmin/crm/company-profile.pdf'),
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
        $uploadedUrl = \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::publicUrl();
        if ($uploadedUrl) {
            return $uploadedUrl;
        }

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

    protected function brochureAttachName(): string
    {
        return \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::downloadName();
    }

    /**
     * Attach company profile / brochure PDF to an outgoing mail message.
     * @return bool true when attached
     */
    protected function attachCompanyProfile($message): bool
    {
        $path = $this->brochurePath();
        if (!$path || !is_file($path) || !is_readable($path)) {
            Log::warning('Company profile PDF missing for email attach', [
                'path' => $path,
                'candidates' => \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::candidatePaths(),
            ]);

            return false;
        }

        // Keep attach small enough for SMTP under nginx ~60s gateway timeout.
        // Larger brochures are linked in the email body (brochureUrl) instead.
        $maxBytes = 3 * 1024 * 1024;
        $size = (int) (@filesize($path) ?: 0);
        if ($size < 1) {
            Log::warning('Company profile PDF empty', ['path' => $path]);

            return false;
        }
        if ($size > $maxBytes) {
            Log::warning('Skipping company profile attach (too large for SMTP; use brochure link)', [
                'path' => $path,
                'bytes' => $size,
                'max_bytes' => $maxBytes,
            ]);

            return false;
        }

        $as = $this->brochureAttachName();
        try {
            // Prefer path attach (streams); fall back to binary if transport rejects path
            $message->attach($path, [
                'as' => $as,
                'mime' => 'application/pdf',
            ]);
            Log::info('Company profile attached to email', [
                'path' => $path,
                'as' => $as,
                'bytes' => $size,
            ]);

            return true;
        } catch (\Throwable $e) {
            try {
                $bytes = @file_get_contents($path);
                if ($bytes === false || $bytes === '') {
                    throw $e;
                }
                $message->attachData($bytes, $as, ['mime' => 'application/pdf']);
                Log::info('Company profile attached via attachData', [
                    'path' => $path,
                    'as' => $as,
                    'bytes' => strlen($bytes),
                ]);

                return true;
            } catch (\Throwable $e2) {
                Log::warning('Could not attach company profile to email', [
                    'path' => $path,
                    'error' => $e2->getMessage(),
                    'first_error' => $e->getMessage(),
                ]);

                return false;
            }
        }
    }

    protected function htmlToPdf(string $html): ?string
    {
        // Same HTML = same PDF, so resends / downloads skip Dompdf.
        $cacheKey = 'crm_pdf_' . md5($html);
        try {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } catch (\Throwable $e) {
            // cache unavailable, render below
        }

        $pdf = $this->renderPdf($html);
        if ($pdf) {
            try {
                Cache::put($cacheKey, $pdf, now()->addHours(12));
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return $pdf;
    }

    protected function renderPdf(string $html): ?string
    {
        // Remote fetches (isRemoteEnabled) hang Dompdf and cause 504s — logo is already data-URI
        $options = [
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'chroot' => public_path(),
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

    public function requestDiscount(Request $request, Quotation $quotation, bool $sendNotifications = true): array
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

        if (!empty($data['employee']) && !$approver) {
            return ['error' => 'Selected employee not found.', 'code' => 422];
        }
        if ($approver && !$this->isDiscountApproverRole($approver)) {
            return ['error' => 'Selected approver must be an Admin or Super Admin.', 'code' => 422];
        }

        if ($percent <= $cap) {
            return ['error' => 'This discount is within your limit of ' . $this->percentLabel($cap) . '%. No approval is needed.'];
        }
        $currentStatus = strtolower(trim((string) ($quotation->discount_status ?? '')));
        if ($currentStatus === 'pending') {
            return ['error' => 'A discount request is already pending for this quotation.'];
        }
        // After reject, employee can send again. After approve, only ask for a higher %.
        if ($currentStatus === 'approved' && $percent <= (float) $quotation->approved_discount) {
            return ['error' => 'This quotation is already approved for ' . $this->percentLabel((float) $quotation->approved_discount) . '%.'];
        }

        $quotation->update([
            'requested_discount' => $percent,
            'discount_status' => 'pending',
            'discount_requested_by' => $user->id,
            'discount_remark' => $remark !== '' ? $remark : null,
            'discount_approver_id' => $approver?->id,
            'discount_approver_name' => $approver?->name ?: ($data['employee'] ?? null),
            'discount_decided_by' => null,
            'discount_decided_at' => null,
            'discount_rejection_reason' => null,
        ]);

        $message = $sendNotifications
            ? 'Discount of ' . $this->percentLabel($percent) . '% sent for approval.'
            : 'Discount request submitted for approval.';
        if ($sendNotifications) {
            $sent = $this->mailDiscountRequest($quotation->fresh(), $user, $percent, $cap, $approver, $remark);
            if ($sent === 0) {
                $message = 'Discount request saved, but the approval email could not be sent. Please notify an approver.';
            }
        }

        return [
            'message' => $message,
            'quotation' => $quotation->refresh(),
        ];
    }

    /** Resolve the selected Admin approver (id or name) to a CRM user. */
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

    /** Can this user approve/reject discounts (not just view own requests). */
    public function crmUserCanDiscountApproval(?CrmUser $user): bool
    {
        return \App\Support\CrmPermissions::canApproveDiscount($user);
    }

    /** Active Admin and Super Admin recipients for discount requests. */
    public function discountApproverOptions(): array
    {
        try {
            $users = CrmUser::query()
                ->where(function ($q) {
                    $q->where('status', 'active')
                        ->orWhereNull('status')
                        ->orWhere('status', '');
                })
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']);

            return $users
                ->filter(fn (CrmUser $u) => $this->isDiscountApproverRole($u)
                    && filter_var($u->email, FILTER_VALIDATE_EMAIL))
                ->map(function ($u) {
                    $roleNorm = $this->normalizeCrmRole((string) $u->role);
                    $roleLabel = match (true) {
                        in_array($roleNorm, ['super admin', 'superadmin', 'super administrator'], true) => 'Super Admin',
                        in_array($roleNorm, ['admin', 'administrator'], true) => 'Admin',
                        str_contains($roleNorm, 'sales manager') || $roleNorm === 'manager' => 'Sales Manager',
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
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function normalizeCrmRole(?string $role): string
    {
        $role = strtolower(trim((string) $role));
        $role = str_replace(['_', '-'], ' ', $role);
        $role = preg_replace('/\s+/', ' ', $role) ?? $role;

        return trim($role);
    }

    protected function isDiscountApproverRole(?CrmUser $user): bool
    {
        return $user !== null && \App\Support\CrmPermissions::isAdminRole($user->role);
    }

    public function respondDiscount(Request $request, Quotation $quotation, string $action)
    {
        if ($action === 'reject' && $request->isMethod('get')) {
            return response()->view('superadmin.crm.quotations.discount_reject', [
                'quotation' => $quotation,
                'actionUrl' => $request->fullUrl(),
            ]);
        }

        $reason = null;
        if ($action === 'reject') {
            $data = $request->validate([
                'reason' => 'required|string|max:2000',
            ]);
            $reason = trim($data['reason']);
        }

        $email = strtolower(trim((string) $request->query('email', '')));
        $result = $this->decideDiscount($quotation, $action === 'approve' ? 'approve' : 'reject', $email, $reason);

        if (!empty($result['error'])) {
            return response('<p>' . e($result['error']) . '</p>', $result['code'] ?? 422);
        }

        return response('<p>' . e($result['message']) . '</p>');
    }

    /** Logged-in Admin: Approve / Reject from Discount Approval page. */
    public function decideDiscountWeb(Request $request, Quotation $quotation, string $action)
    {
        $user = $this->currentCrmUser();
        if (!$user || !$this->crmUserCanDiscountApproval($user)) {
            return redirect()
                ->route('crm.discount-approval', ['status' => 'pending'])
                ->with('error', 'You do not have Discount Approval permission.');
        }

        $reason = null;
        if ($action === 'reject') {
            $data = $request->validate([
                'reason' => 'required|string|max:2000',
            ]);
            $reason = trim($data['reason']);
        }

        $email = strtolower(trim((string) ($user->email ?? '')));
        $result = $this->decideDiscount($quotation, $action === 'approve' ? 'approve' : 'reject', $email, $reason);

        $status = $action === 'approve' ? 'approved' : 'rejected';
        if (!empty($result['error'])) {
            return redirect()
                ->route('crm.discount-approval', ['status' => 'pending'])
                ->with('error', $result['error']);
        }

        return redirect()
            ->route('crm.discount-approval', ['status' => $status])
            ->with('success', $result['message'] ?? 'Discount request updated.');
    }

    /** Employee: send / re-send discount approval (allowed again after reject). */
    public function requestDiscountWeb(Request $request, Quotation $quotation)
    {
        $user = $this->currentCrmUser();
        if (!$user) {
            return redirect()->route('crm.quotations')->with('error', 'Login required.');
        }

        if (!$this->crmOwnsQuotation($quotation, $user) && !$this->crmSeesAll($user)) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', 'You can only request discount on your own quotations.');
        }

        $result = $this->requestDiscount($request, $quotation);
        if (!empty($result['error'])) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $result['error']);
        }

        return redirect()
            ->route('crm.quotations', ['tab' => 'discount', 'status' => 'pending'])
            ->with('success', $result['message'] ?? 'Discount request sent.');
    }

    /**
     * Approve or reject a pending discount request.
     * $actorEmail identifies the approver; notifications can be disabled for API callers.
     */
    public function decideDiscount(
        Quotation $quotation,
        string $action,
        string $actorEmail,
        ?string $reason = null,
        bool $sendNotifications = true
    ): array
    {
        $this->ensureDiscountColumns();
        $action = $action === 'approve' ? 'approve' : 'reject';
        $reason = trim((string) $reason);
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
        if ($action === 'reject' && $reason === '') {
            return ['error' => 'A rejection reason is required.', 'code' => 422];
        }

        $requester = CrmUser::find($quotation->discount_requested_by);
        $actorUser = CrmUser::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$actorEmail])
            ->first();

        // Prefer Employee Permissions → Discount Approval; fall back to mail allow-list (signed links)
        $allowedByPermission = $actorUser && $this->crmUserCanDiscountApproval($actorUser);
        if (!$allowedByPermission) {
            $allowed = $requester ? $this->discountApproverEmails($requester) : [];
            $allowed = array_values(array_unique($allowed));
            if (!in_array($actorEmail, $allowed, true)) {
                return ['error' => 'You cannot decide this discount.', 'code' => 403];
            }
        }

        $percent = (float) $quotation->requested_discount;
        if ($action === 'approve') {
            $quotation->update([
                'discount' => $percent,
                'approved_discount' => $percent,
                'discount_status' => 'approved',
                'discount_decided_by' => $actorEmail,
                'discount_decided_at' => now(),
                'discount_rejection_reason' => null,
                'total_amount' => $this->totalAfterDiscount($quotation, $percent),
            ]);
            $message = 'Discount of ' . $this->percentLabel($percent) . '% approved for this quotation only.';
            if ($sendNotifications && !$this->mailDiscountDecision($quotation->fresh(), $requester, 'approved', $actorEmail)) {
                $message .= ' Email notification could not be sent.';
            }

            return [
                'message' => $message,
                'quotation' => $quotation->fresh(),
            ];
        }

        $quotation->update([
            'discount_status' => 'rejected',
            'discount_decided_by' => $actorEmail,
            'discount_decided_at' => now(),
            'discount_rejection_reason' => $reason,
        ]);
        $message = 'Discount request rejected. The employee limit still applies.';
        if ($sendNotifications && !$this->mailDiscountDecision($quotation->fresh(), $requester, 'rejected', $actorEmail)) {
            $message .= ' Email notification could not be sent.';
        }

        return [
            'message' => $message,
            'quotation' => $quotation->fresh(),
            'reason' => $reason,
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
        $user = request()->user('crm') ?: auth('crm')->user();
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
        if (!$user) {
            return 0.0;
        }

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
            ->where(function ($query) {
                $query->where('status', 'active')
                    ->orWhereNull('status')
                    ->orWhere('status', '');
            })
            ->whereNotNull('email')
            ->get()
            ->filter(fn (CrmUser $user) => $this->isDiscountApproverRole($user))
            ->pluck('email')
            ->all();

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
            $emails = filter_var($approverEmail, FILTER_VALIDATE_EMAIL) ? [$approverEmail] : [];
        }

        foreach ($emails as $email) {
            $ref = $quotation->quotation_no ?: ('#' . $quotation->id);

            try {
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
                Mail::mailer('smtp')->send('superadmin.crm.quotations.discount_mail', [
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
                Log::info('CRM discount approval email sent through SMTP.', [
                    'quotation_id' => $quotation->id,
                    'approver_id' => $approver?->id,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Discount approval mail failed', [
                    'quotation_id' => $quotation->id,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }

            $this->pushCrmNoticeByEmail(
                $email,
                'Discount Approval Needed',
                'Pending — ' . ($employee->name ?: 'Employee') . ' requested ' . $this->percentLabel($percent) . '% discount on ' . $this->approvalNoticeDetails($quotation) . '.',
                'discount_approval',
                $this->discountNotificationLink($quotation),
                'quotation',
                (int) $quotation->id
            );
        }

        return $sent;
    }

    protected function mailDiscountDecision(Quotation $quotation, ?CrmUser $employee, string $status, string $byEmail): bool
    {
        $to = strtolower(trim((string) ($employee->email ?? '')));
        $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
        $emailSent = false;
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Discount decision email skipped because approver has no valid email.', [
                'quotation_id' => $quotation->id,
                'employee_id' => $employee->id ?? null,
            ]);
        } else {
            try {
                config([
                    'mail.mailers.smtp.stream.ssl.verify_peer' => false,
                    'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
                ]);
                Mail::mailer('smtp')->send('superadmin.crm.quotations.decision_mail', [
                    'quotation' => $quotation,
                    'label' => 'Discount',
                    'status' => $status,
                    'byEmail' => $byEmail,
                ], function ($message) use ($to, $ref, $status) {
                    $message->to($to)->subject('Discount ' . $status . ' for ' . $ref);
                });
                $emailSent = true;
                Log::info('CRM discount decision email sent through SMTP.', [
                    'quotation_id' => $quotation->id,
                    'status' => $status,
                    'employee_id' => $employee->id ?? null,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Discount decision mail failed', [
                    'quotation_id' => $quotation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($employee && (int) $employee->id > 0) {
            $reason = trim((string) $quotation->discount_rejection_reason);
            $message = 'Discount ' . $status . ' by ' . ($byEmail ?: 'approver') . ' — ' . $this->approvalNoticeDetails($quotation)
                . ' · Discount ' . $this->percentLabel((float) ($quotation->discount ?? 0)) . '%.';
            if ($status === 'rejected' && $reason !== '') {
                $message .= ' Reason: ' . $reason;
            }
            $this->pushCrmNotification(
                (int) $employee->id,
                'Discount ' . ucfirst($status),
                $message,
                'discount_decision',
                $this->discountNotificationLink($quotation),
                'quotation',
                (int) $quotation->id
            );
        }

        return $emailSent;
    }

    /** "TCCPLQ00136A · Acme Pvt Ltd · ₹ 12,000.00" for approval notifications. */
    protected function approvalNoticeDetails(Quotation $quotation): string
    {
        $parts = [
            $quotation->quotation_no ?: ('#' . $quotation->id),
            trim((string) ($quotation->company_name ?: $quotation->name)),
        ];
        $total = (float) ($quotation->total_amount ?? 0);
        if ($total > 0) {
            $parts[] = '₹ ' . number_format($total, 2);
        }

        return implode(' · ', array_filter($parts));
    }

    protected function discountNotificationLink(Quotation $quotation): ?string
    {
        try {
            return route('crm.quotations.show', $quotation);
        } catch (\Throwable $e) {
            Log::warning('Could not generate CRM discount notification link.', [
                'quotation_id' => $quotation->id,
                'error' => $e->getMessage(),
            ]);

            return null;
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
        $this->ensureQuotationColumn('discount_rejection_reason', 'text NULL');
        $this->ensureQuotationColumn('discount_approver_id', 'bigint NULL');
        $this->ensureQuotationColumn('discount_approver_name', 'varchar(255) NULL');
    }

    protected function ensureQuotationColumn(string $column, string $type): void
    {
        try {
            // One column lookup per request instead of one DB call per column.
            if (self::$quotationColumns === null) {
                self::$quotationColumns = array_flip(Schema::connection('pgsql_crm')->getColumnListing('quotations'));
            }
            if (!isset(self::$quotationColumns[$column])) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE quotations ADD COLUMN IF NOT EXISTS ' . $column . ' ' . $type
                );
                self::$quotationColumns[$column] = true;
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function checkPlans($plans)
    {
        $pairs = [];
        $providers = [];
        foreach (array_values($plans ?: []) as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['provider_id'] ?? 0);
            $planId = (int) ($row['plan_id'] ?? 0);
            if (!$id) {
                continue;
            }
            if ($providers !== [] && !in_array($id, $providers, true)) {
                throw ValidationException::withMessages([
                    "plans.$i.provider_id" => 'A quotation can only include plans from one provider.',
                ]);
            }
            if (!in_array($id, $providers, true)) {
                $providers[] = $id;
            }
            $pair = $id . ':' . $planId;
            if (in_array($pair, $pairs, true)) {
                throw ValidationException::withMessages(['plans' => 'This plan is already added.']);
            }
            $pairs[] = $pair;
        }
    }
}
