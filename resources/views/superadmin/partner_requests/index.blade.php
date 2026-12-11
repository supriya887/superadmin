@extends('superadmin.layouts.app')

@section('content')
@php
    $pendingTotal = $pendingCount ?? \App\Models\Partner::query()
        ->where(function ($q) {
            $q->where('status', 'pending')->orWhere('status', 2)->orWhere('status', '2');
        })->count();
    $approvedTotal = $approvedCount ?? 0;
    $rejectedTotal = $rejectedCount ?? 0;
    $overallTotal = $overallPartnerCount ?? ($pendingTotal + $approvedTotal + $rejectedTotal);
    $currentTab = $activeTab ?? 'pending';
@endphp

<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.list') }}">B2B</a>
                <span>/</span>
                <span>Partner Approvals</span>
            </p>
        </div>
        <h2>Partner Approvals</h2>
    </div>
</div>

<!--==========================
    Summary Cards
===========================-->
<div class="summary-section">
    <div class="summary-grid">

        <!-- Card 1: Pending Requests -->
        <div class="summary-card yellow">
            <span class="card-badge up">
                <i data-lucide="clock-3"></i> Pending
            </span>

            <div class="card-icon">
                <i data-lucide="clock-3"></i>
            </div>

            <p>Pending Requests</p>
            <h3>{{ number_format((int) $pendingTotal) }}</h3>
        </div>

        <!-- Card 2: Approved Partners -->
        <div class="summary-card green">
            <span class="card-badge up">
                <i data-lucide="check"></i> Active
            </span>

            <div class="card-icon">
                <i data-lucide="circle-check"></i>
            </div>

            <p>Approved Partners</p>
            <h3>{{ number_format((int) $approvedTotal) }}</h3>
        </div>

        <!-- Card 3: Rejected Partners -->
        <div class="summary-card red">
            <span class="card-badge down">
                <i data-lucide="x"></i> Closed
            </span>

            <div class="card-icon">
                <i data-lucide="circle-x"></i>
            </div>

            <p>Suspended / Rejected</p>
            <h3>{{ number_format((int) $rejectedTotal) }}</h3>
        </div>

        <!-- Card 4: Add New Partner -->
        <div class="summary-card partner-card">
            <a href="{{ url('superadmin/b2b-partner-add') }}">
                <div class="partner-pattern"></div>

                <div class="partner-icon">
                    <i data-lucide="user-plus"></i>
                </div>

                <h3>Add New Partner</h3>
                <p>Add and manage Partners accounts to grow your business effortlessly</p>
            </a>
        </div>

    </div>
</div>

<!--==========================
    Registration Trend Chart
===========================-->
@if(!empty($chartLabels) && !empty($chartValues))
<section class="common-table-section">
    <div class="common-table-card p-16">
        <div class="common-table-header">
            <div>
                <h3>Partner Registrations</h3>
                <p>Total Partners Registered: <strong>{{ number_format((int) $overallTotal) }}</strong></p>
            </div>

            <form method="get" class="d-flex align-items-center gap-2 mb-0">
                <input type="hidden" name="tab" id="trendTabInput" value="{{ $currentTab }}">
                <label class="mb-0 small text-muted">View:</label>
                <select class="form-select form-select-sm" style="width:auto;" name="trend" onchange="this.form.submit()">
                    <option value="week" {{ ($trendGranularity ?? '') === 'week' ? 'selected' : '' }}>Weekly</option>
                    <option value="month" {{ ($trendGranularity ?? '') === 'month' ? 'selected' : '' }}>Monthly</option>
                </select>
            </form>
        </div>

        <div id="chart-bar-gradient" style="min-height: 260px; width: 100%;"></div>
    </div>
</section>
@endif

<!--==========================
    Partners Approvals Table
