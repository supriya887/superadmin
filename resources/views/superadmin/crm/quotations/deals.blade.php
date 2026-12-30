@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
    @php
    $searchQuery = request('search');
    $statusQuery = request('status', '');
    $dealTypeQuery = request('deal_type', '');
    $assignedQuery = request('assigned_to', '');
    $poStatusQuery = request('po_status', '');
    $paymentStatusQuery = request('payment_status', '');
    $monthQuery = $monthFilter ?? request('month', '');
    $monthOptions = $monthOptions ?? [];
    $dateType = request('date_type', $dateType ?? 'created');
    $dateFrom = request('from', '');
    $dateTo = request('to', '');
    $sortQuery = request('sort', 'created_at');
    $sortDirQuery = request('sort_dir', request('direction', 'desc'));
    $employees = $employees ?? collect();
    $dealTypes = $dealTypes ?? [];
    $filtersOpen = $filtersOpen ?? false;
    $accountDealsActiveOnly = $accountDealsActiveOnly ?? false;
    $progress = $progress ?? null;
    $monthProgress = is_array($progress) ? ($progress['this_month'] ?? []) : [];
    $overallProgress = is_array($progress) ? ($progress['overall'] ?? []) : [];
    $avatarClasses = ['blue', 'purple', 'teal', 'yellow', 'red'];
    $crmUser = auth('crm')->user();
    $canSendInvoice = \App\Support\CrmPermissions::canSendInvoice($crmUser);
    @endphp

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('crm.dashboard') }}">Dashboard</a><span>/</span></p>
            </div>
            <h2>CRM Deals</h2>
        </div>
    </div>

    @if (!empty($progress))
    <div class="crm-deals-progress summary-section">
        <div class="summary-grid stats-grid-4">


            <!-- Overall Paid -->
            <div class="summary-card green">
                <div class="card-icon">
                    <i data-lucide="badge-check"></i>
                </div>
                <p>Overall · Paid</p>
                <h3>{{ (int) ($overallProgress['paid'] ?? 0) }}</h3>
            </div>

            <!-- Overall Pending -->
            <div class="summary-card yellow">
                <div class="card-icon">
                    <i data-lucide="hourglass"></i>
                </div>
                <p>Overall · Pending</p>
                <h3>{{ (int) ($overallProgress['pending'] ?? 0) }}</h3>
            </div>

            <!-- Overall Refunded -->
            <div class="summary-card red">
                <div class="card-icon">
                    <i data-lucide="undo-2"></i>
                </div>
                <p>Overall · Refunded</p>
                <h3>{{ (int) ($overallProgress['refunded'] ?? 0) }}</h3>
            </div>

            <!-- Overall Total -->
            <div class="summary-card purple">
                <div class="card-icon">
                    <i data-lucide="chart-no-axes-combined"></i>
                </div>
                <p>Overall · Total Payments</p>
                <h3>{{ (int) ($overallProgress['total'] ?? 0) }}</h3>
            </div>

        </div>
    </div>
    @endif

    @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <section class="common-table-section crm-quo-list crm-deals-list">
        <div class="common-table-card">
            <div class="common-table-header crm-quo-header">
                <div class="crm-quo-title">
                    <p>
                        Showing <strong>{{ $deals->firstItem() ?? 0 }} - {{ $deals->lastItem() ?? 0 }}</strong>
                        from
                        <strong>{{ $deals->total() }}</strong> approved deals
                    </p>
                </div>
                <form method="GET" action="{{ route('crm.deals') }}" class="table-search">
                    @foreach (['status', 'deal_type', 'assigned_to', 'po_status', 'payment_status', 'month', 'date_type', 'from', 'to', 'sort', 'sort_dir'] as $keep)
                    @if (request($keep))
                    <input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">
                    @endif
                    @endforeach
                    <input type="text" id="partnerSearch" name="search" value="{{ $searchQuery }}"
                        placeholder="Search company, quote, employee" autocomplete="off">
                    <i data-lucide="search"></i>
                </form>
            </div>

            <form method="GET" action="{{ route('crm.deals') }}"
                class="table-filter-wrap{{ $filtersOpen ? ' active' : '' }}" id="filterPanel">
                @if ($searchQuery)
                <input type="hidden" name="search" value="{{ $searchQuery }}">
                @endif
                <input type="hidden" name="filter_open" value="1">

                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Date Type :</h6>
                        <div class="filter-options">
                            <select name="date_type" onchange="this.form.submit()">
                                <option value="created" {{ $dateType === 'created' ? 'selected' : '' }}>Created Date</option>
                                <option value="updated" {{ $dateType === 'updated' ? 'selected' : '' }}>Updated Date</option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Month :</h6>
                        <div class="filter-options">
                            <select name="month" onchange="this.form.submit()">
                                <option value="">All months</option>
                                @foreach ($monthOptions as $opt)
                                <option value="{{ $opt['value'] }}" {{ $monthQuery === ($opt['value'] ?? '') ? 'selected' : '' }}>
                                    {{ $opt['label'] ?? $opt['value'] }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Date Range :</h6>
                        <div class="date-range">
                            <div class="date-input">
                                <input type="date" name="from" value="{{ $dateFrom }}" onchange="this.form.submit()">
                                <i data-lucide="calendar"></i>
                            </div>
                            <div class="date-input">
                                <input type="date" name="to" value="{{ $dateTo }}" onchange="this.form.submit()">
                                <i data-lucide="calendar"></i>
                            </div>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options">
                            <select name="status" onchange="this.form.submit()">
                                @if ($accountDealsActiveOnly)
                                <option value="active" selected>Active</option>
                                @else
                                <option value="">All</option>
                                <option value="pending" {{ $statusQuery === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="active" {{ in_array($statusQuery, ['converted', 'activated', 'active'], true) ? 'selected' : '' }}>Active</option>
                                <option value="refunded" {{ $statusQuery === 'refunded' ? 'selected' : '' }}>Refunded</option>
                                @endif
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Payment :</h6>
                        <div class="filter-options">
                            <select name="payment_status" onchange="this.form.submit()">
                                <option value="">All</option>
                                <option value="pending" {{ $paymentStatusQuery === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="paid" {{ $paymentStatusQuery === 'paid' ? 'selected' : '' }}>Paid</option>
                                <option value="refunded" {{ $paymentStatusQuery === 'refunded' ? 'selected' : '' }}>Refunded</option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Deal Type :</h6>
                        <div class="filter-options">
                            <select name="deal_type" onchange="this.form.submit()">
                                <option value="">All</option>
                                @foreach ($dealTypes as $type)
                                @php
                                $typeValue = is_array($type) ? ($type['value'] ?? '') : $type;
                                $typeLabel = is_array($type) ? ($type['label'] ?? $typeValue) : $type;
                                @endphp
                                <option value="{{ $typeValue }}" {{ $dealTypeQuery === $typeValue ? 'selected' : '' }}>
                                    {{ $typeLabel }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Employee :</h6>
                        <div class="filter-options">
                            <select name="assigned_to" onchange="this.form.submit()">
                                <option value="">All</option>
                                @foreach ($employees as $employee)
                                @php $empName = is_object($employee) ? $employee->name : $employee; @endphp
                                <option value="{{ $empName }}" {{ $assignedQuery == $empName ? 'selected' : '' }}>
                                    {{ $empName }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>PO Status :</h6>
                        <div class="filter-options">
                            <select name="po_status" onchange="this.form.submit()">
                                <option value="">All</option>
                                <option value="pending" {{ in_array($poStatusQuery, ['pending', 'pending_po'], true) ? 'selected' : '' }}>Pending PO</option>
                                <option value="po_done" {{ in_array($poStatusQuery, ['po_done', 'done', 'uploaded', 'generated'], true) ? 'selected' : '' }}>PO Done</option>
                                <option value="placed" {{ $poStatusQuery === 'placed' ? 'selected' : '' }}>Order Placed</option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Sort By :</h6>
                        <div class="filter-options">
                            <select name="sort" onchange="this.form.submit()">
                                <option value="created_at" {{ $sortQuery === 'created_at' ? 'selected' : '' }}>Created</option>
                                <option value="updated_at" {{ $sortQuery === 'updated_at' ? 'selected' : '' }}>Updated</option>
                                <option value="company_name" {{ $sortQuery === 'company_name' ? 'selected' : '' }}>Company</option>
                                <option value="quotation_no" {{ $sortQuery === 'quotation_no' ? 'selected' : '' }}>Quotation No</option>
                                <option value="total_amount" {{ $sortQuery === 'total_amount' ? 'selected' : '' }}>Amount</option>
                                <option value="assigned_to" {{ $sortQuery === 'assigned_to' ? 'selected' : '' }}>Employee</option>
                                <option value="deal_type" {{ $sortQuery === 'deal_type' ? 'selected' : '' }}>Deal Type</option>
                                <option value="plan_name" {{ $sortQuery === 'plan_name' ? 'selected' : '' }}>Plan</option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Sort Dir :</h6>
                        <div class="filter-options">
                            <select name="sort_dir" onchange="this.form.submit()">
                                <option value="desc" {{ $sortDirQuery === 'desc' ? 'selected' : '' }}>Descending</option>
                                <option value="asc" {{ $sortDirQuery === 'asc' ? 'selected' : '' }}>Ascending</option>
                            </select>
                        </div>
                    </div>
                </div>
            </form>

            <div class="table-filter">
                <div class="border-line"></div>
                <button class="filter-btn{{ $filtersOpen ? ' is-open' : '' }}" id="toggleFilter" type="button">
                    @if ($filtersOpen)
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none">
                        <path d="M9 3L3 9M3 3L9 9" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Close</span>
                    @else
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Filters</span>
                    @endif
                </button>
                <a href="{{ route('crm.deals', ['filter_open' => 1]) }}"
                    class="filter-btn" id="resetFilters" role="button"
                    style="{{ $filtersOpen ? 'display: inline-flex;' : 'display: none;' }}">
                    <i data-lucide="rotate-ccw" width="15" height="15"></i>
                    <span>Reset</span>
                </a>
            </div>

            <div class="crm-deals-table-wrap">
                <table class="crm-deal-table crm-deals-table">
                    <thead>
                        <tr class="table-head">
                            <td class="order-id">Id</td>
                            <td>Contact Information</td>
                            <td>Plan</td>
                            <td class="status-col">Status</td>
                            <td class="status-col">Payment Status</td>
                            <td>Assigned To</td>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        @forelse($deals as $deal)
                        @php
                        $color = $avatarClasses[$deal->id % count($avatarClasses)];
                        $initial = strtoupper(substr($deal->company_name ?: 'D', 0, 1));
                        $employee = $deal->employeeName();
                        $employeeInitial = strtoupper(substr($employee, 0, 1));
                        $converted = (int) $deal->order_id > 0;
                        $plans = is_array($deal->plans) ? $deal->plans : [];
                        $extraPlans = max(0, count($plans) - 1);
                        @endphp
                        <tr class="crm-deal-row table-row" data-href="{{ route('crm.deals.view', $deal) }}" style="cursor:pointer;">
                            <td class="order-id" data-label="Id">
                                <a href="{{ route('crm.quotations.show', $deal) }}" class="quotation-id">
                                    <span>{{ $deal->quotation_no }}</span>
                                </a>
                            </td>
                            <td class="customer" data-label="Contact">
                                <div class="avatar {{ $color }}">{{ $initial }}</div>
                                <div>
                                    <h5>{{ $deal->company_name }}</h5>
                                    <p>
                                        {{ $deal->contactNameWithSalutation() ?: $deal->name }}
                                        @if ($deal->planDomain())
                                        &middot; {{ $deal->planDomain() }}
                                        @elseif ($deal->lead_id)
                                        &middot; Lead #{{ $deal->lead_id }}
                                        @endif
                                    </p>
                                </div>
                            </td>
                            <td class="plan-info" data-label="Plan">
                                <div class="plan-icon">
                                    <img src="{{ $deal->planIconUrl() }}" alt="{{ ucfirst($deal->planBrand()) }}">
                                </div>
                                <div>
                                    <h5>
                                        {{ $deal->plan_name ?: '-' }}
                                        @if ($extraPlans > 0)
                                        <a href="{{ route('crm.quotations.show', $deal) }}">+{{ $extraPlans }} More</a>
                                        @endif
                                    </h5>
                                    <p class="plan-meta">
                                        <span>{{ $deal->dealTypeLabel() }}</span>
                                        <span>{{ $deal->quantity ?? 0 }} Licenses</span>
                                        <span>{{ $deal->quotation_period ?: '-' }}</span>
                                        <span>&#8377; {{ number_format(round((float) $deal->total_amount * 1.18, 2), 2) }}</span>
                                    </p>
                                </div>
                            </td>

                            <td class="status-col deal-status" data-label="Status">
                                @php
                                $payStatus = strtolower(trim((string) ($deal->payment_status ?? 'pending')));

                                if (in_array($payStatus, ['success', 'completed'], true)) {
                                $payStatus = 'paid';
                                }

                                if (!in_array($payStatus, ['paid', 'pending', 'refunded'], true)) {
                                $payStatus = 'pending';
                                }
                                @endphp

                                @if ($payStatus === 'refunded')
                                <span class="badge rejected">Refunded</span>
                                @elseif ($converted)
                                <span class="badge approved">Active</span>
                                <small>{{ $deal->crm_order_no ?: ('#' . $deal->order_id) }}</small>
                                @else
                                <span class="badge pending">Pending</span>
                                @endif
                            </td>




                            <td class="status-col" data-label="Payment Status">
                                <p>
                                    @if ($converted && $payStatus === 'paid')
                                    <span class="badge approved">Paid</span>
                                    @elseif ($converted && $payStatus === 'pending')
                                    <span class="badge pending">Pending</span>
                                    @elseif ($converted && $payStatus === 'refunded')
                                    <span class="badge rejected">Refunded</span>
                                    @else
                                    <span class="badge approved">-</span>
                                    @endif
                                </p>
                            </td>
                            <td class="plan-action" data-label="Assigned To">
                                <div class="assigned-user">
                                    <div class="user-info">
                                        <div class="avatar-flex">
                                            <div class="mini-avatar primary">{{ $employeeInitial }}</div>
                                            <h5>{{ $employee }}</h5>
                                        </div>
                                        <small>Added {{ optional($deal->created_at)->format('d M, Y h:i A') }}</small>
                                    </div>
                                    <div class="actions">
                                        <a href="{{ route('crm.deals.view', $deal) }}" class="action-btn" title="View order">
                                            <i data-lucide="eye"></i>
                                        </a>
                                        @if ($canSendInvoice)
                                        <button type="button"
                                            class="action-btn"
                                            title="Send Invoice"
                                            data-modal-open="sendQuotationModal"
                                            data-id="{{ $deal->id }}"
                                            data-email="{{ strtolower(trim((string) $deal->email)) }}"
                                            onclick="
                                                    var f=document.getElementById('sendQuotationForm');
                                                    if(f){f.action='{{ route('crm.quotations.invoice.send') }}';}
                                                    var h=document.querySelector('#sendQuotationModal h2');
                                                    if(h){h.textContent='Send Invoice';}
                                                    var qid=document.getElementById('sendQuotationId');
                                                    if(qid){qid.value=this.getAttribute('data-id');}
                                                    var e=document.getElementById('sendQuotationEmails');
                                                    if(e){e.value=this.getAttribute('data-email')||'';}
                                                    var pe=document.getElementById('sendQuotationPrimaryEmail');
                                                    if(pe){pe.value=(this.getAttribute('data-email')||'').toLowerCase();}
                                                ">
                                            <i data-lucide="mail"></i>
                                        </button>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr class="crm-quo-row table-row crm-deals-empty crm-empty-row">
                            <td class="crm-empty-msg">No CRM deals yet. Approve both quotation and invoice first.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="table-pagination">
                @if ($deals->onFirstPage())
                <a href="#" class="page-btn"><i data-lucide="chevron-left"></i></a>
                @else
                <a href="{{ $deals->previousPageUrl() }}" class="page-btn"><i data-lucide="chevron-left"></i></a>
                @endif

                @php $lastPage = max($deals->lastPage(), 1); @endphp
                @for ($page = 1; $page <= min($lastPage, 5); $page++)
                    <a href="{{ $deals->url($page) }}"
                    class="page-btn {{ $page == $deals->currentPage() ? 'active' : '' }}">{{ $page }}</a>
                    @endfor

                    @if ($deals->hasMorePages())
                    <a href="{{ $deals->nextPageUrl() }}" class="page-btn"><i data-lucide="chevron-right"></i></a>
                    @else
                    <a href="#" class="page-btn"><i data-lucide="chevron-right"></i></a>
                    @endif
            </div>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            function bindRowClicks() {
                document.querySelectorAll('tr.table-row[data-href]').forEach(function(row) {
                    row.onclick = function(e) {
                        if (e.target.closest('a, button, input, label, select')) {
                            return;
                        }
                        window.location.href = row.getAttribute('data-href');
                    };
                });
            }

            bindRowClicks();

            var searchInput = document.getElementById('partnerSearch');
            var searchForm = document.querySelector('form.table-search');
            var searchTimer = null;
            var searchAbortCtrl = null;

            function doLiveSearch() {
                if (!searchForm) return;

                if (searchAbortCtrl) {
                    searchAbortCtrl.abort();
                }
                searchAbortCtrl = new AbortController();

                var formData = new FormData(searchForm);
                var params = new URLSearchParams(formData);
                var url = searchForm.action + '?' + params.toString();

                var tbody = document.querySelector('tbody.table-body');
                if (tbody) {
                    tbody.style.opacity = '0.55';
                    tbody.style.transition = 'opacity 0.2s';
                }

                fetch(url, {
                        signal: searchAbortCtrl.signal,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(function(res) {
                        return res.text();
                    })
                    .then(function(html) {
                        var parser = new DOMParser();
                        var doc = parser.parseFromString(html, 'text/html');

                        var newTitle = doc.querySelector('.crm-quo-title');
                        var curTitle = document.querySelector('.crm-quo-title');
                        if (newTitle && curTitle) {
                            curTitle.innerHTML = newTitle.innerHTML;
                        }

                        var newTbody = doc.querySelector('tbody.table-body');
                        if (newTbody && tbody) {
                            tbody.innerHTML = newTbody.innerHTML;
                            tbody.style.opacity = '1';
                        }

                        var newPagination = doc.querySelector('.table-pagination');
                        var curPagination = document.querySelector('.table-pagination');
                        if (newPagination && curPagination) {
                            curPagination.innerHTML = newPagination.innerHTML;
                        } else if (!newPagination && curPagination) {
                            curPagination.innerHTML = '';
                        }

                        var filterPanelSearch = document.querySelector('#filterPanel input[name="search"]');
                        if (searchInput) {
                            if (filterPanelSearch) {
                                filterPanelSearch.value = searchInput.value;
                            } else if (searchInput.value) {
                                var filterPanel = document.getElementById('filterPanel');
                                if (filterPanel) {
                                    var hidden = document.createElement('input');
                                    hidden.type = 'hidden';
                                    hidden.name = 'search';
                                    hidden.value = searchInput.value;
                                    filterPanel.insertBefore(hidden, filterPanel.firstChild);
                                }
                            }
                        }

                        window.history.replaceState({}, '', url);

                        if (window.lucide) {
                            lucide.createIcons();
                        }

                        bindRowClicks();
                    })
                    .catch(function(err) {
                        if (err.name !== 'AbortError' && tbody) {
                            tbody.style.opacity = '1';
                        }
                    });
            }

            if (searchInput && searchForm) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(doLiveSearch, 250);
                });

                searchInput.addEventListener('keyup', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        clearTimeout(searchTimer);
                        doLiveSearch();
                    }
                });

                searchForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    clearTimeout(searchTimer);
                    doLiveSearch();
                });
            }
        });
    </script>
</main>
@endsection
