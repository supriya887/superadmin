@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
@php
$filters = $filters ?? [];
$filterOptions = $filter_options ?? [];
$chart = $chart ?? ['labels' => [], 'values' => [], 'label' => 'Value', 'format' => 'count'];
$filtersOpen = request()->has('filter_open')
|| ($filters['from'] ?? null)
|| ($filters['to'] ?? null)
|| ($filters['employee'] ?? null)
|| ($filters['status'] ?? null)
|| ($filters['source'] ?? null)
|| ($filters['search'] ?? null)
|| (($filters['date_type'] ?? 'created') !== 'created');
$isLeadReport = in_array($key ?? '', ['leads', 'sources', 'conversion', 'unassigned', 'scheduled', 'overdue', 'activities'], true);
$recordCount = $rows->count();
@endphp
<div class="crm-reports-page crm-reports-detail">
    <div class="page-header rpt-detail-header">
        <div class="rpt-detail-title">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('crm.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('crm.reports') }}">Reports</a>
                    <span>/</span>
                </p>
            </div>
            <h2>{{ $title }}</h2>
        </div>
        <div class="rpt-header-actions">
            <a href="{{ route('crm.reports') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card rpt-card rpt-chart-card">
            <div class="common-table-header rpt-detail-table-head">
                <div>
                    <h3>{{ $title }}</h3>
                    <p class="rpt-sub">{{ $recordCount }} records</p>
                </div>
                <div class="rpt-toolbar">
                    <a href="{{ $export_xlsx_url ?? (($export_url ?? '#') . (str_contains($export_url ?? '', '?') ? '&' : '?') . 'format=xlsx') }}" class="crm-action-btn active">
                        <i data-lucide="upload"></i>
                        <span>Export XLSX</span>
                    </a>
                    <a href="{{ $export_pdf_url ?? (($export_url ?? '#') . (str_contains($export_url ?? '', '?') ? '&' : '?') . 'format=pdf') }}" class="crm-action-btn ">
                        <i data-lucide="file-text"></i>
                        <span>Download PDF</span>
                    </a>
                </div>
            </div>
            <div class="rpt-chart-wrap">
                <canvas id="rptDetailChart" height="110"></canvas>
                <p class="rpt-sub rpt-chart-empty" id="rptChartEmpty" style="display:none;padding:24px 0;text-align:center;">No chart data for this report.</p>
            </div>
        </div>
    </section>

    <section class="common-table-section">
        <div class="common-table-card rpt-card">
            <div class="common-table-header rpt-detail-table-head">
                <div>
                    <h3>{{ $title }}</h3>
                    <p class="rpt-sub">{{ $recordCount }} records</p>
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
                        <tr class="crm-empty-row">
                            <td class="crm-empty-msg" colspan="{{ count($columns) }}">No records found for the selected filters.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<script>
    (function() {
        var toggle = document.getElementById('toggleFilter');
        var panel = document.getElementById('filterPanel');
        var reset = document.getElementById('resetFilters');
        if (toggle && panel) {
            toggle.addEventListener('click', function() {
                panel.classList.toggle('active');
                toggle.classList.toggle('is-open');
                if (reset) {
                    reset.style.display = panel.classList.contains('active') ? '' : 'none';
                }
            });
        }
    })();
</script>
</main>
@endsection

@push('scripts')
<script>
    (function() {
        var chartData = @json($chart);
        var canvas = document.getElementById('rptDetailChart');
        var emptyEl = document.getElementById('rptChartEmpty');

        function formatAxis(v, asMoney) {
            var n = Number(v) || 0;
            if (!asMoney) return String(Math.round(n));
            var abs = Math.abs(n);
            if (abs >= 10000000) return '?' + (n / 10000000).toFixed(1).replace(/\.0$/, '') + ' Cr';
            if (abs >= 100000) return '?' + (n / 100000).toFixed(1).replace(/\.0$/, '') + ' L';
            if (abs >= 1000) return '?' + Math.round(n).toLocaleString('en-IN');
            return '?' + Math.round(n);
        }

        function renderChart() {
            if (!canvas) return;
            if (typeof Chart === 'undefined') {
                setTimeout(renderChart, 50);
                return;
            }
            var labels = chartData.labels || [];
            var values = chartData.values || [];
            if (!labels.length || !values.length) {
                if (emptyEl) emptyEl.style.display = '';
                return;
            }
            var asMoney = (chartData.format || 'money') === 'money';
            new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: chartData.label || 'Value',
                        data: values,
                        backgroundColor: '#3b82f6',
                        borderRadius: 6,
                        maxBarThickness: 48
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(ctx) {
                                    return formatAxis(ctx.raw, asMoney);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                maxRotation: 45,
                                minRotation: 45,
                                color: '#64748b',
                                font: {
                                    size: 11
                                }
                            },
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                color: '#64748b',
                                precision: 0,
                                callback: function(v) {
                                    return formatAxis(v, asMoney);
                                }
                            },
                            grid: {
                                color: '#eef2f7'
                            }
                        }
                    }
                }
            });
            if (window.lucide) lucide.createIcons();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', renderChart);
        } else {
            renderChart();
        }
    })();
</script>
@endpush
