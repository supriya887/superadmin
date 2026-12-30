@extends('superadmin.layouts.app')

@section('content')
    @php
        $modules = DB::connection('pgsql_admin')->table('admin_user_module_mst')->orderBy('id')->get();
        $permissionColumns = ['View', 'Add', 'Edit', 'Delete'];
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ url('superadmin/dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/authority-table') }}">Role</a>
                    <span>/</span>
                    <span>{{ $title }}</span>
                </p>
            </div>
            <h2>{{ $title }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/authority-table') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <form id="form">
        @csrf
        <input type="hidden" name="id" value="{{ $update->id ?? '' }}">

        <section class="common-form">
            <h3>Role Details</h3>

            <div class="form-grid" style="width: 100%;">
                <div class="form-group">
                    <label for="role_name">Role Name <span>*</span></label>
                    <input type="text"
                        name="role_name"
                        id="role_name"
                        style="text-transform: uppercase; {{ isset($update->role_name) ? 'background: #f8fafc;' : '' }}"
                        @if(isset($update->role_name)) readonly @endif
                        value="{{ $update->role_name ?? '' }}"
                        placeholder="Enter Role Name">
                    <div class="text-danger fs-xs" id="error-role_name" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>
            </div>
        </section>

        <section class="common-table-section">
            <div class="common-table-card permission-card">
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
                            @foreach ($modules as $Mrow)
                                @php
                                    $submodules = DB::connection('pgsql_admin')
                                        ->table('admin_user_module')
                                        ->where('mst_id', $Mrow->id)
                                        ->orderBy('id')
                                        ->get();
                                @endphp
                                <tr class="permission-category">
                                    <td colspan="5">
                                        <span>{{ $Mrow->module_name }}</span>
                                    </td>
                                </tr>

                                @foreach ($submodules as $row)
                                    @php
                                        $rawPermsValue = $row->permissions ?? '';
                                        if (is_array($rawPermsValue)) {
                                            $perms = array_filter(array_map('trim', $rawPermsValue));
                                        } elseif (is_string($rawPermsValue) && str_starts_with(trim($rawPermsValue), '[')) {
                                            $decodedPerms = json_decode($rawPermsValue, true);
                                            $perms = is_array($decodedPerms)
                                                ? array_filter(array_map('trim', $decodedPerms))
                                                : array_filter(array_map('trim', explode(',', $rawPermsValue)));
                                        } else {
                                            $perms = array_filter(array_map('trim', explode(',', (string) $rawPermsValue)));
                                        }
                                        $permMapByLower = [];
                                        foreach ($perms as $p) {
                                            $permMapByLower[strtolower($p)] = $p;
                                        }
                                        $savedPerms = !empty($id) ? user_role_loop($id, $row->id) : [];
                                        $savedPermsLower = array_map(fn($sp) => strtolower(trim((string) $sp)), $savedPerms);
                                        $colPerms = [];
                                        foreach ($permissionColumns as $colPerm) {
                                            $colPerms[$colPerm] = $permMapByLower[strtolower($colPerm)] ?? null;
                                        }
                                        $extraPerms = [];
                                        $standardLower = array_map('strtolower', $permissionColumns);
                                        foreach ($perms as $p) {
                                            if (!in_array(strtolower($p), $standardLower, true)) {
                                                $extraPerms[] = $p;
                                            }
                                        }
                                        $rowAssignedPermsLower = array_map('strtolower', array_filter(array_merge(array_values($colPerms), $extraPerms)));
                                        $allChecked = !empty($rowAssignedPermsLower) && count(array_intersect($rowAssignedPermsLower, $savedPermsLower)) === count($rowAssignedPermsLower);
                                    @endphp
                                    <tr class="permission-row">
                                        <td>
                                            <label class="module-name" for="all_{{ $row->id }}">
                                                <input class="allcheck" type="checkbox" id="all_{{ $row->id }}" @if($allChecked) checked @endif>
                                                <span>{{ $row->modules }}</span>
                                            </label>
                                            @if (!empty($extraPerms))
                                                <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px; padding-left: 30px;">
                                                    @foreach ($extraPerms as $ep)
                                                        <label class="permission-check" style="gap: 6px;">
                                                            <input type="checkbox"
                                                                class="perm-item"
                                                                name="{{ $row->id . '[]' }}"
                                                                id="{{ $row->id . '_' . strtolower(str_replace(' ', '_', $ep)) }}"
                                                                value="{{ $ep }}"
                                                                @if(!empty($savedPermsLower) && in_array(strtolower($ep), $savedPermsLower, true)) checked @endif>
                                                            <span></span>
                                                            <small style="font-size: 12px; color: #4b4f60;">{{ $ep }}</small>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>

                                        @foreach ($permissionColumns as $colPerm)
                                            @php $p = $colPerms[$colPerm]; @endphp
                                            <td>
                                                @if ($p !== null)
                                                    <label class="permission-check" for="{{ $row->id . '_' . strtolower($p) }}">
                                                        <input type="checkbox"
                                                            class="perm-item"
                                                            name="{{ $row->id . '[]' }}"
                                                            id="{{ $row->id . '_' . strtolower($p) }}"
                                                            value="{{ $p }}"
                                                            @if(!empty($savedPermsLower) && in_array(strtolower($p), $savedPermsLower, true)) checked @endif>
                                                        <span></span>
                                                    </label>
                                                @else
                                                    <span style="color: #cbd5e1;">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="permission-footer">
                    <div class="permission-note">
                        <i data-lucide="info"></i>
                        <span>Configure module permissions for this role.</span>
                    </div>

                    <button type="submit" class="save-btn" id="submit">
                        <span id="spinner" style="display: none; margin-right: 6px;">Saving...</span>
                        Save Permissions
                    </button>
                </div>
            </div>
        </section>
    </form>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            $(".allcheck").on("change", function() {
                var row = $(this).closest('tr');
                row.find('.perm-item').prop('checked', $(this).is(':checked'));
            });

            $(document).on("change", ".perm-item", function() {
                var row = $(this).closest('tr');
                var total = row.find('.perm-item').length;
                var checked = row.find('.perm-item:checked').length;
                row.find('.allcheck').prop('checked', total > 0 && total === checked);
            });

            $('#form').on('submit', function(e) {
                e.preventDefault();
                $('#submit').attr('disabled', true);
                $('#spinner').show();
                $('#error-role_name').text('');
                $('#role_name').removeClass('is-invalid');

                $.ajax({
                    url: "{{ url('superadmin/authority-validation') }}",
                    type: "POST",
                    data: new FormData(this),
                    processData: false,
                    contentType: false,
                    success: function(data) {
                        $('#submit').attr('disabled', false);
                        $('#spinner').hide();
                        if (data.error) {
                            if (data.role_name) {
                                $('#error-role_name').text(data.role_name);
                                $('#role_name').addClass('is-invalid');
                            }
                            alertify.error(data.role_name || "Please fix errors.");
                        } else {
                            alertify.success(data.success);
                            setTimeout(function() {
                                window.location.href = "{{ url('superadmin/authority-table') }}";
                            }, 1000);
                        }
                    },
                    error: function() {
                        $('#submit').attr('disabled', false);
                        $('#spinner').hide();
                        alertify.error("Unable to save role permissions.");
                    }
                });
            });
        });
    </script>
@endpush
