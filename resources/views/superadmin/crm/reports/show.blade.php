@extends('superadmin.layouts.crm')

@section('content')
@php
    $filters = $filters ?? [];
    $filterOptions = $filter_options ?? [];
    $kpis = $kpis ?? [];
    $filtersOpen = request()->has('filter_open')
        || ($filters['from'] ?? null)
        || ($filters['to'] ?? null)
        || ($filters['employee'] ?? null)
        || ($filters['status'] ?? null)
        || ($filters['source'] ?? null)
        || ($filters['search'] ?? null)
        || (($filters['date_type'] ?? 'created') !== 'created');
    $isLeadReport = in_array($key ?? '', ['leads', 'sources', 'conversion', 'unassigned', 'scheduled', 'overdue', 'activities'], true);
@endphp
<div class="crm-reports-page">
    <div class="page-header" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('crm.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('crm.reports') }}">Reports</a>
                    <span>/</span>
                    <span>{{ $title }}</span>
                </p>
            </div>
            <h2>{{ $title }}</h2>
            <p class="rpt-sub" style="margin-top:4px;">{{ $subtitle ?? 'New business only · Detailed report' }}</p>
        </div>
        <div class="rpt-header-actions">
            <a href="{{ $export_url ?? route('crm.reports.export', $key ?? 'sales') }}" class="submit-btn rpt-export-btn">
                <i data-lucide="download"></i>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('crm.reports') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    @if(!empty($kpis))
        <div class="stats-grid rpt-detail-kpis">
            @foreach ($kpis as $kpi)
                <div class="summary-card rpt-kpi tone-{{ $kpi['tone'] ?? 'blue' }}">
                    <p>{{ $kpi['label'] }}</p>
                    <h3>{{ $kpi['value'] }}</h3>
                </div>
            @endforeach
        </div>
    @endif

    <section class="common-table-section">
        <div class="common-table-card rpt-card">
            <div class="common-table-header" style="flex-wrap:wrap;gap:12px;">
                <div>
                    <h3>{{ $title }}</h3>
                    <p class="rpt-sub">{{ $rows->count() }} records · filtered view</p>
                </div>
                <div class="rpt-toolbar">
                    <form method="GET" action="{{ route('crm.reports.show', $key) }}" class="search-box rpt-search">
                        @foreach (request()->except(['search', 'page']) as $qKey => $qVal)
                            @if (is_scalar($qVal) && $qVal !== '')
                                <input type="hidden" name="{{ $qKey }}" value="{{ $qVal }}">
                            @endif
                        @endforeach
                        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search name / company">
                        <button type="submit"><i data-lucide="search"></i></button>
                    </form>
                    <button class="filter-btn{{ $filtersOpen ? ' is-open' : '' }}" id="toggleFilter" type="button">
                        <i data-lucide="sliders-horizontal"></i>
                        <span>Filters</span>
                    </button>
                    <a href="{{ route('crm.reports.show', $key) }}" class="filter-btn" style="{{ $filtersOpen ? '' : 'display:none;' }}" id="resetFilters">
                        Reset
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('crm.reports.show', $key) }}"
                class="table-filter-wrap{{ $filtersOpen ? ' active' : '' }}" id="filterPanel">
                <div class="filter-grid rpt-filter-grid">
                    <div class="filter-group">
                        <h6>Date Type</h6>
                        <div class="filter-options">
                            <select name="date_type" onchange="this.form.submit()">
                                @foreach (($filterOptions['date_types'] ?? []) as $dt)
                                    <option value="{{ $dt['key'] }}" {{ ($filters['date_type'] ?? '') === $dt['key'] ? 'selected' : '' }}>
                                        {{ $dt['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h6>Date Range</h6>
                        <div class="date-range">
                            <div class="date-input">
                                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" onchange="this.form.submit()">
                            </div>
                            <div class="date-input">
                                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" onchange="this.form.submit()">
                            </div>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h6>Employee</h6>
                        <div class="filter-options">
                            <select name="employee" onchange="this.form.submit()">
                                <option value="">All</option>
                                @foreach (($filterOptions['employees'] ?? []) as $empName)
                                    <option value="{{ $empName }}" {{ ($filters['employee'] ?? '') === $empName ? 'selected' : '' }}>
                                        {{ $empName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h6>Status</h6>
                        <div class="filter-options">
                            <select name="status" onchange="this.form.submit()">
                                <option value="">All</option>
                                @foreach (($isLeadReport ? ($filterOptions['lead_statuses'] ?? []) : ($filterOptions['quote_statuses'] ?? [])) as $st)
                                    <option value="{{ $st }}" {{ ($filters['status'] ?? '') === $st ? 'selected' : '' }}>
                                        {{ $st }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @if ($isLeadReport)
                        <div class="filter-group">
                            <h6>Source</h6>
                            <div class="filter-options">
                                <select name="source" onchange="this.form.submit()">
                                    <option value="">All</option>
                                    @foreach (($filterOptions['sources'] ?? []) as $src)
                                        <option value="{{ $src }}" {{ ($filters['source'] ?? '') === $src ? 'selected' : '' }}>
                                            {{ $src }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif
                </div>
            </form>

            <div class="crm-lead-table-wrap">
                <table class="rpt-emp-table rpt-detail-table">
                    <thead>
                        <tr>
                            @foreach ($columns as $column)
                                <th>{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                @foreach ($row as $cell)
                                    <td>
                                        @if (!empty($cell['href']))
                                            <a href="{{ $cell['href'] }}">{{ $cell['text'] }}</a>
                                        @else
                                            {{ $cell['text'] }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) }}">No records found for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<script>
    (function () {
        var toggle = document.getElementById('toggleFilter');
        var panel = document.getElementById('filterPanel');
        var reset = document.getElementById('resetFilters');
        if (toggle && panel) {
            toggle.addEventListener('click', function () {
                panel.classList.toggle('active');
                toggle.classList.toggle('is-open');
                if (reset) {
                    reset.style.display = panel.classList.contains('active') ? '' : 'none';
                }
            });
        }
    })();
</script>
@endsection
