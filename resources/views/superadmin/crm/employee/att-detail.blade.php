@extends('superadmin.layouts.crm')

@section('content')
<main class="content">

@php
    $employeeName = $employee->name ?: 'Employee';
    $employeeRole = ucwords(str_replace('_', ' ', (string) ($employee->role ?: 'user')));
    $avatarInitial = strtoupper(substr(trim($employeeName), 0, 1)) ?: 'E';
    $avatarColors = ['purple', 'blue', 'teal', 'orange', 'green', 'yellow', 'red'];
    $avatarClass = $avatarColors[abs(crc32($employeeName)) % count($avatarColors)];
@endphp

<div class="crm-emp-shell">
    @include('superadmin.crm.partials.employee-navigation', ['active' => 'attendance'])

    <div class="employee-login-main">

        <div class="page-header employee-login-header">
            <div>
                <div class="breadcrumb welcome-text">
                    <p>
                        <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}">Dashboard</a>
                        <span>/</span>
                        <a href="{{ route('crm.employee.att') }}">Attendance Overview</a>
                        <span>/</span>
                        <a href="javascript:void(0)">{{ $employeeName }}</a>
                    </p>
                </div>
                <h2>Attendance Detail</h2>
            </div>
            <div class="back">
                <a href="{{ route('crm.employee.att.export.employee', ['id' => $employee->id] + request()->query()) }}" class="employee-login-back back-btn">
                    <i data-lucide="download"></i>
                    <span>Export CSV</span>
                </a>
                <a href="{{ route('crm.employee.att') }}" class="employee-login-back back-btn">
                    <i data-lucide="arrow-left"></i>
                    <span>Back</span>
                </a>
            </div>
        </div>

        <div class="attendance-detail-profile">
            <div class="attendance-detail-person">
                @if ($employee->avatar_url)
                    <img src="{{ $employee->avatar_url }}" alt="{{ $employeeName }}" class="avatar">
                @else
                    <div class="avatar {{ $avatarClass }}">{{ $avatarInitial }}</div>
                @endif
                <div>
                    <h3>{{ $employeeName }}</h3>
                    <p>{{ $employeeRole }} · {{ $employee->email }}</p>
                </div>
            </div>
            <div class="attendance-detail-stats">
                <div>
                    <span>Total sessions</span>
                    <strong>{{ $summary['total_sessions'] ?? 0 }}</strong>
                </div>
                <div>
                    <span>Today</span>
                    <strong>{{ $summary['today'] ?? 0 }}</strong>
                </div>
                <div>
                    <span>Active</span>
                    <strong>{{ $summary['open'] ?? 0 }}</strong>
                </div>
            </div>
        </div>

        <section class="common-table-section">
            <div class="common-table-card">

                <div class="common-table-header login-table-header">
                    <div class="login-table-title">
                        <p>
                            @if ($sessions->total() > 0)
                                Showing
                                <strong>{{ $sessions->firstItem() }} - {{ $sessions->lastItem() }}</strong>
                                From
                                <strong>{{ $sessions->total() }}</strong>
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
                </div>

                <form method="GET" action="{{ route('crm.employee.att.show', $employee->id) }}" id="attendanceFilterForm">
                    <div class="table-filter-wrap" id="filterPanel">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <h6>Status:</h6>
                                <div class="filter-options">
                                    <select name="status" onchange="this.form.submit()">
                                        <option value="">All statuses</option>
                                        @foreach (['active' => 'Checked In', 'logged_out' => 'Checked Out', 'missed_checkout' => 'Missed Check Out'] as $value => $label)
                                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>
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
                                            value="{{ $filters['from'] ?? '' }}"
                                            aria-label="Login from date"
                                            onchange="this.form.submit()"
                                        >
                                        <i data-lucide="calendar-days"></i>
                                    </div>
                                    <div class="date-input">
                                        <input
                                            type="date"
                                            name="to"
                                            value="{{ $filters['to'] ?? '' }}"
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

                <table class="login-table employee-login-table attendance-detail-table">
                    <thead>
                        <tr class="table-head">
                            <td>Location &amp; IP</td>
                            <td>Date</td>
                            <td>Check In</td>
                            <td>Check Out</td>
                            <td>Duration</td>
                            <td class="status-col">Status</td>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        @forelse ($sessions as $session)
                            @php
                                $loginAt = $session->login_at ?? null;
                                $attendanceDate = $session->scheduled_start_at ?: $loginAt;
                                $logoutAt = $session->logout_at ?? null;
                                $ip = trim((string) ($session->ip_address ?? ''));
                                $sessionOpen = $session->isOpen();
                                $missedCheckOut = $session->missedCheckOut();
                                $deviceMeta = \App\Models\CrmAttendanceSession::deviceMeta(
                                    $session->source ?? null,
                                    $session->user_agent ?? null
                                );
                                $deviceIcon = $deviceMeta['device_icon'];
                                $deviceLabel = $deviceMeta['device_label'];
                                $deviceKey = $deviceMeta['device'];
                                $duration = '—';
                                if ($loginAt && $logoutAt) {
                                    $mins = $loginAt->diffInMinutes($logoutAt);
                                    $hours = intdiv($mins, 60);
                                    $rem = $mins % 60;
                                    $duration = $hours > 0 ? "{$hours}h {$rem}m" : "{$rem}m";
                                } elseif ($loginAt && $sessionOpen) {
                                    $mins = $loginAt->diffInMinutes(now());
                                    $hours = intdiv($mins, 60);
                                    $rem = $mins % 60;
                                    $duration = ($hours > 0 ? "{$hours}h {$rem}m" : "{$rem}m") . ' (ongoing)';
                                } elseif ($missedCheckOut) {
                                    $duration = 'No check-out recorded';
                                }
                            @endphp
                            <tr class="login-row table-row">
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
                                <td>{{ $duration }}</td>
                                <td class="status-col">
                                    <span class="badge {{ $sessionOpen ? 'active' : 'inactive' }}">
                                        {{ $sessionOpen ? 'Checked In' : ($missedCheckOut ? 'Missed Check Out' : 'Checked Out') }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row">
                                <td colspan="6" class="employee-login-empty">
                                    @if (empty($attendanceUsesSessions))
                                        Attendance history table is not ready yet. Run the migration first.
                                    @else
                                        No attendance sessions found for this employee.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                @if ($sessions->hasPages())
                    <div class="table-pagination">
                        @if ($sessions->onFirstPage())
                            <a href="#" class="page-btn" aria-disabled="true">Prev</a>
                        @else
                            <a href="{{ $sessions->previousPageUrl() }}" class="page-btn">Prev</a>
                        @endif

                        @foreach ($sessions->getUrlRange(1, min($sessions->lastPage(), 5)) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="page-btn {{ (int) $page === (int) $sessions->currentPage() ? 'active' : '' }}"
                            >{{ $page }}</a>
                        @endforeach

                        @if ($sessions->hasMorePages())
                            <a href="{{ $sessions->nextPageUrl() }}" class="page-btn">Next</a>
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

</main>
@endsection
