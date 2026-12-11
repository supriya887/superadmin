@extends('superadmin.layouts.app')

@section('content')
@php
    $adminDisplayName = session('userName') ?? session('name') ?? 'Super Admin';
    $fmtInr = static function ($amount) {
        return '₹' . number_format((float) $amount, 0);
    };
    $fmtInrDec = static function ($amount) {
        return '₹' . number_format((float) $amount, 2);
    };
@endphp

<div class="page-header">
    <div>
        <p class="welcome-text">Welcome,</p>
        <h2>{{ $adminDisplayName }}</h2>
    </div>

    <div class="user-type-switch" id="dashboardTypeSwitch">
        <button type="button" data-user-type="b2b" class="active">B2B</button>
        <button type="button" data-user-type="b2c">B2C</button>
    </div>
</div>

<!-- Summary Cards -->
<div class="summary-section">
    <div class="summary-header">
        <h3>Account Summary</h3>
        <span>(As on {{ now()->format('d M, Y') }})</span>
    </div>

    <div class="summary-grid">
        <div class="summary-card yellow">
            <div class="card-icon">
                <i data-lucide="receipt-text"></i>
            </div>
            <p>Unpaid Invoice</p>
            <h3 id="dashUnpaidValue">{{ $fmtInr($invoiceStats['unpaidAmount'] ?? 0) }}</h3>
        </div>

        <div class="summary-card green">
            <div class="card-icon">
                <i data-lucide="file-check-corner"></i>
            </div>
            <p>Active Subscriptions</p>
            <h3 id="dashActiveSubsValue">{{ (int) ($activeSubscriptions ?? 0) }}</h3>
        </div>

        <div class="summary-card purple">
            <div class="card-icon">
                <i data-lucide="users"></i>
            </div>
            <p id="dashPartnersLabel">Total Partners</p>
            <h3 id="dashPartnersValue">{{ (int) ($totalPartners ?? 0) }}</h3>
        </div>

        <div class="summary-card blue">
            <div class="card-icon">
                <i data-lucide="shopping-cart"></i>
            </div>
            <p>Total Orders</p>
            <h3 id="dashTotalOrdersValue">{{ (int) ($totalOrders ?? 0) }}</h3>
        </div>
    </div>
</div>

