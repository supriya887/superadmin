@php
    $items = $leadSources ?? ($sources ?? ($items ?? collect()));
    $totalSourcesCount = $totalSourcesCount ?? ($totalSources ?? (method_exists($items, 'total') ? $items->total() : count($items)));
    $totalLeadsCount = $totalLeadsCount ?? ($totalLeads ?? 0);
    $topSourceName = $topSourceName ?? ($topLeadSource ?? (optional($items->first())->name ?? '—'));
    $convRate = $convRate ?? ($conversionRate ?? '0%');
    $monthLeads = $monthLeads ?? ($newLeadsThisMonth ?? 0);
    $leadsCountMap = $leadsCountMap ?? [];
@endphp

<div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 22px;">
    <div class="summary-card" style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="layers" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Total Sources</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $totalSourcesCount }}</h3>
    </div>
    <div class="summary-card" style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #e0f7fa; color: #00acc1; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="users" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Total Leads</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $totalLeadsCount }}</h3>
    </div>
    <div class="summary-card" style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #dcfce7; color: #16a34a; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="globe" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Top Lead Source</small>
        <h3 style="margin: 4px 0 0 0; font-size: 18px; font-weight: 700; color: #1e293b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $topSourceName }}</h3>
    </div>
    <div class="summary-card" style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #f3e8ff; color: #9333ea; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="trending-up" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Conversion Rate</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $convRate }}</h3>
    </div>
    <div class="summary-card" style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="user-plus" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">New Leads This Month</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $monthLeads }}</h3>
    </div>
</div>

<div class="common-table-card"
    style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 14px; padding: 22px 24px; box-shadow: 0 1px 4px rgba(0,0,0,0.02);">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px;">
        <p style="margin: 0; font-size: 13px; color: #475569;">
            Showing <strong data-search-range>{{ count($items) > 0 ? '1 - ' . count($items) : '0' }}</strong> from <strong data-search-total>{{ $totalSourcesCount }}</strong> Sources
        </p>
        <form method="GET" action="{{ route('crm.lead-sources.index') }}" style="margin: 0;">
            <div style="position: relative; width: 230px;">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search sources" data-crm-settings-search
                    style="width: 100%; border: 1px solid #e2e8f0; border-radius: 20px; padding: 7px 36px 7px 16px; font-size: 12.5px; outline: none; box-sizing: border-box; color: #1e293b;">
                <i data-lucide="search"
                    style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); width: 15px; height: 15px; color: #94a3b8; pointer-events: none;"></i>
            </div>
        </form>
    </div>

    <table style="width: 100%; border-collapse: separate; border-spacing: 0 10px;">
        <thead>
            <tr style="background: #eef5ff;">
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155; border-top-left-radius: 8px; border-bottom-left-radius: 8px;">Id</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Sources</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Leads</th>
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Created on</th>
                <th style="padding: 12px 18px; text-align: center; font-size: 12.5px; font-weight: 600; color: #334155; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $source)
                @php
                    $logoSrc = null;
                    if (!empty($source->logo)) {
                        if (str_starts_with($source->logo, 'http://') || str_starts_with($source->logo, 'https://')) {
                            $logoSrc = $source->logo;
                        } else {
                            $logoSrc = asset('storage/' . ltrim($source->logo, '/'));
                        }
                    }
                    $leadCountVal = $leadsCountMap[$source->name] ?? ($leadsCountMap[$source->id] ?? ($source->leads_count ?? 0));
                @endphp
                <tr style="background: #ffffff; box-shadow: 0 1px 3px rgba(0,0,0,0.02); border: 1px solid #edf2f7;">
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-left: 1px solid #edf2f7; border-top-left-radius: 8px; border-bottom-left-radius: 8px;">
                        <span style="background: #f1f5f9; color: #475569; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; letter-spacing: 0.5px;">
                            LS{{ str_pad($source->id, 3, '0', STR_PAD_LEFT) }}
                        </span>
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div style="width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #fff; border: 1px solid #e2e8f0; overflow: hidden; flex-shrink: 0;">
                                @if ($logoSrc)
                                    <img src="{{ $logoSrc }}" alt="{{ $source->name }}" style="width: 100%; height: 100%; object-fit: contain;">
                                @else
                                    <i data-lucide="globe" style="width: 16px; height: 16px; color: #0284c7;"></i>
                                @endif
                            </div>
                            <span style="font-weight: 500; font-size: 13.5px; color: #1e293b;">{{ $source->name }}</span>
                        </div>
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #475569;">{{ $leadCountVal }}</td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #64748b;">
                        {{ $source->created_at ? $source->created_at->format('d M Y') : '—' }}
                    </td>
                    <td style="padding: 14px 18px; text-align: center; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-right: 1px solid #edf2f7; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">
                        <div style="display: inline-flex; align-items: center; gap: 10px;">
                            <button type="button"
                                onclick="openEditModal({{ $source->id }}, {{ json_encode($source->name) }}, {{ json_encode($source->status) }}, {{ json_encode($logoSrc ?? '') }})"
                                style="background: transparent; border: none; cursor: pointer; color: #64748b; padding: 4px; display: inline-flex; align-items: center;"
                                title="Edit">
                                <i data-lucide="square-pen" style="width: 16px; height: 16px;"></i>
                            </button>
                            <form method="POST" action="{{ route('crm.lead-sources.destroy', $source->id) }}"
                                onsubmit="return confirm('Are you sure you want to delete this lead source?');"
                                style="margin: 0; display: inline-flex; align-items: center;">
                                @csrf
                                <button type="submit"
                                    style="background: transparent; border: none; cursor: pointer; color: #94a3b8; padding: 4px; display: inline-flex; align-items: center;"
                                    title="Delete">
                                    <i data-lucide="trash-2" style="width: 16px; height: 16px;"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr data-search-empty-row>
                    <td colspan="5" style="text-align: center; padding: 36px; color: #94a3b8; font-size: 13px;">
                        No lead sources found. Click "Add Leads Sources" to create one.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
