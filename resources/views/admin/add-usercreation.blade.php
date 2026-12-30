@extends('superadmin.layouts.app')

@section('content')
    @php
        $selectedRoleId = isset($update) ? (int) $update->role : 0;
        $selectedRoleName = '';
        $rolePermissionsMap = [];

        foreach ($role as $roleRow) {
            $roleItem = (object) $roleRow;
            $rId = (int) $roleItem->id;
            $rName = (string) ($roleItem->role_name ?? ($roleItem->rolevalue ?? ''));
            $rolePermissionsMap[$rId] = [
                'role_name' => $rName,
                'modules' => [],
            ];
            if ($selectedRoleId === $rId) {
                $selectedRoleName = $rName;
            }
        }

        $allRolePerms = DB::connection('pgsql_admin')->table('admin_user_role_permission')->get();

        foreach ($allRolePerms as $rp) {
            $rId = (int) $rp->role_id;
            $mId = (int) $rp->module_id;
            if (isset($rolePermissionsMap[$rId])) {
                $rolePermissionsMap[$rId]['modules'][$mId][] = $rp->permission;
            }
        }

        $modules = DB::connection('pgsql_admin')->table('admin_user_module_mst')->orderBy('id')->get();

        $allSubmodules = DB::connection('pgsql_admin')
            ->table('admin_user_module')
            ->orderBy('id')
            ->get()
            ->groupBy('mst_id');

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
            <h2>Add New User</h2>
        </div>
        <div class="back">
            <a href="{{ url('superadmin/user-creation-list') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-form">
        <h3>User Details</h3>

        <form id="form" style="width: 100%;">
            @csrf
            <input type="hidden" name="id" id="id" value="{{ $update->id ?? '' }}">

            <div class="form-grid">
                <div class="form-group">
                    <label for="user_name">Username <span>*</span></label>
                    <input type="text" name="user_name" id="user_name" placeholder="Enter Username"
                        value="{{ $update->user_name ?? '' }}">
                    <div class="text-danger fs-xs" id="error-user_name"
                        style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group">
                    <label for="password">Password <span>*</span></label>
                    <input type="password" name="password" id="password" placeholder="Enter Password"
                        value="{{ $update->password ?? '' }}">
                    <div class="text-danger fs-xs" id="error-password"
                        style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password <span>*</span></label>
                    <input type="password" name="confirm_password" id="confirm_password"
                        placeholder="Enter Confirm Password" value="{{ $update->password ?? '' }}">
                    <div class="text-danger fs-xs" id="error-confirm_password"
                        style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label for="role" style="margin-bottom: 0;">Role <span>*</span></label>
                        <a href="{{ url('superadmin/add-authority') }}" title="Add New Role"
                            style="display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: #0355AC; text-decoration: none;">
                            <i data-lucide="plus" style="width: 14px; height: 14px;"></i>
                            <span>Add Role</span>
                        </a>
                    </div>
                    <select name="role" id="role">
                        <option value="">Select Role</option>
                        @foreach ($role as $roleRow)
                            @php $roleItem = (object) $roleRow; @endphp
                            <option value="{{ $roleItem->id }}" @if (isset($update) && (int) $update->role === (int) $roleItem->id) selected @endif>
                                {{ $roleItem->role_name ?? ($roleItem->rolevalue ?? '-') }}
                            </option>
                        @endforeach
                    </select>
                    <div class="text-danger fs-xs" id="error-role"
                        style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group">
                    <label for="user_status">Status <span>*</span></label>
                    <select name="status" id="user_status">
                        <option value="1" @if (isset($update) && $update->status == '1') selected @endif>Active</option>
                        <option value="0" @if (isset($update) && $update->status == '0') selected @endif>Inactive</option>
                    </select>
                    <div class="text-danger fs-xs" id="error-status"
                        style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>
            </div>

            <div class="submit-wrap">
                <button type="submit" class="submit-btn" id="submit">
                    <span id="spinner" style="display: none; margin-right: 6px;">Saving...</span>
                    Save
                </button>
            </div>
        </form>
    </section>

    <section class="common-table-section" style="margin-top: 24px;">
        <div class="common-table-card permission-card">
            <form id="permissionForm">
                @csrf
                <input type="hidden" name="id" id="perm_role_id"
                    value="{{ $selectedRoleId > 0 ? $selectedRoleId : '' }}">
                <input type="hidden" name="role_name" id="perm_role_name" value="{{ $selectedRoleName }}">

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
                                    $submodules = $allSubmodules->get($Mrow->id, collect());
                                @endphp
                                <tr class="permission-category">
                                    <td colspan="5">
                                        <span>{{ $Mrow->module_name }}</span>
                                    </td>
                                </tr>

                                @foreach ($submodules as $sub)
                                    @php
                                        $rawPerms = array_filter(
                                            array_map('trim', explode(',', (string) ($sub->permissions ?? ''))),
                                        );
                                        $permMapByLower = [];
                                        foreach ($rawPerms as $rp) {
                                            $permMapByLower[strtolower($rp)] = $rp;
                                        }
                                        $savedPerms =
                                            $selectedRoleId > 0
                                                ? $rolePermissionsMap[$selectedRoleId]['modules'][(int) $sub->id] ?? []
                                                : [];
                                        $availableCols = [];
                                        foreach ($permissionColumns as $colPerm) {
                                            $val = empty($rawPerms)
                                                ? $colPerm
                                                : $permMapByLower[strtolower($colPerm)] ?? null;
                                            $availableCols[$colPerm] = $val;
                                        }
                                        $nonEmptyCols = array_filter($availableCols);
                                        $allRowChecked =
                                            !empty($nonEmptyCols) &&
                                            count(array_intersect($nonEmptyCols, $savedPerms)) === count($nonEmptyCols);
                                    @endphp
                                    <tr class="permission-row" data-module-id="{{ $sub->id }}">
                                        <td>
                                            <label class="module-name">
                                                <input type="checkbox" class="row-toggle-all"
                                                    @if ($allRowChecked) checked @endif>
                                                <span>{{ $sub->modules }}</span>
                                            </label>
                                        </td>

                                        @foreach ($permissionColumns as $colPerm)
                                            @php
                                                $permVal = $availableCols[$colPerm];
                                            @endphp
                                            <td>
                                                @if ($permVal !== null)
                                                    <label class="permission-check">
                                                        <input type="checkbox" class="perm-checkbox"
                                                            name="{{ $sub->id }}[]" value="{{ $permVal }}"
                                                            data-module-id="{{ $sub->id }}"
                                                            @if (in_array($permVal, $savedPerms, true)) checked @endif>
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
                            Permissions reflect the selected Role. Save below to update role permissions.
                        </span>
                    </div>

                    <button type="submit" class="save-btn" id="savePermissionsBtn">
                        Save
                    </button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            var rolePermissionsMap = @json($rolePermissionsMap);

            function syncRowToggle($row) {
                var $boxes = $row.find('.perm-checkbox');
                if (!$boxes.length) {
                    $row.find('.row-toggle-all').prop('checked', false);
                    return;
                }
                var allChecked = $boxes.length === $boxes.filter(':checked').length;
                $row.find('.row-toggle-all').prop('checked', allChecked);
            }

            function applyRolePermissions(roleId) {
                var rId = parseInt(roleId || '0', 10);
                var roleData = rolePermissionsMap[rId] || null;
                $('#perm_role_id').val(rId > 0 ? rId : '');
                $('#perm_role_name').val(roleData ? (roleData.role_name || '') : '');

                $('.permission-row').each(function() {
                    var $row = $(this);
                    var modId = String($row.data('module-id') || '');
                    var allowed = (roleData && roleData.modules && roleData.modules[modId]) ? roleData
                        .modules[modId] : [];
                    $row.find('.perm-checkbox').each(function() {
                        var val = $(this).val();
                        $(this).prop('checked', allowed.indexOf(val) !== -1);
                    });
                    syncRowToggle($row);
                });
            }

            $('#role').on('change', function() {
                applyRolePermissions($(this).val());
            });

            $(document).on('change', '.row-toggle-all', function() {
                var $row = $(this).closest('.permission-row');
                $row.find('.perm-checkbox').prop('checked', $(this).is(':checked'));
            });

            $(document).on('change', '.perm-checkbox', function() {
                syncRowToggle($(this).closest('.permission-row'));
            });

            $('#form').on('submit', function(e) {
                e.preventDefault();
                var formData = new FormData(this);
                $('#submit').attr('disabled', true);
                $('#spinner').show();

                $.ajax({
                    url: "{{ url('superadmin/user-validation') }}",
                    type: "POST",
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(data) {
                        $('#submit').attr('disabled', false);
                        $('#spinner').hide();
                        if (data.error) {
                            $.each(data, function(key, value) {
                                var $field = $('#' + (key === 'status' ? 'user_status' : key));
                                if (value) {
                                    $('#error-' + key).text(value);
                                    $field.addClass('is-invalid');
                                } else {
                                    $('#error-' + key).text('');
                                    $field.removeClass('is-invalid');
                                }
                            });
                        } else {
                            alertify.success(data.success);
                            setTimeout(function() {
                                window.location.href =
                                    "{{ url('superadmin/user-creation-list') }}";
                            }, 1000);
                        }
                    }
                });
            });

            $('#permissionForm').on('submit', function(e) {
                e.preventDefault();
                var roleId = $('#perm_role_id').val() || $('#role').val();
                var roleName = $('#perm_role_name').val();
                if (!roleId || !roleName) {
                    alertify.error('Please select a Role first.');
                    return;
                }
                $('#perm_role_id').val(roleId);

                var $btn = $('#savePermissionsBtn');
                $btn.attr('disabled', true);

                $.ajax({
                    url: "{{ url('superadmin/authority-validation') }}",
                    type: "POST",
                    data: new FormData(this),
                    processData: false,
                    contentType: false,
                    success: function(data) {
                        $btn.attr('disabled', false);
                        if (data.error) {
                            alertify.error(data.role_name || 'Unable to save permissions.');
                        } else {
                            // Keep in-memory map in sync if the user switches roles before reloading
                            var updatedModules = {};
                            $('.permission-row').each(function() {
                                var modId = String($(this).data('module-id') || '');
                                var checkedVals = [];
                                $(this).find('.perm-checkbox:checked').each(function() {
                                    checkedVals.push($(this).val());
                                });
                                if (checkedVals.length) {
                                    updatedModules[modId] = checkedVals;
                                }
                            });
                            if (rolePermissionsMap[parseInt(roleId, 10)]) {
                                rolePermissionsMap[parseInt(roleId, 10)].modules =
                                    updatedModules;
                            }
                            alertify.success(data.success || 'Permissions saved successfully.');
                        }
                    },
                    error: function() {
                        $btn.attr('disabled', false);
                        alertify.error('Unable to save permissions.');
                    }
                });
            });
        });
    </script>
@endpush
