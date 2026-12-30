@extends('superadmin.layouts.app')

@section('content')
    <div class="container-fluid mt-2">
        {{-- <div class="row g-2 mb-3">
            ... (your commented trend cards remain unchanged) ...
        </div> --}}

        <section class="common-table-section">
            <div class="common-table-card">
                <div class="common-table-header approval-header">
                    <div class="approval-title">
                        <h3>Renewals - Partner Overview</h3>
                        <p id="renewalsCountSummary">Showing 0 - 0 from <strong>0</strong> Partners</p>
                    </div>

                    <div class="table-search">
                        <input type="text" id="filterPartner" placeholder="Search Partners">
                        <i data-lucide="search"></i>
                    </div>
                </div>

                {{-- Filter Panel --}}
                <div class="table-filter-wrap" id="filterPanel">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <h6>Status :</h6>
                            <div class="filter-options" id="filterStatusChips">
                                <button type="button" class="chip active" data-status="">All</button>
                                <button type="button" class="chip" data-status="Expiring Soon">Expiring Soon</button>
                                <button type="button" class="chip" data-status="Expired">Expired</button>
                            </div>
                            <input type="hidden" id="filterStatus" value="">
                        </div>

                        <div class="filter-group">
                            <h6>Customer &amp; Domain :</h6>
                            <div class="date-range">
                                <div class="date-input">
                                    <input type="text" id="filterCustomer" placeholder="Customer" style="width: 150px; padding: 0 12px;">
                                </div>
                                <div class="date-input">
                                    <input type="text" id="filterDomain" placeholder="Domain" style="width: 150px; padding: 0 12px;">
                                </div>
                            </div>
                        </div>

                        <div class="filter-group">
                            <h6>Contact :</h6>
                            <div class="date-range">
                                <div class="date-input">
                                    <input type="text" id="filterEmail" placeholder="Email" style="width: 160px; padding: 0 12px;">
                                </div>
                                <div class="date-input">
                                    <input type="text" id="filterMobile" placeholder="Mobile no." style="width: 140px; padding: 0 12px;">
                                </div>
                            </div>
                        </div>

                        <div class="filter-group">
                            <h6>Expiry Window :</h6>
                            <div class="date-range">
                                <div class="date-input">
                                    <input type="number" min="0" step="1" id="expiringSoonDays" value="15"
                                        placeholder="Within days"
                                        title="Expires within (days): include subscriptions ending on or before today + N days (plus expired)"
                                        style="width: 110px; padding: 0 12px;">
                                </div>
                                <div class="date-input">
                                    <input type="number" step="1" id="filterDaysLeft"
                                        placeholder="Days left"
                                        title="Days left (exact): e.g. 7 or -3 (expired)"
                                        style="width: 110px; padding: 0 12px;">
                                </div>
                                <button type="button" id="clearRenewalFilters" class="chip">Clear</button>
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

                {{-- 7-Column Table matching the CSS Grid --}}
                <div class="renewals-table">
                    <table id="renewalsIndexTable">
                        <thead>
                            <tr class="table-head">
                                <td>Partner</td>
                                <td>Customer &amp; Domain</td>
                                <td>Contact Info</td>
                                <td class="amount">Sub. Period</td>
                                <td class="amount">Renewal Date</td>
                                <td class="amount">Days Left</td>
                                <td class="amount">Action</td>
                            </tr>
                        </thead>
                        <tbody class="table-body"></tbody>
                    </table>
                </div>

                <div class="table-pagination" id="renewalsPagination"></div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (function() {
            var renewalsIndexTableUrl = @json($renewalsIndexTableUrl);

            function renderPagination(pageInfo, tableInstance) {
                var $pager = $('#renewalsPagination').empty();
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
                        $a.on('click', function(e) {
                            e.preventDefault();
                            tableInstance.page(page).draw('page');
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

                if (typeof lucide !== 'undefined') {
                    lucide.createIcons();
                }
            }

            if (typeof $ !== 'undefined' && $.fn.DataTable) {
                var table = $('#renewalsIndexTable').DataTable({
                    processing: true,
                    serverSide: true,
                    pageLength: 10,
                    info: false,
                    lengthChange: false,
                    dom: 'rt',
                    ajax: {
                        url: renewalsIndexTableUrl,
                        type: 'GET',
                        data: function(d) {
                            d.filter_partner = $('#filterPartner').val();
                            d.filter_customer = $('#filterCustomer').val();
                            d.filter_domain = $('#filterDomain').val();
                            d.filter_email = $('#filterEmail').val();
                            d.filter_mobile = $('#filterMobile').val();
                            d.filter_status = $('#filterStatus').val();
                            d.expiring_soon_days = $('#expiringSoonDays').val();
                            d.filter_days_left = $('#filterDaysLeft').val();
                        }
                    },
                    createdRow: function(row) {
                        $(row).addClass('renewal-row table-row');
                    },
                    columns: [
                        // 1. Partner (Pill box like Order ID)
                        {
                            data: 'partner_name',
                            name: 'partner_name',
                            className: 'tx-id',
                            render: function(data) {
                                return '<span>' + (data || '-') + '</span>';
                            }
                        },
                        // 2. Customer + Domain (Avatar + Title + Subtitle)
                        {
                            data: 'customer_name',
                            name: 'customer_name',
                            className: 'customer',
                            render: function(data, type, row) {
                                var name = data || '-';
                                var domain = row.domain || '-';
                                var initial = name !== '-' ? name.charAt(0).toUpperCase() : '?';
                                return '<div class="avatar blue">' + initial + '</div>' +
                                    '<div style="min-width:0;">' +
                                    '<h5>' + name + '</h5>' +
                                    '<p style="max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="' +
                                    domain + '">' + domain + '</p>' +
                                    '</div>';
                            }
                        },
                        // 3. Email + Mobile (Title + Subtitle like Plan)
                        {
                            data: 'email',
                            name: 'email',
                            className: 'plan-info',
                            render: function(data, type, row) {
                                var email = data || '-';
                                var mobile = row.mobile || '-';
                                return '<div><h5>' + email + '</h5><p>' + mobile + '</p></div>';
                            }
                        },
                        // 4. Sub. Start & Sub. End
                        {
                            data: 'subscription_end_date',
                            name: 'subscription_end_date',
                            className: 'amount',
                            render: function(data, type, row) {
                                var end = data || '-';
                                var start = row.subscription_start_date || '-';
                                return '<div><strong>' + end +
                                    '</strong><div class="small text-muted" style="font-size:11px;">Start: ' +
                                    start + '</div></div>';
                            }
                        },
                        // 5. Renewal Date
                        {
                            data: 'renewal_date_display',
                            name: 'renewal_date',
                            className: 'renewal-date amount'
                        },
                        // 6. Days Left (Status Badge)
                        {
                            data: 'days_left',
                            name: 'days_left',
                            className: 'status-col',
                            render: function(data) {
                                if (data === null || data === undefined || data === '-') return '-';
                                return '<span class="badge pending">' + data + '</span>';
                            }
                        },
                        // 7. Action
                        {
                            data: 'action',
                            name: 'action',
                            orderable: false,
                            searchable: false,
                            className: 'renewal-action',
                            render: function(data, type) {
                                if (type !== 'display') return '';
                                var href = $('<div>').html(data || '').find('a').attr('href') || '#';
                                return $('<a>', {
                                    href: href,
                                    'class': 'action-btn',
                                    title: 'Renew'
                                }).html('<i data-lucide="chevron-right"></i>')[0].outerHTML;
                            }
                        }
                    ],
                    columnDefs: [{
                        targets: '_all',
                        defaultContent: '-'
                    }],
                    drawCallback: function() {
                        var api = this.api();
                        var info = api.page.info();
                        if (info) {
                            var start = info.recordsDisplay === 0 ? 0 : info.start + 1;
                            $('#renewalsCountSummary').html(
                                'Showing ' + start + ' - ' + info.end + ' from <strong>' + info
                                .recordsTotal + '</strong> Partners'
                            );
                            renderPagination(info, api);
                        }
                        if (typeof lucide !== 'undefined') {
                            lucide.createIcons();
                        }
                    }
                });

                $('#filterStatusChips .chip').on('click', function() {
                    var val = ($(this).data('status') ?? '').toString();
                    $('#filterStatusChips .chip').removeClass('active');
                    $(this).addClass('active');
                    $('#filterStatus').val(val);
                    table.ajax.reload();
                });

                $('#filterPartner,#filterCustomer,#filterDomain,#filterEmail,#filterMobile,#filterStatus,#expiringSoonDays,#filterDaysLeft')
                    .on('keyup change', function() {
                        table.ajax.reload();
                    });
                $('#clearRenewalFilters').on('click', function() {
                    $('#filterPartner,#filterCustomer,#filterDomain,#filterEmail,#filterMobile,#filterDaysLeft')
                        .val('');
                    $('#filterStatus').val('');
                    $('#filterStatusChips .chip').removeClass('active');
                    $('#filterStatusChips .chip[data-status=""]').addClass('active');
                    $('#expiringSoonDays').val('15');
                    table.ajax.reload();
                });
            }

            var el = document.getElementById('renewalTrendsChart');
            if (!el || typeof Chart === 'undefined') return;
            new Chart(el, {
                type: 'bar',
                data: {
                    labels: @json($trendLabels),
                    datasets: [{
                            type: 'line',
                            label: 'Due',
                            data: @json($trendRenewals),
                            borderColor: '#f59f00',
                            backgroundColor: 'rgba(245, 159, 0, 0.25)',
                            tension: 0.25,
                            yAxisID: 'y'
                        },
                        {
                            type: 'bar',
                            label: 'Done',
                            data: @json($trendUpgrades),
                            backgroundColor: 'rgba(13, 110, 253, 0.5)',
                            borderColor: '#0d6efd',
                            borderWidth: 1,
                            yAxisID: 'y'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        })();
    </script>
@endpush
