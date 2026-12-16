@extends('superadmin.layouts.app')

@section('content')
@php
    $status = $status ?? request('status', 'pending');
    $pendingCount = (int) ($pendingCount ?? 0);
    $approvedCount = (int) ($approvedCount ?? 0);
    $rejectedCount = (int) ($rejectedCount ?? 0);
    $allCount = (int) ($allCount ?? 0);
    $rows = $rows ?? collect();
    $showApproveOnLoad = $errors->has('approved_amount') || $errors->has('admin_note');
    $showRejectOnLoad = $errors->has('rejection_reason');
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <span>Transaction</span>
            </p>
        </div>
        <h2>Credit Request</h2>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if(session('warning'))
    <div class="alert alert-warning">{{ session('warning') }}</div>
@endif

<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header approval-header">
            <div class="approval-title">
                <h3>Credit Request</h3>
                <p id="creditRequestCountText">
                    Showing <strong>{{ $rows->count() }}</strong> from <strong>{{ $allCount }}</strong> Requests
                </p>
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
                        <a href="{{ route('superadmin.credit_requests.index', ['status' => 'pending']) }}"
                           class="chip {{ $status === 'pending' ? 'active' : '' }}">Pending</a>
                        <a href="{{ route('superadmin.credit_requests.index', ['status' => 'approved']) }}"
                           class="chip {{ $status === 'approved' ? 'active' : '' }}">Approved</a>
                        <a href="{{ route('superadmin.credit_requests.index', ['status' => 'rejected']) }}"
                           class="chip {{ $status === 'rejected' ? 'active' : '' }}">Rejected</a>
                        <a href="{{ route('superadmin.credit_requests.index', ['status' => 'all']) }}"
                           class="chip {{ $status === 'all' ? 'active' : '' }}">All</a>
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
            <div class="partner-tabs" id="creditRequestTabs">
                <a href="{{ route('superadmin.credit_requests.index', ['status' => 'pending']) }}"
                   class="partner-tab {{ $status === 'pending' ? 'active' : '' }}"
                   data-tab="pending">
                    Pending Requests (<span class="tab-count">{{ $pendingCount }}</span>)
                </a>
                <a href="{{ route('superadmin.credit_requests.index', ['status' => 'approved']) }}"
                   class="partner-tab {{ $status === 'approved' ? 'active' : '' }}"
                   data-tab="approved">
                    Approved (<span class="tab-count">{{ $approvedCount }}</span>)
                </a>
                <a href="{{ route('superadmin.credit_requests.index', ['status' => 'rejected']) }}"
                   class="partner-tab {{ $status === 'rejected' ? 'active' : '' }}"
                   data-tab="rejected">
                    Rejected (<span class="tab-count">{{ $rejectedCount }}</span>)
                </a>
                <a href="{{ route('superadmin.credit_requests.index', ['status' => 'all']) }}"
                   class="partner-tab {{ $status === 'all' ? 'active' : '' }}"
                   data-tab="all">
                    All Requests (<span class="tab-count">{{ $allCount }}</span>)
                </a>
            </div>
        </div>

        <div class="credit-request-table">
            <table>
                <thead>
                    <tr class="table-head">
                        <td>Partner ID</td>
                        <td>User Information</td>
                        <td>Contact Information</td>
                        <td class="status-col">Credit allocation</td>
                        <td class="status-col">Requested Amount</td>
                        <td class="status-col">Status</td>
                        <td class="status-col">Action</td>
                    </tr>
                </thead>
                <tbody class="table-body" id="creditRequestBody">
                    @forelse ($rows as $row)
                        @php
                            $partner = $row->partner;
                            $company = trim((string) ($partner->company_name ?? '')) ?: '—';
                            $name = trim((string) ($partner->name ?? '')) ?: '—';
                            $email = trim((string) ($partner->email ?? '')) ?: '—';
                            $mobile = trim((string) ($partner->mobile ?? '')) ?: '—';
                            $initial = strtoupper(substr($company !== '—' ? $company : $name, 0, 1)) ?: 'P';
                            $partnerCode = 'P' . str_pad((string) ($partner->id ?? $row->partner_id ?? 0), 6, '0', STR_PAD_LEFT);
                            $statusVal = strtolower(trim((string) ($row->status ?? 'pending')));
                            $badgeClass = match ($statusVal) {
                                'approved' => 'approved',
                                'rejected' => 'inactive',
                                default => 'pending',
                            };
                            $badgeLabel = match ($statusVal) {
                                'approved' => 'Approved',
                                'rejected' => 'Rejected',
                                default => 'Pending',
                            };
                            $allocation = (float) ($partner->credit_limit ?? 0);
                            $requested = (float) ($row->requested_amount ?? 0);
                            $searchBlob = strtolower($partnerCode . ' ' . $company . ' ' . $name . ' ' . $email . ' ' . $mobile . ' ' . $badgeLabel);
                            $viewUrl = (int) ($row->partner_id ?? 0) > 0
                                ? route('superadmin.b2b_partners.credit_history', ['id' => $row->partner_id])
                                : '#';
                        @endphp
                        <tr class="credit-request-row table-row filter-row"
                            data-status="{{ $badgeLabel }}"
                            data-search="{{ e($searchBlob) }}">
                            <td class="order-id">
                                <small>{{ $row->created_at?->format('d M, Y') ?? '—' }}</small>
                                <span>{{ $partnerCode }}</span>
                            </td>

                            <td class="customer">
                                <div class="avatar purple">{{ $initial }}</div>
                                <div>
                                    <h5>{{ $company }}</h5>
                                    <p>{{ $name }}</p>
                                </div>
                            </td>

                            <td class="plan-info">
                                <div>
                                    <h5>{{ $email }}</h5>
                                    <p>{{ $mobile }}</p>
                                </div>
                            </td>

                            <td class="credit status-col">
                                ₹{{ number_format($allocation, 2) }}
                            </td>

                            <td class="credit status-col">
                                ₹{{ number_format($requested, 2) }}
                                @if($statusVal === 'rejected' && trim((string) ($row->rejection_reason ?? $row->admin_note ?? '')) !== '')
                                    <p class="credit-info" style="margin:4px 0 0;">{{ \Illuminate\Support\Str::limit($row->rejection_reason ?? $row->admin_note, 40) }}</p>
                                @endif
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            </td>

                            <td class="approval-actions">
                                @if($statusVal === 'pending')
                                    <a href="javascript:void(0)"
                                       class="approve-btn"
                                       data-open-modal="#approveCreditModal"
                                       data-request-id="{{ $row->id }}"
                                       data-partner-name="{{ e($name !== '—' ? $name : $company) }}"
                                       data-requested-amount="{{ number_format($requested, 2, '.', '') }}"
                                       data-current-allocation="{{ number_format($allocation, 2, '.', '') }}"
                                       data-approve-url="{{ route('superadmin.credit_requests.approve', $row->id) }}">
                                        Approve
                                    </a>
                                    <a href="javascript:void(0)"
                                       class="reject-btn"
                                       data-open-modal="#rejectCreditModal"
                                       data-request-id="{{ $row->id }}"
                                       data-partner-name="{{ e($name !== '—' ? $name : $company) }}"
                                       data-requested-amount="{{ number_format($requested, 2, '.', '') }}"
                                       data-current-allocation="{{ number_format($allocation, 2, '.', '') }}"
                                       data-reject-url="{{ route('superadmin.credit_requests.reject', $row->id) }}">
                                        Reject
                                    </a>
                                @endif
                                <a href="{{ $viewUrl }}" class="action-btn" title="View">
                                    <i data-lucide="eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr class="credit-request-row table-row">
                            <td colspan="7" style="grid-column:1/-1;padding:24px;text-align:center;color:#666;">
                                @if($status === 'pending')
                                    No pending credit requests.
                                @elseif($status === 'approved')
                                    No approved credit requests.
                                @elseif($status === 'rejected')
                                    No rejected credit requests.
                                @else
                                    No credit requests found.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>
