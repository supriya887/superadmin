@extends('superadmin.layouts.app')

@section('content')
@php
    $custName = $order->customer_company_name ?: ($order->customer_name ?? '—');
    $custInitial = strtoupper(substr(trim((string) $custName), 0, 1)) ?: 'C';
    $partnerName = $order->partner_company_name ?? $order->partner_name ?? '—';
    $partnerInitial = strtoupper(substr(trim((string) $partnerName), 0, 1)) ?: 'P';
    $orderNoDisplay = trim((string) ($order->order_no ?? '')) !== ''
        ? (string) $order->order_no
        : ('ORD' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT));
    $enrollmentLabel = $enrollmentType ?? 'New Service';
    $einvoice = $einvoice ?? [];
    $statusClass = $detailStatusOk ? 'approved' : ($detailStatusRejected ? 'inactive' : 'pending');
    $paymentStatusLabel = $detailStatusOk ? 'Paid' : $detailStatusLabel;
    $txnId = trim((string) ($order->transaction_id ?? $order->payment_txn_id ?? $order->txn_id ?? ''));
    if ($txnId === '') {
        $txnId = 'TXN' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
    }
@endphp

<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.orders.index') }}">{{ $orderTypeLabel ?? 'Orders' }}</a>
                <span>/</span>
                <span>Order</span>
            </p>
        </div>
        <h2>Order Detail</h2>
    </div>

    <div class="back">
        <div class="approval-btn">
            @if (!empty($fromRefunds))
                @if (!empty($refundCanRetry) && !empty($refundRecordId))
                    <form action="{{ route('superadmin.refunds.retry', $refundRecordId) }}" method="POST"
                          onsubmit="return confirm('Retry Razorpay refund?');" style="display:inline;">
                        @csrf
                        <button type="submit" class="approved" style="border:0;cursor:pointer;">Retry</button>
                    </form>
                @elseif (!empty($refundCanProcess))
                    <form action="{{ route('superadmin.refunds.store') }}" method="POST"
                          onsubmit="return confirm('Process Razorpay refund?');" style="display:inline;">
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                        @if(!empty($refundRazorpayPaymentId))
                            <input type="hidden" name="razorpay_payment_id" value="{{ $refundRazorpayPaymentId }}">
                        @endif
                        <input type="hidden" name="reason" value="Order cancelled after payment">
                        <button type="submit" class="approved" style="border:0;cursor:pointer;">Refund</button>
                    </form>
                @endif
            @else
                @if ($canActivate)
                    <a href="javascript:void(0)"
                       class="approved js-detail-order-action"
                       data-action="active"
                       @if(!empty($isDomainSelectable)) style="opacity:0.6;pointer-events:auto;" title="Please confirm domain before activating" @endif>
                        Approve
                    </a>
                    @if(!empty($isDomainSelectable))
                        <span class="badge pending small" id="domainWarnBadge">Confirm domain required</span>
                    @endif
                @endif

                @if ($orderCanBeCancelled)
                    <a href="javascript:void(0)" class="inactive js-detail-order-action" data-action="cancel">
                        Reject
                    </a>
                @endif
            @endif
        </div>

        <a href="{{ !empty($fromRefunds) ? route('superadmin.refunds.index') : route('superadmin.orders.index') }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show mb-3">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show mb-3">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if ($detailRejectionReason !== '')
    <div class="alert alert-danger py-2 px-3 mb-3 small">
        <strong>Cancellation reason:</strong> <span>{{ $detailRejectionReason }}</span>
    </div>
@endif