<!-- Financial Overview -->
<div class="sales-wrapper common-table-section">
    <div class="sales-card common-table-card">
        <div class="sales-header">
            <h3>Financial Overview</h3>
            <div class="sales-filter">
                <button type="button" data-period="weekly">Weekly</button>
                <button type="button" data-period="monthly" class="active">Monthly</button>
                <button type="button" data-period="yearly">Yearly</button>
            </div>
        </div>

        <div class="financial-content">
            <div class="financial-stats">
                <div class="finance-box large">
                    <div class="finance-info">
                        <p class="m-0">Total Revenue</p>
                        <h2 id="dashRevenueValue">{{ $fmtInrDec($revenue ?? 0) }}</h2>
                    </div>
                    <div class="finance-icon blue">
                        <i data-lucide="wallet"></i>
                    </div>
                </div>

                <div class="finance-row">
                    <div class="finance-box">
                        <div class="finance-info">
                            <p id="periodRevenueLabel">Monthly Revenue</p>
                            <h3 id="periodRevenueValue">{{ $fmtInrDec($monthlyRevenue ?? 0) }}</h3>
                        </div>
                    </div>
                    <div class="finance-box">
                        <div class="finance-info">
                            <p id="dashActivePartnersLabel">Active Partners</p>
                            <h3 id="dashActivePartnersValue">{{ (int) ($activePartners ?? 0) }}</h3>
                        </div>
                    </div>
                </div>

                <div class="finance-row">
                    <div class="finance-box">
                        <div class="finance-info">
                            <p>Total Order</p>
                            <h3 id="dashFinanceOrdersValue">{{ (int) ($totalOrders ?? 0) }}</h3>
                        </div>
                    </div>
                    <div class="finance-box">
                        <div class="finance-info">
                            <p id="periodOrdersLabel">Monthly Orders</p>
                            <h3 id="periodOrdersValue">{{ (int) ($monthlyOrderCount ?? 0) }}</h3>
                        </div>
                    </div>
                </div>

                <div class="finance-box large">
                    <div class="finance-info">
                        <p>Total Provider</p>
                        <h2>{{ (int) ($totalProviders ?? 0) }}</h2>
                    </div>
                    <div class="finance-icon orange">
                        <i data-lucide="wallet-minimal"></i>
                    </div>
                </div>
            </div>

            <div class="financial-chart">
                <canvas id="salesChart" data-dynamic-chart="1"></canvas>
            </div>
        </div>
    </div>

    <div class="right-panel">
        <div class="business-card">
            <div class="business-header">
                <h3>Business Overview</h3>
                <a href="{{ route('superadmin.b2b_partners.list') }}"><button type="button">View</button></a>
            </div>
            <ul>
                <li>
                    <span>Total Provider</span>
                    <strong>{{ (int) ($totalProviders ?? 0) }}</strong>
                </li>
                <li>
                    <span>Active Provider</span>
                    <strong>{{ (int) ($activeProviders ?? 0) }}</strong>
                </li>
                <li>
                    <span>Total Partners</span>
                    <strong>{{ (int) ($totalPartners ?? 0) }}</strong>
                </li>
            </ul>
        </div>

        <div class="stats-card common-table-card">
            <h3>Quick Stats</h3>
            <ul class="stats-list">
                <li class="stats-item">
                    <span>Total Provider</span>
                    <strong>{{ (int) ($totalProviders ?? 0) }}</strong>
                </li>
                <li class="stats-item">
                    <span>Active Provider</span>
                    <strong>{{ (int) ($activeProviders ?? 0) }}</strong>
                </li>
                <li class="stats-item">
                    <span id="dashQuickPartnersLabel">Total Partners</span>
                    <strong id="dashQuickPartnersValue">{{ (int) ($totalPartners ?? 0) }}</strong>
                </li>
                <li class="stats-item">
                    <span>Total Orders</span>
                    <strong id="dashQuickOrdersValue">{{ (int) ($totalOrders ?? 0) }}</strong>
                </li>
                <li class="stats-item">
                    <span>Total Revenue</span>
                    <strong id="dashQuickRevenueValue">{{ $fmtInrDec($revenue ?? 0) }}</strong>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Orders -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Orders</h3>
                <p>Showing latest from <strong id="dashOrdersShowingTotal">{{ (int) ($totalOrders ?? 0) }}</strong> Orders</p>
            </div>
            <a href="{{ route('superadmin.orders.index') }}" class="view-all">View All</a>
        </div>

        <table class="orders-table">
            <thead>
                <tr class="table-head">
                    <td>Order ID</td>
                    <td>Customer Name</td>
                    <td>Plan Information</td>
                    <td class="amount">Amount</td>
                    <td class="status-col">Status</td>
                    <td class="status-col">Action</td>
                </tr>
            </thead>
            <tbody class="table-body" id="dashRecentOrdersBody">
                @forelse(($recentOrders ?? collect()) as $order)
                    @php
                        $customerName = $order->customer_name
                            ?? optional($order->customer)->company_name
                            ?? ($order->domain_name ?? ('Order #' . ($order->id ?? '')));
                        $initial = strtoupper(substr(trim($customerName), 0, 1)) ?: 'O';
                        $status = strtolower(trim((string) ($order->status ?? 'pending')));
                        $badgeClass = match (true) {
                            in_array($status, ['completed', 'paid', 'success', 'active', 'approved'], true) => 'approved',
                            in_array($status, ['failed', 'cancelled', 'rejected'], true) => 'rejected',
                            default => 'pending',
                        };
                        $planName = optional($order->plan)->name ?? 'Subscription Plan';
                        $provider = optional($order->plan)->provider;
                        $providerName = $order->provider_name ?? optional($provider)->name ?? 'Provider';
                        $providerSlug = strtolower(trim((string) (optional($provider)->slug ?? '')));
                        $providerIcon = $order->provider_icon ?? match (true) {
                            $providerSlug === 'microsoft-365', str_contains($providerSlug, 'microsoft') => asset('superadmin/images/microsoft.png'),
                            $providerSlug === 'google-workspace', str_contains($providerSlug, 'google') => asset('superadmin/images/google.png'),
                            default => asset('superadmin/images/tizzy.png'),
                        };
                    @endphp
                    <tr class="order-row table-row">
                        <td class="order-id">
                            <small>{{ optional($order->created_at)->format('d M, Y') }}</small>
                            <span>{{ $order->order_no ?? ('ORD' . $order->id) }}</span>
                        </td>
                        <td class="customer">
                            <div class="avatar purple">{{ $initial }}</div>
                            <div>
                                <h5>{{ $customerName }}</h5>
                                <p>{{ $order->domain_name ?? '-' }}</p>
                            </div>
                        </td>
                        <td class="plan-info">
                            <div class="plan-icon">
                                <img src="{{ $providerIcon }}" alt="{{ $providerName }}">
                            </div>
                            <div>
                                <h5>{{ $planName }}</h5>
                                <p>{{ $providerName }}</p>
                            </div>
                        </td>
                        <td class="amount">
                            <strong>{{ $fmtInrDec($order->total_amount ?? 0) }}</strong>
                            <p>{{ ucfirst($order->order_type ?? 'new') }}</p>
                        </td>
                        <td class="status-col">
                            <span class="badge {{ $badgeClass }}">{{ ucfirst($status) }}</span>
                        </td>
                        <td class="actions">
                            <a href="{{ route('superadmin.orders.details', $order->id) }}" class="action-btn">
                                <i data-lucide="eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr class="order-row table-row">
                        <td colspan="6">No recent orders found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- Partner Approvals (B2B only) -->
