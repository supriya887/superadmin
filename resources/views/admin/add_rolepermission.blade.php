@extends('superadmin.layouts.app')

@section('content')
    @php
        $mid = (int) ($mid ?? 0);
        $update = isset($update) ? (object) $update : null;
        $parentName = optional($parent_module)->module_name ?? ('Module #' . $mid);

        $permissionsValue = '';
        if ($update && isset($update->permissions) && $update->permissions !== null && $update->permissions !== '') {
            $raw = $update->permissions;
            if (is_string($raw) && str_starts_with(trim($raw), '[')) {
                $decoded = json_decode($raw, true);
                $permissionsValue = is_array($decoded) ? implode(', ', $decoded) : (string) $raw;
            } elseif (is_array($raw)) {
                $permissionsValue = implode(', ', $raw);
            } else {
                $permissionsValue = (string) $raw;
            }
            // Do not force / keep "View Invoice" as a selectable preset.
            $permissionsValue = trim(str_ireplace(['View Invoice', 'view_invoice'], '', $permissionsValue));
            $permissionsValue = preg_replace('/\s*,\s*,+/', ', ', $permissionsValue);
            $permissionsValue = trim($permissionsValue, " ,");
        }
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ url('superadmin/dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/module-mst-table') }}">Module Master</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/rolepermission-table/' . $mid) }}">{{ $parentName }}</a>
                    <span>/</span>
                    <span>{{ $title ?? 'Permission' }}</span>
                </p>
            </div>
            <h2>{{ $title ?? 'Add Role permission' }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/rolepermission-table/' . $mid) }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-form">
        <h3>Permission Details — {{ $parentName }}</h3>

        <form id="rolePermissionForm" autocomplete="off" style="width: 100%;">
            @csrf
            <input type="hidden" name="id" id="id" value="{{ $update->id ?? '' }}">
            <input type="hidden" name="mst_id" id="mst_id" value="{{ $update->mst_id ?? $mid }}">

            <div class="form-grid">
                <div class="form-group">
                    <label for="modules">Permission Name <span>*</span></label>
                    <input type="text" name="modules" id="modules"
                           value="{{ $update->modules ?? '' }}"
                           placeholder="Type here">
                    <div class="text-danger fs-xs" id="error-modules" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group">
                    <label for="user_status">Status <span>*</span></label>
                    <select name="user_status" id="user_status">
                        <option value="1" @selected((string) ($update->status ?? '1') === '1')>Active</option>
                        <option value="0" @selected((string) ($update->status ?? '') === '0')>Inactive</option>
                    </select>
                    <div class="text-danger fs-xs" id="error-user_status" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>

                <div class="form-group refund-reason">
                    <label for="permissions">Permissions <span>*</span></label>
                    <input type="text"
                           name="permissions"
                           id="permissions"
                           value="{{ $permissionsValue }}"
                           placeholder="Type here (e.g. View, Add, Edit, Delete)">
                    <small class="refund-info" style="margin-top: 4px; display: block;">Enter permissions separated by comma. Do not use View Invoice.</small>
                    <div class="text-danger fs-xs" id="error-permissions" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                    <div class="text-danger fs-xs" id="error-mst_id" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>
            </div>

            <div class="submit-wrap">
                <button type="submit" class="submit-btn" id="submitBtn">
                    <span id="spinner" style="display:none; margin-right: 6px;">Saving...</span>
                    Save Permission
                </button>
            </div>
        </form>
    </section>
@endsection

@push('scripts')
<script>
(function () {
    document.addEventListener('DOMContentLoaded', function () {
        // Keep native status dropdown visible (avoid select2 hiding it).
        if (window.jQuery && $('#user_status').hasClass('select2-hidden-accessible')) {
            $('#user_status').select2('destroy');
        }

        var form = document.getElementById('rolePermissionForm');
        form.addEventListener('submit', function (e) {
            e.preventDefault();

            var perms = (document.getElementById('permissions').value || '').trim();
            // Strip View Invoice if typed accidentally.
            perms = perms.replace(/view\s*invoice/ig, '').replace(/,+/g, ',').replace(/^,|,$/g, '').trim();
            document.getElementById('permissions').value = perms;

            if (!perms) {
                document.getElementById('error-permissions').textContent = 'Please type permissions here.';
                return;
            }

            var formData = new FormData(form);
            var btn = document.getElementById('submitBtn');
            var spinner = document.getElementById('spinner');
            btn.disabled = true;
            spinner.style.display = 'inline-block';

            ['modules', 'permissions', 'user_status', 'status', 'mst_id'].forEach(function (k) {
                var err = document.getElementById('error-' + k);
                if (err) err.textContent = '';
            });

            $.ajax({
                url: "{{ url('superadmin/rolepermission-validation') }}",
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function (data) {
                    btn.disabled = false;
                    spinner.style.display = 'none';
                    if (data.error) {
                        Object.keys(data).forEach(function (key) {
                            if (key === 'error' || !data[key]) return;
                            var err = document.getElementById('error-' + key);
                            if (err) err.textContent = data[key];
                        });
                        return;
                    }
                    alertify.success(data.success || 'Saved successfully.');
                    setTimeout(function () {
                        window.location.href = "{{ url('superadmin/rolepermission-table/' . $mid) }}";
                    }, 800);
                },
                error: function (xhr) {
                    btn.disabled = false;
                    spinner.style.display = 'none';
                    var msg = (xhr.responseJSON && (xhr.responseJSON.modules || xhr.responseJSON.message))
                        ? (xhr.responseJSON.modules || xhr.responseJSON.message)
                        : 'Unable to save permission.';
                    alertify.error(msg);
                }
            });
        });
    });
})();
</script>
@endpush
