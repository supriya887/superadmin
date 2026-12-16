@extends('superadmin.layouts.app')

@push('styles')
<style>
    /* Match approvals 5-col grid; keep status readable */
    .purchase-requests-table .table-head,
    .purchase-requests-table .approval-row {
        grid-template-columns: 130px 2fr 2.5fr 1fr 80px;
    }
</style>
@endpush

@section('content')
<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <span>Transaction</span>
            </p>
        </div>
        <h2>Purchase Requests</h2>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('warning'))
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
        {{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header approval-header">
            <div class="approval-title">
                <h3 id="purchaseRequestsHeading">Purchase Requests</h3>
                <p id="purchaseRequestsCountText">Showing purchase requests</p>
            </div>

            <div class="table-search">
                <input type="text" id="partnerSearch" placeholder="Search Partners">
                <i data-lucide="search"></i>
            </div>
        </div>

        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid">
                <div class="filter-group">
                    <h6>Status :</h6>
                    <div class="filter-options">
                        <button type="button" class="chip" data-tab-chip="pending">Pending</button>
                        <button type="button" class="chip" data-tab-chip="approved">Approved</button>
                        <button type="button" class="chip" data-tab-chip="rejected">Rejected</button>
                        <button type="button" class="chip active" data-tab-chip="all">All</button>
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

        <div class="partner-tabs-wrap">
            <div class="partner-tabs" id="purchaseRequestsTabs">
                {{-- no data-filter: global script.js auto-selects Pending when it sees data-filter="Pending" --}}
                <button type="button" class="partner-tab" data-tab="pending">Pending Requests</button>
                <button type="button" class="partner-tab" data-tab="approved">Approved</button>
                <button type="button" class="partner-tab" data-tab="rejected">Rejected</button>
                <button type="button" class="partner-tab active" data-tab="all">All Requests</button>
            </div>
        </div>

        <div class="approvals-table purchase-requests-table common-data-table table-responsive">
            <table id="purchaseRequestsTable" class="w-100">
                <thead>
                    <tr class="table-head">
                        <th>Date</th>
                        <th>Partner</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="table-body"></tbody>
            </table>
        </div>

        <div class="table-pagination" id="purchaseRequestsPagination"></div>
    </div>
</section>
@endsection

@push('scripts')
<script>
    (function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        function escHtml(val) {
            return $('<div>').text(val == null ? '' : String(val)).html();
        }

        var toggleFilterBtn = document.getElementById('toggleFilter');
        var filterPanel = document.getElementById('filterPanel');
        if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
            toggleFilterBtn.dataset.bound = '1';
            toggleFilterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
            });
        }

        if (typeof $ === 'undefined' || !$.fn.DataTable) {
            return;
        }

        var currentTab = 'all';
        var listUrl = @json(url('superadmin/purchase-requests-list-table'));
        var headingMap = {
            pending: 'Pending Purchase Requests',
            approved: 'Approved Purchase Requests',
            rejected: 'Rejected Purchase Requests',
            all: 'Purchase Requests'
        };

        function renderPagination(pageInfo) {
            var $pager = $('#purchaseRequestsPagination').empty();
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

        var table = $('#purchaseRequestsTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            autoWidth: false,
            info: false,
            lengthChange: false,
            order: [[0, 'desc']],
            dom: 'rt',
            ajax: {
                url: listUrl,
                type: 'POST',
                data: function (d) {
                    d._token = $('meta[name="csrf-token"]').attr('content');
                    d.tab = currentTab;
                },
                error: function (xhr) {
                    console.error('purchase_requests_table_failed', xhr && xhr.responseText);
                }
            },
            columns: [
                { data: 'created_at', name: 'created_at', className: 'approval-date text-nowrap' },
                {
                    data: 'partner_name',
                    name: 'partner_name',
                    render: function (data, type, row) {
                        var company = row.company_name || '—';
                        var name = data || '—';
                        var initial = String(company).trim().charAt(0).toUpperCase() || 'P';
                        if (type !== 'display') {
                            return company + ' ' + name;
                        }
                        return '<div class="customer">' +
                            '<div class="avatar purple">' + escHtml(initial) + '</div>' +
                            '<div><h5>' + escHtml(company) + '</h5><p>' + escHtml(name) + '</p></div>' +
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
                        return '<div class="contact-info"><h5>' + escHtml(email) + '</h5><p>' + escHtml(mobile) + '</p></div>';
                    }
                },
                {
                    data: 'row_status',
                    name: 'status',
                    orderable: false,
                    searchable: false,
                    render: function (data, type, row) {
                        var label = data || 'Unknown';
                        if (type !== 'display') return label;
                        return '<span class="badge ' + escHtml(row.badge_class || 'pending') + '">' + escHtml(label) + '</span>';
                    }
                },
                {
                    data: 'view_url',
                    name: 'action',
                    orderable: false,
                    searchable: false,
                    className: 'text-end',
                    render: function (data) {
                        return '<div class="approval-actions">' +
                            '<a href="' + escHtml(data || '#') + '" class="action-btn" title="View">' +
                            '<i data-lucide="chevron-right"></i></a></div>';
                    }
                }
            ],
            columnDefs: [{ targets: '_all', defaultContent: '—' }],
            createdRow: function (row, data) {
                $(row).addClass('approval-row table-row filter-row');
                if (data && data.row_status) {
                    $(row).attr('data-status', data.row_status);
                }
            },
            drawCallback: function () {
                renderPagination(this.api().page.info());
                if (window.lucide) {
                    lucide.createIcons();
                }
                var info = this.api().page.info();
                if (info) {
                    var start = info.recordsDisplay > 0 ? info.start + 1 : 0;
                    $('#purchaseRequestsCountText').html(
                        'Showing ' + start + ' - ' + info.end + ' from <strong>' + info.recordsDisplay + '</strong> Requests'
                    );
                }
            }
        });

        function switchTab(tab) {
            currentTab = tab || 'all';
            $('#purchaseRequestsHeading').text(headingMap[currentTab] || headingMap.all);

            $('#purchaseRequestsTabs .partner-tab').removeClass('active');
            $('#purchaseRequestsTabs .partner-tab[data-tab="' + currentTab + '"]').addClass('active');

            $('[data-tab-chip]').removeClass('active');
            $('[data-tab-chip="' + currentTab + '"]').addClass('active');

            // Reset to first page whenever status filter changes
            table.ajax.reload(null, true);
        }

        // stopImmediatePropagation — global script.js also binds .partner-tab
        $(document).on('click', '#purchaseRequestsTabs .partner-tab', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            switchTab($(this).attr('data-tab'));
        });

        $(document).on('click', '[data-tab-chip]', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            switchTab($(this).attr('data-tab-chip'));
        });

        var searchTimer = null;
        $('#partnerSearch').on('input keyup', function () {
            var val = this.value;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                table.search(val).draw();
            }, 250);
        });
    })();
</script>
@endpush