<section class="common-table-section" id="dashPartnerApprovalsSection">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Partner Approvals</h3>
                <p>Pending partner registration requests</p>
            </div>
            <a href="{{ route('superadmin.partner_requests.index') }}" class="view-all">View All</a>
        </div>

        <table class="orders-table">
            <thead>
                <tr class="table-head">
                    <td id="dateSort" style="cursor:pointer;">
                        Date
                    </td>
                    <td>Partner</td>
                    <td>Contact</td>
                    <td class="status-col">Status</td>
                    <td class="status-col">Action</td>
                </tr>
            </thead>
            <tbody class="table-body">
                @forelse(($partnersPendingApproval ?? collect()) as $partner)
                    @php
                        $pName = $partner->company_name ?? $partner->name ?? 'Partner';
                        $pInitial = strtoupper(substr(trim($pName), 0, 1)) ?: 'P';
                    @endphp
                    <tr class="approval-row table-row filter-row" data-status="Pending">
                        <td class="approval-date">
                            {{ optional($partner->created_at)->format('d M, Y') ?? '-' }}
                        </td>
                        <td class="customer">
                            <div class="avatar blue">{{ $pInitial }}</div>
                            <div>
                                <h5>{{ $pName }}</h5>
                                <p>{{ $partner->email ?? '-' }}</p>
                            </div>
                        </td>
                        <td class="contact-info">
                            <h5>{{ $partner->email ?? '-' }}</h5>
                            <p>{{ $partner->mobile ?? $partner->phone ?? '-' }}</p>
                        </td>
                        <td class="status-col">
                            <span class="badge pending">Pending</span>
                        </td>
                        <td class="status-col approval-actions">
                            <a href="{{ route('superadmin.partner_requests.show', $partner->id) }}" class="action-btn">
                                <i data-lucide="chevron-right"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr class="approval-row table-row">
                        <td colspan="5">No pending partner approvals.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.lucide) {
        lucide.createIcons();
    }

    var typeDashboard = @json($typeDashboard ?? ['b2b' => [], 'b2c' => []]);
    var currentType = 'b2b';
    var currentPeriod = 'monthly';

    var fmtInr = function (n, decimals) {
        var d = typeof decimals === 'number' ? decimals : 2;
        return '₹' + Number(n || 0).toLocaleString('en-IN', {
            minimumFractionDigits: d,
            maximumFractionDigits: d
        });
    };

    function escHtml(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function currentSlice() {
        return typeDashboard[currentType] || typeDashboard.b2b || {};
    }

    function getPeriod(period) {
        var graph = (currentSlice().salesGraph || {})[period] || null;
        if (graph && graph.labels && graph.labels.length) {
            return graph;
        }
        return {
            labels: ['N/A'],
            salesSeries: [0],
            orderCountSeries: [0],
            periodRevenue: 0,
            periodOrders: 0
        };
    }

    function renderRecentOrders(rows) {
        var tbody = document.getElementById('dashRecentOrdersBody');
        if (!tbody) return;

        if (!rows || !rows.length) {
            tbody.innerHTML = '<tr class="order-row table-row"><td colspan="6">No recent orders found.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(function (order) {
            var name = order.customer_name || 'Guest';
            var initial = String(name).trim().charAt(0).toUpperCase() || 'O';
            return '<tr class="order-row table-row">' +
                '<td class="order-id"><small>' + escHtml(order.created_at) + '</small>' +
                '<span>' + escHtml(order.order_no) + '</span></td>' +
                '<td class="customer"><div class="avatar purple">' + escHtml(initial) + '</div><div>' +
                '<h5>' + escHtml(name) + '</h5><p>' + escHtml(order.domain_name || '-') + '</p></div></td>' +
                '<td class="plan-info"><div class="plan-icon"><img src="' + escHtml(order.provider_icon || @json(asset('superadmin/images/tizzy.png'))) + '" alt="' + escHtml(order.provider_name || 'Provider') + '"></div><div>' +
                '<h5>' + escHtml(order.plan_name) + '</h5><p>' + escHtml(order.provider_name) + '</p></div></td>' +
                '<td class="amount"><strong>' + fmtInr(order.total_amount) + '</strong>' +
                '<p>' + escHtml(String(order.order_type || currentType).toUpperCase()) + '</p></td>' +
                '<td class="status-col"><span class="badge ' + escHtml(order.badge_class || 'pending') + '">' +
                escHtml(String(order.status || 'pending')) + '</span></td>' +
                '<td class="actions"><a href="' + escHtml(order.view_url || '#') + '" class="action-btn">' +
                '<i data-lucide="eye"></i></a></td></tr>';
        }).join('');

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    var salesChart = null;
    var chartEl = document.getElementById('salesChart');
    if (chartEl && typeof Chart !== 'undefined') {
        var existing = (typeof Chart.getChart === 'function') ? Chart.getChart(chartEl) : null;
        if (existing) {
            existing.destroy();
        }

        var initial = getPeriod(currentPeriod);
        salesChart = new Chart(chartEl, {
            type: 'line',
            data: {
                labels: initial.labels,
                datasets: [{
                    label: 'Sales',
                    data: initial.salesSeries,
                    borderColor: '#0355ac',
                    backgroundColor: 'rgba(3, 85, 172, 0.08)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                return '₹' + Number(value).toLocaleString('en-IN');
                            }
                        }
                    }
                }
            }
        });
    }

    function applyPeriod(period) {
        currentPeriod = period || currentPeriod;
        var data = getPeriod(currentPeriod);

        if (salesChart) {
            salesChart.data.labels = data.labels;
            salesChart.data.datasets[0].data = data.salesSeries;
            salesChart.update();
        }

        var titleMap = { weekly: 'Weekly', monthly: 'Monthly', yearly: 'Yearly' };
        var title = titleMap[currentPeriod] || 'Monthly';

        var revenueLabel = document.getElementById('periodRevenueLabel');
        var revenueValue = document.getElementById('periodRevenueValue');
        var ordersLabel = document.getElementById('periodOrdersLabel');
        var ordersValue = document.getElementById('periodOrdersValue');

        if (revenueLabel) revenueLabel.textContent = title + ' Revenue';
        if (revenueValue) revenueValue.textContent = fmtInr(data.periodRevenue);
        if (ordersLabel) ordersLabel.textContent = title + ' Orders';
        if (ordersValue) ordersValue.textContent = String(data.periodOrders || 0);
    }

    function applyUserType(type) {
        currentType = type === 'b2c' ? 'b2c' : 'b2b';
        var slice = currentSlice();

        var unpaid = document.getElementById('dashUnpaidValue');
        var activeSubs = document.getElementById('dashActiveSubsValue');
        var partnersLabel = document.getElementById('dashPartnersLabel');
        var partnersValue = document.getElementById('dashPartnersValue');
        var totalOrders = document.getElementById('dashTotalOrdersValue');
        var revenue = document.getElementById('dashRevenueValue');
        var activePartnersLabel = document.getElementById('dashActivePartnersLabel');
        var activePartnersValue = document.getElementById('dashActivePartnersValue');
        var financeOrders = document.getElementById('dashFinanceOrdersValue');
        var quickPartnersLabel = document.getElementById('dashQuickPartnersLabel');
        var quickPartnersValue = document.getElementById('dashQuickPartnersValue');
        var quickOrders = document.getElementById('dashQuickOrdersValue');
        var quickRevenue = document.getElementById('dashQuickRevenueValue');
        var ordersShowing = document.getElementById('dashOrdersShowingTotal');
        var partnerSection = document.getElementById('dashPartnerApprovalsSection');

        if (unpaid) unpaid.textContent = fmtInr(slice.unpaidAmount, 0);
        if (activeSubs) activeSubs.textContent = String(slice.activeSubscriptions || 0);
        if (partnersLabel) partnersLabel.textContent = slice.partnersOrCustomersLabel || 'Total Partners';
        if (partnersValue) partnersValue.textContent = String(slice.partnersOrCustomers || 0);
        if (totalOrders) totalOrders.textContent = String(slice.totalOrders || 0);
        if (revenue) revenue.textContent = fmtInr(slice.revenue);
        if (activePartnersLabel) activePartnersLabel.textContent = slice.activePartnersOrCustomersLabel || 'Active Partners';
        if (activePartnersValue) activePartnersValue.textContent = String(slice.activePartnersOrCustomers || 0);
        if (financeOrders) financeOrders.textContent = String(slice.totalOrders || 0);
        if (quickPartnersLabel) quickPartnersLabel.textContent = slice.partnersOrCustomersLabel || 'Total Partners';
        if (quickPartnersValue) quickPartnersValue.textContent = String(slice.partnersOrCustomers || 0);
        if (quickOrders) quickOrders.textContent = String(slice.totalOrders || 0);
        if (quickRevenue) quickRevenue.textContent = fmtInr(slice.revenue);
        if (ordersShowing) ordersShowing.textContent = String(slice.totalOrders || 0);
        if (partnerSection) partnerSection.style.display = currentType === 'b2b' ? '' : 'none';

        renderRecentOrders(slice.recentOrders || []);
        applyPeriod(currentPeriod);
    }

    document.querySelectorAll('.sales-filter button[data-period]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            document.querySelectorAll('.sales-filter button').forEach(function (b) {
                b.classList.remove('active');
            });
            this.classList.add('active');
            applyPeriod(this.getAttribute('data-period'));
        });
    });

    var typeSwitch = document.getElementById('dashboardTypeSwitch');
    if (typeSwitch) {
        typeSwitch.querySelectorAll('button[data-user-type]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                typeSwitch.querySelectorAll('button').forEach(function (b) {
                    b.classList.remove('active');
                });
                this.classList.add('active');
                applyUserType(this.getAttribute('data-user-type'));
            });
        });
    }

    applyUserType('b2b');
});
</script>
@endpush
