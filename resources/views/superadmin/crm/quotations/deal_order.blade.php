@extends('superadmin.layouts.crm')

@php
$converted = !empty($converted);
$status = strtolower(trim((string) ($order->status ?? 'pending')));
$statusOk = $converted && in_array($status, ['completed', 'paid', 'success', 'active'], true);
$payStatus = strtolower(trim((string) (optional($quotation)->payment_status ?? 'pending')));
if (in_array($payStatus, ['success', 'completed'], true)) {
$payStatus = 'paid';
}
if (!in_array($payStatus, ['paid', 'pending', 'refunded'], true)) {
$payStatus = 'pending';
}
$isRefunded = $payStatus === 'refunded';
if ($isRefunded) {
$statusBadge = 'bg-danger';
$statusLabel = 'Refunded';
} else {
$statusBadge = $converted
? ($statusOk ? 'paid' : ($status === 'cancelled' ? 'bg-danger' : 'bg-warning text-dark'))
: 'bg-warning text-dark';
$statusLabel = $converted
? ($statusOk ? 'Active' : ucfirst($status ?: 'Pending'))
: 'Pending';
}
$lead = optional($quotation)->lead;
$contact = collect(optional($lead)->contacts)->firstWhere('email', optional($quotation)->email);
$mobile = optional($quotation)->mobile ?: (optional($contact)->mobile ?: optional($lead)->mobile);
$gstin = optional($quotation)->gstin;
$hasPoData = !empty($order->po_mode ?? null) || !empty($order->po_number ?? null) || !empty($order->po_document_url ?? null);
$modeLabel = strtolower((string) ($order->po_mode ?? ''));
$poDone = $hasPoData;
// Flow: 1) Generate/Upload PO → 2) Activate (Order Placed)
$placedDone = $converted && $statusOk;
$poSteps = [
['label' => 'PO', 'done' => $poDone],
['label' => 'Order Placed', 'done' => $placedDone],
];
$address = collect([
optional($quotation)->mailing_address,
optional($quotation)->city,
optional($quotation)->state,
optional($quotation)->pincode,
optional($quotation)->country,
])->filter()->implode(', ');
$totals = is_array($totals ?? null) ? $totals : [];
$grandTotal = (float) ($totals['grand_total'] ?? $order->total_amount ?? 0);
$crmUser = auth('crm')->user();
$canSendInvoice = \App\Support\CrmPermissions::canSendInvoice($crmUser);
$isAccountTeam = $crmUser && (
\App\Support\CrmPermissions::roleFamily($crmUser->role ?? null) === 'account_team'
|| \App\Support\CrmPermissions::isAdminRole($crmUser->role ?? null)
);
// Account Manager/Admin → tax; others → proforma
$defaultInvoiceType = $isAccountTeam ? 'tax' : 'proforma';
$sendInvoiceEmail = strtolower(trim((string) (optional($quotation)->email ?: ($order->email ?? ''))));
@endphp

