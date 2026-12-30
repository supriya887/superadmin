@extends('superadmin.layouts.app')

@section('title', 'Promotions & Coupons')

@section('content')
    @php
        $totalCoupons = $totalCoupons ?? 0;
        $activeCoupons = $activeCoupons ?? 0;
        $expiredCoupons = $expiredCoupons ?? 0;
        $upcomingCoupons = $upcomingCoupons ?? 0;
        $totalRedemptions = $totalRedemptions ?? 0;
        $coupons = $coupons ?? collect();
        $redemptionCounts = $redemptionCounts ?? [];
    @endphp

    <!--========================
                Page Header
            =========================-->
    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <span>Master</span>
                </p>
            </div>
            <h2>Promotions &amp; Coupons</h2>
        </div>
    </div>

    <!--========================
                Promocode Summary
            =========================-->
    <section class="dashboard-stats">
        <div class="summary-section">

            <div class="common-table-header">
                <div class="summary-header">
                    <h3>Promocode Summary</h3>
                </div>

                <a href="javascript:void(0);" class="add-credit-btn" id="addCouponBtn">
                    <i data-lucide="plus"></i>
                    Add Coupon
                </a>
            </div>

            <div class="stats-grid">

                <!-- Card 1 -->
                <div class="summary-card">
                    <div class="card-icon blue">
                        <i data-lucide="ticket"></i>
                    </div>
                    <div class="stat-content">
                        <h4>Total Coupons</h4>
                        <h2>{{ number_format($totalCoupons) }}</h2>
                    </div>
                </div>

                <!-- Card 2 -->
                <div class="summary-card">
                    <div class="card-icon green">
                        <i data-lucide="ticket-check"></i>
                    </div>
                    <div class="stat-content">
                        <h4>Active Coupons</h4>
                        <h2>{{ number_format($activeCoupons) }}</h2>
                    </div>
                </div>

                <!-- Card 3 -->
                <div class="summary-card">
                    <div class="card-icon red">
                        <i data-lucide="ticket-x"></i>
                    </div>
                    <div class="stat-content">
                        <h4>Expired Coupons</h4>
                        <h2>{{ number_format($expiredCoupons) }}</h2>
                    </div>
                </div>

                <!-- Card 4 -->
                <div class="summary-card">
                    <div class="card-icon orange">
                        <i data-lucide="calendar-clock"></i>
                    </div>
                    <div class="stat-content">
                        <h4>Upcoming Coupons</h4>
                        <h2>{{ number_format($upcomingCoupons) }}</h2>
                    </div>
                </div>

                <!-- Card 5 -->
                <div class="summary-card">
                    <div class="card-icon purple">
                        <i data-lucide="users-round"></i>
                    </div>
                    <div class="stat-content">
                        <h4>Total Redemptions</h4>
                        <h2>{{ number_format($totalRedemptions) }}</h2>
                    </div>
                </div>

            </div>

        </div>
    </section>

    <!--========================
                Coupons List
            =========================-->
    <section class="common-table-section">
        <div class="common-table-card">

            <!-- Table Header -->
            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>Coupons List</h3>
                    <p id="couponsShowingText">
                        Showing <strong id="couponsVisibleCount">{{ $coupons->count() }}</strong> from
                        <strong>{{ number_format($totalCoupons) }}</strong> Coupons
                    </p>
                </div>

                <!-- Search -->
                <div class="table-search">
                    <input type="text" id="couponSearch" placeholder="Search Coupons">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="table-filter-wrap" id="filterPanel">
                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="couponStatusChips">
                            <button type="button" class="chip active" data-status="">All</button>
                            <button type="button" class="chip" data-status="Active">Active</button>
                            <button type="button" class="chip" data-status="Inactive">Inactive</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter -->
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

            <div id="couponsMessageBox"></div>

            <!--========================
                        Coupons Table
                    =========================-->
            <table class="cs-table" id="orders-table">
                <thead>
                    <tr class="table-head">
                        <td>ID</td>
                        <td>Coupons Code</td>
                        <td>Discount</td>
                        <td>Date</td>
                        <td class="status-col">Used</td>
                        <td class="status-col">Status</td>
                        <td class="status-col">Action</td>
                    </tr>
                </thead>

                <tbody class="table-body">
                    @forelse ($coupons as $coupon)
                        @php
                            $status = $coupon->status == 1 ? 'Active' : 'Inactive';
                            $usedCount = (int) ($redemptionCounts[$coupon->code] ?? 0);
                            $startStr = $coupon->start_date
                                ? \Illuminate\Support\Carbon::parse($coupon->start_date)->format('M d, Y')
                                : '';
                            $endStr = $coupon->end_date
                                ? \Illuminate\Support\Carbon::parse($coupon->end_date)->format('M d, Y')
                                : '';
                            $dateText =
                                $startStr !== '' || $endStr !== ''
                                    ? trim(
                                        ($startStr !== '' ? $startStr : '-') . ' - ' . ($endStr !== '' ? $endStr : '-'),
                                    )
                                    : '-';
                        @endphp
                        <tr class="cs-row table-row" data-status="{{ $status }}"
                            data-search="{{ strtolower($coupon->id . ' ' . $coupon->code . ' ' . $coupon->discount_percent . ' ' . $dateText . ' ' . $status) }}">

                            <td class="order-id">
                                <span>{{ $coupon->id }}</span>
                            </td>

                            <td>
                                {{ $coupon->code }}
                            </td>

                            <td>
                                {{ $coupon->discount_percent }}%
                            </td>

                            <td>
                                {{ $dateText }}
                            </td>

                            <td class="status-col">
                                {{ $usedCount }}
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $status === 'Active' ? 'active' : 'inactive' }}">
                                    {{ $status }}
                                </span>
                            </td>

                            <td class="actions">
                                <a href="javascript:void(0);" class="action-btn editCouponBtn"
                                    data-id="{{ $coupon->id }}" title="Edit Coupon">
                                    <i data-lucide="square-pen"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr class="cs-row table-row" id="couponsEmptyRow">
                            <td colspan="7"
                                style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">
                                No coupons found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

        </div>
    </section>

    <!-- Modal -->
    <div class="credit-modal" id="couponModal" aria-hidden="true">
        <div class="credit-modal-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2 id="couponModalLabel">Add Coupon</h2>

            <form id="couponForm">
                @csrf
                <input type="hidden" id="couponId" name="id">

                <div class="form-group">
                    <label>Coupon Code <span>*</span></label>
                    <input type="text" name="code" id="code" placeholder="e.g. RENEW365">
                    <span id="code_error" class="text-danger"></span>
                </div>

                <div class="form-group" style="margin-top: 14px;">
                    <label>Discount % <span>*</span></label>
                    <input type="number" name="discount_percent" id="discount_percent" min="1" max="100"
                        step="1" inputmode="numeric" placeholder="e.g. 10">
                    <span id="discount_percent_error" class="text-danger"></span>
                </div>

                <div class="form-group" style="margin-top: 14px;">
                    <label>Status</label>
                    <select name="promo_status" id="promo_status">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                    <span id="promo_status_error" class="text-danger"></span>
                </div>

                <div class="submit-wrap">
                    <button type="submit" class="submit-btn">Save Coupon</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            var modalEl = document.getElementById('couponModal');
            var selectedStatus = '';

            function clearCouponFormErrors() {
                $('#code_error, #discount_percent_error, #promo_status_error').text('');
            }

            function resetCouponForm() {
                $('#couponForm')[0].reset();
                clearCouponFormErrors();
                $('#couponId').val('');
                $('#code').val('');
                $('#discount_percent').val('');
                $('#promo_status').val('1');
                $('#couponModalLabel').text('Add Coupon');
            }

            function openCouponModal() {
                if (modalEl) {
                    modalEl.classList.add('active');
                    modalEl.setAttribute('aria-hidden', 'false');
                }
            }

            function closeCouponModal() {
                if (modalEl) {
                    modalEl.classList.remove('active');
                    modalEl.setAttribute('aria-hidden', 'true');
                }
                resetCouponForm();
            }

            if (modalEl) {
                modalEl.addEventListener('click', function(e) {
                    if (e.target === modalEl) {
                        closeCouponModal();
                    }
                });
            }

            $(modalEl).find('[data-modal-close]').on('click', function() {
                closeCouponModal();
            });

            $('#addCouponBtn').on('click', function() {
                resetCouponForm();
                openCouponModal();
            });

            $('#couponForm').submit(function(e) {
                e.preventDefault();
                clearCouponFormErrors();
                $.ajax({
                    url: "{{ route('superadmin.promotions_coupons.save') }}",
                    type: "POST",
                    data: $(this).serialize(),
                    success: function(res) {
                        if (res.success) {
                            closeCouponModal();
                            alertify.success(res.message);
                            location.reload();
                        }
                    },
                    error: function(xhr) {
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            var errors = xhr.responseJSON.errors;
                            $('#code_error').text(errors.code ? errors.code[0] : '');
                            $('#discount_percent_error').text(errors.discount_percent ? errors
                                .discount_percent[0] : '');
                            $('#promo_status_error').text(errors.promo_status ? errors
                                .promo_status[0] : '');
                            alertify.error('Please fix the highlighted fields.');
                            return;
                        }
                        alertify.error(xhr.responseJSON && xhr.responseJSON.message ? xhr
                            .responseJSON.message : 'Something went wrong');
                    }
                });
            });

            $(document).on('click', '.editCouponBtn', function() {
                var id = $(this).data('id');
                $.ajax({
                    url: "{{ route('superadmin.promotions_coupons.edit', ['id' => ':id']) }}"
                        .replace(':id', id),
                    type: "GET",
                    success: function(res) {
                        var coupon = res.data;
                        clearCouponFormErrors();
                        $('#couponId').val(coupon.id);
                        $('#code').val(coupon.code);
                        $('#discount_percent').val(parseInt(coupon.discount_percent, 10) || '');
                        $('#promo_status').val(String(parseInt(coupon.status, 10) || 0))
                            .trigger('change');
                        $('#couponModalLabel').text('Edit Coupon');
                        openCouponModal();
                    }
                });
            });

            function applyCouponFilters() {
                var query = ($('#couponSearch').val() || '').toString().toLowerCase().trim();
                var visible = 0;
                $('#orders-table tbody tr.cs-row[data-status]').each(function() {
                    var $row = $(this);
                    var rowStatus = ($row.data('status') || '').toString();
                    var hay = ($row.data('search') || '').toString();
                    var matchStatus = !selectedStatus || rowStatus === selectedStatus;
                    var matchQuery = !query || hay.indexOf(query) !== -1;
                    var show = matchStatus && matchQuery;
                    $row.toggle(show);
                    if (show) visible++;
                });
                $('#couponsVisibleCount').text(visible);
            }

            $('#couponSearch').on('input keyup', applyCouponFilters);

            $('#couponStatusChips .chip').on('click', function() {
                $('#couponStatusChips .chip').removeClass('active');
                $(this).addClass('active');
                selectedStatus = ($(this).data('status') || '').toString();
                applyCouponFilters();
            });
        });
    </script>
@endpush
