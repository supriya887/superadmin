@extends('superadmin.layouts.app')

@section('content')
@php
    $partnerName = $partner->name ?? $partner->first_name ?? '—';
    $companyName = $partner->company_name ?: $partnerName;
    $avatarInitial = strtoupper(substr(trim((string) $companyName), 0, 1)) ?: 'P';
    $currentDiscountType = strtolower(trim((string) ($partner->partner_discount_type ?? '')));
    $currentDiscountLabel = \App\Support\PartnerDiscountType::label($currentDiscountType);
    $fullAddress = collect([
        $partner->company_address ?? $partner->address ?? null,
        $partner->city ?? null,
        $partner->state ?? null,
        $partner->postcode ?? $partner->pincode ?? null,
        $partner->country ?? null,
    ])->filter()->implode(', ');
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
                <a href="{{ url('superadmin/b2b-partners-list') }}">Partners</a>
            </p>
        </div>
        <h2>{{ $title ?? 'Partners Details' }}</h2>
    </div>

    <div class="back">
        <div class="approval-btn">
            <a href="javascript:void(0)" class="approved" data-open-modal="#addCreditModal">
                Increase Allocation
            </a>
            <a href="javascript:void(0)" class="approved" data-open-modal="#editLimitModal">
                Set Allocation
            </a>
            <a href="javascript:void(0)" class="approved" data-open-modal="#editDiscountModal">
                Edit Discount
            </a>
            <a href="{{ route('superadmin.b2b_partners.pending_place_orders', $partner->id) }}" class="inactive">
                Draft / Not Completed
                @if((int) ($pendingPlaceCount ?? 0) > 0)
                    ({{ (int) $pendingPlaceCount }})
                @endif
            </a>
        </div>

        <a href="{{ url('superadmin/b2b-partners-list') }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

@if(!empty($creditLimitReached))
    <div class="alert alert-warning border-0 shadow-sm mb-3" role="alert">
        <strong>Credit allocation exhausted.</strong> This partner cannot purchase until allocation is increased via <strong>Increase Allocation</strong> or <strong>Set Allocation</strong>.
        (Consumed: ₹{{ number_format((float) ($kpis['credit_used'] ?? 0), 2) }} / Allocation: ₹{{ number_format((float) ($kpis['credit_limit'] ?? 0), 2) }})
    </div>
@endif

<!-- Profile Section -->
<section class="profile-top-section">
    <div class="profile-top-grid">

        <!-- Left profile card -->
        <div class="profile-card">
            <div class="profile-pattern"></div>

            <div class="profile-content">
                <div class="profile-avatar">
                    <span>{{ $avatarInitial }}</span>
                </div>

                <h2>{{ $companyName }}</h2>
                <p class="profile-name">{{ $partnerName }}</p>

                <div class="profile-meta">
                    <span>Partner ID : #{{ $partner->id }}</span>
                    <span class="admin-badge">{{ $currentDiscountLabel ?? ucfirst((string) ($partner->status ?? 'Partner')) }}</span>
                </div>
            </div>
        </div>

        <!-- Right details card -->
        <div class="profile-details-card">
            <a href="{{ url('superadmin/b2b-partner-edit/' . $partner->id) }}" class="edit-btn" title="Edit Partner">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18" fill="none">
                    <path d="M15.8805 5.10929C16.277 4.71285 16.4998 4.17514 16.4999 3.61443C16.4999 3.05372 16.2773 2.51594 15.8808 2.11941C15.4844 1.72288 14.9467 1.50007 14.386 1.5C13.8253 1.49993 13.2875 1.7226 12.891 2.11904L2.88145 12.1308C2.70732 12.3044 2.57854 12.5182 2.50645 12.7533L1.5157 16.0173C1.49632 16.0821 1.49485 16.151 1.51146 16.2167C1.52807 16.2823 1.56214 16.3422 1.61005 16.39C1.65796 16.4379 1.71792 16.4718 1.78357 16.4883C1.84922 16.5048 1.91812 16.5033 1.98295 16.4838L5.2477 15.4938C5.48258 15.4224 5.69633 15.2944 5.8702 15.121L15.8805 5.10929Z" stroke="black" stroke-width="1.125" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </a>

            <div class="details-grid">
                <div class="detail-item">
                    <label>Full Name</label>
                    <p>{{ $partnerName }}</p>
                </div>

                <div class="detail-item">
                    <label>Email</label>
                    <p>{{ $partner->email ?? '—' }}</p>
                </div>

                <div class="detail-item">
                    <label>Contact No.</label>
                    <p>{{ $partner->mobile ?? '—' }}</p>
                </div>

                <div class="detail-item">
                    <label>GSTIN</label>
                    <p>{{ $partner->gstin ?? '—' }}</p>
                </div>

                <div class="detail-item">
                    <label>PAN No.</label>
                    <p>{{ $partner->pan_no ?? '—' }}</p>
                </div>

                <div class="detail-item">
                    <label>Discount Type</label>
                    <p>{{ $currentDiscountLabel ?? '—' }}</p>
                </div>

                <div class="detail-item">
                    <label>Address</label>
                    <p>{{ $fullAddress !== '' ? $fullAddress : '—' }}</p>
                </div>
            </div>
        </div>

    </div>
