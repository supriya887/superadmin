<!doctype html>
<html lang="en" data-skin="mono" data-bs-theme="light" data-menu-color="light" data-topbar-color="dark" data-layout-width="fluid" dir="ltr" data-sidenav-size="default" class="">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>{{ $title ?? 'Super Admin' }} | TIZZY Group</title>
    <link rel="icon" sizes="32x32" href="{{ asset('home/images/favicon/favicon-32.png') }}">
    <link rel="icon" sizes="16x16" href="{{ asset('home/images/favicon/favicon-16.png') }}">
    <script src="{{ asset('superadmin/js/config.js') }}"></script>
    <link href="https://fonts.googleapis.com/css2?family=Baloo+Bhai+2:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Alertify -->
    <link href="https://cdn.jsdelivr.net/npm/alertifyjs@1.14.0/build/css/alertify.min.css" rel="stylesheet" type="text/css" />
    <link href="https://cdn.jsdelivr.net/npm/alertifyjs@1.14.0/build/css/themes/default.min.css" rel="stylesheet" type="text/css" />
    <!-- SweetAlert2 (JS is loaded in footer — CSS required or toasts dump as a blue bar) -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.6/dist/sweetalert2.min.css" rel="stylesheet" type="text/css" />
    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" type="text/css" />
    <!-- DataTables -->
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <!-- Superadmin UI CSS -->
    <link rel="stylesheet" href="{{ asset('superadmin/new/style.css') }}">
    <link rel="stylesheet" href="{{ asset('superadmin/new/responsive.css') }}">
    @stack('styles')
</head>

<body>
@php
    $adminName = session('userName') ?? session('name') ?? 'Super Admin';
    $adminRole = session('roleName') ?? session('role') ?? 'Super Admin';
    $adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';
    $adminPartnerId = session('partner_id') ?? session('userId') ?? 'P123456';
@endphp

