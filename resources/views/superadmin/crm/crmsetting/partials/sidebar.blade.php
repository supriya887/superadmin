@php
    $routeName = optional(request()->route())->getName() ?? '';

    $tabs = [
        [
            'key' => 'sources',
            'patterns' => ['crm.lead-sources.*', 'crm.crm-settings', 'crm.settings'],
            'route' => 'crm.lead-sources.index',
            'icon' => 'globe',
            'label' => 'Lead Sources',
            'title' => 'Lead Sources',
            'add' => 'Add Leads Sources',
        ],
        [
            'key' => 'status',
            'patterns' => ['crm.lead-status.*'],
            'route' => 'crm.lead-status.index',
            'icon' => 'check-square',
            'label' => 'Lead Status',
            'title' => 'Lead Status',
            'add' => 'Add Lead Status',
        ],
        [
            'key' => 'bifurcation',
            'patterns' => ['crm.lead-bifurcation.*'],
            'route' => 'crm.lead-bifurcation.index',
            'icon' => 'share-2',
            'label' => 'Lead Bifurcation',
            'title' => 'Lead Bifurcation',
            'add' => 'Add Lead Bifurcation',
        ],
        [
            'key' => 'priority',
            'patterns' => ['crm.lead-priority.*'],
            'route' => 'crm.lead-priority.index',
            'icon' => 'flag',
            'label' => 'Lead Priority',
            'title' => 'Lead Priority',
            'add' => 'Add Lead Priority',
        ],
        [
            'key' => 'designation',
            'patterns' => ['crm.designation.*'],
            'route' => 'crm.designation.index',
            'icon' => 'briefcase',
            'label' => 'Designation',
            'title' => 'Designation',
            'add' => 'Add Designation',
        ],
        [
            'key' => 'company-profile',
            'patterns' => ['crm.company-profile.*'],
            'route' => 'crm.company-profile.index',
            'icon' => 'image',
            'label' => 'Company Profile',
            'title' => 'Company Profile',
            'add' => 'Upload',
        ],
    ];

    if (\Illuminate\Support\Facades\Route::has('crm.quotation-settings.index')) {
        $tabs[] = [
            'key' => 'quotation-settings',
            'patterns' => ['crm.quotation-settings.*'],
            'route' => 'crm.quotation-settings.index',
            'icon' => 'calendar',
            'label' => 'Quotation & Invoice',
            'title' => 'Quotation & Invoice',
            'add' => 'Save',
        ];
    }

    if (\Illuminate\Support\Facades\Route::has('crm.industries.index')) {
        $tabs[] = [
            'key' => 'industry',
            'patterns' => ['crm.industries.*'],
            'route' => 'crm.industries.index',
            'icon' => 'building-2',
            'label' => 'Industry',
            'title' => 'Industry',
            'add' => 'Add Industry',
        ];
    }

    $activeKey = null;
    foreach ($tabs as $tab) {
        foreach ($tab['patterns'] as $pattern) {
            if (request()->routeIs($pattern)) {
                $activeKey = $tab['key'];
                break 2;
            }
        }
    }

    // Fallback when route name does not match (staging / cached routes).
    if ($activeKey === null) {
        $path = request()->path();
        if (str_contains($path, 'lead-bifurcation')) {
            $activeKey = 'bifurcation';
        } elseif (str_contains($path, 'lead-priority')) {
            $activeKey = 'priority';
        } elseif (str_contains($path, 'lead-status')) {
            $activeKey = 'status';
        } elseif (str_contains($path, 'lead-sources') || str_contains($path, 'crm-settings')) {
            $activeKey = 'sources';
        } elseif (str_contains($path, 'designation')) {
            $activeKey = 'designation';
        } elseif (str_contains($path, 'company-profile')) {
            $activeKey = 'company-profile';
        } elseif (str_contains($path, 'settings/quotation')) {
            $activeKey = 'quotation-settings';
        } elseif (str_contains($path, 'industr')) {
            $activeKey = 'industry';
        }
    }

    $activeTab = collect($tabs)->firstWhere('key', $activeKey) ?? [
        'key' => 'generic',
        'title' => $pageTitle ?? 'CRM Setting',
        'add' => 'Add',
    ];

    // Keep simple panels consistent even if a page forgets $items / $totalCount.
    if (!isset($items)) {
        $items = match ($activeKey) {
            'status' => $leadStatuses ?? collect(),
            'bifurcation' => $bifurcations ?? collect(),
            'priority' => $priorities ?? ($leadPriorities ?? collect()),
            'industry' => $industries ?? collect(),
            'designation' => $designations ?? collect(),
            'sources' => $leadSources ?? ($sources ?? collect()),
            default => collect(),
        };
    }
    if (!isset($totalCount)) {
        $totalCount = match ($activeKey) {
            'status' => $totalStatus ?? (is_countable($items) ? count($items) : 0),
            'bifurcation' => $totalCategories ?? (is_countable($items) ? count($items) : 0),
            'priority' => $totalPriorities ?? (is_countable($items) ? count($items) : 0),
            'industry' => $totalIndustries ?? (is_countable($items) ? count($items) : 0),
            'designation' => $totalDesignations ?? (is_countable($items) ? count($items) : 0),
            default => is_countable($items) ? count($items) : 0,
        };
    }

