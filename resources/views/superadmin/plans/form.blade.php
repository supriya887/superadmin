@extends('superadmin.layouts.app')

@section('content')
    @php
        $isProviderLocked = ($lockProvider ?? false) || request()->query('source') === 'provider';
        $isMicrosoft = !empty($isMicrosoft) || (isset($provider) && (
            (int) ($provider->id ?? 0) === 2
            || str_contains(strtolower((string) ($provider->name ?? '')), 'microsoft')
            || str_contains(strtolower((string) ($provider->name ?? '')), 'office 365')
            || str_contains(strtolower((string) ($provider->name ?? '')), 'm365')
        ));
    @endphp

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('superadmin.providers.index') }}">Providers</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/providers-variants/' . $provider_id) }}">{{ $provider->name }} Variants</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/plans/' . $provider_id . '/' . $variant_id) }}">Plans</a>
                    <span>/</span>
                    <span>{{ $pageTitle }}</span>
                </p>
            </div>
            <h2>{{ $title }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/plans/' . $provider_id . '/' . $variant_id) }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back to Plans</span>
            </a>
        </div>
    </div>

    <form id="planForm" novalidate>
        @csrf
        <input type="hidden" name="id" value="{{ isset($plan) ? $plan->id : '' }}">
        <input type="hidden" name="variant_id" value="{{ $variant_id ?? 0 }}">
        <input type="hidden" name="provider_id" value="{{ $provider_id }}">

        <section class="common-form">

            <h3>{{ $pageTitle }}</h3>

            <div class="form-grid">
                {{-- SR. NO Column --}}
                @php
                    if (isset($plan)) {
                        $sr_no_val = $plan->sr_no ?? '';
                    } elseif (isset($next_sr_no)) {
                        $sr_no_val = $next_sr_no;
                    } else {
                        $srQuery = \App\Models\Plan::where('provider_id', $provider_id);
                        if (!empty($variant?->id)) {
                            $srQuery->where('variant_id', $variant->id);
                        }
                        $sr_no_val = ((int) $srQuery->max('sr_no')) + 1;
                    }
                @endphp

                <div class="form-group">
                    <label for="sr_no">Sr. No @if(isset($plan))<span>*</span>@endif</label>
                    @if(isset($plan))
                        <input type="number" name="sr_no" id="sr_no" value="{{ $sr_no_val }}" min="1" step="1" required>
                        <small class="refund-info">Change order here, or drag plans on the list page.</small>
                    @else
                        <input type="text" id="sr_no_display" value="{{ $sr_no_val }}" readonly>
                        <input type="hidden" name="sr_no" id="sr_no" value="{{ $sr_no_val }}">
                        <small class="refund-info">Auto-assigned on save (next available number).</small>
                    @endif
                    <div class="text-danger" id="error-sr_no"></div>
                </div>

                <div class="form-group">
                    <label for="provider_select">Select Provider <span>*</span></label>
                    @if($isProviderLocked || isset($plan))
                        <input type="text" value="{{ $provider->name ?? '' }}" readonly>
                        <input type="hidden" name="provider_select" id="provider_select" value="{{ $provider_id }}">
                    @else
                        <select name="provider_select" id="provider_select">
                            @foreach($providers as $item)
                                <option value="{{ $item->id }}" data-has-variant="{{ $item->has_variant }}" {{ (int)$provider_id === (int)$item->id ? 'selected' : '' }}>
                                    {{ $item->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>

                @if($isMicrosoft)
                <div class="form-group">
                    <label for="subscription_type">Subscription Type <span>*</span></label>
                    <select name="subscription_type" id="subscription_type" required>
                        <option value="">Select Type</option>
                        <option value="software" {{ (isset($plan) && $plan->subscription_type == 'software') ? 'selected' : '' }}>
                            Subscription Software
                        </option>
                        <option value="perpetual" {{ (isset($plan) && $plan->subscription_type == 'perpetual') ? 'selected' : '' }}>
                            Perpetual
                        </option>
                    </select>
                    <div class="text-danger" id="error-subscription_type"></div>
                </div>

                @if($isProviderLocked && (($provider->has_variant ?? 'no') === 'yes'))
                    <div class="form-group">
                        <label for="variant_select">Select Variant <span>*</span></label>
                        <input type="text" value="{{ optional($variant)->name ?? 'Master' }}" readonly>
                        <input type="hidden" name="variant_select" id="variant_select" value="{{ $variant_id }}">
                    </div>
                @else
                    <div class="form-group" id="variant_select_wrap" style="display:none;">
                        <label for="variant_select">Select Variant <span>*</span></label>
                        <select name="variant_select" id="variant_select">
                            <option value="0">-- Select Variant --</option>
                        </select>
                    </div>
                @endif

                <!-- Discount Type - Only visible when Subscription Software is selected -->
                <div class="form-group" id="discount_type_wrap" style="{{ (isset($plan) && $plan->subscription_type == 'software') ? '' : 'display:none;' }}">
                    <label for="discount_type">Discount Type <span>*</span></label>
                    <select name="discount_type" id="discount_type">
                        <option value="">Select Discount Type</option>
                        <option value="rebated" {{ (isset($plan) && $plan->discount_type == 'rebated') ? 'selected' : '' }}>
                            Rebated (Discounted)
                        </option>
                        <option value="non_rebated" {{ (isset($plan) && $plan->discount_type == 'non_rebated') ? 'selected' : (!isset($plan) ? 'selected' : '') }}>
                            Non-Rebated (Full Price)
                        </option>
                    </select>
                    <small class="refund-info">Required for Subscription Software — choose Rebated if MSRP is discounted, otherwise Non-Rebated.</small>
                    <div class="text-danger" id="error-discount_type"></div>
                </div>
                @endif

                <div class="form-group">
                    <label for="name">Plan Name <span>*</span></label>
                    <input type="text" name="name" id="name" value="{{ isset($plan) ? $plan->name : '' }}" required placeholder="Enter Plan Name">
                    <div class="text-danger" id="error-name"></div>
                </div>

                <div class="form-group">
                    <label for="slug">Slug <span>*</span></label>
                    <input type="text" name="slug" id="slug" value="{{ isset($plan) ? $plan->slug : '' }}" required placeholder="plan-slug">
                    <div class="text-danger" id="error-slug"></div>
                </div>

                @php
                    $displayActualPrice = '';
                    $displayFinalPrice = '';
                    if (isset($plan)) {
                        $storedActual = (float) ($plan->actual_price ?? 0);
                        $storedPrice = (float) ($plan->price ?? 0);
                        if ($isMicrosoft && $storedActual <= 0 && $storedPrice > 0) {
                            $displayActualPrice = number_format($storedPrice, 2, '.', '');
                            $displayFinalPrice = number_format($storedPrice, 2, '.', '');
                        } else {
                            $displayActualPrice = $storedActual > 0 ? number_format($storedActual, 2, '.', '') : '';
                            $displayFinalPrice = $storedPrice > 0 ? number_format($storedPrice, 2, '.', '') : '';
                        }
                    }
                @endphp
                <div class="form-group">
                    <label for="actual_price">Market Price <span>*</span></label>
                    <input type="number" step="any" name="actual_price" id="actual_price" value="{{ $displayActualPrice }}" required placeholder="0.00">
                    <div class="text-danger" id="error-actual_price"></div>
                </div>

                <div class="form-group">
                    <label for="price">Distributor Price <span>*</span></label>
                    <input type="number" step="any" name="price" id="price" value="{{ $displayFinalPrice }}" required placeholder="0.00" @if($isMicrosoft) readonly @endif>
                    <div class="text-danger" id="error-price"></div>
                </div>

                <div class="form-group">
                    <label for="billing_cycle">Billing Cycle <span>*</span></label>
                    <select name="billing_cycle" id="billing_cycle" required>
                        <option value="monthly" {{ (isset($plan) && $plan->billing_cycle == 'monthly') ? 'selected' : '' }}>Monthly</option>
                        <option value="yearly" {{ (isset($plan) && $plan->billing_cycle == 'yearly') ? 'selected' : '' }}>Yearly</option>
                    </select>
                    <div class="text-danger" id="error-billing_cycle"></div>
                </div>

                <!-- MICROSOFT-SPECIFIC FIELDS -->
                @if($isMicrosoft)
                <div class="form-group refund-reason">
                    <h3 style="margin-bottom: 0;">Microsoft Plan Configuration</h3>
                </div>

                <!-- Discount Percentage - Only visible when Rebated is selected -->
                <div class="form-group" id="discount_percentage_wrap" style="{{ (isset($plan) && $plan->discount_type == 'rebated') ? '' : 'display:none;' }}">
                    <label for="discount_percentage">Discount Percentage <span>*</span></label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <input type="number" step="0.01" name="discount_percentage" id="discount_percentage"
                               value="{{ isset($plan) ? $plan->discount_percentage : '' }}" placeholder="e.g. 10" min="0" max="100">
                        <span>%</span>
                    </div>
                    <small class="refund-info">Discount percentage for rebated pricing (e.g., 10% off)</small>
                    <div class="text-danger" id="error-discount_percentage"></div>
                </div>

                <div class="form-group">
                    <label for="microsoft_product_id">Microsoft Product ID</label>
                    <input type="text" name="microsoft_product_id" id="microsoft_product_id"
                           value="{{ isset($plan) ? $plan->microsoft_product_id : '' }}" placeholder="e.g., MS-PROD-001">
                    <div class="text-danger" id="error-microsoft_product_id"></div>
                </div>

                <!-- Calculated Pricing Display -->
                {{-- <div class="form-group refund-reason" id="pricingPreview" style="{{ (isset($plan) && $plan->subscription_type == 'software') ? '' : 'display:none;' }} padding: 14px 18px; border-radius: 8px; background: #E6F1FD; color: #1E1E1E;">
                    <strong>Pricing Preview:</strong><br>
                    Actual Price: ₹<span id="preview_actual_price">{{ isset($plan) ? number_format($plan->actual_price, 2) : '0.00' }}</span><br>
                    Discount Type: <span id="preview_discount_type">{{ isset($plan) ? ucfirst(str_replace('_', ' ', $plan->discount_type)) : 'None' }}</span><br>
                    Discount: <span id="preview_discount_percentage">{{ isset($plan) ? $plan->discount_percentage : '0' }}</span>%<br>
                    <strong>Final Price: ₹<span id="preview_final_price">{{ isset($plan) ? number_format($plan->getDiscountedPrice(), 2) : '0.00' }}</span></strong>
                </div> --}}

                <!-- Perpetual Info Message -->
                <div class="form-group refund-reason" id="perpetual_info" style="{{ (isset($plan) && $plan->subscription_type == 'perpetual') ? '' : 'display:none;' }} padding: 14px 18px; border-radius: 8px; background: #FEF3C7; color: #92400E;">
                    <strong>Perpetual License:</strong> One-time purchase with no recurring fees. No discounts apply.
                </div>
                @endif
                <!-- END MICROSOFT-SPECIFIC FIELDS -->

                <div class="form-group">
                    <label for="storage">Storage <span>*</span></label>
                    <input type="text" name="storage" id="storage" value="{{ isset($plan) ? $plan->storage : '' }}" required placeholder="e.g. 50 GB">
                    <div class="text-danger" id="error-storage"></div>
                </div>

                <div class="form-group">
                    <label for="limited_offer">Limited Offer <span>*</span></label>
                    <select name="limited_offer" id="limited_offer" required>
                        <option value="0" {{ (isset($plan) && $plan->limited_offer == '0') ? 'selected' : '' }}>No</option>
                        <option value="1" {{ (isset($plan) && $plan->limited_offer == '1') ? 'selected' : '' }}>Yes</option>
                    </select>
                    <div class="text-danger" id="error-limited_offer"></div>
                </div>

                <div class="form-group">
                    <label for="status2">Status <span>*</span></label>
                    <select name="status2" id="status2" required>
                        <option value="1" {{ (isset($plan) && $plan->status == '1') ? 'selected' : '' }}>Active</option>
                        <option value="0" {{ (isset($plan) && $plan->status == '0') ? 'selected' : '' }}>Inactive</option>
                    </select>
                    <div class="text-danger" id="error-status2"></div>
                </div>

                <div class="form-group">
                    <label for="customer_limit">Users Limit <small class="text-muted">(User can add up to X customers)</small></label>
                    <input type="number" name="customer_limit" id="customer_limit" value="{{ isset($plan) ? $plan->customer_limit : '1' }}" required min="1">
                    <div class="text-danger" id="error-customer_limit"></div>
                </div>

                @php
                    $providerDefaultHsn = isset($provider)
                        ? trim((string) ($provider->hsn_sac ?? $provider->sac_code ?? $provider->hsn ?? $provider->sac ?? $provider->hsn_code ?? ''))
                        : '';
                    $planOwnHsn = isset($plan)
                        ? trim((string) ($plan->hsn_sac ?? $plan->sac_code ?? $plan->hsn ?? $plan->sac ?? $plan->hsn_code ?? ''))
                        : '';
                    $hsnSacVal = old('hsn_sac', $planOwnHsn !== '' ? $planOwnHsn : $providerDefaultHsn);
                @endphp
                <div class="form-group">
                    <label for="hsn_sac">SAC / HSN Code</label>
                    <input type="text" name="hsn_sac" id="hsn_sac" value="{{ $hsnSacVal }}" maxlength="20" placeholder="{{ $providerDefaultHsn !== '' ? $providerDefaultHsn : 'e.g. 998315' }}">
                    <small class="refund-info">
                        @if($providerDefaultHsn !== '')
                            Provider default: <strong>{{ $providerDefaultHsn }}</strong> (auto-filled if left blank).
                        @else
                            Used on GST invoices, e-invoices, and Tally sync.
                        @endif
                    </small>
                    <div class="text-danger" id="error-hsn_sac"></div>
                </div>

                <div class="form-group refund-reason">
                    <label for="description">Plan sub heading</label>
                    <textarea name="description" id="description" rows="3" placeholder="plan sub heading">{{ isset($plan) ? $plan->description : '' }}</textarea>
                    <div class="text-danger" id="error-description"></div>
                </div>

                <div class="form-group refund-reason">
                    <label for="features">Plan Features <small class="text-muted">(One per line)</small></label>
                    <textarea name="features" id="features" rows="5" placeholder="Custom & secure business email&#10;150 participant video meetings + recording&#10;2 TB cloud storage per user">{{ isset($plan) ? str_replace('|', "\n", $plan->features) : '' }}</textarea>
                    <small class="refund-info">Features will be automatically converted to bullet points.</small>
                    <div class="text-danger" id="error-features"></div>
                </div>

               @if($isMicrosoft)
                <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label for="apps_select" class="mb-0">Popular Apps / Services</label>
                        <button type="button" class="btn btn-sm btn-primary rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="width: 28px; height: 28px;" id="openAddAppModalBtn" title="Add New App">
                            <i data-lucide="plus" style="width: 16px; height: 16px;"></i>
                        </button>
                    </div>
                    <select id="apps_select" name="apps[]" class="form-control" multiple="multiple">
                        @foreach($apps as $app)
                            <option value="{{ $app->id }}" {{ (isset($selectedApps) && in_array($app->id, $selectedApps)) ? 'selected' : '' }}>
                                {{ $app->name }}
                            </option>
                        @endforeach
                    </select>
                    <div class="text-danger" id="error-apps"></div>
                </div>
                @endif



            </div>

            <div class="submit-wrap">
                <button type="submit" class="submit-btn" id="savePlanBtn">
                    Save Plan
                    <span class="spinner-border spinner-border-sm" role="status" style="display:none;" id="planSpinner"></span>
                </button>
            </div>

        </section>
    </form>

    <!-- Add App Modal -->
    <div class="credit-modal" id="addAppModal" aria-hidden="true">
        <div class="credit-modal-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2>Add New App / Service</h2>
            <form id="quickAppForm">
                @csrf
                <div class="form-group">
                    <label for="quick-app-name">App Name <span>*</span></label>
                    <input type="text" name="name" id="quick-app-name" required placeholder="e.g. Word, Excel">
                    <div class="text-danger" id="quick-error-name"></div>
                </div>
                <div class="form-group" style="margin-top: 14px;">
                    <label for="quick-app-image">App Icon <span>*</span></label>
                    <input type="file" name="image" id="quick-app-image" required>
                    <div class="text-danger" id="quick-error-image"></div>
                </div>
                <input type="hidden" name="status" value="active">
                <div class="submit-wrap">
                    <button type="submit" class="submit-btn" id="saveQuickAppBtn">
                        Save &amp; Add
                        <span class="spinner-border spinner-border-sm" role="status" style="display:none;" id="quickAppSpinner"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
$(function() {
    if (window.lucide) {
        lucide.createIcons();
    }

    // Initialize Select2 multiselect cleanly on #apps_select
    if ($.fn.select2 && $('#apps_select').length) {
        if ($('#apps_select').hasClass('select2-hidden-accessible')) {
            $('#apps_select').select2('destroy');
        }
        $('#apps_select').select2({
            placeholder: 'Select Popular Apps / Services',
            allowClear: true,
            closeOnSelect: false,
            width: '100%'
        });
    }

    // Single input/change validation clearer (strips trailing [] for array inputs like apps[])
    $('#planForm input, #planForm select, #planForm textarea').on('input change', function() {
        const rawName = $(this).attr('name');
        if (rawName) {
            const cleanName = rawName.replace(/\[\]$/, '');
            const errEl = document.getElementById('error-' + cleanName);
            if (errEl) {
                errEl.innerHTML = '';
            }
        }
        $(this).removeClass('border-danger');
    });

    const variantsByProvider = @json($variantsByProvider ?? []);
    const hasVariantByProvider = @json($hasVariantByProvider ?? []);
    const currentProviderId = "{{ (int) $provider_id }}";
    const currentVariantId = "{{ (int) $variant_id }}";
    const isMicrosoft = @json($isMicrosoft ?? false);

    function renderVariantSelect(providerId, selectedVariantId) {
        const variants = variantsByProvider[providerId] || [];
        const hasVariant = !!hasVariantByProvider[providerId];
        const $wrap = $('#variant_select_wrap');
        const $variant = $('#variant_select');
        $variant.empty();

        if (!hasVariant) {
            $wrap.hide();
            return;
        }

        if (variants.length) {
            variants.forEach(item => {
                $variant.append(
                    $('<option>').val(item.id).text(item.name).prop('selected', String(item.id) === String(selectedVariantId))
                );
            });
        } else {
            $variant.append($('<option>').val(0).text('Default').prop('selected', true));
        }

        $wrap.show();
    }

    renderVariantSelect(currentProviderId, currentVariantId);

    $('#openAddAppModalBtn').on('click', function() {
        $('#addAppModal').addClass('active').attr('aria-hidden', 'false');
    });

    $('#addAppModal').on('click', function(e) {
        if (e.target === this) {
            $(this).removeClass('active').attr('aria-hidden', 'true');
        }
    });

    $('#quickAppForm').on('submit', function(e) {
        e.preventDefault();
        $('#saveQuickAppBtn').prop('disabled', true);
        $('#quickAppSpinner').show();
        $('#quickAppForm .text-danger').html('');

        $.ajax({
            url: '{{ route('superadmin.apps.save') }}',
            type: 'POST',
            data: new FormData(this),
            contentType: false,
            cache: false,
            processData: false,
            dataType: 'json',
            success(response) {
                $('#saveQuickAppBtn').prop('disabled', false);
                $('#quickAppSpinner').hide();
                if (response.error) {
                    if (response.name) $('#quick-error-name').html(response.name);
                    if (response.image) $('#quick-error-image').html(response.image);
                } else if (response.success) {
                    const app = response.app;
                    const newOption = new Option(app.name, app.id, true, true);
                    $('#apps_select').append(newOption).trigger('change');
                    $('#addAppModal').removeClass('active').attr('aria-hidden', 'true');
                    $('#quickAppForm')[0].reset();
                    alertify.success(response.success);
                }
            },
            error() {
                $('#saveQuickAppBtn').prop('disabled', false);
                $('#quickAppSpinner').hide();
                alertify.error('An error occurred.');
            }
        });
    });

    $('#name').on('blur', function() {
        let name = $(this).val();
        let currentSlug = $('#slug').val();
        let autoSlug = name.toLowerCase().replace(/ /g, '-').replace(/[^\w-]+/g, '');
        if (!currentSlug || currentSlug === autoSlug) {
            $('#slug').val(autoSlug);
        }
    });

    function clearMicrosoftFieldRequirements() {
        $('#discount_type, #discount_percentage').prop('required', false);
    }

    function syncMicrosoftPriceField() {
        if (!isMicrosoft) return;
        let actualPrice = parseFloat($('#actual_price').val()) || 0;
        let subscriptionType = $('#subscription_type').val();
        let discountType = $('#discount_type').val();
        let discountPercentage = parseFloat($('#discount_percentage').val()) || 0;
        let finalPrice = actualPrice;

        if (subscriptionType === 'software' && discountType === 'rebated' && discountPercentage > 0) {
            finalPrice = actualPrice * (1 - discountPercentage / 100);
        }
        $('#price').val(actualPrice > 0 ? finalPrice.toFixed(2) : '');
    }

    $('#planForm').on('submit', function(e) {
        e.preventDefault();
        clearMicrosoftFieldRequirements();

        if (isMicrosoft) {
            let subscriptionType = ($('#subscription_type').val() || '').trim();
            if (!subscriptionType) {
                alertify.error('Please select Subscription Type.');
                $('#subscription_type').focus();
                return;
            }
            if (subscriptionType === 'software') {
                if (!($('#discount_type').val() || '').trim()) {
                    alertify.error('Please select Rebated or Non-Rebated discount type.');
                    $('#discount_type').focus();
                    return;
                }
                if ($('#discount_type').val() === 'rebated') {
                    let pct = parseFloat($('#discount_percentage').val()) || 0;
                    if (!(pct > 0)) {
                        alertify.error('Enter discount percentage for rebated plans.');
                        $('#discount_percentage').focus();
                        return;
                    }
                }
            } else if (subscriptionType === 'perpetual') {
                $('#discount_type').val('');
                $('#discount_percentage').val('');
            }
            syncMicrosoftPriceField();
        }

        $('#savePlanBtn').prop('disabled', true);
        $('#planSpinner').show();
        $('#planForm .text-danger').html('');
        $('#planForm input, #planForm select, #planForm textarea').removeClass('border-danger');

        $.ajax({
            url: '{{ url('superadmin/plans/save-plan/' . $provider_id . '/' . $variant_id) }}',
            type: 'POST',
            data: new FormData(this),
            contentType: false,
            cache: false,
            processData: false,
            dataType: 'json',
            success(response) {
                $('#savePlanBtn').prop('disabled', false);
                $('#planSpinner').hide();
                if (response.error) {
                    $.each(response, function(key, value) {
                        if (value && key !== 'error' && key !== 'message') {
                            const cleanKey = key.replace(/\[\]$/, '');
                            const errEl = document.getElementById('error-' + cleanKey);
                            if (errEl) errEl.innerHTML = value;
                            $('[name="' + key + '"]').addClass('border-danger');
                        }
                    });
                    alertify.error(response.message || 'Please fix the highlighted fields.');
                } else if (response.success) {
                    alertify.success(response.message || 'Plan saved.');
                    setTimeout(function() {
                        window.location.href = "{{ url('superadmin/plans/' . $provider_id . '/' . $variant_id) }}";
                    }, 1000);
                }
            },
            error(xhr) {
                $('#savePlanBtn').prop('disabled', false);
                $('#planSpinner').hide();
                let msg = 'An error occurred while saving the plan.';
                if (xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.error) {
                        const firstFieldError = Object.keys(xhr.responseJSON).filter(k =>
                            k !== 'error' && k !== 'message' && xhr.responseJSON[k]
                        )[0];
                        if (firstFieldError) {
                            msg = xhr.responseJSON[firstFieldError];
                        }
                    }
                }
                alertify.error(msg);
            }
        });
    });

    @if(!isset($plan) && !$isProviderLocked)
    $('#provider_select').on('change', function() {
        const selectedProviderId = $(this).val();
        if (!selectedProviderId) return;
        const hasVariant = ($(this).find('option:selected').data('has-variant') + '') === 'yes';
        const variants = variantsByProvider[selectedProviderId] || [];
        const variantId = (hasVariant && variants.length) ? variants[0].id : 0;
        window.location.href = "{{ url('superadmin/plans/add-plan') }}/" + selectedProviderId + "/" + variantId;
    });
    @endif

    @if(!$isProviderLocked)
    $('#variant_select').on('change', function() {
        const selectedProviderId = $('#provider_select').val();
        const selectedVariantId = $(this).val() || 0;
        if (!selectedProviderId) return;
        window.location.href = "{{ url('superadmin/plans/add-plan') }}/" + selectedProviderId + "/" + selectedVariantId;
    });
    @endif

    if (isMicrosoft) {
        $('#subscription_type').on('change', function() {
            const subscriptionType = $(this).val();

            if (subscriptionType === 'software') {
                $('#discount_type_wrap').show();
                $('#perpetual_info').hide();
                if (!($('#discount_type').val() || '').trim()) {
                    $('#discount_type').val('non_rebated');
                }
                $('#discount_type').trigger('change');
                syncMicrosoftPriceField();
            } else if (subscriptionType === 'perpetual') {
                $('#discount_type_wrap').hide();
                $('#discount_type').prop('required', false).val('');
                $('#discount_percentage_wrap').hide();
                $('#discount_percentage').prop('required', false).val('');
                $('#pricingPreview').hide();
                $('#perpetual_info').show();

                let actualPrice = parseFloat($('#actual_price').val()) || 0;
                $('#price').val(actualPrice > 0 ? actualPrice.toFixed(2) : '');
            } else {
                $('#discount_type_wrap').hide();
                $('#discount_type').prop('required', false);
                $('#discount_percentage_wrap').hide();
                $('#pricingPreview').hide();
                $('#perpetual_info').hide();
            }
        });

        $('#discount_type').on('change', function() {
            const discountType = $(this).val();

            if (discountType === 'rebated') {
                $('#discount_percentage_wrap').show();
            } else if (discountType === 'non_rebated') {
                $('#discount_percentage_wrap').hide();
                $('#discount_percentage').val('');
                let actualPrice = parseFloat($('#actual_price').val()) || 0;
                $('#price').val(actualPrice.toFixed(2));
            } else {
                $('#discount_percentage_wrap').hide();
                $('#discount_percentage').prop('required', false);
            }
            updatePricingPreview();
        });

        $('#actual_price, #discount_percentage, #discount_type, #subscription_type').on('change keyup', function() {
            updatePricingPreview();
        });

        function updatePricingPreview() {
            const subscriptionType = $('#subscription_type').val();

            if (subscriptionType !== 'software') {
                $('#pricingPreview').hide();
                return;
            }

            let actualPrice = parseFloat($('#actual_price').val()) || 0;
            let discountType = $('#discount_type').val();
            let discountPercentage = parseFloat($('#discount_percentage').val()) || 0;

            if (actualPrice > 0 && discountType) {
                $('#pricingPreview').show();
                $('#preview_actual_price').text(actualPrice.toFixed(2));
                let discountTypeLabel = discountType === 'rebated' ? 'Rebated' : 'Non-Rebated';
                $('#preview_discount_type').text(discountTypeLabel);

                let finalPrice = actualPrice;
                if (discountType === 'rebated' && discountPercentage > 0) {
                    finalPrice = actualPrice * (1 - discountPercentage / 100);
                    $('#preview_discount_percentage').text(discountPercentage);
                    $('#price').val(finalPrice.toFixed(2));
                } else {
                    $('#preview_discount_percentage').text('0');
                    $('#price').val(actualPrice.toFixed(2));
                }
                $('#preview_final_price').text(finalPrice.toFixed(2));
            } else {
                $('#pricingPreview').hide();
            }
        }

        $('#actual_price').on('change keyup', function() {
            let actualPrice = parseFloat($(this).val()) || 0;
            let subscriptionType = $('#subscription_type').val();
            let discountType = $('#discount_type').val();
            let discountPercentage = parseFloat($('#discount_percentage').val()) || 0;

            if (subscriptionType === 'perpetual') {
                $('#price').val(actualPrice.toFixed(2));
            } else if (subscriptionType === 'software' && discountType === 'rebated' && discountPercentage > 0) {
                let finalPrice = actualPrice * (1 - discountPercentage / 100);
                $('#price').val(finalPrice.toFixed(2));
            } else {
                $('#price').val(actualPrice.toFixed(2));
            }
            updatePricingPreview();
        });

        @if(isset($plan))
        setTimeout(function() {
            $('#subscription_type').trigger('change');
            if ('{{ $plan->subscription_type }}' === 'software') {
                setTimeout(function() {
                    $('#discount_type').trigger('change');
                    updatePricingPreview();
                }, 200);
            }
        }, 300);
        @else
        setTimeout(function() {
            if ($('#subscription_type').val() === 'software') {
                $('#subscription_type').trigger('change');
            }
        }, 100);
        @endif
    }
});
</script>
@endpush

