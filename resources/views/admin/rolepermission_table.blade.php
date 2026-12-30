@extends('superadmin.layouts.app')

@section('content')
    @php
        $moduleId = (int) ($id ?? 0);
        $parentName = $parent_module->module_name ?? ('Module #' . $moduleId);
        $avatarColors = ['purple', 'blue', 'yellow'];
    @endphp

    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ url('superadmin/dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/module-mst-table') }}">Module Master</a>
                    <span>/</span>
                    <span>{{ $parentName }}</span>
                </p>
            </div>
            <h2>{{ $parentName }} — Permissions</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/add-rolepermission/' . $moduleId) }}" class="add-credit-btn">
                <i data-lucide="plus"></i>
                Add Permission
            </a>
            <a href="{{ url('superadmin/module-mst-table') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header">
                <div>
                    <h3>{{ $parentName }} ({{ count($module) }})</h3>
                </div>
            </div>

            <div class="user-table">
                <table id="rolePermissionTable">
                    <thead>
                        <tr class="table-head" style="grid-template-columns: 100px 1.6fr 2fr 120px 140px;">
                            <td>SR. NO.</td>
                            <td>Permission Name</td>
                            <td>Permissions</td>
                            <td class="status-col">Status</td>
                            <td class="status-col">Action</td>
                        </tr>
                    </thead>

                    <tbody class="table-body">
                        @forelse ($module as $index => $item)
                            @php
                                $row = (object) $item;
                                $rowId = (int) ($row->id ?? 0);
                                $status = (int) ($row->status ?? 0);
                                $perms = $row->permissions ?? '';
                                if (is_string($perms) && str_starts_with(trim($perms), '[')) {
                                    $decoded = json_decode($perms, true);
                                    if (is_array($decoded)) {
                                        $perms = implode(', ', $decoded);
                                    }
                                } elseif (is_array($perms)) {
                                    $perms = implode(', ', $perms);
                                }
                                $permName = $row->modules ?? '-';
                                $avatarColor = $avatarColors[$index % count($avatarColors)];
                                $avatarInitial = strtoupper(mb_substr(trim((string) $permName), 0, 1)) ?: 'P';
                            @endphp
                            <tr class="user-row table-row" id="row-{{ $rowId }}" style="grid-template-columns: 100px 1.6fr 2fr 120px 140px;">
                                <td class="order-id">
                                    <span class="user-code">{{ $row->id }}</span>
                                </td>

                                <td class="customer">
                                    <div class="avatar {{ $avatarColor }}">{{ $avatarInitial }}</div>
                                    <div>
                                        <h5>{{ $permName }}</h5>
                                    </div>
                                </td>

                                <td>{{ $perms !== '' ? $perms : '-' }}</td>

                                <td class="status-col">
                                    @if ($status === 1)
                                        <span class="badge approved">Active</span>
                                    @else
                                        <span class="badge inactive">Inactive</span>
                                    @endif
                                </td>

                                <td class="actions">
                                    <a href="{{ url('superadmin/add-rolepermission/' . $moduleId . '/' . $rowId) }}"
                                       class="action-btn"
                                       title="Edit">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                    <a href="javascript:void(0);"
                                       class="action-btn delete-rolepermission"
                                       id="{{ $rowId }}"
                                       title="Delete">
                                        <i data-lucide="trash-2"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="user-row table-row">
                                <td colspan="5" style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">
                                    No role permissions found.
                                    <a href="{{ url('superadmin/add-rolepermission/' . $moduleId) }}" style="margin-left: 4px;">Add Permission</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </div>
    </section>
    @csrf
@endsection

@push('scripts')
<script>
    $(document).ready(function () {
        $(document).on('click', '.delete-rolepermission', function () {
            var id = $(this).attr('id');
            var row = $('#row-' + id);
            var token = $('input[name="_token"]').val();

            alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this role permission?',
                function () {
                    $.ajax({
                        url: "{{ url('superadmin/delete-rolepermission') }}",
                        type: 'POST',
                        data: {
                            _token: token,
                            id: id
                        },
                        success: function () {
                            alertify.success('Role permission deleted successfully.');
                            row.fadeOut(300, function () {
                                $(this).remove();
                            });
                        },
                        error: function () {
                            alertify.error('Unable to delete role permission.');
                        }
                    });
                },
                function () {}
            ).set('labels', { ok: 'Yes', cancel: 'No' });
        });
    });
</script>
@endpush