</section>

{{-- Approve modal (design credit-modal) --}}
<div class="credit-modal {{ $showApproveOnLoad ? 'active' : '' }}" id="approveCreditModal" aria-hidden="true">
    <div class="credit-modal-box approve-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Approve credit allocation</h2>
        <p class="credit-request-info" id="approveCreditMeta">Enter the amount to add to this partner’s credit allocation.</p>
        <p class="credit-request-info" id="approveCreditHintLine"></p>
        <form method="post" id="approveCreditForm" action="#">
            @csrf
            <div class="form-group">
                <label for="approved_amount">Amount to add (₹) <span>*</span></label>
                <input type="number" step="0.01" min="0.01" name="approved_amount" id="approved_amount" required
                       value="{{ old('approved_amount') }}" placeholder="Eg. 50,000">
                <small class="form-help">You can approve a different amount than requested. This value is added to credit allocation.</small>
                @error('approved_amount')
                    <small class="form-help" style="color:#F7577E;">{{ $message }}</small>
                @enderror
            </div>
            <div class="form-group">
                <label for="admin_note">Description</label>
                <textarea name="admin_note" id="admin_note" rows="5" maxlength="500"
                          placeholder="Reasoning for increase Credit">{{ old('admin_note') }}</textarea>
                @error('admin_note')
                    <small class="form-help" style="color:#F7577E;">{{ $message }}</small>
                @enderror
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Approve</button>
            </div>
        </form>
    </div>
