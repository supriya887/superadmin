@php
    $employeesCount = $employeesCount ?? 0;
    $totalCount = $totalCount ?? (isset($items) ? count($items) : 0);
    $commonDesignation = $commonDesignation ?? 'N/A';
    $mgmtDesignations = $mgmtDesignations ?? 0;
    $items = $items ?? collect();
@endphp

<div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 22px;">
    <div class="summary-card"
        style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="briefcase" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Total Designations</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $totalCount }}</h3>
    </div>

    <div class="summary-card"
        style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #ede9fe; color: #7c3aed; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="users" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Total Employees</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $employeesCount }}</h3>
    </div>

    <div class="summary-card"
        style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #dcfce7; color: #16a34a; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="trending-up" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Most Common Designation</small>
        <h3 style="margin: 4px 0 0 0; font-size: 19px; font-weight: 700; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $commonDesignation }}</h3>
    </div>

    <div class="summary-card"
        style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
        <div style="width: 36px; height: 36px; border-radius: 8px; background: #ffedd5; color: #ea580c; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;">
            <i data-lucide="user-check" style="width: 18px; height: 18px;"></i>
        </div>
        <small style="font-size: 11.5px; color: #94a3b8; font-weight: 500; display: block;">Management Designations</small>
        <h3 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">{{ $mgmtDesignations }}</h3>
    </div>
</div>

<div class="common-table-card"
    style="background: #ffffff; border: 1px solid #edf2f7; border-radius: 12px; padding: 22px 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px;">
        <p style="margin: 0; font-size: 13px; color: #475569;">
            Showing <strong data-search-range>{{ count($items) > 0 ? '1 - ' . count($items) : '0' }}</strong> from <strong data-search-total>{{ $totalCount }}</strong> Designations
        </p>

        <form method="GET" action="{{ route('crm.designation.index') }}" style="margin: 0;">
            <div style="position: relative; width: 230px;">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search designations" data-crm-settings-search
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
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Designation</th>
                {{-- <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Department</th> --}}
                {{-- <th style="padding: 12px 18px; text-align: center; font-size: 12.5px; font-weight: 600; color: #334155;">Employee Count</th> --}}
                <th style="padding: 12px 18px; text-align: left; font-size: 12.5px; font-weight: 600; color: #334155;">Created At</th>
                <th style="padding: 12px 18px; text-align: center; font-size: 12.5px; font-weight: 600; color: #334155; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                <tr data-search-text="{{ $item->department ?? '' }} {{ $item->description ?? '' }}"
                    style="background: #ffffff; box-shadow: 0 1px 3px rgba(0,0,0,0.02); border: 1px solid #edf2f7;">
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-left: 1px solid #edf2f7; border-top-left-radius: 8px; border-bottom-left-radius: 8px;">
                        <span style="background: #f1f5f9; color: #475569; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; letter-spacing: 0.5px;">
                            DES{{ str_pad($item->id, 3, '0', STR_PAD_LEFT) }}
                        </span>
                    </td>
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-weight: 500; font-size: 13.5px; color: #1e293b; white-space: nowrap;">
                        {{ $item->name }}
                    </td>
                    {{-- <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #64748b;">
                        {{ $item->department ?? 'General' }}
                    </td>
                    <td style="padding: 14px 18px; text-align: center; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #475569; font-weight: 500;">
                        {{ $item->employee_count ?? 0 }}
                    </td> --}}
                    <td style="padding: 14px 18px; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; font-size: 13px; color: #64748b; white-space: nowrap;">
                        {{ $item->created_at ? $item->created_at->format('d M Y') : '—' }}
                    </td>
                    <td style="padding: 14px 18px; text-align: center; border-top: 1px solid #edf2f7; border-bottom: 1px solid #edf2f7; border-right: 1px solid #edf2f7; border-top-right-radius: 8px; border-bottom-right-radius: 8px;">
                        <div style="display: inline-flex; align-items: center; gap: 10px;">
                            <button type="button"
                                onclick="openEditModal({{ $item->id }}, {{ json_encode($item->name) }}, {{ json_encode($item->department ?? 'General') }}, {{ json_encode($item->description ?? '') }})"
                                style="background: transparent; border: none; cursor: pointer; color: #64748b; padding: 4px; display: inline-flex; align-items: center;"
                                title="Edit">
                                <i data-lucide="square-pen" style="width: 16px; height: 16px;"></i>
                            </button>
                            <form method="POST" action="{{ route('crm.designation.destroy', $item->id) }}"
                                onsubmit="return confirm('Are you sure you want to delete this designation?');"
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
                    <td colspan="6" style="text-align: center; padding: 36px; color: #94a3b8; font-size: 13px;">
                        No designation found. Click "Add Designation" to create one.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