@push('styles')
<style>
    .deal-order-page .deal-order-actions {
        align-items: center;
    }

    .deal-order-page .deal-order-actions .btn {
        align-self: center;
        height: auto;
        white-space: nowrap;
    }

    .deal-order-page .od-label {
        font-size: .75rem;
        color: #6c757d;
        margin-bottom: .15rem;
    }

    .deal-order-page .od-value {
        font-weight: 500;
        word-break: break-word;
    }

    .deal-order-page .od-step-dot {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: .75rem;
        font-weight: 700;
        background: #ced4da;
        color: #6c757d;
    }

    .deal-order-page .od-step-dot.done {
        background: #1e58b4;
        color: #fff;
    }

    .deal-order-page .card {
        background: #fff;
        border-radius: 12px;
    }

    .deal-order-page .card-body {
        padding: 1.25rem;
    }

    .deal-order-page .table> :not(caption)>*>* {
        padding: .65rem .75rem;
        vertical-align: middle;
    }

    .deal-order-page .deal-split {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        align-items: stretch;
    }

    .deal-order-page .deal-split>.deal-customer,
    .deal-order-page .deal-split>.deal-items {
        /* flex: 1 1 320px; */
        /* min-width: 0; */
    }

    .deal-order-page {
        /* width: 100%; */
        min-width: 0;
    }

    .deal-order-page .deal-order-card,
    .deal-order-page .deal-customer>.card,
    .deal-order-page .deal-items>.card {
        min-width: 0;
    }

    .deal-order-page .deal-order-card-body {
        padding: 1.25rem;
    }

    .deal-order-page .deal-order-actions>.btn,
    .deal-order-page .deal-order-activate-form>.btn {
        white-space: nowrap;
    }

    .deal-order-page .deal-order-control {
        max-width: 100%;
    }

    .deal-order-page .deal-order-field-value {
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .deal-order-page .deal-order-table-wrap {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .deal-order-page .deal-order-table {
        min-width: 620px;
    }

    .deal-order-page .deal-order-totals {
        max-width: 340px;
        margin-left: auto;
    }

    .deal-order-page .deal-po-progress-line {
        top: 15px;
    }

    .deal-order-heading {
        width: 100%;
    }

    .deal-order-info {
        min-width: 0;
        flex: 1;
    }

    .deal-order-title-row h5 {
        font-size: 15px;
        font-weight: 700;
        color: #263445;
    }


    .deal-order-heading .lead-top-meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px 16px;
        font-size: 12px;
        color: #64748b;
    }

    .deal-order-actions {
        flex: 0 0 auto;
    }

    .deal-order-actions .add-credit-btn {
        white-space: nowrap;
    }

    @media (max-width: 1199px) {
        .deal-order-actions {
            width: 100%;
            justify-content: flex-start;
        }
    }

    @media (max-width: 575px) {
        .deal-order-actions {
            align-items: stretch;
        }

        .deal-order-actions .add-credit-btn {
            justify-content: center;
        }
    }

    /* Order details - scoped page styling */
    .deal-order-page.deal-order-shell {
        color: #263445;
        background: #f4f8fb;
        overflow-x: clip;
    }

    .deal-order-page,
    .deal-order-page * {
        box-sizing: border-box;
        font-size: 14px;
    }

    .deal-order-page>.row {
        --bs-gutter-x: 1rem;
        --bs-gutter-y: 1rem;
        min-width: 0;
    }

    .deal-order-page .deal-order-title-section {
        margin-bottom: 2px;
    }

    .deal-order-page .deal-order-page-header {
        padding: 2px 0 8px;
        margin-bottom: 4px;
        border: 0;
        background: transparent;
    }

    .deal-order-page .deal-order-page-header h4 {
        color: #1d2b3a;
        font-size: 1.35rem;
        font-weight: 700;
        letter-spacing: -.02em;
    }

    .deal-order-page .breadcrumb {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        padding: 0;
        margin: 5px 0 0;
        list-style: none;
        font-size: .82rem;
    }

    .deal-order-page .breadcrumb-item+.breadcrumb-item::before {
        padding-right: 7px;
        color: #98a4b3;
        content: "/";
    }

    .deal-order-page .breadcrumb a {
        color: #1765ad;
        text-decoration: none;
    }

    .deal-order-page .deal-order-section {
        min-width: 0;
        margin-bottom: 16px !important;
    }

    .deal-order-page .deal-order-card,
    .deal-order-page .deal-customer>.card,
    .deal-order-page .deal-items>.card {
        min-width: 0;
        height: 100%;
        border: 1px solid #e5ebf1 !important;
        border-radius: 10px;
        background: #fff;
        box-shadow: 0 4px 14px rgba(30, 55, 80, .07) !important;
    }

    .deal-order-page .deal-order-card-body {
        min-width: 0;
        padding: 20px;
        /* box-shadow: 0 4px 14px rgba(30, 55, 80, .07) !important; */
    }

    .deal-order-page .deal-order-heading {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
    }

    .deal-order-page .deal-order-title-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .deal-order-page .deal-order-title-row h5 {
        color: #1f2d3d;
        font-size: 1.05rem;
        font-weight: 700;
    }



    .deal-order-page .deal-order-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        max-width: 100%;
    }

    .deal-order-page .deal-order-actions .btn,
    .deal-order-page .deal-order-activate-form .btn {
        white-space: nowrap;
    }

    .deal-order-page .btn {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        gap: 4px;
        border-radius: 6px;
        font-weight: 600;
        text-decoration: none;
    }

    .deal-order-page .deal-order-meta-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px 20px;
        margin: 0;
    }

    .deal-order-page .deal-order-meta-item {
        min-width: 0;
        padding: 0;
    }

    .deal-order-page .deal-order-field-label,
    .deal-order-page .od-label {
        margin-bottom: 5px;
        color: #0355ac;
        font-size: 14px;
        font-weight: 600;
        /* line-height: 1.35; */
    }

    .deal-order-page .deal-order-field-value,
    .deal-order-page .od-value {
        color: #263445;
        font-size: 14px;
        /* font-weight: 600; */
        line-height: 1.5;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .deal-order-page .deal-order-detail-grid {
        display: grid;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
        gap: 16px;
        margin: 0;
    }

    .deal-order-page .deal-customer,
    .deal-order-page .deal-items {
        /* min-width: 0; */
        /* padding: 0; */
    }

    .deal-order-page .deal-order-card-title {
        color: #273647;
        font-size: .94rem;
        font-weight: 700;
    }

    .deal-order-page .deal-order-table-wrap {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .deal-order-page .deal-order-table {
        width: 100%;
        min-width: 600px;
        border-collapse: collapse;
        /* font-size: .82rem; */
    }

    .deal-order-page .deal-order-table th {
        padding: 11px 10px;
        text-align: center;
        color: #374151;
        background: #e0f0ff;
        border-bottom: 1px solid #e7edf2;
        font-size: .7rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .deal-order-page .deal-order-table td {
        padding: 12px 10px;
        border-bottom: 1px solid #edf1f5;
        color: #344254;
        vertical-align: middle;
    }

    .deal-order-page .deal-order-totals-wrap {
        display: flex;
        justify-content: flex-end;
    }

    .deal-order-page .deal-order-totals {
        width: 100%;
        max-width: 340px;
    }

    .deal-order-page .deal-order-totals>div {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        padding: 4px 0;
    }

    .deal-order-page .deal-order-totals .border-top {
        margin-top: 8px;
        padding-top: 12px;
        border-top: 1px solid #e7edf2 !important;
    }

    .deal-order-page .deal-po-heading {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .deal-order-page .deal-po-progress-wrap {
        width: 100%;
    }

    .deal-order-page .deal-po-progress {
        width: 100%;
        max-width: 680px;
        display: flex;
        margin: 0 auto;
        flex-direction: row;
    }

    .deal-order-page .deal-po-progress-line {
        top: 15px;
        height: 2px;
        background: #e4eaf0;
    }

    .deal-order-page .deal-po-step {
        position: relative;
        z-index: 1;
        min-width: 0;
        padding: 0 8px;
        color: #596879;
        background: transparent;
    }

    .deal-order-page .od-step-dot {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        width: 30px;
        height: 30px;
        border: 2px solid #d9e1e9;
        border-radius: 50%;
        background: #fff;
        color: #778493;
        font-size: .8rem;
        font-weight: 700;
    }

    .deal-order-page .od-step-dot.done {
        border-color: #0d6ab8;
        background: #0d6ab8;
        color: #fff;
    }

    .deal-order-page .deal-order-control,
    .deal-order-page .form-control,
    .deal-order-page .form-select {
        max-width: 100%;
        min-height: 36px;
        border: 1px solid #dce4eb;
        border-radius: 6px;
        box-shadow: none;
    }

    .deal-order-page .deal-order-activate-form {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        max-width: 100%;
    }

    .deal-order-page .deal-order-activate-form .deal-order-control {
        width: auto;
        min-width: 135px;
    }

    .deal-order-page .alert {
        border-radius: 8px;
    }

    /* PO Journey */
    .deal-order-section .deal-po-heading h6 {
        font-size: 15px;
        font-weight: 700;
        color: #263445;
    }

    .deal-order-section .deal-po-heading p {
        /* font-size: 12px; */
    }

    /* Horizontal progress */
    .deal-po-progress-wrap {
        max-width: 560px;
        width: 100%;
        margin: 8px auto 28px;
    }

    .deal-po-progress {
        display: flex;
        position: relative;
        align-items: flex-start;
        justify-content: space-between;
        width: 100%;
    }

    .deal-po-progress-line {
        position: absolute;
        height: 2px;
        background: #e2e8f0;
        top: 16px;
        left: 25%;
        right: 25%;
        z-index: 0;
    }

    .deal-po-step {
        position: relative;
        z-index: 1;
        display: flex;
        flex: 1;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 7px;
    }

    .deal-po-step .od-step-dot {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #e2e8f0;
        color: #64748b;
        border: 3px solid #fff;
        font-size: 15px;
    }

    .deal-po-step .od-step-dot.done {
        background: #1672b8;
        color: #fff;
    }

    .deal-po-step-label {
        font-size: 12px;
        color: #64748b;
    }

    .deal-po-step-label.done {
        width: auto;
        color: #334155;
        font-weight: 600;
        background: transparent;
    }

    /* PO details */
    .deal-order-meta-grid {
        border-top: 1px solid #edf0f3;
        padding-top: 20px;
        margin-top: 0;
    }

    .deal-order-field-label {
        font-size: 12px;
        font-weight: 600;
        color: #1769aa;
        margin-bottom: 8px;
    }

    .deal-order-field-value {
        font-size: 13px;
        font-weight: 500;
        color: #263445;
    }

    /* Responsive */
    @media (max-width: 575px) {
        .deal-po-progress-wrap {
            margin-bottom: 22px;
        }

        .deal-po-step-label {
            font-size: 11px;
        }

        .deal-order-meta-grid {
            row-gap: 18px !important;
        }
    }

    @media (max-width: 1199.98px) {
        .deal-order-page .deal-order-meta-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .deal-order-page .deal-order-detail-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 767.98px) {


        .deal-order-page .deal-order-card-body {
            padding: 15px;
        }

        .deal-order-page .deal-order-meta-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px 12px;
        }

        .deal-order-page .deal-order-page-header {
            align-items: flex-start;
        }

        .deal-order-page .deal-order-actions {
            width: 100%;
            align-items: stretch;
        }

        .deal-order-page .deal-order-actions>.btn {
            flex: 1 1 calc(50% - 8px);
        }

        .deal-order-page .deal-order-activate-form {
            width: 100%;
            align-items: stretch;
        }

        .deal-order-page .deal-order-activate-form .deal-order-control,
        .deal-order-page .deal-order-activate-form .btn {
            flex: 1 1 100%;
            width: 100%;
        }

        .deal-order-page .deal-order-totals {
            max-width: 100%;
        }

        .deal-order-page .deal-po-progress-wrap {
            overflow-x: auto;
            justify-content: flex-start;
        }

        .deal-order-page .deal-po-progress {
            min-width: 260px;
        }

    }

    @media (max-width: 420px) {
        .deal-order-page .deal-order-meta-grid {
            grid-template-columns: minmax(0, 1fr);
        }

        .deal-order-page .deal-order-actions>.btn {
            flex-basis: 100%;
        }
    }

    @media (max-width: 767.98px) {
        .deal-order-page .deal-order-card-body {
            padding: 1rem;
        }

        .deal-order-page .deal-order-page-header {
            align-items: flex-start !important;
        }

        .deal-order-page .deal-order-actions {
            align-items: stretch !important;
        }

        .deal-order-page .deal-order-actions>.btn {
            flex: 1 1 auto;
        }

        .deal-order-page .deal-order-activate-form {
            width: 100%;
            align-items: stretch !important;
        }

        .deal-order-page .deal-order-activate-form .deal-order-control {
            flex: 1 1 100%;
            width: 100%;
        }

        .deal-order-page .deal-po-heading {
            align-items: flex-start !important;
        }

        .deal-order-page .deal-po-progress-wrap {
            overflow-x: auto;
            justify-content: flex-start !important;
        }

        .deal-order-page .deal-po-progress {
            min-width: 260px;
        }

        .deal-order-page .deal-order-totals {
            max-width: 100%;
        }

    }
</style>
@endpush

@section('content')
<main class="content deal-order-page deal-order-shell ">
    <div class="row">
        <div class="col-12 mt-2 deal-order-title-section">
            <div class="page-header deal-order-page-header">

                <div>
                    <div class="breadcrumb welcome-text">
                        <p>
                            <a href="{{ route('crm.deals') }}">CRM Deals</a>
                            <span>/</span>
                            <span>#{{ $order->order_no }}</span>
                        </p>
                    </div>

                    <h2>{{ $converted ? 'Order Details' : 'Order Preview' }}</h2>
                </div>

                <div class="back">
                    <a href="{{ route('crm.deals') }}" class="back-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 12H5" />
                            <path d="M12 19l-7-7 7-7" />
                        </svg>
                        <span>Back</span>
                    </a>
                </div>

            </div>
        </div>

        @if (session('success'))
        <div class="col-12">
            <div class="alert paid">{{ session('success') }}</div>
        </div>
        @endif
        @if (session('error'))
        <div class="col-12">
            <div class="alert alert-danger">{{ session('error') }}</div>
        </div>
        @endif
        @if ($errors->any())
        <div class="col-12">
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        </div>
        @endif

        <div class="col-12 mb-3 deal-order-section">
            <div class="card deal-order-card border-0 shadow-sm">
                <div class="card-body deal-order-card-body">
                    <div class="deal-order-heading d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                        <div class="deal-order-info">
                            <div class="deal-order-title-row d-flex flex-wrap align-items-center gap-3 mb-2">
                                <h5 class="mb-0">Order #{{ $order->order_no }}</h5>

                                <span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span>

                                @if (!$isRefunded && $converted && $statusOk)
                                @if ($payStatus === 'paid')
                                <span class="badge paid">Paid</span>
                                @else
                                <span class="badge pending">Pending</span>
                                @endif
                                @endif

                                <span class="badge bg-light text-dark border">CRM</span>
                            </div>

                            <div class="lead-top-meta">
                                <span>Created {{ !empty($order->created_at) ? \Illuminate\Support\Carbon::parse($order->created_at)->format('d M Y') : '—' }}</span>
                                <span>Updated {{ !empty($order->updated_at) ? \Illuminate\Support\Carbon::parse($order->updated_at)->format('d M Y') : '—' }}</span>

                                @if($quotation)
                                <span>Quote {{ $quotation->quotation_no }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="deal-order-actions d-flex flex-wrap align-items-center justify-content-xl-end gap-2">
                            @if(!$placedDone && $quotation)
                            @if(!$hasPoData)
                            <button type="button" class="btn btn-sm btn-success" disabled title="Generate or upload PO first">
                                <i class="ti ti-check me-1"></i> Activate
                            </button>
                            <span class="small text-muted">Step 1: Generate / upload PO below</span>
                            @else
                            <form method="POST" action="{{ route('crm.deals.convert', $quotation) }}"
                                class="deal-order-activate-form d-flex flex-wrap align-items-center gap-2"
                                onsubmit="return confirm('Activate this deal as a CRM order?');">
                                @csrf

                                <label class="small text-muted mb-0" for="start_date">Start Date</label>
                                <input type="date" name="start_date" id="start_date"
                                    class="form-control form-control-sm deal-order-control deal-order-date-control"
                                    value="{{ \Illuminate\Support\Carbon::parse(($quotation->plans[0]['billing_start_date'] ?? null) ?: now())->format('Y-m-d') }}"
                                    required>

                                <label class="small text-muted mb-0" for="billing_cycle">Billing Cycle</label>
                                <select name="billing_cycle" id="billing_cycle"
                                    class="form-select form-select-sm deal-order-control deal-order-cycle-control">
                                    @foreach (['Monthly', 'Quarterly', 'Half Yearly', 'Yearly', '3 Yearly'] as $cycle)
                                    <option value="{{ $cycle }}" {{ ($order->period ?: 'Yearly') === $cycle ? 'selected' : '' }}>
                                        {{ $cycle }}
                                    </option>
                                    @endforeach
                                </select>

                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="ti ti-check me-1"></i> Activate
                                </button>
                            </form>
                            @endif
                            @endif

                            @if($quotation)
                            <a href="{{ route('crm.quotations.serve', $quotation) }}" target="_blank" rel="noopener" class="add-credit-btn">
                                <i data-lucide="file-text"></i>
                                View Quotation
                            </a>

                            @if($isAccountTeam)
                            <a href="{{ route('crm.quotations.invoice', ['quotation' => $quotation, 'type' => 'tax']) }}" target="_blank" rel="noopener" class="add-credit-btn">
                                <i data-lucide="file-text"></i>
                                Tax Invoice
                            </a>

                            <a href="{{ route('crm.quotations.invoice', ['quotation' => $quotation, 'type' => 'proforma']) }}" target="_blank" rel="noopener" class="add-credit-btn">
                                <i data-lucide="file-text"></i>
                                Proforma
                            </a>
                            @else
                            <a href="{{ route('crm.quotations.invoice', ['quotation' => $quotation, 'type' => 'proforma']) }}" target="_blank" rel="noopener" class="add-credit-btn">
                                <i data-lucide="file-text"></i>
                                View Invoice
                            </a>
                            @endif

                            @if($canSendInvoice)
                            <button type="button" class="add-credit-btn"
                                data-modal-open="dealSendInvoiceModal">
                                <i data-lucide="mail"></i>
                                Send Invoice
                            </button>
                            @endif
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 mb-3 deal-order-section">
            <div class="card deal-order-card border-0 shadow-sm">
                <div class="card-body deal-order-card-body">
                    <div class="row g-3 deal-order-meta-grid">
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Order Type</div>
                            <div class="od-value deal-order-field-value">{{ $quotation->dealTypeLabel() }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Plan</div>
                            <div class="od-value deal-order-field-value">{{ $order->plan_name ?: '—' }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Domain</div>
                            <div class="od-value deal-order-field-value">{{ $order->domain_name ?: '—' }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Order</div>
                            <div class="od-value deal-order-field-value">#{{ $order->order_no }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Type</div>
                            <div class="od-value deal-order-field-value">CRM</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Billing Cycle</div>
                            <div class="od-value deal-order-field-value">{{ $order->period ?: 'Yearly' }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Start Date</div>
                            <div class="od-value deal-order-field-value">{{ !empty($order->start_date) ? \Illuminate\Support\Carbon::parse($order->start_date)->format('d-m-Y') : '—' }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Next Renewal</div>
                            <div class="od-value deal-order-field-value">{{ !empty($order->renewal_date) ? \Illuminate\Support\Carbon::parse($order->renewal_date)->format('d-m-Y') : '—' }}</div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Amount</div>
                            <div class="od-value deal-order-field-value">&#8377;{{ number_format($grandTotal, 2) }}</div>
                        </div>
                        @if ($isRefunded || ($converted && $statusOk))
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Payment</div>
                            <div class="od-value deal-order-field-value">
                                @if ($isRefunded)
                                Refunded
                                @elseif ($payStatus === 'paid')
                                Paid
                                @else
                                Pending
                                @endif
                            </div>
                        </div>
                        @endif
                        <div class="col-6 col-md-4 col-xl-2 deal-order-meta-item">
                            <div class="od-label deal-order-field-label">Employee</div>
                            <div class="od-value deal-order-field-value">{{ $order->employee ?: '—' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 mb-3 deal-order-section">
            <div class="deal-split row g-3 deal-order-detail-grid">
                <div class="deal-customer col-12 col-xl-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body deal-order-card-body">
                            <h6 class="deal-order-card-title mb-3">Customer</h6>
                            <div class="fw-semibold fs-5 mb-1">
                                {{ $quotation ? ($quotation->contactNameWithSalutation() ?: ($order->customer_name ?: '—')) : ($order->customer_name ?: '—') }}
                            </div>
                            <div class="small text-muted mb-3">{{ $order->company_name ?: '—' }}</div>
                            <div class="row g-3 lead-info-grid">
                                <div class="col-sm-6">
                                    <div class="od-label deal-order-field-label">Email</div>
                                    <div class="od-value deal-order-field-value">{{ $order->email ?: '—' }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="od-label deal-order-field-label">Mobile</div>
                                    <div class="od-value deal-order-field-value">{{ $mobile ?: '—' }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="od-label deal-order-field-label">Company</div>
                                    <div class="od-value deal-order-field-value">{{ $order->company_name ?: '—' }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="od-label deal-order-field-label">GSTIN</div>
                                    <div class="od-value deal-order-field-value">{{ $gstin ?: '—' }}</div>
                                </div>
                                <div class="col-12">
                                    <div class="od-label deal-order-field-label">Billing address</div>
                                    <div class="od-value deal-order-field-value">{{ $address !== '' ? $address : '—' }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="deal-items col-12 col-xl-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body deal-order-card-body">
                            <h6 class="deal-order-card-title mb-3">Order Items</h6>
                            <div class="table-responsive deal-order-table-wrap">
                                <table class="table table-sm table-hover align-middle mb-0 deal-order-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Item</th>
                                            <th>Description</th>
                                            <th class="text-end">Qty</th>
                                            <th class="text-end">Unit Price</th>
                                            <th class="text-end">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($items as $item)
                                        <tr>
                                            <td>{{ $item['name'] }}</td>
                                            <td class="text-muted">{{ $item['description'] ?: '—' }}</td>
                                            <td class="text-end">{{ (int) $item['quantity'] }}</td>
                                            <td class="text-end">&#8377;{{ number_format((float) $item['unit_price'], 2) }}</td>
                                            <td class="text-end">&#8377;{{ number_format((float) $item['total'], 2) }}</td>
                                        </tr>
                                        @empty
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-3">No line items</td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="deal-order-totals-wrap d-flex justify-content-end mt-3">
                                <div class="deal-order-totals text-end w-100">
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">Subtotal</span>
                                        <span>&#8377;{{ number_format((float) ($totals['sub_total'] ?? 0), 2) }}</span>
                                    </div>
                                    @if (($totals['discount_amount'] ?? 0) > 0)
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">Discount {{ $totals['discount_percent'] ?? 0 }}%</span>
                                        <span>- &#8377;{{ number_format((float) $totals['discount_amount'], 2) }}</span>
                                    </div>
                                    @endif
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">Taxable</span>
                                        <span>&#8377;{{ number_format((float) ($totals['taxable_amount'] ?? 0), 2) }}</span>
                                    </div>
                                    @if (($totals['tax_type'] ?? 'cgst') === 'igst')
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">IGST 18%</span>
                                        <span>&#8377;{{ number_format((float) ($totals['igst_total'] ?? 0), 2) }}</span>
                                    </div>
                                    @else
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">CGST 9%</span>
                                        <span>&#8377;{{ number_format((float) ($totals['cgst_total'] ?? 0), 2) }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between gap-3 small mb-1">
                                        <span class="text-muted">SGST 9%</span>
                                        <span>&#8377;{{ number_format((float) ($totals['sgst_total'] ?? 0), 2) }}</span>
                                    </div>
                                    @endif
                                    <div class="d-flex justify-content-between gap-3 mt-2 pt-2 border-top">
                                        <span class="od-label mb-0">Grand total</span>
                                        <span class="fs-5 fw-semibold">&#8377;{{ number_format($grandTotal, 2) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 mb-3 deal-order-section">
            <div class="common-table-card p-16">

                {{-- Header --}}
                <div class="deal-po-heading d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h6 class="mb-1">PO Journey</h6>
                        <p class="text-muted small mb-0">1) Generate or upload PO · 2) Activate order</p>
                    </div>

                    @if($hasPoData)
                    <a href="{{ route('crm.deals.po', $quotation) }}"
                        target="_blank"
                        rel="noopener"
                        class="add-credit-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                            <path d="M14 2v6h6M8 13h8M8 17h8" />
                        </svg>
                        View PO Document
                    </a>
                    @endif
                </div>

                {{-- Progress --}}
                <div class="deal-po-progress-wrap">
                    <div class="deal-po-progress">
                        <div class="deal-po-progress-line"></div>

                        @foreach ($poSteps as $step)
                        <div class="deal-po-step">
                            <span class="od-step-dot {{ $step['done'] ? 'done' : '' }}">
                                @if($step['done'])
                                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m5 12 4 4L19 6" />
                                </svg>
                                @endif
                            </span>

                            <span class="deal-po-step-label {{ $step['done'] ? 'done' : '' }}">
                                {{ $step['label'] }}
                            </span>
                        </div>
                        @endforeach
                    </div>
                </div>

                @if($hasPoData)

                {{-- PO Details --}}
                <div class="row g-3 deal-order-meta-grid">
                    <div class="col-6 col-md-3">
                        <div class="od-label deal-order-field-label">PO Mode</div>
                        <div class="od-value deal-order-field-value">
                            @if ($modeLabel === 'uploaded')
                            <span class="badge bg-info text-dark">Uploaded</span>
                            @elseif ($modeLabel === 'generated')
                            <span class="badge quotation-sent">Generated</span>
                            @else
                            {{ ucfirst((string) ($order->po_mode ?? '—')) }}
                            @endif
                        </div>
                    </div>

                    <div class="col-6 col-md-3">
                        <div class="od-label deal-order-field-label">PO Number</div>
                        <div class="od-value deal-order-field-value">
                            {{ $order->po_number ?? '—' }}
                        </div>
                    </div>

                    <div class="col-6 col-md-3">
                        <div class="od-label deal-order-field-label">PO Date</div>
                        <div class="od-value deal-order-field-value">
                            {{ !empty($order->po_date) ? \Illuminate\Support\Carbon::parse($order->po_date)->format('d M Y') : '—' }}
                        </div>
                    </div>

                    <div class="col-6 col-md-3">
                        <div class="od-label deal-order-field-label">PO Amount</div>
                        <div class="od-value deal-order-field-value">
                            &#8377;{{ number_format((float) ($order->po_amount ?? 0), 2) }}
                        </div>
                    </div>
                </div>

                @else

                {{-- PO Form --}}
                <form method="POST" action="{{ route('crm.deals.po.save', $quotation) }}"
                    enctype="multipart/form-data">
                    @csrf

                    <div class="mb-3 deal-po-source">
                        <label class="form-label fw-semibold">PO Source</label>

                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                    name="po_mode" id="po_mode_generated"
                                    value="generated" checked>
                                <label class="form-check-label" for="po_mode_generated">
                                    Generate PO
                                </label>
                            </div>

                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                    name="po_mode" id="po_mode_uploaded"
                                    value="uploaded">
                                <label class="form-check-label" for="po_mode_uploaded">
                                    Upload PO (CRM / SAP)
                                </label>
                            </div>
                        </div>

                        <small class="text-muted">
                            Companies using their own CRM/SAP PO can upload a PDF instead of our format.
                        </small>
                    </div>

                    <div class="row g-3 mb-2 deal-po-fields">
                        <div class="col-md-4">
                            <label class="form-label">
                                PO Number <span class="text-muted" id="po_number_hint">(optional)</span>
                            </label>
                            <input type="text" name="po_number" id="po_number_input"
                                class="form-control form-control-sm deal-order-control"
                                placeholder="Leave blank if not available" value="">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">PO Date</label>
                            <input type="date" name="po_date"
                                class="form-control form-control-sm deal-order-control"
                                value="{{ now()->format('Y-m-d') }}">
                        </div>

                        <div class="col-md-4 d-none" id="po_upload_fields">
                            <label class="form-label">Upload PO PDF</label>
                            <input type="file" name="po_document"
                                class="form-control form-control-sm deal-order-control"
                                accept="application/pdf,.pdf">
                        </div>
                    </div>

                    <div class="mt-3">
                        <button type="submit" class="add-credit-btn" id="po_submit_btn">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            Generate PO
                        </button>
                    </div>
                </form>

                @endif
            </div>
        </div>
    </div>{{-- /.row --}}

    @if($quotation && $canSendInvoice)
    <div class="credit-modal deal-order-invoice-modal" id="dealSendInvoiceModal" aria-labelledby="dealSendInvoiceModalLabel" aria-hidden="true">
        <div class="credit-modal-box deal-order-invoice-box">
            <button type="button" class="credit-close" data-modal-close aria-label="Close">&times;</button>
            <h2 id="dealSendInvoiceModalLabel">Send Invoice</h2>
            <form method="POST" action="{{ route('crm.quotations.invoice.send') }}">
                @csrf
                <input type="hidden" name="quotation_id" value="{{ $quotation->id }}">
                @if(!$isAccountTeam)
                <input type="hidden" name="type" value="proforma">
                @endif
                @if($isAccountTeam)
                <div class="deal-order-invoice-field">
                    <label for="deal_invoice_type">Invoice type</label>
                    <select name="type" id="deal_invoice_type">
                        <option value="tax" {{ $defaultInvoiceType === 'tax' ? 'selected' : '' }}>Tax Invoice</option>
                        <option value="proforma" {{ $defaultInvoiceType === 'proforma' ? 'selected' : '' }}>Proforma Invoice</option>
                    </select>
                </div>
                @endif
                <div class="deal-order-invoice-field">
                    <label for="deal_invoice_emails">To</label>
                    <input type="text" name="emails" id="deal_invoice_emails" value="{{ $sendInvoiceEmail }}" placeholder="customer@email.com" required>
                    <div class="deal-order-invoice-hint">Separate multiple emails with commas.</div>
                </div>
                <div class="deal-order-invoice-field">
                    <label for="deal_invoice_cc">Cc <span>(optional)</span></label>
                    <input type="text" name="cc" id="deal_invoice_cc" placeholder="manager@email.com">
                </div>
                <div class="deal-order-invoice-actions">
                    <button type="button" class="deal-order-invoice-cancel" data-modal-close>Cancel</button>
                    <button type="submit" class="submit-btn">Send Invoice</button>
                </div>
            </form>
        </div>
    </div>
    @endif



</main>
@endsection

@push('scripts')
<script>
    (function() {
        var modal = document.getElementById('dealSendInvoiceModal');
        var form = modal && modal.querySelector('form');
        if (!form) return;
        var sending = false;
        form.addEventListener('submit', function(e) {
            var btn = form.querySelector('button[type="submit"]');
            if (sending) {
                e.preventDefault();
                return;
            }
            sending = true;
            window.setTimeout(function() {
                if (!btn) return;
                btn.disabled = true;
                btn.textContent = 'Sending...';
            }, 0);
        });
    })();
</script>
<script>
    (function() {
        var generated = document.getElementById('po_mode_generated');
        var uploaded = document.getElementById('po_mode_uploaded');
        var fields = document.getElementById('po_upload_fields');
        var btn = document.getElementById('po_submit_btn');
        var poInput = document.getElementById('po_number_input');
        var poHint = document.getElementById('po_number_hint');
        if (!generated || !uploaded || !fields || !btn) return;

        function sync() {
            var isUpload = uploaded.checked;
            fields.classList.toggle('d-none', !isUpload);
            if (poInput) {
                poInput.required = isUpload;
                poInput.placeholder = isUpload ? 'From CRM / SAP' : 'Leave blank if not available';
            }
            if (poHint) {
                poHint.textContent = isUpload ? '(required)' : '(optional)';
            }
            btn.innerHTML = isUpload ?
                '<i class="ti ti-upload me-1"></i> Upload PO' :
                '<i class="ti ti-file-plus me-1"></i> Generate PO';
        }
        generated.addEventListener('change', sync);
        uploaded.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
