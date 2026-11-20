<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\DashboardController as WebDashboardController;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends WebDashboardController
{
    /**
     * Full CRM dashboard — same sections as web /crm/dashboard.
     * Query period=today|7d|month applies ONLY to team_performance.
     */
    public function index(Request $request = null)
    {
        $request = $request ?: request();
        $today = Carbon::today();
        // Period filter is only for TEAM PERFORMANCE (not account summary / approvals / activities)
        [$teamFrom, $teamTo, $period] = $this->resolvePeriod($request, $today);

        $totalLeads = Lead::count();

        $pendingFollowUps = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '>=', $today)
            ->count();

        $newLeadAssignments = Lead::query()
            ->where(function ($q) {
                $q->whereNull('assigned_to')->orWhere('assigned_to', '');
            })
            ->count();

        $pendingQuotations = Quotation::query()
            ->where('invoice_status', 'pending')
            ->count();

        $meetingsScheduled = 0;

        $overdueTasks = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<', $today)
            ->count();

        $discountApprovals = Quotation::where('discount_status', 'pending')->count();
        $quotationApprovals = $pendingQuotations;
        $leadAssignmentRequests = 0;

        $team = CrmUser::query()
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereIn('status', ['active', 'Active', '1', 1]);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'avatar', 'profile_image'])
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
                    'role' => ucwords(str_replace('_', ' ', (string) ($member->role ?? ''))),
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

        $recentActivities = Lead::query()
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
                ],
                // Account Summary cards (same as web) — NOT affected by period filter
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
                // Flat summary (backward compatible)
                'summary' => [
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
     * @return array{0:?Carbon,1:?Carbon,2:string}
     */
    protected function resolvePeriod(Request $request, Carbon $today): array
    {
        $period = strtolower(trim((string) $request->input('period', '7d')));
        if ($request->filled('from') || $request->filled('to')) {
            $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : null;
            $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : $today->copy()->endOfDay();
            if ($from && $to && $from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return [$from, $to, 'custom'];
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
}