</section>

<!-- KPI Stats Grid (5 Cards) -->
<section class="dashboard-stats">
    <div class="stats-grid stats-grid-5">

        <!-- Card 1 -->
        <div class="summary-card">
            <div class="card-icon blue">
                <i data-lucide="wallet"></i>
            </div>
            <div class="stat-content">
                <h4>Credit Allocation</h4>
                <h2>₹{{ number_format((float) ($kpis['credit_limit'] ?? 0), 2) }}</h2>
            </div>
        </div>

        <!-- Card 2 -->
        <div class="summary-card">
            <div class="card-icon green">
                <i data-lucide="trending-up"></i>
            </div>
            <div class="stat-content">
                <h4>Available Balance</h4>
                <h2>₹{{ number_format((float) ($kpis['available_post_paid'] ?? 0), 2) }}</h2>
            </div>
        </div>

        <!-- Card 3 -->
        <div class="summary-card">
            <div class="card-icon orange">
                <i data-lucide="chart-no-axes-column-increasing"></i>
            </div>
            <div class="stat-content">
                <h4>Consumed</h4>
                <h2>₹{{ number_format((float) ($kpis['credit_used'] ?? 0), 2) }}</h2>
            </div>
        </div>

        <!-- Card 4 -->
        <div class="summary-card">
            <div class="card-icon cyan">
                <i data-lucide="users"></i>
            </div>
            <div class="stat-content">
                <h4>Completed Orders</h4>
                <h2>{{ (int) ($kpis['successful_orders'] ?? 0) }}</h2>
            </div>
        </div>

        <!-- Card 5 -->
        <div class="summary-card">
            <div class="card-icon purple">
                <i data-lucide="shopping-cart"></i>
            </div>
            <div class="stat-content">
                <h4>Total B2B Orders</h4>
                <h2>{{ (int) ($kpis['total_orders'] ?? 0) }}</h2>
            </div>
        </div>

    </div>
</section>

<!-- Credit Usage Trends -->
<section class="credit-usage">
    <div class="ca-wrapper">
        <div class="common-table-header">
            <div class="common-head-">
                <h3>Credit Usage Trends</h3>
                <p>Wallet credit over time (Allocation − consumed; paying invoices does not restore balance)</p>
            </div>
            <div class="sales-filter">
                <button type="button" class="active" data-trend="week">Weekly</button>
                <button type="button" data-trend="month">Monthly</button>
                <button type="button" data-trend="year">Yearly</button>
            </div>
        </div>
    </div>
    <div class="financial-chart">
        <canvas id="creditTrendChart"></canvas>
    </div>
