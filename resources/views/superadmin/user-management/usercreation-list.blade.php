@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ url('superadmin/dashboard') }}">Dashboard</a><span>/</span> <span>User Management</span></p>
            </div>
            <h2>User</h2>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header">
                <div>
                    <h3>User List ({{ count($users) }})</h3>
                </div>

                <a href="{{ url('superadmin/add-user-creation') }}" class="add-credit-btn">
                    <i data-lucide="plus"></i>
                    Add User
                </a>
            </div>

            <!-- Table Start -->
            <div class="user-table">
                <table id="userTable">
                    <thead>
                        <tr class="table-head">
                            <td>SR. NO.</td>
                            <td>User Name</td>
                            <td class="status-col">Status</td>
                            <td class="status-col">Action</td>
                        </tr>
                    </thead>

                    <tbody class="table-body">
                        @php
                            $avatarColors = ['purple', 'blue', 'yellow'];
                        @endphp
                        @forelse ($users as $index => $row)
                            @php
                                $role = DB::connection('pgsql_admin')
                                    ->table('admin_user_role')
                                    ->where('id', $row->role)
                                    ->first();
                                $avatarColor = $avatarColors[$index % count($avatarColors)];
                                $avatarInitial = strtoupper(mb_substr(trim((string) $row->user_name), 0, 1)) ?: 'U';
                            @endphp
                            <tr class="user-row table-row" id="row-{{ $row->id }}">
                                <td class="order-id">
                                    <span class="user-code">{{ $index + 1 }}</span>
                                </td>

                                <td class="customer">
                                    <div class="avatar {{ $avatarColor }}">{{ $avatarInitial }}</div>
                                    <div>
                                        <h5>{{ $row->user_name }}</h5>
                                        <p>{{ $role->role_name ?? '' }}</p>
                                    </div>
                                </td>

                                <td class="status-col">
                                    @if ((int) $row->status === 1)
                                        <span class="badge approved">Active</span>
                                    @else
                                        <span class="badge inactive">Inactive</span>
                                    @endif
                                </td>

                                <td class="actions">
                                    <a href="{{ url('superadmin/user-details/' . $row->id) }}" class="action-btn"
                                        title="View Details">
                                        <i data-lucide="eye"></i>
                                    </a>
                                    <a href="{{ url('superadmin/add-user-creation/' . $row->id) }}" class="action-btn"
                                        title="Edit User">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                    <a href="javascript:void(0);" class="action-btn delete" id="{{ $row->id }}"
                                        title="Delete User">
                                        <i data-lucide="trash-2"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="user-row table-row">
                                <td colspan="4"
                                    style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">No users
                                    found.</td>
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
        $(document).ready(function() {
            $(document).on('click', '.delete', function() {
                var id = $(this).attr('id');
                var row = $('#row-' + id);
                var token = $('input[name="_token"]').val();

                alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this user?',
                    function() {
                        $.ajax({
                            url: "{{ url('superadmin/delete-usercreation') }}",
                            type: 'POST',
                            data: {
                                _token: token,
                                id: id
                            },
                            success: function() {
                                alertify.success('User deleted successfully.');
                                row.fadeOut(300, function() {
                                    $(this).remove();
                                });
                            },
                            error: function() {
                                alertify.error('Unable to delete user.');
                            }
                        });
                    },
                    function() {}
                ).set('labels', {
                    ok: 'Yes',
                    cancel: 'No'
                });
            });
        });
    </script>
@endpush
