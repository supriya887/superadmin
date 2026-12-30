@extends('superadmin.layouts.app')

@section('content')
    @php
        $apps = $apps ?? collect();
        $totalApps = $apps->count();
        $activeApps = $apps->filter(fn($app) => strtolower((string) ($app->status ?? '')) === 'active')->count();
        $inactiveApps = $totalApps - $activeApps;
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('superadmin.dashboard') }}">Dashboard</a><span>/</span> <span>Master</span></p>
            </div>
            <h2>{{ $title }}</h2>
        </div>
    </div>

    <section class="dashboard-stats">
        <div class="summary-section">
            <div class="common-table-header">
                <div class="summary-header">
                    <h3>Apps Summary</h3>
                </div>

                <a href="{{ route('superadmin.apps.form') }}" class="add-credit-btn">
                    <i data-lucide="plus"></i>
                    Add App
                </a>
            </div>

            <div class="stats-grid stats-grid-3">
                <!-- Card 1 -->
                <div class="summary-card">
                    <div class="card-icon blue">
                        <i data-lucide="file-check-2"></i>
                    </div>

                    <div class="stat-content">
                        <h4>Total Apps</h4>
                        <h2>{{ number_format($totalApps) }}</h2>
                    </div>
                </div>

                <!-- Card 2 -->
                <div class="summary-card">
                    <div class="card-icon green">
                        <i data-lucide="circle-check-big"></i>
                    </div>

                    <div class="stat-content">
                        <h4>Active Apps</h4>
                        <h2>{{ number_format($activeApps) }}</h2>
                    </div>
                </div>

                <!-- Card 3 -->
                <div class="summary-card">
                    <div class="card-icon red">
                        <i data-lucide="circle-off"></i>
                    </div>

                    <div class="stat-content">
                        <h4>Inactive Apps</h4>
                        <h2>{{ number_format($inactiveApps) }}</h2>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!--========================== Apps List ===========================-->
    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>{{ $pageTitle }}</h3>
                    <p id="appsShowingText">
                        Showing <strong id="appsVisibleCount">{{ $totalApps }}</strong> from
                        <strong>{{ number_format($totalApps) }}</strong> Apps
                    </p>
                </div>

                <div class="table-search">
                    <input type="text" id="partnerSearch" placeholder="Search Apps">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="table-filter-wrap" id="filterPanel">
                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="appsStatusChips">
                            <button type="button" class="chip active" data-status="">All</button>
                            <button type="button" class="chip" data-status="Active">Active</button>
                            <button type="button" class="chip" data-status="Inactive">Inactive</button>
                        </div>
                    </div>
                </div>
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

            <!-- Table -->
            <div class="approvals-table">
                <table id="appsTable">
                    <thead>
                        <tr class="table-head">
                            <td>ID</td>
                            <td>Icon</td>
                            <td>Name</td>
                            <td class="status-col">Status</td>
                            <td class="status-col">Actions</td>
                        </tr>
                    </thead>

                    <tbody class="table-body">
                        @forelse($apps as $app)
                            @php
                                $isActive = strtolower((string) ($app->status ?? '')) === 'active';
                                $statusLabel = $isActive ? 'Active' : 'Inactive';
                            @endphp
                            <tr id="row-{{ $app->id }}" class="approval-row table-row"
                                data-status="{{ $statusLabel }}"
                                data-search="{{ strtolower($app->id . ' ' . $app->name . ' ' . $statusLabel) }}">

                                <td class="order-id">
                                    <span>{{ $app->id }}</span>
                                </td>

                                <td class="plan-info">
                                    <div class="plan-icon">
                                        @if ($app->image)
                                            <img src="{{ $app->image_url }}" alt="{{ $app->name }}"
                                                onerror="this.onerror=null;this.src='https://ui-avatars.com/api/?name={{ urlencode($app->name) }}&size=32';">
                                        @else
                                            <img src="https://ui-avatars.com/api/?name={{ urlencode($app->name) }}&size=32"
                                                alt="{{ $app->name }}">
                                        @endif
                                    </div>
                                </td>

                                <td class="contact-info">
                                    <h5>{{ $app->name }}</h5>
                                </td>

                                <td class="status-col">
                                    <span class="badge {{ $isActive ? 'approved' : 'inactive' }}">
                                        {{ $statusLabel }}
                                    </span>
                                </td>

                                <td class="actions">
                                    <a href="{{ route('superadmin.apps.form', $app->id) }}" class="action-btn"
                                        title="Edit App">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="approval-row table-row">
                                <td colspan="5"
                                    style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">
                                    No apps found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </div>
    </section>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            var selectedStatus = '';

            function applyAppsFilter() {
                var query = ($('#partnerSearch').val() || '').toString().toLowerCase().trim();
                var visible = 0;
                $('#appsTable tbody tr.approval-row[data-status]').each(function() {
                    var $row = $(this);
                    var rowStatus = ($row.data('status') || '').toString();
                    var hay = ($row.data('search') || '').toString();
                    var matchStatus = !selectedStatus || rowStatus === selectedStatus;
                    var matchQuery = !query || hay.indexOf(query) !== -1;
                    var show = matchStatus && matchQuery;
                    $row.toggle(show);
                    if (show) visible++;
                });
                $('#appsVisibleCount').text(visible);
            }

            $('#partnerSearch').on('input keyup', applyAppsFilter);

            $('#appsStatusChips .chip').on('click', function() {
                $('#appsStatusChips .chip').removeClass('active');
                $(this).addClass('active');
                selectedStatus = ($(this).data('status') || '').toString();
                applyAppsFilter();
            });

            $('.delete-app').on('click', function() {
                var appId = $(this).data('id');

                alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this app/service?',
                    function() {
                        $.ajax({
                            url: '{{ route('superadmin.apps.delete') }}',
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                id: appId
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (response.success) {
                                    alertify.success(response.success);
                                    $('#row-' + appId).fadeOut(function() {
                                        $(this).remove();
                                        applyAppsFilter();
                                    });
                                } else {
                                    alertify.error('Error deleting app.');
                                }
                            },
                            error: function() {
                                alertify.error('An error occurred.');
                            }
                        });
                    },
                    function() {}
                ).set('labels', {
                    ok: 'Yes',
                    cancel: 'No'
                });
            });
        });
    </script>
@endpush