===========================-->
<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header approval-header">
            <div class="approval-title">
                <h3 id="tableSectionHeading">
                    @if($currentTab === 'approved')
                        Approved Partners
                    @elseif($currentTab === 'all')
                        All Partners
                    @else
                        Partner Pending Approvals
                    @endif
                </h3>
                <p>Total Partners: <strong>{{ number_format((int) $overallTotal) }}</strong></p>
            </div>

            <div class="table-search">
                <input type="text" id="partnerSearch" placeholder="Search Partners">
                <i data-lucide="search"></i>
            </div>
        </div>

        <!-- Filter Panel -->
        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid">
                <div class="filter-group">
                    <h6>Status :</h6>
                    <div class="filter-options">
                        <button type="button" class="chip {{ $currentTab === 'pending' ? 'active' : '' }}" data-tab-chip="pending">Pending</button>
                        <button type="button" class="chip {{ $currentTab === 'approved' ? 'active' : '' }}" data-tab-chip="approved">Approved</button>
                        <button type="button" class="chip {{ $currentTab === 'all' ? 'active' : '' }}" data-tab-chip="all">All</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Button -->
        <div class="table-filter">
            <div class="border-line"></div>
            <button type="button" class="filter-btn" id="toggleFilter">
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                    <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span>Filters</span>
            </button>
        </div>

        <!-- Partner Tabs -->
        <div class="partner-tabs-wrap">
            <div class="partner-tabs" id="partnerApprovalsTabs">
                <button type="button" class="partner-tab {{ $currentTab === 'pending' ? 'active' : '' }}" data-tab="pending" data-filter="Pending">
                    Pending Requests (<span class="tab-count">{{ number_format((int) $pendingTotal) }}</span>)
                </button>

                <button type="button" class="partner-tab {{ $currentTab === 'approved' ? 'active' : '' }}" data-tab="approved" data-filter="Approved">
                    Approved Partners (<span class="tab-count">{{ number_format((int) $approvedTotal) }}</span>)
                </button>

                <button type="button" class="partner-tab {{ $currentTab === 'all' ? 'active' : '' }}" data-tab="all" data-filter="All">
                    All Partners (<span class="tab-count">{{ number_format((int) $overallTotal) }}</span>)
                </button>
            </div>
        </div>

        <!-- Dynamic Server-Side Table -->
        <div class="approvals-table common-data-table table-responsive">
            <table id="partnerRequestsTable" class="w-100">
                <thead>
                    <tr class="table-head">
                        <th>Date</th>
                        <th>User Information</th>
                        <th>Contact Information</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="table-body"></tbody>
            </table>
        </div>

        <div class="table-pagination" id="partnerRequestsPagination"></div>

    </div>
</section>
@endsection

@push('scripts')
<!-- ECharts js -->
<script src="https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js"></script>

