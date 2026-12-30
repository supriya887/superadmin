@php
    if (!function_exists('saHit')) {
        function saHit(string $p): bool
        {
            if (request()->routeIs($p)) return true;
            $path = trim(request()->path(), '/');
            $n = trim($p, '/');
            if ($n === '') return false;
            return str_contains($n, '*') ? fnmatch($n, $path) : ($path === $n || str_ends_with($path, '/' . $n) || str_contains($path, $n . '/'));
        }
    }
    if (!function_exists('saAny')) {
        function saAny(array $ps, callable $ok): bool
        {
            foreach ($ps as $p) {
                if ($ok((string) $p)) return true;
            }
            return false;
        }
    }
    if (!function_exists('saOpen')) {
        function saOpen(array $ps): string
        {
            return saAny($ps, fn ($x) => saHit($x)) ? 'open' : '';
        }
    }
    if (!function_exists('saActive')) {
        function saActive(array $ps): string
        {
            return saAny($ps, fn ($x) => saHit($x)) ? 'active' : '';
        }
    }

    $currentSaPath = '/' . trim(request()->path(), '/');

    $partnerApprovalsPending = \App\Models\Partner::query()
        ->where(function ($q) {
            $q->where('status', 'pending')->orWhere('status', 2)->orWhere('status', '2');
        })
        ->count();

    $partnersCount = 0;
    try {
        $partnersCount = (int) \App\Models\Partner::query()
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'inactive');
            })
            ->count();
    } catch (\Throwable) {
        $partnersCount = 0;
    }

    $ordersCount = 0;
    try {
        $ordersCount = (int) \App\Models\Order::query()->count();
    } catch (\Throwable) {
        $ordersCount = 0;
    }

    $creditRequestsPending = 0;
    foreach (['pgsql_billing', 'pgsql_auth', config('database.default')] as $creditRequestConnection) {
        if ($creditRequestConnection && \Illuminate\Support\Facades\Schema::connection($creditRequestConnection)->hasTable('credit_requests')) {
            $creditRequestsPending = \App\Models\CreditRequest::on($creditRequestConnection)
                ->whereRaw("LOWER(TRIM(COALESCE(status, 'pending'))) = 'pending'")
                ->count();
            break;
        }
    }
@endphp

