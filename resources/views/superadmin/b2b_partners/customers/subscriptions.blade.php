@extends('superadmin.layouts.app')

@push('styles')
<style>
    #transferCodeModal .credit-modal-box {
        max-width: 920px;
        text-align: left;
    }
    #planModal .credit-modal-box {
        max-width: 860px;
        text-align: left;
    }
    #transferCodeModal .transfer-grid,
    #planModal .plan-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    #transferCodeModal .transfer-grid > div,
    #planModal .plan-panel {
        border: 1px solid #E5E7EB;
        border-radius: 12px;
        padding: 16px;
        background: #fff;
    }
    #transferCodeModal .form-control,
    #planModal .form-control {
        width: 100%;
        border: 1px solid #E5E7EB;
        border-radius: 8px;
        padding: 10px 12px;
        font-size: 14px;
    }
    #transferCodeModal .input-group {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    #transferCodeModal .input-group .form-control {
        flex: 1;
    }
    #planModal .plan-list {
        max-height: 280px;
    }
    #planModal .plan-item.active-plan {
        background: #F3F6FF;
    }
    #planModal .current-plan-card {
        display: flex;
        align-items: center;
        gap: 12px;
        border: 1px solid #E5E7EB;
        border-radius: 12px;
        padding: 12px;
        margin-bottom: 16px;
    }
    #planModal .remain-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 14px;
    }
    @media (max-width: 768px) {
        #transferCodeModal .transfer-grid,
        #planModal .plan-grid,
        #planModal .remain-row {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
@php
    $custDisplayName = $customer->company_name ?: ($customer->name ?? '—');
    $custInitial = strtoupper(substr(trim((string) $custDisplayName), 0, 1)) ?: 'C';
    $custStatusActive = (string) ($customer->status ?? '1') === '1' || strtolower((string) ($customer->status ?? '')) === 'active';
    $fullAddress = collect([
        $customer->address ?? $customer->company_address ?? null,
        $customer->city ?? null,
        $customer->state ?? null,
        $customer->pincode ?? $customer->zip_code ?? null,
        $customer->country ?? null,
    ])->filter()->implode(', ');
    $backUrl = route('superadmin.b2b_partners.customers.list', ['partner_id' => $encryptedPartnerId]);
    $cards = $subscriptionCards ?? collect();
    $cardTotal = $cards->count();
    $txnRows = ($transactions ?? collect())->concat($invoices ?? collect());
    $txnTotal = $txnRows->count();
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.list') }}">B2B</a>
                <span>/</span>
                <a href="{{ $backUrl }}">Partners</a>
            </p>
        </div>
        <h2>Customer Details - <span>{{ $customer->customer_no ?? $customer->id }}</span></h2>
    </div>
    <div class="back">
        <a href="{{ $backUrl }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

<div class="customer-dashboard">
    <div class="dashboard-grid">

        <aside class="customer-info">
            <div class="customer-card common-table-card p-16">
                <div class="card-header">
                    <h3><i data-lucide="circle-user"></i>Customer Information</h3>
                    <span class="{{ $custStatusActive ? 'approve-btn' : 'reject-btn' }}">
                        {{ $custStatusActive ? 'Active' : 'Inactive' }}
                    </span>
                </div>

                <div class="customer">
                    <div class="avatar purple">{{ $custInitial }}</div>
                    <div>
                        <h5>{{ $custDisplayName }}</h5>
                        <div class="order-id"><span>Customer Id : {{ $customer->id }}</span></div>
                    </div>
                </div>

                <div class="info-list">
                    <div class="info-item">
                        <label>Full Name</label>
                        <p>{{ $customer->name ?: '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>Email</label>
                        <p>{{ $customer->email ?: '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>Contact No.</label>
                        <p>{{ $customer->mobile ?: '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>GSTIN</label>
                        <p>{{ $customer->gstin ?: '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>PAN No.</label>
                        <p>{{ $customer->pan_no ?: '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>Address</label>
                        <p>{{ $fullAddress !== '' ? $fullAddress : '—' }}</p>
                    </div>
                    <div class="info-item">
                        <label>Create On</label>
                        <p>{{ !empty($customer->created_at) ? \Carbon\Carbon::parse($customer->created_at)->format('d M Y') : '—' }}</p>
                    </div>
                </div>
            </div>

            <div class="quick-action-card common-table-card p-16">
                <div class="card-header">
                    <h3><i data-lucide="mouse-pointer-click"></i>Quick Action</h3>
                </div>
                <ul class="quick-links">
                    <li>
                        <i data-lucide="square-pen"></i>
                        <a href="{{ route('superadmin.b2b_partners.customers.edit', ['partner_id' => $encryptedPartnerId, 'id' => \Illuminate\Support\Facades\Crypt::encrypt($customer->id)]) }}">Edit Customer</a>
                    </li>
                    <li>
                        <i data-lucide="shopping-cart"></i>
                        <a href="{{ route('superadmin.orders.index') }}">Create Order</a>
                    </li>
                </ul>
            </div>
        </aside>

        <main class="customer-content">
            <section class="dashboard-stats">
                <div class="stats-grid-4">
                    <div class="summary-card">
                        <div class="stat-top">
                            <div class="card-icon blue"><i data-lucide="layers"></i></div>
                            <span class="card-badge">Active</span>
                        </div>
                        <div class="stat-content">
                            <h4>Total Subscriptions</h4>
                            <h2>{{ $totalSubscriptions ?? 0 }}</h2>
                        </div>
                    </div>

                    <div class="summary-card">
                        <div class="stat-top">
                            <div class="card-icon orange"><i data-lucide="file-check-corner"></i></div>
                            <span class="card-badge">This Month</span>
                        </div>
                        <div class="stat-content">
                            <h4>Renewals Due</h4>
                            <h2>{{ $renewalsDue ?? 0 }}</h2>
                        </div>
                    </div>

                    <div class="summary-card">
                        <div class="stat-top">
                            <div class="card-icon green"><i data-lucide="users"></i></div>
                            <span class="card-badge">Life Time</span>
                        </div>
                        <div class="stat-content">
                            <h4>Total Spent</h4>
                            <h2>₹{{ number_format((float) ($totalSpent ?? 0), 2) }}</h2>
                        </div>
                    </div>

                    <div class="summary-card">
                        <div class="stat-top">
                            <div class="card-icon red"><i data-lucide="ticket"></i></div>
                            <span class="card-badge">Active</span>
                        </div>
                        <div class="stat-content">
                            <h4>Open Tickets</h4>
                            <h2>{{ $openTickets ?? 0 }}</h2>
                        </div>
                    </div>
                </div>
            </section>

            <section class="common-table-section">
                <div class="common-table-card">
                    <div class="common-table-header">
                        <div>
                            <h3>Current Subscriptions</h3>
                            <p id="subShowingText">
                                Showing <strong>0</strong> from <strong>{{ $cardTotal }}</strong> Subscriptions
                            </p>
                        </div>
                        <a href="{{ $billingUrl ?? '#' }}" class="view-all">View All</a>
                    </div>

                    <div class="table-filter-wrap" id="filterPanel">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <h6>Status :</h6>
                                <div class="filter-options" data-filter-key="status">
                                    <button type="button" class="chip active" data-value="all">All</button>
                                    <button type="button" class="chip" data-value="active">Active</button>
                                    <button type="button" class="chip" data-value="expiring">Expiring</button>
                                    <button type="button" class="chip" data-value="expired">Expired</button>
                                </div>
                            </div>

                            <div class="filter-group">
                                <h6>Services :</h6>
                                <div class="filter-options" data-filter-key="service">
                                    <button type="button" class="chip active" data-value="all">All</button>
                                    <button type="button" class="chip" data-value="tizzy">Tizzy Mail</button>
                                    <button type="button" class="chip" data-value="microsoft">Microsoft Solutions</button>
                                    <button type="button" class="chip" data-value="google">Google Workspace</button>
                                </div>
                            </div>

                            <div class="filter-group">
                                <h6>Expiry Range :</h6>
                                <div class="filter-options" data-filter-key="expiry">
                                    <button type="button" class="chip active" data-value="all">All</button>
                                    <button type="button" class="chip" data-value="today">Today</button>
                                    <button type="button" class="chip" data-value="20">Next 20 days</button>
                                    <button type="button" class="chip" data-value="40">Next 40 days</button>
                                </div>
                            </div>

                            <div class="filter-group">
                                <h6>License Count :</h6>
                                <div class="filter-options">
                                    <select class="chip" id="licenseFilter">
                                        <option value="all" selected>All</option>
                                        <option value="1-10">1-10</option>
                                        <option value="11-25">11-25</option>
                                        <option value="26-50">26-50</option>
                                        <option value="51-100">51-100</option>
                                        <option value="100+">100+</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="table-filter">
                        <div class="border-line"></div>
                        <button type="button" class="filter-btn" id="toggleFilter">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                                <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Filters</span>
                        </button>
                    </div>

                    <div class="order-history-table">
                        <div class="subscription-list" id="subscriptionList">
                            @forelse ($cards as $card)
                                @php
                                    $statusClass = match ($card->life_cycle) {
                                        'expired' => 'pending',
                                        'expiring' => 'pending',
                                        'pending' => 'pending',
                                        default => 'active',
                                    };
                                @endphp
                                <div
                                    class="subscription-card table-row"
                                    data-status="{{ $card->life_cycle }}"
                                    data-service="{{ $card->service }}"
                                    data-days="{{ $card->days_left !== null ? $card->days_left : '' }}"
                                    data-qty="{{ $card->quantity }}"
                                >
                                    <div class="sub-left">
                                        <div class="sub-icon">
                                            <img src="{{ $card->icon_url }}" alt="{{ $card->icon_alt }}">
                                        </div>
                                        <div class="sub-content">
                                            <h4>{{ $card->plan_title }}</h4>
                                            <p class="price">
                                                ₹{{ number_format((float) $card->price, 0) }}
                                                <span>Per User / Per Year</span>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="sub-right">
                                        <span class="status {{ $statusClass }}">{{ $card->status_label }}</span>
                                    </div>

                                    <div class="sub-meta">
                                        <span><i data-lucide="layers-3"></i> {{ $card->order_no }}</span>
                                        <span><i data-lucide="globe"></i> {{ $card->domain_name !== '' ? $card->domain_name : '—' }}</span>
                                        <span><i data-lucide="users"></i> {{ $card->quantity }} Users</span>
                                        <span><i data-lucide="refresh-cw"></i> {{ $card->end_date }}</span>
                                        @if ($card->can_renew && $card->renew_url)
                                            <a href="{{ $card->renew_url }}" class="text-primary small fw-semibold ms-1">Renew</a>
                                        @endif
                                    </div>

                                    <div class="sub-right">
                                        <a href="{{ $card->details_url }}" class="action-btn" title="View">
                                            <i data-lucide="chevron-right"></i>
                                        </a>
                                    </div>
                                </div>
                            @empty
                                <div class="p-4 text-muted">No subscriptions found for this customer.</div>
                            @endforelse
                        </div>
                        <div id="subEmptyFilter" class="p-4 text-muted d-none">No subscriptions match the selected filters.</div>
                    </div>
                </div>
            </section>

            <section class="common-table-section">
                <div class="common-table-card">
                    <div class="common-table-header">
                        <div>
                            <h3>Transactions</h3>
                            <p>
                                Showing <strong>{{ min(10, $txnTotal) }}</strong> from <strong>{{ $txnTotal }}</strong> records
                            </p>
                        </div>
                        <a href="{{ $billingUrl ?? '#' }}" class="view-all">View All</a>
                    </div>

                    <div class="transaction-tabs-wrap">
                        <div class="transaction-tabs">
                            <div class="tab-indicator"></div>
                            <button type="button" class="tab-btn active" data-filter="transaction">Transactions</button>
                            <button type="button" class="tab-btn" data-filter="invoice">Invoice</button>
                        </div>
                        <a href="{{ $billingUrl ?? '#' }}" class="download-link">
                            <i data-lucide="download"></i>
                            Download List
                        </a>
                    </div>

                    <div class="transaction-list" id="transactionList">
                        @forelse ($transactions ?? [] as $txn)
                            <div class="transaction-row table-row" data-type="transaction">
                                <div class="order-id">
                                    <small>{{ $txn->date_label }}</small>
                                    <span>{{ $txn->ref }}</span>
                                </div>
                                <div class="txn-details">
                                    <h4>{{ $txn->title }}</h4>
                                    <p>{{ $txn->subtitle }}</p>
                                </div>
                                <div class="txn-status">
                                    <span class="badge {{ $txn->status_class }}">{{ $txn->status }}</span>
                                </div>
                                <div class="txn-amount">₹ {{ number_format((float) $txn->amount, 2) }}</div>
                                <a href="{{ $txn->url }}" class="action-btn">
                                    <i data-lucide="chevron-right"></i>
                                </a>
                            </div>
                        @empty
                            <div class="transaction-row table-row" data-type="transaction">
                                <div class="txn-details"><p class="text-muted mb-0">No transactions yet.</p></div>
                            </div>
                        @endforelse

                        @foreach ($invoices ?? [] as $inv)
                            <div class="transaction-row table-row" data-type="invoice">
                                <div class="order-id">
                                    <small>{{ $inv->date_label }}</small>
                                    <span>{{ $inv->ref }}</span>
                                </div>
                                <div class="txn-details">
                                    <h4>{{ $inv->title }}</h4>
                                    <p>{{ $inv->subtitle }}</p>
                                </div>
                                <div class="txn-status">
                                    <span class="badge {{ $inv->status_class }}">{{ $inv->status }}</span>
                                </div>
                                <div class="txn-amount">₹ {{ number_format((float) $inv->amount, 2) }}</div>
                                <a href="{{ $inv->url }}" class="action-btn">
                                    <i data-lucide="chevron-right"></i>
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        </main>
    </div>
</div>

{{-- Transfer Code Modal --}}
<div class="credit-modal" id="transferCodeModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="transferCodeModalLabel">Transfer Your Google Workspace Account</h2>
        <div class="transfer-grid">
            <div>
                <h6 style="font-weight:600;margin-bottom:6px;">Copy Identifier</h6>
                <p class="credit-info" style="margin-bottom:12px;">Use this identifier to initiate the transfer from your existing admin panel.</p>
                <div class="input-group" style="margin-bottom:16px;">
                    <input type="text" class="form-control" id="transferCodeDisplay" readonly>
                    <button class="submit-btn copy-transfer-code" title="Copy to clipboard" type="button" style="min-width:auto;padding:10px 14px;">Copy</button>
                </div>
                <h6 style="font-weight:600;margin-bottom:6px;">Enter your domain name</h6>
                <input type="text" class="form-control" id="transferRequestDomain" placeholder="example.com" style="margin-bottom:16px;">
                <button id="sendTransferRequestBtn" type="button" class="submit-btn">Transfer My Account</button>
            </div>
            <div>
                <h3 style="font-size:18px;font-weight:700;margin-bottom:10px;">How does it work?</h3>
                <p class="credit-info">We move all your email accounts from the old provider to us by keeping the data intact.</p>
                <p class="credit-info">The admin account details to manage your Google account remain the same.</p>
                <p class="credit-info"><strong>Note:</strong> Your existing tenure with the other provider, if any does not get moved to us.</p>
                <h4 style="font-size:16px;font-weight:700;margin:12px 0 6px;">Have more doubts?</h4>
                <a href="#" style="color:#F7577E;font-weight:700;text-decoration:none;">Contact our support team</a>
            </div>
        </div>
    </div>
</div>

{{-- Upgrade/Downgrade Plan Modal --}}
<div class="credit-modal" id="planModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Upgrade / Downgrade Plan</h2>
        <p class="credit-info">For : <strong id="modalPlanDomainName">—</strong></p>

        <div class="plan-grid">
            <div class="plan-panel">
                <div class="current-plan-card">
                    <div id="currentPlanAvatar" style="width:42px;height:42px;border-radius:50%;border:1px solid #E5E7EB;display:flex;align-items:center;justify-content:center;background:#F8FAFC;">
                        <span style="color:#16a34a;font-weight:700;">Y</span>
                    </div>
                    <div>
                        <div style="font-weight:700;font-size:14px;" id="currentPlanTitle"></div>
                        <div class="credit-info" id="currentPlanPrice" style="margin:0;"></div>
                    </div>
                </div>
                <div class="remain-row">
                    <div>
                        <label class="credit-info" style="display:block;margin-bottom:4px;">Remaining Days</label>
                        <strong id="remainingDays" style="font-size:20px;">—</strong>
                    </div>
                    <div>
                        <label class="credit-info" style="display:block;margin-bottom:4px;">Remaining Value</label>
                        <strong id="remainingValue" style="font-size:20px;">—</strong>
                    </div>
                </div>
                <p class="credit-info" style="margin:0;">
                    <strong>Note :</strong> Remaining value will be adjusted in your updated plan pricing for the remaining days.
                </p>
            </div>

            <div class="plan-panel">
                <h6 style="font-weight:600;margin-bottom:10px;">Select New Plan</h6>
                <input type="text" id="planSearch" class="form-control" placeholder="Search Plan" style="margin-bottom:12px;">
                <div class="plan-list" id="planContainer"></div>
            </div>
        </div>

        <div style="text-align:center;margin-top:18px;">
            <button id="confirmBtn" type="button" class="submit-btn" disabled>Confirm & Proceed to Payment</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    var planModalProviderIcons = {
        1: @json(asset('public/home/images/tizzy.png')),
        2: @json(asset('public/home/images/microsoft.png')),
        3: @json(asset('public/home/images/google.png'))
    };
    var planModalDataUrl = @json(route('superadmin.b2b_partners.customers.subscription_plan_modal', ['partner_id' => '__PARTNER__', 'subscription_id' => '__SUB__']));
    var transferRequestStoreUrl = @json(url('superadmin.domain_transfer_requests.store'));

    $(document).ready(function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        var filterPanel = document.getElementById('filterPanel');
        var toggleFilterBtn = document.getElementById('toggleFilter');
        if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
            toggleFilterBtn.dataset.bound = '1';
            toggleFilterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
            });
        }

        var filters = { status: 'all', service: 'all', expiry: 'all', license: 'all' };
        var cards = Array.from(document.querySelectorAll('#subscriptionList .subscription-card'));
        var emptyEl = document.getElementById('subEmptyFilter');
        var showingText = document.getElementById('subShowingText');

        function inLicenseRange(qty, range) {
            if (range === 'all') return true;
            qty = parseInt(qty, 10) || 0;
            if (range === '1-10') return qty >= 1 && qty <= 10;
            if (range === '11-25') return qty >= 11 && qty <= 25;
            if (range === '26-50') return qty >= 26 && qty <= 50;
            if (range === '51-100') return qty >= 51 && qty <= 100;
            if (range === '100+') return qty >= 100;
            return true;
        }

        function applySubFilters() {
            var visible = 0;
            cards.forEach(function (card) {
                var statusOk = filters.status === 'all' || card.dataset.status === filters.status;
                var serviceOk = filters.service === 'all' || card.dataset.service === filters.service;
                var days = card.dataset.days === '' ? null : parseInt(card.dataset.days, 10);
                var expiryOk = true;
                if (filters.expiry === 'today') {
                    expiryOk = days === 0;
                } else if (filters.expiry === '20') {
                    expiryOk = days !== null && days >= 0 && days <= 20;
                } else if (filters.expiry === '40') {
                    expiryOk = days !== null && days >= 0 && days <= 40;
                }
                var licenseOk = inLicenseRange(card.dataset.qty, filters.license);
                var show = statusOk && serviceOk && expiryOk && licenseOk;
                card.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (emptyEl) emptyEl.classList.toggle('d-none', visible !== 0 || cards.length === 0);
            if (showingText) {
                showingText.innerHTML = 'Showing <strong>' + visible + '</strong> from <strong>' + cards.length + '</strong> Subscriptions';
            }
        }

        document.querySelectorAll('#filterPanel .filter-options[data-filter-key]').forEach(function (group) {
            group.addEventListener('click', function (e) {
                var btn = e.target.closest('.chip');
                if (!btn || btn.tagName === 'SELECT') return;
                group.querySelectorAll('.chip').forEach(function (c) { c.classList.remove('active'); });
                btn.classList.add('active');
                filters[group.dataset.filterKey] = btn.dataset.value || 'all';
                applySubFilters();
            });
        });

        $('#licenseFilter').on('change', function () {
            filters.license = $(this).val() || 'all';
            applySubFilters();
        });

        applySubFilters();

        // Transaction / Invoice tabs
        var tabs = document.querySelectorAll('.transaction-tabs .tab-btn');
        var rows = document.querySelectorAll('#transactionList .transaction-row');
        var indicator = document.querySelector('.transaction-tabs .tab-indicator');

        function moveIndicator(button) {
            if (!indicator || !button) return;
            var parentRect = button.parentElement.getBoundingClientRect();
            var rect = button.getBoundingClientRect();
            indicator.style.width = rect.width + 'px';
            indicator.style.transform = 'translateX(' + (rect.left - parentRect.left) + 'px)';
        }

        function filterTxnRows(type) {
            rows.forEach(function (row) {
                var rowType = row.getAttribute('data-type');
                if (!rowType) {
                    row.style.display = type === 'transaction' ? '' : 'none';
                    return;
                }
                row.style.display = rowType === type ? '' : 'none';
            });
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                tabs.forEach(function (b) { b.classList.remove('active'); });
                this.classList.add('active');
                moveIndicator(this);
                filterTxnRows(this.dataset.filter);
            });
        });

        var activeTab = document.querySelector('.transaction-tabs .tab-btn.active');
        if (activeTab) {
            moveIndicator(activeTab);
            filterTxnRows(activeTab.dataset.filter);
        }
        window.addEventListener('resize', function () {
            var active = document.querySelector('.transaction-tabs .tab-btn.active');
            if (active) moveIndicator(active);
        });

        function openCreditModal(id) {
            var el = document.getElementById(id);
            if (!el) return;
            el.classList.add('active');
            el.setAttribute('aria-hidden', 'false');
        }
        function closeCreditModal(id) {
            var el = document.getElementById(id);
            if (!el) return;
            el.classList.remove('active');
            el.setAttribute('aria-hidden', 'true');
        }

        document.querySelectorAll('#transferCodeModal, #planModal').forEach(function (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeCreditModal(modal.id);
            });
        });

        $(document).on('click', '.transfer-code-btn', function () {
            var domainName = $(this).data('domain-name');
            $('#transferRequestDomain').val(domainName || '');
            $('#transferCodeDisplay').val('Loading...');
            openCreditModal('transferCodeModal');

            $.ajax({
                url: '{{ route('superadmin.get_transfer_code') }}',
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    domain_name: domainName
                },
                success: function (response) {
                    if (response.success) {
                        $('#transferCodeDisplay').val(response.transfer_code);
                    } else {
                        $('#transferCodeDisplay').val(response.message || 'Error fetching code.');
                    }
                },
                error: function () {
                    $('#transferCodeDisplay').val('Error: Could not retrieve code.');
                }
            });
        });

        $('.copy-transfer-code').on('click', function () {
            var transferCode = $('#transferCodeDisplay').val();
            navigator.clipboard.writeText(transferCode).then(function () {
                alertify.success('Transfer Code copied to clipboard!');
            }).catch(function (err) {
                alertify.error('Could not copy text: ' + err);
            });
        });

        $('#sendTransferRequestBtn').on('click', function () {
            var domainName = ($('#transferRequestDomain').val() || '').trim();
            var transferCode = ($('#transferCodeDisplay').val() || '').trim();
            if (!domainName) {
                alertify.error('Please enter your domain name.');
                $('#transferRequestDomain').focus();
                return;
            }
            if (!transferCode || transferCode.toLowerCase().indexOf('error') === 0 || transferCode.toLowerCase() === 'loading...') {
                alertify.error('Transfer code is not ready yet. Please try again.');
                return;
            }

            var $btn = $(this);
            $btn.prop('disabled', true).text('Sending Request...');
            $.ajax({
                url: transferRequestStoreUrl,
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    domain_name: domainName,
                    transfer_code: transferCode,
                    requested_by_type: 'customer',
                    requested_by_id: '{{ $customer->id }}'
                },
                success: function (res) {
                    if (res.success) {
                        alertify.success(res.message || 'Request sent successfully.');
                        closeCreditModal('transferCodeModal');
                    } else {
                        alertify.error(res.message || 'Unable to send request.');
                    }
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && (xhr.responseJSON.message || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0])))
                        ? (xhr.responseJSON.message || Object.values(xhr.responseJSON.errors)[0][0])
                        : 'Unable to send request.';
                    alertify.error(msg);
                },
                complete: function () {
                    $btn.prop('disabled', false).text('Transfer My Account');
                }
            });
        });

        $(document).on('click', '.upgrade-downgrade-btn', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var partnerId = $btn.data('partner-id');
            var subscriptionId = $btn.data('subscription-id');
            var direction = $btn.data('direction') || 'upgrade';
            var url = planModalDataUrl.replace('__PARTNER__', encodeURIComponent(partnerId)).replace('__SUB__', encodeURIComponent(subscriptionId)) + '?direction=' + encodeURIComponent(direction);

            $('#planContainer').html('<p class="credit-info" style="padding:12px;margin:0;">Loading plans…</p>');
            $('#confirmBtn').prop('disabled', true);
            $('#planSearch').val('');
            openCreditModal('planModal');

            $.getJSON(url)
                .done(function (res) {
                    if (!res.success) {
                        $('#planContainer').html('<p class="credit-info" style="color:#F7577E;padding:12px;margin:0;">' + (res.message || 'Unable to load.') + '</p>');
                        return;
                    }
                    $('#modalPlanDomainName').text(res.domain_name || '—');
                    $('#currentPlanTitle').text(res.current_plan.title || '');
                    $('#currentPlanPrice').text(res.current_plan.price_label || '');
                    $('#remainingDays').text(res.remaining_days);
                    $('#remainingValue').text('₹' + res.remaining_value_formatted);

                    var pid = parseInt(res.current_plan.provider_id, 10);
                    var iconSrc = planModalProviderIcons[pid];
                    var $av = $('#currentPlanAvatar');
                    $av.empty();
                    if (iconSrc) {
                        $av.append($('<img>', { src: iconSrc, alt: '', css: { maxWidth: '24px', maxHeight: '24px' } }));
                    } else {
                        $av.append($('<span>', { text: 'Y', css: { color: '#16a34a', fontWeight: '700' } }));
                    }

                    $('#planContainer').empty();
                    if (!res.plans || !res.plans.length) {
                        $('#planContainer').html('<p class="credit-info" style="padding:12px;margin:0;">No alternate plans available.</p>');
                        return;
                    }
                    $.each(res.plans, function (i, plan) {
                        var $row = $('<div>', {
                            class: 'plan-item current-plan-card',
                            role: 'button',
                            'data-plan-id': plan.id,
                            css: { cursor: 'pointer', marginBottom: '8px' }
                        });
                        var $iconWrap = $('<div>', {
                            css: {
                                width: '42px', height: '42px', borderRadius: '50%', border: '1px solid #E5E7EB',
                                display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#F8FAFC', flexShrink: '0'
                            }
                        });
                        if (planModalProviderIcons[pid]) {
                            $iconWrap.append($('<img>', { src: planModalProviderIcons[pid], alt: '', css: { maxWidth: '24px', maxHeight: '24px' } }));
                        } else {
                            $iconWrap.append($('<span>', { text: 'Y', css: { color: '#16a34a', fontWeight: '700', fontSize: '13px' } }));
                        }
                        var $txt = $('<div>');
                        $txt.append($('<div>', { text: plan.name, css: { fontWeight: '700', fontSize: '14px' } }));
                        $txt.append($('<div>', { class: 'credit-info', text: plan.price_label, css: { margin: 0 } }));
                        $row.append($iconWrap, $txt);
                        $('#planContainer').append($row);
                    });

                    $('#planContainer').off('click', '.plan-item').on('click', '.plan-item', function () {
                        $('#planContainer .plan-item').removeClass('active-plan');
                        $(this).addClass('active-plan');
                        $('#confirmBtn').prop('disabled', false);
                    });
                })
                .fail(function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not load plan data.';
                    $('#planContainer').html('<p class="credit-info" style="color:#F7577E;padding:12px;margin:0;">' + msg + '</p>');
                });
        });

        $('#planSearch').on('keyup', function () {
            var value = $(this).val().toLowerCase();
            $('.plan-item').each(function () {
                $(this).toggle($(this).text().toLowerCase().includes(value));
            });
        });

        $('#confirmBtn').on('click', function () {
            var selected = $('#planContainer .active-plan div').eq(1).find('div').first().text();
            alertify.success('You have selected: ' + selected + '. Redirecting to payment...');
            closeCreditModal('planModal');
        });
    });
</script>
@endpush
