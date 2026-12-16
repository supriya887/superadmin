@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
@php
$searchQuery = request('search');
$statusQuery = request('status');
$roleQuery = request('role');
$fromQuery = request('from');
$toQuery = request('to');

$totalCount = isset($totalEmployees) ? $totalEmployees : ($employees ? $employees->total() : 0);
$activeCount = isset($activeEmployees) ? $activeEmployees : 0;
$leadsAssignedCount = isset($totalLeadsAssigned) ? $totalLeadsAssigned : 0;
$pendingTasksCount = isset($pendingTasks) ? $pendingTasks : 0;

$roleTitles = $roles ?? [];

$avatarColors = ['purple', 'blue', 'teal', 'orange', 'green'];
@endphp
<div class="crm-emp-shell">
    <!-- Left Sub Navigation -->
    @include('superadmin.crm.partials.employee-navigation', ['active' => 'employee'])

    <div>
        <div class="page-header">
            <div class="">
                <div class="breadcrumb welcome-text">
                    <p>
                        <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}">Dashboard</a>
                        <span>/</span>
                        <a href="javascript:void(0)">Manage</a>
                        <span>/</span>
                        <a href="javascript:void(0)">Employee Management</a>
                        <span>/</span>
                        Employee
                    </p>
                </div>
                <h2>Employee</h2>
            </div>
            <div class="crm-actions">
                <a href="{{ Route::has('crm.employee.create') ? route('crm.employee.create') : '#' }}"
                    class="crm-action-btn active">
                    <i data-lucide="user-round-plus"></i>
                    <span>Add Employee</span>
                </a>
            </div>
        </div>

        <div class="summary-section">
            <div class="common-table-header">
                <div class="summary-header">
                    <h3>Account Summary</h3>
                    <span>(As on {{ $summaryDate ?? now()->format('d M, Y') }})</span>
                </div>
                <form method="GET" action="{{ route('crm.employees') }}" class="date-range" id="dateFilterForm"
                    style="margin: 0;">
                    @if (request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    @endif
                    @if (request('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                    @if (request('role'))
                    <input type="hidden" name="role" value="{{ request('role') }}">
                    @endif
                    <div class="date-range">
                        <div class="date-input">
                            <input type="date" name="from" value="{{ $fromQuery }}" onchange="this.form.submit()">
                            <i data-lucide="calendar"></i>
                        </div>
                        <div class="date-input">
                            <input type="date" name="to" value="{{ $toQuery }}" onchange="this.form.submit()">
                            <i data-lucide="calendar"></i>
                        </div>
                    </div>
                </form>
            </div>
            <div class="summary-grid stats-grid-4">
                <div class="summary-card blue">
                    <div class="card-icon">
                        <i data-lucide="user"></i>
                    </div>
                    <p>Total Employee</p>
                    <h3>{{ $totalCount }}</h3>
                </div>
                <div class="summary-card green">
                    <div class="card-icon">
                        <i data-lucide="user-check"></i>
                    </div>
                    <p>Active Employee</p>
                    <h3>{{ $activeCount }}</h3>
                </div>
                <div class="summary-card purple">
                    <div class="card-icon">
                        <i data-lucide="calendar-check"></i>
                    </div>
                    <p>Total Leads Assigned</p>
                    <h3>{{ $leadsAssignedCount }}</h3>
                </div>
                <div class="summary-card ">
                    <div class="card-icon orange">
                        <i data-lucide="list-todo"></i>
                    </div>
                    <p>Pending Tasks</p>
                    <h3>{{ $pendingTasksCount }}</h3>
                </div>
            </div>
        </div>

        @if (session('success'))
        <div class="alert alert-success"
            style="padding: 12px 20px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            {{ session('success') }}
        </div>
        @endif

        @if (session('error'))
        <div class="alert alert-danger"
            style="padding: 12px 20px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            {{ session('error') }}
        </div>
        @endif

        <section class="common-table-section">
            <div class="common-table-card">
                <div class="common-table-header crm-lead-header">
                    <div class="crm-lead-title">
                        <p>
                            @if ($employees && $employees->total() > 0)
                            Showing <strong>{{ $employees->firstItem() }} - {{ $employees->lastItem() }}</strong> from
                            <strong>{{ $employees->total() }}</strong> Employee
                            @else
                            Showing <strong>0</strong> Employee
                            @endif
                        </p>
                    </div>

                    <form method="GET" action="{{ route('crm.employees') }}" class="table-search">
                        @if (request('status'))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                        @endif
                        @if (request('role'))
                        <input type="hidden" name="role" value="{{ request('role') }}">
                        @endif
                        @if (request('from'))
                        <input type="hidden" name="from" value="{{ request('from') }}">
                        @endif
                        @if (request('to'))
                        <input type="hidden" name="to" value="{{ request('to') }}">
                        @endif
                        <input type="text" id="employeeSearch" name="search" value="{{ $searchQuery }}"
                            placeholder="Search Employee...">
                        <i data-lucide="search"></i>
                    </form>
                </div>

                <form method="GET" action="{{ route('crm.employees') }}" id="filterForm">
                    @if (request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                    @endif
                    @if (request('from'))
                    <input type="hidden" name="from" value="{{ request('from') }}">
                    @endif
                    @if (request('to'))
                    <input type="hidden" name="to" value="{{ request('to') }}">
                    @endif
                    <div class="table-filter-wrap{{ request('status') || request('role') ? ' active' : '' }}" id="filterPanel">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <h6>Status :</h6>
                                <div class="filter-options">
                                    <select name="status" onchange="this.form.submit()">
                                        <option value="">All</option>
                                        <option value="active" {{ strtolower($statusQuery) === 'active' ? 'selected' : '' }}>
                                            Active</option>
                                        <option value="inactive"
                                            {{ strtolower($statusQuery) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <div class="filter-group">
                                <h6>Role :</h6>
                                <div class="filter-options">
                                    <select name="role" onchange="this.form.submit()">
                                        <option value="">All Roles</option>
                                        @foreach ($roleTitles as $val => $label)
                                        <option value="{{ $val }}"
                                            {{ strcasecmp((string) $roleQuery, (string) $val) === 0 ? 'selected' : '' }}>
                                            {{ $label }}
                                        </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="filter-group">
                                <h6>Actions :</h6>
                                <div>
                                    <a href="{{ route('crm.employees') }}" class="btn"
                                        style="padding: 6px 14px; font-size: 12px; background: #e2e8f0; border-radius: 6px; color: #475569; text-decoration: none; display: inline-block;">Clear
                                        Filters</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="table-filter">
                        <div class="border-line"></div>
                        <button class="filter-btn" id="toggleFilter" type="button">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9"
                                fill="none">
                                <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Filters</span>
                        </button>
                    </div>
                </form>

                <table>
                    <thead>
                        <tr class="table-head">
                            <td>Id</td>
                            <td>Customer Information</td>
                            <td>Email</td>
                            <td>Phone</td>
                            <td class="status-col">Status</td>
                            <td style="text-align: center;">Action</td>
                        </tr>
                    </thead>

                    <tbody class="table-body">
                        @forelse ($employees as $item)
                        @php
                        $id = 'EMP' . str_pad($item->id, 4, '0', STR_PAD_LEFT);
                        $name = $item->name ?? '—';
                        $rawRole = $item->role ?? '';
                        $role = $roleTitles[$rawRole] ?? ucwords(str_replace('_', ' ', $rawRole ?: '—'));
                        $email = $item->email ?? '—';
                        $phone = $item->mobile ?? '—';
                        $status = $item->status ?? 'active';
                        $initial = strtoupper(substr(trim($name), 0, 1)) ?: 'E';
                        $colorIndex = crc32($name) % count($avatarColors);
                        $avatarClass = $avatarColors[abs($colorIndex)];
                        $isActive = strtolower($status) === 'active';
                        @endphp
                        <tr class="table-row order-row">
                            <td class="order-id">
                                <span>{{ $id }}</span>
                            </td>

                            <td class="customer">
                                @if ($item->avatar_url)
                                <img src="{{ $item->avatar_url }}" alt="{{ $name }}" class="avatar"
                                    style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover; flex-shrink: 0; display: inline-block;">
                                @else
                                <div class="avatar {{ $avatarClass }}">
                                    {{ $initial }}
                                </div>
                                @endif
                                <div>
                                    <h5><a href="{{ route('crm.employee.view', $item->id) }}">{{ $name }}</a></h5>
                                    <p>
                                        {{ $role }}
                                        @if (strtolower((string) $rawRole) === 'executive')
                                        · <a href="{{ route('crm.leads', ['assigned_to' => $name]) }}">{{ (int) ($item->leads_count ?? 0) }} Leads</a>
                                        @endif
                                    </p>
                                </div>
                            </td>

                            <td class="contact-info">
                                <div>
                                    <h5>{{ $email }}</h5>
                                </div>
                            </td>

                            <td class="contact-info">
                                <div>
                                    <p>{{ $phone }}</p>
                                </div>
                            </td>

                            <td class="status-col">
                                <span class="badge {{ $isActive ? 'active' : 'inactive' }}">
                                    {{ ucfirst($status) }}
                                </span>
                            </td>

                            <td>
                                <div class="actions">
                                    <a href="{{ Route::has('crm.employee.edit') ? route('crm.employee.edit', $item->id) : '#' }}"
                                        class="action-btn" title="Edit Employee">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                    <a href="{{ route('crm.employee.permissions', ['employee_id' => $item->id, 'role' => $rawRole ?: null]) }}"
                                        class="action-btn" title="Employee Permissions">
                                        <i data-lucide="shield"></i>
                                    </a>
                                    <a href="{{ route('crm.employee.view', ['id' => $item->id]) }}" class="action-btn"
                                        title="View Employee Details">
                                        <i data-lucide="eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 48px 16px; color: #64748b;">
                                <div
                                    style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px;">
                                    <i data-lucide="users" style="width: 36px; height: 36px; color: #94a3b8;"></i>
                                    <p style="margin: 0; font-size: 14px; font-weight: 500;">No employees found.</p>
                                    <a href="{{ route('crm.employee.create') }}"
                                        style="color: #0056b3; font-size: 13px; font-weight: 600; text-decoration: underline;">Add
                                        New Employee</a>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>

                @if ($employees && method_exists($employees, 'hasPages') && $employees->hasPages())
                <div class="table-pagination">
                    @if ($employees->onFirstPage())
                        <a href="#" class="page-btn"><i data-lucide="chevron-left"></i></a>
                    @else
                        <a href="{{ $employees->previousPageUrl() }}" class="page-btn"><i data-lucide="chevron-left"></i></a>
                    @endif

                    @php $lastPage = max($employees->lastPage(), 1); @endphp
                    @for ($page = 1; $page <= min($lastPage, 5); $page++)
                        <a href="{{ $employees->url($page) }}" class="page-btn {{ $page == $employees->currentPage() ? 'active' : '' }}">{{ $page }}</a>
                    @endfor

                    @if ($employees->hasMorePages())
                        <a href="{{ $employees->nextPageUrl() }}" class="page-btn"><i data-lucide="chevron-right"></i></a>
                    @else
                        <a href="#" class="page-btn"><i data-lucide="chevron-right"></i></a>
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

        var searchInput = document.getElementById('employeeSearch');
        var searchForm = document.querySelector('form.table-search');
        var searchTimer = null;
        var searchAbortCtrl = null;

        function doLiveSearch() {
            if (!searchForm) return;

            if (searchAbortCtrl) {
                searchAbortCtrl.abort();
            }
            searchAbortCtrl = new AbortController();

            var formData = new FormData(searchForm);
            var params = new URLSearchParams(formData);
            var url = searchForm.action + '?' + params.toString();
            var tbody = document.querySelector('.common-table-card tbody, .crm-lead-table tbody, table tbody');
            if (tbody) {
                tbody.style.opacity = '0.55';
                tbody.style.transition = 'opacity 0.2s';
            }

            fetch(url, {
                signal: searchAbortCtrl.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function(res) { return res.text(); })
                .then(function(html) {
                    var parser = new DOMParser();
                    var doc = parser.parseFromString(html, 'text/html');

                    var newTitle = doc.querySelector('.crm-lead-title, .common-table-header p');
                    var curTitle = document.querySelector('.crm-lead-title, .common-table-header p');
                    if (newTitle && curTitle) {
                        curTitle.innerHTML = newTitle.innerHTML;
                    }

                    var newTbody = doc.querySelector('.common-table-card tbody, .crm-lead-table tbody, table tbody');
                    if (newTbody && tbody) {
                        tbody.innerHTML = newTbody.innerHTML;
                        tbody.style.opacity = '1';
                    }

                    var newPagination = doc.querySelector('.table-pagination');
                    var curPagination = document.querySelector('.table-pagination');
                    if (newPagination && curPagination) {
                        curPagination.innerHTML = newPagination.innerHTML;
                    } else if (!newPagination && curPagination) {
                        curPagination.innerHTML = '';
                    }

                    var filterPanelSearch = document.querySelector('#filterForm input[name="search"], #filterPanel input[name="search"]');
                    if (filterPanelSearch && searchInput) {
                        filterPanelSearch.value = searchInput.value;
                    }

                    window.history.replaceState({}, '', url);
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                })
                .catch(function(err) {
                    if (err.name !== 'AbortError' && tbody) {
                        tbody.style.opacity = '1';
                    }
                });
        }

        if (searchInput && searchForm) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(doLiveSearch, 250);
            });
            searchInput.addEventListener('keyup', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(searchTimer);
                    doLiveSearch();
                }
            });
            searchForm.addEventListener('submit', function(e) {
                e.preventDefault();
                clearTimeout(searchTimer);
                doLiveSearch();
            });
        }
    });
</script>
</main>
@endsection
