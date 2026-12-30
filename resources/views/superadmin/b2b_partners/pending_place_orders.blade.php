@extends('superadmin.layouts.app')

@section('content')
@php
    $partnerName = $partner->name ?? 'Partner';
    $partnerEmail = $partner->email ?? '—';
    $totalRecords = ($pendingPlaceOrders ?? collect())->count();
    $orderTypes = collect($pendingPlaceOrders ?? [])
        ->map(function ($row) {
            $raw = trim((string) ($row['type'] ?? ''));
            if ($raw === '') {
                return null;
            }

            return ucfirst(str_replace('_', ' ', $raw));
        })
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp

<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ url('superadmin/b2b-partners-list') }}">B2B</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.credit_history', $partner->id) }}">Partner #{{ $partner->id }}</a>
            </p>
        </div>
        <h2>{{ $title }}</h2>
        {{-- <p class="request-meta">
            <span>
                <i data-lucide="user-round"></i>
                Partner ID: <strong>#{{ $partner->id }}</strong>
            </span>
            <span>
                <i data-lucide="mail"></i>
                <strong>{{ $partnerEmail }}</strong>
            </span>
        </p> --}}
    </div>

    <div class="back">
        <a href="{{ route('superadmin.b2b_partners.credit_history', $partner->id) }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back to Credit Management</span>
        </a>
        <a href="{{ url('superadmin/b2b-partners-list') }}" class="back-btn">
            <i data-lucide="users"></i>
            <span>Back to Partners</span>
        </a>
    </div>
</div>

<!--==========================
    Orders to Place / Not Completed Table
===========================-->
<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header">
            <div>
                <h3>Orders to Place / Not Completed</h3>
                <p id="pendingOrdersShowingText">Showing 0 from <strong>{{ $totalRecords }}</strong> Orders</p>
            </div>

            <div class="table-search">
                <input type="text" id="pendingOrderSearch" placeholder="Search Ref, Customer, Domain, Plan...">
                <i data-lucide="search"></i>
            </div>
        </div>

        <!-- Filter Panel -->
        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid">
                <div class="filter-group">
                    <h6>Type :</h6>
                    <div class="filter-options" id="typeFilterChips">
                        <button type="button" class="chip active" data-type-filter="">All Types</button>
                        @foreach($orderTypes as $typeLabel)
                            <button type="button" class="chip" data-type-filter="{{ $typeLabel }}">{{ $typeLabel }}</button>
                        @endforeach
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

        <!-- Table Start -->
        <div class="partner-table common-data-table table-responsive">
            <table id="pendingPlaceOrdersTable" class="w-100">
                <thead>
                    <tr class="table-head">
                        <th>Ref / Date</th>
                        <th>Customer Information</th>
                        <th>Plan &amp; Type</th>
                        <th>Amount &amp; Credit</th>
                        <th class="status-col">Status</th>
                        <th class="status-col text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @foreach($pendingPlaceOrders ?? [] as $row)
                        @php
                            $statusVal = strtolower(trim((string) ($row['status'] ?? '')));
                            $statusLabel = match ($statusVal) {
                                'draft' => 'Draft',
                                'pending', 'pending_place' => 'Pending place',
                                'processing' => 'Processing',
                                'unpaid', 'due' => 'Unpaid',
                                'not_placed' => 'Not placed',
                                default => ucfirst(str_replace('_', ' ', $statusVal ?: '—')),
                            };
                            $badgeClass = match ($statusVal) {
                                'draft', 'not_placed' => 'closed',
                                'pending', 'pending_place', 'unpaid', 'due' => 'pending',
                                'processing' => 'approved',
                                default => 'pending',
                            };
                            $amount = (float) ($row['amount'] ?? 0);
                            $creditUsed = (float) ($row['credit_used'] ?? 0);
                            $dateTs = !empty($row['date']) ? \Carbon\Carbon::parse($row['date'])->timestamp : 0;
                            $dateFormatted = $dateTs > 0 ? \Carbon\Carbon::parse($row['date'])->format('d M Y, H:i') : '—';
                            $custName = $row['customer_name'] ?? '—';
                            $custInitial = strtoupper(substr(trim((string) $custName), 0, 1)) ?: 'C';
                            $domainName = $row['domain_name'] ?? '—';
                            $planName = $row['plan_name'] ?? '—';
                            $typeLabel = ucfirst(str_replace('_', ' ', (string) ($row['type'] ?? '—')));
                        @endphp
                        <tr class="partner-row table-row">
                            <td class="order-id" data-order="{{ $dateTs }}">
                                <span class="partner-code">{{ $row['ref'] ?? '—' }}</span>
                                <small class="d-block text-muted mt-1">{{ $dateFormatted }}</small>
                            </td>

                            <td class="customer">
                                <div class="avatar purple">{{ $custInitial }}</div>
                                <div>
                                    <h5>{{ $custName }}</h5>
                                    <p>{{ $domainName }}</p>
                                </div>
                            </td>

                            <td class="contact-info">
                                <h5>{{ $planName }}</h5>
                                <p>{{ $typeLabel }}</p>
                            </td>

                            <td class="credit" data-order="{{ $amount }}">
                                ₹{{ number_format($amount, 2) }}
                                <small class="d-block text-muted">Credit Used: ₹{{ number_format($creditUsed, 2) }}</small>
                            </td>

                            <td class="status-col" data-order="{{ $statusLabel }}">
                                <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                            </td>

                            <td class="text-end">
                                <div class="actions">
                                    @if(!empty($row['details_url']) && ($row['source'] ?? '') === 'order')
                                        <a href="{{ $row['details_url'] }}" class="action-btn" title="View Order">
                                            <i data-lucide="eye"></i>
                                        </a>
                                    @else
                                        <span class="badge pending">Cart only</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="table-pagination" id="pendingOrdersPagination"></div>

    </div>
</section>
@endsection

@push('scripts')
<script>
    (function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        if (typeof $ === 'undefined' || !$.fn.DataTable) {
            return;
        }

        function renderPagination(pageInfo) {
            var $pager = $('#pendingOrdersPagination').empty();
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

        var table = $('#pendingPlaceOrdersTable').DataTable({
            pageLength: 10,
            autoWidth: false,
            info: false,
            lengthChange: false,
            ordering: true,
            order: [[0, 'desc']],
            dom: 'rt',
            language: {
                emptyTable: 'No draft or incomplete orders found.',
                zeroRecords: 'No matching records found.'
            },
            columnDefs: [
                { targets: 5, orderable: false, searchable: false }
            ],
            drawCallback: function () {
                var pageInfo = this.api().page.info();
                var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                var to = Math.min(pageInfo.start + pageInfo.length, pageInfo.recordsDisplay);
                $('#pendingOrdersShowingText').html(
                    'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Orders'
                );
                renderPagination(pageInfo);
                if (window.lucide) {
                    lucide.createIcons();
                }
            }
        });

        // Header search bar
        var searchTimer = null;
        $('#pendingOrderSearch').on('input keyup', function () {
            var val = this.value;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                table.search(val).draw();
            }, 250);
        });

        // Type filter chips (Column 2) — only types present in this table
        $(document).on('click', '#typeFilterChips .chip', function () {
            $('#typeFilterChips .chip').removeClass('active');
            $(this).addClass('active');
            var typeVal = $(this).data('type-filter') || '';
            table.column(2).search(typeVal, false, true).draw();
        });
    })();
</script>
@endpush
