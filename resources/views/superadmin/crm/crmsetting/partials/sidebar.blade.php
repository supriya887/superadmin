@php
    $routeName = optional(request()->route())->getName() ?? '';

    $tabs = [
        [
            'key' => 'sources',
            'patterns' => ['crm.lead-sources.*', 'crm.crm-settings'],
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
    ];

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

    $activeTab = collect($tabs)->firstWhere('key', $activeKey) ?? [
        'key' => 'generic',
        'title' => $pageTitle ?? 'CRM Setting',
        'add' => 'Add',
    ];

    $activeLink = 'display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 8px; background: #f1f5f9; color: #1e293b; font-size: 13px; font-weight: 600; text-decoration: none;';
    $inactiveLink = 'display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 8px; color: #64748b; font-size: 13px; font-weight: 500; text-decoration: none;';
    $activeIcon = 'width: 16px; height: 16px; color: #0284c7;';
    $inactiveIcon = 'width: 16px; height: 16px; color: #94a3b8;';
@endphp
<div style="display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 24px; align-items: start;">

    <div class="common-table-card"
        style="padding: 16px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
        <p style="font-size: 11.5px; color: #94a3b8; margin: 0 0 14px 4px; font-weight: 500;">
            Configure lead workflow
        </p>
        <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px;">
            @foreach ($tabs as $tab)
                @php $isActive = $activeKey === $tab['key']; @endphp
                <li>
                    <a href="{{ route($tab['route']) }}"
                        style="{{ $isActive ? $activeLink : $inactiveLink }}">
                        <i data-lucide="{{ $tab['icon'] }}" style="{{ $isActive ? $activeIcon : $inactiveIcon }}"></i>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <div>
        <div class="page-header"
            style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
            <div>
                <div class="breadcrumb welcome-text">
                    <p style="margin: 0; font-size: 13px; color: #64748b;">
                        <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}" style="color: #64748b; text-decoration: none;">Dashboard</a>
                        <span>/</span>
                        <a href="javascript:void(0)" style="color: #64748b; text-decoration: none;">Manage</a>
                        <span>/</span>
                        CRM Setting
                        <span>/</span>
                    </p>
                </div>
                <h2 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $activeTab['title'] }}</h2>
            </div>
            <div>
                <button type="button" onclick="openAddModal()"
                    style="background: #0056b3; color: #ffffff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                    <i data-lucide="plus" style="width: 15px; height: 15px;"></i>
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
        @else
            @include('superadmin.crm.crmsetting.partials.panels.simple', ['panelKey' => $activeKey])
        @endif
    </div>
</div>
