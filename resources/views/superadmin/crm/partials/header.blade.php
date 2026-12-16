<header class="header">

    <div class="logo">
        <a href="index.php"><img src="{{ \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::logoPublicUrl() }}" alt="Logo"></a>
    </div>


    <div class="right-main">

        <!-- Sidebar Toggle -->
        <button class="sidebar-toggle">
            <i data-lucide="panel-left-close"></i>
        </button>


        <!-- Search -->
        <div class="global-search" data-search-url="{{ route('crm.search') }}">
            <div class="search-box">
                <input
                    type="search"
                    id="crmGlobalSearch"
                    placeholder="Search all CRM records"
                    aria-label="Search all CRM records"
                    aria-controls="crmGlobalSearchResults"
                    aria-expanded="false"
                    autocomplete="off">
                <button type="button" aria-label="Search">
                    <i data-lucide="search"></i>
                </button>
            </div>
            <div class="global-search-results" id="crmGlobalSearchResults" role="listbox" hidden></div>
        </div>


        <!-- Header Right -->
        <div class="header-right">


            <!--========================
                Notification
            =========================-->

            <!--========================
Notification
=========================-->

            <div class="notification-wrapper">

                <button
                    type="button"
                    class="icon-btn notification"
                    id="notificationBtn"
                    aria-label="CRM notifications">

                    <i data-lucide="bell"></i>

                    <span class="notification-count" id="notificationCount" hidden>0</span>

                </button>

            </div>


            <!--========================
Notification Overlay
=========================-->

            <div
                class="notification-overlay"
                id="notificationOverlay">
            </div>


            <!--========================
Notification Sidebar
=========================-->

            <aside
                class="notification-sidebar"
                id="notificationSidebar">

                <!-- Header -->

                <div class="notification-sidebar-header">

                    <div>
                        <h3>Notifications</h3>
                        <p id="notificationSubtitle">Loading…</p>
                    </div>

                    <button
                        type="button"
                        class="notification-close"
                        id="notificationClose">

                        <i data-lucide="x"></i>

                    </button>

                </div>


                <!-- Notification List (filled by CRM notification poll) -->

                <div class="notification-sidebar-body" id="notificationList">
                    <div class="side-notification" id="notificationEmpty">
                        <div class="side-notification-content">
                            <div class="side-notification-top">
                                <h4>No new notifications</h4>
                            </div>
                            <p>You’re all caught up for now.</p>
                        </div>
                    </div>
                </div>


                <!-- Footer -->

                <div class="notification-sidebar-footer">

                    <button type="button" class="mark-read" id="notificationMarkRead">
                        Dismiss alerts
                    </button>

                    <a href="{{ route('crm.followups') }}">
                        View All Follow-ups
                    </a>

                </div>

            </aside>


            <!--========================
                Profile
            =========================-->

            <div class="profile-wrapper">

                <button
                    type="button"
                    class="profile"
                    id="profileBtn">

                    <div class="avatar">
                        S
                    </div>

                    <div class="profile-info">

                        {{-- <h5>Janak</h5> --}}

                        <small>
                            Super Admin
                        </small>

                    </div>

                    <i
                        data-lucide="chevron-down"
                        class="profile-arrow">
                    </i>

                </button>


                <!-- Profile Dropdown -->

                <div
                    class="profile-dropdown"
                    id="profileDropdown">

                    <div class="profile-card">
                        <div class="profile-pattern"></div>

                        <div class="profile-content">
                            <div class="profile-avatar">
                                <span>S</span>
                            </div>

                            {{-- <h2>Janak Singh</h2> --}}

                            <div class="profile-meta">
                                {{-- <span>Partner ID : P123456</span> --}}
                                <span class="admin-badge"> SuperAdmin</span>
                            </div>
                        </div>
                    </div>


                    <div class="profile-menu">

                        <a href="{{ route('crm.profile') }}">

                            <i data-lucide="user"></i>

                            <span>
                                My Profile
                            </span>

                        </a>


                        <a href="{{ route('crm.account.settings') }}">

                            <i data-lucide="settings"></i>

                            <span>
                                Settings
                            </span>

                        </a>


                        <div class="profile-divider"></div>


                        <a
                            href="{{ route('superadmin.logout') }}"
                            class="logout">

                            <i data-lucide="log-out"></i>

                            <span>
                                Logout
                            </span>

                        </a>

                    </div>

                </div>

            </div>

        </div>

    </div>

</header>