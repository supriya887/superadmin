@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
@php
$tab = $tab ?? 'all';
$status = $status ?? null;
$searchQuery = request('search');
$avatarClasses = ['blue', 'purple', 'teal', 'yellow', 'red'];
$isEmail = $tab === 'email';
$isDiscount = $tab === 'discount';
$discountPage = !empty($discountPage) || request()->routeIs('crm.discount-approval');
$headerClass = $isEmail ? 'es-quo-header' : 'crm-quo-header';
$titleClass = $isEmail ? 'es-quo-title' : 'crm-quo-title';
$tableClass = $isEmail ? 'es-quo-table' : 'crm-quo-table';
$rowClass = $isEmail ? 'es-quo-row' : 'crm-quo-row';
$dateType = request('date_type');
$dateFrom = request('from');
$dateTo = request('to');
$filtersOpen =
request()->has('filter_open') || ($status && $status !== 'all') || $dateType || $dateFrom || $dateTo;
$listRoute = $discountPage ? 'crm.discount-approval' : 'crm.quotations';
$listParams = $discountPage ? [] : array_filter(['tab' => $tab !== 'all' ? $tab : null]);
$canDecideDiscount = $discountPage
    && \App\Support\CrmPermissions::canApproveDiscount(auth('crm')->user());
@endphp

@if ($discountPage || $isDiscount)
<style>
.discount-decide-form { display: inline-flex; margin: 0 4px 0 0; }
.discount-approve-btn,
.discount-reject-btn {
    padding: 6px 12px;
    font-size: 12px;
    line-height: 1.2;
    min-height: 0;
    cursor: pointer;
}
.discount-approve-btn { background: #0fa968; border-color: #0fa968; color: #fff; }
.discount-reject-btn {
    background: #f45179;
    border-color: #f45179;
    color: #fff;
}
.discount-reject-btn:hover { background: #df3d65; border-color: #df3d65; color: #fff; }
.crm-quo-row .actions { display: flex; align-items: center; flex-wrap: wrap; gap: 4px; }
.discount-reason-cell { min-width: 180px; max-width: 320px; }
.discount-reason-box {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    margin-top: 8px;
    padding: 10px 12px;
    border-radius: 8px;
    border: 1px solid #fecdd3;
    background: #fff1f2;
    text-align: left;
}
.discount-reason-box--column { margin-top: 0; width: 100%; }
.discount-reason-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #be123c;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.02em;
    text-transform: uppercase;
}
.discount-reason-label i,
.discount-reason-label svg {
    width: 13px;
    height: 13px;
    stroke-width: 2;
}
.discount-reason-text {
    margin: 0;
    color: #4b5563;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.45;
    white-space: pre-wrap;
    word-break: break-word;
}
.discount-reason-empty {
    margin: 0;
    color: #9ca3af;
    font-size: 13px;
}
#rejectDiscountModal .reject-discount-hint {
    margin: 0 0 8px;
    color: #6b7280;
    font-size: 13px;
    line-height: 1.45;
}
#rejectDiscountModal .reject-discount-meta {
    margin: 0 0 18px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    color: #374151;
    font-size: 13px;
}
#rejectDiscountModal .reject-discount-meta strong { color: #111827; }
#rejectDiscountModal textarea {
    min-height: 120px;
    resize: vertical;
}
#rejectDiscountModal .reject-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 18px;
}
#rejectDiscountModal .reject-actions .back-btn,
#rejectDiscountModal .reject-actions .discount-reject-btn {
    min-width: 110px;
}
</style>
@endif

<div class="page-header">
    <div class="">
        <div class="breadcrumb welcome-text">
            <p><a href="{{ route('crm.dashboard') }}">Dashboard</a><span>/</span> </p>
        </div>
        <h2>{{ $discountPage ? 'Discount Approval' : 'Quotations' }}</h2>
    </div>
    @if (!$discountPage)
    <div class="crm-actions">
        <a href="{{ route('crm.quotations.create') }}" class="crm-action-btn active">
            <i data-lucide="file-plus-corner"></i>
            <span>Add Quotations</span>
        </a>
    </div>
    @endif
</div>

