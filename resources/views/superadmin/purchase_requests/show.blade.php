@extends('superadmin.layouts.app')

@section('content')
@php
    $pr = $purchaseRequest;
    $partner = $pr->partner;
    $customer = $pr->customer;
    $statusVal = strtolower(trim((string) ($pr->status ?? 'pending')));
    $statusLabel = match ($statusVal) {
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        default => 'Pending',
    };
    $statusBadge = match ($statusVal) {
        'approved' => 'approved',
        'rejected' => 'inactive',
        default => 'pending',
    };
    $partnerName = trim((string) ($partner->name ?? '')) ?: '—';
    $companyName = trim((string) ($partner->company_name ?? '')) ?: $partnerName;
    $partnerInitial = strtoupper(substr($companyName !== '—' ? $companyName : $partnerName, 0, 1)) ?: 'P';
    $partnerCode = 'P' . str_pad((string) ($partner->id ?? $pr->partner_id ?? 0), 6, '0', STR_PAD_LEFT);
    $backUrl = route('superadmin.purchase_requests.index');
    $isPending = $statusVal === 'pending';
    $requestType = ucfirst((string) ($pr->request_type ?? 'purchase'));
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ $backUrl }}">Purchase Requests</a>
                <span>/</span>
                <span>Details</span>
            </p>
        </div>
        <h2>Purchase Request Details</h2>
        <p class="request-meta">
            <span>
                <i data-lucide="layers-3"></i>
                Request ID: <strong>#{{ $pr->id }}</strong>
            </span>
            <span>
                <i data-lucide="calendar-days"></i>
                Created on: <strong>{{ $pr->created_at?->format('d M, Y H:i') ?? '—' }}</strong>
            </span>
            <span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span>
        </p>
    </div>

    <div class="back">
        @if($isPending)
            <div class="approval-btn">
                <a href="javascript:void(0)" class="approved" data-open-modal="#approvePurchaseModal">Approve</a>
                <a href="javascript:void(0)" class="inactive" data-open-modal="#rejectPurchaseModal">Reject</a>
            </div>
        @endif
        <a href="{{ $backUrl }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

{{-- Flash messages handled globally via SweetAlert2 / alertify in layout --}}

{{-- Partner summary strip --}}
<div class="customer-partner">
    <div class="customer">
        <div class="avatar purple">{{ $partnerInitial }}</div>
        <div class="partner-info">
            <div class="partner-head">
                <h5>{{ $companyName }}</h5>
            </div>
            <div class="partner-meta">
                <span class="partner-user">
                    <i data-lucide="user"></i>
                    {{ $partnerName }}
                </span>
                <span class="partner-id">{{ $partnerCode }}</span>
            </div>
        </div>
    </div>
    <div class="partner-contact">
        <div class="contact-item">
            <label>Email</label>
            <p>{{ $partner->email ?? '—' }}</p>
        </div>
        <div class="contact-item">
            <label>Contact No.</label>
            <p>{{ $partner->mobile ?? '—' }}</p>
        </div>
    </div>
</div>

{{-- Request Information --}}
<section class="common-table-section">
    <div class="common-table-card partner-request">
        <div class="company-info-header">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="file-text"></i>
                </span>
                <h3>Request Information</h3>
            </div>
            <span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span>
        </div>

        <div class="company-info-section">
            <h4>Plan &amp; Licenses</h4>
            <div class="company-info-grid">
                <div class="info-item">
                    <span>Request Type</span>
                    <strong>{{ $requestType }}</strong>
                </div>
                <div class="info-item">
                    <span>Licenses / Quantity</span>
                    <strong>{{ $pr->licenses ?? '—' }}</strong>
                </div>
                @if(!empty($previousPlan))
                    <div class="info-item">
                        <span>Previous Plan</span>
                        <strong>{{ $previousPlan->name ?? '—' }}</strong>
                    </div>
                @endif
                <div class="info-item">
                    <span>Current Plan</span>
                    <strong>{{ $currentPlan->name ?? '—' }}</strong>
                </div>
                <div class="info-item">
                    <span>Requested Plan</span>
                    <strong>{{ $pr->plan->name ?? '—' }}</strong>
                </div>
                @if(isset($orderPlans) && $orderPlans->count() > 1)
                    <div class="info-item">
                        <span>All Plans on Order</span>
                        <strong>{{ $orderPlans->pluck('name')->filter()->implode(', ') }}</strong>
                    </div>
                @endif
            </div>
        </div>

        @if($pr->admin_notes)
            <div class="company-info-section">
                <h4>Admin Notes</h4>
                <div class="company-info-grid">
                    <div class="info-item" style="grid-column:1/-1;">
                        <span>Notes</span>
                        <strong style="white-space:pre-wrap;">{{ $pr->admin_notes }}</strong>
                    </div>
                </div>
            </div>
        @endif
    </div>