</section>

<!-- Allocation Change History -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Allocation Change History</h3>
                <p>Total <strong>{{ count($creditAddHistory ?? []) }}</strong> allocation records</p>
            </div>

            <a href="javascript:void(0)" class="view-all" data-open-modal="#addCreditModal">Increase Allocation</a>
        </div>

        <div class="credit-table">
            <div class="table-head">
                <div class="order-id">SR.NO.</div>
                <div>Added By</div>
                <div>Description</div>
                <div>Date Added</div>
                <div class="amount-col">Amount Change</div>
            </div>

            <div class="table-body">
                @forelse($creditAddHistory ?? [] as $row)
                    @php
                        $adminDisplay = $row->admin_name ?? 'Admin';
                        $adminInitial = strtoupper(substr(trim((string) $adminDisplay), 0, 1)) ?: 'A';
                    @endphp
                    <div class="credit-row table-row">
                        <div class="order-id">{{ $loop->iteration }}</div>

                        <div class="customer">
                            <div class="avatar">{{ $adminInitial }}</div>
                            <div>
                                <h5>{{ $adminDisplay }}</h5>
                                <p>Super Admin</p>
                            </div>
                        </div>

                        <div class="balo-text">
                            {{ $row->description ?? '—' }}
                        </div>

                        <div class="balo-text">
                            {{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y, H:i') }}
                        </div>

                        <div class="balo-text {{ !empty($row->is_decrease) ? 'text-danger' : 'text-success' }}">
                            {{ !empty($row->is_decrease) ? '−' : '+' }}₹{{ number_format((float) ($row->amount ?? 0), 2) }}
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-4">No allocation changes found.</div>
                @endforelse
            </div>

            <div class="table-footer">
                <a href="javascript:void(0)" class="add-credit-btn" data-open-modal="#addCreditModal">
                    <i data-lucide="plus"></i>
                    Add Credit
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Credit Request History -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Credit Request History</h3>
                <p>Total <strong>{{ count($creditRequestHistory ?? []) }}</strong> credit requests</p>
            </div>
        </div>

        <div class="approvals-table">
            <table>
                <thead>
                    <tr class="table-head">
                        <td>ID</td>
                        <td>Date</td>
                        <td class="amount">Requested</td>
                        <td class="amount">Approved</td>
                        <td>Status</td>
                        <td>Reason</td>
                        <td class="amount">Action</td>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @forelse($creditRequestHistory ?? [] as $requestRow)
                        @php
                            $requestReason = trim((string) ($requestRow->rejection_reason ?? ''));
                            if ($requestReason === '') {
                                $requestReason = trim((string) ($requestRow->admin_note ?? ''));
                            }
                            $requestStatus = strtolower(trim((string) ($requestRow->status ?? 'pending')));
                        @endphp
                        <tr class="approval-row table-row">
                            <td class="order-id">#{{ $requestRow->id }}</td>
                            <td class="approval-date">
                                {{ $requestRow->created_at ? \Illuminate\Support\Carbon::parse($requestRow->created_at)->format('d M Y, H:i') : '—' }}
                            </td>
                            <td class="amount">
                                <strong>₹{{ number_format((float) ($requestRow->requested_amount ?? 0), 2) }}</strong>
                            </td>
                            <td class="amount">
                                @if($requestRow->approved_amount !== null)
                                    <strong>₹{{ number_format((float) $requestRow->approved_amount, 2) }}</strong>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if($requestStatus === 'approved')
                                    <span class="badge approved">Approved</span>
                                @elseif($requestStatus === 'rejected')
                                    <span class="badge inactive">Rejected</span>
                                @else
                                    <span class="badge pending">Pending</span>
                                @endif
                            </td>
                            <td class="balo-text">{{ $requestReason !== '' ? $requestReason : '—' }}</td>
                            <td class="approval-actions">
                                @if($requestStatus === 'pending')
                                    <a href="javascript:void(0)"
                                       class="approve-btn"
                                       data-open-modal="#historyApproveCreditModal"
                                       data-approve-url="{{ route('superadmin.credit_requests.approve', $requestRow->id) }}"
                                       data-request-id="{{ $requestRow->id }}"
                                       data-requested-amount="{{ number_format((float) ($requestRow->requested_amount ?? 0), 2, '.', '') }}">
                                        Approve
                                    </a>
                                    <a href="javascript:void(0)"
                                       class="reject-btn"
                                       data-open-modal="#historyRejectCreditModal"
                                       data-reject-url="{{ route('superadmin.credit_requests.reject', $requestRow->id) }}"
                                       data-request-id="{{ $requestRow->id }}"
                                       data-requested-amount="{{ number_format((float) ($requestRow->requested_amount ?? 0), 2, '.', '') }}">
                                        Reject
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No credit requests found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Wallet Statement (Ledger) -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Wallet Statement (Ledger)</h3>
                <p>Current Balance: <strong>₹{{ number_format((float) ($walletCurrentBalance ?? 0), 2) }}</strong></p>
            </div>
        </div>

        <div class="orders-table">
            <table>
                <thead>
                    <tr class="table-head">
                        <td>Date</td>
                        <td>Type</td>
                        <td>Description</td>
                        <td>Order No</td>
                        <td class="amount">Amount</td>
                        <td class="amount">Closing Balance</td>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @forelse($walletStatementRows ?? [] as $row)
                        <tr class="order-row table-row">
                            <td class="order-id">
                                {{ !empty($row['date']) ? \Carbon\Carbon::parse($row['date'])->format('d M Y, H:i') : '—' }}
                            </td>
                            <td class="balo-text text-capitalize">{{ $row['type'] ?? '—' }}</td>
                            <td class="balo-text">{{ $row['description'] ?? '—' }}</td>
                            <td class="balo-text">{{ $row['order_no'] ?? '—' }}</td>
                            <td class="amount">
                                <strong>₹{{ number_format((float) ($row['amount'] ?? 0), 2) }}</strong>
                            </td>
                            <td class="amount">
                                <strong>₹{{ number_format((float) ($row['closing_balance'] ?? 0), 2) }}</strong>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No wallet transactions found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Order History -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Order History</h3>
                <p id="partnerOrdersShowingText">Showing 0 - 0 from <strong>{{ (int) ($kpis['total_orders'] ?? 0) }}</strong> Orders</p>
            </div>
            <a href="{{ route('superadmin.orders.index') }}" class="view-all">View All</a>
        </div>

        <!-- Filter Panel -->
        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid" id="partnerOrderFilters">
                @if(!empty($orderStatusChips))
                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="partnerOrderStatusChips">
                            @foreach($orderStatusChips as $chip)
                                <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(($orderServiceChips ?? collect())->isNotEmpty())
                    <div class="filter-group">
                        <h6>Services :</h6>
                        <div class="filter-options" id="partnerOrderServiceChips">
                            @foreach($orderServiceChips as $chip)
                                <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Same Filter Button -->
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
        <div class="order-history-table">
            <table id="partnerOrdersHistoryTable">
                <thead>
                    <tr class="table-head">
                        <td>Order ID</td>
                        <td>Customer</td>
                        <td>Plan</td>
                        <td class="amount">Amount</td>
                        <td class="amount">Status</td>
                        <td class="amount">Date Added</td>
                    </tr>
                </thead>
                <tbody class="table-body"></tbody>
            </table>
        </div>

        <div class="table-pagination" id="partnerOrdersPagination"></div>
    </div>
</section>

<!-- Customers Section (Static Design Structure) -->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Customers</h3>
                <p>Customers associated with {{ $companyName }}</p>
            </div>

            <a href="{{ url('superadmin/b2b-partners/' . $partner->id . '/customers') }}" class="view-all">View All</a>
        </div>

        <div class="customer-history-table">
            <table>
                <thead>
                    <tr class="table-head">
                        <td>Customer Name</td>
                        <td>Contact Information</td>
                        <td class="amount">Plan</td>
                        <td class="amount">Status</td>
                        <td class="amount">Add Date</td>
                    </tr>
                </thead>

                <tbody class="table-body">
                    <tr class="customer-row table-row">
                        <td class="customer">
                            <div class="avatar purple">N</div>
                            <div>
                                <h5>Raj Industries</h5>
                                <p>Rajesh Kumar</p>
                            </div>
                        </td>

                        <td class="balo-text">
                            <strong>rajesh@rajindustries.com</strong>
                            <p>+91-98765 43210</p>
                        </td>

                        <td class="plan-icons">
                            <div class="plan-icon">
                                <img src="{{ asset('home/images/favicon/favicon-32.png') }}" alt="tizzy">
                            </div>
                        </td>

                        <td class="status-col">
                            <span class="badge approved">Active</span>
                        </td>

                        <td class="date-added balo-text">
                            Created on 25 Jun, 2021
                            <a href="{{ url('superadmin/b2b-partners/' . $partner->id . '/customers') }}" class="action-btn">
                                <i data-lucide="chevron-right"></i>
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="table-footer">
                <a href="{{ url('superadmin/b2b-partners/' . $partner->id . '/customers') }}" class="add-credit-btn">
                    <i data-lucide="plus"></i>
                    View Partner Customers
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Increase Credit Allocation Modal -->
<div class="credit-modal @if($errors->has('topup_amount') || $errors->has('transaction_note')) active @endif"
     id="addCreditModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="addCreditModalLabel">Increase credit allocation</h2>
        <p class="credit-info">
            Current allocation: ₹{{ number_format((float) ($kpis['credit_limit'] ?? 0), 2) }}
            · Available: ₹{{ number_format((float) ($kpis['available_post_paid'] ?? 0), 2) }}
        </p>
        <form method="post" action="{{ route('superadmin.admin.partners.credit_history.apply', ['id' => $partner->id]) }}">
            @csrf
            <div class="form-group">
                <label for="topup_amount">Amount to add (₹) <span>*</span></label>
                <input type="number" step="0.01" min="0.01" name="topup_amount" id="topup_amount" required
                       value="{{ old('topup_amount') }}"
                       placeholder="Eg. 50,000">
                @error('topup_amount')
                    <small class="form-help text-danger">{{ $message }}</small>
                @enderror
            </div>
            <div class="form-group">
                <label for="transaction_note">Note <span>*</span></label>
                <textarea name="transaction_note" id="transaction_note" rows="5" maxlength="2000" required
                          placeholder="Reasoning for increase Credit">{{ old('transaction_note') }}</textarea>
                @error('transaction_note')
                    <small class="form-help text-danger">{{ $message }}</small>
                @enderror
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Submit</button>
            </div>
        </form>
    </div>
</div>

<!-- Set Credit Allocation Modal -->
<div class="credit-modal @if($errors->has('credit_limit') || $errors->has('limit_note')) active @endif"
     id="editLimitModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="editLimitModalLabel">Set credit allocation</h2>
        <p class="credit-info">
            Current allocation: ₹{{ number_format((float) ($kpis['credit_limit'] ?? 0), 2) }}
            · Consumed: ₹{{ number_format((float) ($kpis['credit_used'] ?? 0), 2) }}
        </p>
        <form method="post" action="{{ route('superadmin.admin.partners.credit_history.update_limit', ['id' => $partner->id]) }}">
            @csrf
            <div class="form-group">
                <label for="edit_credit_limit">New credit allocation (₹) <span>*</span></label>
                <input type="number" step="0.01" min="0" name="credit_limit" id="edit_credit_limit" required
                       value="{{ old('credit_limit', $kpis['credit_limit'] ?? 0) }}">
                <small class="form-help" id="edit_limit_min_hint"></small>
                @error('credit_limit')
                    <small class="form-help text-danger">{{ $message }}</small>
                @enderror
            </div>
            <div class="form-group">
                <label for="limit_note">Note <span>*</span></label>
                <textarea name="limit_note" id="limit_note" rows="5" maxlength="2000" required
                          placeholder="Reason for allocation change">{{ old('limit_note') }}</textarea>
                @error('limit_note')
                    <small class="form-help text-danger">{{ $message }}</small>
                @enderror
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Update allocation</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Discount Modal -->
<div class="credit-modal @if($errors->has('partner_discount_type')) active @endif"
     id="editDiscountModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="editDiscountModalLabel">Edit discount type</h2>
        @php
            $editDiscountType = strtolower(trim((string) old('partner_discount_type', $partner->partner_discount_type ?? '')));
            $editDiscountLabel = \App\Support\PartnerDiscountType::label($editDiscountType);
        @endphp
        @if($editDiscountLabel)
            <p class="credit-info">Current selected: <strong>{{ $editDiscountLabel }}</strong></p>
        @endif
        <form method="post" action="{{ route('superadmin.admin.partners.credit_history.update_discount', ['id' => $partner->id]) }}">
            @csrf
            <div class="form-group">
                <label for="partner_discount_type">Discount type <span>*</span></label>
                <select name="partner_discount_type" id="partner_discount_type" required>
                    <option value="" disabled {{ $editDiscountType === '' ? 'selected' : '' }}>Select discount type</option>
                    @foreach(\App\Support\PartnerDiscountType::options() as $value => $label)
                        <option value="{{ $value }}" {{ $editDiscountType === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                @error('partner_discount_type')
                    <small class="form-help text-danger">{{ $message }}</small>
                @enderror
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Save discount</button>
            </div>
        </form>
    </div>
</div>

<!-- Approve Credit Request Modal -->
<div class="credit-modal" id="historyApproveCreditModal" aria-hidden="true">
    <div class="credit-modal-box approve-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="historyApproveCreditModalLabel">Approve credit request</h2>
        <form method="post" id="historyApproveCreditForm" action="#">
            @csrf
            <input type="hidden" name="approved_amount" id="history_approved_amount" value="">
            <p class="credit-info" id="historyApproveCreditText">Are you sure you want to approve this credit request?</p>
            <div class="text-center">
                <button type="submit" class="submit-btn">Yes, approve</button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Credit Request Modal -->
<div class="credit-modal" id="historyRejectCreditModal" aria-hidden="true">
    <div class="credit-modal-box reject-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2 id="historyRejectCreditModalLabel">Reject this credit request?</h2>
        <form method="post" id="historyRejectCreditForm" action="#" class="form-group reject-reason">
            @csrf
            <p class="credit-info" id="historyRejectCreditText">Write the reason. It is emailed to the partner.</p>
            <div class="form-group">
                <label for="history_rejection_reason">Rejection reason <span>*</span></label>
                <textarea name="rejection_reason" id="history_rejection_reason" rows="5" maxlength="1000" required
                          placeholder="Reason for rejecting this credit request"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Reject</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        // Toggle filter panel
        var toggleFilterBtn = document.getElementById('toggleFilter');
        var filterPanel = document.getElementById('filterPanel');
        if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
            toggleFilterBtn.dataset.bound = '1';
            toggleFilterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
            });
        }

        var partnerOrdersListTableUrl = @json(route('superadmin.orders.list_table'));
        var trendData = @json($trends);
        var ctx = document.getElementById('creditTrendChart');
        if (ctx && typeof Chart !== 'undefined') {
            var gran = 'week';
            var chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: trendData[gran].labels,
                    datasets: [{
                        label: 'Credit usage (₹)',
                        data: trendData[gran].values,
                        borderColor: '#0d6efd',
                        backgroundColor: 'rgba(13, 110, 253, 0.12)',
                        tension: 0.25,
                        fill: true,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true }
                    },
                    plugins: {
                        legend: { display: true }
                    }
                }
            });

            document.querySelectorAll('[data-trend]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    gran = this.getAttribute('data-trend');
                    document.querySelectorAll('[data-trend]').forEach(function (b) {
                        b.classList.toggle('active', b.getAttribute('data-trend') === gran);
                    });
                    var d = trendData[gran];
                    chart.data.labels = d.labels;
                    chart.data.datasets[0].data = d.values;
                    chart.update();
                });
            });
        }

        function openCreditModal(selector) {
            var el = typeof selector === 'string' ? document.querySelector(selector) : selector;
            if (el) el.classList.add('active');
        }

        function closeCreditModal(el) {
            if (el) el.classList.remove('active');
        }

        document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                openCreditModal(this.getAttribute('data-open-modal'));
            });
        });

        document.querySelectorAll('.credit-modal').forEach(function (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    closeCreditModal(modal);
                }
            });
        });

        (function () {
            var creditUsed = @json((float) ($kpis['credit_used'] ?? 0));
            var limitInput = document.getElementById('edit_credit_limit');
            var limitHint = document.getElementById('edit_limit_min_hint');

            if (!limitInput) {
                return;
            }

            function formatMoney(n) {
                return '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function refreshLimitHint() {
                if (!limitHint) {
                    return;
                }
                limitHint.textContent = creditUsed > 0
                    ? 'Minimum allocation: ' + formatMoney(creditUsed) + ' (already consumed).'
                    : '';
            }

            limitInput.addEventListener('input', refreshLimitHint);
            limitInput.addEventListener('change', refreshLimitHint);
            refreshLimitHint();
        })();

        if (typeof $ !== 'undefined' && $.fn.DataTable) {
            function escHtml(value) {
                return $('<div>').text(value == null ? '' : String(value)).html();
            }

            var orderFilters = {
                status: '',
                provider_id: ''
            };

            function setChipGroupValue($group, value) {
                $group.find('.chip').removeClass('active');
                if (value) {
                    $group.find('.chip[data-value="' + value + '"]').addClass('active');
                }
            }

            function renderPartnerOrdersPagination(pageInfo) {
                var $pager = $('#partnerOrdersPagination').empty();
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
                            ordersTable.page(page).draw('page');
                        });
                    }
                    $pager.append($a);
                }

                addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);
                for (var i = 0; i < pages; i++) {
                    if (pages > 7 && Math.abs(i - current) > 2 && i !== 0 && i !== pages - 1) {
                        if (i === 1 || i === pages - 2) {
                            $pager.append('<span class="page-btn disabled">…</span>');
                        }
                        continue;
                    }
                    addBtn(String(i + 1), i, i === current, false);
                }
                addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);
            }

            var ordersTable = $('#partnerOrdersHistoryTable').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 10,
                ordering: false,
                searching: false,
                info: false,
                lengthChange: false,
                autoWidth: false,
                dom: 'rt',
                ajax: {
                    url: partnerOrdersListTableUrl,
                    type: 'POST',
                    data: function (d) {
                        d._token = $('meta[name="csrf-token"]').attr('content');
                        d.partner_id = @json((int) $partner->id);
                        d.order_type = 'b2b';
                        d.status = orderFilters.status || '';
                        d.provider_id = orderFilters.provider_id || '';
                        d.sort_by = 'newest';
                    }
                },
                columns: [
                    {
                        data: 'id',
                        className: 'order-id',
                        render: function (data, type) {
                            if (type !== 'display') return data || '';
                            return '<span class="order-id">' + escHtml(data || '-') + '</span>';
                        }
                    },
                    { data: 'customer_html', className: 'customer' },
                    { data: 'plan_name', className: 'balo-text' },
                    { data: 'amount', className: 'balo-text amount' },
                    { data: 'status', className: 'status-col' },
                    {
                        data: 'created_at',
                        className: 'date-added balo-text',
                        render: function (data, type, row) {
                            if (type !== 'display') return data || '';
                            var url = (row && row.view_url) ? row.view_url : '#';
                            return escHtml(data || '-')
                                + ' <a href="' + escHtml(url) + '" class="action-btn" title="View">'
                                + '<i data-lucide="chevron-right"></i></a>';
                        }
                    }
                ],
                columnDefs: [
                    { targets: '_all', defaultContent: '-' }
                ],
                createdRow: function (row, data) {
                    var viewUrl = (data && (data.view_url || (data.DT_RowAttr && data.DT_RowAttr['data-view-url']))) || '';
                    $(row)
                        .addClass('or-row table-row')
                        .attr('data-view-url', viewUrl);
                },
                drawCallback: function () {
                    var api = this.api();
                    var pageInfo = api.page.info();
                    var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                    var to = pageInfo.start + pageInfo.length;
                    if (to > pageInfo.recordsDisplay) {
                        to = pageInfo.recordsDisplay;
                    }
                    $('#partnerOrdersShowingText').html(
                        'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Orders'
                    );
                    renderPartnerOrdersPagination(pageInfo);
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                },
                language: {
                    emptyTable: 'No orders found',
                    zeroRecords: 'No matching orders',
                    processing: 'Loading orders...'
                }
            });

            $('#partnerOrderStatusChips .chip').on('click', function () {
                var val = ($(this).data('value') || '').toString();
                var isActive = $(this).hasClass('active');
                if (isActive) {
                    orderFilters.status = '';
                    setChipGroupValue($('#partnerOrderStatusChips'), '');
                } else {
                    orderFilters.status = val;
                    setChipGroupValue($('#partnerOrderStatusChips'), val);
                }
                ordersTable.page('first').ajax.reload(null, true);
            });

            $('#partnerOrderServiceChips .chip').on('click', function () {
                var val = ($(this).data('value') || '').toString();
                var isActive = $(this).hasClass('active');
                if (isActive) {
                    orderFilters.provider_id = '';
                    setChipGroupValue($('#partnerOrderServiceChips'), '');
                } else {
                    orderFilters.provider_id = val;
                    setChipGroupValue($('#partnerOrderServiceChips'), val);
                }
                ordersTable.page('first').ajax.reload(null, true);
            });
        }
    })();