@if (session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if ($errors->has('reason'))
<div class="alert alert-danger">{{ $errors->first('reason') }}</div>
@endif

<section class="common-table-section crm-quo-list{{ $isEmail ? ' crm-quo-email' : '' }}">

    @if (!$discountPage)
    <div class="crm-lead-tabs">
        <a href="{{ route('crm.quotations', array_filter(['search' => $searchQuery])) }}"
            class="{{ $tab === 'all' ? 'active' : '' }}">All </a>
        @if (\App\Support\CrmPermissions::canViewDiscountStatus(auth('crm')->user()))
        <a href="{{ route('crm.quotations', array_filter(['tab' => 'discount', 'search' => $searchQuery])) }}"
            class="{{ $isDiscount ? 'active' : '' }}">Discount Status</a>
        @endif
        <a href="{{ route('crm.quotations', array_filter(['tab' => 'email', 'search' => $searchQuery])) }}"
            class="{{ $isEmail ? 'active' : '' }}">Customer Status</a>
    </div>
    @endif

    <div class="common-table-card">

        <div class="common-table-header {{ $headerClass }}">
            <div class="{{ $titleClass }}">
                <p>
                    Showing <strong>{{ $quotations->firstItem() ?? 0 }} - {{ $quotations->lastItem() ?? 0 }}</strong>
                    from
                    <strong>{{ $quotations->total() }}</strong> {{ $discountPage ? 'Requests' : 'Customers' }}
                </p>
            </div>

            <form method="GET" action="{{ route($listRoute) }}" class="table-search">
                @if (!$discountPage && $tab !== 'all')
                <input type="hidden" name="tab" value="{{ $tab }}">
                @endif
                @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
                @endif
                @if ($dateType)
                <input type="hidden" name="date_type" value="{{ $dateType }}">
                @endif
                @if ($dateFrom)
                <input type="hidden" name="from" value="{{ $dateFrom }}">
                @endif
                @if ($dateTo)
                <input type="hidden" name="to" value="{{ $dateTo }}">
                @endif
                <input type="text" id="partnerSearch" name="search" value="{{ $searchQuery }}"
                    placeholder="{{ $discountPage ? 'Quotation / company / email / employee' : 'Search by Quotation' }}" autocomplete="off">
                <i data-lucide="search"></i>
            </form>
        </div>

        <form method="GET" action="{{ route($listRoute) }}"
            class="table-filter-wrap{{ $filtersOpen ? ' ' : '' }}" id="filterPanel">
            @if (!$discountPage && $tab !== 'all')
            <input type="hidden" name="tab" value="{{ $tab }}">
            @endif
            @if ($searchQuery)
            <input type="hidden" name="search" value="{{ $searchQuery }}">
            @endif
            <div class="filter-grid">

                <div class="filter-group">
                    <h6>Date Type :</h6>
                    <div class="filter-options">
                        <select name="date_type" onchange="this.form.submit()">
                            <option value="">Select</option>
                            <option value="created" {{ $dateType === 'created' ? 'selected' : '' }}>Created Date
                            </option>
                            <option value="sent" {{ $dateType === 'sent' ? 'selected' : '' }}>Shared Date</option>
                            <option value="follow_up" {{ $dateType === 'follow_up' ? 'selected' : '' }}>Follow Up Date
                            </option>
                        </select>
                    </div>
                </div>

                <div class="filter-group">
                    <h6>Date Range :</h6>
                    <div class="date-range">
                        <div class="date-input">
                            <input type="date" name="from" value="{{ $dateFrom }}"
                                onchange="this.form.submit()">
                            <i data-lucide="calendar"></i>
                        </div>
                        <div class="date-input">
                            <input type="date" name="to" value="{{ $dateTo }}"
                                onchange="this.form.submit()">
                            <i data-lucide="calendar"></i>
                        </div>
                    </div>
                </div>

                <div class="filter-group">
                    <h6>Status :</h6>
                    <div class="filter-options">
                        <select name="status" onchange="this.form.submit()">
                            @if (($tab ?? 'all') === 'discount')
                                <option value="all" {{ !$status || $status === 'all' ? 'selected' : '' }}>All Requests</option>
                                <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>Approved</option>
                                <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                            @else
                                <option value="" {{ !$status || $status === 'all' ? 'selected' : '' }}>Select</option>
                                <option value="not_shared" {{ in_array($status, ['not_shared', 'pending'], true) ? 'selected' : '' }}>Not shared</option>
                                <option value="shared" {{ $status === 'shared' ? 'selected' : '' }}>Shared</option>
                                <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>Approved</option>
                                <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                            @endif
                        </select>
                    </div>
                </div>

                <div class="filter-group filter-action-group">
                    <h6>&nbsp;</h6>
                </div>
            </div>
        </form>

        <div class="table-filter">
            <div class="border-line"></div>
            <button class="filter-btn{{ $filtersOpen ? ' is-open' : '' }}" id="toggleFilter" type="button">
                @if ($filtersOpen)
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12"
                    fill="none">
                    <path d="M9 3L3 9M3 3L9 9" stroke="white" stroke-width="1.5" stroke-linecap="round"
                        stroke-linejoin="round" />
                </svg>
                <span>Close</span>
                @else
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9"
                    fill="none">
                    <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5"
                        stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span>Filters</span>
                @endif
            </button>
            <a href="{{ route($listRoute, array_filter(array_merge($listParams, ['status' => $discountPage ? 'pending' : null, 'filter_open' => 1]))) }}"
                class="filter-btn" id="resetFilters" role="button">
                <i data-lucide="rotate-ccw" width="15" height="15"></i>
                <span>Reset</span>
            </a>
        </div>

        @if ($isDiscount)
        <div class="partner-tabs-wrap">
            <div class="partner-tabs">
                <button type="button" class="partner-tab {{ $status === 'pending' ? 'active' : '' }}"
                    onclick="window.location.href='{{ route($listRoute, array_filter(array_merge($listParams, ['tab' => $discountPage ? null : 'discount', 'status' => 'pending', 'search' => $searchQuery]))) }}'">
                    Pending Requests (<span class="tab-count">{{ $statusCounts['pending'] ?? 0 }}</span>)
                </button>
                <button type="button" class="partner-tab {{ $status === 'approved' ? 'active' : '' }}"
                    onclick="window.location.href='{{ route($listRoute, array_filter(array_merge($listParams, ['tab' => $discountPage ? null : 'discount', 'status' => 'approved', 'search' => $searchQuery]))) }}'">
                    Approved Requests (<span class="tab-count">{{ $statusCounts['approved'] ?? 0 }}</span>)
                </button>
                <button type="button" class="partner-tab {{ $status === 'rejected' ? 'active' : '' }}"
                    onclick="window.location.href='{{ route($listRoute, array_filter(array_merge($listParams, ['tab' => $discountPage ? null : 'discount', 'status' => 'rejected', 'search' => $searchQuery]))) }}'">
                    Rejected Requests (<span class="tab-count">{{ $statusCounts['rejected'] ?? 0 }}</span>)
                </button>
                <button type="button" class="partner-tab {{ $status === 'all' ? 'active' : '' }}"
                    onclick="window.location.href='{{ route($listRoute, array_filter(array_merge($listParams, ['tab' => $discountPage ? null : 'discount', 'status' => 'all', 'search' => $searchQuery]))) }}'">
                    All Requests (<span class="tab-count">{{ $statusCounts['all'] ?? 0 }}</span>)
                </button>
            </div>
        </div>
        @endif

        <table class="{{ $tableClass }}">
            <thead>
                <tr class="table-head">
                    <td class="order-id">Id</td>
                    <td class="order-id">Contact Information</td>
                    <td class="order-id">Plan</td>
                    {{-- <td class="order-id">Domain</td> --}}
                    <td class="status-col">Status</td>
                    @if ($discountPage)
                    <td class="order-id discount-reason-cell">Reason</td>
                    @endif
                    @if ($isEmail)
                    <td class="invoice">Invoice</td>
                    @endif
                    <td class="status-col">Assigned To</td>
                </tr>
            </thead>
            <tbody class="table-body">
                @forelse($quotations as $quotation)
                @php
                $color = $avatarClasses[$quotation->id % count($avatarClasses)];
                $initial = strtoupper(substr($quotation->company_name ?: 'Q', 0, 1));
                $assigned = $quotation->assigned_to ?: 'Unassigned';
                $assignedInitial = strtoupper(substr($assigned, 0, 1));
                $badge = strtolower($quotation->discount_status ?? 'pending');
                $rawCustomer = strtolower((string) ($quotation->quotation_status ?? ''));
                $rawInvoice = strtolower((string) ($quotation->invoice_status ?? ''));
                if (
                !in_array($rawCustomer, ['approved', 'rejected', 'shared'], true) &&
                in_array($rawInvoice, ['approved', 'rejected'], true)
                ) {
                $rawCustomer = $rawInvoice;
                $rawInvoice = 'not_sent';
                } elseif (
                !in_array($rawCustomer, ['approved', 'rejected'], true) &&
                ($quotation->sent_at || $rawCustomer === 'shared')
                ) {
                $rawCustomer = 'shared';
                }

                if ($rawCustomer === 'approved') {
                $customerBadge = 'approved';
                $customerStatusLabel = 'Approved';
                } elseif ($rawCustomer === 'rejected') {
                $customerBadge = 'rejected';
                $customerStatusLabel = 'Rejected';
                } elseif ($rawCustomer === 'shared') {
                $customerBadge = 'pending';
                $customerStatusLabel = 'Shared';
                } else {
                $customerBadge = 'pending';
                $customerStatusLabel = 'Not shared';
                }

                if ($rawCustomer === 'shared') {
                $invoiceBadge = '';
                $invoiceLabel = '—';
                } elseif ($rawCustomer !== 'approved') {
                $invoiceBadge = 'not-sent';
                $invoiceLabel = '—';
                } elseif ($rawInvoice === 'approved') {
                $invoiceBadge = 'approved';
                $invoiceLabel = 'Approved';
                } elseif ($rawInvoice === 'rejected') {
                $invoiceBadge = 'rejected';
                $invoiceLabel = 'Rejected';
                } elseif ($rawInvoice === 'sent') {
                $invoiceBadge = 'pending';
                $invoiceLabel = 'Sent';
                } else {
                $invoiceBadge = 'not-sent';
                $invoiceLabel = 'Not sent';
                }

                $rowStatus = $isDiscount ? $badge : $customerBadge;
                $rowStatusLabel = $isDiscount
                ? ucfirst($quotation->discount_status ?? 'Pending')
                : $customerStatusLabel;
                $plans = is_array($quotation->plans) ? $quotation->plans : [];
                $extraPlans = max(0, count($plans) - 1);
                $orderType = $quotation->order_type ?: 'new';
                $orderLabel = \App\Models\Quotation::DEAL_TYPES[$orderType] ?? 'New';
                $listTotal = round((float) $quotation->total_amount * 1.18, 2);
                $qtyWord = [
                    'license_addon' => 'Licences to add',
                    'renewal' => 'Licences to renew',
                    'upgrade' => 'Licences',
                    'partial_upgrade' => 'Licences to upgrade',
                    'downgrade' => 'Licences',
                ][$orderType] ?? 'Licenses';
                $quoteEmails = collect($quotation->sent_emails ?? [])
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values();
                $invoiceEmails = collect($quotation->invoice_sent_emails ?? [])
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values();
                @endphp
                <tr class="{{ $rowClass }} table-row"
                    data-href="{{ $isEmail ? route('crm.quotations.activity', $quotation) : route('crm.quotations.show', $quotation) }}" style="cursor:pointer;">
                    <td class="order-id" data-label="Id">
                        <span class="quotation-id">{{ $quotation->quotation_no }}</span>
                        {{-- @if (($quotation->version_total ?? 1) > 1)
                                @if ($quotation->is_latest_version)
                                    <span class="badge approved">Latest</span>
                                @else
                                    <span class="badge expired">Old</span>
                                @endif
                            @endif --}}
                    </td>
                    <td class="customer" data-label="Contact">
                        <div class="avatar {{ $color }}">{{ $initial }}</div>
                        <div>
                            <h5>{{ $quotation->company_name }}</h5>
                            <p>
                                {{ $quotation->contactNameWithSalutation() ?: ($quotation->name ?: '-') }}
                                @if ($quotation->designation)
                                - {{ $quotation->designation }}
                                @endif
                            </p>
                        </div>
                    </td>
                    <td class="plan-info" data-label="Plan">
                        <div class="plan-icon">
                            @php $planBrand = $quotation->planBrand(); @endphp
                            <img src="{{ $quotation->planIconUrl() }}" alt="{{ ucfirst($planBrand) }}">
                        </div>
                        <div>
                            <h5>
                                {{ $quotation->plan_name ?: '-' }}
                                @if ($orderType !== 'new')
                                <span class="quo-order-type">{{ $orderLabel }}</span>
                                @endif
                                @if ($extraPlans > 0)
                                <a href="{{ route('crm.quotations.show', $quotation) }}">+{{ $extraPlans }}
                                    More</a>
                                @endif
                            </h5>
                            <p class="plan-meta">
                                <span>{{ $quotation->quantity ?? 0 }} {{ $qtyWord }}</span>
                                <span>{{ $quotation->quotation_period ?: '-' }}</span>
                                <span>&#8377; {{ number_format($listTotal, 2) }}</span>
                                <span>{{ (float) $quotation->discount }}%</span>
                            </p>
                        </div>
                    </td>
                    {{-- <td data-label="Domain">{{ $quotation->planDomain() ?: '—' }}</td> --}}
                    <td class="status-col" data-label="Status">
                        <span class="badge {{ $rowStatus }}">
                            {{ $rowStatusLabel }}
                        </span>
                        @if (!$discountPage && $isDiscount && $badge === 'rejected')
                        <div class="discount-reason-box">
                            <span class="discount-reason-label">
                                <i data-lucide="message-square-warning"></i>
                                Reason
                            </span>
                            @if (filled($quotation->discount_rejection_reason))
                            <p class="discount-reason-text">{{ $quotation->discount_rejection_reason }}</p>
                            @else
                            <p class="discount-reason-empty">No reason provided</p>
                            @endif
                        </div>
                        @endif
                    </td>
                    @if ($discountPage)
                    <td class="discount-reason-cell" data-label="Reason">
                        @if ($badge === 'rejected')
                        <div class="discount-reason-box discount-reason-box--column">
                            <span class="discount-reason-label">
                                <i data-lucide="message-square-warning"></i>
                                Rejection reason
                            </span>
                            @if (filled($quotation->discount_rejection_reason))
                            <p class="discount-reason-text">{{ $quotation->discount_rejection_reason }}</p>
                            @else
                            <p class="discount-reason-empty">No reason provided</p>
                            @endif
                        </div>
                        @else
                        <p class="discount-reason-empty">—</p>
                        @endif
                    </td>
                    @endif
                    @if ($isEmail)
                    <td class="invoice" data-label="Invoice">
                        @if ($invoiceBadge !== '')
                        <span class="badge {{ $invoiceBadge }}">{{ $invoiceLabel }}</span>
                        @else
                        {{ $invoiceLabel }}
                        @endif

                    </td>
                    @endif
                    <td class="plan-action" data-label="Assigned To">
                        <div class="assigned-user">
                            <div class="user-info">
                                <div class="avatar-flex">
                                    <div class="mini-avatar primary">{{ $assignedInitial }}</div>
                                    <h5>{{ $assigned }}</h5>
                                </div>
                                <small>
                                    @if ($quotation->sent_at)
                                    Shared {{ $quotation->sent_at->format('d M, Y h:i A') }}
                                    @elseif($quotation->follow_up_date)
                                    Follow up on&nbsp;
                                    <strong>{{ $quotation->follow_up_date->format('d M, Y h:i A') }}</strong>
                                    @else
                                    Added {{ optional($quotation->created_at)->format('d M, Y h:i A') }}
                                    @endif
                                </small>
                            </div>
                            <div class="actions">
                                @if ($canDecideDiscount && $badge === 'pending')
                                <form method="POST"
                                    action="{{ url('/crm/quotations/'.$quotation->id.'/discount/approve') }}"
                                    class="discount-decide-form"
                                    onclick="event.stopPropagation()">
                                    @csrf
                                    <button type="submit" class="submit-btn discount-approve-btn"
                                        title="Approve discount">Approve</button>
                                </form>
                                <button type="button"
                                    class="submit-btn discount-reject-btn"
                                    title="Reject discount"
                                    data-reject-url="{{ url('/crm/quotations/'.$quotation->id.'/discount/reject') }}"
                                    data-reject-quotation="{{ $quotation->quotation_no ?: ('#' . $quotation->id) }}"
                                    data-reject-company="{{ $quotation->company_name }}"
                                    onclick="event.stopPropagation(); if (window.prepareRejectDiscountModal) { window.prepareRejectDiscountModal(this); }">
                                    Reject
                                </button>
                                @elseif ($discountPage)
                                <a href="{{ route('crm.quotations.show', $quotation) }}" class="action-btn"
                                    title="View quotation" onclick="event.stopPropagation()">
                                    <i data-lucide="chevron-right"></i>
                                </a>
                                @else
                                @if ($isDiscount && $badge === 'rejected' && !$quotation->isLocked())
                                <button type="button" class="submit-btn discount-approve-btn"
                                    title="Send discount for approval again"
                                    data-modal-open="sendDiscountModal"
                                    data-id="{{ $quotation->id }}"
                                    onclick="event.stopPropagation(); var qid=document.getElementById('sendDiscountQuotationId'); if(qid){qid.value='{{ $quotation->id }}';} var f=document.getElementById('sendDiscountForm'); if(f){f.action='{{ url('/crm/quotations/'.$quotation->id.'/discount-request') }}';}">
                                    Send again
                                </button>
                                @endif
                                <button class="action-btn" type="button" title="Quotation actions"
                                    data-approved="{{ ($rawCustomer === 'approved' || $customerBadge === 'approved' || $customerStatusLabel === 'Approved') ? '1' : '0' }}"
                                    data-locked="{{ $quotation->isLocked() ? '1' : '0' }}"
                                    data-discount-status="{{ $badge }}"
                                    data-view="{{ route('crm.quotations.show', $quotation) }}"
                                    data-history="{{ route('crm.quotations.activity', $quotation) }}"
                                    data-edit="{{ route('crm.quotations.edit', $quotation) }}"
                                    data-download="{{ route('crm.quotations.download', $quotation) }}"
                                    data-invoice-download="{{ route('crm.quotations.invoice.download', $quotation) }}"
                                    data-id="{{ $quotation->id }}" data-email="{{ $quotation->email }}"
                                    data-discount-url="{{ url('/crm/quotations/'.$quotation->id.'/discount-request') }}"
                                    onclick="openQuotationMenu(this, event)">
                                    <i data-lucide="chevron-right"></i>
                                </button>
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
                @empty
                @php
                    $emptyColspan = 5 + ($isEmail ? 1 : 0) + ($discountPage ? 1 : 0);
                @endphp
                <tr class="{{ $rowClass }} table-row crm-empty-row">
                    <td class="crm-empty-msg" colspan="{{ $emptyColspan }}">No quotations yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if ($discountPage)
        <div class="credit-modal" id="rejectDiscountModal">
            <div class="credit-modal-box send-quote-box">
                <button class="credit-close" type="button" data-modal-close>&times;</button>
                <h2>Reject discount request</h2>
                <p class="reject-discount-hint">
                    Tell the requester why this discount was rejected. The reason is required and will be emailed to them.
                </p>
                <p class="reject-discount-meta" id="rejectDiscountMeta">
                    Quotation <strong id="rejectDiscountQuotationNo">—</strong>
                    <span id="rejectDiscountCompanyWrap"> · <span id="rejectDiscountCompany"></span></span>
                </p>
                <form method="POST" action="#" id="rejectDiscountForm">
                    @csrf
                    <div class="form-group">
                        <label for="rejectDiscountReason">Rejection reason <span style="color:#f45179">*</span></label>
                        <textarea id="rejectDiscountReason" name="reason" rows="4" required maxlength="2000"
                            placeholder="e.g. Discount exceeds policy limit for this deal size">{{ old('reason') }}</textarea>
                    </div>
                    <div class="reject-actions">
                        <button type="button" class="back-btn" data-modal-close>Cancel</button>
                        <button type="submit" class="submit-btn discount-reject-btn">Reject request</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <div class="table-pagination">
            @if ($quotations->onFirstPage())
            <a href="#" class="page-btn"><i data-lucide="chevron-left"></i></a>
            @else
            <a href="{{ $quotations->previousPageUrl() }}" class="page-btn"><i
                    data-lucide="chevron-left"></i></a>
            @endif

            @php $lastPage = max($quotations->lastPage(), 1); @endphp
            @for ($page = 1; $page <= min($lastPage, 5); $page++)
                <a href="{{ $quotations->url($page) }}"
                class="page-btn {{ $page == $quotations->currentPage() ? 'active' : '' }}">{{ $page }}</a>
                @endfor

                @if ($quotations->hasMorePages())
                <a href="{{ $quotations->nextPageUrl() }}" class="page-btn"><i data-lucide="chevron-right"></i></a>
                @else
                <a href="#" class="page-btn"><i data-lucide="chevron-right"></i></a>
                @endif
        </div>

    </div>
</section>
<script>
    window.prepareRejectDiscountModal = function(btn) {
        var form = document.getElementById('rejectDiscountForm');
        var reason = document.getElementById('rejectDiscountReason');
        var quoteEl = document.getElementById('rejectDiscountQuotationNo');
        var companyEl = document.getElementById('rejectDiscountCompany');
        var companyWrap = document.getElementById('rejectDiscountCompanyWrap');
        var modal = document.getElementById('rejectDiscountModal');
        if (!form || !btn) {
            return;
        }
        form.action = btn.getAttribute('data-reject-url') || '#';
        if (reason) {
            reason.value = '';
            setTimeout(function() { reason.focus(); }, 50);
        }
        if (quoteEl) {
            quoteEl.textContent = btn.getAttribute('data-reject-quotation') || '—';
        }
        var company = (btn.getAttribute('data-reject-company') || '').trim();
        if (companyEl) {
            companyEl.textContent = company;
        }
        if (companyWrap) {
            companyWrap.hidden = company === '';
        }
        if (modal) {
            modal.classList.add('active');
        }
    };

    function openQuotationMenu(btn, event) {
        var approved = btn.getAttribute('data-approved') === '1';
        var locked = btn.getAttribute('data-locked') === '1';
        var popup = document.querySelector('.quotation-popup');
        if (popup) {
            popup.classList.toggle('is-approved', approved);
            popup.setAttribute('data-quote-approved', approved ? '1' : '0');
        }
        document.getElementById('quotationPopupView').href = btn.getAttribute('data-view');
        var historyLink = document.getElementById('quotationPopupHistory');
        if (historyLink) {
            historyLink.href = btn.getAttribute('data-history');
        }
        var edit = document.getElementById('quotationPopupEdit');
        if (edit) {
            edit.href = btn.getAttribute('data-edit');
            edit.hidden = locked;
        }
        document.getElementById('quotationPopupDownload').href = btn.getAttribute('data-download');
        // Approved quotation: never show Quotation "Send" (invoice Email is enough)
        var sendBtn = document.getElementById('quotationPopupSend');
        if (sendBtn) {
            sendBtn.hidden = approved;
            sendBtn.style.display = approved ? 'none' : '';
            sendBtn.setAttribute('aria-hidden', approved ? 'true' : 'false');
            if (approved) {
                sendBtn.setAttribute('hidden', 'hidden');
            } else {
                sendBtn.removeAttribute('hidden');
            }
        }
        var invoice = document.getElementById('quotationPopupInvoice');
        if (invoice) {
            invoice.hidden = !approved;
            if (approved) {
                invoice.removeAttribute('hidden');
            } else {
                invoice.setAttribute('hidden', 'hidden');
            }
        }
        if (approved) {
            var invDl = document.getElementById('quotationPopupInvoiceDownload');
            if (invDl) {
                invDl.href = btn.getAttribute('data-invoice-download');
            }
        }
        document.getElementById('sendQuotationId').value = btn.getAttribute('data-id');
        document.getElementById('sendQuotationEmails').value = btn.getAttribute('data-email');
        document.getElementById('sendQuotationPrimaryEmail').value = (btn.getAttribute('data-email') || '')
            .toLowerCase();
        var discount = document.querySelector('.quotation-popup .discount-btn');
        if (discount) {
            var discountStatus = (btn.getAttribute('data-discount-status') || '').toLowerCase();
            // Hide while pending; show again after reject (or when within_limit / empty)
            discount.hidden = locked || discountStatus === 'pending' || approved;
            var form = document.getElementById('sendDiscountForm');
            var qid = document.getElementById('sendDiscountQuotationId');
            var url = btn.getAttribute('data-discount-url');
            if (form && url) {
                form.action = url;
            }
            if (qid) {
                qid.value = btn.getAttribute('data-id') || '';
            }
        }
        toggleQuotationPopup(btn, event);
    }

    function bindRowClicks() {
        document.querySelectorAll('tr.table-row[data-href]').forEach(function(row) {
            row.onclick = function(e) {
                if (e.target.closest('a, button, input, label')) {
                    return;
                }
                var href = row.getAttribute('data-href');
                if (href) {
                    window.location.href = href;
                }
            };
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        bindRowClicks();

        // Live search on keyup / input (same condition as Leads)
        var searchInput = document.getElementById('partnerSearch');
        var searchForm = document.querySelector('form.table-search');
        var searchTimer = null;
        var searchAbortCtrl = null;

        function doLiveSearch() {
            if (!searchForm) return;

            if (searchAbortCtrl) {
                searchAbortCtrl.abort();
            }
            searchAbortCtrl = new AbortController();

            var formData = new FormData(searchForm);
            var params = new URLSearchParams(formData);
            var url = searchForm.action + '?' + params.toString();

            var tbody = document.querySelector('tbody.table-body');
            if (tbody) {
                tbody.style.opacity = '0.55';
                tbody.style.transition = 'opacity 0.2s';
            }

            fetch(url, {
                    signal: searchAbortCtrl.signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(function(res) {
                    return res.text();
                })
                .then(function(html) {
                    var parser = new DOMParser();
                    var doc = parser.parseFromString(html, 'text/html');

                    // Update count title
                    var newTitle = doc.querySelector('.crm-quo-title, .es-quo-title');
                    var curTitle = document.querySelector('.crm-quo-title, .es-quo-title');
                    if (newTitle && curTitle) {
                        curTitle.innerHTML = newTitle.innerHTML;
                    }

                    // Update table body
                    var newTbody = doc.querySelector('tbody.table-body');
                    if (newTbody && tbody) {
                        tbody.innerHTML = newTbody.innerHTML;
                        tbody.style.opacity = '1';
                    }

                    // Update pagination
                    var newPagination = doc.querySelector('.table-pagination');
                    var curPagination = document.querySelector('.table-pagination');
                    if (newPagination && curPagination) {
                        curPagination.innerHTML = newPagination.innerHTML;
                    } else if (!newPagination && curPagination) {
                        curPagination.innerHTML = '';
                    }

                    // Update tabs if present
                    var newTabs = doc.querySelector('.crm-lead-tabs');
                    var curTabs = document.querySelector('.crm-lead-tabs');
                    if (newTabs && curTabs) {
                        curTabs.innerHTML = newTabs.innerHTML;
                    }

                    var newPartnerTabs = doc.querySelector('.partner-tabs');
                    var curPartnerTabs = document.querySelector('.partner-tabs');
                    if (newPartnerTabs && curPartnerTabs) {
                        curPartnerTabs.innerHTML = newPartnerTabs.innerHTML;
                    }

                    // Sync hidden search input in filterPanel
                    var filterPanelSearch = document.querySelector('#filterPanel input[name="search"]');
                    if (filterPanelSearch && searchInput) {
                        filterPanelSearch.value = searchInput.value;
                    }

                    // Update browser URL
                    window.history.replaceState({}, '', url);

                    // Recreate lucide icons
                    if (window.lucide) {
                        lucide.createIcons();
                    }

                    // Rebind row click events
                    bindRowClicks();
                })
                .catch(function(err) {
                    if (err.name !== 'AbortError' && tbody) {
                        tbody.style.opacity = '1';
                    }
                });
        }

        if (searchInput && searchForm) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(doLiveSearch, 250);
            });

            searchInput.addEventListener('keyup', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(searchTimer);
                    doLiveSearch();
                }
            });

            searchForm.addEventListener('submit', function(e) {
                e.preventDefault();
                clearTimeout(searchTimer);
                doLiveSearch();
            });
        }

        var resetFiltersBtn = document.getElementById('resetFilters');
        if (resetFiltersBtn) {
            resetFiltersBtn.addEventListener('click', function() {
                var form = document.getElementById('filterPanel');
                if (form) {
                    form.querySelectorAll('select').forEach(function(s) {
                        s.selectedIndex = 0;
                    });
                    form.querySelectorAll('input[type="date"], input[type="text"]').forEach(function(
                        i) {
                        i.value = '';
                    });
                }
            });
        }
    });
</script>
</main>
@endsection
