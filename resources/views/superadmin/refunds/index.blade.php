@extends('superadmin.layouts.app')

@section('content')
@php
    $status = $status ?? 'all';
    $q = $q ?? '';
    $counts = $counts ?? ['all' => 0, 'processing' => 0, 'processed' => 0, 'failed' => 0];
    $rows = $rows ?? collect();
    $defaultIcon = asset('superadmin/images/tizzy.png');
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
        <h2>Refunds</h2>
    </div>
    <div class="back">
        <a href="{{ route('superadmin.dashboard') }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

@if(!empty($tableMissing))
    <div class="alert alert-warning mb-3">
        `payment_refunds` table is missing — Razorpay retry/process needs it. Cancelled paid invoices still list below.
    </div>
@endif

{{-- Process form --}}
<section class="common-form">
    <h3>Process Razorpay Refund</h3>
    <form method="POST" action="{{ route('superadmin.refunds.store') }}" class="form-grid form-grid-4" id="refundProcessForm">
        @csrf
        <div class="form-group">
            <label>Order ID</label>
            <input type="number" name="order_id" value="{{ old('order_id') }}" min="1" placeholder="Enter Order ID">
        </div>
        <div class="form-group">
            <label>Invoice payment txn ID</label>
            <input type="number" name="invoice_payment_transaction_id" value="{{ old('invoice_payment_transaction_id') }}" min="1" placeholder="Enter txn ID">
        </div>
        <div class="form-group">
            <label>Razorpay payment ID</label>
            <input type="text" name="razorpay_payment_id" value="{{ old('razorpay_payment_id') }}" placeholder="pay_xxx">
        </div>
        <div class="form-group">
            <label>Amount (optional)</label>
            <input type="number" step="0.01" min="1" name="amount" value="{{ old('amount') }}" placeholder="Full remaining if empty">
        </div>
        <div class="form-group refund-reason">
            <label>Reason <span>*</span></label>
            <textarea name="reason" rows="5" required minlength="5" maxlength="500"
                      placeholder="Order cancelled after payment">{{ old('reason', 'Order cancelled after payment') }}</textarea>
            <small class="refund-info">
                Lists cancelled orders/invoices paid via Razorpay. Wallet-only and auth-noise rows stay hidden.
                Uncaptured payments still show as Refund Soon — use Retry.
            </small>
            @error('reason')
                <small class="refund-info" style="color:#F7577E;">{{ $message }}</small>
            @enderror
        </div>
    </form>
    <div class="submit-wrap">
        <button type="submit" form="refundProcessForm" class="submit-btn">Refund Now</button>
    </div>
</section>

