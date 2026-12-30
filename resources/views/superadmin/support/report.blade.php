@extends('superadmin.layouts.app')

@section('content')
@php
    $totals = [
        ['label' => 'Assigned', 'value' => $rows->sum('assigned'), 'icon' => 'ticket', 'color' => 'blue'],
        ['label' => 'Pending', 'value' => $rows->sum('pending'), 'icon' => 'clock-3', 'color' => 'orange'],
        ['label' => 'Resolved', 'value' => $rows->sum('resolved'), 'icon' => 'ticket-check', 'color' => 'green'],
        ['label' => 'Closed', 'value' => $rows->sum('closed'), 'icon' => 'circle-x', 'color' => 'red'],
    ];
    $fmtTime = fn ($h) => $h === null ? '-' : ($h < 1 ? round($h * 60) . ' min' : ($h < 24 ? round($h, 1) . ' hrs' : round($h / 24, 1) . ' days'));
@endphp

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('superadmin.support.index') }}">Support</a>
                    <span>/</span>
                    <span>Agent Report</span>
                </p>
            </div>
            <h2>Agent Report</h2>
        </div>

        <div class="back">
            <a href="{{ route('superadmin.support.index') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="dashboard-stats">
        <div class="summary-section">
            <div class="stats-grid stats-grid-4">
                @foreach($totals as $t)
                    <div class="summary-card">
                        <div class="card-icon {{ $t['color'] }}">
                            <i data-lucide="{{ $t['icon'] }}"></i>
                        </div>
                        <div class="stat-content">
                            <h4>{{ $t['label'] }}</h4>
                            <h2>{{ number_format($t['value']) }}</h2>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>Tickets Resolved by Agent</h3>
                    <p id="reportShowingText">Showing 0 - 0 from <strong>{{ $rows->count() }}</strong> Agents</p>
                </div>

                <div class="table-search">
                    <input type="text" id="agentReportSearch" placeholder="Search Agent">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <div class="table-filter-wrap" id="filterPanel">
                <form method="GET" class="filter-grid">
                    <div class="filter-group">
                        <h6>Created Date Range :</h6>
                        <div class="date-range">
                            <div class="date-input">
                                <input type="date" name="from" value="{{ $from }}" style="width: 145px; padding: 0 12px;">
                            </div>
                            <div class="date-input">
                                <input type="date" name="to" value="{{ $to }}" style="width: 145px; padding: 0 12px;">
                            </div>
                            <button type="submit" class="chip active">Filter</button>
                            @if($from || $to)
                                <a href="{{ route('superadmin.support.report') }}" class="chip">Reset</a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>

            <div class="table-filter">
                <div class="border-line"></div>
                <button type="button" class="filter-btn" id="toggleFilter">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Filters</span>
                </button>
            </div>

            <table class="st-table" id="agentReportTable">
                <thead>
                    <tr class="table-head">
                        <td class="status-col">Total Done</td>
                        <td>Agent</td>
                        <td class="status-col">Assigned</td>
                        <td class="status-col">Pending</td>
                        <td class="status-col">Resolved</td>
                        <td class="status-col">Closed</td>
                        <td class="status-col">Rate &amp; Avg. Time</td>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @foreach($rows as $r)
                        <tr class="st-row table-row">
                            <td class="order-id" data-order="{{ $r->done }}">
                                <span>{{ $r->done }}</span>
                            </td>
                            <td class="customer">
                                <div class="avatar blue">{{ strtoupper(mb_substr($r->name, 0, 1)) }}</div>
                                <div>
                                    <h5>{{ $r->name }}</h5>
                                </div>
                            </td>
                            <td class="status-col">{{ $r->assigned }}</td>
                            <td class="status-col"><span class="badge pending">{{ $r->pending }}</span></td>
                            <td class="status-col"><span class="badge resolved">{{ $r->resolved }}</span></td>
                            <td class="status-col"><span class="badge inactive">{{ $r->closed }}</span></td>
                            <td class="status-col" data-order="{{ $r->rate }}">
                                <strong>{{ $r->rate }}%</strong> · {{ $fmtTime($r->avg_hours) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="table-pagination" id="agentReportPagination"></div>

        </div>
    </section>
@endsection

@push('scripts')
<script>
$(function () {
    if (!$.fn.DataTable) return;

    function renderPagination(pageInfo, tableInstance) {
        var $pager = $('#agentReportPagination').empty();
        if (!pageInfo || pageInfo.pages <= 1) {
            return;
        }

        var current = pageInfo.page;
        var pages = pageInfo.pages;

        function addBtn(label, page, active, disabled) {
            var $a = $('<a href="#" class="page-btn"></a>');
            if (typeof label === 'string' && label.indexOf('<') === 0) {
                $a.html(label);
            } else {
                $a.text(label);
            }
            if (active) $a.addClass('active');
            if (disabled) {
                $a.addClass('disabled').css('pointer-events', 'none');
            } else {
                $a.on('click', function (e) {
                    e.preventDefault();
                    tableInstance.page(page).draw('page');
                });
            }
            $pager.append($a);
        }

        addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);

        var startPage = Math.max(0, current - 2);
        var endPage = Math.min(pages - 1, startPage + 4);
        startPage = Math.max(0, endPage - 4);

        for (var i = startPage; i <= endPage; i++) {
            addBtn(String(i + 1), i, i === current, false);
        }

        addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    var table = $('#agentReportTable').DataTable({
        order: [[0, 'desc']],
        pageLength: 10,
        searching: true,
        info: false,
        lengthChange: false,
        autoWidth: false,
        dom: 't',
        drawCallback: function () {
            var api = this.api();
            var pageInfo = api.page.info();
            var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
            var to = Math.min(pageInfo.start + pageInfo.length, pageInfo.recordsDisplay);

            $('#reportShowingText').html(
                'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Agents'
            );

            renderPagination(pageInfo, api);
            if (window.lucide) {
                lucide.createIcons();
            }
        },
        language: {
            emptyTable: 'No support agents found'
        }
    });

    $('#agentReportSearch').on('input keyup', function () {
        table.search(this.value).draw();
    });
});
</script>
@endpush
