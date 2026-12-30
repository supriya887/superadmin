@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <span>Support</span>
                </p>
            </div>
            <h2>{{ !empty($isUnassigned) ? 'Assign Ticket' : 'Support Center' }}</h2>
        </div>
    </div>

    @if(!empty($assignmentToast['message']))
        <div class="common-table-card" style="margin-bottom: 20px; background: #E6F1FD; border-color: #BCDAF9;">
            <p style="margin: 0; color: #0355AC; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="bell"></i>
                <span>{{ $assignmentToast['message'] }}</span>
            </p>
        </div>
    @endif

    <!-- Stats Row Start -->
    <section class="dashboard-stats">
        <div class="summary-section">
            <div class="common-table-header">
                <div class="summary-header">
                    <h3>Ticket Summary</h3>
                </div>

                @if(empty($isUnassigned))
                    <a href="{{ route('superadmin.support.create') }}" class="add-credit-btn">
                        <i data-lucide="plus"></i>
                        Create Ticket
                    </a>
                @endif
            </div>

            <div class="stats-grid">
                @php
                    $cardThemes = [
                        ['color' => 'blue', 'icon' => 'ticket'],
                        ['color' => 'green', 'icon' => 'ticket-check'],
                        ['color' => 'orange', 'icon' => 'clock-3'],
                        ['color' => 'red', 'icon' => 'circle-alert'],
                        ['color' => 'purple', 'icon' => 'users-round'],
                    ];
                @endphp
                @foreach(($stats ?? []) as $idx => $stat)
                    @php
                        $trend = (float) ($stat['trend'] ?? 0);
                        $suffix = (string) ($stat['suffix'] ?? '');
                        $value = $stat['value'] ?? 0;
                        $displayValue = is_numeric($value) && $suffix === ''
                            ? number_format((float) $value)
                            : $value;
                        $theme = $cardThemes[$idx % count($cardThemes)];
                    @endphp
                    <div class="summary-card">
                        <div class="card-icon {{ $theme['color'] }}">
                            <i data-lucide="{{ $theme['icon'] }}"></i>
                        </div>

                        <div class="stat-content">
                            <h4>{{ $stat['label'] ?? '' }}</h4>
                            <h2>
                                {{ $displayValue }}@if($suffix !== '') <small>{{ $suffix }}</small>@endif
                            </h2>

                            @if($trend != 0.0)
                                <span class="card-badge {{ $trend < 0 ? 'down' : 'up' }}">
                                    <i data-lucide="{{ $trend < 0 ? 'chevron-down' : 'chevron-up' }}"></i>
                                    {{ $trend > 0 ? '+' : '' }}{{ $trend }}%
                                </span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!--========================== Support Tickets ===========================-->
    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>{{ !empty($isUnassigned) ? 'Unassigned Tickets' : 'All Tickets' }}</h3>
                    <p id="ticketsShowingText">Showing 0 - 0 from <strong>{{ $tickets->count() }}</strong> Tickets</p>
                </div>

                <div class="table-search">
                    <input type="text" id="ticketSearch" placeholder="Search Tickets">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="table-filter-wrap" id="filterPanel">
                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Priority :</h6>
                        <div class="filter-options" id="ticketPriorityChips">
                            <button type="button" class="chip active" data-priority="">All</button>
                            <button type="button" class="chip" data-priority="High">High</button>
                            <button type="button" class="chip" data-priority="Medium">Medium</button>
                            <button type="button" class="chip" data-priority="Low">Low</button>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="ticketStatusChips">
                            <button type="button" class="chip active" data-status="">All</button>
                            <button type="button" class="chip" data-status="Open">Open</button>
                            <button type="button" class="chip" data-status="In Progress">In Progress</button>
                            <button type="button" class="chip" data-status="Pending">Pending</button>
                            <button type="button" class="chip" data-status="Resolved">Resolved</button>
                            <button type="button" class="chip" data-status="Closed">Closed</button>
                            <button type="button" class="chip" data-status="Escalated">Escalated</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Button -->
            <div class="table-filter">
                <div class="border-line"></div>
                <button type="button" class="filter-btn" id="toggleFilter">
                    <svg xmlns="http://www.w3.org/2000/svg"
                         width="12"
                         height="9"
                         viewBox="0 0 12 9"
                         fill="none">
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25"
                              stroke="white"
                              stroke-width="1.5"
                              stroke-linecap="round"
                              stroke-linejoin="round"/>
                    </svg>
                    <span>Filters</span>
                </button>
            </div>

            <!-- Table -->
            <table class="st-table" id="ticketsTable">
                <thead>
                    <tr class="table-head">
                        <td>Ticket ID</td>
                        <td>Subject &amp; Agent</td>
                        <td class="status-col">Priority</td>
                        <td class="status-col">Status</td>
                        <td class="status-col">ID</td>
                        <td class="status-col">Created At</td>
                        <td class="status-col">Action</td>
                    </tr>
                </thead>

                <tbody class="table-body">
                    @foreach($tickets as $ticket)
                        @php
                            $priorityLower = strtolower(trim((string) $ticket->priority));
                            $priorityBadge = match($priorityLower) {
                                'high' => 'high',
                                'medium' => 'medium',
                                'low' => 'low',
                                default => 'closed',
                            };
                            $statusRaw = strtolower(trim((string) $ticket->status));
                            $statusBadge = match($statusRaw) {
                                'open' => 'open-tab',
                                'in progress', 'in_progress', 'reopened' => 'in-progress',
                                'resolved' => 'resolved',
                                'closed' => 'closed',
                                'escalated' => 'escalated',
                                default => 'pending',
                            };
                            $statusLabel = ucwords(str_replace('_', ' ', $statusRaw ?: 'pending'));
                            $assignedName = $ticket->assigned_to
                                ? ($agentNames[$ticket->assigned_to] ?? ('Agent #' . $ticket->assigned_to))
                                : 'Unassigned';
                        @endphp
                        <tr class="st-row table-row">
                            <td class="order-id">
                                <span>#{{ $ticket->ticket_no }}</span>
                            </td>

                            <td class="plan-info">
                                <div>
                                    <h5>{{ $ticket->subject }}</h5>
                                    <p>{{ $assignedName }}</p>
                                </div>
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $priorityBadge }}">
                                    {{ ucfirst($ticket->priority) }}
                                </span>
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $statusBadge }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>

                            <td class="status-col">
                                {{ $ticket->id }}
                            </td>

                            <td class="status-col" data-order="{{ $ticket->created_at?->timestamp ?? 0 }}">
                                {{ $ticket->created_at?->format('d M Y') ?? '-' }}
                            </td>

                            <td class="actions">
                                <a href="{{ route('superadmin.support.details', $ticket->id) }}"
                                   class="action-btn"
                                   title="View">
                                    <i data-lucide="eye"></i>
                                </a>
                                <a href="{{ route('superadmin.support.edit', $ticket->id) }}"
                                   class="action-btn"
                                   title="Edit">
                                    <i data-lucide="square-pen"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <!-- Pagination -->
            <div class="table-pagination" id="ticketsPagination"></div>

        </div>
    </section>