<aside class="sidebar">

    <h5 class="menu-title">MENU</h5>

    <ul class="menu">
        {{-- Dashboard --}}
        @if(permission(26, 'View'))
        <li class="dashboard {{ saActive(['superadmin.dashboard']) }}">
            <a href="{{ route('superadmin.dashboard') }}" class="{{ saActive(['superadmin.dashboard']) }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="layout-dashboard"></i>
                    </div>
                    <span>Dashboard</span>
                </div>
            </a>
        </li>
        @endif

        {{-- Orders --}}
        @if(permission(10, 'View'))
        @php $ordersActive = (saActive(['superadmin.orders.*']) !== '' || str_contains($currentSaPath, 'superadmin/orders')) ? 'active' : ''; @endphp
        <li class="dashboard {{ $ordersActive }}">
            <a href="{{ route('superadmin.orders.index') }}" class="{{ $ordersActive }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="package"></i>
                    </div>
                    <span>Orders</span>
                </div>
                @if(($ordersCount ?? 0) > 0)
                    <span class="badge bg-secondary ms-auto">{{ $ordersCount }}</span>
                @endif
            </a>
        </li>
        @endif

        {{-- CRM Deals --}}
        <li class="dashboard {{ saActive(['crm.deals']) }}">
            <a href="{{ route('crm.deals') }}" class="{{ saActive(['crm.deals']) }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="briefcase"></i>
                    </div>
                    <span>CRM Deals</span>
                </div>
                @if(($crmDealsCount ?? 0) > 0)
                    <span class="badge bg-success ms-auto">{{ $crmDealsCount }}</span>
                @endif
            </a>
        </li>

        {{-- B2B --}}
        @if(permission(6, 'View') || permission(7, 'View') || permission(8, 'View'))
        @php
            $b2bOpen = saOpen([
                'superadmin.b2b_partners.*',
                'superadmin.b2b_partners.customers.*',
                'superadmin.partner_requests.*',
                'superadmin.renewals.*',
                'superadmin.b2b.add_subscription',
                'superadmin.b2b.add_subscription.store',
            ]);
        @endphp
        <li class="has-sub {{ $b2bOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="building-2"></i>
                        </div>
                    </div>
                    <span>B2B</span>
                </div>
                <div class="arrow-icon"><i data-lucide="chevron-down" class="arrow"></i></div>
            </a>

            <ul class="sub-menu" style="{{ $b2bOpen ? 'display: block;' : '' }}">
                @if(permission(6, 'View'))
                <li class="{{ saActive(['superadmin.b2b_partners.*', 'superadmin.b2b_partners.customers.*']) }}">
                    <a href="{{ route('superadmin.b2b_partners.list') }}" class="{{ saActive(['superadmin.b2b_partners.*', 'superadmin.b2b_partners.customers.*']) }}">
                        <div class="icon"><i data-lucide="users"></i></div> Partners
                    </a>
                </li>
                @endif

                @if(permission(7, 'View'))
                <li class="{{ saActive(['superadmin.partner_requests.*']) }}">
                    <a href="{{ route('superadmin.partner_requests.index') }}" class="{{ saActive(['superadmin.partner_requests.*']) }}">
                        <div class="icon"><i data-lucide="shield-check"></i></div> Partners Approval
                    </a>
                </li>
                @endif

                @if(permission(8, 'View'))
                <li class="{{ saActive(['superadmin.renewals.*']) }}">
                    <a href="{{ route('superadmin.renewals.index') }}" class="{{ saActive(['superadmin.renewals.*']) }}">
                        <div class="icon"><i data-lucide="rotate-cw"></i></div> Renews
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- B2C --}}
        @if(permission(9, 'View'))
        @php $b2cOpen = saOpen(['superadmin.b2c_customers.*']); @endphp
        <li class="has-sub {{ $b2cOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="user"></i>
                        </div>
                    </div>
                    <span>B2C</span>
                </div>
                <div class="arrow-icon"><i data-lucide="chevron-down" class="arrow"></i></div>
            </a>

            <ul class="sub-menu" style="{{ $b2cOpen ? 'display: block;' : '' }}">
                <li class="{{ saActive(['superadmin.b2c_customers.*']) }}">
                    <a href="{{ route('superadmin.b2c_customers.list') }}" class="{{ saActive(['superadmin.b2c_customers.*']) }}">
                        <div class="icon"><i data-lucide="users"></i></div> Customers
                    </a>
                </li>
            </ul>
        </li>
        @endif

        {{-- Transaction --}}
        @if(permission(28, 'View') || permission(11, 'View Invoice') || permission(11, 'View Details') || permission(11, 'Download Invoice') || permission(13, 'View Invoices') || permission(14, 'View') || permission(16, 'View'))
        @php
            $transactionsOpen = (
                saOpen(['superadmin.purchase_requests.*', 'superadmin.b2b_billing.*', 'superadmin.partner_invoices.*', 'superadmin.credit_requests.*', 'superadmin.refunds.*']) !== ''
                || str_contains($currentSaPath, 'superadmin/purchase-requests')
                || str_contains($currentSaPath, 'superadmin/b2b-billing')
                || str_contains($currentSaPath, 'superadmin/partner_invoices')
                || str_contains($currentSaPath, 'superadmin/credit-requests')
                || str_contains($currentSaPath, 'superadmin/refunds')
            ) ? 'open' : '';
        @endphp
        <li class="has-sub {{ $transactionsOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="receipt"></i>
                        </div>
                    </div>
                    <span>Transaction</span>
                </div>
                <div class="arrow-icon"><i data-lucide="chevron-down" class="arrow"></i></div>
            </a>

            <ul class="sub-menu" style="{{ $transactionsOpen ? 'display: block;' : '' }}">
                @if(permission(28, 'View'))
                <li class="{{ (saActive(['superadmin.purchase_requests.*']) !== '' || str_contains($currentSaPath, 'superadmin/purchase-requests')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.purchase_requests.index') }}">
                        <div class="icon"><i data-lucide="shopping-bag"></i></div> Purchase Requests
                    </a>
                </li>
                @endif

                @if(permission(11, 'View Invoice') || permission(11, 'View Details') || permission(11, 'Download Invoice'))
                <li class="{{ (saActive(['superadmin.b2b_billing.*']) !== '' || str_contains($currentSaPath, 'superadmin/b2b-billing')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.b2b_billing.index') }}">
                        <div class="icon"><i data-lucide="receipt"></i></div> Billing &amp; Invoice
                    </a>
                </li>
                @endif

                @if(permission(13, 'View Invoices'))
                <li class="{{ (saActive(['superadmin.partner_invoices.*']) !== '' || str_contains($currentSaPath, 'superadmin/partner_invoices')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.partner_invoices.index') }}">
                        <div class="icon"><i data-lucide="files"></i></div> Invoice Management
                    </a>
                </li>
                @endif

                @if(permission(14, 'View'))
                <li class="{{ (saActive(['superadmin.credit_requests.*']) !== '' || str_contains($currentSaPath, 'superadmin/credit-requests')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.credit_requests.index') }}">
                        <div class="icon"><i data-lucide="wallet"></i></div> Credit Request
                        @if($creditRequestsPending > 0)
                            <span class="badge bg-warning text-dark ms-auto">{{ $creditRequestsPending }}</span>
                        @endif
                    </a>
                </li>
                @endif

                @if(permission(16, 'View'))
                <li class="{{ (saActive(['superadmin.refunds.*']) !== '' || str_contains($currentSaPath, 'superadmin/refunds')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.refunds.index') }}">
                        <div class="icon"><i data-lucide="undo-2"></i></div> Refunds
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- User Management --}}
        @if(permission(17, 'View') || permission(18, 'View') || permission(19, 'View') || permission(20, 'View'))
        @php
            $userManagementOpen = (
                saOpen(['superadmin.user-creation-list', 'add-user-creation', 'superadmin.authority-table', 'superadmin.add-authority', 'superadmin.module-mst-table*', 'superadmin.add-module-mst*', 'superadmin.partner_logs.*']) !== ''
                || str_contains($currentSaPath, 'superadmin/user-creation-list')
                || str_contains($currentSaPath, 'superadmin/partner-logs')
            ) ? 'open' : '';
        @endphp
        <li class="has-sub {{ $userManagementOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="users"></i>
                        </div>
                    </div>
                    <span>User Management</span>
                </div>
                <div class="arrow-icon"><i data-lucide="chevron-down" class="arrow"></i></div>
            </a>

            <ul class="sub-menu" style="{{ $userManagementOpen ? 'display: block;' : '' }}">
                @if(permission(17, 'View'))
                <li class="{{ (saActive(['superadmin.user-creation-list', 'add-user-creation']) !== '' || str_contains($currentSaPath, 'superadmin/user-creation-list')) ? 'active' : '' }}">
                    <a href="{{ url('superadmin/user-creation-list') }}">
                        <div class="icon"><i data-lucide="user-plus"></i></div> Users
                    </a>
                </li>
                @endif

                @if(permission(18, 'View'))
                <li class="{{ saActive(['superadmin.authority-table', 'superadmin.add-authority']) }}">
                    <a href="{{ url('superadmin/authority-table') }}">
                        <div class="icon"><i data-lucide="key"></i></div> Permissions
                    </a>
                </li>
                @endif

                @if(permission(19, 'View'))
                <li class="{{ saActive(['superadmin.module-mst-table*', 'superadmin.add-module-mst*']) }}">
                    <a href="{{ url('superadmin/module-mst-table') }}">
                        <div class="icon"><i data-lucide="layers"></i></div> Module
                    </a>
                </li>
                @endif

                @if(permission(20, 'View'))
                <li class="{{ (saActive(['superadmin.partner_logs.*']) !== '' || str_contains($currentSaPath, 'superadmin/partner-logs')) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.partner_logs.index') }}">
                        <div class="icon"><i data-lucide="history"></i></div> Partner Login Logs
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- Master --}}
        @if(permission(21, 'Add') || permission(22, 'View') || permission(23, 'View') || permission(12, 'View'))
        @php
            $isPlansPath = str_contains($currentSaPath, '/superadmin/plans');
            $isProvidersPath = str_contains($currentSaPath, '/superadmin/providers');
            $isPromoPath = str_contains($currentSaPath, '/superadmin/promotions-coupens');
            $masterOpen = (saOpen(['superadmin.providers.*', 'superadmin.plans.*', 'superadmin.apps.*', 'superadmin.promostions_coupens.*', 'superadmin.promotions_coupons.*']) !== '' || $isProvidersPath || $isPlansPath || $isPromoPath) ? 'open' : '';
        @endphp
        <li class="has-sub {{ $masterOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="database"></i>
                        </div>
                    </div>
                    <span>Master</span>
                </div>
                <div class="arrow-icon">
                    <i data-lucide="chevron-down" class="arrow"></i>
                </div>
            </a>

            <ul class="sub-menu" style="{{ $masterOpen ? 'display: block;' : '' }}">
                @if(permission(21, 'Add'))
                <li class="{{ (saActive(['superadmin.plans.*']) !== '' || $isPlansPath) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.plans.add_selector') }}">
                        <div class="icon"><i data-lucide="plus-square"></i></div> Add Plan
                    </a>
                </li>
                @endif

                @if(permission(22, 'View'))
                <li class="{{ (saActive(['superadmin.providers.*']) !== '' || $isProvidersPath) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.providers.index') }}">
                        <div class="icon"><i data-lucide="cloud"></i></div> Provider
                    </a>
                </li>
                @endif

                @if(permission(23, 'View'))
                <li class="{{ saActive(['superadmin.apps.*']) }}">
                    <a href="{{ route('superadmin.apps.index') }}">
                        <div class="icon"><i data-lucide="sparkle"></i></div> Popular Apps
                    </a>
                </li>
                @endif

                @if(permission(12, 'View'))
                <li class="{{ (saActive(['superadmin.promostions_coupens.*', 'superadmin.promotions_coupons.*']) !== '' || $isPromoPath) ? 'active' : '' }}">
                    <a href="{{ route('superadmin.promostions_coupens.index') }}">
                        <div class="icon"><i data-lucide="ticket"></i></div> Promocode
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- Support Center --}}
        @if(permission(24, 'View') || permission(25, 'Submit Ticket') || permission(25, 'View'))
        @php
            $isTicketList = str_contains($currentSaPath, '/superadmin/support/tickets') && request()->query('filter') !== 'unassigned';
            $isNewTicket = str_contains($currentSaPath, '/superadmin/support/create');
            $isLiveChat = str_contains($currentSaPath, '/superadmin/support/chats');
            $isAgentReport = str_contains($currentSaPath, '/superadmin/support/report');
            $isTicketDetails = str_contains($currentSaPath, '/superadmin/support/details');
            $supportOpen = ($isTicketList || $isNewTicket || $isLiveChat || $isAgentReport || $isTicketDetails) ? 'open' : '';
        @endphp
        <li class="has-sub {{ $supportOpen }}">
            <a href="javascript:void(0)">
                <div class="left">
                    <div class="menu-icon-circle">
                        <div class="icon">
                            <i data-lucide="headset"></i>
                        </div>
                    </div>
                    <span>Support Center</span>
                </div>
                <div class="arrow-icon"><i data-lucide="chevron-down" class="arrow"></i></div>
            </a>

            <ul class="sub-menu" style="{{ $supportOpen ? 'display: block;' : '' }}">
                @if(permission(24, 'View'))
                <li class="{{ $isTicketList ? 'active' : '' }}">
                    <a href="{{ url('/superadmin/support/tickets') }}">
                        <div class="icon"><i data-lucide="ticket"></i></div> Ticket List
                    </a>
                </li>
                @endif

                @if(permission(25, 'Submit Ticket') || permission(25, 'View'))
                <li class="{{ $isNewTicket ? 'active' : '' }}">
                    <a href="{{ url('superadmin/support/create') }}">
                        <div class="icon"><i data-lucide="plus-circle"></i></div> New Ticket
                    </a>
                </li>
                @endif

                @if(permission(24, 'View'))
                <li class="{{ $isLiveChat ? 'active' : '' }}">
                    <a href="{{ url('superadmin/support/chats') }}">
                        <div class="icon"><i data-lucide="message-square"></i></div> Live Chat
                    </a>
                </li>
                <li class="{{ $isAgentReport ? 'active' : '' }}">
                    <a href="{{ url('superadmin/support/report') }}">
                        <div class="icon"><i data-lucide="bar-chart-2"></i></div> Support User Report
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- Settings --}}
        @if(permission(27, 'Setting Handle') || permission(27, 'View'))
        <li class="dashboard {{ saActive(['superadmin.settings.*']) }}">
            <a href="{{ route('superadmin.settings.index') }}" class="{{ saActive(['superadmin.settings.*']) }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="settings"></i>
                    </div>
                    <span>Settings</span>
                </div>
            </a>
        </li>
        @endif

        {{-- CRM Dashboard --}}
        @if(permission(26, 'View'))
        <li class="dashboard {{ saActive(['crm.dashboard']) }}">
            <a href="{{ route('crm.dashboard') }}" class="{{ saActive(['crm.dashboard']) }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="layout-grid"></i>
                    </div>
                    <span>CRM Dashboard</span>
                </div>
            </a>
        </li>
        @endif

        {{-- Logout --}}
        <li class="dashboard">
            <a href="{{ route('superadmin.logout') }}">
                <div class="left">
                    <div class="icon">
                        <i data-lucide="log-out"></i>
                    </div>
                    <span>Logout</span>
                </div>
            </a>
        </li>
    </ul>

</aside>