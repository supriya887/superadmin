<!doctype html>
<html lang="en" data-skin="luxe" data-bs-theme="light" data-menu-color="light" data-topbar-color="dark" data-layout-width="fluid" dir="ltr" data-sidenav-size="on-hover-active" data-sidenav-user="true">
<head>
    <meta charset="utf-8" />
    <title>Super Admin — Sign In</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />

    <!-- App favicon -->
    <link rel="icon" sizes="32x32" href="{{ asset('home/images/favicon/favicon-32.png') }}">
    <link rel="icon" sizes="16x16" href="{{ asset('home/images/favicon/favicon-16.png') }}">

    <!-- Theme Config Js -->
    <script src="{{ asset('superadmin/js/config.js') }}"></script>

    <!-- Vendor css -->
    <link href="{{ asset('superadmin/css/vendors.min.css') }}" rel="stylesheet" type="text/css" />

    <!-- App css -->
    <link id="app-style" href="{{ asset('superadmin/css/app.min.css') }}" rel="stylesheet" type="text/css" />

    <!-- Alertify (load in head so styles apply before paint) -->
    <link href="https://cdn.jsdelivr.net/npm/alertifyjs@1.14.0/build/css/alertify.min.css" rel="stylesheet" type="text/css" />
    <link href="https://cdn.jsdelivr.net/npm/alertifyjs@1.14.0/build/css/themes/default.min.css" rel="stylesheet" type="text/css" />
</head>

