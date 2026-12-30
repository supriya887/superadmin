<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Traits\ScopesCrmOwnData;
use App\Http\Controllers\SuperAdmin\Crm\DashboardController as WebDashboardController;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends WebDashboardController
{
    use ScopesCrmOwnData;

    /**
     * Full CRM dashboard — same sections as web /crm/dashboard.
     * Query period=today|7d|month → team_performance.
     * Query from/to → account_summary date filter.
     */
    public function index(Request $request = null)
    {
        $request = $request ?: request();
        $this->applyOwnDataFilter($request);
        $today = Carbon::today();
        // period=today|7d|month → TEAM PERFORMANCE
        // from/to → Account Summary date filter
        [$teamFrom, $teamTo, $period] = $this->resolvePeriod($request, $today);
        [$summaryFrom, $summaryTo] = $this->resolveSummaryDateRange($request, $today);

        $owner = $request->attributes->get('crm_own_scope_user');
        $teamManager = $request->attributes->get('crm_team_scope_user');
        $leadsQ = Lead::query();
        $quotesQ = Quotation::query();
        if ($teamManager instanceof CrmUser) {
            $leadsQ->forTeam($teamManager);
            $quotesQ->forTeam($teamManager);
        } elseif ($owner instanceof CrmUser) {
            $leadsQ->forEmployee($owner);
            $quotesQ->forEmployee($owner);
        }
        $this->applyCreatedAtRange($leadsQ, $summaryFrom, $summaryTo);
        $this->applyCreatedAtRange($quotesQ, $summaryFrom, $summaryTo);

        $totalLeads = (clone $leadsQ)->count();

        $pendingFollowUpsQ = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '>=', $today);
        if ($teamManager instanceof CrmUser) {
            $pendingFollowUpsQ->forTeam($teamManager);
        } elseif ($owner instanceof CrmUser) {
            $pendingFollowUpsQ->forEmployee($owner);
        }
        $this->applyFollowUpDateRange($pendingFollowUpsQ, $summaryFrom, $summaryTo);
        $pendingFollowUps = $pendingFollowUpsQ->count();

        $newLeadAssignments = ($owner instanceof CrmUser || $teamManager instanceof CrmUser)
            ? 0
            : Lead::query()
                ->where(function ($q) {
                    $q->whereNull('assigned_to')->orWhere('assigned_to', '');
                })
                ->when($summaryFrom || $summaryTo, function ($q) use ($summaryFrom, $summaryTo) {
                    $this->applyCreatedAtRange($q, $summaryFrom, $summaryTo);
                })
                ->count();

        $pendingQuotations = (clone $quotesQ)
            ->where('invoice_status', 'pending')
            ->count();

        $meetingsScheduled = 0;

        $overdueTasksQ = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<', $today);
        if ($teamManager instanceof CrmUser) {
            $overdueTasksQ->forTeam($teamManager);
        } elseif ($owner instanceof CrmUser) {
            $overdueTasksQ->forEmployee($owner);
        }
        $this->applyFollowUpDateRange($overdueTasksQ, $summaryFrom, $summaryTo);
        $overdueTasks = $overdueTasksQ->count();

        $discountApprovals = (clone $quotesQ)->where('discount_status', 'pending')->count();
        $quotationApprovals = $pendingQuotations;
        $leadAssignmentRequests = 0;

        // Admin → all; Sales Manager → team; Sales Executive → self
        $team = $this->salesTeamMembers($request)
            ->map(function ($member) use ($teamFrom, $teamTo) {
                $leadsQuery = Lead::query()->forEmployee($member);
                if ($teamFrom && $teamTo) {
                    $leadsQuery
                        ->where('created_at', '>=', $teamFrom->toDateTimeString())
                        ->where('created_at', '<=', $teamTo->toDateTimeString());
                }
                $leadCount = (clone $leadsQuery)->count();
                $calling = (clone $leadsQuery)->whereNotNull('follow_up_date')->count();
                $deals = Quotation::query()
                    ->where(function ($query) use ($member) {
                        $query->whereIn('assigned_to', Lead::assigneeKeys($member));
                    })
                    ->when($teamFrom && $teamTo, function ($q) use ($teamFrom, $teamTo) {
                        $q->where('created_at', '>=', $teamFrom->toDateTimeString())
                            ->where('created_at', '<=', $teamTo->toDateTimeString());
                    })
                    ->count();

                $conv = $leadCount > 0 ? round(($deals / $leadCount) * 100) : 0;
                $name = (string) ($member->name ?: 'Employee');

                return [
                    'id' => (int) $member->id,
                    'name' => $name,
                    'role' => $this->teamRoleLabel($member->role ?? null),
                    'avatar_url' => $member->avatar_url ?? null,
                    'initial' => strtoupper(substr(trim($name), 0, 1)) ?: 'E',
                    'leads' => $leadCount,
                    'calling' => $calling,
                    'deals' => $deals,
                    'conv' => $conv,
                    'conversion' => $conv,
                ];
            })
            ->values()
            ->all();

        $recentActivities = (clone $leadsQ)
            ->latest('updated_at')
            ->take(5)
            ->get(['id', 'name', 'company_name', 'created_at', 'updated_at'])
            ->map(function ($lead) {
                $timestamp = $lead->updated_at ?? $lead->created_at;
                $isNew = $lead->created_at && $lead->updated_at
                    && $lead->created_at->equalTo($lead->updated_at);

                return [
                    'id' => (int) $lead->id,
                    'message' => ($isNew ? 'Lead created for ' : 'Lead updated for ')
                        . ($lead->company_name ?: $lead->name),
                    'time' => $timestamp ? $timestamp->diffForHumans() : '',
                    'at' => optional($timestamp)->toDateTimeString(),
                    'lead_url' => url('/crm/leads/' . $lead->id),
                ];
            })
            ->values()
            ->all();

        $user = $request->user('crm') ?: auth('crm')->user();
        $maxQuotDiscount = $user instanceof CrmUser
            ? trim((string) ($user->max_quot_discount ?? ''))
            : '';
        $maxDiscount = $user instanceof CrmUser
            ? (float) preg_replace('/[^0-9.]/', '', $maxQuotDiscount !== '' ? $maxQuotDiscount : '0')
            : 0.0;
        $maxDiscount = max(0, min(100, $maxDiscount));
        return response()->json([
            'success' => true,
            'message' => 'CRM dashboard data fetched successfully.',
            'data' => [
                'welcome' => [
                    'label' => 'Welcome,',
                    'user_name' => $user?->name ?? 'Admin',
                ],
                'user' => [
                    'id' => $user?->id,
                    'name' => $user?->name ?? 'Admin',
                    'email' => $user?->email,
                    'role' => $user?->role,
                    'status' => $user?->status,
                    'avatar_url' => $user?->avatar_url,
                    'max_quot_discount' => $maxQuotDiscount !== '' ? $maxQuotDiscount : '0',
                    'max_discount' => $maxDiscount,
                ],
                // Account Summary cards — filtered by from/to when provided
                'account_summary' => [
                    [
                        'key' => 'total_leads',
                        'label' => 'Total Leads',
                        'value' => $totalLeads,
                        'tone' => 'blue',
                        'icon' => 'phone-call',
                    ],
                    [
                        'key' => 'pending_follow_ups',
                        'label' => 'Pending Follow-ups',
                        'value' => $pendingFollowUps,
                        'tone' => 'green',
                        'icon' => 'clipboard-check',
                    ],
                    [
                        'key' => 'pending_quotations',
                        'label' => 'Pending Quotations',
                        'value' => $pendingQuotations,
                        'tone' => 'yellow',
                        'icon' => 'clock-3',
                    ],
                    [
                        'key' => 'meetings_scheduled',
                        'label' => 'Meetings Scheduled',
                        'value' => $meetingsScheduled,
                        'tone' => 'purple',
                        'icon' => 'calendar-clock',
                    ],
                    [
                        'key' => 'overdue_tasks',
                        'label' => 'Overdue Tasks',
                        'value' => $overdueTasks,
                        'tone' => 'red',
                        'icon' => 'circle-alert',
                    ],
                ],
                'account_summary_range' => [
                    'from' => $summaryFrom?->toDateString(),
                    'to' => $summaryTo?->toDateString(),
                ],
                // Flat summary (backward compatible)
                'summary' => [
                    'from' => $summaryFrom?->toDateString(),
                    'to' => $summaryTo?->toDateString(),
                    'total_leads' => $totalLeads,
                    'pending_follow_ups' => $pendingFollowUps,
                    'new_lead_assignments' => $newLeadAssignments,
                    'pending_quotations' => $pendingQuotations,
                    'meetings_scheduled' => $meetingsScheduled,
                    'overdue_tasks' => $overdueTasks,
                    'discount_approvals' => $discountApprovals,
                    'quotation_approvals' => $quotationApprovals,
                    'lead_assignment_requests' => $leadAssignmentRequests,
                ],
                'quick_actions' => [
                    [
                        'label' => 'Add Leads',
                        'icon' => 'plus',
                        'url' => url('/crm/leads/create'),
                        'api' => '/api/crm/leads/create',
                    ],
                    [
                        'label' => 'Upload Leads',
                        'icon' => 'file-up',
                        'url' => url('/crm/leads/uploads'),
                        'api' => '/api/crm/leads/upload',
                    ],
                    [
                        'label' => 'Add Quotation',
                        'icon' => 'file-plus-2',
                        'url' => url('/crm/quotations'),
                        'api' => '/api/crm/quotations/create',
                    ],
                    [
                        'label' => 'Add Employee',
                        'icon' => 'user-plus',
                        'url' => url('/crm/employee/create'),
                        'api' => '/api/crm/employees/create',
                    ],
                ],
                'team_performance' => [
                    'title' => 'TEAM PERFORMANCE',
                    'period_options' => [
                        ['id' => 'today', 'name' => 'Today'],
                        ['id' => '7d', 'name' => 'Last 7 days'],
                        ['id' => 'month', 'name' => 'Last Month'],
                    ],
                    'active_period' => in_array($period, ['today', '7d', 'month'], true) ? $period : '7d',
                    'from' => $teamFrom?->toDateString(),
                    'to' => $teamTo?->toDateString(),
                    'columns' => ['Employee', 'Leads', 'Calling', 'Deals', 'Conv'],
                    'members' => $team,
                ],
                'team' => $team,
                'pending_approvals' => [
                    'title' => 'Pending Approvals',
                    'view_all' => [
                        'label' => 'View All Tasks',
                        'url' => url('/crm/followups'),
                        'api' => '/api/crm/followups',
                    ],
                    'items' => [
                        [
                            'key' => 'discount_approvals',
                            'label' => 'Discount Approval',
                            'value' => $discountApprovals,
                            'tone' => 'blue',
                            'icon' => 'percent',
                            'url' => url('/crm/quotations'),
                            'api' => '/api/crm/quotations',
                        ],
                        [
                            'key' => 'quotation_approvals',
                            'label' => 'Pending Quotations',
                            'value' => $quotationApprovals,
                            'tone' => 'orange',
                            'icon' => 'phone-call',
                            'url' => url('/crm/quotations'),
                            'api' => '/api/crm/quotations',
                        ],
                        [
                            'key' => 'new_lead_assignments',
                            'label' => 'New Lead Assignments',
                            'value' => $newLeadAssignments,
                            'tone' => 'purple',
                            'icon' => 'user-round-plus',
                            'url' => url('/crm/leads'),
                            'api' => '/api/crm/leads',
                        ],
                        [
                            'key' => 'lead_assignment_requests',
                            'label' => 'Lead Assignment Requests',
                            'value' => $leadAssignmentRequests,
                            'tone' => 'teal',
                            'icon' => 'calendar-days',
                            'url' => url('/crm/leads'),
                            'api' => '/api/crm/leads',
                        ],
                    ],
                ],
                'recent_activities' => [
                    'title' => 'Recent Activities',
                    'view_all' => [
                        'label' => 'View All',
                        'url' => url('/crm/leads'),
                        'api' => '/api/crm/leads',
                    ],
                    'items' => $recentActivities,
                ],
                // Flat list kept for older clients
                'activities' => $recentActivities,
            ],
        ]);
    }

    /**
     * Sidebar Monthly Target — common API for all CRM pages.
     * GET /api/crm/monthly-target
     * GET /api/crm/sidebar/monthly-target
     * Query: month=2025-05 | employee_id= (admin/manager only)
     */
    public function accountTeamOrders(Request $request)
    {
        $user = $request->user('crm') ?: auth('crm')->user();
        if (!$user instanceof CrmUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $this->applyOwnDataFilter($request);
        if (!Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            return response()->json([
                'success' => false,
                'message' => 'CRM order data is not available.',
            ], 503);
        }

        $today = Carbon::today();
        $status = "LOWER(TRIM(COALESCE(o.status, '')))";
        $poStatus = "LOWER(TRIM(COALESCE(o.po_journey_status, '')))";
        $completed = "($status IN ('active', 'completed', 'paid', 'success') OR $poStatus = 'placed')";
        $inProgress = "($status IN ('processing', 'in_progress') OR $poStatus IN ('po_done', 'generated', 'uploaded', 'aadhar_done', 'otp_done'))";
        $pending = "NOT $completed AND NOT $inProgress AND $status IN ('', 'new', 'pending')";

        $summary = $this->accountTeamOrderQuery($request)
            ->selectRaw("
                COUNT(*)::int AS total,
                COUNT(*) FILTER (WHERE o.created_at >= ?)::int AS new_orders,
                COUNT(*) FILTER (WHERE $pending)::int AS pending,
                COUNT(*) FILTER (WHERE $completed)::int AS completed,
                COUNT(*) FILTER (WHERE $inProgress)::int AS in_progress
            ", [$today->toDateTimeString()])
            ->first();

        $page = max(1, (int) $request->input('page', 1));
        $perPage = max(1, min(100, (int) $request->input('per_page', 20)));
        $historyQuery = $this->accountTeamOrderQuery($request);
        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $historyQuery->where(function ($query) use ($term) {
                $query->where('o.order_no', 'ilike', $term)
                    ->orWhere('o.company_name', 'ilike', $term)
                    ->orWhere('o.customer_name', 'ilike', $term)
                    ->orWhere('o.employee', 'ilike', $term);
            });
        }
        $historyTotal = (clone $historyQuery)->count();
        $history = $historyQuery
            ->orderByDesc('o.created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn ($order) => $this->accountTeamOrderPayload($order))
            ->values();

        $recent = $this->accountTeamOrderQuery($request)
            ->where('o.created_at', '>=', now()->subDays(7))
            ->orderByDesc('o.created_at')
            ->limit(10)
            ->get()
            ->map(fn ($order) => $this->accountTeamOrderPayload($order))
            ->values();

        $counts = [
            'total_orders_received' => (int) ($summary->total ?? 0),
            'new_orders' => (int) ($summary->new_orders ?? 0),
            'pending_orders' => (int) ($summary->pending ?? 0),
            'completed_orders' => (int) ($summary->completed ?? 0),
            'in_progress_orders' => (int) ($summary->in_progress ?? 0),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Account Team order dashboard fetched successfully.',
            'data' => [
                'counts' => $counts,
                'chart' => [
                    'type' => 'doughnut',
                    'labels' => ['Pending', 'In Progress', 'Completed'],
                    'series' => [
                        $counts['pending_orders'],
                        $counts['in_progress_orders'],
                        $counts['completed_orders'],
                    ],
                ],
                'recently_received_orders' => $recent,
                'order_history' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $historyTotal,
                    'last_page' => max(1, (int) ceil($historyTotal / $perPage)),
                    'items' => $history,
                ],
            ],
        ]);
    }

    public function accountTeamOrderDetails(Request $request, int $order)
    {
        $user = $request->user('crm') ?: auth('crm')->user();
        if (!$user instanceof CrmUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $this->applyOwnDataFilter($request);
        if (!Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
            return response()->json([
                'success' => false,
                'message' => 'CRM order data is not available.',
            ], 503);
        }

        $record = $this->accountTeamOrderQuery($request)
            ->where('o.id', $order)
            ->first();
        if (!$record) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order details fetched successfully.',
            'data' => $this->accountTeamOrderPayload($record),
        ]);
    }

    protected function accountTeamOrderQuery(Request $request)
    {
        $query = DB::connection('pgsql_crm')->table('crm_orders as o');
        $quotations = Quotation::query()->select('quotations.id');
        if ($this->applyAssigneeListScope($quotations, $request)) {
            $query->whereIn('o.quotation_id', $quotations);
        }

        return $query;
    }

    protected function accountTeamOrderPayload(object $order): array
    {
        $plans = $order->plans ?? [];
        if (is_string($plans)) {
            $plans = json_decode($plans, true) ?: [];
        }

        return [
            'id' => (int) $order->id,
            'quotation_id' => (int) $order->quotation_id,
            'lead_id' => $order->lead_id ? (int) $order->lead_id : null,
            'order_no' => $order->order_no,
            'company_name' => $order->company_name,
            'customer_name' => $order->customer_name,
            'email' => $order->email,
            'employee' => $order->employee,
            'domain_name' => $order->domain_name,
            'plan_name' => $order->plan_name,
            'quantity' => $order->quantity ? (int) $order->quantity : null,
            'total_amount' => (float) $order->total_amount,
            'period' => $order->period,
            'status' => $order->status,
            'plans' => is_array($plans) ? $plans : [],
            'po_mode' => $order->po_mode,
            'po_number' => $order->po_number,
            'po_date' => $order->po_date,
            'po_amount' => $order->po_amount !== null ? (float) $order->po_amount : null,
            'po_document_url' => $order->po_document_url,
            'po_journey_status' => $order->po_journey_status,
            'received_at' => $order->created_at,
            'updated_at' => $order->updated_at,
            'details_api' => route('crm.account-team.orders.show', $order->id),
        ];
    }

    public function monthlyTarget(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $user = $request->user('crm') ?: auth('crm')->user();
        if (!$user instanceof CrmUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Monthly target fetched successfully.',
            'data' => $this->buildMonthlyTargetPayload($request, $user),
        ]);
    }

    /**
     * Team performance period only (from/to are for account summary).
     *
     * @return array{0:?Carbon,1:?Carbon,2:string}
     */
    protected function resolvePeriod(Request $request, Carbon $today): array
    {
        $period = strtolower(trim((string) $request->input('period', '7d')));
        if (!in_array($period, ['today', '7d', 'month', 'last_month'], true)) {
            $period = '7d';
        }

        return match ($period) {
            'today' => [$today->copy()->startOfDay(), $today->copy()->endOfDay(), 'today'],
            'month', 'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                'month',
            ],
            default => [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay(), '7d'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildMonthlyTargetPayload(Request $request, ?CrmUser $authUser): array
    {
        $monthStart = $this->resolveTargetMonthStart($request);
        $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();
        $employeeId = (int) $request->input('employee_id', 0);
        $teamManager = $request->attributes->get('crm_team_scope_user');
        // SM with no employee_id → whole team target (self + SEs under manager)
        $useTeam = $teamManager instanceof CrmUser && $employeeId <= 0;

        if ($useTeam) {
            $members = $teamManager->teamMemberUsers();
            $targetAmount = 0.0;
            $achievedAmount = 0.0;
            foreach ($members as $member) {
                $targetAmount += $this->parseMoneyNumber($member->revenue_target ?? null);
                $achievedAmount += $this->employeeWonRevenueForRange($member, $monthStart, $monthEnd);
            }
            $employee = $teamManager;
            $scope = 'team';
        } else {
            $employee = $this->resolveTargetEmployee($request, $authUser);
            $targetAmount = $this->parseMoneyNumber($employee?->revenue_target ?? null);
            $achievedAmount = $this->employeeWonRevenueForRange($employee, $monthStart, $monthEnd);
            $scope = 'employee';
        }

        $percent = $targetAmount > 0
            ? round(min(100, ($achievedAmount / $targetAmount) * 100), 1)
            : ($achievedAmount > 0 ? 100.0 : 0.0);
        $remaining = max(0, $targetAmount - $achievedAmount);

        return [
            'title' => 'Monthly Target',
            'scope' => $scope,
            'period' => $monthStart->format('M Y'),
            'period_label' => '(' . $monthStart->format('M Y') . ')',
            'month' => $monthStart->format('Y-m'),
            'from' => $monthStart->toDateString(),
            'to' => $monthEnd->toDateString(),
            'currency' => 'INR',
            'currency_symbol' => '₹',
            // Big number on the card
            'amount' => round($achievedAmount, 2),
            'amount_label' => $this->formatInr($achievedAmount),
            'achieved' => round($achievedAmount, 2),
            'achieved_label' => $this->formatInr($achievedAmount, 0),
            'target' => round($targetAmount, 2),
            'target_label' => $this->formatInr($targetAmount, 0),
            'remaining' => round($remaining, 2),
            'remaining_label' => $this->formatInr($remaining, 0),
            'percent' => $percent,
            'progress' => $percent,
            'status_text' => 'achieved ' . $this->formatInr($achievedAmount, 0)
                . ' of ' . $this->formatInr($targetAmount, 0),
            'employee' => $employee ? [
                'id' => (int) $employee->id,
                'name' => $employee->name,
                'role' => $employee->role,
                'revenue_target' => $useTeam ? $targetAmount : $employee->revenue_target,
            ] : null,
        ];
    }

    protected function resolveTargetMonthStart(Request $request): Carbon
    {
        $raw = trim((string) $request->input('month', ''));
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $raw, $m)) {
            return Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
        }

        $year = (int) $request->input('year', 0);
        $monthNum = (int) $request->input('month_number', $request->input('month_num', 0));
        if ($year >= 2000 && $monthNum >= 1 && $monthNum <= 12) {
            return Carbon::create($year, $monthNum, 1)->startOfMonth();
        }

        return Carbon::today()->startOfMonth();
    }

    protected function resolveTargetEmployee(Request $request, ?CrmUser $authUser): ?CrmUser
    {
        $owner = $request->attributes->get('crm_own_scope_user');
        if ($owner instanceof CrmUser) {
            return $owner;
        }

        $employeeId = (int) $request->input('employee_id', 0);
        if ($employeeId > 0 && $authUser) {
            $teamManager = $request->attributes->get('crm_team_scope_user');
            if ($teamManager instanceof CrmUser) {
                $member = $teamManager->teamMemberUsers()->firstWhere('id', $employeeId);

                return $member ?: $authUser;
            }

            $family = \App\Support\CrmPermissions::roleFamily($authUser->role ?? null);
            if (in_array($family, ['admin', 'sales_manager'], true)
                || \App\Support\CrmPermissions::isAdminRole($authUser->role ?? null)) {
                return CrmUser::query()->find($employeeId) ?: $authUser;
            }
        }

        return $authUser;
    }

    /** Achieved = sum of active crm_orders only (not pending deals / approved quotes). */
    protected function employeeWonRevenueForRange(?CrmUser $employee, Carbon $from, Carbon $to): float
    {
        if (!$employee) {
            return 0.0;
        }

        try {
            if (!Schema::connection('pgsql_crm')->hasTable('crm_orders')) {
                return 0.0;
            }
        } catch (\Throwable $e) {
            return 0.0;
        }

        $quoteIds = Quotation::query()
            ->forEmployee($employee)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        $keys = array_values(array_unique(array_filter(array_map(
            static fn ($k) => strtolower(trim((string) $k)),
            Lead::assigneeKeys($employee)
        ))));

        if ($quoteIds === [] && $keys === []) {
            return 0.0;
        }

        // Active orders only; refunded deals must not count toward SE monthly target.
        $query = DB::connection('pgsql_crm')->table('crm_orders as o')
            ->leftJoin('quotations as q', 'q.id', '=', 'o.quotation_id')
            ->whereRaw("LOWER(TRIM(COALESCE(o.status, ''))) = 'active'")
            ->whereRaw("LOWER(TRIM(COALESCE(q.payment_status, ''))) NOT IN ('refunded', 'refund')")
            ->where(function ($q) use ($quoteIds, $keys) {
                if ($quoteIds !== []) {
                    $q->whereIn('o.quotation_id', $quoteIds);
                }
                foreach ($keys as $i => $key) {
                    $method = ($i === 0 && $quoteIds === []) ? 'whereRaw' : 'orWhereRaw';
                    $q->{$method}('LOWER(TRIM(COALESCE(o.employee, \'\'))) = ?', [$key]);
                }
            });

        $hasStart = Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'start_date');
        $orders = $query->get([
            'o.id',
            'o.total_amount',
            'o.created_at',
            'o.updated_at',
            ...($hasStart ? ['o.start_date'] : []),
        ]);

        return (float) $orders->filter(function ($order) use ($from, $to, $hasStart) {
            $when = null;
            if ($hasStart && !empty($order->start_date)) {
                $when = $order->start_date;
            } elseif (!empty($order->created_at)) {
                $when = $order->created_at;
            } elseif (!empty($order->updated_at)) {
                $when = $order->updated_at;
            }
            if (!$when) {
                return false;
            }
            $d = Carbon::parse($when);

            return $d->gte($from) && $d->lte($to);
        })->sum(fn ($order) => (float) ($order->total_amount ?? 0));
    }

    protected function parseMoneyNumber($value): float
    {
        $raw = preg_replace('/[^0-9.]/', '', (string) ($value ?? ''));

        return $raw !== '' && $raw !== null ? (float) $raw : 0.0;
    }

    protected function formatInr(float $amount, int $decimals = 2): string
    {
        $num = number_format($amount, $decimals, '.', '');
        $parts = explode('.', $num);
        $whole = $parts[0];
        $sign = '';
        if (str_starts_with($whole, '-')) {
            $sign = '-';
            $whole = substr($whole, 1);
        }

        $lastThree = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest . ',' . $lastThree;
        }

        $formatted = $sign . $whole;
        if ($decimals > 0) {
            $formatted .= '.' . ($parts[1] ?? str_repeat('0', $decimals));
        }

        return '₹' . $formatted;
    }
}