<div class="wrapper">

    <!--========================
        New Header
    =========================-->
    <header class="header">

        <div class="logo">
            <a href="{{ route('superadmin.dashboard') }}">
                <img src="{{ asset('superadmin/new/images/logo.png') }}" alt="TIZZY Group Logo"
                     onerror="this.onerror=null;this.src='{{ asset('home/images/logo.png') }}';">
            </a>
        </div>

        <div class="right-main">

            <!-- Sidebar Toggle -->
            <button type="button" class="sidebar-toggle" id="sidebarToggleBtn" aria-label="Toggle sidebar">
                <i data-lucide="panel-left-close"></i>
            </button>

            <!-- Search -->
            <div class="search-box">
                <input type="text" id="globalTopSearch" placeholder="Search">
                <button type="button">
                    <i data-lucide="search"></i>
                </button>
            </div>

            <!-- Header Right -->
            <div class="header-right">

                <!-- Notification Trigger -->
                <div class="notification-wrapper">
                    <button type="button" class="icon-btn notification" id="notificationBtn">
                        <i data-lucide="bell"></i>
                        <span class="notification-count">5</span>
                    </button>
                </div>

                <!-- Profile -->
                <div class="profile-wrapper">
                    <button type="button" class="profile" id="profileBtn">
                        <div class="avatar">{{ $adminInitial }}</div>
                        <div class="profile-info">
                            <h5>{{ $adminName }}</h5>
                            <small>{{ $adminRole }}</small>
                        </div>
                        <i data-lucide="chevron-down" class="profile-arrow"></i>
                    </button>

                    <!-- Profile Dropdown -->
                    <div class="profile-dropdown" id="profileDropdown">
                        <div class="profile-card">
                            <div class="profile-pattern"></div>
                            <div class="profile-content">
                                <div class="profile-avatar">
                                    <span>{{ $adminInitial }}</span>
                                </div>
                                <h2>{{ $adminName }}</h2>
                                <div class="profile-meta">
                                    <span>ID : {{ $adminPartnerId }}</span>
                                    <span class="admin-badge">{{ $adminRole }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="profile-menu">
                            @if(permission(27, 'Setting Handle') || permission(27, 'View'))
                            <a href="{{ route('superadmin.settings.index') }}">
                                <i data-lucide="settings"></i>
                                <span>Settings</span>
                            </a>
                            @endif

                            <div class="profile-divider"></div>

                            <a href="{{ route('superadmin.logout') }}" class="logout">
                                <i data-lucide="log-out"></i>
                                <span>Logout</span>
                            </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </header>

    <!--========================
        Notification Overlay & Drawer
    =========================-->
    <div class="notification-overlay" id="notificationOverlay"></div>

    <aside class="notification-sidebar" id="notificationSidebar">
        <div class="notification-sidebar-header">
            <div>
                <h3>Notifications</h3>
                <p>Recent updates</p>
            </div>
            <button type="button" class="notification-close" id="notificationClose">
                <i data-lucide="x"></i>
            </button>
        </div>

        <div class="notification-sidebar-body">
            <a href="{{ url('/superadmin/support/tickets') }}" class="side-notification unread">
                <div class="side-notification-content">
                    <div class="side-notification-top">
                        <h4>Support Tickets</h4>
                        <span class="notification-dot"></span>
                    </div>
                    <p>Check latest open support tickets.</p>
                    <small>Just now</small>
                </div>
            </a>
            <a href="{{ route('superadmin.credit_requests.index') }}" class="side-notification unread">
                <div class="side-notification-content">
                    <div class="side-notification-top">
                        <h4>Credit Requests</h4>
                        <span class="notification-dot"></span>
                    </div>
                    <p>Review pending partner credit requests.</p>
                    <small>Today</small>
                </div>
            </a>
        </div>

        <div class="notification-sidebar-footer">
            <button type="button" class="mark-read" id="markAllNotificationsRead">
                Mark all as read
            </button>
            <a href="{{ url('/superadmin/support/tickets') }}">
                View All
            </a>
        </div>
    </aside>

    <!--========================
        New Sidebar
    =========================-->
    @include('superadmin.partials.sidebar')

    <!--========================
        Main Content
    =========================-->
    <main class="content" id="main-content">
        @yield('content')

        <!-- New Footer -->
        <div class="copy-right">
            <p>&copy; {{ date('Y') }} Tizzy Group. All rights reserved</p>
        </div>
    </main>

</div>{{-- End dashboard --}}

<!-- Add Credit -->
<div class="credit-modal" id="creditModal">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Add Account Credit</h2>
        <p class="credit-info">
            Current allocation: ₹150,691.76 · Available: ₹50,000.00
        </p>
        <form>
            <div class="form-group">
                <label>Amount to add (₹) <span>*</span></label>
                <input type="number" placeholder="Eg. 50,000">
            </div>
            <div class="form-group">
                <label>Description <span>*</span></label>
                <textarea rows="5" placeholder="Reasoning for increase Credit"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Submit</button>
            </div>
        </form>
    </div>
</div>

<!-- Approve Credit Allocation -->
<div class="credit-modal" id="approveCreditModal">
    <div class="credit-modal-box approve-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Approve credit allocation</h2>
        <p class="credit-request-info">Request #10 · Mittal Solanki</p>
        <p class="credit-request-info">Current allocation: ₹150,691.76 · Available: ₹50,000.00</p>
        <form>
            <div class="form-group">
                <label>Amount to add (₹) <span>*</span></label>
                <input type="number" placeholder="Eg. 50,000">
                <small class="form-help">
                    You can approve a different amount than requested.
                    This value is added to credit allocation.
                </small>
            </div>
            <div class="form-group">
                <label>Description <span>*</span></label>
                <textarea rows="5" placeholder="Reasoning for increase Credit"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Approve</button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Credit Request Modal -->
<div class="credit-modal" id="rejectCreditModal">
    <div class="credit-modal-box reject-credit-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Reject this credit request?</h2>
        <p class="credit-request-info">Request #10 · Mittal Solanki</p>
        <p class="credit-request-info">Reject allocation: ₹150,691.76 · Available: ₹50,000.00</p>
        <form class="form-group reject-reason">
            <div class="form-group">
                <label>rejection reason <span>*</span></label>
                <textarea rows="5" placeholder="Reasoning for Reject this credit request"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Reject</button>
            </div>
        </form>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script>
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });
</script>
@if(session('userId'))
<script>
    (function () {
        var url = @json(route('superadmin.support.agents.heartbeat'));
        var token = document.querySelector('meta[name="csrf-token"]');
        function beat() {
            if (document.hidden) return;
            fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            }).catch(function () {});
        }
        setInterval(beat, 120000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) beat();
        });
    })();