<div class="customer-dashboard">
    <div class="order-dashboard-grid">

        <!-- LEFT CONTENT -->
        <main class="customer-content">

            @if ($isB2bOrder)
            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="users-round"></i>
                            Partner Information
                        </h3>
                        <span class="approve-btn">Active</span>
                    </div>

                    <div class="order-flex">
                        <div class="customer">
                            <div class="avatar purple">{{ $partnerInitial }}</div>
                            <div class="partner-info">
                                <div class="partner-head">
                                    <h5>{{ $partnerName }}</h5>
                                </div>
                                <div class="partner-meta">
                                    <span class="partner-id">
                                        Partners ID : {{ $order->partner_code ?? $order->partner_id ?? '—' }}
                                    </span>
                                    @if(!empty($order->partner_contact_name) && $order->partner_contact_name !== '-')
                                    <span class="partner-user">
                                        <i data-lucide="user"></i>
                                        {{ $order->partner_contact_name }}
                                    </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="partner-contact">
                            <div class="contact-item">
                                <label>Email</label>
                                <p>{{ $order->partner_email ?? '—' }}</p>
                            </div>
                            <div class="contact-item">
                                <label>Contact No.</label>
                                <p>{{ $order->partner_mobile ?? '—' }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            @endif

            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="circle-user"></i>
                            Customer Information
                        </h3>
                        <span class="approve-btn {{ $statusClass }}">{{ $detailStatusLabel }}</span>
                    </div>

                    <div class="customer">
                        <div class="avatar blue">{{ $custInitial }}</div>
                        <div>
                            <h5>{{ $custName }}</h5>
                            <div class="order-id">
                                <span>Customer Id : {{ str_pad((string) ($order->user_id ?? 0), 5, '0', STR_PAD_LEFT) }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="order-info-list">
                        <div class="info-item">
                            <label>Full Name</label>
                            <p>{{ $order->customer_name ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>Email</label>
                            <p>{{ $order->customer_email ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>Contact No.</label>
                            <p>{{ $order->customer_mobile ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>GSTIN</label>
                            <p>{{ $order->customer_gstin ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>PAN No.</label>
                            <p>{{ $order->customer_pan ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>Create On</label>
                            <p>{{ !empty($order->created_at) ? \Carbon\Carbon::parse($order->created_at)->format('d M Y') : '—' }}</p>
                        </div>
                        <div class="info-item address-item">
                            <label>Address</label>
                            <p>{{ $order->customer_billing_address ?? '—' }}</p>
                        </div>
                    </div>
                </div>
            </section>

            @if(!empty($isDomainSelectable))
            <section class="common-table-section" id="domainSelectionCard">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="globe"></i>
                            Confirm Domain
                        </h3>
                        <span class="badge pending">Action Required</span>
                    </div>
                    <div id="domainContainer">
                        <form id="updateDomainForm" action="{{ url('/superadmin/orders/' . $order->id . '/update-domain') }}" method="POST">
                            @csrf
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <select name="selected_domain" id="selectedDomainInput" class="form-select form-select-sm" style="max-width: 320px;" required>
                                    <option value="" disabled selected>Select Confirm Domain</option>
                                    @foreach($domainOptions as $domain)
                                        <option value="{{ $domain }}">{{ $domain }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" name="domain_suggestions_json" value="{{ json_encode($domainOptions) }}">
                                <button type="submit" id="btnConfirmDomain" class="btn btn-sm btn-primary">Confirm Domain</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
            @endif

            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="layers-3"></i>
                            Subscription Details
                        </h3>
                        <span class="approve-btn {{ $statusClass }}">{{ $detailStatusLabel }}</span>
                    </div>

                    <div class="subscription-list">
                        @forelse ($invoiceItems as $item)
                        <div class="subscription-card">
                            <div class="sub-left">
                                <div class="sub-icon">
                                    <img src="{{ asset('superadmin/new/images/logo.png') }}"
                                         alt="Plan"
                                         onerror="this.onerror=null;this.src='{{ asset('home/images/favicon/favicon-32.png') }}';">
                                </div>
                                <div class="sub-content">
                                    <h4>{{ $item['name'] ?? ($order->resolved_plan_name ?? $order->plan_name ?? '—') }}</h4>
                                    <p class="price">
                                        ₹{{ number_format((float) ($item['unit_price'] ?? 0), 0) }}
                                        <span>{{ !empty($item['description']) ? $item['description'] : 'Per User / Per Year' }}</span>
                                    </p>
                                </div>
                            </div>

                            <div class="sub-right">
                                <span class="sub-code">
                                    {{ $item['subscription_id'] ?? ('SUB' . str_pad((string) ($order->id ?? 0), 5, '0', STR_PAD_LEFT)) }}
                                </span>
                            </div>

                            <div class="sub-meta">
                                <span>
                                    <i data-lucide="globe"></i>
                                    <span class="js-confirmed-domain-text">{{ $confirmedDomain && $confirmedDomain !== '-' ? $confirmedDomain : '—' }}</span>
                                </span>
                                <span>
                                    <i data-lucide="users"></i>
                                    {{ (int) ($item['quantity'] ?? 1) }} Users
                                </span>
                                <span>
                                    <i data-lucide="refresh-cw"></i>
                                    {{ !empty($order->updated_at) ? \Carbon\Carbon::parse($order->updated_at)->format('d M Y') : '—' }}
                                </span>
                            </div>

                            <!-- <div class="sub-amount">
                                ₹{{ number_format((float) ($item['total'] ?? 0), 2) }}
                            </div> -->
                        </div>
                        @empty
                        <div class="text-center text-muted py-4">No line items found for this order.</div>
                        @endforelse
                    </div>

                    <div class="payment-total">
                        <span>Total Amount</span>
                        <strong>₹{{ number_format((float) ($orderPricing['grand_total'] ?? 0), 2) }}</strong>
                    </div>
                </div>
            </section>

            @if (!empty($creditNote))
            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="file-minus"></i>
                            Credit Note
                        </h3>
                        @if (!empty($creditNote['credit_note_link']))
                            <a href="{{ $creditNote['credit_note_link'] }}" target="_blank" rel="noopener" class="invoice-link">
                                <i data-lucide="arrow-up-right"></i>
                                View Credit Note
                            </a>
                        @endif
                    </div>

                    <div class="order-info-list">
                        <div class="info-item">
                            <label>CN No</label>
                            <p>{{ $creditNote['credit_note_no'] ?? '—' }}</p>
                        </div>
                        <div class="info-item">
                            <label>Amount</label>
                            <p>₹{{ number_format((float) ($creditNote['credit_note_amount'] ?? 0), 2) }}</p>
                        </div>
                        <div class="info-item">
                            <label>Status</label>
                            <p>{{ $cnStatusLabel }}</p>
                        </div>
                    </div>
                </div>
            </section>
            @endif

        </main>

        <!-- RIGHT SIDEBAR -->
        <aside class="customer-info">

            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="box"></i>
                            Order Summary
                        </h3>
                        @if ($isB2bOrder && !empty($poPdfUrl))
                            <a href="{{ $poPdfUrl }}" target="_blank" rel="noopener" class="invoice-link">
                                <i data-lucide="arrow-up-right"></i>
                                PO
                            </a>
                        @endif
                    </div>

                    <div class="summary-list">
                        <div>
                            <label>Order ID</label>
                            <strong>{{ $orderNoDisplay }}</strong>
                        </div>
                        <div>
                            <label>Enrollment Type</label>
                            <strong>{{ $enrollmentLabel }}</strong>
                        </div>
                        <div>
                            <label>Transaction Date</label>
                            <strong>{{ !empty($order->created_at) ? \Carbon\Carbon::parse($order->created_at)->format('d M Y') : '—' }}</strong>
                        </div>
                        <div>
                            <label>Payment Status</label>
                            <strong>{{ $paymentStatusLabel }}</strong>
                        </div>
                        <div>
                            <label>Amount Paid</label>
                            <strong>₹{{ number_format((float) ($orderPricing['grand_total'] ?? 0), 2) }}</strong>
                        </div>
                        <div>
                            <label>Transaction ID</label>
                            <strong>{{ $txnId }}</strong>
                        </div>
                    </div>
                </div>
            </section>

            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="receipt"></i>
                            Payment Breakdown
                        </h3>
                    </div>

                    <div class="summary-list">
                        <div>
                            <span>Service Amount</span>
                            <strong>₹{{ number_format((float) ($orderPricing['subtotal'] ?? 0), 2) }}</strong>
                        </div>

                        @if(!empty($orderPricing['cgst']))
                        <div>
                            <span>CGST (9%)</span>
                            <strong>₹{{ number_format((float) $orderPricing['cgst'], 2) }}</strong>
                        </div>
                        @endif

                        @if(!empty($orderPricing['sgst']))
                        <div>
                            <span>SGST (9%)</span>
                            <strong>₹{{ number_format((float) $orderPricing['sgst'], 2) }}</strong>
                        </div>
                        @endif

                        @if(!empty($orderPricing['igst']))
                        <div>
                            <span>IGST (18%)</span>
                            <strong>₹{{ number_format((float) $orderPricing['igst'], 2) }}</strong>
                        </div>
                        @endif

                        @if(
                            empty($orderPricing['cgst'])
                            && empty($orderPricing['sgst'])
                            && empty($orderPricing['igst'])
                            && !empty($orderPricing['gst_amount'])
                        )
                        <div>
                            <span>GST</span>
                            <strong>₹{{ number_format((float) $orderPricing['gst_amount'], 2) }}</strong>
                        </div>
                        @endif

                        @if(!empty($orderPricing['discount_amount']))
                        <div>
                            <span>Discount</span>
                            <strong>- ₹{{ number_format((float) $orderPricing['discount_amount'], 2) }}</strong>
                        </div>
                        @endif
                    </div>

                    <div class="payment-total">
                        <span>Total Amount</span>
                        <strong>₹{{ number_format((float) ($orderPricing['grand_total'] ?? 0), 2) }}</strong>
                    </div>
                </div>
            </section>

            {{-- Tally GST Invoice Block --}}
            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="receipt"></i>
                            Tally GST Invoice
                        </h3>
                        @if (!empty($tallyInvoice['pdf_url']))
                            <a href="{{ $tallyInvoice['pdf_url'] }}" target="_blank" class="invoice-link">
                                <i data-lucide="download"></i>
                                View / Download GST Invoice PDF
                            </a>
                        @else
                            <span class="badge bg-light text-muted">Pending</span>
                        @endif
                    </div>

                    <div class="summary-list">
                        <div>
                            <span>Invoice No:</span>
                            <strong>{{ $tallyInvoice['invoice_no'] ?? '—' }}</strong>
                        </div>
                        <div>
                            <span>Invoice Date:</span>
                            <strong>{{ !empty($tallyInvoice['invoice_date']) ? \Carbon\Carbon::parse($tallyInvoice['invoice_date'])->format('d M Y') : '—' }}</strong>
                        </div>
                        @if (!empty($tallyInvoice['irn']))
                        <div>
                            <span>IRN:</span>
                            <strong style="word-break:break-all;">{{ $tallyInvoice['irn'] }}</strong>
                        </div>
                        @endif
                        <div>
                            <span>Sync Status:</span>
                            <strong>
                                @if (!empty($tallyInvoice['sync_status']))
                                    <span class="badge {{ strtolower($tallyInvoice['sync_status']) === 'synced' ? 'bg-success' : 'bg-warning text-dark' }}">
                                        {{ ucfirst($tallyInvoice['sync_status']) }}
                                    </span>
                                @else
                                    <span class="badge bg-light text-muted">Pending</span>
                                @endif
                            </strong>
                        </div>
                    </div>
                </div>
            </section>

            <section class="common-table-section">
                <div class="common-table-card p-16">
                    <div class="card-header">
                        <h3>
                            <i data-lucide="file-text"></i>
                            Invoice &amp; E-Invoice Details
                        </h3>
                        @if ($detailStatusOk && !empty($invoiceUrl))
                            <a href="{{ $invoiceUrl }}" target="_blank" class="invoice-link">
                                <i data-lucide="download"></i>
                                Invoice
                            </a>
                        @else
                            <a href="javascript:void(0)" class="invoice-link" style="opacity:.5;pointer-events:none;">
                                <i data-lucide="download"></i>
                                Invoice
                            </a>
                        @endif
                    </div>

                    @php
                        $approvalDate = $order->aadhar_verified_at
                            ?? ($detailStatusOk ? ($order->updated_at ?? $order->created_at) : null);
                    @endphp

                    <div class="summary-list" id="invoiceSummaryList">
                        <div class="transaction-tabs" id="invoiceDetailTabs">
                            <div class="tab-indicator"></div>
                            <button type="button" class="tab-btn active" data-filter="PO">PO</button>
                            <button type="button" class="tab-btn" data-filter="E-Invoice">E-Invoice</button>
                        </div>

                        {{-- PO fields (direct children of summary-list, same as local order-details.php) --}}
                        <div data-invoice-pane="PO">
                            <span>PO Number:</span>
                            <strong>{{ $order->po_number ?? '—' }}</strong>
                        </div>
                        <div data-invoice-pane="PO">
                            <span>PO Date:</span>
                            <strong>{{ !empty($order->po_date) ? \Carbon\Carbon::parse($order->po_date)->format('d M Y') : '—' }}</strong>
                        </div>
                        <div data-invoice-pane="PO">
                            <span>PO Amount:</span>
                            <strong>₹{{ number_format((float) ($order->po_amount ?? $orderPricing['grand_total'] ?? 0), 2) }}</strong>
                        </div>
                        <div data-invoice-pane="PO">
                            <span>Approval Date:</span>
                            <strong>{{ !empty($approvalDate) ? \Carbon\Carbon::parse($approvalDate)->format('d M Y') : '—' }}</strong>
                        </div>

                        {{-- E-Invoice fields --}}
                        <div data-invoice-pane="E-Invoice" style="display:none;">
                            <span>IRN:</span>
                            <strong>{{ !empty($einvoice['irn']) ? $einvoice['irn'] : '—' }}</strong>
                        </div>
                        <div data-invoice-pane="E-Invoice" style="display:none;">
                            <span>Ack No:</span>
                            <strong>{{ !empty($einvoice['ack_no']) ? $einvoice['ack_no'] : '—' }}</strong>
                        </div>
                        <div data-invoice-pane="E-Invoice" style="display:none;">
                            <span>Ack Date:</span>
                            <strong>{{ !empty($einvoice['ack_date']) ? $einvoice['ack_date'] : '—' }}</strong>
                        </div>
                        <div data-invoice-pane="E-Invoice" style="display:none;">
                            <span>Status:</span>
                            <strong>
                                @if (!empty($einvoice['is_cancelled']))
                                    Cancelled
                                @elseif (!empty($einvoice['irn']))
                                    Generated
                                @else
                                    Pending
                                @endif
                            </strong>
                        </div>
                    </div>
                </div>
            </section>
        </aside>
    </div>

    @if ($detailStatusOk && !empty($orderCancellationBlockReason))
        <div class="common-table-section" style="margin-top: 8px;">
            <span class="badge success">{{ $orderCancellationBlockReason }}</span>
        </div>
    @endif
</div>

<div class="credit-modal" id="detailActionConfirmModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="detailConfirmTitle">Confirm Action</h2>
        <p class="credit-info" id="detailConfirmMessage">Are you sure?</p>
        <div id="cancelReasonWrapper" class="form-group" style="display:none;">
            <label for="cancellation_reason">Cancellation Reason (Optional)</label>
            <textarea id="cancellation_reason" rows="3" placeholder="Enter reason for cancellation..."></textarea>
        </div>
        <div class="text-center" style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
            <button type="button" class="submit-btn" data-modal-close style="background:#eef2f7;color:#374151;">Close</button>
            <button type="button" class="submit-btn" id="detailConfirmActionBtn">Proceed</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    if (window.lucide) {
        lucide.createIcons();
    }

    function moveInvoiceTabIndicator() {
        var $wrap = $('#invoiceDetailTabs');
        var $active = $wrap.find('.tab-btn.active');
        var $indicator = $wrap.find('.tab-indicator');
        if (!$active.length || !$indicator.length) return;
        $indicator.css({
            width: $active.outerWidth() + 'px',
            transform: 'translateX(' + ($active.position().left) + 'px)'
        });
    }

    function showInvoicePane(filter) {
        var key = String(filter || 'PO').trim();
        $('#invoiceSummaryList [data-invoice-pane]').each(function() {
            var pane = String($(this).data('invoice-pane') || '').trim();
            $(this).toggle(pane === key);
        });
        moveInvoiceTabIndicator();
        if (window.lucide) lucide.createIcons();
    }

    moveInvoiceTabIndicator();
    $(window).on('resize', moveInvoiceTabIndicator);

    $(document).on('click', '#invoiceDetailTabs .tab-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $('#invoiceDetailTabs .tab-btn').removeClass('active');
        $(this).addClass('active');
        showInvoicePane($(this).data('filter'));
    });

    showInvoicePane('PO');

    var actionUrl = @json($orderActionUrl);
    var csrfToken = $('meta[name="csrf-token"]').attr('content') || @json(csrf_token());
    var pendingAction = null;
    var isProcessing = false;
    var isDomainSelectable = @json(!empty($isDomainSelectable));

    function notify(type, msg) {
        if (typeof alertify !== 'undefined') {
            if (type === 'success') alertify.success(msg);
            else if (type === 'error') alertify.error(msg);
            else alertify.message(msg);
            return;
        }
        if (typeof toastr !== 'undefined') {
            toastr[type] ? toastr[type](msg) : toastr.info(msg);
            return;
        }
        alert(msg);
    }

    $(document).on('click', '.js-detail-order-action', function(e) {
        e.preventDefault();
        if (isProcessing) return;

        pendingAction = String($(this).data('action') || '').toLowerCase();

        if (pendingAction === 'active' && isDomainSelectable) {
            notify('error', 'Please select and confirm a domain first before activating this order.');
            return;
        }

        $('#cancellation_reason').val('');

        if (pendingAction === 'active') {
            $('#detailConfirmTitle').text('Approve Order');
            $('#detailConfirmMessage').text('Are you sure you want to approve / activate this order?');
            $('#cancelReasonWrapper').hide();
            $('#detailConfirmActionBtn').text('Yes, Approve');
        } else if (pendingAction === 'cancel') {
            $('#detailConfirmTitle').text('Reject Order');
            $('#detailConfirmMessage').text('Are you sure you want to reject / cancel this order? This action cannot be reversed.');
            $('#cancelReasonWrapper').show();
            $('#detailConfirmActionBtn').text('Yes, Reject');
        } else {
            return;
        }

        $('#detailActionConfirmModal').addClass('active');
    });

    $('#detailConfirmActionBtn').on('click', function() {
        if (!pendingAction || isProcessing) return;
        isProcessing = true;
        var $btn = $(this);
        var originalText = $btn.text();
        $btn.prop('disabled', true).text('Processing...');

        var payload = {
            _token: csrfToken,
            action: pendingAction
        };

        if (pendingAction === 'cancel') {
            payload.reason = $.trim($('#cancellation_reason').val());
        }

        $.ajax({
            url: actionUrl,
            type: 'POST',
            dataType: 'json',
            data: payload,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).done(function(res) {
            $('#detailActionConfirmModal').removeClass('active');
            if (res && (res.success || res.status === 'success')) {
                notify('success', res.message || 'Order updated successfully');
                setTimeout(function() {
                    window.location.reload();
                }, 500);
                return;
            }
            notify('error', (res && res.message) ? res.message : 'Action failed');
        }).fail(function(xhr) {
            $('#detailActionConfirmModal').removeClass('active');
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Action failed. Please try again.';
            notify('error', msg);
        }).always(function() {
            isProcessing = false;
            pendingAction = null;
            $btn.prop('disabled', false).text(originalText);
        });
    });

    $(document).on('submit', '#updateDomainForm', function(e) {
        e.preventDefault();

        var $form = $(this);
        var $submitBtn = $('#btnConfirmDomain');
        var selectedDomain = $('#selectedDomainInput').val();

        if (!selectedDomain) {
            notify('error', 'Please select a domain to confirm.');
            return;
        }

        $submitBtn.prop('disabled', true).text('Saving...');

        $.ajax({
            url: $form.attr('action'),
            type: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).done(function(res) {
            if (res && res.success) {
                var finalDomain = res.domain || selectedDomain;
                notify('success', res.message || 'Domain updated successfully.');

                $('#domainSelectionCard').fadeOut(200);
                $('.js-confirmed-domain-text').text(finalDomain);
                isDomainSelectable = false;

                var $activeBtn = $('.js-detail-order-action[data-action="active"]');
                $activeBtn.css('opacity', '1').removeAttr('title');
                $('#domainWarnBadge').remove();
            } else {
                notify('error', (res && res.message) ? res.message : 'Failed to update domain.');
                $submitBtn.prop('disabled', false).text('Confirm Domain');
            }
        }).fail(function(xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Server error occurred.';
            notify('error', msg);
            $submitBtn.prop('disabled', false).text('Confirm Domain');
        });
    });
});
</script>
@endpush
