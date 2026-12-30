@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <span>Partner Login Logs</span>
                </p>
            </div>
            <h2>Partner Login Logs</h2>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">
            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>Partner Login Logs</h3>
                    <p id="partnerLogsShowingText">Showing 0 - 0 from <strong>0</strong> Logs</p>
                </div>

                <div class="table-search">
                    <input type="text" id="partnerLogsGlobalSearch" placeholder="Search Logs">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="table-filter-wrap" id="filterPanel">
                <form id="partnerLogsSearchForm">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <h6>Action :</h6>
                            <div class="filter-options" id="filterActionChips">
                                <button type="button" class="chip active" data-action="">All</button>
                                <button type="button" class="chip" data-action="login_success">Login Success</button>
                                <button type="button" class="chip" data-action="login_failed">Login Failed</button>
                                <button type="button" class="chip" data-action="otp_sent">OTP Sent</button>
                                <button type="button" class="chip" data-action="suspicious_activity">Suspicious Activity</button>
                            </div>
                            <input type="hidden" id="search_action" name="search_action" value="">
                        </div>

                        <div class="filter-group">
                            <h6>Identifier &amp; Partner :</h6>
                            <div class="date-range">
                                <div class="date-input">
                                    <input type="text" id="search_identifier" name="search_identifier"
                                        placeholder="Email or mobile" style="width: 180px; padding: 0 12px;">
                                </div>
                                <div class="date-input">
                                    <input type="text" id="search_partner" name="search_partner"
                                        placeholder="Name, company or ID" style="width: 190px; padding: 0 12px;">
                                </div>
                                <button type="submit" class="chip active" style="cursor: pointer;">Search</button>
                                <button type="button" class="chip" id="resetPartnerLogsSearch">Reset</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Filter Button -->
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

            <div class="device-history-table">
                <table id="partnerLoginLogsTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Partner</th>
                            <th>Identifier</th>
                            <th>Action</th>
                            <th>IP Address</th>
                            <th>User Agent</th>
                            <th>Details</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div class="table-pagination" id="partnerLogsPagination"></div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            function renderPagination(pageInfo, tableInstance) {
                var $pager = $('#partnerLogsPagination').empty();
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

                addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);

                if (window.lucide) {
                    lucide.createIcons();
                }
            }

            var dataTable = $('#partnerLoginLogsTable').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 10,
                info: false,
                lengthChange: false,
                autoWidth: false,
                dom: 't',
                order: [[0, 'desc']],
                ajax: {
                    url: "{{ route('superadmin.partner_logs.table') }}",
                    type: "POST",
                    data: function(d) {
                        d._token = $('meta[name="csrf-token"]').attr('content');
                        d.search_identifier = $('#search_identifier').val();
                        d.search_partner = $('#search_partner').val();
                        d.search_action = $('#search_action').val();
                    }
                },
                columns: [
                    { data: 'id', name: 'id' },
                    { data: 'partner', name: 'partner', orderable: false },
                    { data: 'identifier', name: 'identifier' },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        render: function(data) {
                            if (!data) return '—';
                            return String(data)
                                .replace('bg-success', 'approved')
                                .replace('bg-danger', 'rejected')
                                .replace('bg-info text-dark', 'open-tab')
                                .replace('bg-warning text-dark', 'pending')
                                .replace('bg-secondary', 'closed');
                        }
                    },
                    {
                        data: 'ip_address',
                        name: 'ip_address',
                        render: function(data) {
                            return '<span class="ip-address">' + (data || '—') + '</span>';
                        }
                    },
                    { data: 'user_agent', name: 'user_agent', orderable: false },
                    { data: 'payload', name: 'payload', orderable: false },
                    {
                        data: 'created_at',
                        name: 'created_at',
                        render: function(data) {
                            return '<div class="login-time"><strong>' + (data || '—') + '</strong></div>';
                        }
                    }
                ],
                drawCallback: function() {
                    var api = this.api();
                    var pageInfo = api.page.info();
                    var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                    var to = Math.min(pageInfo.start + pageInfo.length, pageInfo.recordsDisplay);

                    $('#partnerLogsShowingText').html(
                        'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Logs'
                    );

                    renderPagination(pageInfo, api);
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                }
            });

            var searchTimer = null;
            $('#partnerLogsGlobalSearch').on('input keyup', function() {
                var val = this.value;
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function() {
                    dataTable.search(val).draw();
                }, 250);
            });

            $('#filterActionChips .chip').on('click', function() {
                $('#filterActionChips .chip').removeClass('active');
                $(this).addClass('active');
                $('#search_action').val($(this).data('action') || '');
                dataTable.ajax.reload();
            });

            $('#partnerLogsSearchForm').on('submit', function(e) {
                e.preventDefault();
                dataTable.ajax.reload();
            });

            $('#resetPartnerLogsSearch').on('click', function() {
                $('#search_identifier').val('');
                $('#search_partner').val('');
                $('#search_action').val('');
                $('#partnerLogsGlobalSearch').val('');
                $('#filterActionChips .chip').removeClass('active');
                $('#filterActionChips .chip[data-action=""]').addClass('active');
                dataTable.search('').ajax.reload();
            });
        });
    </script>
@endpush