</script>
@endif

<script>window.SUPERADMIN_I18N_PATH = @json(asset('superadmin/assets/data/translations/'));</script>
<script src="{{ asset('superadmin/js/vendors.min.js') }}"></script>
<script src="{{ asset('superadmin/js/app.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/alertifyjs@1.13.1/build/alertify.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- Datatables js -->
<script src="{{ asset('superadmin/plugins/datatables/dataTables.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/responsive.bootstrap5.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/buttons.bootstrap5.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/jszip.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/pdfmake.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/vfs_fonts.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/buttons.html5.min.js') }}"></script>
<script src="{{ asset('superadmin/plugins/datatables/buttons.print.min.js') }}"></script>

<!-- Page & New UI Scripts -->
<script src="{{ asset('superadmin/js/pages/datatables-export-data.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.6/dist/sweetalert2.min.js"></script>
<script src="{{ asset('superadmin/new/script.js') }}"></script>
<script src="{{ asset('superadmin/new/table-export.js') }}"></script>

<script>
    (function () {
        if (typeof alertify !== 'undefined') {
            alertify.set('notifier', 'delay', 12);
            alertify.set('notifier', 'position', 'top-right');
            alertify.set('notifier', 'closeButton', true);
        }
        var successMsg = @json(session('success'));
        var errorMsg = @json(session('error'));
        var infoMsg = @json(session('info'));
        var warningMsg = @json(session('warning'));
        var validationMsg = @json($errors->any() ? $errors->first() : null);

        if (successMsg) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: successMsg,
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    showCloseButton: true,
                    timer: 12000,
                    timerProgressBar: true
                });
            } else {
                alertify.success(successMsg, 12);
            }
        }
        if (errorMsg || validationMsg) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: errorMsg ? 'Error' : 'Check the form',
                    text: errorMsg || validationMsg,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#1e58b4'
                });
            } else {
                alertify.error(errorMsg || validationMsg, 30);
            }
        }
        if (infoMsg) {
            alertify.message(infoMsg, 12);
        }
        if (warningMsg) {
            if (typeof alertify.notify === 'function') {
                alertify.notify(warningMsg, 'warning', 12);
            } else {
                alertify.message(warningMsg, 12);
            }
        }
    })();
</script>

