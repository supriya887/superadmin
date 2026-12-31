@extends('superadmin.layouts.app')

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p><a href="{{ route('superadmin.dashboard') }}">Dashboard</a><span>/</span> <span>Transaction</span></p>
        </div>
        <h2>Billing &amp; Invoice</h2>
    </div>
    <div class="user-type-switch">
        <button type="button" class="active">B2B</button>
        <button type="button">B2C</button>
    </div>
</div>

<section class="dashboard-stats">
    <div class="summary-section">
        <div class="summary-header">
            <h3>Account Summary</h3>
            <span>(As on {{ now()->format('d M, Y') }})</span>
        </div>

        <div class="stats-grid">
            <div class="summary-card">
                <div class="card-icon blue">
                    <i data-lucide="wallet"></i>
                </div>
                <div class="stat-content">
                    <h4>Total Revenue</h4>
                    <h2>{{ $totalRevenue ?? '₹0.00' }}</h2>
                </div>
            </div>

            <div class="summary-card">
                <div class="card-icon purple">
                    <i data-lucide="clock-3"></i>
                </div>
                <div class="stat-content">
                    <h4>Pending Payments</h4>
                    <h2>{{ $pendingPayments ?? '₹0.00' }}</h2>
                </div>
            </div>

            <div class="summary-card">
                <div class="card-icon blue">
                    <i data-lucide="file-check-2"></i>
                </div>
                <div class="stat-content">
                    <h4>Paid Invoices</h4>
                    <h2>{{ $paidInvoicesCount ?? 0 }}</h2>
                </div>
            </div>

            <div class="summary-card">
                <div class="card-icon orange">
                    <i data-lucide="file-clock"></i>
                </div>
                <div class="stat-content">
                    <h4>Pending Invoices</h4>
                    <h2>{{ $pendingInvoicesCount ?? 0 }}</h2>
                </div>
            </div>

            <div class="summary-card">
                <div class="card-icon red">
                    <i data-lucide="file-up"></i>
                </div>
                <div class="stat-content">
                    <h4>Overdue Invoices</h4>
                    <h2>{{ $overdueInvoicesCount ?? 0 }}</h2>
                </div>
            </div>
        </div>
    </div>
</section>

<!--==========================Customer===========================-->
<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header approval-header">
            <div class="approval-title">
                <h3>Customer</h3>
                <p id="b2bBillingShowingText">Showing 0 - 0 from <strong>0</strong> Orders</p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <form id="b2bBulkInvoiceForm" method="POST" action="{{ route('superadmin.b2b_billing.bulk_invoices') }}" target="_blank">
                    @csrf
                    <button type="button" id="b2bGenerateInvoicesBtn" class="filter-btn">
                        <i data-lucide="file-text"></i>
                        <span>Show Invoice PDF</span>
                    </button>
                </form>

                <div class="table-search">
                    <input type="text" id="partnerSearch" placeholder="Search Partners">
                    <i data-lucide="search"></i>
                </div>
            </div>
        </div>

        <!-- Filter Panel -->
        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid">

                <!-- Order Type -->
                <div class="filter-group">
                    <h6>Order Type :</h6>
                    <div class="filter-options" id="b2bOrderTypeChips">
                        @forelse(($filterOrderTypes ?? []) as $chip)
                            <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                        @empty
                            <span class="text-muted small">No order types</span>
                        @endforelse
                    </div>
                </div>

                <!-- Status -->
                <div class="filter-group">
                    <h6>Status :</h6>
                    <div class="filter-options" id="b2bStatusChips">
                        @forelse(($filterStatuses ?? []) as $chip)
                            <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                        @empty
                            <span class="text-muted small">No statuses</span>
                        @endforelse
                    </div>
                </div>

                <!-- Date Range -->
                <div class="filter-group">
                    <h6>Date Range :</h6>
                    <div class="date-range">
                        <div class="date-input">
                            <input type="text" name="from_date" id="b2b_filter_from_date" placeholder="From" onfocus="this.type='date'" onblur="if(!this.value)this.type='text'">
                            <i data-lucide="calendar-days"></i>
                        </div>
                        <div class="date-input">
                            <input type="text" name="to_date" id="b2b_filter_to_date" placeholder="To" onfocus="this.type='date'" onblur="if(!this.value)this.type='text'">
                            <i data-lucide="calendar-days"></i>
                        </div>
                    </div>
                </div>

                <!-- Services -->
                <div class="filter-group services-filter">
                    <h6>Services :</h6>
                    <div class="filter-options" id="b2bServiceChips">
                        @forelse(($filterServices ?? []) as $chip)
                            <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                        @empty
                            <span class="text-muted small">No services</span>
                        @endforelse
                    </div>
                </div>

            </div>
        </div>

        <!-- Same Filter Button -->
        <div class="table-filter">
            <div class="border-line"></div>
            <button type="button" class="filter-btn" id="toggleFilter">
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                    <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span>Filters</span>
            </button>
        </div>

        <!-- Table -->
        <table class="billing-table w-100" id="b2bBillingOrdersTable">
            <thead>
                <tr class="table-head">
                    <td class="select-col">
                        <input type="checkbox" id="selectAll">
                    </td>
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

        <div class="table-pagination" id="b2bBillingPagination"></div>

    </div>
