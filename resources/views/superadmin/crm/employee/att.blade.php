@extends('superadmin.layouts.crm')

@section('content')
<main class="content">

<div class="crm-emp-shell">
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
                <h2>Attendance Overview</h2>
            </div>
            <div class="back">
                <a href="{{ route('crm.employee.att.export', request()->query()) }}" class="employee-login-back back-btn">
                    <i data-lucide="download"></i>
                    <span>Export CSV</span>
                </a>
                @if (!empty($attendanceCanCheckIn))
                <form method="POST" action="{{ route('crm.employee.att.check-in') }}">
                    @csrf
                    <button type="submit" class="employee-login-back back-btn">Check In</button>
                </form>
                @elseif (!empty($attendanceCanCheckOut))
                <form method="POST" action="{{ route('crm.employee.att.check-out') }}">
                    @csrf
                    <button type="submit" class="employee-login-back back-btn">Check Out</button>
                </form>
                @elseif (!empty($attendanceCheckedOutAt))
                <span>Checked out this shift at {{ $attendanceCheckedOutAt->format('h:i A') }}</span>
                @endif
                <a href="{{ route('crm.employees') }}" class="employee-login-back back-btn">
                    <i data-lucide="arrow-left"></i>
                    <span>Back</span>
                </a>
            </div>
        </div>

        @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if (!empty($missedCheckOutDate))
        <div class="alert alert-warning">
            You didn't check out on {{ $missedCheckOutDate }}. No check-out time was recorded.
        </div>
        @endif
        @if (!empty($attendanceShiftWindow) && empty($attendanceShiftWindow['active']))
        <div class="alert alert-info">
            Check-in opens at {{ $attendanceShiftWindow['start']->format('d M Y h:i A') }}.
        </div>
        @endif

        <div class="summary-section">
            <div class="common-table-header">
                <div class="summary-header">
                    <h3>Attendance Summary</h3>
                    <span>
                        (As on {{ $summaryDate ?? now()->format('d M, Y') }}
                        @if (!empty($attendanceShiftWindow))
                        · Shift {{ $attendanceShiftWindow['start']->format('h:i A') }} – {{ $attendanceShiftWindow['end']->format('h:i A') }}
                        @endif
                        )
                    </span>
                </div>
            </div>
            <div class="summary-grid stats-grid-4">
                <div class="summary-card green">
                    <div class="card-icon">
                        <i data-lucide="user-check"></i>
                    </div>
                    <p>Present</p>
                    <h3>{{ $kpiPresent ?? 0 }}</h3>
                </div>
                <div class="summary-card purple">
                    <div class="card-icon">
                        <i data-lucide="clock-3"></i>
                    </div>
                    <p>Half Day</p>
                    <h3>{{ $kpiHalfDay ?? 0 }}</h3>
                </div>
                <div class="summary-card ">
                    <div class="card-icon orange">
                        <i data-lucide="user-x"></i>
                    </div>
                    <p>Absent</p>
                    <h3>{{ $kpiAbsent ?? 0 }}</h3>
                </div>
                <div class="summary-card yellow">
                    <div class="card-icon">
                        <i data-lucide="clock"></i>
                    </div>
                    <p>Late</p>
                    <h3>{{ $kpiLate ?? 0 }}</h3>
                </div>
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
                            Employees
                            @else
                            Showing <strong>0</strong> Employees
                            @endif
                        </p>
                    </div>

                    <div class="table-filter login-table-filter-btn">
                        <button class="filter-btn" id="toggleFilter" type="button">
                            <i data-lucide="sliders-horizontal"></i>
                            <span>Filters</span>
                        </button>
                    </div>

                    @if (empty($attendanceSelfOnly))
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
                            placeholder="Search Employee ">
                        <i data-lucide="search"></i>
                    </form>
                    @endif
                </div>

                <form method="GET" action="{{ route('crm.employee.att') }}" id="attendanceFilterForm">
                    @if (($filters['search'] ?? '') !== '')
                    <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    @if (!empty($attendanceSelfOnly) && ($filters['employee_id'] ?? '') !== '')
                    <input type="hidden" name="employee_id" value="{{ $filters['employee_id'] }}">
                    @endif
                    <div class="table-filter-wrap" id="filterPanel">
                        <div class="filter-grid">
                            @if (empty($attendanceSelfOnly))
                            <div class="filter-group">
                                <h6>Role:</h6>
                                <div class="filter-options">
                                    <select name="role" onchange="this.form.submit()">
                                        <option value="">All roles</option>
                                        @foreach ($roles as $role)
                                        <option value="{{ $role }}" @selected($filters['role']===$role)>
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
                                            @selected((string) $filters['employee_id']===(string) $employeeOption->id)
                                            >
                                            {{ $employeeOption->name }}
                                        </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            @endif
                            <div class="filter-group">
                                <h6>Status:</h6>
                                <div class="filter-options">
                                    <select name="status" onchange="this.form.submit()">
                                        <option value="">All statuses</option>
                                        @foreach (['active' => 'Checked In', 'logged_out' => 'Checked Out', 'missed_checkout' => 'Missed Check Out'] as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['status']===$value)>
                                            {{ $label }}
                                        </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="filter-group">
                                <h6>Attendance Date:</h6>
                                <div class="date-range">
                                    <div class="date-input">
                                        <input
                                            type="date"
                                            name="from"
                                            value="{{ $filters['from'] }}"
                                            aria-label="Attendance from date"
                                            onchange="this.form.submit()">
                                        <i data-lucide="calendar-days"></i>
                                    </div>
                                    <div class="date-input">
                                        <input
                                            type="date"
                                            name="to"
                                            value="{{ $filters['to'] }}"
                                            aria-label="Attendance to date"
                                            onchange="this.form.submit()">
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
                            <td class="action-col">Action</td>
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
                        $attendanceDate = $usesSessions ? ($row->scheduled_start_at ?: $loginAt) : $loginAt;
                        $logoutAt = $usesSessions ? $row->logout_at : null;
                        $ip = trim((string) ($usesSessions ? ($row->ip_address ?? '') : ($row->ip_address ?? '')));
                        $sessionOpen = $usesSessions ? $row->isOpen() : false;
                        $missedCheckOut = $usesSessions ? $row->missedCheckOut() : false;
                        $statusLabel = $usesSessions
                        ? ($sessionOpen ? 'Checked In' : ($missedCheckOut ? 'Missed Check Out' : 'Checked Out'))
                        : ucfirst(strtolower((string) ($row->status ?? 'inactive')));
                        $statusClass = ($usesSessions ? $sessionOpen : strtolower((string) ($row->status ?? '')) === 'active')
                        ? 'active'
                        : 'inactive';
                        $employeeId = $usesSessions
                        ? (int) ($employee?->id ?? $row->user_id ?? 0)
                        : (int) ($row->id ?? 0);
                        $detailUrl = $employeeId > 0 ? route('crm.employee.att.show', $employeeId) : null;
                        $deviceMeta = \App\Models\CrmAttendanceSession::deviceMeta(
                        $usesSessions ? ($row->source ?? null) : 'web',
                        $usesSessions ? ($row->user_agent ?? null) : null
                        );
                        $deviceIcon = $deviceMeta['device_icon'];
                        $deviceLabel = $deviceMeta['device_label'];
                        $deviceKey = $deviceMeta['device'];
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
                                        <h5>{{ $ip !== '' ? $deviceLabel : 'No location' }}</h5>
                                        <p>{{ $ip !== '' ? (ucfirst($deviceKey) . ' · ' . $ip) : '—' }}</p>
                                    </div>
                                </div>
                            </td>

                            <td>
                                @if ($attendanceDate)
                                {{ $attendanceDate->format('d M Y') }}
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
                                @elseif ($missedCheckOut)
                                Didn't check out
                                @else
                                <span class="employee-login-muted">—</span>
                                @endif
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $statusClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                            <td class="action-col">
                                @if ($detailUrl)
                                <div class="attendance-action-buttons">
                                    <a href="{{ $detailUrl }}" class="action-btn" title="View attendance detail">
                                        <i data-lucide="eye"></i>
                                    </a>
                                    <a href="{{ route('crm.employee.att.export.employee', ['id' => $employeeId] + request()->query()) }}" class="action-btn" title="Export employee attendance CSV">
                                        <i data-lucide="download"></i>
                                    </a>
                                </div>
                                @else
                                <span class="employee-login-muted">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr class="table-row">
                            <td colspan="7" class="employee-login-empty">No employees match these filters.</td>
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
                        class="page-btn {{ (int) $page === (int) $employees->currentPage() ? 'active' : '' }}">{{ $page }}</a>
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
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        const filterBtn = document.getElementById('toggleFilter');
        const filterPanel = document.getElementById('filterPanel');

        if (filterBtn && filterPanel) {
            filterBtn.addEventListener('click', function() {
                filterPanel.classList.toggle('active');
                filterBtn.classList.toggle('is-open');
            });
        }

        @if (!empty($attendanceUsesSessions))
        const millisecondsUntilShiftBoundary =
            ({{ $attendanceRefreshAt ?? now()->addDay()->timestamp }} - Math.floor(Date.now() / 1000)) * 1000;
        window.setTimeout(function() {
            window.location.reload();
        }, Math.max(1000, millisecondsUntilShiftBoundary));
        @endif
    });
</script>

</main>
@endsection
