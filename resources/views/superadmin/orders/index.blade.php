@extends('superadmin.layouts.app')

@section('content')
    @php
        $summary = $summary ?? [
            'total' => 0,
            'b2b' => 0,
            'b2c' => 0,
            'pending' => 0,
            'complete' => 0,
            'as_on' => now()->format('d M, Y'),
        ];
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('superadmin.dashboard') }}">Dashboard</a><span>/</span> <span
                        id="ordersBreadcrumbType">B2B</span></p>
            </div>
            <h2>Orders</h2>
        </div>
        <div class="user-type-switch" id="ordersTypeSwitch">
            <button type="button" data-order-type="b2b" class="active">B2B</button>
            <button type="button" data-order-type="b2c">B2C</button>
        </div>
    </div>

    <div class="summary-section">
        <div class="summary-header">
            <h3>Orders Summary</h3>
            <span>(As on {{ $summary['as_on'] }})</span>
        </div>
        <div class="summary-grid">
            <div class="summary-card blue">
                <div class="card-icon">
                    <i data-lucide="shopping-cart"></i>
                </div>
                <p>Total Orders</p>
                <h3>{{ number_format((int) $summary['total']) }}</h3>
            </div>

            <div class="summary-card green">
                <div class="card-icon">
                    <i data-lucide="building-2"></i>
                </div>
                <p id="ordersTypeSummaryLabel">B2B Orders</p>
                <h3 id="ordersTypeSummaryValue">{{ number_format((int) $summary['b2b']) }}</h3>
            </div>

            <div class="summary-card yellow">
                <div class="card-icon">
                    <i data-lucide="clock-3"></i>
                </div>
                <p>Processing Orders</p>
                <h3 id="ordersProcessingSummaryValue">
                    {{ number_format((int) ($summary['processing_b2b'] ?? ($summary['processing'] ?? 0))) }}</h3>
            </div>

            <div class="summary-card green">
                <div class="card-icon">
                    <i data-lucide="circle-check"></i>
                </div>
                <p>Complete Orders</p>
                <h3 id="ordersCompleteSummaryValue">
                    {{ number_format((int) ($summary['complete_b2b'] ?? $summary['complete'])) }}</h3>
            </div>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">
            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>Order Listing</h3>
                    <p id="ordersShowingText">Showing 0 - 0 from <strong>0</strong> Orders</p>
                </div>

                <div class="table-search">
                    <input type="text" id="partnerSearch" placeholder="Search Orders">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <div class="table-filter-wrap" id="filterPanel">
                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Order Type :</h6>
                        <div class="filter-options" id="filterOrderCategory">
                            <button type="button" class="chip" data-value="new">New Services</button>
                            <button type="button" class="chip" data-value="transfer">Transfer Order</button>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="filterStatusChips">
                            @foreach ($statusChips ?? collect() as $chip)
                                <button type="button" class="chip"
                                    data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Date Range :</h6>
                        <div class="date-range">
                            <div class="date-input">
                                <input type="text" id="orders_filter_from_date" placeholder="From"
                                    onfocus="this.type='date'">
                                <i data-lucide="calendar-days"></i>
                            </div>
                            <div class="date-input">
                                <input type="text" id="orders_filter_to_date" placeholder="To"
                                    onfocus="this.type='date'">
                                <i data-lucide="calendar-days"></i>
                            </div>
                        </div>
                    </div>

                    <div class="filter-group services-filter">
                        <h6>Transaction :</h6>
                        <div class="filter-options" id="filterTxnChips">
                            <button type="button" class="chip" data-value="new">New</button>
                            <button type="button" class="chip" data-value="renewal">Renewal</button>
                            <button type="button" class="chip" data-value="upgrade">Upgrade</button>
                            <button type="button" class="chip" data-value="downgrade">Downgrade</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-filter">
                <div class="border-line"></div>
                <button type="button" class="filter-btn" id="toggleFilter">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Filters</span>
                </button>
            </div>

            <div class="partner-tabs-wrap">
                <div class="partner-tabs" id="ordersStatusTabs">
                    <button type="button" class="partner-tab" data-filter="Processing">
                        Processing Orders (<span class="tab-count"
                            id="tabCountProcessing">{{ (int) ($summary['processing_b2b'] ?? ($summary['processing'] ?? 0)) }}</span>)
                    </button>
                    <button type="button" class="partner-tab" data-filter="Complete">
                        Complete Orders (<span class="tab-count"
                            id="tabCountComplete">{{ (int) ($summary['complete_b2b'] ?? $summary['complete']) }}</span>)
                    </button>
                    <button type="button" class="partner-tab active" data-filter="All">
                        All Orders (<span class="tab-count" id="tabCountAll">{{ (int) $summary['b2b'] }}</span>)
                    </button>
                </div>
            </div>

            <table class="orders-table" id="orders-table">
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
                <tbody class="table-body"></tbody>
            </table>

            <div class="table-pagination" id="ordersPagination"></div>
        </div>
    </section>

    <div class="credit-modal" id="actionConfirmModal" aria-hidden="true">
        <div class="credit-modal-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <div class="confirm-content">
                <div class="confirm-icon" id="confirmIcon">
                    <i data-lucide="alert-triangle" id="confirmIconTag"></i>
                </div>
                <h4 id="confirmTitle">Confirm Action</h4>
                <p id="confirmMessage">Are you sure you want to perform this action?</p>
                <div class="order-details" id="orderDetails">
                    <strong>Order ID:</strong> <span id="confirmOrderId">-</span><br>
                    <strong>Customer:</strong> <span id="confirmCustomer">-</span>
                </div>
            </div>
            <div class="modal-loader" id="modalLoader">
                <div class="loader-text" id="loaderText">Processing your request...</div>
                <div class="loader-subtext" id="loaderSubtext">Please wait while we update the order status</div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" data-modal-close>Cancel</button>
                <button type="button" class="btn-confirm" id="confirmActionBtn">Confirm</button>
            </div>
        </div>
    </div>

    <form id="orderActionForm" action="" method="post">
        @csrf
        <input type="hidden" name="action" id="orderActionInput" value="">
    </form>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            var ordersListTableUrl = @json(route('superadmin.orders.list_table'));
            var statusChipsByType = @json($statusChipsByType ?? ['b2b' => [], 'b2c' => []]);
            var summaryStats = {
                total: {{ (int) $summary['total'] }},
                b2b: {{ (int) $summary['b2b'] }},
                b2c: {{ (int) $summary['b2c'] }},
                pending: {{ (int) $summary['pending'] }},
                processing: {{ (int) ($summary['processing'] ?? 0) }},
                complete: {{ (int) $summary['complete'] }},
                pending_b2b: {{ (int) ($summary['pending_b2b'] ?? 0) }},
                pending_b2c: {{ (int) ($summary['pending_b2c'] ?? 0) }},
                processing_b2b: {{ (int) ($summary['processing_b2b'] ?? 0) }},
                processing_b2c: {{ (int) ($summary['processing_b2c'] ?? 0) }},
                complete_b2b: {{ (int) ($summary['complete_b2b'] ?? 0) }},
                complete_b2c: {{ (int) ($summary['complete_b2c'] ?? 0) }}
            };
            var pageLength = 10;
            var searchTimer = null;

            var filters = {
                order_type: 'b2b',
                status: '',
                order_category: '',
                from_date: '',
                to_date: '',
                search: ''
            };

            function formatCount(n) {
                return Number(n || 0).toLocaleString();
            }

            function syncTabCounts() {
                var type = (filters.order_type || '').toString();
                var processing = summaryStats.processing;
                var complete = summaryStats.complete;
                var total = summaryStats.total;

                if (type === 'b2b') {
                    processing = summaryStats.processing_b2b;
                    complete = summaryStats.complete_b2b;
                    total = summaryStats.b2b;
                } else if (type === 'b2c') {
                    processing = summaryStats.processing_b2c;
                    complete = summaryStats.complete_b2c;
                    total = summaryStats.b2c;
                }

                $('#tabCountProcessing').text(processing);
                $('#tabCountComplete').text(complete);
                $('#tabCountAll').text(total);

                $('#ordersProcessingSummaryValue').text(formatCount(processing));
                $('#ordersCompleteSummaryValue').text(formatCount(complete));
            }

            var ordersTable = $('#orders-table').DataTable({
                processing: true,
                serverSide: true,
                pageLength: pageLength,
                autoWidth: false,
                responsive: false,
                searching: false,
                ordering: false,
                info: false,
                lengthChange: false,
                paging: true,
                dom: 't',
                ajax: {
                    url: ordersListTableUrl,
                    type: 'GET',
                    data: function(d) {
                        d.order_type = filters.order_type;
                        d.status = filters.status;
                        d.order_category = filters.order_category;
                        d.from_date = filters.from_date;
                        d.to_date = filters.to_date;
                        d.search = {
                            value: filters.search
                        };
                    },
                    error: function(xhr) {
                        var msg = 'Failed to load orders. Please try again.';
                        if (xhr.status === 419) {
                            msg = 'Session expired. Please refresh the page.';
                        }
                        $('#orders-table tbody.table-body').html(
                            '<tr class="order-row table-row"><td colspan="6">' + msg + '</td></tr>'
                        );
                    }
                },
                columns: [{
                        data: 'order_id_html',
                        className: 'order-id'
                    },
                    {
                        data: 'customer_html',
                        className: 'customer'
                    },
                    {
                        data: 'plan_html',
                        className: 'plan-info'
                    },
                    {
                        data: 'amount_html',
                        className: 'amount'
                    },
                    {
                        data: 'status',
                        className: 'status-col'
                    },
                    {
                        data: 'action',
                        className: 'actions',
                        orderable: false,
                        searchable: false
                    }
                ],
                columnDefs: [{
                    targets: '_all',
                    defaultContent: '-'
                }],
                createdRow: function(row, data) {
                    var viewUrl = (data && (data.view_url || (data.DT_RowAttr && data.DT_RowAttr[
                        'data-view-url']))) || '';
                    var statusAttr = (data && data.DT_RowAttr && data.DT_RowAttr['data-status']) ||
                        'Pending';
                    $(row)
                        .addClass('order-row filter-row table-row')
                        .attr('data-view-url', viewUrl)
                        .attr('data-status', statusAttr);
                },
                drawCallback: function() {
                    var api = this.api();
                    var pageInfo = api.page.info();

                    $('#orders-table tbody').addClass('table-body');

                    var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                    var to = pageInfo.start + pageInfo.length;
                    if (to > pageInfo.recordsDisplay) {
                        to = pageInfo.recordsDisplay;
                    }

                    $('#ordersShowingText').html(
                        'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo
                        .recordsDisplay + '</strong> Orders'
                    );

                    renderPagination(pageInfo);
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                },
                language: {
                    emptyTable: 'No orders found',
                    zeroRecords: 'No matching orders',
                    processing: 'Loading orders...'
                }
            });

            function renderPagination(pageInfo) {
                var $pager = $('#ordersPagination').empty();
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
                        $a.addClass('disabled');
                    } else {
                        $a.on('click', function(e) {
                            e.preventDefault();
                            ordersTable.page(page).draw('page');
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

                addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >=
                    pages - 1);

                if (window.lucide) {
                    lucide.createIcons();
                }
            }

            function reloadOrders(resetPage) {
                ordersTable.ajax.reload(null, !!resetPage);
            }

            function setChipGroupValue($group, value) {
                $group.find('.chip').removeClass('active');
                if (value) {
                    $group.find('.chip[data-value="' + value + '"]').addClass('active');
                }
            }

            function renderStatusChips(orderType) {
                var chips = statusChipsByType[orderType] || statusChipsByType.b2b || [];
                var $wrap = $('#filterStatusChips').empty();
                chips.forEach(function(chip) {
                    $wrap.append(
                        $('<button type="button" class="chip"></button>')
                        .attr('data-value', chip.value)
                        .text(chip.label)
                    );
                });
                // Keep selected status only if still available for this order type.
                if (filters.status && !$wrap.find('.chip[data-value="' + filters.status + '"]').length) {
                    filters.status = '';
                    $('#ordersStatusTabs .partner-tab').removeClass('active');
                    $('#ordersStatusTabs .partner-tab[data-filter="All"]').addClass('active');
                } else if (filters.status) {
                    setChipGroupValue($wrap, filters.status);
                }
            }

            $(document).on('click', '#ordersTypeSwitch button', function(e) {
                e.preventDefault();
                e.stopImmediatePropagation();

                var $btn = $(this);
                var selected = ($btn.data('order-type') || '').toString();

                if ($btn.hasClass('active')) {
                    $btn.removeClass('active');
                    filters.order_type = '';
                    $('#ordersBreadcrumbType').text('Orders');
                    $('#ordersTypeSummaryLabel').text('B2B Orders');
                    $('#ordersTypeSummaryValue').text(summaryStats.b2b.toLocaleString());
                    renderStatusChips('b2b');
                } else {
                    $('#ordersTypeSwitch button').removeClass('active');
                    $btn.addClass('active');
                    filters.order_type = selected;
                    $('#ordersBreadcrumbType').text(selected.toUpperCase());
                    if (selected === 'b2c') {
                        $('#ordersTypeSummaryLabel').text('B2C Orders');
                        $('#ordersTypeSummaryValue').text(summaryStats.b2c.toLocaleString());
                    } else {
                        $('#ordersTypeSummaryLabel').text('B2B Orders');
                        $('#ordersTypeSummaryValue').text(summaryStats.b2b.toLocaleString());
                    }
                    renderStatusChips(selected);
                }
                syncTabCounts();
                reloadOrders(true);
            });

            $('#ordersStatusTabs .partner-tab').on('click', function(e) {
                e.preventDefault();
                e.stopImmediatePropagation();

                $('#ordersStatusTabs .partner-tab').removeClass('active');
                $(this).addClass('active');

                var tab = ($(this).data('filter') || 'All').toString();
                if (tab === 'Processing') {
                    filters.status = 'processing';
                    setChipGroupValue($('#filterStatusChips'), 'processing');
                } else if (tab === 'Complete') {
                    filters.status = 'completed';
                    setChipGroupValue($('#filterStatusChips'), 'completed');
                } else {
                    filters.status = '';
                    setChipGroupValue($('#filterStatusChips'), '');
                }
                reloadOrders(true);
            });

            $('#filterOrderCategory .chip').on('click', function() {
                var val = ($(this).data('value') || '').toString();
                var isActive = $(this).hasClass('active');
                $('#filterOrderCategory .chip').removeClass('active');

                if (isActive) {
                    filters.order_category = '';
                    if (filters.status === 'cancelled') {
                        filters.status = '';
                    }
                } else {
                    $(this).addClass('active');
                    if (val === 'closed') {
                        filters.order_category = '';
                        filters.status = 'cancelled';
                        setChipGroupValue($('#filterStatusChips'), 'cancelled');
                        $('#ordersStatusTabs .partner-tab').removeClass('active');
                        $('#ordersStatusTabs .partner-tab[data-filter="All"]').addClass('active');
                    } else {
                        filters.order_category = val;
                    }
                }
                reloadOrders(true);
            });

            $(document).on('click', '#filterStatusChips .chip', function() {
                var val = ($(this).data('value') || '').toString();
                var isActive = $(this).hasClass('active');
                $('#filterStatusChips .chip').removeClass('active');

                if (isActive) {
                    filters.status = '';
                    $('#ordersStatusTabs .partner-tab').removeClass('active');
                    $('#ordersStatusTabs .partner-tab[data-filter="All"]').addClass('active');
                } else {
                    $(this).addClass('active');
                    filters.status = val;
                    $('#ordersStatusTabs .partner-tab').removeClass('active');
                    if (val === 'processing') {
                        $('#ordersStatusTabs .partner-tab[data-filter="Processing"]').addClass('active');
                    } else if (val === 'completed') {
                        $('#ordersStatusTabs .partner-tab[data-filter="Complete"]').addClass('active');
                    } else {
                        $('#ordersStatusTabs .partner-tab[data-filter="All"]').addClass('active');
                    }
                }
                reloadOrders(true);
            });

            $('#filterTxnChips .chip').on('click', function() {
                var val = ($(this).data('value') || '').toString();
                var isActive = $(this).hasClass('active');
                $('#filterTxnChips .chip').removeClass('active');
                if (isActive) {
                    filters.order_category = '';
                } else {
                    $(this).addClass('active');
                    filters.order_category = val;
                    $('#filterOrderCategory .chip').removeClass('active');
                }
                reloadOrders(true);
            });

            $('#orders_filter_from_date, #orders_filter_to_date').on('change', function() {
                filters.from_date = ($('#orders_filter_from_date').val() || '').toString();
                filters.to_date = ($('#orders_filter_to_date').val() || '').toString();
                reloadOrders(true);
            });

            $('#partnerSearch').on('input', function() {
                var val = ($(this).val() || '').toString();
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function() {
                    filters.search = val;
                    reloadOrders(true);
                }, 350);
            });

            $(document).on('click', '#orders-table tbody tr.order-row', function(e) {
                if ($(e.target).closest('a, button, .action-btn, input, select, label').length) {
                    return;
                }
                var url = $(this).attr('data-view-url') || '';
                if (url) {
                    window.location.href = url;
                }
            });

            $('#ordersStatusTabs .partner-tab').removeClass('active');
            $('#ordersStatusTabs .partner-tab[data-filter="All"]').addClass('active');
            setChipGroupValue($('#filterStatusChips'), '');

            $('#ordersTypeSwitch button').removeClass('active');
            $('#ordersTypeSwitch button[data-order-type="b2b"]').addClass('active');
            $('#ordersBreadcrumbType').text('B2B');
            $('#ordersTypeSummaryLabel').text('B2B Orders');
            $('#ordersTypeSummaryValue').text(summaryStats.b2b.toLocaleString());
            syncTabCounts();
        });
    </script>
@endpush
