@extends('superadmin.layouts.crm')

@section('content')
@php
    $file = $attachment ?? ['exists' => false];
    $maxMb = $maxMb ?? 30;
    $nav = [
        ['label' => 'Lead Sources', 'route' => 'crm.lead-sources.index', 'icon' => 'globe'],
        ['label' => 'Lead Status', 'route' => 'crm.lead-status.index', 'icon' => 'check-square'],
        ['label' => 'Lead Bifurcation', 'route' => 'crm.lead-bifurcation.index', 'icon' => 'share-2'],
        ['label' => 'Lead Priority', 'route' => 'crm.lead-priority.index', 'icon' => 'flag'],
        ['label' => 'Designation', 'route' => 'crm.designation.index', 'icon' => 'briefcase'],
        ['label' => 'Company Profile PDF', 'route' => 'crm.company-profile.index', 'icon' => 'file-text', 'active' => true],
    ];
    $activeLink = 'display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 8px; background: #f1f5f9; color: #1e293b; font-size: 13px; font-weight: 600; text-decoration: none;';
    $inactiveLink = 'display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 8px; color: #64748b; font-size: 13px; font-weight: 500; text-decoration: none;';
@endphp

<div style="display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 24px; align-items: start;">
    <div class="common-table-card" style="padding: 16px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
        <p style="font-size: 11.5px; color: #94a3b8; margin: 0 0 14px 4px; font-weight: 500;">Configure lead workflow</p>
        <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px;">
            @foreach ($nav as $item)
                @php
                    $href = \Illuminate\Support\Facades\Route::has($item['route']) ? route($item['route']) : '#';
                    $isActive = !empty($item['active']);
                @endphp
                <li>
                    <a href="{{ $href }}" style="{{ $isActive ? $activeLink : $inactiveLink }}">
                        <i data-lucide="{{ $item['icon'] }}" style="width: 16px; height: 16px; color: {{ $isActive ? '#0284c7' : '#94a3b8' }};"></i>
                        <span>{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <div>
        <div class="page-header" style="margin-bottom: 20px;">
            <div class="breadcrumb welcome-text">
                <p style="margin: 0; font-size: 13px; color: #64748b;">
                    <a href="{{ Route::has('crm.dashboard') ? route('crm.dashboard') : '#' }}" style="color: #64748b; text-decoration: none;">Dashboard</a>
                    <span>/</span> Manage <span>/</span> CRM Setting <span>/</span>
                </p>
            </div>
            <h2 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b;">Company Profile PDF</h2>
        </div>

        @if (session('success'))
            <div style="padding: 12px 18px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                {{ session('success') }}
            </div>
        @endif

        @if (isset($errors) && $errors->any())
            <div style="padding: 12px 18px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                <ul style="margin: 0; padding-left: 16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
            <p style="margin: 0 0 8px; font-size: 13px; color: #64748b; line-height: 1.5;">
                This is the PDF attached on quotation / invoice emails. Replace it below (max <strong>{{ $maxMb }} MB</strong>).
            </p>

            @if (!empty($file['exists']))
                <div style="margin: 18px 0; padding: 14px 16px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <div>
                        <div style="font-size: 13px; font-weight: 600; color: #0f172a;">{{ $file['name'] ?: 'Company-Profile.pdf' }}</div>
                        <div style="font-size: 12px; color: #64748b; margin-top: 4px;">
                            @if (!empty($file['source']))
                                {{ $file['source'] }}
                                ·
                            @endif
                            @if (!empty($file['size_label']))
                                {{ $file['size_label'] }}
                            @elseif (!empty($file['size']))
                                {{ number_format(((int) $file['size']) / 1048576, 1) }} MB
                            @endif
                            @if (!empty($file['updated_at']))
                                · Updated {{ $file['updated_at'] }}
                            @endif
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        @php
                            $btnStyle = 'display: inline-flex; align-items: center; justify-content: center; padding: 8px 14px; border-radius: 6px; border: none; background: #e2e8f0; color: #0f172a; font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2;';
                        @endphp
                        @if (!empty($file['url']))
                            <a href="{{ $file['url'] }}" target="_blank" rel="noopener" style="{{ $btnStyle }}">
                                View PDF
                            </a>
                        @endif
                        @if (!empty($file['is_custom']))
                            <form method="POST" action="{{ route('crm.company-profile.destroy') }}" onsubmit="return confirm('Remove custom PDF and use default brochure?');" style="margin: 0;">
                                @csrf
                                <button type="submit" style="{{ $btnStyle }}">
                                    Remove
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @else
                <div style="margin: 18px 0; padding: 14px 16px; border: 1px dashed #cbd5e1; border-radius: 10px; color: #64748b; font-size: 13px;">
                    No company profile PDF found for email. Upload one below.
                </div>
            @endif

            <form method="POST" action="{{ route('crm.company-profile.update') }}" enctype="multipart/form-data">
                @csrf
                <label style="display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;">
                    {{ !empty($file['exists']) ? 'Replace PDF' : 'Upload PDF' }} <span style="color: #ef4444;">*</span>
                </label>
                <input type="file" name="company_profile" accept="application/pdf,.pdf" required
                    style="display: block; width: 100%; max-width: 420px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;">
                <p style="margin: 8px 0 0; font-size: 12px; color: #94a3b8;">PDF only, max {{ $maxMb }}MB. Your current file is ~25MB — that is allowed.</p>
                <button type="submit"
                    style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    Save company profile PDF
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
