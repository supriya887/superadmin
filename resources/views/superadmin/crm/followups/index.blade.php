@extends('superadmin.layouts.crm')

@section('content')

{{-- Follow-up due popup (Follow-ups page only; opened by footer poll JS) --}}
<div class="fu-due-modal" id="followupDueModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="followupDueTitle">
    <div class="fu-due-backdrop" data-fu-close></div>
    <div class="fu-due-card">
        <div class="fu-due-head">
            <div>
                <p class="fu-due-eyebrow">Reminders</p>
                <h3 id="followupDueTitle">Follow-ups need attention</h3>
                <p class="fu-due-count" id="followupDueCount">Checking…</p>
            </div>
            <button type="button" class="fu-due-x" data-fu-close aria-label="Close">&times;</button>
        </div>
        <div class="fu-due-list" id="followupDueList"></div>
        <div class="fu-due-actions">
            <button type="button" class="submit-btn back-btn" data-fu-close>Later</button>
            <a href="{{ route('crm.followups', ['filter' => 'today']) }}" class="submit-btn" id="followupDueTodayBtn">Today</a>
            <a href="{{ route('crm.followups', ['filter' => 'overdue']) }}" class="submit-btn" id="followupDueOverdueBtn">View Overdue</a>
        </div>
    </div>
</div>

<style>
    .submit-btn.back-btn {
        background: transparent;
        border: 1px solid #d9d9d9 !important;
        background: #fff;
        color: #4a4a4a;
    }

    .fu-due-modal {
        position: fixed;
        inset: 0;
        z-index: 12000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .fu-due-modal.show {
        display: flex;
    }

    .fu-due-backdrop {
        position: absolute;
        inset: 0;
        background: rgba(15, 23, 42, .45);
    }

    .fu-due-card {
        position: relative;
        width: min(520px, 100%);
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .25);
        overflow: hidden;
        animation: fuDueIn .25s ease;
    }

    @keyframes fuDueIn {
        from {
            opacity: 0;
            transform: translateY(12px) scale(.98);
        }

        to {
            opacity: 1;
            transform: none;
        }
    }

    .fu-due-head {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 20px 20px 12px;
        border-bottom: 1px solid #eef2f7;
    }

    .fu-due-eyebrow {
        margin: 0;
        font-size: 11px;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #64748b;
        font-weight: 700;
    }

    .fu-due-head h3 {
        margin: 4px 0 0;
        font-size: 18px;
        color: #0f172a;
    }

    .fu-due-count {
        margin: 6px 0 0;
        font-size: 13px;
        color: #075db5;
        font-weight: 600;
    }

    .fu-due-x {
        border: 0;
        background: #f1f5f9;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        color: #64748b;
    }

    .fu-due-list {
        max-height: 320px;
        overflow: auto;
        padding: 8px 12px;
    }

    .fu-due-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 10px;
        border-radius: 10px;
        text-decoration: none;
        color: inherit;
    }

    .fu-due-item:hover {
        background: #f8fbff;
    }

    .fu-due-tag {
        flex: 0 0 auto;
        font-size: 11px;
        font-weight: 700;
        padding: 4px 8px;
        border-radius: 99px;
    }

    .fu-due-tag.is-overdue {
        background: #fee2e2;
        color: #b91c1c;
    }

    .fu-due-tag.is-today {
        background: #dbeafe;
        color: #1d4ed8;
    }

    .fu-due-tag.is-call {
        background: #ecfdf5;
        color: #047857;
    }

    .fu-due-tag.is-meeting {
        background: #f3e8ff;
        color: #7e22ce;
    }

    .crm-fu-table .note-col,
    .crm-fu-table td.note-col {
        max-width: 100%;
        height: 100%;
        padding: 8px;
        vertical-align: middle;
        background: #F5F8FC;
        border-radius: 8px;
        overflow: hidden;
    }

    .fu-note-cell {
        font-size: 13px;
        color: #475569;
        line-height: 1.35;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        word-break: break-word;
    }

    .fu-due-main {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .fu-due-main strong {
        font-size: 14px;
        color: #0f172a;
    }

    .fu-due-main small {
        font-size: 12px;
        color: #64748b;
    }

    .fu-due-type-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        margin-top: 2px;
    }

    .fu-due-meet-link {
        font-size: 12px;
        font-weight: 600;
        color: #075db5;
        text-decoration: none;
    }

    .fu-due-meet-link:hover {
        text-decoration: underline;
    }

    .fu-due-item i {
        width: 16px;
        height: 16px;
        color: #94a3b8;
        flex: 0 0 auto;
    }

    .fu-due-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 14px 16px 16px;
        border-top: 1px solid #eef2f7;
        flex-wrap: wrap;
    }

    .fu-due-empty {
        padding: 16px;
        color: #64748b;
        margin: 0;
    }
