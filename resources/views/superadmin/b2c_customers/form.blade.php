@extends('superadmin.layouts.app')

@section('content')
@php
    $restrictedEdit = isset($user);
    $showGstinDerived = $restrictedEdit && !empty($user->gstin);
    $statusVal = (string) (old('status2', $user->status ?? '1'));
    $pageHeading = isset($user) ? 'Edit Customer' : 'Add New Customer';
@endphp

<div class="page-header">
    <div class="">
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ url('superadmin/b2c-customers-list') }}">B2C</a>
                <span>/</span>
                <a href="{{ url('superadmin/b2c-customers-list') }}">Customers</a>
            </p>
        </div>
        <h2>{{ $pageHeading }}</h2>
    </div>
    <div class="back">
        <a href="{{ url('superadmin/b2c-customers-list') }}" class="back-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 12H5"/>
                <path d="M12 19l-7-7 7-7"/>
            </svg>
            <span>Back</span>
        </a>
    </div>
</div>

<!--========================== Customers ===========================-->
<form id="customerForm" method="POST">
    @csrf
    @if(isset($user))
        <input type="hidden" name="id" value="{{ $user->id }}">
    @endif

    <section class="common-form">

        <h3>Contact Details</h3>

        <div class="form-grid">

            <div class="form-group">
                <label for="name">Name <span>*</span></label>
                <input type="text" name="name" id="name" placeholder="Enter Name" value="{{ old('name', $user->name ?? '') }}">
                <div class="text-danger fs-xs" id="error-name"></div>
            </div>

            <div class="form-group">
                <label for="email">Email <span>*</span></label>
                <input type="email" name="email" id="email" placeholder="Enter Email" value="{{ old('email', $user->email ?? '') }}">
                <div class="text-danger fs-xs" id="error-email"></div>
            </div>

            <div class="form-group">
                <label for="mobile">Mobile Number <span>*</span></label>
                <div class="phone-group">
                    <div class="select-wrap">
                        <select aria-label="Country code">
                            <option selected>+91</option>
                        </select>
                    </div>
                    <input type="text" name="mobile" id="mobile" placeholder="Enter Mobile Number" value="{{ old('mobile', $user->mobile ?? '') }}">
                </div>
                <div class="text-danger fs-xs" id="error-mobile"></div>
            </div>

            <div class="form-group">
                <label for="status2">Customer Status <span>*</span></label>
                <select name="status2" id="status2">
                    <option value="1" {{ $statusVal === '1' || $statusVal === '' ? 'selected' : '' }}>Active</option>
                    <option value="0" {{ $statusVal === '0' ? 'selected' : '' }}>Inactive</option>
                </select>
                <div class="text-danger fs-xs" id="error-status2"></div>
            </div>

        </div>

        <br>

        <h3>Company Details</h3>

        <div class="form-grid">

            <div class="form-group">
                <label for="gstin">GSTIN <span>*</span></label>
                <div class="gstin-group">
                    <input type="text" name="gstin" id="gstin" maxlength="15" autocomplete="off"
                           style="text-transform: uppercase;"
                           placeholder="15-character GSTIN (e.g. 22AAAAA0000A1Z5)"
                           value="{{ old('gstin', $user->gstin ?? '') }}" @if($restrictedEdit) readonly @endif>
                    @if(!$restrictedEdit)
                        <button type="button" id="gstinSearchBtn">
                            <span class="spinner-border spinner-border-sm" id="gstin_spinner" role="presentation" style="display:none;" aria-hidden="true"></span>
                            Search
                        </button>
                    @endif
                </div>
                <small class="refund-info">Details load automatically when you leave this field (valid format required).</small>
                <div class="text-danger fs-xs" id="error-gstin"></div>
            </div>

            <div id="b2c_gstin_derived_fields" style="{{ $showGstinDerived ? 'display: contents;' : 'display: none;' }}">

                <div class="form-group">
                    <label for="company_name">Company Name <span>*</span></label>
                    <input type="text" name="company_name" id="company_name" placeholder="Company Name" value="{{ old('company_name', $user->company_name ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-company_name"></div>
                </div>

                <div class="form-group">
                    <label for="pan_no">PAN No. <span>*</span></label>
                    <input type="text" name="pan_no" id="pan_no" placeholder="PAN No." value="{{ old('pan_no', $user->pan_no ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-pan_no"></div>
                </div>

                <div class="form-group">
                    <label for="company_address">Company Address <span>*</span></label>
                    <input type="text" name="company_address" id="company_address" placeholder="Company Address" value="{{ old('company_address', $user->company_address ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-company_address"></div>
                </div>

                <div class="form-group">
                    <label for="country">Country <span>*</span></label>
                    <input type="text" name="country" id="country" placeholder="Enter Country" value="{{ old('country', $user->country ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-country"></div>
                </div>

                <div class="form-group">
                    <label for="state">State <span>*</span></label>
                    <input type="text" name="state" id="state" placeholder="Enter State" value="{{ old('state', $user->state ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-state"></div>
                </div>

                <div class="form-group">
                    <label for="city">City <span>*</span></label>
                    <input type="text" name="city" id="city" placeholder="Enter City" value="{{ old('city', $user->city ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-city"></div>
                </div>

                <div class="form-group">
                    <label for="postcode">Pincode <span>*</span></label>
                    <input type="text" name="postcode" id="postcode" placeholder="Enter Pincode" value="{{ old('postcode', $user->postcode ?? '') }}" readonly>
                    <div class="text-danger fs-xs" id="error-postcode"></div>
                </div>

            </div>

        </div>

        <div class="submit-wrap">
            <button type="submit" class="submit-btn" id="submitBtn">
                <span class="spinner-border spinner-border-sm" id="spinner" style="display:none;"></span>
                {{ isset($user) ? 'Save Changes' : 'Create Profile' }}
            </button>
        </div>

    </section>