<script>
    (function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        function escHtml(val) {
            return $('<div>').text(val == null ? '' : String(val)).html();
        }

        // Toggle filter panel
        var toggleFilterBtn = document.getElementById('toggleFilter');
        var filterPanel = document.getElementById('filterPanel');
        if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
            toggleFilterBtn.dataset.bound = '1';
            toggleFilterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
            });
        }

        var currentTab = @json($currentTab);
        var partnerListTableUrl = @json(route('superadmin.partner_requests.list_table'));

        var headingMap = {
            pending: 'Partner Pending Approvals',
            approved: 'Approved Partners',
            all: 'All Partners'
        };

        if (typeof $ !== 'undefined' && $.fn.DataTable) {
            function renderPartnerPagination(pageInfo) {
                var $pager = $('#partnerRequestsPagination').empty();
                if (!pageInfo || pageInfo.pages <= 1) {
                    return;
                }

                var current = pageInfo.page;
                var pages = pageInfo.pages;

                function addBtn(label, page, active, disabled) {
                    var $a = $('<a href="#" class="page-btn"></a>');
                    if (typeof label === 'string' && label.indexOf('<') === 0) {
                        $a.html(label);
                    } else {
                        $a.text(label);
                    }
                    if (active) $a.addClass('active');
                    if (disabled) {
                        $a.addClass('disabled').css('pointer-events', 'none');
                    } else {
                        $a.on('click', function (e) {
                            e.preventDefault();
                            table.page(page).draw('page');
                        });
                    }
                    $pager.append($a);
                }

                addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);

                var startPage = Math.max(0, current - 2);
                var endPage = Math.min(pages - 1, startPage + 4);
                startPage = Math.max(0, endPage - 4);

                for (var i = startPage; i <= endPage; i++) {
                    addBtn(String(i + 1), i, i === current, false);
                }

                addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);

                if (window.lucide) {
                    lucide.createIcons();
                }
            }

            var table = $('#partnerRequestsTable').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 10,
                autoWidth: false,
                info: false,
                lengthChange: false,
                order: [[0, 'desc']],
                dom: 'rt',
                ajax: {
                    url: partnerListTableUrl,
                    type: 'POST',
                    data: function (d) {
                        d._token = $('meta[name="csrf-token"]').attr('content');
                        d.tab = currentTab;
                    }
                },
                columns: [
                    {
                        data: 'created_at',
                        name: 'created_at',
                        className: 'approval-date text-nowrap'
                    },
                    {
                        data: 'partner_name',
                        name: 'name',
                        render: function (data, type, row) {
                            var company = (row.company_name && row.company_name !== '-') ? row.company_name : (data || '—');
                            var partner = data || '—';
                            var initial = String(company).trim().charAt(0).toUpperCase() || 'P';
                            if (type !== 'display') {
                                return company + ' ' + partner;
                            }
                            return '<div class="customer">' +
                                '<div class="avatar purple">' + escHtml(initial) + '</div>' +
                                '<div>' +
                                    '<h5>' + escHtml(company) + '</h5>' +
                                    '<p>' + escHtml(partner) + '</p>' +
                                '</div>' +
                            '</div>';
                        }
                    },
                    {
                        data: 'email',
                        name: 'email',
                        render: function (data, type, row) {
                            var email = data || '—';
                            var mobile = row.mobile || '—';
                            if (type !== 'display') {
                                return email + ' ' + mobile;
                            }
                            return '<div class="dt-contact-cell">' +
                                '<h5>' + escHtml(email) + '</h5>' +
                                '<p>' + escHtml(mobile) + '</p>' +
                            '</div>';
                        }
                    },
                    {
                        data: 'row_status',
                        name: 'status',
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            var label = data || row.status || 'Unknown';
                            if (type !== 'display') {
                                return label;
                            }
                            var cls = row.badge_class || 'closed';
                            if (!row.badge_class) {
                                if (label === 'Pending') cls = 'pending';
                                else if (label === 'Approved') cls = 'approved';
                                else if (label === 'Rejected') cls = 'inactive';
                            }
                            return '<span class="badge ' + escHtml(cls) + '">' + escHtml(label) + '</span>';
                        }
                    },
                    {
                        data: 'view_url',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        className: 'text-end',
                        render: function (data, type, row) {
                            if (type !== 'display') {
                                return '';
                            }
                            var url = escHtml(data || row.view_url || '#');
                            var html = '<div class="approval-actions">';

                            if (row.row_status === 'Pending') {
                                html += '<a href="' + url + '" class="action-btn" title="View">' +
                                    '<i data-lucide="chevron-right"></i></a>';
                            } else {
                                html += '<a href="' + url + '" class="action-btn" title="View Details">' +
                                    '<i data-lucide="chevron-right"></i></a>';
                            }

                            html += '</div>';
                            return html;
                        }
                    }
                ],
                columnDefs: [{ targets: '_all', defaultContent: '—' }],
                createdRow: function (row, data) {
                    $(row).addClass('approval-row table-row');
                    if (data && data.row_status) {
                        $(row).attr('data-status', data.row_status);
                    }
                },
                drawCallback: function () {
                    renderPartnerPagination(this.api().page.info());
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                }
            });

            // Switch tabs and reload DataTable
            function switchPartnerTab(tabName) {
                currentTab = tabName;
                $('.partner-tab').removeClass('active');
                $('.partner-tab[data-tab="' + tabName + '"]').addClass('active');

                $('[data-tab-chip]').removeClass('active');
                $('[data-tab-chip="' + tabName + '"]').addClass('active');

                $('#tableSectionHeading').text(headingMap[tabName] || 'Partner Approvals');
                $('#trendTabInput').val(tabName);

                table.ajax.reload();
            }

            $(document).on('click', '#partnerApprovalsTabs .partner-tab', function (e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                switchPartnerTab($(this).data('tab'));
            });

            $(document).on('click', '[data-tab-chip]', function () {
                switchPartnerTab($(this).data('tab-chip'));
            });

            // Connect custom search box to DataTable
            var searchTimer = null;
            $('#partnerSearch').on('input keyup', function () {
                var val = this.value;
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () {
                    table.search(val).draw();
                }, 250);
            });
        }

        // ECharts Bar Gradient Chart
        var el = document.getElementById('chart-bar-gradient');
        if (el && typeof echarts !== 'undefined') {
            var labels = @json($chartLabels ?? []);
            var values = @json($chartValues ?? []);
            var chart = echarts.init(el);
            chart.setOption({
                tooltip: {
                    trigger: 'axis'
                },
                grid: {
                    left: 40,
                    right: 20,
                    top: 20,
                    bottom: 35
                },
                xAxis: {
                    type: 'category',
                    data: labels,
                    axisTick: {
                        alignWithLabel: true
                    }
                },
                yAxis: {
                    type: 'value',
                    minInterval: 1
                },
                series: [{
                    name: 'Registrations',
                    type: 'bar',
                    data: values,
                    barMaxWidth: 28,
                    itemStyle: {
                        borderRadius: [6, 6, 0, 0],
                        color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                            { offset: 0, color: '#14d39a' },
                            { offset: 1, color: '#0d6efd' }
                        ])
                    }
                }]
            });

            window.addEventListener('resize', function () {
                chart.resize();
            });
        }
    })();
</script>
@endpush