</div>

{{-- Reject modal --}}
<div class="credit-modal {{ $showRejectOnLoad ? 'active' : '' }}" id="rejectCreditModal" aria-hidden="true">
    <div class="credit-modal-box reject-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Reject this credit request?</h2>
        <p class="credit-request-info" id="rejectCreditMeta">Write the reason. It is emailed to the partner.</p>
        <form method="post" id="rejectCreditForm" action="#" class="form-group reject-reason">
            @csrf
            <div class="form-group">
                <label for="rejection_reason">Rejection reason <span>*</span></label>
                <textarea name="rejection_reason" id="rejection_reason" rows="5" maxlength="1000" required
                          placeholder="Reasoning for Reject this credit request">{{ old('rejection_reason') }}</textarea>
                @error('rejection_reason')
                    <small class="form-help" style="color:#F7577E;">{{ $message }}</small>
                @enderror
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Reject</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    if (window.lucide) {
        lucide.createIcons();
    }

    var toggleFilterBtn = document.getElementById('toggleFilter');
    var filterPanel = document.getElementById('filterPanel');
    if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
        toggleFilterBtn.dataset.bound = '1';
        toggleFilterBtn.addEventListener('click', function () {
            filterPanel.classList.toggle('active');
        });
    }

    // Block global partner-tab JS from hijacking these links
    document.querySelectorAll('#creditRequestTabs .partner-tab').forEach(function (tab) {
        tab.addEventListener('click', function (e) {
            e.stopImmediatePropagation();
        }, true);
    });

    function formatMoney(n) {
        return '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function openModal(sel) {
        var el = document.querySelector(sel);
        if (el) {
            el.classList.add('active');
            el.setAttribute('aria-hidden', 'false');
        }
    }
    function closeModal(el) {
        if (!el) return;
        el.classList.remove('active');
        el.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(this.closest('.credit-modal'));
        });
    });
    document.querySelectorAll('.credit-modal').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal(modal);
        });
    });

    document.querySelectorAll('[data-open-modal="#approveCreditModal"]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var form = document.getElementById('approveCreditForm');
            var amount = document.getElementById('approved_amount');
            var meta = document.getElementById('approveCreditMeta');
            var hint = document.getElementById('approveCreditHintLine');
            if (form) form.setAttribute('action', this.getAttribute('data-approve-url') || '#');
            if (amount) amount.value = this.getAttribute('data-requested-amount') || '';
            if (meta) {
                meta.innerHTML = 'Request <strong>#' + (this.getAttribute('data-request-id') || '') + '</strong> · '
                    + (this.getAttribute('data-partner-name') || 'Partner');
            }
            if (hint) {
                hint.textContent = 'Current allocation: ' + formatMoney(this.getAttribute('data-current-allocation'))
                    + ' · Requested: ' + formatMoney(this.getAttribute('data-requested-amount'));
            }
            openModal('#approveCreditModal');
        });
    });

    document.querySelectorAll('[data-open-modal="#rejectCreditModal"]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var form = document.getElementById('rejectCreditForm');
            var meta = document.getElementById('rejectCreditMeta');
            var reason = document.getElementById('rejection_reason');
            if (form) form.setAttribute('action', this.getAttribute('data-reject-url') || '#');
            if (reason) reason.value = '';
            if (meta) {
                meta.innerHTML = 'Request <strong>#' + (this.getAttribute('data-request-id') || '') + '</strong> · '
                    + (this.getAttribute('data-partner-name') || 'Partner')
                    + '<br>Requested: <strong>' + formatMoney(this.getAttribute('data-requested-amount')) + '</strong>';
            }
            openModal('#rejectCreditModal');
        });
    });

    // Client search
    var searchInput = document.getElementById('partnerSearch');
    var countText = document.getElementById('creditRequestCountText');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            var q = (this.value || '').toLowerCase().trim();
            var visible = 0;
            document.querySelectorAll('#creditRequestBody .filter-row').forEach(function (row) {
                var hay = row.getAttribute('data-search') || '';
                var show = !q || hay.indexOf(q) !== -1;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (countText) {
                countText.innerHTML = 'Showing <strong>' + visible + '</strong> from <strong>{{ $allCount }}</strong> Requests';
            }
        });
    }
})();
</script>
@endpush
