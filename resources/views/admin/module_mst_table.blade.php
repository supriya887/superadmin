@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ url('superadmin/dashboard') }}">Dashboard</a><span>/</span> <span>{{ $title ?? 'Module Master' }}</span></p>
            </div>
            <h2>{{ $title ?? 'Module Master' }}</h2>
        </div>
    </div>

    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header">
                <div>
                    <h3>Modules ({{ count($result) }})</h3>
                </div>

                <a href="{{ url('superadmin/add-module-mst') }}" class="add-credit-btn">
                    <i data-lucide="plus"></i>
                    Add Module
                </a>
            </div>

            <div class="user-table">
                <table id="moduleMstTable">
                    <thead>
                        <tr class="table-head" style="grid-template-columns: 120px 1fr 180px;">
                            <td>SR. NO.</td>
                            <td>Module Name</td>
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
                                $rowId = (int) ($row->id ?? 0);
                                $moduleName = $row->module_name ?? '-';
                                $avatarColor = $avatarColors[$index % count($avatarColors)];
                                $avatarInitial = strtoupper(mb_substr(trim((string) $moduleName), 0, 1)) ?: 'M';
                            @endphp
                            <tr class="user-row table-row" id="row-{{ $rowId }}" style="grid-template-columns: 120px 1fr 180px;">
                                <td class="order-id">
                                    <span class="user-code">{{ $index + 1 }}</span>
                                </td>

                                <td class="customer">
                                    <div class="avatar {{ $avatarColor }}">{{ $avatarInitial }}</div>
                                    <div>
                                        <h5>{{ $moduleName }}</h5>
                                    </div>
                                </td>

                                <td class="actions">
                                    <a href="{{ url('superadmin/rolepermission-table/' . $rowId) }}"
                                       class="action-btn"
                                       title="View Permissions">
                                        <i data-lucide="folder"></i>
                                    </a>
                                    <a href="{{ url('superadmin/add-module-mst/' . $rowId) }}"
                                       class="action-btn"
                                       title="Edit">
                                        <i data-lucide="square-pen"></i>
                                    </a>
                                    <a href="javascript:void(0);"
                                       class="action-btn delete-module"
                                       id="{{ $rowId }}"
                                       title="Delete">
                                        <i data-lucide="trash-2"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="user-row table-row">
                                <td colspan="3" style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">No modules found.</td>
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
        $(document).on('click', '.delete-module', function () {
            var id = $(this).attr('id');
            var row = $('#row-' + id);
            var token = $('input[name="_token"]').val();

            alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this module?',
                function () {
                    $.ajax({
                        url: "{{ url('superadmin/delete-module-mst') }}",
                        type: 'POST',
                        data: {
                            _token: token,
                            id: id
                        },
                        success: function () {
                            alertify.success('Module deleted successfully.');
                            row.fadeOut(300, function () {
                                $(this).remove();
                            });
                        },
                        error: function () {
                            alertify.error('Unable to delete module.');
                        }
                    });
                },
                function () {}
            ).set('labels', { ok: 'Yes', cancel: 'No' });
        });
    });
</script>
@endpush