</style>

<div class="crm-page">
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('crm.dashboard') }}">Dashboard</a><span>/</span> </p>
            </div>
            <h2>Follow-Ups </h2>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success success-alert">
        {{ session('success') }}
    </div>
    @endif

    <section class="common-table-section">

        <div class="crm-lead-tabs">

            {{-- All Follow-Ups --}}
            <a href="{{ route('crm.followups', array_filter([
                'search' => request('search')
            ])) }}"
                class="{{ !request('filter') ? 'active' : '' }}">
                All Follow-Ups
            </a>

            {{-- Overdue --}}
            <a href="{{ route('crm.followups', array_filter([
                'filter' => 'overdue',
                'search' => request('search')
            ])) }}"
                class="{{ request('filter') === 'overdue' ? 'active' : '' }}">
                Overdue
            </a>

            {{-- Today --}}
            <a href="{{ route('crm.followups', array_filter([
                'filter' => 'today',
                'search' => request('search')
            ])) }}"
                class="{{ request('filter') === 'today' ? 'active' : '' }}">
                Today
            </a>

            {{-- Upcoming --}}
            <a href="{{ route('crm.followups', array_filter([
                'filter' => 'upcoming',
                'search' => request('search')
            ])) }}"
                class="{{ request('filter') === 'upcoming' ? 'active' : '' }}">
                Upcoming
            </a>

            {{-- Calls (same tab style as Overdue / Upcoming) --}}
            <a href="{{ route('crm.followups', array_filter([
                'filter' => 'call',
                'search' => request('search')
            ], fn ($v) => $v !== null && $v !== '')) }}"
                class="{{ request('filter') === 'call' ? 'active' : '' }}">
                Calls
            </a>

            {{-- Meetings --}}
            <a href="{{ route('crm.followups', array_filter([
                'filter' => 'meeting',
                'search' => request('search')
            ], fn ($v) => $v !== null && $v !== '')) }}"
                class="{{ request('filter') === 'meeting' ? 'active' : '' }}">
                Meetings
            </a>

        </div>


        <div class="common-table-card">

            {{-- Header --}}
            <div class="common-table-header crm-lead-header">

                <div class="crm-lead-title">

                    <p>
                        Showing
                        <strong>
                            {{ $leads->firstItem() ?? 0 }}
                            -
                            {{ $leads->lastItem() ?? 0 }}
                        </strong>
                        from
                        <strong>
                            {{ $leads->total() }}
                        </strong>
                        Follow-Ups
                    </p>

                    <span class="header-divider"></span>

                    <label class="items-selected">

                        <input type="checkbox" id="selectAll">

                        <div>
                            <span id="selectedLeadCount">0</span>
                            /{{ $leads->count() }} Items Selected
                        </div>

                    </label>

                </div>


                {{-- Search --}}
                <form method="GET"
                    action="{{ route('crm.followups') }}"
                    class="table-search">

                    @if(request('filter'))
                    <input type="hidden"
                        name="filter"
                        value="{{ request('filter') }}">
                    @endif
                    @if(request('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                    @if(request('assigned_to'))
                    <input type="hidden" name="assigned_to" value="{{ request('assigned_to') }}">
                    @endif
                    @if(request('from'))
                    <input type="hidden" name="from" value="{{ request('from') }}">
                    @endif
                    @if(request('to'))
                    <input type="hidden" name="to" value="{{ request('to') }}">
                    @endif

                    <input
                        type="text"
                        id="partnerSearch"
                        name="search"
                        value="{{ request('search') }}"
                        placeholder="Search Follow-Ups">

                    <i data-lucide="search"></i>

                </form>

            </div>


            @php
            $employees = $employees ?? [];
            $leadStatuses = $leadStatuses ?? [];
            $filtersOpen = $filtersOpen ?? false;
            $statusQuery = request('status', '');
            $assignedQuery = request('assigned_to', '');
            $dateFrom = request('from', '');
            $dateTo = request('to', '');
            @endphp

            {{-- Filter panel (opened by #toggleFilter via crm/js/script.js) --}}
            <form method="GET"
                action="{{ route('crm.followups') }}"
                class="table-filter-wrap{{ $filtersOpen ? ' active' : '' }}"
                id="filterPanel">

                @if(request('filter'))
                <input type="hidden" name="filter" value="{{ request('filter') }}">
                @endif
                @if(request('search'))
                <input type="hidden" name="search" value="{{ request('search') }}">
                @endif
                <input type="hidden" name="filter_open" value="1">

                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Follow Up Date :</h6>
                        <div class="date-range">
                            <div class="date-input">
                                <input type="date" name="from" value="{{ $dateFrom }}" onchange="this.form.submit()">
                                <i data-lucide="calendar"></i>
                            </div>
                            <div class="date-input">
                                <input type="date" name="to" value="{{ $dateTo }}" onchange="this.form.submit()">
                                <i data-lucide="calendar"></i>
                            </div>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options">
                            <select name="status" onchange="this.form.submit()">
                                <option value="">Select</option>
                                @foreach ($leadStatuses as $st)
                                <option value="{{ $st }}" @selected($statusQuery===$st)>{{ $st }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="filter-group">
                        <h6>Employee :</h6>
                        <div class="filter-options">
                            <select name="assigned_to" onchange="this.form.submit()">
                                <option value="">Select</option>
                                @foreach ($employees as $employee)
                                @php $empName = is_object($employee) ? ($employee->name ?? '') : (string) $employee; @endphp
                                @if($empName !== '')
                                <option value="{{ $empName }}" @selected(strcasecmp($assignedQuery, $empName)===0)>{{ $empName }}</option>
                                @endif
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </form>

            <div class="table-filter">
                <div class="border-line"></div>

                <button class="filter-btn{{ $filtersOpen ? ' is-open' : '' }}"
                    id="toggleFilter"
                    type="button">
                    @if ($filtersOpen)
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none">
                        <path d="M9 3L3 9M3 3L9 9" stroke="white" stroke-width="1.5" stroke-linecap="round"
                            stroke-linejoin="round" />
                    </svg>
                    <span>Close</span>
                    @else
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Filters</span>
                    @endif
                </button>

                <a href="{{ route('crm.followups', array_filter(['filter' => request('filter'), 'search' => request('search'), 'filter_open' => 1])) }}"
                    class="filter-btn"
                    id="resetFilters"
                    role="button"
                    style="{{ $filtersOpen ? 'display: inline-flex;' : 'display: none;' }}">
                    <i data-lucide="rotate-ccw" width="15" height="15"></i>
                    <span>Reset</span>
                </a>
            </div>


            {{-- Table --}}
            <table class="crm-fu-table">

                <thead>

                    <tr class="table-head">

                        <td class="select-col">

                            <input type="checkbox"
                                id="selectAllTable">

                        </td>

                        <td>
                            Customer Name
                        </td>

                        <td>
                            Contact Information
                        </td>

                        <td>
                            Note
                        </td>

                        <td class="status-col">
                            Status
                        </td>

                        <td>
                            Follow Up Date
                        </td>

                    </tr>

                </thead>


                <tbody class="table-body">

                    @forelse($leads as $lead)

                    @php

                    /*
                    * Status
                    */
                    $statusLabel = $lead->lead_status ?: 'New';

                    $status = strtolower(trim($statusLabel));

                    /*
                    * Normalize Quote statuses
                    */
                    if (in_array($status, [
                    'quote sent',
                    'quotation sent',
                    'quote send'
                    ], true)) {

                    $statusLabel = 'Quote Send';
                    $status = 'quote send';

                    }


                    /*
                    * Status Badge Class
                    */
                    $badgeClass = match ($status) {

                    'new'
                    => 'new',

                    'contacted'
                    => 'contacted',

                    'qualified'
                    => 'qualified',

                    'negotiation',
                    'in process'
                    => 'negotiation',

                    'quotation sent',
                    'quote sent',
                    'quote send',
                    'quote approved'
                    => 'quotation-sent',

                    'won',
                    'deal done'
                    => 'won',

                    'lost',
                    'not interested'
                    => 'lost',

                    'nurturing'
                    => 'nurturing',

                    default
                    => 'new',

                    };


                    /*
                    * Avatar
                    */
                    $companyName = $lead->company_name
                    ?: $lead->name
                    ?: 'L';

                    $initial = strtoupper(
                    substr($companyName, 0, 1)
                    );


                    /*
                    * Avatar Colors
                    */
                    $avatarColor = isset($avatarColors)
                    ? $avatarColors[$lead->id % count($avatarColors)]
                    : 'primary';


                    /*
                    * Assigned User
                    */
                    $assigned = $lead->assigned_to
                    ?: 'Unassigned';

                    $assignedInitial = strtoupper(
                    substr($assigned, 0, 1)
                    );

                    @endphp


                    <tr
                        class="crm-fu-row table-row"
                        data-href="{{ route('crm.followups.show', $lead->id) }}"
                        style="cursor:pointer;">

                        {{-- Checkbox --}}
                        <td class="select-col"
                            data-label="">

                            <input
                                type="checkbox"
                                name="selected_leads[]"
                                value="{{ $lead->id }}">

                        </td>


                        {{-- Customer --}}
                        <td class="customer"
                            data-label="Customer">

                            <div class="avatar {{ $avatarColor }}">
                                {{ $initial }}
                            </div>

                            <div>

                                <h5>
                                    {{ $lead->company_name }}
                                </h5>

                                <p>

                                    {{ $lead->name }}

                                    @if($lead->designation)
                                    - {{ $lead->designation }}
                                    @endif

                                </p>

                            </div>

                        </td>


                        {{-- Contact --}}
                        <td class="contact-info"
                            data-label="Contact">

                            <div>

                                <h5>
                                    {{ $lead->email }}
                                </h5>

                                <p>
                                    {{ $lead->mobile }}
                                </p>

                            </div>

                        </td>

                        {{-- Note --}}
                        <td class="note-col"
                            data-label="Note">
                            @php
                            $fuNote = trim((string) ($lead->follow_up_note ?? ''));
                            @endphp
                            <div class="fu-note-cell" title="{{ $fuNote }}">
                                {{ $fuNote !== '' ? \Illuminate\Support\Str::limit($fuNote, 80) : '—' }}
                            </div>
                        </td>


                        {{-- Status --}}
                        <td class="status-col"
                            data-label="Status">

                            <span class="badge {{ $badgeClass }}">
                                {{ $statusLabel }}
                            </span>

                        </td>


                        {{-- Follow Up --}}
                        <td class="plan-action"
                            data-label="Follow Up Date">

                            <div class="assigned-user">

                                <div class="user-info">

                                    <div class="avatar-flex">

                                        <div class="mini-avatar primary">
                                            {{ $assignedInitial }}
                                        </div>

                                        <h5>
                                            {{ $assigned }}
                                        </h5>

                                    </div>


                                    <small>

                                        @if($lead->follow_up_date)

                                        Follow up on&nbsp;

                                        <strong>
                                            {{ \Carbon\Carbon::parse($lead->follow_up_date)->format('d M, Y g:i A') }}
                                        </strong>

                                        @else

                                        Added&nbsp;

                                        <strong>
                                            {{ \Carbon\Carbon::parse($lead->created_at)->format('d M, Y h:i A') }}
                                        </strong>

                                        @endif

                                    </small>

                                </div>


                                {{-- Action --}}
                                <div class="actions">

                                    <a
                                        href="{{ route('crm.followups.show', $lead->id) }}"
                                        class="action-btn">

                                        <i data-lucide="chevron-right"></i>

                                    </a>

                                </div>

                            </div>

                        </td>

                    </tr>


                    @empty

                    <tr class="crm-fu-row table-row crm-empty-row">
                        <td class="crm-empty-msg" colspan="6">No follow-ups found.</td>
                    </tr>

                    @endforelse

                </tbody>

            </table>


            {{-- Pagination --}}
            <div class="table-pagination">

                @if($leads->onFirstPage())

                <a href="#"
                    class="page-btn">

                    <i data-lucide="chevron-left"></i>

                </a>

                @else

                <a
                    href="{{ $leads->previousPageUrl() }}"
                    class="page-btn">

                    <i data-lucide="chevron-left"></i>

                </a>

                @endif


                @php
                $lastPage = max($leads->lastPage(), 1);
                @endphp


                @for(
                $page = 1;
                $page <= min($lastPage, 5);
                    $page++
                    )

                    <a
                    href="{{ $leads->appends(request()->query())->url($page) }}"
                    class="page-btn {{ $page == $leads->currentPage() ? 'active' : '' }}">

                    {{ $page }}

                    </a>

                    @endfor


                    @if($leads->hasMorePages())

                    <a
                        href="{{ $leads->nextPageUrl() }}"
                        class="page-btn">

                        <i data-lucide="chevron-right"></i>

                    </a>

                    @else

                    <a href="#"
                        class="page-btn">

                        <i data-lucide="chevron-right"></i>

                    </a>

                    @endif

            </div>

        </div>

    </section>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        function bindRowClicks() {
            document.querySelectorAll('tr.table-row[data-href]').forEach(function(row) {
                row.onclick = function(e) {
                    if (e.target.closest('a, button, input, label')) {
                        return;
                    }
                    var href = row.getAttribute('data-href');
                    if (href) {
                        window.location.href = href;
                    }
                };
            });
        }

        bindRowClicks();

        var searchInput = document.getElementById('partnerSearch');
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
            var tbody = document.querySelector('.crm-fu-table tbody');
            if (tbody) {
                tbody.style.opacity = '0.55';
                tbody.style.transition = 'opacity 0.2s';
            }

            fetch(url, {
                    signal: searchAbortCtrl.signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(function(res) {
                    return res.text();
                })
                .then(function(html) {
                    var parser = new DOMParser();
                    var doc = parser.parseFromString(html, 'text/html');

                    var newTitle = doc.querySelector('.crm-lead-title');
                    var curTitle = document.querySelector('.crm-lead-title');
                    if (newTitle && curTitle) {
                        curTitle.innerHTML = newTitle.innerHTML;
                    }

                    var newTbody = doc.querySelector('.crm-fu-table tbody');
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

                    var newTabs = doc.querySelector('.crm-lead-tabs');
                    var curTabs = document.querySelector('.crm-lead-tabs');
                    if (newTabs && curTabs) {
                        curTabs.innerHTML = newTabs.innerHTML;
                    }

                    window.history.replaceState({}, '', url);
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                    bindRowClicks();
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
@endsection
