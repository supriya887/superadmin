<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use App\Support\CrmPermissions;
use App\Traits\ScopesCrmOwnData;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    use ScopesCrmOwnData;

    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $today = Carbon::today();

        // Account Summary — optional From / To date filter
        [$summaryFrom, $summaryTo] = $this->resolveSummaryDateRange($request, $today);
        $summaryFromDate = $summaryFrom?->toDateString();
        $summaryToDate = $summaryTo?->toDateString();

        $leadsQ = Lead::query();
        $quotesQ = Quotation::query();
        $this->applyAssigneeListScope($leadsQ, $request);
        $this->applyAssigneeListScope($quotesQ, $request);
        $this->applyCreatedAtRange($leadsQ, $summaryFrom, $summaryTo);
        $this->applyCreatedAtRange($quotesQ, $summaryFrom, $summaryTo);

        $totalLeads = (clone $leadsQ)->count();

        $pendingFollowUpsQ = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '>=', $today);
        $this->applyAssigneeListScope($pendingFollowUpsQ, $request);
        $this->applyFollowUpDateRange($pendingFollowUpsQ, $summaryFrom, $summaryTo);
        $pendingFollowUps = $pendingFollowUpsQ->count();

        $scopedUser = $request->attributes->get('crm_own_scope_user')
            ?: $request->attributes->get('crm_team_scope_user');
        $newLeadAssignments = $scopedUser instanceof CrmUser
            ? 0
            : Lead::query()
                ->whereNull('assigned_to')
                ->when($summaryFrom || $summaryTo, function ($q) use ($summaryFrom, $summaryTo) {
                    $this->applyCreatedAtRange($q, $summaryFrom, $summaryTo);
                })
                ->count();

        $pendingQuotations = (clone $quotesQ)->where('invoice_status', 'pending')->count();
        $meetingsScheduled = 0;

        $overdueTasksQ = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<', $today);
        $this->applyAssigneeListScope($overdueTasksQ, $request);
        $this->applyFollowUpDateRange($overdueTasksQ, $summaryFrom, $summaryTo);
        $overdueTasks = $overdueTasksQ->count();

        // TEAM PERFORMANCE only — Today / Last 7 days / Last Month (previous calendar month)
        $teamPeriod = strtolower(trim((string) $request->query('period', $request->input('period', '7d'))));
        if (!in_array($teamPeriod, ['today', '7d', 'month'], true)) {
            $teamPeriod = '7d';
        }
        [$teamFrom, $teamTo] = match ($teamPeriod) {
            'today' => [$today->copy()->startOfDay(), $today->copy()->endOfDay()],
            'month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
            ],
            default => [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()],
        };

        $team = $this->salesTeamMembers($request)
            ->map(function ($member) use ($teamFrom, $teamTo) {
                $from = $teamFrom->toDateTimeString();
                $to = $teamTo->toDateTimeString();

                $leadsQuery = Lead::query()
                    ->forEmployee($member)
                    ->where('created_at', '>=', $from)
                    ->where('created_at', '<=', $to);

                $leadCount = (clone $leadsQuery)->count();
                $calling = (clone $leadsQuery)->whereNotNull('follow_up_date')->count();

                $deals = Quotation::query()
                    ->where(function ($query) use ($member) {
                        $query->whereIn('assigned_to', Lead::assigneeKeys($member));
                    })
                    ->where('created_at', '>=', $from)
                    ->where('created_at', '<=', $to)
                    ->count();

                return (object) [
                    'name' => $member->name,
                    'role' => $this->teamRoleLabel($member->role ?? null),
                    'leads' => $leadCount,
                    'calling' => $calling,
                    'deals' => $deals,
                    'conv' => $leadCount > 0 ? round(($deals / $leadCount) * 100) : 0,
                ];
            });
        $discountApprovalsQ = Quotation::query()->where('discount_status', 'pending');
        $this->applyAssigneeListScope($discountApprovalsQ, $request);
        $discountApprovals = $discountApprovalsQ->count();
        $quotationApprovals = $pendingQuotations;
        $leadAssignmentRequests = 0;
        $recentActivitiesQ = Lead::query();
        $this->applyAssigneeListScope($recentActivitiesQ, $request);
        $recentActivities = $recentActivitiesQ
            ->latest('updated_at')
            ->take(5)
            ->get(['name', 'company_name', 'created_at', 'updated_at'])
            ->map(function ($lead) {
                $timestamp = $lead->updated_at ?? $lead->created_at;
                $isNew = $lead->created_at && $lead->updated_at
                    && $lead->created_at->equalTo($lead->updated_at);

                return (object) [
                    'message' => ($isNew ? 'Lead created for ' : 'Lead updated for ')
                        . ($lead->company_name ?: $lead->name),
                    'time' => $timestamp ? $timestamp->diffForHumans() : '',
                ];
            });
        $userName = session('userName', 'Admin');

        return view('superadmin.crm.dashboard', compact(
            'userName',
            'totalLeads',
            'pendingFollowUps',
            'pendingQuotations',
            'meetingsScheduled',
            'overdueTasks',
            'team',
            'teamPeriod',
            'summaryFromDate',
            'summaryToDate',
            'discountApprovals',
            'quotationApprovals',
            'newLeadAssignments',
            'leadAssignmentRequests',
            'recentActivities'
        ));
    }

    /** Parse optional Account Summary from/to dates. */
    protected function resolveSummaryDateRange(Request $request, Carbon $today): array
    {
        $from = null;
        $to = null;

        try {
            if ($request->filled('from')) {
                $from = Carbon::parse($request->input('from'))->startOfDay();
            }
            if ($request->filled('to')) {
                $to = Carbon::parse($request->input('to'))->endOfDay();
            }
        } catch (\Throwable $e) {
            return [null, null];
        }

        if ($from && !$to) {
            $to = $today->copy()->endOfDay();
        }
        if ($to && !$from) {
            $from = $to->copy()->startOfDay();
        }
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    protected function applyCreatedAtRange($query, ?Carbon $from, ?Carbon $to)
    {
        if ($from) {
            $query->where('created_at', '>=', $from->toDateTimeString());
        }
        if ($to) {
            $query->where('created_at', '<=', $to->toDateTimeString());
        }

        return $query;
    }

    protected function applyFollowUpDateRange($query, ?Carbon $from, ?Carbon $to)
    {
        if ($from) {
            $query->whereDate('follow_up_date', '>=', $from->toDateString());
        }
        if ($to) {
            $query->whereDate('follow_up_date', '<=', $to->toDateString());
        }

        return $query;
    }

    public function reports(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $today = Carbon::today();
        $owner = $this->reportScopeOwner($request);

        $leadsQ = Lead::query();
        $this->applyReportOwnerScope($leadsQ, $owner, $request);
        $leads = $leadsQ->get(['id', 'assigned_to', 'lead_source', 'lead_status', 'follow_up_date', 'company_name', 'name']);

        // Reports = new business only (renewals stay in Renewals module)
        $quotesQ = Quotation::query()
            ->where(function ($q) {
                $q->whereNull('deal_type')
                    ->orWhere('deal_type', '')
                    ->orWhere('deal_type', 'new');
            });
        $this->applyReportOwnerScope($quotesQ, $owner, $request);
        $quotes = $quotesQ->get([
            'id', 'lead_id', 'assigned_to', 'company_name', 'total_amount', 'discount',
            'quotation_status', 'invoice_status', 'sent_at', 'created_at',
            'valid_date', 'follow_up_date', 'responded_at', 'deal_type',
        ]);

        $won = $quotes->filter(fn ($quote) => $this->quoteWon($quote));
        $lost = $quotes->filter(fn ($quote) => strtolower(trim((string) $quote->quotation_status)) === 'rejected');
        $open = $quotes->reject(fn ($quote) => $this->quoteWon($quote) || strtolower(trim((string) $quote->quotation_status)) === 'rejected');
        $sent = $open->filter(fn ($quote) => $quote->sent_at);
        $wonAmount = (float) $won->sum('total_amount');
        $pipelineAmount = (float) $open->sum('total_amount');
        $expectedAmount = (float) $sent->sum('total_amount');
        $closed = $won->count() + $lost->count();
        $winRate = $closed > 0 ? round(($won->count() / $closed) * 100, 1) : 0;
        $target = ($wonAmount + $pipelineAmount) > 0
            ? round(($wonAmount / ($wonAmount + $pipelineAmount)) * 100)
            : 0;

        $followups = collect();
        if (Schema::connection('pgsql_crm')->hasTable('lead_followups')) {
            $followupsQ = DB::connection('pgsql_crm')->table('lead_followups')
                ->select('lead_id', DB::raw('count(*) as total'))
                ->groupBy('lead_id');
            if ($owner && $leads->isNotEmpty()) {
                $followupsQ->whereIn('lead_id', $leads->pluck('id')->all());
            } elseif ($owner) {
                $followupsQ->whereRaw('1 = 0');
            }
            $followups = $followupsQ->pluck('total', 'lead_id');
        }

        $colors = ['purple', 'teal', 'blue', 'orange', 'green', 'pink'];
        $search = strtolower(trim((string) $request->input('search', '')));
        // SE → self; Sales Manager → self + reports; Admin → all
        $employees = $this->scopedTeamMembers($request)
            ->values()
            ->map(function ($member, $index) use ($leads, $quotes, $followups, $colors) {
                $keys = array_map('strtolower', Lead::assigneeKeys($member));
                $mine = $leads->filter(function ($lead) use ($keys) {
                    $assigned = strtolower(trim((string) $lead->assigned_to));

                    return $assigned !== '' && in_array($assigned, $keys, true);
                });
                $leadIds = $mine->pluck('id');
                $deals = $quotes->filter(function ($quote) use ($leadIds, $keys) {
                    if ($quote->lead_id && $leadIds->contains($quote->lead_id)) {
                        return true;
                    }

                    return in_array(strtolower(trim((string) $quote->assigned_to)), $keys, true);
                });
                $wonDeals = $deals->filter(fn ($quote) => $this->quoteWon($quote));
                $leadCount = $mine->count();
                $calls = $leadIds->sum(fn ($id) => (int) ($followups[$id] ?? $followups[(string) $id] ?? 0));

                return [
                    'name' => $member->name ?: 'Employee',
                    'role' => ucfirst(str_replace('_', ' ', (string) $member->role)),
                    'leads' => $leadCount,
                    'calls' => $calls,
                    'followups' => $mine->whereNotNull('follow_up_date')->count(),
                    'opps' => $deals->count(),
                    'won' => $wonDeals->count(),
                    'revenue' => $this->money($wonDeals->sum('total_amount')),
                    'conv' => $leadCount > 0 ? round(($wonDeals->count() / $leadCount) * 100, 1) . '%' : '0%',
                    'color' => $colors[$index % count($colors)],
                ];
            })
            ->when($search !== '', function ($rows) use ($search) {
                return $rows->filter(fn ($row) => str_contains(strtolower($row['name'] . ' ' . $row['role']), $search));
            })
            ->sortByDesc('won')
            ->values();

        $monthStart = Carbon::now()->startOfMonth()->subMonths(11);
        $monthTotals = [];
        for ($i = 0; $i < 12; $i++) {
            $point = $monthStart->copy()->addMonths($i);
            $monthTotals[$point->format('Y-m')] = ['label' => $point->format('M'), 'amount' => 0];
        }
        foreach ($won as $quote) {
            $when = $quote->responded_at ?: $quote->created_at;
            if (!$when) {
                continue;
            }
            $key = Carbon::parse($when)->format('Y-m');
            if (isset($monthTotals[$key])) {
                $monthTotals[$key]['amount'] += (float) $quote->total_amount;
            }
        }
        $peak = max(1, collect($monthTotals)->max('amount'));
        $months = collect($monthTotals)->map(fn ($row) => [
            'label' => $row['label'],
            'h' => round(($row['amount'] / $peak) * 100),
        ])->values();

        $sourceGroups = $leads->groupBy(fn ($lead) => trim((string) $lead->lead_source) ?: 'Unknown')
            ->map->count()
            ->sortDesc();
        $topSource = $sourceGroups->keys()->first() ?: '—';
        $topSourceCount = (int) $sourceGroups->first();
        $topSourceShare = $leads->count() > 0 ? round(($topSourceCount / $leads->count()) * 100) : 0;
        $topEmployee = $employees->sortByDesc('won')->first();
        $biggest = $quotes->sortByDesc(fn ($quote) => (float) $quote->total_amount)->first();
        $biggestWon = $won->sortByDesc(fn ($quote) => (float) $quote->total_amount)->first();
        $overdue = $leads->filter(fn ($lead) => $lead->follow_up_date && Carbon::parse($lead->follow_up_date)->lt($today))->count();
        $unassigned = $leads->filter(fn ($lead) => trim((string) $lead->assigned_to) === '')->count();
        $discounted = $quotes->filter(fn ($quote) => (float) $quote->discount > 0)->count();

        $thisMonth = $open->filter(function ($quote) use ($today) {
            $date = $quote->follow_up_date ?: $quote->valid_date;

            return $date && Carbon::parse($date)->isSameMonth($today);
        });
        $thisQuarter = $open->filter(function ($quote) use ($today) {
            $date = $quote->follow_up_date ?: $quote->valid_date;

            return $date && Carbon::parse($date)->isSameQuarter($today);
        });
        $forecastBase = max($pipelineAmount, 1);
        $forecast = [
            ['label' => 'Current Pipeline', 'value' => $this->money($pipelineAmount), 'pct' => $pipelineAmount > 0 ? 100 : 0, 'tone' => 'navy'],
            ['label' => 'Expected Revenue', 'value' => $this->money($expectedAmount), 'pct' => min(100, round(($expectedAmount / $forecastBase) * 100)), 'tone' => 'blue'],
            ['label' => 'Still Valid', 'value' => $this->money($open->filter(fn ($quote) => $quote->valid_date && Carbon::parse($quote->valid_date)->gte($today))->sum('total_amount')), 'pct' => min(100, round(($open->filter(fn ($quote) => $quote->valid_date && Carbon::parse($quote->valid_date)->gte($today))->sum('total_amount') / $forecastBase) * 100)), 'tone' => 'sky'],
            ['label' => 'Closing This Month', 'value' => $this->money($thisMonth->sum('total_amount')), 'pct' => min(100, round(($thisMonth->sum('total_amount') / $forecastBase) * 100)), 'tone' => 'teal'],
            ['label' => 'Closing This Quarter', 'value' => $this->money($thisQuarter->sum('total_amount')), 'pct' => min(100, round(($thisQuarter->sum('total_amount') / $forecastBase) * 100)), 'tone' => 'purple'],
        ];

        $categories = [
            ['icon' => 'trending-up', 'title' => 'Sales Performance', 'desc' => 'Won, lost and open quotation value.', 'tone' => 'teal', 'href' => route('crm.reports.show', 'sales'), 'export' => route('crm.reports.export', 'sales'), 'links' => [
                ['text' => 'Pipeline (' . $open->count() . ')', 'href' => route('crm.reports.show', 'pipeline'), 'export' => route('crm.reports.export', 'pipeline')],
                ['text' => 'Won deals (' . $won->count() . ')', 'href' => route('crm.reports.show', 'won'), 'export' => route('crm.reports.export', 'won')],
                ['text' => 'Lost deals (' . $lost->count() . ')', 'href' => route('crm.reports.show', 'lost'), 'export' => route('crm.reports.export', 'lost')],
            ]],
            ['icon' => 'users', 'title' => 'Lead Performance', 'desc' => 'Lead volume, source and assignment.', 'tone' => 'purple', 'href' => route('crm.reports.show', 'leads'), 'export' => route('crm.reports.export', 'leads'), 'links' => [
                ['text' => 'Top source (' . $topSourceCount . ')', 'href' => route('crm.reports.show', 'sources'), 'export' => route('crm.reports.export', 'sources')],
                ['text' => 'Conversion (' . $winRate . '%)', 'href' => route('crm.reports.show', 'conversion'), 'export' => route('crm.reports.export', 'conversion')],
                ['text' => 'Unassigned (' . $unassigned . ')', 'href' => route('crm.reports.show', 'unassigned'), 'export' => route('crm.reports.export', 'unassigned')],
            ]],
            ['icon' => 'briefcase', 'title' => 'Deal / Opportunity', 'desc' => 'Open new-business quotations in the pipeline.', 'tone' => 'orange', 'href' => route('crm.reports.show', 'deals'), 'export' => route('crm.reports.export', 'deals'), 'links' => [
                ['text' => 'By stage (' . $open->count() . ')', 'href' => route('crm.reports.show', 'deals'), 'export' => route('crm.reports.export', 'deals')],
                ['text' => 'This month (' . $thisMonth->count() . ')', 'href' => route('crm.reports.show', 'deals-month'), 'export' => route('crm.reports.export', 'deals-month')],
                ['text' => 'This quarter (' . $thisQuarter->count() . ')', 'href' => route('crm.reports.show', 'deals-quarter'), 'export' => route('crm.reports.export', 'deals-quarter')],
            ]],
            ['icon' => 'file-text', 'title' => 'Quotations', 'desc' => 'New quotations — sent, approved and discounted.', 'tone' => 'yellow', 'href' => route('crm.reports.show', 'quotations'), 'export' => route('crm.reports.export', 'quotations'), 'links' => [
                ['text' => 'Sent (' . $sent->count() . ')', 'href' => route('crm.reports.show', 'sent'), 'export' => route('crm.reports.export', 'sent')],
                ['text' => 'Approved (' . $won->count() . ')', 'href' => route('crm.reports.show', 'won'), 'export' => route('crm.reports.export', 'won')],
                ['text' => 'Discounted (' . $discounted . ')', 'href' => route('crm.reports.show', 'discounted'), 'export' => route('crm.reports.export', 'discounted')],
            ]],
            ['icon' => 'activity', 'title' => 'Activities', 'desc' => 'Follow-ups logged against leads.', 'tone' => 'purple', 'href' => route('crm.reports.show', 'activities'), 'export' => route('crm.reports.export', 'activities'), 'links' => [
                ['text' => 'Logged (' . (int) $followups->sum() . ')', 'href' => route('crm.reports.show', 'activities'), 'export' => route('crm.reports.export', 'activities')],
                ['text' => 'Scheduled (' . $leads->whereNotNull('follow_up_date')->count() . ')', 'href' => route('crm.reports.show', 'scheduled'), 'export' => route('crm.reports.export', 'scheduled')],
                ['text' => 'Overdue (' . $overdue . ')', 'href' => route('crm.reports.show', 'overdue'), 'export' => route('crm.reports.export', 'overdue')],
            ]],
        ];

        $allReports = [
            ['key' => 'sales', 'title' => 'Sales Performance', 'group' => 'Sales', 'count' => $quotes->count()],
            ['key' => 'pipeline', 'title' => 'Open Pipeline', 'group' => 'Sales', 'count' => $open->count()],
            ['key' => 'won', 'title' => 'Won Deals', 'group' => 'Sales', 'count' => $won->count()],
            ['key' => 'lost', 'title' => 'Lost Deals', 'group' => 'Sales', 'count' => $lost->count()],
            ['key' => 'leads', 'title' => 'Lead Performance', 'group' => 'Leads', 'count' => $leads->count()],
            ['key' => 'sources', 'title' => 'Lead Sources', 'group' => 'Leads', 'count' => $sourceGroups->count()],
            ['key' => 'conversion', 'title' => 'Converted Leads', 'group' => 'Leads', 'count' => $leads->filter(fn ($lead) => $won->pluck('lead_id')->filter()->contains($lead->id))->count()],
            ['key' => 'unassigned', 'title' => 'Unassigned Leads', 'group' => 'Leads', 'count' => $unassigned],
            ['key' => 'deals', 'title' => 'Deal / Opportunity', 'group' => 'Deals', 'count' => $open->count()],
            ['key' => 'deals-month', 'title' => 'Closing This Month', 'group' => 'Deals', 'count' => $thisMonth->count()],
            ['key' => 'deals-quarter', 'title' => 'Closing This Quarter', 'group' => 'Deals', 'count' => $thisQuarter->count()],
            ['key' => 'quotations', 'title' => 'All Quotations', 'group' => 'Quotations', 'count' => $quotes->count()],
            ['key' => 'sent', 'title' => 'Sent Quotations', 'group' => 'Quotations', 'count' => $sent->count()],
            ['key' => 'discounted', 'title' => 'Discounted Quotations', 'group' => 'Quotations', 'count' => $discounted],
            ['key' => 'activities', 'title' => 'Activities', 'group' => 'Activities', 'count' => (int) $followups->sum()],
            ['key' => 'scheduled', 'title' => 'Scheduled Follow-ups', 'group' => 'Activities', 'count' => $leads->whereNotNull('follow_up_date')->count()],
            ['key' => 'overdue', 'title' => 'Overdue Follow-ups', 'group' => 'Activities', 'count' => $overdue],
            ['key' => 'employees', 'title' => 'Employee Performance', 'group' => 'Team', 'count' => $employees->count()],
        ];
        $allReports = collect($allReports)->map(function ($row) {
            $row['href'] = route('crm.reports.show', $row['key']);
            $row['export'] = route('crm.reports.export', $row['key']);

            return $row;
        })->all();

        $insights = [
            ['label' => 'Top Lead Source', 'value' => $topSource, 'meta' => $topSourceShare . '% of leads', 'tone' => 'blue'],
            ['label' => 'Top Employee', 'value' => $topEmployee['name'] ?? '—', 'meta' => ($topEmployee['won'] ?? 0) . ' won deals', 'tone' => 'teal'],
            ['label' => 'Highest Value Deal', 'value' => $biggest ? $this->money($biggest->total_amount) : '₹0', 'meta' => $biggest ? ($biggest->company_name ?: 'Quotation') : 'No quotations yet', 'tone' => 'purple'],
            ['label' => 'Highest Won Deal', 'value' => $biggestWon ? $this->money($biggestWon->total_amount) : '₹0', 'meta' => $biggestWon ? (($biggestWon->company_name ?: 'Quotation') . ($biggestWon->responded_at ? ' · ' . Carbon::parse($biggestWon->responded_at)->format('d M Y') : '')) : 'No won deals yet', 'tone' => 'orange'],
            ['label' => 'Follow-up Tasks', 'value' => $overdue . ' overdue', 'meta' => $overdue > 0 ? 'Need attention' : 'None overdue', 'tone' => 'yellow'],
        ];

        return view('superadmin.crm.reports', [
            'totalSales' => $this->money($wonAmount),
            'wonDeals' => $won->count(),
            'lostDeals' => $lost->count(),
            'winRate' => $winRate . '%',
            'pipelineValue' => $this->money($pipelineAmount),
            'expectedRevenue' => $this->money($expectedAmount),
            'targetAchievement' => $target . '%',
            'yearRevenue' => $this->money(collect($monthTotals)->sum('amount')),
            'months' => $months,
            'employees' => $employees,
            'categories' => $categories,
            'allReports' => $allReports,
            'insights' => $insights,
            'forecast' => $forecast,
            'scopeLabel' => $owner
                ? 'New business only · Your data only'
                : 'New business only',
            'scoped_to' => $owner ? [
                'id' => (int) $owner->id,
                'name' => $owner->name,
            ] : null,
        ]);
    }

    public function reportShow(Request $request, string $report)
    {
        $page = $this->reportPage($report, $request);
        abort_unless($page, 404);

        return view('superadmin.crm.reports.show', $page);
    }

    public function reportExport(Request $request, string $report)
    {
        $page = $this->reportPage($report, $request);
        abort_unless($page, 404);

        $format = strtolower(trim((string) $request->input('format', 'csv')));
        if (!in_array($format, ['csv', 'xlsx', 'xls', 'pdf'], true)) {
            $format = 'csv';
        }

        $columns = $page['columns'];
        $exportRows = collect($page['export_rows'] ?? []);
        $title = (string) ($page['title'] ?? $report);
        $stamp = now()->format('Y-m-d');

        if ($format === 'pdf') {
            $html = view('superadmin.crm.reports.export_pdf', [
                'title' => $title,
                'columns' => $columns,
                'rows' => $exportRows,
                'generatedAt' => now()->format('d M Y, h:i A'),
            ])->render();

            $binary = $this->reportHtmlToPdf($html);
            abort_unless($binary, 500, 'PDF generation failed.');

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="crm-' . $report . '-' . $stamp . '.pdf"',
            ]);
        }

        if (in_array($format, ['xlsx', 'xls'], true)) {
            $xml = $this->reportRowsToExcelXml($title, $columns, $exportRows);

            return response($xml, 200, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="crm-' . $report . '-' . $stamp . '.xls"',
            ]);
        }

        return response()->streamDownload(function () use ($columns, $exportRows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, $columns);
            foreach ($exportRows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'crm-' . $report . '-' . $stamp . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function reportPage(string $report, ?Request $request = null): ?array
    {
        $request = $request ?: request();
        $today = Carbon::today();
        $from = $request->filled('from') ? $request->input('from') : null;
        $to = $request->filled('to') ? $request->input('to') : null;
        $employee = trim((string) $request->input('employee', $request->input('assigned_to', '')));
        $status = trim((string) $request->input('status', ''));
        $source = trim((string) $request->input('source', ''));
        $search = trim((string) $request->input('search', $request->input('name', '')));
        $dateType = trim((string) $request->input('date_type', 'created'));
        if (!in_array($dateType, ['created', 'follow_up', 'updated', 'valid'], true)) {
            $dateType = 'created';
        }

        $this->applyOwnDataFilter($request);
        $owner = $this->reportScopeOwner($request);
        $teamManager = $request->attributes->get('crm_team_scope_user');
        // SE: locked to self. SM: may filter one team member. Admin: any.
        if ($owner && !($teamManager instanceof CrmUser)) {
            $employee = trim((string) ($owner->name ?? ''));
        } elseif ($teamManager instanceof CrmUser && $employee !== '') {
            $member = $this->crmResolveTeamMember($teamManager, $employee);
            $employee = $member ? trim((string) $member->name) : '';
        }

        $leadsQ = Lead::query();
        $this->applyReportOwnerScope($leadsQ, $owner, $request);
        $leads = $leadsQ->get([
            'id', 'name', 'company_name', 'email', 'mobile', 'lead_source', 'lead_status',
            'assigned_to', 'follow_up_date', 'created_at', 'updated_at',
        ]);

        $quotesQ = Quotation::query()
            ->where(function ($q) {
                $q->whereNull('deal_type')
                    ->orWhere('deal_type', '')
                    ->orWhere('deal_type', 'new');
            });
        $this->applyReportOwnerScope($quotesQ, $owner, $request);
        $quotes = $quotesQ->get([
            'id', 'quotation_no', 'lead_id', 'company_name', 'name', 'total_amount', 'discount',
            'quotation_status', 'invoice_status', 'sent_at', 'created_at', 'updated_at', 'valid_date',
            'follow_up_date', 'deal_type', 'assigned_to',
        ]);

        $quoteDateCol = match ($dateType) {
            'follow_up' => 'follow_up_date',
            'updated' => 'updated_at',
            'valid' => 'valid_date',
            default => 'created_at',
        };
        $leadDateCol = match ($dateType) {
            'follow_up' => 'follow_up_date',
            'updated' => 'updated_at',
            default => 'created_at',
        };

        $quotes = $quotes->filter(function ($quote) use ($from, $to, $employee, $status, $search, $quoteDateCol) {
            if ($from || $to) {
                $raw = $quote->{$quoteDateCol} ?? null;
                if (!$raw) {
                    return false;
                }
                $d = Carbon::parse($raw)->toDateString();
                if ($from && $d < $from) {
                    return false;
                }
                if ($to && $d > $to) {
                    return false;
                }
            }
            if ($employee !== '') {
                if (strcasecmp(trim((string) $quote->assigned_to), $employee) !== 0) {
                    return false;
                }
            }
            if ($status !== '') {
                $label = $this->quoteStatusLabel($quote);
                if (strcasecmp($label, $status) !== 0) {
                    return false;
                }
            }
            if ($search !== '') {
                $hay = strtolower(($quote->company_name ?? '') . ' ' . ($quote->name ?? '') . ' ' . ($quote->quotation_no ?? ''));
                if (!str_contains($hay, strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->values();

        $leads = $leads->filter(function ($lead) use ($from, $to, $employee, $status, $source, $search, $leadDateCol) {
            if ($from || $to) {
                $raw = $lead->{$leadDateCol} ?? null;
                if (!$raw) {
                    return false;
                }
                $d = Carbon::parse($raw)->toDateString();
                if ($from && $d < $from) {
                    return false;
                }
                if ($to && $d > $to) {
                    return false;
                }
            }
            if ($employee !== '' && strcasecmp(trim((string) $lead->assigned_to), $employee) !== 0) {
                return false;
            }
            if ($status !== '' && strcasecmp(trim((string) ($lead->lead_status ?: 'New')), $status) !== 0) {
                return false;
            }
            if ($source !== '' && strcasecmp(trim((string) ($lead->lead_source ?: '')), $source) !== 0) {
                return false;
            }
            if ($search !== '') {
                $hay = strtolower(($lead->company_name ?? '') . ' ' . ($lead->name ?? '') . ' ' . ($lead->email ?? '') . ' ' . ($lead->mobile ?? ''));
                if (!str_contains($hay, strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->values();

        $wonIds = $quotes->filter(fn ($quote) => $this->quoteWon($quote))->pluck('lead_id')->filter();

        $quoteRows = function ($items) {
            return $items->sortByDesc('id')->values()->map(function ($quote) {
                $status = $this->quoteStatusLabel($quote);

                return [
                    'cells' => [
                        ['text' => $quote->quotation_no ?: ('#' . $quote->id), 'href' => route('crm.quotations.show', $quote->id)],
                        ['text' => $quote->company_name ?: ($quote->name ?: '—')],
                        ['text' => $quote->assigned_to ?: 'Unassigned'],
                        ['text' => $status],
                        ['text' => $this->money($quote->total_amount)],
                        ['text' => (float) $quote->discount > 0 ? $this->money($quote->discount) : '—'],
                        ['text' => optional($quote->created_at)->format('d M Y') ?: '—'],
                        ['text' => $quote->valid_date ? Carbon::parse($quote->valid_date)->format('d M Y') : '—'],
                    ],
                    'export' => [
                        $quote->quotation_no ?: ('#' . $quote->id),
                        $quote->company_name ?: ($quote->name ?: ''),
                        $quote->assigned_to ?: 'Unassigned',
                        $status,
                        (string) ((float) $quote->total_amount),
                        (string) ((float) $quote->discount),
                        optional($quote->created_at)->format('Y-m-d') ?: '',
                        $quote->valid_date ? Carbon::parse($quote->valid_date)->format('Y-m-d') : '',
                    ],
                ];
            });
        };

        $leadRows = function ($items) {
            return $items->sortByDesc('id')->values()->map(function ($lead) {
                return [
                    'cells' => [
                        ['text' => $lead->company_name ?: ($lead->name ?: 'Lead'), 'href' => route('crm.leads.show', $lead->id)],
                        ['text' => $lead->email ?: '—'],
                        ['text' => $lead->mobile ?: '—'],
                        ['text' => $lead->lead_source ?: '—'],
                        ['text' => $lead->lead_status ?: 'New'],
                        ['text' => $lead->assigned_to ?: 'Unassigned'],
                        ['text' => $lead->follow_up_date ? Carbon::parse($lead->follow_up_date)->format('d M Y') : '—'],
                        ['text' => optional($lead->created_at)->format('d M Y') ?: '—'],
                    ],
                    'export' => [
                        $lead->company_name ?: ($lead->name ?: 'Lead'),
                        $lead->email ?: '',
                        $lead->mobile ?: '',
                        $lead->lead_source ?: '',
                        $lead->lead_status ?: 'New',
                        $lead->assigned_to ?: 'Unassigned',
                        $lead->follow_up_date ? Carbon::parse($lead->follow_up_date)->format('Y-m-d') : '',
                        optional($lead->created_at)->format('Y-m-d') ?: '',
                    ],
                ];
            });
        };

        $open = $quotes->reject(fn ($quote) => $this->quoteWon($quote) || strtolower(trim((string) $quote->quotation_status)) === 'rejected');
        $quoteColumns = ['Quotation', 'Customer', 'Assigned', 'Status', 'Amount', 'Discount', 'Created', 'Valid Until'];
        $leadColumns = ['Customer', 'Email', 'Mobile', 'Source', 'Status', 'Assigned', 'Follow-up', 'Created'];

        $wrap = function (string $title, array $columns, $mapped, array $kpis = []) use ($request, $dateType, $from, $to, $employee, $status, $source, $search, $report, $owner, $leads) {
            $mapped = collect($mapped);
            $rows = $mapped->map(fn ($row) => $row['cells'])->values();
            $exportRows = $mapped->map(fn ($row) => $row['export'])->values();
            $query = array_filter([
                'date_type' => $dateType,
                'from' => $from,
                'to' => $to,
                'employee' => $employee ?: null,
                'status' => $status ?: null,
                'source' => $source ?: null,
                'search' => $search ?: null,
            ]);

            return [
                'key' => $report,
                'title' => $title,
                'subtitle' => 'New business only · Detailed report',
                'columns' => $columns,
                'rows' => $rows,
                'export_rows' => $exportRows,
                'chart' => $this->reportChartPayload($columns, $exportRows, $report),
                'kpis' => $kpis,
                'filters' => [
                    'date_type' => $dateType,
                    'from' => $from,
                    'to' => $to,
                    'employee' => $employee !== '' ? $employee : null,
                    'status' => $status !== '' ? $status : null,
                    'source' => $source !== '' ? $source : null,
                    'search' => $search !== '' ? $search : null,
                ],
                'filter_options' => [
                    'employees' => $this->scopedTeamMembers($request)
                        ->pluck('name')
                        ->filter()
                        ->values()
                        ->all(),
                    'quote_statuses' => ['Open', 'Sent', 'Won', 'Lost'],
                    'lead_statuses' => $leads->pluck('lead_status')->filter()->unique()->sort()->values()->all()
                        ?: ['New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing'],
                    'sources' => $leads->pluck('lead_source')->filter()->unique()->sort()->values()->all(),
                    'date_types' => [
                        ['key' => 'created', 'label' => 'Created Date'],
                        ['key' => 'follow_up', 'label' => 'Follow Up Date'],
                        ['key' => 'updated', 'label' => 'Updated Date'],
                        ['key' => 'valid', 'label' => 'Valid Date'],
                    ],
                ],
                'export_url' => route('crm.reports.export', array_merge(['report' => $report], $query)),
                'export_xlsx_url' => route('crm.reports.export', array_merge(['report' => $report, 'format' => 'xlsx'], $query)),
                'export_pdf_url' => route('crm.reports.export', array_merge(['report' => $report, 'format' => 'pdf'], $query)),
                'query' => $request->query(),
            ];
        };

        $quoteKpis = function ($items) {
            $items = collect($items);
            $won = $items->filter(fn ($q) => $this->quoteWon($q));
            $lost = $items->filter(fn ($q) => strtolower(trim((string) $q->quotation_status)) === 'rejected');
            $open = $items->reject(fn ($q) => $this->quoteWon($q) || strtolower(trim((string) $q->quotation_status)) === 'rejected');

            return [
                ['label' => 'Records', 'value' => (string) $items->count(), 'tone' => 'blue'],
                ['label' => 'Total Value', 'value' => $this->money($items->sum('total_amount')), 'tone' => 'teal'],
                ['label' => 'Won', 'value' => (string) $won->count(), 'tone' => 'green'],
                ['label' => 'Pipeline', 'value' => $this->money($open->sum('total_amount')), 'tone' => 'purple'],
                ['label' => 'Lost', 'value' => (string) $lost->count(), 'tone' => 'orange'],
            ];
        };

        $leadKpis = function ($items) {
            $items = collect($items);

            return [
                ['label' => 'Leads', 'value' => (string) $items->count(), 'tone' => 'blue'],
                ['label' => 'Assigned', 'value' => (string) $items->filter(fn ($l) => trim((string) $l->assigned_to) !== '')->count(), 'tone' => 'teal'],
                ['label' => 'Unassigned', 'value' => (string) $items->filter(fn ($l) => trim((string) $l->assigned_to) === '')->count(), 'tone' => 'orange'],
                ['label' => 'With Follow-up', 'value' => (string) $items->whereNotNull('follow_up_date')->count(), 'tone' => 'purple'],
            ];
        };

        return match ($report) {
            'sales', 'quotations' => $wrap(
                $report === 'sales' ? 'Sales Performance' : 'Quotations',
                $quoteColumns,
                $quoteRows($quotes),
                $quoteKpis($quotes)
            ),
            'pipeline', 'deals' => $wrap('Open Pipeline', $quoteColumns, $quoteRows($open), $quoteKpis($open)),
            'won' => $wrap('Won Deals', $quoteColumns, $quoteRows($quotes->filter(fn ($q) => $this->quoteWon($q))), $quoteKpis($quotes->filter(fn ($q) => $this->quoteWon($q)))),
            'lost' => $wrap('Lost Deals', $quoteColumns, $quoteRows($quotes->filter(fn ($q) => strtolower(trim((string) $q->quotation_status)) === 'rejected')), $quoteKpis($quotes->filter(fn ($q) => strtolower(trim((string) $q->quotation_status)) === 'rejected'))),
            'sent' => $wrap('Sent Quotations', $quoteColumns, $quoteRows($quotes->filter(fn ($q) => $q->sent_at && !$this->quoteWon($q))), $quoteKpis($quotes->filter(fn ($q) => $q->sent_at && !$this->quoteWon($q)))),
            'discounted' => $wrap('Discounted Quotations', $quoteColumns, $quoteRows($quotes->filter(fn ($q) => (float) $q->discount > 0)), $quoteKpis($quotes->filter(fn ($q) => (float) $q->discount > 0))),
            'deals-month' => $wrap('Closing This Month', $quoteColumns, $quoteRows($open->filter(function ($quote) use ($today) {
                $date = $quote->follow_up_date ?: $quote->valid_date;

                return $date && Carbon::parse($date)->isSameMonth($today);
            })), $quoteKpis($open->filter(function ($quote) use ($today) {
                $date = $quote->follow_up_date ?: $quote->valid_date;

                return $date && Carbon::parse($date)->isSameMonth($today);
            }))),
            'deals-quarter' => $wrap('Closing This Quarter', $quoteColumns, $quoteRows($open->filter(function ($quote) use ($today) {
                $date = $quote->follow_up_date ?: $quote->valid_date;

                return $date && Carbon::parse($date)->isSameQuarter($today);
            })), $quoteKpis($open->filter(function ($quote) use ($today) {
                $date = $quote->follow_up_date ?: $quote->valid_date;

                return $date && Carbon::parse($date)->isSameQuarter($today);
            }))),
            'leads' => $wrap('Lead Performance', $leadColumns, $leadRows($leads), $leadKpis($leads)),
            'sources' => $wrap('Lead Sources', ['Source', 'Leads', 'Share'], $leads->groupBy(fn ($lead) => trim((string) $lead->lead_source) ?: 'Unknown')->map(function ($group, $src) use ($leads) {
                $share = $leads->count() > 0 ? round(($group->count() / $leads->count()) * 100) . '%' : '0%';

                return [
                    'cells' => [
                        ['text' => $src],
                        ['text' => (string) $group->count()],
                        ['text' => $share],
                    ],
                    'export' => [$src, (string) $group->count(), $share],
                ];
            })->sortByDesc(fn ($row) => (int) $row['export'][1])->values(), [
                ['label' => 'Sources', 'value' => (string) $leads->groupBy(fn ($l) => trim((string) $l->lead_source) ?: 'Unknown')->count(), 'tone' => 'blue'],
                ['label' => 'Total Leads', 'value' => (string) $leads->count(), 'tone' => 'teal'],
            ]),
            'conversion' => $wrap('Converted Leads', $leadColumns, $leadRows($leads->filter(fn ($lead) => $wonIds->contains($lead->id))), $leadKpis($leads->filter(fn ($lead) => $wonIds->contains($lead->id)))),
            'unassigned' => $wrap('Unassigned Leads', $leadColumns, $leadRows($leads->filter(fn ($lead) => trim((string) $lead->assigned_to) === '')), $leadKpis($leads->filter(fn ($lead) => trim((string) $lead->assigned_to) === ''))),
            'scheduled' => $wrap('Scheduled Follow-ups', $leadColumns, $leadRows($leads->filter(fn ($lead) => $lead->follow_up_date)), $leadKpis($leads->filter(fn ($lead) => $lead->follow_up_date))),
            'overdue' => $wrap('Overdue Follow-ups', $leadColumns, $leadRows($leads->filter(fn ($lead) => $lead->follow_up_date && Carbon::parse($lead->follow_up_date)->lt($today))), $leadKpis($leads->filter(fn ($lead) => $lead->follow_up_date && Carbon::parse($lead->follow_up_date)->lt($today)))),
            'activities' => $this->activityReport($leads, $wrap, $from, $to, $employee, $search),
            'employees' => $this->employeeReportPage($request, $wrap, $owner),
            default => null,
        };
    }

    protected function employeeReportPage(Request $request, $wrap, $owner = null): array
    {
        $today = Carbon::today();
        $leadsQ = Lead::query();
        $this->applyReportOwnerScope($leadsQ, $owner, $request);
        $leads = $leadsQ->get(['id', 'assigned_to', 'follow_up_date']);

        $quotesQ = Quotation::query()->where(function ($q) {
            $q->whereNull('deal_type')->orWhere('deal_type', '')->orWhere('deal_type', 'new');
        });
        $this->applyReportOwnerScope($quotesQ, $owner, $request);
        $quotes = $quotesQ->get([
            'id', 'lead_id', 'assigned_to', 'total_amount', 'quotation_status', 'invoice_status', 'deal_type',
        ]);

        $followups = collect();
        if (Schema::connection('pgsql_crm')->hasTable('lead_followups')) {
            $followupsQ = DB::connection('pgsql_crm')->table('lead_followups')
                ->select('lead_id', DB::raw('count(*) as total'))
                ->groupBy('lead_id');
            if ($owner && $leads->isNotEmpty()) {
                $followupsQ->whereIn('lead_id', $leads->pluck('id')->all());
            } elseif ($owner) {
                $followupsQ->whereRaw('1 = 0');
            }
            $followups = $followupsQ->pluck('total', 'lead_id');
        }

        $mapped = $this->scopedTeamMembers($request)->map(function ($member) use ($leads, $quotes, $followups) {
            $keys = array_map('strtolower', Lead::assigneeKeys($member));
            $mine = $leads->filter(function ($lead) use ($keys) {
                $assigned = strtolower(trim((string) $lead->assigned_to));

                return $assigned !== '' && in_array($assigned, $keys, true);
            });
            $leadIds = $mine->pluck('id');
            $deals = $quotes->filter(function ($quote) use ($leadIds, $keys) {
                if ($quote->lead_id && $leadIds->contains($quote->lead_id)) {
                    return true;
                }

                return in_array(strtolower(trim((string) $quote->assigned_to)), $keys, true);
            });
            $wonDeals = $deals->filter(fn ($quote) => $this->quoteWon($quote));
            $leadCount = $mine->count();
            $wonCount = $wonDeals->count();
            $calls = $leadIds->sum(fn ($id) => (int) ($followups[$id] ?? $followups[(string) $id] ?? 0));
            $revenue = (float) $wonDeals->sum('total_amount');
            $conv = $leadCount > 0 ? round(($wonCount / $leadCount) * 100, 1) . '%' : '0%';
            $name = $member->name ?: 'Employee';
            $role = ucfirst(str_replace('_', ' ', (string) $member->role));

            return [
                'cells' => [
                    ['text' => $name],
                    ['text' => $role],
                    ['text' => (string) $leadCount],
                    ['text' => (string) $calls],
                    ['text' => (string) $mine->whereNotNull('follow_up_date')->count()],
                    ['text' => (string) $deals->count()],
                    ['text' => (string) $wonCount],
                    ['text' => $this->money($revenue)],
                    ['text' => $conv],
                ],
                'export' => [
                    $name,
                    $role,
                    (string) $leadCount,
                    (string) $calls,
                    (string) $mine->whereNotNull('follow_up_date')->count(),
                    (string) $deals->count(),
                    (string) $wonCount,
                    (string) $revenue,
                    $conv,
                ],
            ];
        })->values();

        return $wrap(
            'Employee Performance',
            ['Employee', 'Role', 'Leads', 'Calls', 'Follow-ups', 'Opportunities', 'Won Deals', 'Revenue', 'Conv %'],
            $mapped,
            [
                ['label' => 'Employees', 'value' => (string) $mapped->count(), 'tone' => 'blue'],
                ['label' => 'As of', 'value' => $today->format('d M Y'), 'tone' => 'teal'],
            ]
        );
    }

    protected function activityReport($leads, $wrap = null, $from = null, $to = null, $employee = '', $search = ''): array
    {
        $columns = ['Customer', 'Assigned', 'Status', 'Note', 'Added'];
        $emptyMapped = collect();
        $build = $wrap ?: function ($title, $columns, $mapped, $kpis = []) {
            $mapped = collect($mapped);

            return [
                'title' => $title,
                'columns' => $columns,
                'rows' => $mapped->map(fn ($r) => $r['cells'])->values(),
                'export_rows' => $mapped->map(fn ($r) => $r['export'])->values(),
                'kpis' => $kpis,
            ];
        };

        if (!Schema::connection('pgsql_crm')->hasTable('lead_followups')) {
            return $build('Activities', $columns, $emptyMapped, [
                ['label' => 'Activities', 'value' => '0', 'tone' => 'blue'],
            ]);
        }

        $byLead = $leads->keyBy('id');
        $query = DB::connection('pgsql_crm')->table('lead_followups')->orderByDesc('id')->limit(500);
        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        $mapped = $query->get()->map(function ($row) use ($byLead, $employee, $search) {
            $lead = $byLead->get($row->lead_id);
            $assigned = $lead ? (string) ($lead->assigned_to ?: '') : '';
            if ($employee !== '' && strcasecmp($assigned, $employee) !== 0) {
                return null;
            }
            $customer = $lead ? ($lead->company_name ?: $lead->name ?: 'Lead') : ('Lead #' . $row->lead_id);
            if ($search !== '' && !str_contains(strtolower($customer . ' ' . ($row->note ?? '')), strtolower($search))) {
                return null;
            }

            return [
                'cells' => [
                    ['text' => $customer, 'href' => $lead ? route('crm.followups.show', $lead->id) : null],
                    ['text' => $assigned !== '' ? $assigned : 'Unassigned'],
                    ['text' => $row->lead_status ?: '—'],
                    ['text' => $row->note ?: '—'],
                    ['text' => $row->created_at ? Carbon::parse($row->created_at)->format('d M Y') : '—'],
                ],
                'export' => [
                    $customer,
                    $assigned !== '' ? $assigned : 'Unassigned',
                    $row->lead_status ?: '',
                    $row->note ?: '',
                    $row->created_at ? Carbon::parse($row->created_at)->format('Y-m-d') : '',
                ],
            ];
        })->filter()->values();

        return $build('Activities', $columns, $mapped, [
            ['label' => 'Activities', 'value' => (string) $mapped->count(), 'tone' => 'blue'],
            ['label' => 'Leads touched', 'value' => (string) $mapped->pluck('export.0')->unique()->count(), 'tone' => 'teal'],
        ]);
    }

    /**
     * Sales Executive → self. Sales Manager → team manager (use forTeam).
     * Prefer request attribute set by applyOwnDataFilter (API).
     */
    protected function reportScopeOwner(?Request $request = null): ?CrmUser
    {
        $request = $request ?: request();
        $team = $request->attributes->get('crm_team_scope_user');
        if ($team instanceof CrmUser) {
            return $team;
        }
        $owner = $request->attributes->get('crm_own_scope_user');
        if ($owner instanceof CrmUser) {
            return $owner;
        }

        try {
            $user = $request->user('crm') ?: auth('crm')->user();
            if (!$user instanceof CrmUser) {
                return null;
            }
            if ($this->crmSeesAll($user)) {
                return null;
            }
            if ($this->crmSeesTeam($user)) {
                $request->attributes->set('crm_team_scope_user', $user);

                return $user;
            }

            return $user;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function applyReportOwnerScope($query, ?CrmUser $owner, ?Request $request = null): void
    {
        $request = $request ?: request();
        if ($request->attributes->get('crm_team_scope_user') instanceof CrmUser || ($owner && $this->crmSeesTeam($owner))) {
            $manager = $request->attributes->get('crm_team_scope_user') ?: $owner;
            $query->forTeam($manager);

            return;
        }
        if ($owner instanceof CrmUser) {
            $query->forEmployee($owner);
        }
    }

    /** Sales people only, for the Team Performance list. */
    protected function salesTeamMembers(?Request $request = null)
    {
        return $this->scopedTeamMembers($request)
            ->filter(fn ($member) => $this->isSalesPerformanceRole($member->role ?? null))
            ->values();
    }

    protected function isSalesPerformanceRole(?string $role): bool
    {
        return in_array(CrmPermissions::roleFamily($role), ['sales_executive', 'sales_manager'], true);
    }

    protected function teamRoleLabel(?string $role): string
    {
        $role = trim((string) $role);

        return $role === '' ? '-' : ucwords(str_replace('_', ' ', $role));
    }

    /** Admin → all active users; SM → team; SE → self. */
    protected function scopedTeamMembers(?Request $request = null)
    {
        $request = $request ?: request();
        $teamManager = $request->attributes->get('crm_team_scope_user');
        if ($teamManager instanceof CrmUser) {
            return $teamManager->teamMemberUsers()->sortBy('name')->values();
        }

        $owner = $request->attributes->get('crm_own_scope_user');
        if ($owner instanceof CrmUser) {
            return collect([$owner]);
        }

        return CrmUser::query()
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereIn('status', ['active', 'Active', '1', 1]);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'avatar', 'profile_image']);
    }

    protected function quoteStatusLabel($quote): string
    {
        if ($this->quoteWon($quote)) {
            return 'Won';
        }
        if (strtolower(trim((string) $quote->quotation_status)) === 'rejected') {
            return 'Lost';
        }

        return $quote->sent_at ? 'Sent' : 'Open';
    }

    protected function quoteWon($quote): bool
    {
        return strtolower(trim((string) $quote->quotation_status)) === 'approved'
            && strtolower(trim((string) $quote->invoice_status)) === 'approved';
    }

    protected function money($amount): string
    {
        $amount = (float) $amount;
        $abs = abs($amount);
        if ($abs >= 10000000) {
            return '₹' . rtrim(rtrim(number_format($amount / 10000000, 2), '0'), '.') . ' Cr';
        }
        if ($abs >= 100000) {
            return '₹' . rtrim(rtrim(number_format($amount / 100000, 1), '0'), '.') . ' L';
        }

        return '₹' . number_format($amount, 0);
    }

    /** Chart labels + numeric values for report detail bar chart. */
    protected function reportChartPayload(array $columns, $exportRows, ?string $report = null): array
    {
        $exportRows = collect($exportRows)->values();
        $colNames = [];
        foreach ($columns as $i => $col) {
            $colNames[$i] = strtolower(trim((string) $col));
        }

        $valueIdx = null;
        foreach ($colNames as $i => $name) {
            if (in_array($name, ['amount', 'revenue', 'total', 'value', 'leads', 'won deals', 'calls', 'follow-ups', 'opportunities', 'conv %'], true)) {
                $valueIdx = $i;
                break;
            }
        }

        // Lead-style lists (Customer/Email/Mobile…): chart by Source or Status counts
        $leadLike = in_array($report, [
            'leads', 'conversion', 'unassigned', 'scheduled', 'overdue', 'activities',
        ], true) || (
            $valueIdx === null
            && in_array('customer', $colNames, true)
            && (in_array('source', $colNames, true) || in_array('status', $colNames, true))
        );

        if ($leadLike) {
            $groupIdx = array_search('source', $colNames, true);
            if ($groupIdx === false) {
                $groupIdx = array_search('status', $colNames, true);
            }
            if ($groupIdx === false) {
                $groupIdx = 0;
            }
            $counts = [];
            foreach ($exportRows as $row) {
                $row = array_values((array) $row);
                $key = trim((string) ($row[$groupIdx] ?? '')) ?: 'Unknown';
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            arsort($counts);
            $counts = array_slice($counts, 0, 24, true);

            return [
                'labels' => array_keys($counts),
                'values' => array_map('floatval', array_values($counts)),
                'label' => $columns[$groupIdx] ?? 'Count',
                'format' => 'count',
            ];
        }

        if ($valueIdx === null) {
            foreach ($exportRows->take(8) as $row) {
                $row = array_values((array) $row);
                foreach ($row as $i => $cell) {
                    // Skip phone-like / id-like pure digit strings longer than typical money
                    $raw = preg_replace('/[^0-9.\-]/', '', (string) $cell);
                    if ($raw === '' || !is_numeric($raw)) {
                        continue;
                    }
                    if (strlen(preg_replace('/\D/', '', (string) $cell)) >= 10) {
                        continue; // mobile numbers
                    }
                    $valueIdx = $i;
                    break 2;
                }
            }
        }
        if ($valueIdx === null) {
            $valueIdx = min(1, max(count($columns) - 1, 0));
        }

        $labels = [];
        $values = [];
        foreach ($exportRows->take(24) as $row) {
            $row = array_values((array) $row);
            $labels[] = (string) ($row[0] ?? '');
            $raw = (string) ($row[$valueIdx] ?? '0');
            // Share "45%" → 45
            $values[] = (float) preg_replace('/[^0-9.\-]/', '', $raw);
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'label' => $columns[$valueIdx] ?? 'Value',
            'format' => in_array($colNames[$valueIdx] ?? '', ['amount', 'revenue', 'total', 'value'], true) ? 'money' : 'count',
        ];
    }

    protected function reportRowsToExcelXml(string $title, array $columns, $rows): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<?mso-application progid="Excel.Sheet"?>'
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Worksheet ss:Name="' . $esc(substr($title, 0, 31) ?: 'Report') . '"><Table>';

        $xml .= '<Row>';
        foreach ($columns as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . $esc($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach (array_values((array) $row) as $cell) {
                $text = (string) $cell;
                $num = preg_replace('/[^0-9.\-]/', '', $text);
                if ($text !== '' && is_numeric($num) && preg_match('/^-?\d+(\.\d+)?$/', $num)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . $esc($num) . '</Data></Cell>';
                } else {
                    $xml .= '<Cell><Data ss:Type="String">' . $esc($text) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet></Workbook>';

        return $xml;
    }

    protected function reportHtmlToPdf(string $html): ?string
    {
        $options = [
            'isRemoteEnabled' => true,
            'isHtml5ParserEnabled' => true,
            'defaultFont' => 'DejaVu Sans',
        ];

        if (app()->bound('dompdf.wrapper')) {
            try {
                return app('dompdf.wrapper')->loadHtml($html)->setPaper('a4', 'landscape')->setOptions($options)->output();
            } catch (\Throwable $e) {
                // fall through
            }
        }

        if (class_exists(\Dompdf\Dompdf::class)) {
            try {
                $dompdf = new \Dompdf\Dompdf($options);
                $dompdf->loadHtml($html);
                $dompdf->setPaper('A4', 'landscape');
                $dompdf->render();

                return $dompdf->output();
            } catch (\Throwable $e) {
                return null;
            }
        }

        return null;
    }
}
