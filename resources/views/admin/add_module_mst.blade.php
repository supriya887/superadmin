@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ url('superadmin/dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ url('superadmin/module-mst-table') }}">Module Master</a>
                    <span>/</span>
                    <span>{{ $title ?? 'Add Module' }}</span>
                </p>
            </div>
            <h2>{{ $title ?? 'Add Module Master' }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/module-mst-table') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-form">
        <h3>Module Details</h3>

        <form id="form" style="width: 100%;">
            @csrf
            <input type="hidden" name="id" id="id" value="{{ $update->id ?? '' }}">

            <div class="form-grid">
                <div class="form-group">
                    <label for="module_name">Module Name <span>*</span></label>
                    <input type="text" name="module_name" id="module_name"
                        value="{{ $update->module_name ?? '' }}"
                        placeholder="Enter Module Name">
                    <div class="text-danger fs-xs" id="error-module_name" style="color: #dc2626; font-size: 12px; margin-top: 4px;"></div>
                </div>
            </div>

            <div class="submit-wrap">
                <button type="submit" class="submit-btn" id="submit">
                    <span id="spinner" style="display: none; margin-right: 6px;">Saving...</span>
                    Save Module
                </button>
            </div>
        </form>
    </section>
@endsection

@push('scripts')
<script>
    $(document).ready(function () {
        $('#form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            $('#submit').attr('disabled', true);
            $('#spinner').show();
            $('#error-module_name').text('');
            $('#module_name').removeClass('is-invalid');

            $.ajax({
                url: "{{ url('superadmin/module-mst-validation') }}",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                success: function (data) {
                    $('#submit').attr('disabled', false);
                    $('#spinner').hide();
                    if (data.error) {
                        if (data.module_name) {
                            $('#error-module_name').text(data.module_name);
                            $('#module_name').addClass('is-invalid');
                        }
                    } else {
                        alertify.success(data.success || 'Module saved successfully.');
                        setTimeout(function () {
                            window.location.href = "{{ url('superadmin/module-mst-table') }}";
                        }, 800);
                    }
                },
                error: function (xhr) {
                    $('#submit').attr('disabled', false);
                    $('#spinner').hide();
                    var msg = (xhr.responseJSON && xhr.responseJSON.module_name)
                        ? xhr.responseJSON.module_name
                        : 'Unable to save module.';
                    $('#error-module_name').text(msg);
                    $('#module_name').addClass('is-invalid');
                }
            });
        });
    });
</script>
@endpush