{{-- List --}}
<section class="common-table-section">
    <div class="common-table-card">

        <div class="common-table-header approval-header">
            <div class="approval-title">
                <h3>Refund Queue</h3>
                <p>
                    Showing <strong>{{ $rows->count() }}</strong> from <strong>{{ $counts['all'] ?? 0 }}</strong> records
                </p>
            </div>
            <form method="GET" action="{{ route('superadmin.refunds.index') }}" class="table-search">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="search" name="q" id="partnerSearch" value="{{ $q }}" placeholder="Search invoice / order / partner">
                <i data-lucide="search"></i>
            </form>
        </div>

        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid">
                <div class="filter-group">
                    <h6>Status :</h6>
                    <div class="filter-options">
                        <a href="{{ route('superadmin.refunds.index', ['status' => 'all', 'q' => $q]) }}"
                           class="chip {{ $status === 'all' ? 'active' : '' }}">All</a>
                        <a href="{{ route('superadmin.refunds.index', ['status' => 'processing', 'q' => $q]) }}"
                           class="chip {{ $status === 'processing' ? 'active' : '' }}">Refund Soon</a>
                        <a href="{{ route('superadmin.refunds.index', ['status' => 'processed', 'q' => $q]) }}"
                           class="chip {{ $status === 'processed' ? 'active' : '' }}">Done</a>
                        <a href="{{ route('superadmin.refunds.index', ['status' => 'failed', 'q' => $q]) }}"
                           class="chip {{ $status === 'failed' ? 'active' : '' }}">Failed</a>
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
            <div class="partner-tabs" id="refundTabs">
                <a href="{{ route('superadmin.refunds.index', ['status' => 'all', 'q' => $q]) }}"
                   class="partner-tab {{ $status === 'all' ? 'active' : '' }}">
                    All (<span class="tab-count">{{ $counts['all'] ?? 0 }}</span>)
                </a>
                <a href="{{ route('superadmin.refunds.index', ['status' => 'processing', 'q' => $q]) }}"
                   class="partner-tab {{ $status === 'processing' ? 'active' : '' }}">
                    Refund Soon (<span class="tab-count">{{ $counts['processing'] ?? 0 }}</span>)
                </a>
                <a href="{{ route('superadmin.refunds.index', ['status' => 'processed', 'q' => $q]) }}"
                   class="partner-tab {{ $status === 'processed' ? 'active' : '' }}">
                    Done (<span class="tab-count">{{ $counts['processed'] ?? 0 }}</span>)
                </a>
                <a href="{{ route('superadmin.refunds.index', ['status' => 'failed', 'q' => $q]) }}"
                   class="partner-tab {{ $status === 'failed' ? 'active' : '' }}">
                    Failed (<span class="tab-count">{{ $counts['failed'] ?? 0 }}</span>)
                </a>
            </div>
        </div>

        <div class="refund-credit-table">
            <table>
                <thead>
                    <tr class="table-head">
                        <td>Order id</td>
                        <td>Customer</td>
                        <td>Plan Information</td>
                        <td class="status-col">Payment</td>
                        <td class="status-col">Status</td>
                        <td class="status-col">Amount</td>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @forelse ($rows as $row)
                        @php
                            $bucket = $row['bucket'] ?? '';
                            $date = $row['date'] ?? null;
                            $dateLabel = $date ? \Carbon\Carbon::parse($date)->format('d M, Y') : '—';
                            $company = $row['partner_company'] ?? $row['partner_name'] ?? '—';
                            $name = $row['partner_name'] ?? '—';
                            $initial = strtoupper(substr(trim((string) $company), 0, 1)) ?: 'P';
                            $orderLabel = $row['invoice_no'] !== '—' && !empty($row['invoice_no'])
                                ? $row['invoice_no']
                                : ($row['order_no'] ?? '—');
                            $viewUrl = !empty($row['order_id'])
                                ? route('superadmin.orders.details', ['id' => $row['order_id'], 'from' => 'refunds'])
                                : '#';

                            if ($bucket === 'processed') {
                                $badgeClass = 'approved';
                                $badgeLabel = 'Processed';
                            } elseif ($bucket === 'failed') {
                                $badgeClass = 'inactive';
                                $badgeLabel = 'Failed';
                            } elseif ($bucket === 'processing') {
                                $badgeClass = 'pending';
                                $badgeLabel = $row['status_label'] ?? 'Processing';
                            } else {
                                $badgeClass = 'pending';
                                $badgeLabel = $row['status_label'] ?? 'Refund Soon';
                            }

                            if (($row['payment_type'] ?? '') === 'mixed') {
                                $payMethod = 'Razorpay + Wallet';
                            } elseif (($row['payment_type'] ?? '') === 'wallet') {
                                $payMethod = 'Wallet';
                            } else {
                                $payMethod = 'Razorpay';
                            }
                        @endphp
                        <tr class="refund-credit-row table-row">
                            <td class="order-id">
                                <small>{{ $dateLabel }}</small>
                                <span>{{ $orderLabel }}</span>
                            </td>

                            <td class="customer">
                                <div class="avatar purple">{{ $initial }}</div>
                                <div>
                                    <h5>{{ $company }}</h5>
                                    <p>{{ $row['domain_name'] ?: $name }}</p>
                                </div>
                            </td>

                            <td class="plan-info">
                                <div class="plan-icon">
                                    <img src="{{ $defaultIcon }}" alt="Plan">
                                </div>
                                <div>
                                    <h5>{{ $row['order_no'] ?? 'Order' }}</h5>
                                    <p>
                                        <i data-lucide="user-round"></i> {{ $name }}
                                    </p>
                                </div>
                            </td>

                            <td class="credit status-col">
                                <span class="payment-method">{{ $payMethod }}</span>
                                <small>{{ $row['razorpay_payment_id'] ?: '—' }}</small>
                                @if(!empty($row['razorpay_refund_id']))
                                    <small>{{ $row['razorpay_refund_id'] }}</small>
                                @endif
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            </td>

                            <td class="amount approval-actions">
                                ₹ {{ number_format((float) ($row['amount'] ?? 0), 2) }}
                                <a href="{{ $viewUrl }}" class="action-btn" title="View order">
                                    <i data-lucide="chevron-right"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr class="refund-credit-row table-row">
                            <td colspan="6" style="grid-column:1/-1;padding:24px;text-align:center;color:#666;">
                                No cancelled-after-payment invoices found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection

@push('styles')
<style>
    /* Match design: amount + chevron on one row (global .approval-actions flex is disabled) */
    .refund-credit-table .amount.approval-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        white-space: nowrap;
    }
    .refund-credit-table .amount.approval-actions .action-btn {
        flex-shrink: 0;
        margin-left: 0;
    }
</style>
@endpush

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

    // Prevent global partner-tab script from hijacking status links
    document.querySelectorAll('#refundTabs .partner-tab').forEach(function (tab) {
        tab.addEventListener('click', function (e) {
            e.stopImmediatePropagation();
        }, true);
    });
})();
</script>
@endpush