<script>
    function select2(id, title) {
        $('#'+id).select2({ placeholder: title, allowClear: true });
    }
    function select2NoSearch(id, title) {
        $('#'+id).select2({ minimumResultsForSearch: Infinity, placeholder: title, allowClear: true });
    }

    function deleteRowType(type, url, successMessage) {
        $(document).on('click', '.btn-soft-danger', function() {
            var id = $(this).attr('id');
            Swal.fire({
                title: 'Are you sure?',
                text: "You won't be able to revert this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: url,
                        type: 'POST',
                        data: {
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            id: id
                        },
                        success: function(response) {
                            if (response.success) {
                                Swal.fire('Deleted!', successMessage, 'success');
                                if ($('#customerUsersTable').length) {
                                    $('#customerUsersTable').DataTable().ajax.reload();
                                } else if ($('#partnerCustomersTable').length) {
                                    $('#partnerCustomersTable').DataTable().ajax.reload();
                                } else if ($('#datatable').length) {
                                    $('#datatable').DataTable().ajax.reload();
                                } else {
                                    $('.dataTable').DataTable().ajax.reload();
                                }
                            } else {
                                Swal.fire('Error!', response.error || 'Something went wrong!', 'error');
                            }
                        },
                        error: function(xhr) {
                            Swal.fire('Error!', 'Error deleting ' + type + ': ' + xhr.statusText, 'error');
                        }
                    });
                }
            });
        });
    }

    function datepicker(id) { flatpickr('#' + id, { dateFormat: "d-m-Y" }); }
    function futuredatedisable(id) { flatpickr('#' + id, { dateFormat: "d-m-Y", maxDate: "today" }); }
    function MYdatepicker(id) { flatpickr('#' + id, { dateFormat: "M-Y" }); }
    function timepicker(id) { flatpickr('#' + id, { enableTime: true, noCalendar: true, dateFormat: "H:i" }); }
    function Ydatepicker(id) { $('#' + id).datepicker({ showOtherMonths: true, dateFormat: "yy", selectOtherMonths: true }); }
    function timedatepicker(id) { flatpickr('#' + id, { enableTime: true, dateFormat: "d-m-Y H:i:s" }); }

    function formSubmit(url, redirect, id = "form") {
        $("#" + id).on("submit", function(e) {
            e.preventDefault();
            $.ajax({
                url: url,
                type: "POST",
                data: new FormData(this),
                contentType: false,
                cache: false,
                processData: false,
                dataType: "json",
                beforeSend: function() {
                    $("#spinner").show();
                    $("#submit").attr("disabled", true);
                },
                success: function(data) {
                    $("#spinner").hide();
                    $("#submit").attr("disabled", false);
                    if (data.error) {
                        $.each(data, function(key, value) {
                            if (value) {
                                $("#error-" + key).html(value);
                                $("#" + key).addClass("border-danger");
                            } else {
                                $("#error-" + key).html(" ");
                                $("#" + key).removeClass("border-danger");
                            }
                        });
                    }
                    if (data.success) {
                        $("#" + id + " .form-control").removeClass("border-danger");
                        $("#" + id + " .text-danger").html(" ");
                        alertify.success(data.success);
                        if (redirect != '') {
                            setTimeout(function() {
                                window.location.href = redirect;
                            }, 1000);
                        }
                    }
                },
                error: function(error) {
                    $("#spinner").hide();
                    $("#submit").attr("disabled", false);
                    errorMessage(error.status);
                }
            });
        });
    }
</script>

<script>
    document.addEventListener("DOMContentLoaded", function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        // Global Bootstrap modal stacking fix
        function moveModals(root) {
            if (!root) return;
            var modalEls = root.matches && root.matches('.modal') ? [root] : (root.querySelectorAll ? root.querySelectorAll('.modal') : []);
            modalEls.forEach(function (modalEl) {
                try { document.body.appendChild(modalEl); } catch (e) {}
            });
        }
        moveModals(document);
        var observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (node) {
                    if (node && node.nodeType === 1) moveModals(node);
                });
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });

        // Fallback handlers if superadmin/new/script.js is not loaded or misses elements
        var notifBtn = document.getElementById('notificationBtn');
        var notifSidebar = document.getElementById('notificationSidebar');
        var notifOverlay = document.getElementById('notificationOverlay');
        var notifClose = document.getElementById('notificationClose');
        if (notifBtn && notifSidebar && notifOverlay) {
            notifBtn.addEventListener('click', function () {
                notifSidebar.classList.add('active');
                notifOverlay.classList.add('active');
            });
            var closeNotif = function () {
                notifSidebar.classList.remove('active');
                notifOverlay.classList.remove('active');
            };
            if (notifClose) notifClose.addEventListener('click', closeNotif);
            notifOverlay.addEventListener('click', closeNotif);
        }

        var profileBtn = document.getElementById('profileBtn');
        var profileDropdown = document.getElementById('profileDropdown');
        if (profileBtn && profileDropdown) {
            profileBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                profileDropdown.classList.toggle('active');
            });
            document.addEventListener('click', function (e) {
                if (!profileDropdown.contains(e.target) && !profileBtn.contains(e.target)) {
                    profileDropdown.classList.remove('active');
                }
            });
        }

        // Credit Modals close buttons
        document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var modal = this.closest('.credit-modal');
                if (modal) modal.classList.remove('active');
            });
        });
    });
</script>

@stack('scripts')
</body>
</html>