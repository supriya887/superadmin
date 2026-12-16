@extends('superadmin.layouts.crm')

@section('content')

<div class="crm-emp-shell employee-login-shell">
    @include('superadmin.crm.partials.employee-navigation', ['active' => 'attendance'])

    <div class="employee-login-main">

        <div class="page-header employee-login-header">
            <div>
                <div class="breadcrumb welcome-text">
                    <p>
                        <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}">Dashboard</a>
                        <span>/</span>
                        <a href="javascript:void(0)">Manage</a>
                        <span>/</span>
                        <a href="{{ route('crm.employees') }}">Employee Management</a>
                    </p>
                </div>
                <h2>Login Overview</h2>
            </div>
            <div class="back">
                <a href="{{ route('crm.employees') }}" class="employee-login-back back-btn">
                    <i data-lucide="arrow-left"></i>
                    <span>Back</span>
                </a>
            </div>
        </div>

        <section class="common-table-section">
            <div class="common-table-card">

                <div class="common-table-header login-table-header">
                    <div class="login-table-title">
                        <p>
                            @if ($employees->total() > 0)
                                Showing
                                <strong>{{ $employees->firstItem() }} - {{ $employees->lastItem() }}</strong>
                                From
                                <strong>{{ $employees->total() }}</strong>
                                Sessions
                            @else
                                Showing <strong>0</strong> Sessions
                            @endif
                        </p>
                    </div>

                    <div class="table-filter login-table-filter-btn">
                        <button class="filter-btn" id="toggleFilter" type="button">
                            <i data-lucide="sliders-horizontal"></i>
                            <span>Filters</span>
                        </button>
                    </div>

                    <form method="GET" action="{{ route('crm.employee.att') }}" class="table-search">
                        @foreach (['role', 'employee_id', 'status', 'from', 'to'] as $filter)
                            @if (($filters[$filter] ?? '') !== '')
                                <input type="hidden" name="{{ $filter }}" value="{{ $filters[$filter] }}">
                            @endif
                        @endforeach
                        <input
                            type="search"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Search Employee "
                        >
                        <i data-lucide="search"></i>
                    </form>
                </div>

                <form method="GET" action="{{ route('crm.employee.att') }}" id="attendanceFilterForm">
                    @if (($filters['search'] ?? '') !== '')
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    <div class="table-filter-wrap" id="filterPanel">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <h6>Role:</h6>
                                <div class="filter-options">
                                    <select name="role" onchange="this.form.submit()">
                                        <option value="">All roles</option>
                                        @foreach ($roles as $role)
                                            <option value="{{ $role }}" @selected($filters['role'] === $role)>
                                                {{ ucwords(str_replace('_', ' ', $role)) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="filter-group">
                                <h6>Employee:</h6>
                                <div class="filter-options">
                                    <select name="employee_id" onchange="this.form.submit()">
                                        <option value="">All employees</option>
                                        @foreach ($employeeOptions as $employeeOption)
                                            <option
                                                value="{{ $employeeOption->id }}"
                                                @selected((string) $filters['employee_id'] === (string) $employeeOption->id)
                                            >
                                                {{ $employeeOption->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="filter-group">
                                <h6>Status:</h6>
                                <div class="filter-options">
                                    <select name="status" onchange="this.form.submit()">
                                        <option value="">All statuses</option>
                                        @foreach (['active' => 'Still logged in', 'logged_out' => 'Logged out'] as $value => $label)
                                            <option value="{{ $value }}" @selected($filters['status'] === $value)>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="filter-group">
                                <h6>Login Date:</h6>
                                <div class="date-range">
                                    <div class="date-input">
                                        <input
                                            type="date"
                                            name="from"
                                            value="{{ $filters['from'] }}"
                                            aria-label="Login from date"
                                            onchange="this.form.submit()"
                                        >
                                        <i data-lucide="calendar-days"></i>
                                    </div>
                                    <div class="date-input">
                                        <input
                                            type="date"
                                            name="to"
                                            value="{{ $filters['to'] }}"
                                            aria-label="Login to date"
                                            onchange="this.form.submit()"
                                        >
                                        <i data-lucide="calendar-days"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <table class="login-table employee-login-table">
                    <thead>
                        <tr class="table-head">
                            <td>Employee</td>
                            <td>Location &amp; IP</td>
                            <td>Date</td>
                            <td>Check In</td>
                            <td>Check Out</td>
                            <td class="status-col">Status</td>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        @forelse ($employees as $row)
                            @php
                                $usesSessions = !empty($attendanceUsesSessions);
                                $employee = $usesSessions ? ($row->user ?? null) : $row;
                                $employeeName = $employee?->name ?: 'Employee';
                                $employeeRole = ucwords(str_replace('_', ' ', (string) ($employee?->role ?: 'user')));
                                $avatarInitial = strtoupper(substr(trim($employeeName), 0, 1)) ?: 'E';
                                $avatarColors = ['purple', 'blue', 'teal', 'orange', 'green', 'yellow', 'red'];
                                $avatarClass = $avatarColors[abs(crc32($employeeName)) % count($avatarColors)];
                                $loginAt = $usesSessions ? $row->login_at : $row->last_login_at;
                                $logoutAt = $usesSessions ? $row->logout_at : null;
                                $ip = trim((string) ($usesSessions ? ($row->ip_address ?? '') : ($row->ip_address ?? '')));
                                $sessionOpen = $usesSessions ? ($row->logout_at === null) : false;
                                $statusLabel = $usesSessions
                                    ? ($sessionOpen ? 'Active' : 'Logged out')
                                    : ucfirst(strtolower((string) ($row->status ?? 'inactive')));
                                $statusClass = ($usesSessions ? $sessionOpen : strtolower((string) ($row->status ?? '')) === 'active')
                                    ? 'active'
                                    : 'inactive';
                                $deviceIcon = 'laptop';
                            @endphp
                            <tr class="login-row table-row">
                                <td class="customer">
                                    @if ($employee && $employee->avatar_url)
                                        <img src="{{ $employee->avatar_url }}" alt="{{ $employeeName }}" class="avatar">
                                    @else
                                        <div class="avatar {{ $avatarClass }}">{{ $avatarInitial }}</div>
                                    @endif
                                    <div>
                                        <h5>{{ $employeeName }}</h5>
                                        <p>{{ $employeeRole }}</p>
                                    </div>
                                </td>

                                <td class="contact-info">
                                    <div class="attendance-location">
                                        <div class="device-icon">
                                            <i data-lucide="{{ $deviceIcon }}"></i>
                                        </div>
                                        <div>
                                            <h5>{{ $ip !== '' ? 'Web Login' : 'No location' }}</h5>
                                            <p>{{ $ip !== '' ? ('Web · ' . $ip) : '—' }}</p>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    @if ($loginAt)
                                        {{ $loginAt->format('d M Y') }}
                                    @else
                                        <span class="employee-login-muted">—</span>
                                    @endif
                                </td>

                                <td>
                                    @if ($loginAt)
                                        {{ $loginAt->format('h:i A') }}
                                    @else
                                        <span class="employee-login-muted">—</span>
                                    @endif
                                </td>

                                <td>
                                    @if ($logoutAt)
                                        {{ $logoutAt->format('h:i A') }}
                                    @else
                                        <span class="employee-login-muted">—</span>
                                    @endif
                                </td>

                                <td class="status-col">
                                    <span class="badge {{ $statusClass }}">
                                        {{ $statusLabel }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row">
                                <td colspan="6" class="employee-login-empty">No attendance sessions match these filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                @if ($employees->hasPages())
                    <div class="table-pagination">
                        @if ($employees->onFirstPage())
                            <a href="#" class="page-btn" aria-disabled="true">Prev</a>
                        @else
                            <a href="{{ $employees->previousPageUrl() }}" class="page-btn">Prev</a>
                        @endif

                        @foreach ($employees->getUrlRange(1, min($employees->lastPage(), 5)) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="page-btn {{ (int) $page === (int) $employees->currentPage() ? 'active' : '' }}"
                            >{{ $page }}</a>
                        @endforeach

                        @if ($employees->hasMorePages())
                            <a href="{{ $employees->nextPageUrl() }}" class="page-btn">Next</a>
                        @else
                            <a href="#" class="page-btn" aria-disabled="true">Next</a>
                        @endif
                    </div>
                @endif

            </div>
        </section>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        const filterBtn = document.getElementById('toggleFilter');
        const filterPanel = document.getElementById('filterPanel');

        if (filterBtn && filterPanel) {
            filterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
                filterBtn.classList.toggle('is-open');
            });
        }
    });
</script>

@endsection
