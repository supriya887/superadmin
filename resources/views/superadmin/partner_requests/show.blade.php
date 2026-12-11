@extends('superadmin.layouts.app')

@push('styles')
<style>
    #approvePartnerModal .form-group,
    #rejectPartnerModal .form-group {
        margin-bottom: 14px;
        text-align: left;
    }

    #approvePartnerModal .form-group label,
    #rejectPartnerModal .form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 14px;
        font-weight: 500;
        color: #4C4C5C;
    }

    #approvePartnerModal .form-group select,
    #approvePartnerModal .form-group input,
    #rejectPartnerModal .form-group textarea {
        width: 100%;
        border: 1px solid #E5E7EB;
        border-radius: 8px;
        padding: 10px 12px;
        font-size: 14px;
        background: #fff;
    }

    #approvePartnerModal .modal-actions,
    #rejectPartnerModal .modal-actions {
        display: flex;
        gap: 10px;
        justify-content: center;
        margin-top: 18px;
    }

    #approvePartnerModal .modal-actions .submit-btn,
    #rejectPartnerModal .modal-actions .submit-btn {
        min-width: 140px;
    }

    #approvePartnerModal .modal-actions .cancel-btn,
    #rejectPartnerModal .modal-actions .cancel-btn {
        min-width: 110px;
        border: 1px solid #DEDEDE;
        background: #fff;
        color: #4C4C5C;
        border-radius: 8px;
        padding: 10px 16px;
        cursor: pointer;
    }

    #rejectPartnerModal .submit-btn {
        background: #F7577E;
    }
</style>
@endpush

@section('content')
@php
    $gstin = $partner->gstin ?? null;
    $partnerName = $partner->first_name ?? $partner->name ?? '—';
    $companyDisplayName = $partner->company_name ?: $partnerName;
    $avatarInitial = strtoupper(substr(trim((string) $companyDisplayName), 0, 1)) ?: 'P';
    $discountTypeLabel = \App\Support\PartnerDiscountType::label($partner->partner_discount_type ?? '');

    $partnerTable = (new \App\Models\Partner())->getTable();
    $partnerConnection = (new \App\Models\Partner())->getConnectionName();
    $partnerSchema = \Illuminate\Support\Facades\Schema::connection($partnerConnection);
    $hasCreditLimit = $partnerSchema->hasTable($partnerTable)
        && $partnerSchema->hasColumn($partnerTable, 'credit_limit');
    $postPaidHeadroom = $hasCreditLimit ? max(0.0, (float) ($partner->credit_limit ?? 0) - (float) $partner->used_credit) : 0.0;

    $showApproveModal = $errors->has('approval_credit_limit')
        || $errors->has('approval_wallet_credit')
        || $errors->has('partner_discount_type');
    $showRejectModal = $errors->has('rejection_reason');
@endphp

<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.list') }}">B2B</a>
                <span>/</span>
                <a href="{{ route('superadmin.partner_requests.index') }}">Partner Approvals</a>
            </p>
        </div>
        <h2>Partner Request Details</h2>
        <p class="request-meta">
            <span>
                <i data-lucide="user-round"></i>
                Request ID: <strong>#{{ $partner->id }}</strong>
            </span>

            <span>
                <i data-lucide="calendar-days"></i>
                Registered on: <strong>{{ $partner->created_at?->format('d M, Y H:i') ?? '—' }}</strong>
            </span>
        </p>
    </div>

    <a href="{{ route('superadmin.partner_requests.index') }}" class="back-btn">
        <i data-lucide="arrow-left"></i>
        <span>Back</span>
    </a>
</div>

@if(!empty($partnerRejected))
    <div class="alert alert-danger mb-3">
        This partner application was <strong>rejected</strong>.
    </div>
@endif

<!-- Top Partner Summary Card -->
<div class="customer-partner">
    <div class="customer">
        <div class="avatar purple">{{ $avatarInitial }}</div>

        <div class="partner-info">
            <div class="partner-head">
                <h5>{{ $companyDisplayName }}</h5>
            </div>

            <div class="partner-meta">
                <span class="partner-user">
                    <i data-lucide="user"></i>
                    {{ $partnerName }}
                </span>
                <span class="partner-id">ID #{{ $partner->id }}</span>
                @if(!empty($partner->status))
                    <span class="badge {{ strtolower((string) $partner->status) === 'approved' || strtolower((string) $partner->status) === 'active' ? 'approved' : 'pending' }}">
                        {{ ucfirst((string) $partner->status) }}
                    </span>
                @endif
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

