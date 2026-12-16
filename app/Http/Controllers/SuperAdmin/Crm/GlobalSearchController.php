<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmAttendanceSession;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Quotation;
use App\Traits\ScopesCrmOwnData;
use App\Support\CrmPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class GlobalSearchController extends Controller
{
    use ScopesCrmOwnData;

    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->input('query');
        if (is_string($query)) {
            $request->merge(['query' => trim($query)]);
        }

        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2|max:100',
            'limit' => 'nullable|integer|min:1|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $this->applyOwnDataFilter($request);

        $term = trim((string) $request->input('query'));
        $pattern = '%' . addcslashes($term, '\\%_') . '%';
        $limit = (int) ($request->input('limit') ?: 5);
        $crmSchema = Schema::connection('pgsql_crm');

        $leads = Lead::query();
        $this->applyAssigneeListScope($leads, $request);
        $leads->where(function ($search) use ($pattern, $term) {
            $this->matchSearchTerm($search, [
                'name',
                'company_name',
                'email',
                'mobile',
                'domain',
                'lead_status',
                'follow_up_note',
            ], $pattern, $term);
            $search->orWhereHas('contacts', function ($contacts) use ($pattern) {
                $this->matchSearchTerm($contacts, ['name', 'designation', 'email', 'mobile'], $pattern, '');
            });
            $search->orWhereHas('services', function ($services) use ($pattern) {
                $this->matchSearchTerm($services, ['provider_name', 'plan_name', 'sku', 'domain'], $pattern, '');
            });
        });
        $leadResults = $leads->latest('updated_at')
            ->limit($limit)
            ->get(['id', 'name', 'company_name', 'email', 'mobile', 'lead_status'])
            ->map(fn (Lead $lead) => [
                'id' => (int) $lead->id,
                'type' => 'lead',
                'title' => (string) ($lead->company_name ?: $lead->name),
                'subtitle' => trim(implode(' · ', array_filter([
                    $lead->name,
                    $lead->email,
                    $lead->mobile,
                    $lead->lead_status,
                ]))),
                'url' => route('crm.leads.show', $lead->id),
            ])
            ->values()
            ->all();

        $followUps = Lead::query()->whereNotNull('follow_up_date');
        $this->applyAssigneeListScope($followUps, $request);
        $this->matchSearchTerm($followUps, [
            'name',
            'company_name',
            'email',
            'mobile',
            'follow_up_date',
            'follow_up_note',
            'lead_status',
        ], $pattern, $term);
        $followUpResults = $followUps->orderBy('follow_up_date')
            ->limit($limit)
            ->get(['id', 'name', 'company_name', 'follow_up_date', 'lead_status'])
            ->map(fn (Lead $lead) => [
                'id' => (int) $lead->id,
                'type' => 'follow_up',
                'title' => (string) ($lead->company_name ?: $lead->name),
                'subtitle' => trim(implode(' · ', array_filter([
                    'Follow-up',
                    $lead->lead_status,
                    $lead->follow_up_date ? $lead->follow_up_date->format('Y-m-d H:i') : null,
                ]))),
                'url' => route('crm.followups.show', $lead->id),
            ])
            ->values()
            ->all();

        if ($crmSchema->hasTable('lead_followups')) {
            $scopedLeads = Lead::query();
            $this->applyAssigneeListScope($scopedLeads, $request);

            $historyColumns = [
                'f.note',
                'f.lead_status',
                'f.assigned_to',
                'f.follow_up_date',
                'l.name',
                'l.company_name',
                'l.email',
                'l.mobile',
            ];
            if ($crmSchema->hasColumn('lead_followups', 'follow_up_type')) {
                $historyColumns[] = 'f.follow_up_type';
            }

            $history = DB::connection('pgsql_crm')->table('lead_followups as f')
                ->join('leads as l', 'l.id', '=', 'f.lead_id')
                ->whereIn('f.lead_id', $scopedLeads->select('id'))
                ->where(function ($search) use ($historyColumns, $pattern) {
                    $this->matchSearchTerm($search, $historyColumns, $pattern, '');
                })
                ->orderByDesc('f.follow_up_date')
                ->limit($limit)
                ->get([
                    'f.id',
                    'f.lead_id',
                    'f.follow_up_date',
                    'f.lead_status',
                    'f.note',
                    'l.name',
                    'l.company_name',
                ])
                ->map(fn ($followUp) => [
                    'id' => (int) $followUp->id,
                    'type' => 'follow_up',
                    'title' => (string) ($followUp->company_name ?: $followUp->name),
                    'subtitle' => trim(implode(' · ', array_filter([
                        'Follow-up',
                        $followUp->lead_status,
                        $followUp->follow_up_date,
                        $followUp->note,
                    ]))),
                    'url' => route('crm.followups.show', $followUp->lead_id),
                ])
                ->values()
                ->all();
            $followUpResults = array_slice(array_merge($history, $followUpResults), 0, $limit);
        }

        $quotations = Quotation::query();
        $this->applyAssigneeListScope($quotations, $request);
        $this->matchSearchTerm($quotations, [
            'quotation_no',
            'company_name',
            'name',
            'email',
            'mobile',
            'domain_name',
            'plan_name',
            'quotation_status',
            'invoice_status',
        ], $pattern, $term);
        $quotationResults = $quotations->latest('updated_at')
            ->limit($limit)
            ->get(['id', 'quotation_no', 'company_name', 'name', 'email', 'domain_name', 'quotation_status'])
            ->map(fn (Quotation $quotation) => [
                'id' => (int) $quotation->id,
                'type' => 'quotation',
                'title' => (string) ($quotation->quotation_no ?: 'Quotation #' . $quotation->id),
                'subtitle' => trim(implode(' · ', array_filter([
                    $quotation->company_name ?: $quotation->name,
                    $quotation->email,
                    $quotation->domain_name,
                    $quotation->quotation_status,
                ]))),
                'url' => route('crm.quotations.show', $quotation->id),
            ])
            ->values()
            ->all();

        $deals = Quotation::query()->crmDeals();
        $this->applyAssigneeListScope($deals, $request);
        $this->matchSearchTerm($deals, [
            'quotation_no',
            'company_name',
            'name',
            'email',
            'mobile',
            'domain_name',
            'plan_name',
        ], $pattern, $term);
        $dealResults = $deals->latest('updated_at')
            ->limit($limit)
            ->get(['id', 'quotation_no', 'company_name', 'name', 'email', 'domain_name', 'quotation_status'])
            ->map(fn (Quotation $deal) => [
                'id' => (int) $deal->id,
                'type' => 'deal',
                'title' => (string) ($deal->quotation_no ?: 'Deal #' . $deal->id),
                'subtitle' => trim(implode(' · ', array_filter([
                    $deal->company_name ?: $deal->name,
                    $deal->email,
                    $deal->domain_name,
                    $deal->quotation_status,
                ]))),
                'url' => route('crm.deals.view', $deal->id),
            ])
            ->values()
            ->all();

        $orderResults = [];
        $renewalResults = [];
        if ($crmSchema->hasTable('crm_orders') && $crmSchema->hasColumn('crm_orders', 'id')) {
            $orderFields = ['order_no', 'company_name', 'customer_name', 'email', 'plan_name', 'domain_name', 'status'];
            $availableOrderFields = array_values(array_filter(
                $orderFields,
                fn (string $field) => $crmSchema->hasColumn('crm_orders', $field)
            ));

            if ($availableOrderFields !== []) {
                $orders = DB::connection('pgsql_crm')->table('crm_orders')
                    ->where(function ($search) use ($availableOrderFields, $pattern, $term) {
                        $this->matchSearchTerm($search, $availableOrderFields, $pattern, $term);
                    })
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get(array_merge(['id'], $availableOrderFields));

                $orderResults = $orders->map(fn ($order) => [
                    'id' => (int) $order->id,
                    'type' => 'customer',
                    'title' => (string) ($order->company_name ?: ($order->customer_name ?: ($order->order_no ?? 'Customer #' . $order->id))),
                    'subtitle' => trim(implode(' · ', array_filter([
                        $order->order_no ?? null,
                        $order->email ?? null,
                        $order->domain_name ?? null,
                        $order->status ?? null,
                    ]))),
                    'url' => route('crm.deals.order', $order->id),
                ])->values()->all();
            }

            if ($crmSchema->hasColumn('crm_orders', 'renewal_date')) {
                $renewalFields = array_values(array_filter(
                    array_merge($availableOrderFields, ['renewal_date']),
                    fn (string $field) => $crmSchema->hasColumn('crm_orders', $field)
                ));
                $renewals = DB::connection('pgsql_crm')->table('crm_orders')
                    ->whereNotNull('renewal_date')
                    ->where(function ($search) use ($renewalFields, $pattern, $term) {
                        $this->matchSearchTerm($search, $renewalFields, $pattern, $term);
                    })
                    ->orderBy('renewal_date')
                    ->limit($limit)
                    ->get(array_merge(['id'], $renewalFields));

                $renewalResults = $renewals->map(fn ($renewal) => [
                    'id' => (int) $renewal->id,
                    'type' => 'renewal',
                    'title' => (string) ($renewal->company_name ?: ($renewal->customer_name ?: ($renewal->order_no ?? 'Renewal #' . $renewal->id))),
                    'subtitle' => trim(implode(' · ', array_filter([
                        $renewal->order_no ?? null,
                        $renewal->domain_name ?? null,
                        $renewal->renewal_date ?? null,
                    ]))),
                    'url' => route('crm.renewals.show', $renewal->id),
                ])->values()->all();
            }
        }

        $employees = CrmUser::query();
        $this->matchSearchTerm($employees, ['name', 'email', 'mobile', 'role', 'status'], $pattern, $term);
        $employeeResults = $employees->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email', 'mobile', 'role'])
            ->map(fn (CrmUser $employee) => [
                'id' => (int) $employee->id,
                'type' => 'employee',
                'title' => (string) $employee->name,
                'subtitle' => trim(implode(' · ', array_filter([$employee->role, $employee->email, $employee->mobile]))),
                'url' => route('crm.employee.view', $employee->id),
            ])
            ->values()
            ->all();

        $attendanceResults = [];
        if ($crmSchema->hasTable('crm_attendance_sessions')) {
            $attendance = CrmAttendanceSession::query()->with('user:id,name,email,role');
            $crmUser = $this->crmUser();
            if ($crmUser && !CrmPermissions::isAdminRole($crmUser->role)) {
                $attendance->where('user_id', $crmUser->id);
            }
            $attendance->where(function ($search) use ($pattern, $term) {
                $this->matchSearchTerm($search, [
                    'login_at',
                    'logout_at',
                    'scheduled_start_at',
                    'scheduled_end_at',
                    'source',
                ], $pattern, $term);
                $search->orWhereHas('user', function ($user) use ($pattern) {
                    $this->matchSearchTerm($user, ['name', 'email', 'role'], $pattern, '');
                });
            });
            $attendanceResults = $attendance->orderByDesc('login_at')
                ->limit($limit)
                ->get(['id', 'user_id', 'login_at', 'source'])
                ->map(fn (CrmAttendanceSession $session) => [
                    'id' => (int) $session->id,
                    'type' => 'attendance',
                    'title' => (string) ($session->user?->name ?: 'Employee #' . $session->user_id),
                    'subtitle' => trim(implode(' · ', array_filter([
                        'Attendance',
                        $session->login_at ? $session->login_at->format('Y-m-d H:i') : null,
                        $session->source,
                    ]))),
                    'url' => route('crm.employee.att.show', $session->user_id),
                ])
                ->values()
                ->all();
        }

        $providers = Provider::query()->where('status', 'active');
        $this->matchSearchTerm($providers, ['name', 'slug', 'description', 'type'], $pattern, $term);
        $providerResults = $providers->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'type', 'status'])
            ->map(fn (Provider $provider) => [
                'id' => (int) $provider->id,
                'type' => 'provider',
                'title' => (string) $provider->name,
                'subtitle' => trim(implode(' · ', array_filter(['Provider', $provider->type, $provider->status]))),
                'url' => route('crm.providers.plans', $provider->id),
            ])
            ->values()
            ->all();

        $plans = Plan::query()->with('provider');
        $productSchema = Schema::connection('pgsql_product');
        if ($productSchema->hasColumn('plans', 'is_active')) {
            $plans->where('is_active', 1);
        } elseif ($productSchema->hasColumn('plans', 'status')) {
            $plans->whereIn('status', ['active', 1, true, '1']);
        }
        $plans->where(function ($search) use ($pattern) {
            $this->matchSearchTerm($search, ['name', 'title', 'slug', 'description'], $pattern, '');
            $search->orWhereHas('provider', fn ($provider) => $provider->where('name', 'ilike', $pattern));
        });
        $planResults = $plans->orderBy('name')
            ->limit($limit)
            ->get(['id', 'provider_id', 'name', 'title', 'slug'])
            ->map(fn (Plan $plan) => [
                'id' => (int) $plan->id,
                'type' => 'plan',
                'title' => (string) ($plan->name ?: $plan->title),
                'subtitle' => trim(implode(' · ', array_filter([
                    $plan->provider?->name,
                    $plan->slug,
                ]))),
                'url' => route('crm.providers.plans', $plan->provider_id),
            ])
            ->values()
            ->all();

        $settings = $this->searchCrmSettings($pattern, $limit);
        $chatResults = app(ChatController::class)->searchForGlobal($pattern, $limit);

        $results = [
            [
                'type' => 'leads',
                'label' => 'Leads',
                'count' => count($leadResults),
                'items' => $leadResults,
            ],
            [
                'type' => 'follow_ups',
                'label' => 'Follow-ups',
                'count' => count($followUpResults),
                'items' => $followUpResults,
            ],
            [
                'type' => 'quotations',
                'label' => 'Quotations',
                'count' => count($quotationResults),
                'items' => $quotationResults,
            ],
            [
                'type' => 'deals',
                'label' => 'Deals',
                'count' => count($dealResults),
                'items' => $dealResults,
            ],
            [
                'type' => 'customers',
                'label' => 'Customers / Orders',
                'count' => count($orderResults),
                'items' => $orderResults,
            ],
            [
                'type' => 'renewals',
                'label' => 'Renewals',
                'count' => count($renewalResults),
                'items' => $renewalResults,
            ],
            [
                'type' => 'employees',
                'label' => 'Employees',
                'count' => count($employeeResults),
                'items' => $employeeResults,
            ],
            [
                'type' => 'attendance',
                'label' => 'Attendance',
                'count' => count($attendanceResults),
                'items' => $attendanceResults,
            ],
            [
                'type' => 'providers',
                'label' => 'Providers',
                'count' => count($providerResults),
                'items' => $providerResults,
            ],
            [
                'type' => 'plans',
                'label' => 'Plans',
                'count' => count($planResults),
                'items' => $planResults,
            ],
            [
                'type' => 'settings',
                'label' => 'CRM Settings',
                'count' => count($settings),
                'items' => $settings,
            ],
            [
                'type' => 'chats',
                'label' => 'Chats',
                'count' => count($chatResults),
                'items' => $chatResults,
            ],
        ];

        $total = array_sum(array_column($results, 'count'));

        return response()->json([
            'success' => true,
            'message' => $total ? 'Search results fetched successfully.' : 'No results found.',
            'data' => [
                'query' => $term,
                'total' => $total,
                'results' => $results,
            ],
        ]);
    }

    private function matchSearchTerm($query, array $columns, string $pattern, string $term): void
    {
        $query->where(function ($search) use ($columns, $pattern, $term) {
            foreach ($columns as $column) {
                $search->orWhereRaw("CAST({$column} AS TEXT) ILIKE ?", [$pattern]);
            }

            if (ctype_digit($term) && strlen($term) <= 18) {
                $search->orWhere('id', (int) $term);
            }
        });
    }

    private function searchCrmSettings(string $pattern, int $limit): array
    {
        $settings = [
            ['crm_lead_sources', 'Lead source', route('crm.lead-sources.index')],
            ['crm_lead_statuses', 'Lead status', route('crm.lead-status.index')],
            ['crm_lead_bifurcations', 'Lead category', route('crm.lead-bifurcation.index')],
            ['crm_lead_priorities', 'Lead priority', route('crm.lead-priority.index')],
            ['crm_designations', 'Designation', route('crm.designation.index')],
        ];
        $schema = Schema::connection('pgsql_crm');
        $results = [];

        foreach ($settings as [$table, $label, $url]) {
            if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'name')) {
                continue;
            }

            $rows = DB::connection('pgsql_crm')->table($table)
                ->where('name', 'ilike', $pattern)
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name']);

            foreach ($rows as $row) {
                $results[] = [
                    'id' => (int) $row->id,
                    'type' => 'setting',
                    'title' => (string) $row->name,
                    'subtitle' => $label,
                    'url' => $url,
                ];
            }
        }

        return array_slice($results, 0, $limit);
    }
}
