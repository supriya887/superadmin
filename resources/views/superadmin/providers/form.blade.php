@extends('superadmin.layouts.app')

@section('content')
<div class="page-header">
    <div class="">
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.providers.index') }}">Providers</a>
                <span>/</span>
                <span>{{ $pageTitle }}</span>
            </p>
        </div>
        <h2>{{ $title }}</h2>
    </div>
    <div class="back">
        <a href="{{ route('superadmin.providers.index') }}" class="back-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 12H5" />
                <path d="M12 19l-7-7 7-7" />
            </svg>
            <span>Back</span>
        </a>
    </div>
</div>

<form id="form">
    @csrf
    <input type="hidden" name="id" id="id" value="{{ isset($update) ? $update->id : '' }}">

    <section class="common-form">

        <h3>{{ $pageTitle }}</h3>

        <div class="form-grid">

            <div class="form-group">
                <label>Name <span>*</span></label>
                <input type="text" name="name" id="name"
                    value="{{ isset($update) ? $update->name : '' }}"
                    placeholder="e.g. Google Workspace">
                <div class="text-danger" id="error-name"></div>
            </div>

            <div class="form-group">
                <label>Slug <small class="text-muted">(auto-generated if blank)</small></label>
                <input type="text" name="slug" id="slug"
                    value="{{ isset($update) ? $update->slug : '' }}"
                    placeholder="e.g. google-workspace">
                <div class="text-danger" id="error-slug"></div>
            </div>

            <div class="form-group">
                <label>Type <span>*</span></label>
                <select name="type" id="type">
                    <option value="">-- Select Type --</option>
                    <option value="email"
                        {{ isset($update) && $update->type == 'email' ? 'selected' : '' }}>EMAIL</option>
                    {{-- <option value="cloud"
                        {{ isset($update) && $update->type == 'cloud' ? 'selected' : '' }}>CLOUD</option>
                    <option value="saas"
                        {{ isset($update) && $update->type == 'saas' ? 'selected' : '' }}>SAAS</option> --}}
                </select>
                <div class="text-danger" id="error-type"></div>
            </div>

            <div class="form-group">
                <label>Status <span>*</span></label>
                <select name="status2" id="status2">
                    <option value="active"
                        {{ !isset($update) || $update->status == 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive"
                        {{ isset($update) && $update->status == 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
                <div class="text-danger" id="error-status2"></div>
            </div>

            <div class="form-group">
                <label>Has Variant <span>*</span></label>
                <select name="has_variant" id="has_variant">
                    <option value="no"
                        {{ isset($update) && $update->has_variant == 'no' ? 'selected' : '' }}>No</option>
                    <option value="yes"
                        {{ isset($update) && $update->has_variant == 'yes' ? 'selected' : '' }}>Yes</option>
                </select>
                <div class="text-danger" id="error-has_variant"></div>
            </div>

            <div class="form-group">
                <label>Transfer Type <span>*</span></label>
                <select name="transfer_type" id="transfer_type">
                    <option value="">-- Select Transfer Type --</option>
                    <option value="code"
                        {{ isset($update) && $update->transfer_type == 'code' ? 'selected' : '' }}>Code</option>
                    <option value="link"
                        {{ isset($update) && $update->transfer_type == 'link' ? 'selected' : '' }}>Link</option>
                </select>
                <div class="text-danger" id="error-transfer_type"></div>
            </div>

            <div class="form-group" id="transfer_detail_wrapper" style="{{ isset($update) && in_array($update->transfer_type ?? '', ['code', 'link'], true) ? '' : 'display:none;' }}">
                <label><span id="transfer_detail_label" style="color:inherit;">{{ isset($update) ? ($update->transfer_type === 'code' ? 'Transfer Code' : ($update->transfer_type === 'link' ? 'Transfer Link' : 'Transfer Detail')) : 'Transfer Detail' }}</span> <span>*</span></label>
                <input type="text" name="transfer_detail" id="transfer_detail"
                    value="{{ isset($update) ? $update->transfer_detail : '' }}">
                <div class="text-danger" id="error-transfer_detail"></div>
            </div>

            <div class="form-group">
                <label>Website URL</label>
                <input type="url" name="website_url" id="website_url"
                    value="{{ isset($update) ? $update->website_url : '' }}"
                    placeholder="https://example.com">
                <div class="text-danger" id="error-website_url"></div>
            </div>

            @php
                $providerHsnVal = old('hsn_sac', isset($update) ? ($update->hsn_sac ?? $update->sac_code ?? $update->hsn ?? $update->sac ?? $update->hsn_code ?? '') : '');
            @endphp
            <div class="form-group">
                <label>HSN / SAC Code</label>
                <input type="text" name="hsn_sac" id="hsn_sac"
                    value="{{ $providerHsnVal }}"
                    maxlength="20" placeholder="e.g. 998315">
                <small class="refund-info">Default HSN/SAC fallback for plans under this provider.</small>
                <div class="text-danger" id="error-hsn_sac"></div>
            </div>

            <div class="form-group">
                <label>Logo</label>
                @if(isset($update) && $update->logo)
                    @php($editLogoFile = basename(str_replace('\\', '/', trim((string) $update->logo))))
                    <div class="mb-2">
                        <img src="{{ $editLogoFile !== '' ? route('superadmin.providers.logo', ['filename' => $editLogoFile]) : asset('storage/app/public/' . $update->logo) }}"
                             alt="Logo"
                             style="height: 48px; border-radius: 4px; border: 1px solid #ddd;">
                        <small class="refund-info">Upload a new file to replace.</small>
                    </div>
                @endif
                <input type="file" name="logo" id="logo" accept="image/*">
                <div class="text-danger" id="error-logo"></div>
            </div>

            <div class="form-group refund-reason">
                <label>Description</label>
                <textarea name="description" id="description"
                    rows="3" placeholder="Short description of this provider">{{ isset($update) ? $update->description : '' }}</textarea>
                <div class="text-danger" id="error-description"></div>
            </div>

        </div>

        <div class="submit-wrap">
            <button type="submit" class="submit-btn" id="submit">
                <span class="spinner-border spinner-border-sm" id="spinner" style="display:none" role="status" aria-hidden="true"></span>
                {{ isset($update) ? 'Update' : 'Save' }}
            </button>
        </div>

    </section>
</form>
@endsection

@push('scripts')
<script type="text/javascript">
    $(document).ready(function () {
        formSubmit('{{ route('superadmin.providers.save') }}', '{{ route('superadmin.providers.index') }}', 'form');

        @if(!isset($update))
        var slugManual = false;
        $('#name').on('input', function () {
            if (!slugManual) {
                $('#slug').val($(this).val().toLowerCase().trim()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/\s+/g, '-')
                    .replace(/-+/g, '-'));
            }
        });
        $('#slug').on('input', function () {
            slugManual = $(this).val().length > 0;
        });
        @endif

        select2NoSearch('type',          '-- Select Type --');
        select2NoSearch('auth_type',     '-- Select Auth Type --');
        select2NoSearch('status',        'Status');
        select2NoSearch('transfer_type', '-- Select Transfer Type --');

        function syncTransferDetailLabel() {
            var v = $('#transfer_type').val();
            if (v === 'code') {
                $('#transfer_detail_label').text('Transfer Code');
            } else if (v === 'link') {
                $('#transfer_detail_label').text('Transfer Link');
            } else {
                $('#transfer_detail_label').text('Transfer Detail');
            }
        }

        $('#transfer_type').on('change', function () {
            var v = $(this).val();
            syncTransferDetailLabel();
            if (v === 'code' || v === 'link') {
                $('#transfer_detail_wrapper').slideDown();
            } else {
                $('#transfer_detail_wrapper').slideUp();
                $('#transfer_detail').val('');
            }
        });
        syncTransferDetailLabel();
    });
</script>
@endpush
