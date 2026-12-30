@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ url('superadmin/dashboard') }}">Dashboard</a><span>/</span> <span>{{ $title ?? 'Role' }}</span></p>
            </div>
            <h2>{{ $title ?? 'Role' }}</h2>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header">
                <div>
                    <h3>Roles ({{ count($result) }})</h3>
                </div>

                <a href="{{ url('superadmin/add-authority') }}" class="add-credit-btn">
                    <i data-lucide="plus"></i>
                    Add Role
                </a>
            </div>

            <div class="user-table">
                <table id="authorityTable">
                    <thead>
                        <tr class="table-head" style="grid-template-columns: 120px 1fr 160px;">
                            <td>SR. NO.</td>
                            <td>Role Name</td>
                            <td class="status-col">Action</td>
                        </tr>
                    </thead>

                    <tbody class="table-body">
                        @php
                            $avatarColors = ['purple', 'blue', 'yellow'];
                        @endphp
                        @forelse ($result as $index => $item)
                            @php
                                $row = (object) $item;
                                $roleName = $row->role_name ?? ($row->rolevalue ?? '-');
                                $avatarColor = $avatarColors[$index % count($avatarColors)];
                                $avatarInitial = strtoupper(mb_substr(trim((string) $roleName), 0, 1)) ?: 'R';
                            @endphp
                            <tr class="user-row table-row" id="row-{{ $row->id }}" style="grid-template-columns: 120px 1fr 160px;">
                                <td class="order-id">
                                    <span class="user-code">{{ $index + 1 }}</span>
                                </td>

                                <td class="customer">
                                    <div class="avatar {{ $avatarColor }}">{{ $avatarInitial }}</div>
                                    <div>
                                        <h5>{{ $roleName }}</h5>
                                    </div>
                                </td>

                                <td class="actions">
                                    <a href="{{ url('superadmin/add-authority/' . $row->id) }}"
                                       class="action-btn"
                                       title="Edit">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                    <a href="javascript:void(0);"
                                       class="action-btn delete-authority"
                                       data-id="{{ $row->id }}"
                                       title="Delete">
                                        <i data-lucide="trash-2"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="user-row table-row">
                                <td colspan="3" style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">No roles found.</td>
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
        $(document).on('click', '.delete-authority', function () {
            var id = $(this).data('id');
            var row = $('#row-' + id);
            var token = $('input[name="_token"]').val();

            alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this role?',
                function () {
                    $.ajax({
                        url: "{{ url('superadmin/delete-authority') }}",
                        type: 'POST',
                        data: {
                            _token: token,
                            id: id
                        },
                        success: function (response) {
                            if (response && response.success === false) {
                                alertify.error(response.message || 'Unable to delete role.');
                                return;
                            }
                            alertify.success((response && response.message) ? response.message : 'Role deleted successfully.');
                            row.fadeOut(300, function () {
                                $(this).remove();
                            });
                        },
                        error: function (xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message)
                                ? xhr.responseJSON.message
                                : 'Unable to delete role.';
                            alertify.error(msg);
                        }
                    });
                },
                function () {}
            ).set('labels', { ok: 'Yes', cancel: 'No' });
        });
    });
</script>
@endpush