<body>
    <div class="position-absolute top-0 end-0">
        <img src="{{ asset('superadmin/images/auth-card-bg.svg') }}" class="auth-card-bg-img" alt="auth-card-bg" />
    </div>
    <div class="position-absolute bottom-0 start-0" style="transform: rotate(180deg)">
        <img src="{{ asset('superadmin/images/auth-card-bg.svg') }}" class="auth-card-bg-img" alt="auth-card-bg" />
    </div>

    <div class="auth-box d-flex align-items-center">
        <div class="container-xxl">
            <div class="row align-items-center justify-content-center">
                <div class="col-xl-10">
                    <div class="card">
                        <div class="row justify-content-between g-0">

                            {{-- Left: Login Form --}}
                            <div class="col-lg-6">
                                <div class="card-body">
                                    <div class="auth-brand text-center mb-4 position-relative">
                                        <a href="{{ route('superadmin.login') }}" class="logo-dark">
                                            <img src="{{ url('superadmin/crm/images/logo.png') }}" alt="dark logo" />
                                        </a>
                                        <a href="{{ route('superadmin.login') }}" class="logo-light">
                                            <img src="{{ url('superadmincrm/images/logo.png') }}" alt="logo" />
                                        </a>
                                        <h4 class="fw-bold text-dark mt-3">Super Admin Panel</h4>
                                        <p class="text-muted w-lg-75 mx-auto">Enter your credentials to access the Super Admin area.</p>
                                    </div>

                                    @if(session('error'))
                                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                            {{ session('error') }}
                                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                        </div>
                                    @endif
                                    @if(session('success'))
                                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                                            {{ session('success') }}
                                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                        </div>
                                    @endif

                                    <form id="form" action="{{ route('superadmin.login.post') }}" method="POST" autocomplete="off">
                                        @csrf

                                        <div id="login-alert" class="alert d-none text-center mb-3" role="alert"></div>

                                        <div class="mb-3">
                                            <label for="username" class="form-label">
                                                User ID / Username <span class="text-danger">*</span>
                                            </label>
                                            <div class="app-search">
                                                <input type="text"
                                                       class="form-control"
                                                       id="username"
                                                       name="username"
                                                       placeholder="Enter User ID / username" />
                                                <i class="ti ti-user app-search-icon text-muted"></i>
                                            </div>
                                            <div class="error" id="error-username"></div>
                                        </div>

                                        <div class="mb-2">
                                            <label for="password" class="form-label">
                                                Password <span class="text-danger">*</span>
                                            </label>
                                            <div class="app-search">
                                                <input type="password"
                                                       class="form-control"
                                                       id="password"
                                                       name="password"
                                                       placeholder="••••••••" />
                                                <i class="ti ti-lock-password app-search-icon text-muted"></i>
                                            </div>
                                            <div class="error" id="error-password"></div>
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <a href="javascript:void(0);"
                                               class="text-decoration-none small text-primary"
                                               data-bs-toggle="modal"
                                               data-bs-target="#forgotUserIdModal">
                                                Forgot User ID?
                                            </a>
                                            <a href="javascript:void(0);"
                                               class="text-decoration-none small text-primary"
                                               data-bs-toggle="modal"
                                               data-bs-target="#forgotPasswordModal">
                                                Forgot Password?
                                            </a>
                                        </div>

                                        <div class="d-grid mt-3">
                                            <button name="submit" type="submit" id="submit"
                                                class="btn btn-primary fw-semibold py-2 d-flex justify-content-center align-items-center gap-2">
                                                <svg id="spinner" style="display:none; height:20px; width:20px;" class="bx-spin"
                                                    xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                                <span>Sign In</span>
                                            </button>
                                        </div>
                                    </form>

                                    <p class="text-center text-muted mt-4 mb-0">
                                        &copy; <script>document.write(new Date().getFullYear())</script> Admin Panel
                                    </p>
                                </div>
                            </div>

                            {{-- Right: Decorative Image --}}
                            <div class="col-lg-6 d-none d-lg-block">
                                <div class="h-100 position-relative card-side-img rounded-end overflow-hidden"
                                     style="background-image: url({{ asset('superadmin/images/auth.jpg') }})">
                                    <div class="p-4 card-img-overlay rounded-end auth-overlay d-flex align-items-end justify-content-center"></div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>window.SUPERADMIN_I18N_PATH = @json(asset('superadmin/assets/data/translations/'));</script>
    <script src="{{ asset('superadmin/js/vendors.min.js') }}"></script>

    <script src="{{ asset('superadmin/js/app.js') }}"></script>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/alertifyjs@1.14.0/build/alertify.min.js"></script>

    {{-- Forgot User ID Modal --}}
    <div class="modal fade" id="forgotUserIdModal" tabindex="-1" aria-labelledby="forgotUserIdModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="forgotUserIdModalLabel">Forgot User ID?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-muted">
                    <p class="mb-2">For security reasons, Super Admin User IDs cannot be displayed automatically on this page.</p>
                    <p class="mb-0">
                        Please contact your System Administrator to recover your User ID
                        @if(config('mail.from.address'))
                            at <a href="mailto:{{ config('mail.from.address') }}?subject=Super%20Admin%20User%20ID%20Recovery">{{ config('mail.from.address') }}</a>.
                        @else
                            through your internal IT support team.
                        @endif
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Forgot Password Modal --}}
    <div class="modal fade" id="forgotPasswordModal" tabindex="-1" aria-labelledby="forgotPasswordModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="forgotPasswordModalLabel">Forgot Password?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-muted">
                    <p class="mb-2">Super Admin accounts do not have a linked recovery email configured for self-service password reset.</p>
                    <p class="mb-0">
                        Please contact your primary Super Admin / System Administrator to reset your password in <strong>User Creation</strong>
                        @if(config('mail.from.address'))
                            or email <a href="mailto:{{ config('mail.from.address') }}?subject=Super%20Admin%20Password%20Reset%20Request">{{ config('mail.from.address') }}</a>.
                        @else
                            through your internal IT support team.
                        @endif
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <style>
        .bx-spin { animation: spin 2s linear infinite; display: inline-block; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
        .error { font-size: 0.85rem; margin-top: 0.35rem; color: #ef4444; display: block; min-height: 1.1em; }
        .border-danger { border-color: #ef4444 !important; }
        .modal-backdrop { z-index: 1050 !important; }
        #forgotUserIdModal, #forgotPasswordModal { z-index: 1060 !important; }
        #forgotUserIdModal .modal-dialog, #forgotPasswordModal .modal-dialog { z-index: 1061 !important; }
    </style>

    <script type="text/javascript">
        $(document).ready(function () {
            function showFormAlert(type, message) {
                var $alert = $("#login-alert");
                $alert
                    .removeClass("d-none alert-danger alert-success alert-warning")
                    .addClass(type === "success" ? "alert-success" : "alert-danger")
                    .text(message);
            }

            function clearErrors() {
                $(".error").html("");
                $(".form-control").removeClass("border-danger");
                $("#login-alert").addClass("d-none").removeClass("alert-danger alert-success").text("");
            }

            $("#username, #password").on("input", function () {
                var id = $(this).attr("id");
                $(this).removeClass("border-danger");
                $("#error-" + id).html("");
                $("#login-alert").addClass("d-none").text("");
            });

            $("#username, #password").on("keydown", function (e) {
                if (e.key === "Enter" || e.which === 13) {
                    e.preventDefault();
                    if (!$("#submit").is(":disabled")) {
                        $("#form").trigger("submit");
                    }
                }
            });

            $("#form").on("submit", function (e) {
                e.preventDefault();
                clearErrors();

                $.ajax({
                    url: "{{ route('superadmin.login.post') }}",
                    type: "POST",
                    data: new FormData(this),
                    contentType: false,
                    cache: false,
                    processData: false,
                    dataType: "json",
                    beforeSend: function () {
                        $("#spinner").show();
                        $("#submit").attr("disabled", true).css("opacity", "0.7");
                    },
                    success: function (data) {
                        if (data.error) {
                            $("#spinner").hide();
                            $("#submit").attr("disabled", false).css("opacity", "1");

                            var hasFieldError = false;
                            if (data.username) {
                                $("#error-username").text(data.username);
                                $("#username").addClass("border-danger");
                                hasFieldError = true;
                            }
                            if (data.password) {
                                $("#error-password").text(data.password);
                                $("#password").addClass("border-danger");
                                hasFieldError = true;
                            }
                            if (!hasFieldError && data.message) {
                                showFormAlert("error", data.message);
                            } else if (hasFieldError && data.message && !data.username && !data.password) {
                                showFormAlert("error", data.message);
                            }
                            return;
                        }

                        if (data.success) {
                            showFormAlert("success", data.message || "Login successfully. Redirecting...");
                            window.location.href = data.redirect;
                            return;
                        }

                        $("#spinner").hide();
                        $("#submit").attr("disabled", false).css("opacity", "1");
                    },
                    error: function (xhr) {
                        $("#spinner").hide();
                        $("#submit").attr("disabled", false).css("opacity", "1");
                        var msg = (xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : "A network error occurred. Please try again.";
                        showFormAlert("error", msg);
                    }
                });
            });
        });
    </script>
</body>
</html>
