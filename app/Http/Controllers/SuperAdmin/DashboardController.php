<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Partner;
use App\Models\Customer;
use App\Models\DomainTransferRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use App\Services\RenewalService;

class DashboardController extends Controller
{
    protected $renewalService;

    public function __construct(RenewalService $renewalService)
    {
        $this->renewalService = $renewalService;
    }

    private function providerIconUrl(?object $provider): string
    {
        $slug = strtolower(trim((string) ($provider->slug ?? '')));
        $file = match (true) {
            $slug === 'microsoft-365', str_contains($slug, 'microsoft') => 'microsoft.png',
            $slug === 'google-workspace', str_contains($slug, 'google') => 'google.png',
            $slug === 'tizzy', str_contains($slug, 'tizzy') => 'tizzy.png',
            default => 'tizzy.png',
        };

        return asset('superadmin/images/' . $file);
    }

    /**
     * Order-type scoped metrics + chart + recent rows for B2B / B2C dashboard switch.
     */
    private function buildOrderTypeDashboardSlice(array $paidStatusValues, string $orderType): array
    {
        $typeSql = $orderType === 'b2b'
            ? "LOWER(COALESCE(order_type, 'b2c')) = 'b2b'"
            : "LOWER(COALESCE(order_type, 'b2c')) != 'b2b'";

        $orders = fn () => Order::query()->whereRaw($typeSql);
        $paidOrders = fn () => Order::query()
            ->whereRaw($typeSql)
            ->whereIn(DB::raw('LOWER(status)'), $paidStatusValues);

        $totalOrders = (clone $orders())->count();
        $revenue = (float) (clone $paidOrders())->sum('total_amount');
        $monthlyRevenue = (float) (clone $paidOrders())
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total_amount');
        $monthlyOrderCount = (clone $orders())
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();
        $activeSubscriptions = (clone $orders())
            ->whereIn(DB::raw('LOWER(status)'), ['active', 'completed', 'paid', 'success'])
            ->count();
        $unpaidAmount = (float) (clone $orders())
            ->whereNotIn(DB::raw('LOWER(status)'), $paidStatusValues)
            ->sum('total_amount');

        // Chart: weekly / monthly / yearly
        $weeklyLabels = [];
        $weeklyRevenue = [];
        $weeklyOrders = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->copy()->subDays($i)->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $weeklyLabels[] = $day->format('D');
            $weeklyRevenue[] = round((float) (clone $paidOrders())
                ->whereBetween('created_at', [$day, $dayEnd])
                ->sum('total_amount'), 2);
            $weeklyOrders[] = (int) (clone $orders())
                ->whereBetween('created_at', [$day, $dayEnd])
                ->count();
        }

