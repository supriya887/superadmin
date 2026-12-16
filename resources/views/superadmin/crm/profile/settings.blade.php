@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
<div class="crm-emp-shell">
    <div class="common-table-card employee-panel-card">
        <p class="employee-panel-title">Account</p>
        <ul class="employee-panel-list">
            <li>
                <a href="{{ route('crm.profile') }}" class="employee-panel-link">
                    <i data-lucide="user"></i>
                    <span>My Profile</span>
                </a>
            </li>
            <li>
                <a href="{{ route('crm.account.settings') }}" class="employee-panel-link active">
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
                        <a href="{{ route('crm.profile') }}">My Profile</a>
                        <span>/</span>
                        <span>Settings</span>
                    </p>
                </div>
                <h2>Settings</h2>
            </div>
            <div class="back">
                <a href="{{ route('crm.profile') }}" class="back-btn">
                    <i data-lucide="arrow-left"></i>
                    <span>Back</span>
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="employee-permissions-alert" role="status" style="margin-bottom: 16px;">{{ session('success') }}</div>
        @endif

        <div class="common-table-card" style="padding: 28px 32px;">
            <h4 style="font-size: 15px; font-weight: 700; color: #1e293b; margin: 0 0 18px 0;">Change Password</h4>

            <form method="POST" action="{{ route('crm.account.password') }}">
                @csrf
                <div class="crm-emp-fields">
                    <div class="form-group">
                        <label>Current Password <span>*</span></label>
                        <input type="password" name="current_password" required>
                        @error('current_password')<small style="color:#ef4444;">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-group">
                        <label>New Password <span>*</span></label>
                        <input type="password" name="password" required minlength="6">
                        @error('password')<small style="color:#ef4444;">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-group">
                        <label>Confirm Password <span>*</span></label>
                        <input type="password" name="password_confirmation" required>
                    </div>
                </div>

                <div style="margin-top: 22px;">
                    <button type="submit" class="submit-btn">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
</main>
@endsection
