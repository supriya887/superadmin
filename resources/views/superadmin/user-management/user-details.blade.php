@extends('superadmin.layouts.app')

@section('content')
    @php
        $userName = trim((string) ($user->user_name ?? 'User'));
        $avatarInitial = strtoupper(mb_substr($userName, 0, 1)) ?: 'U';
        $roleName = $role ? ($role->role_name ?? ($role->rolevalue ?? '-')) : (is_string($user->role) && $user->role !== '' ? $user->role : '-');
        $isActive = (int) ($user->status ?? 0) === 1;
        $latestSession = $sessions->first();
        $lastLoginRaw = $latestSession->logged_in ?? ($user->last_active_at ?? null);
        $lastLoginText = $lastLoginRaw
            ? \Illuminate\Support\Carbon::parse($lastLoginRaw)->format('d M Y, h:i A')
            : 'Never';
        $locationParts = array_filter([
            trim((string) ($user->city ?? '')),
            trim((string) ($user->state ?? '')),
            trim((string) ($user->country ?? '')),
        ]);
        $locationText = !empty($locationParts) ? implode(', ', $locationParts) : 'Admin Panel';
        $permissionColumns = ['View', 'Add', 'Edit', 'Delete'];
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ url('superadmin/dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/user-creation-list') }}">User Management</a>
                </p>
            </div>
            <h2>User detail</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/user-creation-list') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="user-details">
        <div class="user-details-grid">

            <!-- User Profile Card -->
            <div class="user-profile-card">
                <div class="profile-bg-pattern"></div>

                <div class="profile-top">
                    <div class="profile-avatar">
                        {{ $avatarInitial }}
                    </div>

                    <div class="profile-info">
                        <div class="profile-name-row">
                            <h3>{{ $userName }}</h3>
                            <span class="employee-id">#{{ $user->id }}</span>
                        </div>

                        <p>{{ $roleName }} · Admin Portal</p>
                    </div>

                    <a href="{{ url('superadmin/add-user-creation/' . $user->id) }}" class="edit-user-btn" title="Edit User">
                        <i data-lucide="pencil"></i>
                    </a>
                </div>

                <!-- User Information -->
                <div class="user-info-box">
                    <div class="user-info-item">
                        <span>User ID</span>
                        <strong>#{{ $user->id }}</strong>
                    </div>

                    <div class="user-info-item">
                        <span>Role</span>
                        <strong>{{ $roleName }}</strong>
                    </div>

                    <div class="user-info-item">
                        <span>Status</span>
                        <strong id="userProfileStatusText">{{ $isActive ? 'Active' : 'Inactive' }}</strong>
                    </div>

                    <div class="user-info-item">
                        <span>Last Login</span>
                        <strong>{{ $lastLoginText }}</strong>
                    </div>
                </div>
            </div>

            <!-- Device & Login Information -->
            <div class="device-login-card">
                <div class="device-header">
                    <h3>Device &amp; Login Information</h3>

                    <div class="device-header-actions">
                        <button type="button"
                            class="deactivate-btn"
                            id="toggleUserStatusBtn"
                            data-id="{{ $user->id }}"
                            data-status="{{ $isActive ? 1 : 0 }}">
                            {{ $isActive ? 'Deactivate' : 'Activate' }}
                        </button>
                    </div>
                </div>

                <div class="device-list">
                    @forelse ($sessions as $session)
                        @php
                            $isSessionActive = empty($session->logout);
                            $loggedInLabel = !empty($session->logged_in)
                                ? \Illuminate\Support\Carbon::parse($session->logged_in)->format('d M Y, h:i A')
                                : '-';
                            $sessionStatusLabel = $isSessionActive
                                ? 'Active'
                                : \Illuminate\Support\Carbon::parse($session->logout)->diffForHumans();
                        @endphp
                        <div class="device-item">
                            <div class="device-icon">
                                <i data-lucide="monitor"></i>
                            </div>

                            <div class="device-info">
                                <h4>{{ $session->ip_address ?: 'Unknown IP' }}</h4>
                                <p>{{ $locationText }} · {{ $loggedInLabel }}</p>
                            </div>

                            <span class="device-status {{ $isSessionActive ? 'active' : '' }}">
                                {{ $sessionStatusLabel }}
                            </span>
                        </div>
                    @empty
                        <div class="device-item">
                            <div class="device-icon">
                                <i data-lucide="monitor"></i>
                            </div>

                            <div class="device-info">
                                <h4>No active or past sessions</h4>
                                <p>{{ $locationText }}</p>
                            </div>

                            <span class="device-status">No logs</span>
                        </div>
                    @endforelse
                </div>
            </div>

        </div>
    </section>

    <section class="common-table-section">
        <div class="common-table-card permission-card">
            <form id="permissionForm">
                @csrf
                <input type="hidden" name="id" value="{{ $role->id ?? '' }}">
                <input type="hidden" name="role_name" value="{{ $role ? ($role->role_name ?? ($role->rolevalue ?? '')) : '' }}">

                <!-- Table Header -->
                <div class="permission-table">
                    <table>
                        <thead>
                            <tr class="table-head">
                                <th>Module</th>
                                <th>View</th>
                                <th>Add</th>
                                <th>Edit</th>
                                <th>Delete</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($modules as $Mrow)
                                @php
                                    $moduleSubs = $submodules->get($Mrow->id, collect());
                                @endphp
                                <tr class="permission-category">
                                    <td colspan="5">
                                        <span>{{ $Mrow->module_name }}</span>
                                    </td>
                                </tr>

                                @foreach ($moduleSubs as $sub)
                                    @php
                                        $rawPermsValue = $sub->permissions ?? '';
                                        if (is_array($rawPermsValue)) {
                                            $rawPerms = array_filter(array_map('trim', $rawPermsValue));
                                        } elseif (is_string($rawPermsValue) && str_starts_with(trim($rawPermsValue), '[')) {
                                            $decodedPerms = json_decode($rawPermsValue, true);
                                            $rawPerms = is_array($decodedPerms)
                                                ? array_filter(array_map('trim', $decodedPerms))
                                                : array_filter(array_map('trim', explode(',', $rawPermsValue)));
                                        } else {
                                            $rawPerms = array_filter(array_map('trim', explode(',', (string) $rawPermsValue)));
                                        }

                                        $permMapByLower = [];
                                        foreach ($rawPerms as $rp) {
                                            $permMapByLower[strtolower($rp)] = $rp;
                                        }

                                        $savedPerms = $rolePermissions[(int) $sub->id] ?? [];
                                        $savedPermsLower = array_map(fn($sp) => strtolower(trim((string) $sp)), $savedPerms);

                                        $colPerms = [];
                                        foreach ($permissionColumns as $colPerm) {
                                            $colPerms[$colPerm] = empty($rawPerms)
                                                ? $colPerm
                                                : ($permMapByLower[strtolower($colPerm)] ?? null);
                                        }

                                        $assignedLower = array_map('strtolower', array_filter(array_values($colPerms)));
                                        $allRowChecked = !empty($assignedLower) && count(array_intersect($assignedLower, $savedPermsLower)) === count($assignedLower);
                                    @endphp
                                    <tr class="permission-row">
                                        <td>
                                            <label class="module-name">
                                                <input type="checkbox" class="row-toggle-all" @if($allRowChecked) checked @endif>
                                                <span>{{ $sub->modules }}</span>
                                            </label>
                                        </td>

                                        @foreach ($permissionColumns as $colPerm)
                                            @php $permVal = $colPerms[$colPerm]; @endphp
                                            <td>
                                                @if ($permVal !== null)
                                                    <label class="permission-check">
                                                        <input type="checkbox"
                                                            class="perm-checkbox"
                                                            name="{{ $sub->id }}[]"
                                                            value="{{ $permVal }}"
                                                            @if(in_array(strtolower($permVal), $savedPermsLower, true)) checked @endif>
                                                        <span></span>
                                                    </label>
                                                @else
                                                    <span style="color: #cbd5e1;">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @empty
                                <tr class="permission-row">
                                    <td colspan="5" style="text-align: center; padding: 20px; color: #64748b;">
                                        No modules configured.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Bottom Action -->
                <div class="permission-footer">
                    <div class="permission-note">
                        <i data-lucide="info"></i>
                        <span>
                            Permissions shown are for role <strong>{{ $roleName }}</strong>. Saving updates this role's permissions.
                        </span>
                    </div>

                    <button type="submit" class="save-btn" id="savePermissionsBtn" @if(!$role) disabled @endif>
                        Save
                    </button>
                </div>
            </form>
        </div>
    </section>
    @csrf