</form>
@endsection

@push('scripts')
<script>
    $(document).ready(function () {
        var GSTIN_REGEX = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/;
        var restrictedEdit = @json($restrictedEdit);
        var lastFetchedGstin = null;

        function normalizeGstin(v) {
            return $.trim(v || '').toUpperCase();
        }

        function validateGstinFormat(gstin) {
            if (!gstin || gstin.length !== 15) {
                return 'GSTIN must be exactly 15 characters.';
            }
            if (!GSTIN_REGEX.test(gstin)) {
                return 'Please enter a valid GSTIN (e.g. 22AAAAA0000A1Z5).';
            }
            return null;
        }

        function setGstinError(msg) {
            if (msg) {
                $('#error-gstin').text(msg).show();
                $('#gstin').addClass('is-invalid');
            } else {
                $('#error-gstin').text('').hide();
                $('#gstin').removeClass('is-invalid');
            }
        }

        function showSpinner(show) {
            $('#gstin_spinner').toggle(!!show);
        }

        function clearDerivedValues() {
            $('#pan_no').val('');
            $('#company_name').val('');
            $('#company_address').val('');
            $('#country').val('');
            $('#state').val('');
            $('#city').val('');
            $('#postcode').val('');
        }

        function hideDerivedSection() {
            $('#b2c_gstin_derived_fields').css('display', 'none');
            if (!restrictedEdit) {
                clearDerivedValues();
            }
        }

        function showDerivedSection() {
            $('#b2c_gstin_derived_fields').css('display', 'contents');
        }

        function applyGstinResponse(response) {
            $('#company_name').val(response.company_name || '');
            $('#company_address').val(response.company_address || '');
            $('#country').val(response.country || '');
            $('#state').val(response.state || '');
            $('#city').val(response.city || '');
            $('#postcode').val(response.pincode || response.postcode || '');
            $('#pan_no').val(response.pan_no || '');
        }

        function fetchGstinDetails(gstin) {
            showSpinner(true);
            setGstinError('');
            $.ajax({
                url: "{{ route('search-gstin') }}",
                type: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    gstin: gstin
                }
            }).done(function (response) {
                if (response && response.error) {
                    alertify.error(response.message || 'GSTIN lookup failed.');
                    setGstinError(response.message || 'Invalid or unknown GSTIN.');
                    if (!restrictedEdit) {
                        hideDerivedSection();
                    }
                    lastFetchedGstin = null;
                    return;
                }
                applyGstinResponse(response);
                showDerivedSection();
                lastFetchedGstin = gstin;
            }).fail(function (xhr) {
                var msg = 'Could not fetch GSTIN details.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                alertify.error(msg);
                setGstinError(msg);
                if (!restrictedEdit) {
                    hideDerivedSection();
                }
                lastFetchedGstin = null;
            }).always(function () {
                showSpinner(false);
            });
        }

        function onGstinBlur() {
            if ($('#gstin').prop('readonly')) {
                return;
            }
            var raw = $('#gstin').val();
            var gstin = normalizeGstin(raw);
            if (gstin !== raw) {
                $('#gstin').val(gstin);
            }
            if (!gstin) {
                setGstinError('');
                if (!restrictedEdit) {
                    hideDerivedSection();
                }
                lastFetchedGstin = null;
                return;
            }
            var fmtErr = validateGstinFormat(gstin);
            if (fmtErr) {
                setGstinError(fmtErr);
                alertify.error(fmtErr);
                if (!restrictedEdit) {
                    hideDerivedSection();
                }
                lastFetchedGstin = null;
                return;
            }
            setGstinError('');
            if (gstin === lastFetchedGstin && $('#b2c_gstin_derived_fields').is(':visible') && $('#company_name').val()) {
                return;
            }
            fetchGstinDetails(gstin);
        }

        if (!$('#gstin').prop('readonly')) {
            $('#gstin').on('blur', onGstinBlur);
            $('#gstinSearchBtn').on('click', onGstinBlur);
        }

        $('#customerForm').on('submit', function (e) {
            e.preventDefault();
            $('#submitBtn').attr('disabled', true);
            $('#spinner').show();

            $('.text-danger.fs-xs').text('');
            $('#customerForm input, #customerForm select').removeClass('is-invalid');

            $.ajax({
                url: "{{ url('superadmin/b2c-customers-validation') }}",
                type: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function (response) {
                    $('#submitBtn').attr('disabled', false);
                    $('#spinner').hide();

                    if (response.error) {
                        if (response.messages) {
                            $.each(response.messages, function (key, value) {
                                var msg = Array.isArray(value) ? value[0] : value;
                                $('#error-' + key).text(msg).show();
                                $('#' + key).addClass('is-invalid');
                            });
                        } else if (response.message) {
                            alertify.error(response.message);
                        }
                    } else if (response.success) {
                        alertify.success(response.success);
                        if (response.redirect) {
                            setTimeout(function () {
                                window.location.href = response.redirect;
                            }, 1000);
                        }
                    }
                },
                error: function (xhr) {
                    $('#submitBtn').attr('disabled', false);
                    $('#spinner').hide();
                    alertify.error('An error occurred: ' + xhr.statusText);
                }
            });
        });

        $('#customerForm input, #customerForm select').on('input change', function () {
            var name = $(this).attr('name');
            if (name) {
                $('#error-' + name).text('');
            }
            $(this).removeClass('is-invalid');
        });
    });
</script>
@endpush