</script>
<script>
    (function () {
        function money(n) {
            var x = Number(n || 0);
            return '₹' + x.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        var approveModal = document.getElementById('historyApproveCreditModal');
        var approveForm = document.getElementById('historyApproveCreditForm');
        var approveAmount = document.getElementById('history_approved_amount');
        var approveText = document.getElementById('historyApproveCreditText');

        document.querySelectorAll('[data-open-modal="#historyApproveCreditModal"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!approveForm) return;
                approveForm.setAttribute('action', this.getAttribute('data-approve-url') || '#');
                var amount = this.getAttribute('data-requested-amount') || '';
                if (approveAmount) approveAmount.value = amount;
                if (approveText) {
                    approveText.textContent = 'Are you sure you want to approve credit request #'
                        + (this.getAttribute('data-request-id') || '')
                        + ' for ' + money(amount) + '?';
                }
            });
        });

        var rejectForm = document.getElementById('historyRejectCreditForm');
        var rejectReason = document.getElementById('history_rejection_reason');
        var rejectText = document.getElementById('historyRejectCreditText');

        document.querySelectorAll('[data-open-modal="#historyRejectCreditModal"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!rejectForm) return;
                rejectForm.setAttribute('action', this.getAttribute('data-reject-url') || '#');
                if (rejectReason) rejectReason.value = '';
                if (rejectText) {
                    rejectText.textContent = 'Request #' + (this.getAttribute('data-request-id') || '')
                        + ' for ' + money(this.getAttribute('data-requested-amount') || 0)
                        + '. The reason is required and is emailed to the partner.';
                }
            });
        });
    })();
</script>
@endpush