        $salesGraphLabels = [];
        $salesGraphRevenue = [];
        $salesGraphOrders = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = now()->copy()->startOfMonth()->subMonths($i);
            $end = $start->copy()->endOfMonth();
            $salesGraphLabels[] = $start->format('M');
            $salesGraphRevenue[] = round((float) (clone $paidOrders())
                ->whereBetween('created_at', [$start, $end])
                ->sum('total_amount'), 2);
            $salesGraphOrders[] = (int) (clone $orders())
                ->whereBetween('created_at', [$start, $end])
                ->count();
        }

        $yearlyLabels = [];
        $yearlyRevenue = [];
        $yearlyOrders = [];
        for ($i = 5; $i >= 0; $i--) {
            $yearStart = now()->copy()->subYears($i)->startOfYear();
            $yearEnd = $yearStart->copy()->endOfYear();
            $yearlyLabels[] = $yearStart->format('Y');
            $yearlyRevenue[] = round((float) (clone $paidOrders())
                ->whereBetween('created_at', [$yearStart, $yearEnd])
                ->sum('total_amount'), 2);
            $yearlyOrders[] = (int) (clone $orders())
                ->whereBetween('created_at', [$yearStart, $yearEnd])
                ->count();
        }

        $recentOrders = (clone $orders())
            ->with([
                'plan' => function ($query) {
                    $query->select('id', 'provider_id', 'name');
                },
                'plan.provider' => function ($query) {
                    $query->select('id', 'name', 'slug');
                },
                'customer:id,company_name,email,mobile',
            ])
                ->orderByDesc('created_at')
            ->take(10)
            ->get()
            ->map(function ($order) use ($orderType) {
                $provider = $order->plan?->provider;
                $providerName = $provider?->name ?: 'Tizzy';
                if ($orderType === 'b2b') {
                    $customerName = $order->customer->company_name ?? ($order->domain_name ?? 'Guest');
                } else {
                    $customerName = $order->domain_name ?? ($order->customer->company_name ?? 'Guest');
                }
                $status = strtolower(trim((string) ($order->status ?? 'pending')));
                $badgeClass = match (true) {
                    in_array($status, ['completed', 'paid', 'success', 'active', 'approved'], true) => 'approved',
                    in_array($status, ['failed', 'cancelled', 'canceled', 'rejected', 'void'], true) => 'inactive',
                    default => 'pending',
                };

                return [
                    'id' => $order->id,
                    'order_no' => $order->order_no ?? ('ORD' . $order->id),
                    'created_at' => optional($order->created_at)->format('d M, Y') ?? '-',
                    'customer_name' => $customerName,
                    'domain_name' => $order->domain_name ?? '-',
                    'plan_name' => optional($order->plan)->name ?? 'Subscription Plan',
                    'provider_name' => $providerName,
                    'provider_icon' => $this->providerIconUrl($provider),
                    'total_amount' => round((float) ($order->total_amount ?? 0), 2),
                    'order_type' => (string) ($order->order_type ?? $orderType),
                    'status' => $status,
                    'badge_class' => $badgeClass,
                    'view_url' => route('superadmin.orders.details', $order->id),
                ];
            })
            ->values()
            ->all();

        return [
            'unpaidAmount' => round($unpaidAmount, 2),
            'activeSubscriptions' => $activeSubscriptions,
            'totalOrders' => $totalOrders,
            'revenue' => round($revenue, 2),
            'monthlyRevenue' => round($monthlyRevenue, 2),
            'monthlyOrderCount' => $monthlyOrderCount,
            'salesGraph' => [
                'weekly' => [
                    'labels' => $weeklyLabels,
                    'salesSeries' => $weeklyRevenue,
                    'orderCountSeries' => $weeklyOrders,
                    'periodRevenue' => round(array_sum($weeklyRevenue), 2),
                    'periodOrders' => (int) array_sum($weeklyOrders),
                ],
                'monthly' => [
                    'labels' => $salesGraphLabels,
                    'salesSeries' => $salesGraphRevenue,
                    'orderCountSeries' => $salesGraphOrders,
                    'periodRevenue' => round($monthlyRevenue, 2),
                    'periodOrders' => (int) $monthlyOrderCount,
                ],
                'yearly' => [
                    'labels' => $yearlyLabels,
                    'salesSeries' => $yearlyRevenue,
                    'orderCountSeries' => $yearlyOrders,
                    'periodRevenue' => round(!empty($yearlyRevenue) ? (float) end($yearlyRevenue) : 0, 2),
                    'periodOrders' => !empty($yearlyOrders) ? (int) end($yearlyOrders) : 0,
                ],
            ],
            'recentOrders' => $recentOrders,
        ];
    }

    /**
     * Get renewals data for dashboard table (same as renewals page)
     */
    private function getDashboardRenewalsData()
    {
        $today = Carbon::now()->startOfDay();
        $expiringSoonDays = 30;
        $expiringSoonThreshold = $today->copy()->addDays($expiringSoonDays)->endOfDay();

        $renewalsData = Order::with(['partner', 'customer', 'plan'])
            ->whereIn('orders.status', ['completed', 'active'])
            ->where(function ($query) {
                $query->whereNotNull('orders.subscription_end_date')
                      ->orWhereNotNull('orders.renewal_at');
            })
            ->where(function ($query) use ($today, $expiringSoonThreshold) {
                $query->whereRaw(
                    'DATE(COALESCE(subscription_end_date, renewal_at)) BETWEEN ? AND ?',
                    [$today->toDateString(), $expiringSoonThreshold->toDateString()]
                );
            })
            ->orderBy('subscription_end_date', 'asc')
            ->take(7)
            ->get();

        return $renewalsData
            ->map(function ($renewal) use ($today) {
                $renewalDate = $renewal->subscription_end_date
                    ? Carbon::parse($renewal->subscription_end_date)
                    : ($renewal->renewal_at ? Carbon::parse($renewal->renewal_at) : null);

                $daysLeft = $renewalDate
                    ? $today->diffInDays($renewalDate, false)
                    : null;

                $partnerName = optional($renewal->partner)->name ?? '-';
                $customer = $renewal->customer;
                $customerName = optional($customer)->name ?? optional($customer)->company_name ?? '-';
                $customerEmail = optional($customer)->email ?? '-';
                $customerMobile = optional($customer)->mobile ?? '-';
                $planName = optional($renewal->plan)->name ?? '-';

                return (object) [
                    'id' => $renewal->id,
                    'partner_name' => $partnerName,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'customer_mobile' => $customerMobile,
                    'domain_list' => $renewal->domain_name ?? '-',
                    'plan_name' => $planName,
                    'subscription_start_date' => $renewal->subscription_start_date,
                    'subscription_end_date' => $renewal->subscription_end_date,
                    'renewal_date_display' => $renewalDate?->format('d M Y'),
                    'days_left' => $daysLeft,
                    'renew_url' => route(
                        'superadmin.b2b_partners.customers.renew',
                        [
                            'partner_id' => Crypt::encrypt($renewal->partner_id),
                            'customer_id' => Crypt::encrypt($renewal->user_id),
                        ]
                    ),
                ];
            })
            ->filter(function ($renewal) {
                return $renewal->days_left !== null
                    && $renewal->days_left >= 0
                    && $renewal->days_left <= 30;
            })
            ->sortBy('days_left')
            ->values();
    }

    public function index()
    {
        // Uncomment to clear cache temporarily - REMOVE AFTER TESTING
        // Cache::forget('superadmin_dashboard');

        // Bust cache after B2B/B2C dashboard switch payloads
        $data = Cache::remember('superadmin_dashboard_v4', 300, function () {
            $paidStatusValues = ['completed', 'success', 'paid', 'active'];

            /*
            |--------------------------------------------------------------------------
            | Basic Stats
            |--------------------------------------------------------------------------
            */
            $totalProviders = Provider::count();
            $activeProviders = Provider::whereRaw('LOWER(status) = ?', ['active'])->count();
            $totalPartners = Partner::count();
            // Partners are commonly stored as approved/1 (not only "active")
            $activePartners = Partner::query()
                ->where(function ($q) {
                    $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'approved')")
                        ->orWhereIn('status', [1, '1']);
                })
                ->count();
            $b2bCustomers = Customer::count();
            // Auth DB has no `users` table in this setup — keep B2C at 0 (original behavior).
            $totalCustomersB2C = 0;
            $totalCustomersB2B = $b2bCustomers;
            $totalCustomers = $b2bCustomers + $totalCustomersB2C;
            $newRequests = DomainTransferRequest::where('status', 'pending')->count();
            $newOrders = Order::whereDate('created_at', today())->count();
            $totalOrders = Order::count();

            /*
            |--------------------------------------------------------------------------
            | Orders & Revenue
            |--------------------------------------------------------------------------
            */
            $revenue = (float) Order::whereIn(DB::raw('LOWER(status)'), $paidStatusValues)->sum('total_amount');
            $monthlyRevenue = (float) Order::whereIn(DB::raw('LOWER(status)'), $paidStatusValues)
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->sum('total_amount');
            $monthlyOrderCount = Order::whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count();

            $peakOrderDay = (int) (Order::query()
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->selectRaw('COUNT(*) as c')
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderByDesc('c')
                ->value('c') ?? 0);

            /*
            |--------------------------------------------------------------------------
            | Chart Data: Weekly / Monthly / Yearly
            |--------------------------------------------------------------------------
            */
            $monthlyData = [];
            $providerChart = ['labels' => [], 'tizzy_sales' => [], 'microsoft_sales' => [], 'google_sales' => []];
            $salesGraphLabels = [];
            $salesGraphRevenue = [];
            $salesGraphOrders = [];

            $plans = Plan::whereIn('provider_id', [1, 2, 3])->get(['id', 'provider_id']);
            $planProviderMap = [];
            foreach ($plans as $plan) {
                $planProviderMap[$plan->id] = $plan->provider_id;
            }

            // ---- Monthly (last 6 months) ----
            for ($i = 5; $i >= 0; $i--) {
                $start = now()->copy()->startOfMonth()->subMonths($i);
                $end = $start->copy()->endOfMonth();

                $monthOrders = Order::whereBetween('created_at', [$start, $end]);
                $revenueMonth = (float) (clone $monthOrders)->whereIn(DB::raw('LOWER(status)'), $paidStatusValues)->sum('total_amount');
                $ordersCount = (clone $monthOrders)->count();

                $monthlyOrders = Order::whereBetween('created_at', [$start, $end])
                    ->whereIn(DB::raw('LOWER(status)'), $paidStatusValues)
                    ->whereIn('plan_id', array_keys($planProviderMap))
                    ->get(['plan_id', 'total_amount']);

                $providerSales = [
                    1 => 0.0,
                    2 => 0.0,
                    3 => 0.0,
                ];

                foreach ($monthlyOrders as $order) {
                    $provider_id = $planProviderMap[$order->plan_id] ?? null;
                    if ($provider_id && isset($providerSales[$provider_id])) {
                        $providerSales[$provider_id] += (float) $order->total_amount;
                    }
                }

                $tizzySales = (float) ($providerSales[1] ?? 0);
                $microsoftSales = (float) ($providerSales[2] ?? 0);
                $googleSales = (float) ($providerSales[3] ?? 0);

                $monthlyData[] = [
                    'month' => $start->format('M'),
                    'orders' => $ordersCount,
                    'revenue' => $revenueMonth,
                    'tizzy_sales' => $tizzySales,
                    'microsoft_sales' => $microsoftSales,
                    'google_sales' => $googleSales,
                ];

                $providerChart['labels'][] = $start->format('M');
                $providerChart['tizzy_sales'][] = round($tizzySales, 2);
                $providerChart['microsoft_sales'][] = round($microsoftSales, 2);
                $providerChart['google_sales'][] = round($googleSales, 2);
                $salesGraphLabels[] = $start->format('M');
                $salesGraphRevenue[] = round($revenueMonth, 2);
                $salesGraphOrders[] = $ordersCount;
            }

            // ---- Weekly (last 7 days) ----
            $weeklyLabels = [];
            $weeklyRevenue = [];
            $weeklyOrders = [];
            for ($i = 6; $i >= 0; $i--) {
                $day = now()->copy()->subDays($i)->startOfDay();
                $dayEnd = $day->copy()->endOfDay();
                $weeklyLabels[] = $day->format('D');
                $weeklyRevenue[] = round((float) Order::whereIn(DB::raw('LOWER(status)'), $paidStatusValues)
                    ->whereBetween('created_at', [$day, $dayEnd])
                    ->sum('total_amount'), 2);
                $weeklyOrders[] = (int) Order::whereBetween('created_at', [$day, $dayEnd])->count();
            }
            $weeklyRevenueTotal = array_sum($weeklyRevenue);
            $weeklyOrderCount = array_sum($weeklyOrders);

            // ---- Yearly (last 6 years) ----
            $yearlyLabels = [];
            $yearlyRevenue = [];
            $yearlyOrders = [];
            for ($i = 5; $i >= 0; $i--) {
                $yearStart = now()->copy()->subYears($i)->startOfYear();
                $yearEnd = $yearStart->copy()->endOfYear();
                $yearlyLabels[] = $yearStart->format('Y');
                $yearlyRevenue[] = round((float) Order::whereIn(DB::raw('LOWER(status)'), $paidStatusValues)
                    ->whereBetween('created_at', [$yearStart, $yearEnd])
                    ->sum('total_amount'), 2);
                $yearlyOrders[] = (int) Order::whereBetween('created_at', [$yearStart, $yearEnd])->count();
            }
            $yearlyRevenueTotal = !empty($yearlyRevenue) ? (float) end($yearlyRevenue) : 0.0;
            $yearlyOrderCount = !empty($yearlyOrders) ? (int) end($yearlyOrders) : 0;

            $salesGraph = [
                'weekly' => [
                    'labels' => $weeklyLabels,
                    'salesSeries' => $weeklyRevenue,
                    'orderCountSeries' => $weeklyOrders,
                    'periodRevenue' => round($weeklyRevenueTotal, 2),
                    'periodOrders' => (int) $weeklyOrderCount,
                ],
                'monthly' => [
                    'labels' => $salesGraphLabels,
                    'salesSeries' => $salesGraphRevenue,
                    'orderCountSeries' => $salesGraphOrders,
                    'periodRevenue' => round($monthlyRevenue, 2),
                    'periodOrders' => (int) $monthlyOrderCount,
                ],
                'yearly' => [
                    'labels' => $yearlyLabels,
                    'salesSeries' => $yearlyRevenue,
                    'orderCountSeries' => $yearlyOrders,
                    'periodRevenue' => round($yearlyRevenueTotal, 2),
                    'periodOrders' => (int) $yearlyOrderCount,
                ],
            ];

            /*
            |--------------------------------------------------------------------------
            | Recent Orders
            |--------------------------------------------------------------------------
            */
            $recentOrders = Order::with(['plan.provider', 'customer'])
                ->select(
                    'orders.id',
                    'orders.order_no',
                    'orders.user_id',
                    'orders.partner_id',
                    'orders.plan_id',
                    'orders.domain_name',
                    'orders.total_amount',
                    'orders.status',
                    'orders.created_at',
                    'orders.renewal_at',
                    'orders.order_type',
                    'orders.subscription_end_date'
                )
                ->with([
                    'plan' => function ($query) {
                        $query->select('id', 'provider_id', 'name');
                    },
                    'plan.provider' => function ($query) {
                        $query->select('id', 'name', 'slug');
                    },
                    'customer:id,company_name,email,mobile',
                ])
                ->orderBy('orders.created_at', 'desc')
                ->take(10)
                ->get()
                ->map(function ($order) {
                    $provider = $order->plan?->provider;
                    $providerName = $provider?->name ?: 'Tizzy';

                    if ($order->order_type === 'b2b') {
                        $customerName = $order->customer->company_name ?? ($order->domain_name ?? 'Guest');
                        $customerEmail = $order->customer->email ?? '';
                        $customerMobile = $order->customer->mobile ?? '';
                    } else {
                        $customerName = $order->domain_name ?? 'Guest';
                        $customerEmail = '';
                        $customerMobile = '';
                    }

                    $order->provider_name = $providerName;
                    $order->provider_icon = $this->providerIconUrl($provider);
                    $order->customer_name = $customerName;
                    $order->customer_email = $customerEmail;
                    $order->customer_mobile = $customerMobile;
                    return $order;
                });

            $txRecent = $recentOrders;

            /*
            |--------------------------------------------------------------------------
            | Upcoming Renewals
            |--------------------------------------------------------------------------
            */
            $txUpcoming = Order::with(['plan.provider', 'customer'])
                ->select(
                    'orders.id',
                    'orders.order_no',
                    'orders.user_id',
                    'orders.partner_id',
                    'orders.plan_id',
                    'orders.domain_name',
                    'orders.total_amount',
                    'orders.status',
                    'orders.created_at',
                    'orders.renewal_at',
                    'orders.order_type',
                    'orders.subscription_end_date'
                )
                ->with([
                    'plan' => function ($query) {
                        $query->select('id', 'provider_id', 'name');
                    },
                    'plan.provider' => function ($query) {
                        $query->select('id', 'name');
                    },
                    'customer:id,company_name,email,mobile',
                ])
                ->whereIn('orders.status', ['completed', 'active'])
                ->where(function ($query) {
                    $query->whereNotNull('orders.renewal_at')
                          ->orWhereNotNull('orders.subscription_end_date');
                })
                ->whereDate('orders.renewal_at', '>=', now())
                ->orderBy('orders.renewal_at', 'asc')
                ->take(10)
                ->get()
                ->map(function ($order) {
                    $providerName = $order->plan && $order->plan->provider ? $order->plan->provider->name : 'Tizzy';
                    if ($order->order_type === 'b2b') {
                        $customerName = $order->customer->company_name ?? ($order->domain_name ?? 'Guest');
                        $customerEmail = $order->customer->email ?? '';
                        $customerMobile = $order->customer->mobile ?? '';
                    } else {
                        $customerName = $order->domain_name ?? 'Guest';
                        $customerEmail = '';
                        $customerMobile = '';
                    }
                    $order->provider_name = $providerName;
                    $order->customer_name = $customerName;
                    $order->customer_email = $customerEmail;
                    $order->customer_mobile = $customerMobile;
                    return $order;
                });

            /*
            |--------------------------------------------------------------------------
            | Dashboard Renewals Data (Same as Renewals Page)
            |--------------------------------------------------------------------------
            */
            $dashboardRenewalsData = $this->getDashboardRenewalsData();

            /*
            |--------------------------------------------------------------------------
            | Invoice Summary
            |--------------------------------------------------------------------------
            */
            $orders = Order::latest('created_at')->take(100)->get();

            $invoiceStats = [
                'unpaidCount' => $orders->whereNotIn('status', $paidStatusValues)->count(),
                'unpaidAmount' => (float) $orders->whereNotIn('status', $paidStatusValues)->sum('total_amount'),
                'pendingCount' => $orders->where('status', 'pending')->count(),
                'pendingAmount' => (float) $orders->where('status', 'pending')->sum('total_amount'),
                'paidCount' => $orders->whereIn('status', $paidStatusValues)->count(),
                'paidAmount' => (float) $orders->whereIn('status', $paidStatusValues)->sum('total_amount'),
            ];

            /*
            |--------------------------------------------------------------------------
            | Subscription Stats
            |--------------------------------------------------------------------------
            */
            $activeSubscriptions = Order::whereIn('status', ['active', 'completed'])->count();
            $renewalsThisMonth = Order::whereBetween('renewal_at', [now()->startOfMonth(), now()->endOfMonth()])->count();

            /*
            |--------------------------------------------------------------------------
            | Partners Pending Approval
            |--------------------------------------------------------------------------
            */
            $partnersPendingApproval = Partner::where('status', 'pending')
                ->orderBy('created_at', 'desc')
                ->take(6)
                ->get();

            /*
            |--------------------------------------------------------------------------
            | Renewal Stats
            |--------------------------------------------------------------------------
            */
            $totalPendingRenewals = $this->renewalService->pendingRenewalPartnerCounts()->sum('pending_count');
            $renewalsCompleted = $this->renewalService->completedRenewalsCount();
            $renewalRevenue = $this->renewalService->renewalRevenue();
            $conversionRate = $totalPendingRenewals > 0 ? round(($renewalsCompleted / $totalPendingRenewals) * 100, 2) : 0;

            /*
            |--------------------------------------------------------------------------
            | Chart Data
            |--------------------------------------------------------------------------
            */
            $monthlyTrend = [];
            for ($i = 11; $i >= 0; $i--) {
                $start = now()->copy()->startOfMonth()->subMonths($i);
                $end = $start->copy()->endOfMonth();
                $monthRevenue = (float) Order::whereIn(DB::raw('LOWER(status)'), $paidStatusValues)
                    ->whereBetween('created_at', [$start, $end])
                    ->sum('total_amount');
                $monthlyTrend[] = round($monthRevenue / 1000, 2);
            }

            if (array_sum($monthlyTrend) == 0) {
                $monthlyTrend = [65, 70, 75, 80, 78, 85, 82, 88, 90, 85, 92, 95];
            }

            $chartData = [
                'total_income' => $monthlyTrend,
                'total_expenses' => array_map(fn ($val) => $val * 0.4, $monthlyTrend),
                'investments' => array_map(fn ($val) => $val * 0.25, $monthlyTrend),
                'savings' => array_map(fn ($val) => $val * 0.15, $monthlyTrend),
            ];

            $typeDashboard = [
                'b2b' => array_merge(
                    $this->buildOrderTypeDashboardSlice($paidStatusValues, 'b2b'),
                    [
                        'partnersOrCustomersLabel' => 'Total Partners',
                        'partnersOrCustomers' => $totalPartners,
                        'activePartnersOrCustomersLabel' => 'Active Partners',
                        'activePartnersOrCustomers' => $activePartners,
                    ]
                ),
                'b2c' => array_merge(
                    $this->buildOrderTypeDashboardSlice($paidStatusValues, 'b2c'),
                    [
                        'partnersOrCustomersLabel' => 'Total Customers',
                        'partnersOrCustomers' => $totalCustomersB2C,
                        'activePartnersOrCustomersLabel' => 'B2C Customers',
                        'activePartnersOrCustomers' => $totalCustomersB2C,
                    ]
                ),
            ];

            // Default page values follow B2B (switch default)
            $b2bSlice = $typeDashboard['b2b'];

            return [
                'title' => 'Dashboard',
                'pageTitle' => 'Dashboard',
                'totalProviders' => $totalProviders,
                'activeProviders' => $activeProviders,
                'totalPartners' => $totalPartners,
                'activePartners' => $activePartners,
                'totalCustomers' => $totalCustomers,
                'totalCustomersB2B' => $totalCustomersB2B,
                'totalCustomersB2C' => $totalCustomersB2C,
                'newRequests' => $newRequests,
                'newOrders' => $newOrders,
                'totalOrders' => $b2bSlice['totalOrders'],
                'peakOrderDay' => $peakOrderDay,
                'revenue' => $b2bSlice['revenue'],
                'monthlyRevenue' => $b2bSlice['monthlyRevenue'],
                'monthlyOrderCount' => $b2bSlice['monthlyOrderCount'],
                'monthlyData' => $monthlyData,
                'recentOrders' => $recentOrders->filter(function ($order) {
                    return strtolower((string) ($order->order_type ?? '')) === 'b2b';
                })->values(),
                'partnersPendingApproval' => $partnersPendingApproval,
                'invoiceStats' => array_merge($invoiceStats, [
                    'unpaidAmount' => $b2bSlice['unpaidAmount'],
                ]),
                'salesGraph' => $b2bSlice['salesGraph'],
                'providerChart' => $providerChart,
                'chartData' => $chartData,
                'txRecent' => $txRecent,
                'txUpcoming' => $txUpcoming,
                'dashboardRenewalsData' => $dashboardRenewalsData,
                'activeSubscriptions' => $b2bSlice['activeSubscriptions'],
                'renewalsThisMonth' => $renewalsThisMonth,
                'totalPendingRenewals' => $totalPendingRenewals,
                'renewalsCompleted' => $renewalsCompleted,
                'renewalRevenue' => $renewalRevenue,
                'conversionRate' => $conversionRate,
                'typeDashboard' => $typeDashboard,
            ];
        });

        return view('superadmin.index', $data);
    }

    public function clearDashboardCache()
    {
        Cache::forget('superadmin_dashboard');
        Cache::forget('superadmin_dashboard_v2');
        Cache::forget('superadmin_dashboard_v3');
        Cache::forget('superadmin_dashboard_v4');
        return back()->with('success', 'Dashboard cache cleared successfully.');
    }
}