@endsection

@push('scripts')
<script>
    $(document).ready(function () {
        $(document).on('change', '.row-toggle-all', function () {
            var $row = $(this).closest('.permission-row');
            $row.find('.perm-checkbox').prop('checked', $(this).is(':checked'));
        });

        $(document).on('change', '.perm-checkbox', function () {
            var $row = $(this).closest('.permission-row');
            var $boxes = $row.find('.perm-checkbox');
            $row.find('.row-toggle-all').prop('checked', $boxes.length > 0 && $boxes.length === $boxes.filter(':checked').length);
        });

        $('#toggleUserStatusBtn').on('click', function () {
            var $btn = $(this);
            var userId = $btn.data('id');
            var isCurrentlyActive = parseInt($btn.attr('data-status'), 10) === 1;
            var actionLabel = isCurrentlyActive ? 'deactivate' : 'activate';
            var token = $('input[name="_token"]').first().val();

            alertify.confirm('Confirm Action', 'Are you sure you want to ' + actionLabel + ' this user?',
                function () {
                    $btn.prop('disabled', true);
                    $.ajax({
                        url: "{{ url('superadmin/toggle-user-status') }}/" + userId,
                        type: 'POST',
                        data: { _token: token },
                        success: function (response) {
                            $btn.prop('disabled', false);
                            if (response && response.success) {
                                var active = parseInt(response.status, 10) === 1;
                                $btn.attr('data-status', active ? 1 : 0).text(active ? 'Deactivate' : 'Activate');
                                $('#userProfileStatusText').text(active ? 'Active' : 'Inactive');
                                alertify.success(response.message || 'Status updated successfully.');
                            } else {
                                alertify.error((response && response.message) ? response.message : 'Unable to update user status.');
                            }
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false);
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Unable to update user status.';
                            alertify.error(msg);
                        }
                    });
                },
                function () {}
            ).set('labels', { ok: 'Yes', cancel: 'No' });
        });

        $('#permissionForm').on('submit', function (e) {
            e.preventDefault();
            var roleId = $(this).find('input[name="id"]').val();
            var roleName = $(this).find('input[name="role_name"]').val();
            if (!roleId || !roleName) {
                alertify.error('No valid role assigned to this user.');
                return;
            }

            var $btn = $('#savePermissionsBtn');
            $btn.prop('disabled', true);

            $.ajax({
                url: "{{ url('superadmin/authority-validation') }}",
                type: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false,
                success: function (data) {
                    $btn.prop('disabled', false);
                    if (data && data.error) {
                        alertify.error(data.role_name || 'Unable to save permissions.');
                    } else {
                        alertify.success((data && data.success) ? data.success : 'Permissions saved successfully.');
                    }
                },
                error: function () {
                    $btn.prop('disabled', false);
                    alertify.error('Unable to save permissions.');
                }
            });
        });
    });
</script>
@endpush