@endsection

@push('scripts')
<script>
$(function () {
    if (!$.fn.DataTable) return;

    var selectedPriority = '';
    var selectedStatus = '';

    $.fn.dataTable.ext.search.push(function (settings, data) {
        if (!settings.nTable || settings.nTable.id !== 'ticketsTable') {
            return true;
        }
        var rowPriority = (data[2] || '').toString().trim().toLowerCase();
        var rowStatus = (data[3] || '').toString().trim().toLowerCase();
        if (selectedPriority && rowPriority !== selectedPriority.toLowerCase()) {
            return false;
        }
        if (selectedStatus && rowStatus !== selectedStatus.toLowerCase()) {
            return false;
        }
        return true;
    });

    function renderPagination(pageInfo, tableInstance) {
        var $pager = $('#ticketsPagination').empty();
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

    var table = $('#ticketsTable').DataTable({
        order: [[5, 'desc']],
        pageLength: 10,
        ordering: true,
        searching: true,
        info: false,
        lengthChange: false,
        autoWidth: false,
        dom: 't',
        columnDefs: [{ targets: 6, orderable: false, searchable: false }],
        drawCallback: function () {
            var api = this.api();
            var pageInfo = api.page.info();
            var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
            var to = Math.min(pageInfo.start + pageInfo.length, pageInfo.recordsDisplay);

            $('#ticketsShowingText').html(
                'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Tickets'
            );

            renderPagination(pageInfo, api);
            if (window.lucide) {
                lucide.createIcons();
            }
        },
        language: {
            emptyTable: 'No {{ !empty($isUnassigned) ? 'unassigned ' : '' }}support tickets found'
        }
    });

    $('#ticketSearch').on('input keyup', function () {
        table.search(this.value).draw();
    });

    $('#ticketPriorityChips .chip').on('click', function () {
        $('#ticketPriorityChips .chip').removeClass('active');
        $(this).addClass('active');
        selectedPriority = ($(this).data('priority') || '').toString();
        table.draw();
    });

    $('#ticketStatusChips .chip').on('click', function () {
        $('#ticketStatusChips .chip').removeClass('active');
        $(this).addClass('active');
        selectedStatus = ($(this).data('status') || '').toString();
        table.draw();
    });
});
</script>
@endpush
