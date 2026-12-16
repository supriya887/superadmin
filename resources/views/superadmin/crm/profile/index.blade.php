@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
@php
    $name = $user->name ?? $user->user_name ?? session('userName', 'Admin');
    $email = $user->email ?? '';
    $mobile = $user->mobile ?? $user->phone ?? '';
    $initial = strtoupper(substr(trim((string) $name), 0, 1)) ?: 'A';
    $roleRaw = $user->role ?? session('userRole', 'Admin');
    $role = ucwords(str_replace('_', ' ', (string) $roleRaw));
@endphp

<div class="crm-emp-shell">
    <div class="common-table-card employee-panel-card">
        <p class="employee-panel-title">Account</p>
        <ul class="employee-panel-list">
            <li>
                <a href="{{ route('crm.profile') }}" class="employee-panel-link active">
                    <i data-lucide="user"></i>
                    <span>My Profile</span>
                </a>
            </li>
            <li>
                <a href="{{ route('crm.account.settings') }}" class="employee-panel-link">
                    <i data-lucide="settings"></i>
                    <span>Settings</span>
                </a>
            </li>
        </ul>
    </div>

    <div>
        <div class="page-header" style="margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between;">
            <div>
                <div class="breadcrumb welcome-text">
                    <p>
                        <a href="{{ route('crm.dashboard') }}">Dashboard</a>
                        <span>/</span>
                        <span>My Profile</span>
                    </p>
                </div>
                <h2>My Profile</h2>
            </div>
            <div class="back">
                <a href="{{ route('crm.dashboard') }}" class="back-btn">
                    <i data-lucide="arrow-left"></i>
                    <span>Back</span>
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="employee-permissions-alert" role="status" style="margin-bottom: 16px;">{{ session('success') }}</div>
        @endif

        <div class="common-table-card" style="padding: 28px 32px;">
            @if(!$user || empty($user->id))
                <p>Please login again.</p>
            @else
                <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 24px;">
                    <div class="avatar purple" style="width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 700;">
                        {{ $initial }}
                    </div>
                    <div>
                        <h5 style="margin: 0; font-size: 16px;">{{ $name }}</h5>
                        <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">{{ $role }}</p>
                    </div>
                </div>

                <h4 style="font-size: 15px; font-weight: 700; color: #1e293b; margin: 0 0 18px 0;">Profile Information</h4>

                <form method="POST" action="{{ route('crm.profile.update') }}">
                    @csrf
                    <div class="crm-emp-fields">
                        <div class="form-group">
                            <label>Name <span>*</span></label>
                            <input type="text" name="user_name" value="{{ old('user_name', $name) }}" required>
                            @error('user_name')<small style="color:#ef4444;">{{ $message }}</small>@enderror
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" value="{{ $email }}" disabled placeholder="{{ $email ? '' : 'Not linked to CRM employee' }}">
                        </div>
                        <div class="form-group">
                            <label>Number</label>
                            <input type="text" value="{{ $mobile }}" disabled placeholder="{{ $mobile ? '' : 'Not linked to CRM employee' }}">
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <input type="text" value="{{ $role }}" disabled>
                        </div>
                    </div>

                    <div style="margin-top: 22px; display: flex; align-items: center; gap: 12px;">
                        <button type="submit" class="submit-btn">Save Profile</button>
                        <a href="{{ route('crm.account.settings') }}" class="back-btn">Settings</a>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
</main>
@endsection