@endphp
<div class="crm-emp-shell">
    <div class="common-table-card employee-panel-card">
        <p class="employee-panel-title">Configure lead workflow</p>
        <ul class="employee-panel-list">
            @foreach ($tabs as $tab)
                @php $isActive = $activeKey === $tab['key']; @endphp
                <li>
                    <a href="{{ route($tab['route']) }}"
                        class="employee-panel-link{{ $isActive ? ' active' : '' }}">
                        <i data-lucide="{{ $tab['icon'] }}"></i>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <script>
        (function () {
            function filterSettingsTable(input) {
                var card = input.closest('.common-table-card');
                var tbody = card && card.querySelector('tbody');
                if (!tbody) return;

                var rows = Array.from(tbody.querySelectorAll('tr:not([data-search-empty-row])'));
                var emptyRow = tbody.querySelector('[data-search-empty-row]');
                if (!emptyRow) {
                    emptyRow = document.createElement('tr');
                    emptyRow.setAttribute('data-search-empty-row', '');
                    emptyRow.hidden = true;

                    var cell = document.createElement('td');
                    cell.colSpan = card.querySelectorAll('thead th').length || 1;
                    cell.style.cssText = 'text-align:center;padding:36px;color:#94a3b8;font-size:13px;';
                    cell.textContent = 'No matching records found.';
                    emptyRow.appendChild(cell);
                    tbody.appendChild(emptyRow);
                }

                var term = input.value.trim().toLowerCase();
                var visibleCount = 0;
                rows.forEach(function (row) {
                    var searchText = row.textContent + ' ' + (row.getAttribute('data-search-text') || '');
                    var matches = searchText.toLowerCase().indexOf(term) !== -1;
                    row.hidden = !matches;
                    if (matches) visibleCount++;
                });

                emptyRow.hidden = visibleCount > 0;

                var range = card.querySelector('[data-search-range]');
                var total = card.querySelector('[data-search-total]');
                if (range) range.textContent = visibleCount ? '1 - ' + visibleCount : '0';
                if (total) total.textContent = String(visibleCount);
            }

            function initializeSearch() {
                document.querySelectorAll('[data-crm-settings-search]').forEach(filterSettingsTable);
            }

            function handleSearchEvent(event) {
                if (event.target.matches('[data-crm-settings-search]')) {
                    filterSettingsTable(event.target);
                }
            }

            document.addEventListener('input', handleSearchEvent);
            document.addEventListener('keyup', handleSearchEvent);

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeSearch);
            } else {
                initializeSearch();
            }
        })();
    </script>

    <div>
        <div class="page-header">
            <div>
                <div class="breadcrumb welcome-text">
                    <p>
                        <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}">Dashboard</a>
                        <span>/</span>
                        <a href="javascript:void(0)">Manage</a>
                        <span>/</span>
                        CRM Setting
                        <span>/</span>
                    </p>
                </div>
                <h2>{{ $activeTab['title'] }}</h2>
            </div>
            <div class="crm-actions">
                <button type="button" onclick="openAddModal()" class="crm-action-btn active">
                    <i data-lucide="plus"></i>
                    <span>{{ $activeTab['add'] }}</span>
                </button>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success"
                style="padding: 12px 18px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger"
                style="padding: 12px 18px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                <ul style="margin: 0; padding-left: 16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($activeKey === 'designation')
            @include('superadmin.crm.crmsetting.partials.panels.designation')
        @elseif ($activeKey === 'sources' || $routeName === 'crm.crm-settings')
            @include('superadmin.crm.crmsetting.partials.panels.lead-sources')
        @elseif ($activeKey === 'company-profile')
            @include('superadmin.crm.crmsetting.partials.panels.company-profile')
        @elseif ($activeKey === 'quotation-settings')
            @include('superadmin.crm.crmsetting.partials.panels.quotation-settings')
        @else
            @include('superadmin.crm.crmsetting.partials.panels.simple', ['panelKey' => $activeKey])
        @endif
    </div>
</div>
