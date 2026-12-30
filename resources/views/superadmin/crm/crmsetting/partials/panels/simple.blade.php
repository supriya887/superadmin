@php
    $panels = [
        'status' => [
            'prefix' => 'ST',
            'nameLabel' => 'Status',
            'noun' => 'Statuses',
            'searchRoute' => 'crm.lead-status.index',
            'destroyRoute' => 'crm.lead-status.destroy',
            'empty' => 'No lead status found. Click "Add Lead Status" to create one.',
            'searchPlaceholder' => 'Search status',
        ],
        'bifurcation' => [
            'prefix' => 'LB',
            'nameLabel' => 'Bifurcation',
            'noun' => 'Bifurcations',
            'searchRoute' => 'crm.lead-bifurcation.index',
            'destroyRoute' => 'crm.lead-bifurcation.destroy',
            'empty' => 'No lead bifurcation found. Click "Add Lead Bifurcation" to create one.',
            'searchPlaceholder' => 'Search bifurcation',
        ],
        'priority' => [
            'prefix' => 'LP',
            'nameLabel' => 'Priority',
            'noun' => 'Priorities',
            'searchRoute' => 'crm.lead-priority.index',
            'destroyRoute' => 'crm.lead-priority.destroy',
            'empty' => 'No lead priority found. Click "Add Lead Priority" to create one.',
            'searchPlaceholder' => 'Search priority',
        ],
        'industry' => [
            'prefix' => 'IN',
            'nameLabel' => 'Industry',
            'noun' => 'Industries',
            'searchRoute' => 'crm.industries.index',
            'destroyRoute' => 'crm.industries.destroy',
            'empty' => 'No industry found. Click "Add Industry" to create one.',
            'searchPlaceholder' => 'Search industry',
        ],
    ];

    $config = $panels[$panelKey] ?? [
        'prefix' => 'ID',
        'nameLabel' => 'Name',
        'noun' => 'Records',
        'searchRoute' => null,
        'destroyRoute' => null,
        'empty' => 'No records found.',
        'searchPlaceholder' => 'Search',
    ];

    $items = $items ?? collect();
    $shownTotal = $totalCount ?? count($items);
@endphp

<div class="common-table-card"
    style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 22px 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px;">
        <p style="margin: 0; font-size: 13px; color: #475569;">
            Showing <strong data-search-range>{{ count($items) > 0 ? '1 - ' . count($items) : '0' }}</strong> from <strong data-search-total>{{ $shownTotal }}</strong> {{ $config['noun'] }}
        </p>

        @if (!empty($config['searchRoute']) && \Illuminate\Support\Facades\Route::has($config['searchRoute']))
            <form method="GET" action="{{ route($config['searchRoute']) }}" style="margin: 0;">
                <div style="position: relative; width: 230px;">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ $config['searchPlaceholder'] }}" data-crm-settings-search
                        style="width: 100%; border: 1px solid #e2e8f0; border-radius: 20px; padding: 7px 36px 7px 16px; font-size: 12.5px; outline: none; box-sizing: border-box; color: #1e293b;">
                    <i data-lucide="search"
                        style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); width: 15px; height: 15px; color: #94a3b8; pointer-events: none;"></i>
                </div>
            </form>
        @endif
    </div>

    <table style="width: 100%; border-collapse: separate; border-spacing: 0 10px;">
        <thead>
            <tr style="background: #eef5ff;">
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155; border-top-left-radius: 8px; border-bottom-left-radius: 8px;">Id</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">{{ $config['nameLabel'] }}</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Description</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Created on</th>
                <th style="padding: 12px 18px; text-align: center; font-size: 12.5px; font-weight: 600; color: #334155; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                <tr style="background: #ffffff; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-left: 1px solid #edf2f7; border-top-left-radius: 8px; border-bottom-left-radius: 8px;">
                        <span style="background: #f1f5f9; color: #475569; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; letter-spacing: 0.5px;">
                            {{ $config['prefix'] }}{{ str_pad($item->id, 3, '0', STR_PAD_LEFT) }}
                        </span>
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-weight: 500; font-size: 13.5px; color: #1e293b;">
                        {{ $item->name }}
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #64748b;">
                        {{ $item->description ?: '—' }}
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #64748b; white-space: nowrap;">
                        {{ $item->created_at ? $item->created_at->format('d M Y') : '—' }}
                    </td>
                    <td style="padding: 14px 18px; text-align: center; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-right: 1px solid #edf2f7; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">
                        <div style="display: inline-flex; align-items: center; gap: 10px;">
                            <button type="button"
                                onclick="openEditModal({{ $item->id }}, {{ json_encode($item->name) }}, {{ json_encode($item->description ?? '') }})"
                                style="background: transparent; border: none; cursor: pointer; color: #64748b; padding: 4px; display: inline-flex; align-items: center;"
                                title="Edit">
                                <i data-lucide="square-pen" style="width: 16px; height: 16px;"></i>
                            </button>
                            @if (!empty($config['destroyRoute']) && \Illuminate\Support\Facades\Route::has($config['destroyRoute']))
                                <form method="POST" action="{{ route($config['destroyRoute'], $item->id) }}"
                                    onsubmit="return confirm('Are you sure you want to delete this record?');"
                                    style="margin: 0; display: inline-flex; align-items: center;">
                                    @csrf
                                    <button type="submit"
                                        style="background: transparent; border: none; cursor: pointer; color: #94a3b8; padding: 4px; display: inline-flex; align-items: center;"
                                        title="Delete">
                                        <i data-lucide="trash-2" style="width: 16px; height: 16px;"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr data-search-empty-row>
                    <td colspan="5" style="text-align: center; padding: 36px; color: #94a3b8; font-size: 13px;">
                        {{ $config['empty'] }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