<!-- Company Information Card -->
<section class="common-table-section">
    <div class="common-table-card partner-request">

        <!-- Card Header -->
        <div class="company-info-header">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="building-2"></i>
                </span>
                <h3>Company Information</h3>
            </div>
        </div>

        <!-- Identity -->
        <div class="company-info-section">
            <h4>Identity</h4>

            <div class="company-info-grid">
                <div class="info-item">
                    <span>Partner Name</span>
                    <strong>{{ $partnerName }}</strong>
                </div>

                <div class="info-item">
                    <span>Company Name</span>
                    <strong>{{ $partner->company_name ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Legal Name</span>
                    <strong>{{ $partner->legal_name ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Trade Name</span>
                    <strong>{{ $partner->trade_name ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Discount Type</span>
                    <strong>{{ $discountTypeLabel ?: '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Partner Status</span>
                    <strong>{{ $partner->status ? ucfirst((string) $partner->status) : '—' }}</strong>
                </div>
            </div>
        </div>

        <!-- Tax & Compliance -->
        <div class="company-info-section">
            <h4>Tax &amp; Compliance</h4>

            <div class="company-info-grid">
                <div class="info-item">
                    <span>GSTIN</span>
                    <div class="info-value-inline">
                        <strong>{{ $gstin ?? '—' }}</strong>
                        @if(!empty($partner->gst_status))
                            <em class="{{ strtolower((string) $partner->gst_status) === 'active' ? 'status-active' : '' }}">
                                {{ $partner->gst_status }}
                            </em>
                        @endif
                    </div>
                </div>

                <div class="info-item">
                    <span>PAN</span>
                    <strong>{{ $partner->pan_no ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Email Verified</span>
                    <strong>{{ (int) ($partner->email_verified ?? 0) === 1 ? 'Yes — Verified' : 'No' }}</strong>
                </div>
            </div>
        </div>

        <!-- Contact & Location -->
        <div class="company-info-section">
            <h4>Contact &amp; Location</h4>

            <div class="company-info-grid">
                <div class="info-item">
                    <span>Mobile</span>
                    <strong>{{ $partner->mobile ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Company Address</span>
                    <strong>{{ $partner->company_address ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>GST Address</span>
                    <strong>{{ $partner->address ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Country</span>
                    <strong>{{ $partner->country ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>State</span>
                    <strong>{{ $partner->state ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>City</span>
                    <strong>{{ $partner->city ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Postcode</span>
                    <strong>{{ $partner->postcode ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Pincode</span>
                    <strong>{{ $partner->pincode ?? '—' }}</strong>
                </div>
            </div>
        </div>

        <!-- Business Information -->
        <div class="company-info-section">
            <h4>Business Information</h4>

            <div class="company-info-grid">
                <div class="info-item">
                    <span>Constitution</span>
                    <strong>{{ $partner->constitution ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Nature of Business</span>
                    <strong>{{ $partner->nature_of_business ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Registration Date</span>
                    <strong>{{ $partner->registration_date ?? '—' }}</strong>
                </div>

                <div class="info-item">
                    <span>Last Updated (GST)</span>
                    <strong>{{ $partner->last_updated ?? '—' }}</strong>
                </div>
            </div>
        </div>

        <!-- Footer Actions (Pending Approval) -->
        @if(!empty($partnerPending))
        <div class="company-info-actions">
            <button type="button" class="company-approve-btn" id="openApprovePartnerModal">
                Approve
            </button>

            <button type="button" class="company-reject-btn" id="openRejectPartnerModal">
                Reject
            </button>
        </div>
        @endif

    </div>
</section>

<!-- Credit Allocation Section (Approved Partners) -->
@if($hasCreditLimit && !empty($partnerApproved))
<section class="common-table-section">
    <div class="common-table-card partner-request">
        <div class="company-info-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="company-info-title">
                <span class="company-info-icon">
                    <i data-lucide="wallet"></i>
                </span>
                <h3>Credit Allocation</h3>
            </div>
            <span class="text-muted small">One purchase quota. Paying invoices does not restore available balance.</span>
        </div>

        <div class="company-info-section">
            <div class="company-info-grid">
                <div class="info-item">
                    <span>Credit Allocation</span>
                    <strong>₹{{ number_format((float) ($partner->credit_limit ?? 0), 2) }}</strong>
                </div>

                <div class="info-item">
                    <span>Consumed</span>
                    <strong>₹{{ number_format((float) $partner->used_credit, 2) }}</strong>
                </div>

                <div class="info-item">
                    <span>Available Balance</span>
                    <strong class="text-success">₹{{ number_format($postPaidHeadroom, 2) }}</strong>
                </div>
            </div>
        </div>

        <div class="company-info-section">
            <h4>Allocation Change History</h4>
            <p class="text-muted small mb-3">Admin increases / changes to credit allocation.</p>

            <div class="table-responsive border rounded">
                <table class="table table-sm table-striped mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Change</th>
                            <th>Admin</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($manualCreditHistory ?? [] as $row)
                            <tr>
                                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y, H:i') }}</td>
                                <td class="text-nowrap {{ !empty($row->is_decrease) ? 'text-danger' : 'text-success' }}">
                                    {{ !empty($row->is_decrease) ? '−' : '+' }}₹{{ number_format((float) $row->amount, 2) }}
                                </td>
                                <td class="text-nowrap">{{ $row->admin_name ?? '—' }}</td>
                                <td>{{ $row->description }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">No allocation changes yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endif

<!-- Approve & Reject Modals (new UI credit-modal pattern) -->
@if(!empty($partnerPending))
    @php
        $selectedDiscountType = strtolower(trim((string) old('partner_discount_type', $partner->partner_discount_type ?? '')));
    @endphp

    <div class="credit-modal {{ $showApproveModal ? 'active' : '' }}" id="approvePartnerModal">
        <div class="credit-modal-box approve-credit-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2>Approve partner</h2>
            <p class="credit-info">Optional credit allocation sets purchase quota. Leave blank or 0 to approve without initial allocation.</p>

            <form method="post" action="{{ route('superadmin.partner_requests.approve', $partner->id) }}" id="approvePartnerForm">
                @csrf
                <div class="form-group">
                    <label for="partner_discount_type">Discount type <span style="color:#F7577E">*</span></label>
                    <select name="partner_discount_type" id="partner_discount_type" required>
                        <option value="" disabled {{ $selectedDiscountType === '' ? 'selected' : '' }}>Select discount type</option>
                        @foreach(\App\Support\PartnerDiscountType::options() as $value => $label)
                            <option value="{{ $value }}" {{ $selectedDiscountType === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('partner_discount_type')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="approval_wallet_credit">Credit allocation (₹) <span style="color:#9BA6B7;font-weight:400">(optional)</span></label>
                    <input type="number" step="0.01" min="0" name="approval_wallet_credit" id="approval_wallet_credit"
                           value="{{ old('approval_wallet_credit', old('approval_credit_limit', '')) }}"
                           placeholder="e.g. 100000">
                    <input type="hidden" name="approval_credit_limit" id="approval_credit_limit"
                           value="{{ old('approval_credit_limit', old('approval_wallet_credit', '0')) }}">
                    @error('approval_wallet_credit')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                    @error('approval_credit_limit')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>

                <div class="modal-actions">
                    <button type="button" class="submit-btn" data-modal-close>Cancel</button>
                    <button type="submit" class="submit-btn">Save &amp; approve</button>
                </div>
            </form>
        </div>
    </div>

    <div class="credit-modal {{ $showRejectModal ? 'active' : '' }}" id="rejectPartnerModal">
        <div class="credit-modal-box reject-credit-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2>Reject this partner?</h2>
            <p class="credit-info">The partner will be rejected and notified by email.</p>

            <form method="post" action="{{ route('superadmin.partner_requests.reject', $partner->id) }}" id="rejectPartnerForm">
                @csrf
                <div class="form-group reject-reason">
                    <label for="rejection_reason">Rejection reason</label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="4" placeholder="Explain why this application is being rejected (optional)">{{ old('rejection_reason') }}</textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="submit-btn" data-modal-close>Cancel</button>
                    <button type="submit" class="submit-btn">Submit rejection</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
    (function () {
        function onReady(fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn);
                return;
            }
            fn();
        }

        function openModal(id) {
            var el = document.getElementById(id);
            if (el) el.classList.add('active');
        }

        function closeModal(el) {
            if (!el) return;
            var modal = el.classList.contains('credit-modal') ? el : el.closest('.credit-modal');
            if (modal) modal.classList.remove('active');
        }

        onReady(function () {
            if (window.lucide) {
                lucide.createIcons();
            }

            @if(session('info'))
                if (typeof alertify !== 'undefined') {
                    alertify.message(@json(session('info')));
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'info', title: @json(session('info')), toast: true, position: 'top-end', showConfirmButton: false, timer: 5000 });
                }
            @endif
            @if(session('warning'))
                if (typeof alertify !== 'undefined') {
                    alertify.notify(@json(session('warning')), 'warning', 8);
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: @json(session('warning')), toast: true, position: 'top-end', showConfirmButton: false, timer: 7000 });
                }
            @endif
            @if($errors->has('credit_limit'))
                if (typeof alertify !== 'undefined') {
                    alertify.error(@json($errors->first('credit_limit')));
                }
            @endif
            @if($errors->has('manual_credit_amount') || $errors->has('manual_credit_note'))
                if (typeof alertify !== 'undefined') {
                    @if($errors->has('manual_credit_amount'))
                        alertify.error(@json($errors->first('manual_credit_amount')));
                    @endif
                    @if($errors->has('manual_credit_note'))
                        alertify.error(@json($errors->first('manual_credit_note')));
                    @endif
                }
            @endif
            @if($errors->has('approval_credit_limit') || $errors->has('approval_wallet_credit') || $errors->has('partner_discount_type'))
                if (typeof alertify !== 'undefined') {
                    @if($errors->has('approval_credit_limit'))
                        alertify.error(@json($errors->first('approval_credit_limit')));
                    @endif
                    @if($errors->has('approval_wallet_credit'))
                        alertify.error(@json($errors->first('approval_wallet_credit')));
                    @endif
                    @if($errors->has('partner_discount_type'))
                        alertify.error(@json($errors->first('partner_discount_type')));
                    @endif
                }
            @endif

            var openApproveBtn = document.getElementById('openApprovePartnerModal');
            var openRejectBtn = document.getElementById('openRejectPartnerModal');
            if (openApproveBtn) {
                openApproveBtn.addEventListener('click', function () {
                    openModal('approvePartnerModal');
                });
            }
            if (openRejectBtn) {
                openRejectBtn.addEventListener('click', function () {
                    openModal('rejectPartnerModal');
                });
            }

            document.querySelectorAll('#approvePartnerModal [data-modal-close], #rejectPartnerModal [data-modal-close]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    closeModal(btn);
                });
            });

            ['approvePartnerModal', 'rejectPartnerModal'].forEach(function (id) {
                var modal = document.getElementById(id);
                if (!modal) return;
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) {
                        modal.classList.remove('active');
                    }
                });
            });

            var rejectForm = document.getElementById('rejectPartnerForm');
            if (rejectForm && typeof Swal !== 'undefined') {
                rejectForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var reason = (rejectForm.querySelector('[name="rejection_reason"]') || {}).value || '';
                    Swal.fire({
                        title: 'Send rejection?',
                        html: reason.trim()
                            ? 'The partner will be rejected and a rejection email will be sent with your reason.'
                            : 'The partner will be rejected and a rejection email will be sent (no reason text).',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: 'Yes, reject',
                        cancelButtonText: 'Back'
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            HTMLFormElement.prototype.submit.call(rejectForm);
                        }
                    });
                });
            }

            var approveForm = document.getElementById('approvePartnerForm');
            if (approveForm) {
                var walletCreditInput = document.getElementById('approval_wallet_credit');
                var creditLimitInput = document.getElementById('approval_credit_limit');
                var syncApprovalAmounts = function () {
                    if (walletCreditInput && creditLimitInput) {
                        creditLimitInput.value = walletCreditInput.value;
                    }
                };

                if (walletCreditInput) {
                    walletCreditInput.addEventListener('input', syncApprovalAmounts);
                    walletCreditInput.addEventListener('change', syncApprovalAmounts);
                }

                approveForm.addEventListener('submit', syncApprovalAmounts);
                syncApprovalAmounts();
            }
        });
    })();
</script>
@endpush