</section>
@endsection

@push('scripts')
<script>
    $(function () {
        if (window.lucide) lucide.createIcons();

        var selectedOrderIds = new Set();

        function esc(val) {
            return $('<div>').text(val == null ? '' : String(val)).html();
        }

        function renderPagination(info) {
            var $pager = $('#b2bBillingPagination').empty();
            if (!info || info.pages <= 1) return;

            var current = info.page;
            var pages = info.pages;

            function addBtn(content, page, isActive, isDisabled) {
                var $btn = $('<a href="#" class="page-btn"></a>');
                typeof content === 'string' && content.indexOf('<') === 0 ? $btn.html(content) : $btn.text(content);
                if (isActive) $btn.addClass('active');
                if (isDisabled) {
                    $btn.addClass('disabled').css('pointer-events', 'none');
                } else {
                    $btn.on('click', function (e) {
                        e.preventDefault();
                        table.page(page).draw('page');
                    });
                }
                $pager.append($btn);
            }

            addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);

            var startPage = Math.max(0, current - 2);
            var endPage = Math.min(pages - 1, startPage + 4);
            startPage = Math.max(0, endPage - 4);

            for (var i = startPage; i <= endPage; i++) {
                addBtn(String(i + 1), i, i === current, false);
            }

            addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);

            if (window.lucide) lucide.createIcons();
        }

        var filters = {
            order_category: '',
            filter_status: '',
            provider_id: ''
        };

        var table = $('#b2bBillingOrdersTable').DataTable({
            processing: true,
            serverSide: true,
            searching: true,
            pageLength: 10,
            autoWidth: false,
            info: false,
            lengthChange: false,
            dom: 'rt',
            ajax: {
                url: "{{ route('superadmin.b2b_billing.list_table') }}",
                type: "POST",
                data: function (d) {
                    d._token = $('meta[name="csrf-token"]').attr('content');
                    d.order_category = filters.order_category;
                    d.filter_status = filters.filter_status;
                    d.provider_id = filters.provider_id;
                    d.from_date = $('#b2b_filter_from_date').val();
                    d.to_date = $('#b2b_filter_to_date').val();
                }
            },
            order: [[1, 'desc']],
            columns: [
                {
                    data: 'order_id',
                    name: 'order_id',
                    orderable: false,
                    searchable: false,
                    className: 'select-col',
                    render: function (data) {
                        return '<input type="checkbox" class="b2b-order-select" value="' + esc(data) + '">';
                    }
                },
                {
                    data: 'id',
                    name: 'id',
                    className: 'order-id',
                    render: function (data, type, row) {
                        if (type !== 'display') return data || '';
                        return '<small>' + esc(row.created_at || '—') + '</small><span>' + esc(data || '—') + '</span>';
                    }
                },
                {
                    data: 'customer_name',
                    name: 'customer_name',
                    className: 'customer',
                    render: function (data, type, row) {
                        var name = data || '—';
                        var domain = row.domain_name || '—';
                        var initial = String(name).trim().charAt(0).toUpperCase() || 'C';
                        if (type !== 'display') return name + ' ' + domain;
                        return '<div class="avatar purple">' + esc(initial) + '</div>' +
                            '<div><h5>' + esc(name) + '</h5><p><i data-lucide="globe"></i> ' + esc(domain) + '</p></div>';
                    }
                },
                {
                    data: 'plan_name',
                    name: 'plan_name',
                    className: 'plan-info',
                    render: function (data, type, row) {
                        var plan = data || '—';
                        var catLabel = row.order_category_label || row.order_type || 'New Purchase';
                        var partner = row.partner_name ? '<i data-lucide="user-round"></i> ' + esc(row.partner_name) + ' &nbsp; ' : '';
                        var extra = (Number(row.extra_items_count) > 0)
                            ? ' <span class="text-primary">+' + Number(row.extra_items_count) + ' More</span>'
                            : '';
                        var iconHtml = row.provider_icon
                            ? '<div class="plan-icon"><img src="' + esc(row.provider_icon) + '" alt="Provider" style="width:24px;height:24px;object-fit:contain;"></div>'
                            : '';
                        if (type !== 'display') return plan + ' ' + catLabel;
                        return iconHtml + '<div><h5>' + esc(plan) + extra + '</h5><p>' + partner + '<i data-lucide="file-text"></i> ' + esc(catLabel) + '</p></div>';
                    }
                },
                {
                    data: 'amount',
                    name: 'amount',
                    orderable: false,
                    searchable: false,
                    className: 'amount',
                    render: function (data, type) {
                        if (type !== 'display') return data || '';
                        return '<strong>' + (data || '—') + '</strong>';
                    }
                },
                {
                    data: 'status',
                    name: 'status',
                    orderable: false,
                    searchable: false,
                    className: 'status-col'
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false,
                    className: 'actions'
                }
            ],
            columnDefs: [{ targets: '_all', defaultContent: '—' }],
            createdRow: function (row) {
                $(row).addClass('billing-row table-row');
            },
            drawCallback: function () {
                $('#b2bBillingOrdersTable .b2b-order-select').each(function () {
                    $(this).prop('checked', selectedOrderIds.has(String($(this).val() || '')));
                });

                var info = this.api().page.info();
                var from = info.recordsDisplay === 0 ? 0 : info.start + 1;
                var to = Math.min(info.start + info.length, info.recordsDisplay);
                $('#b2bBillingShowingText').html('Showing ' + from + ' - ' + to + ' from <strong>' + info.recordsDisplay + '</strong> Orders');

                renderPagination(info);
                if (window.lucide) lucide.createIcons();
            }
        });

        $('#b2bBillingOrdersTable').on('change', '.b2b-order-select', function () {
            var id = String($(this).val() || '');
            if ($(this).is(':checked')) {
                selectedOrderIds.add(id);
            } else {
                selectedOrderIds.delete(id);
                $('#selectAll').prop('checked', false);
            }
        });

        $('#selectAll').on('change', function () {
            var checked = $(this).is(':checked');
            $('#b2bBillingOrdersTable .b2b-order-select').each(function () {
                var id = String($(this).val() || '');
                $(this).prop('checked', checked);
                checked ? selectedOrderIds.add(id) : selectedOrderIds.delete(id);
            });
        });

        var searchTimer = null;
        $('#partnerSearch').on('input keyup', function () {
            var val = this.value;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                table.search(val).draw();
            }, 250);
        });

        function bindChipGroup(selector, key) {
            $(selector).on('click', '.chip', function () {
                var $btn = $(this);
                var val = String($btn.data('value') || '');
                var wasActive = $btn.hasClass('active');

                $(selector + ' .chip').removeClass('active');
                if (wasActive) {
                    filters[key] = '';
                } else {
                    $btn.addClass('active');
                    filters[key] = val;
                }
                table.page('first').ajax.reload(null, true);
            });
        }

        bindChipGroup('#b2bOrderTypeChips', 'order_category');
        bindChipGroup('#b2bStatusChips', 'filter_status');
        bindChipGroup('#b2bServiceChips', 'provider_id');

        $('#b2b_filter_from_date, #b2b_filter_to_date').on('change', function () {
            table.page('first').ajax.reload(null, true);
        });

        $('#b2bGenerateInvoicesBtn').on('click', function () {
            if (selectedOrderIds.size === 0) {
                alert('Please select at least one order.');
                return;
            }
            var $form = $('#b2bBulkInvoiceForm');
            $form.find('input[name="order_ids[]"]').remove();
            selectedOrderIds.forEach(function (id) {
                $('<input type="hidden" name="order_ids[]">').val(id).appendTo($form);
            });
            $form.trigger('submit');
        });
    });
</script>
@endpush