</section>

{{-- Customer --}}
@if($customer)
<section class="common-table-section">
    <div class="common-table-card partner-request">
        <div class="company-info-header">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="circle-user"></i>
                </span>
                <h3>Customer Profile</h3>
            </div>
        </div>
        <div class="company-info-section">
            <div class="company-info-grid">
                <div class="info-item">
                    <span>Customer Name</span>
                    <strong>{{ $customer->name ?? ($customer->company_name ?? '—') }}</strong>
                </div>
                <div class="info-item">
                    <span>Email</span>
                    <strong>{{ $customer->email ?? '—' }}</strong>
                </div>
                <div class="info-item">
                    <span>Mobile</span>
                    <strong>{{ $customer->mobile ?? '—' }}</strong>
                </div>
                <div class="info-item">
                    <span>Company</span>
                    <strong>{{ $customer->company_name ?? '—' }}</strong>
                </div>
            </div>
        </div>
    </div>
</section>
@endif

{{-- Old Order --}}
<section class="common-table-section">
    <div class="common-table-card partner-request">
        <div class="company-info-header">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="shopping-cart"></i>
                </span>
                <h3 style="padding-right: 10px;">Old Order Details </h3>
            </div>
            @if(!empty($oldOrder?->id))
                <a href="{{ url('superadmin/orders-details/' . $oldOrder->id) }}" class="view-all" target="_blank" rel="noopener">
                     {{ $oldOrder->order_no ?? $oldOrder->id }}
                </a>
            @endif
        </div>

        @if(empty($oldOrder))
            <div class="company-info-section">
                <p class="credit-info">No linked old order found on this request.</p>
            </div>
        @else
            <div class="company-info-section">
                <h4>Order Summary</h4>
                <div class="company-info-grid">
                    <div class="info-item">
                        <span>Order No</span>
                        <strong>{{ $oldOrder->order_no ?? $oldOrder->id }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Status</span>
                        <strong class="text-capitalize">{{ $oldOrder->status ?? '—' }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Category</span>
                        <strong class="text-capitalize">{{ $oldOrder->order_category ?? '—' }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Domain</span>
                        <strong>{{ $oldOrder->domain_name ?? '—' }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Plan</span>
                        <strong>{{ $currentPlan->name ?? ($oldOrder->plan_name ?? '—') }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Amount</span>
                        <strong>₹{{ number_format((float) ($oldOrder->total_amount ?? $oldOrder->subtotal ?? 0), 2) }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Subscription Start</span>
                        <strong>{{ optional($oldOrder->subscription_start_date)->format('d M, Y') ?? ($oldOrder->subscription_start_date ?? '—') }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Subscription End</span>
                        <strong>{{ optional($oldOrder->subscription_end_date)->format('d M, Y') ?? ($oldOrder->subscription_end_date ?? '—') }}</strong>
                    </div>
                </div>
            </div>

            <div class="company-info-section">
                <h4>Order Line Items</h4>
                <div class="order-history-table">
                    <div class="subscription-list">
                        @forelse($orderItems as $idx => $item)
                            @php
                                $isSource = (int) ($pr->order_sub_id ?? 0) === (int) $item->id;
                            @endphp
                            <div class="subscription-card table-row" @if($isSource) style="border-color:#F5C451;" @endif>
                                <div class="sub-left">
                                    <div class="sub-content">
                                        <h4>{{ $item->plan->name ?? ($item->plan_name ?? '—') }}</h4>
                                        <p class="price">
                                            ₹{{ number_format((float) ($item->unit_price ?? $item->price ?? 0), 2) }}
                                            <span>Unit</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="sub-right">
                                    <span class="status {{ $isSource ? 'pending' : 'active' }}">
                                        {{ $isSource ? 'Source line' : ('#' . ($idx + 1)) }}
                                    </span>
                                </div>
                                <div class="sub-meta">
                                    <span><i data-lucide="users"></i> {{ $item->licenses ?? $item->quantity ?? 1 }} Licenses</span>
                                    <span><i data-lucide="wallet"></i> ₹{{ number_format((float) ($item->total_amount ?? $item->grand_total ?? $item->amount ?? 0), 2) }}</span>
                                    <span><i data-lucide="layers-3"></i> {{ $item->subscription_id ?? '—' }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="credit-info p-3">No order line items found.</p>
                        @endforelse
                    </div>
                </div>
                @if((int) ($pr->order_sub_id ?? 0) > 0)
                    <p class="credit-info" style="margin-top:10px;">Highlighted row is the source line (`order_sub_id` = {{ $pr->order_sub_id }}).</p>
                @endif
            </div>
        @endif
    </div>
</section>

{{-- Cart --}}
<section class="common-table-section">
    <div class="common-table-card partner-request">
        <div class="company-info-header">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="package"></i>
                </span>
                <h3>Request Cart Details</h3>
            </div>
        </div>

        @if(empty($cart))
            <div class="company-info-section">
                <p class="credit-info">No cart linked to this request.</p>
            </div>
        @else
            <div class="company-info-section">
                <h4>Cart Summary</h4>
                <div class="company-info-grid">
                    <div class="info-item">
                        <span>Cart ID</span>
                        <strong>#{{ $cart->id }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Cart Type</span>
                        <strong class="text-capitalize">{{ $cart->type ?? ($pr->request_type ?? '—') }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Cart Status</span>
                        <strong class="text-capitalize">{{ $cart->status ?? '—' }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Domain</span>
                        <strong>{{ $cart->domain_name ?? ($oldOrder->domain_name ?? '—') }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Discount</span>
                        <strong>₹{{ number_format((float) ($cart->discount_amount ?? 0), 2) }}</strong>
                    </div>
                    <div class="info-item">
                        <span>GST</span>
                        <strong>₹{{ number_format((float) ($cart->gst_amount ?? 0), 2) }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Grand Total</span>
                        <strong>₹{{ number_format((float) ($cart->grand_total ?? 0), 2) }}</strong>
                    </div>
                    <div class="info-item">
                        <span>Coupon</span>
                        <strong>{{ $cart->coupen ?? $cart->coupon ?? '—' }}</strong>
                    </div>
                </div>
            </div>

            <div class="company-info-section">
                <h4>Requested Cart Items</h4>
                <div class="order-history-table">
                    <div class="subscription-list">
                        @forelse($cartItems as $idx => $item)
                            <div class="subscription-card table-row">
                                <div class="sub-left">
                                    <div class="sub-content">
                                        <h4>{{ $item->plan->name ?? '—' }}</h4>
                                        <p class="price">
                                            ₹{{ number_format((float) ($item->unit_price ?? 0), 2) }}
                                            <span>Unit</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="sub-right">
                                    <span class="status active">#{{ $idx + 1 }}</span>
                                </div>
                                <div class="sub-meta">
                                    <span><i data-lucide="users"></i> {{ $item->licenses ?? 1 }} Licenses</span>
                                    <span><i data-lucide="wallet"></i> ₹{{ number_format((float) ($item->grand_total ?? 0), 2) }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="credit-info p-3">No cart items found.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </div>
</section>

@if(!$isPending)
    <section class="common-table-section">
        <div class="common-table-card p-16" style="text-align:center;">
            <p class="credit-info mb-0">This request has already been processed.</p>
            <p style="margin-top:8px;">
                Status: <span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span>
            </p>
        </div>
    </section>
@endif

@if($isPending)
    <div class="credit-modal" id="approvePurchaseModal" aria-hidden="true">
        <div class="credit-modal-box approve-credit-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2>Approve Purchase Request</h2>
            <p class="credit-info">Approving will proceed with the order / upgrade. Optional notes can be shared with the partner.</p>
            <form method="post" action="{{ route('superadmin.purchase_requests.approve', $pr->id) }}">
                @csrf
                <div class="form-group">
                    <label for="approve_admin_notes">Admin Notes <span style="font-weight:400;color:#9BA6B7;">(optional)</span></label>
                    <textarea id="approve_admin_notes" name="admin_notes" rows="4"
                              placeholder="Enter notes to share with the partner..."></textarea>
                </div>
                <div class="text-center">
                    <button type="submit" class="submit-btn">Approve Request</button>
                </div>
            </form>
        </div>
    </div>

    <div class="credit-modal" id="rejectPurchaseModal" aria-hidden="true">
        <div class="credit-modal-box reject-credit-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2>Reject Purchase Request</h2>
            <p class="credit-info">Explain why this request is being rejected. The note will be recorded.</p>
            <form method="post" action="{{ route('superadmin.purchase_requests.reject', $pr->id) }}">
                @csrf
                <div class="form-group">
                    <label for="reject_admin_notes">Rejection Reason / Admin Notes</label>
                    <textarea id="reject_admin_notes" name="admin_notes" rows="4"
                              placeholder="Explain the reason for rejection..."></textarea>
                </div>
                <div class="text-center">
                    <button type="submit" class="submit-btn">Reject Request</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    if (window.lucide) {
        lucide.createIcons();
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
        var modal = el.classList.contains('credit-modal') ? el : el.closest('.credit-modal');
        if (modal) {
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
        }
    }

    document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openModal(this.getAttribute('data-open-modal'));
        });
    });
    document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(this);
        });
    });
    document.querySelectorAll('.credit-modal').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal(modal);
        });
    });
})();
</script>
@endpush
