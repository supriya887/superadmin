@extends('superadmin.layouts.app')

@push('styles')
<style>
    .note-editor.note-frame { border: 1px solid #dee2e6; border-radius: 6px; }
    .note-editor .note-editing-area .note-editable { min-height: 320px; background: #fff; }
</style>
@endpush

@section('content')
<div class="main-container container-fluid">

    <div class="breadcrumb-header justify-content-between">
        <div>
            <br>
            <br>
            <h4 class="content-title mb-2">{{ $title }}</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Super Admin</a></li>
                    <li class="breadcrumb-item">
                        <a href="{{ route('superadmin.blogs.index') }}">Blogs</a>
                    </li>
                    <li class="breadcrumb-item active">{{ $pageTitle }}</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex my-auto">
            <a href="{{ route('superadmin.blogs.index') }}" class="btn btn-primary">
                <i class="mdi mdi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    <div class="card mt-2">
        <div class="card-body">
            <form id="form" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="id" id="id"
                    value="{{ isset($update) ? $update->id : '' }}">

                <div class="row">

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Blog Title <span class="text-danger">*</span></label>
                            <input class="form-control" type="text" name="title" id="title"
                                value="{{ isset($update) ? $update->title : '' }}"
                                placeholder="e.g. Gemini for Google Workspace">
                            <div class="text-danger" id="error-title"></div>
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Slug <span class="text-muted small">(auto-generated if blank)</span></label>
                            <input class="form-control" type="text" name="slug" id="slug"
                                value="{{ isset($update) ? $update->slug : '' }}"
                                placeholder="e.g. gemini-for-google-workspace">
                            <div class="text-danger" id="error-slug"></div>
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Category</label>
                            <select class="form-control" name="category" id="category">
                                <option value="">-- Select Category --</option>
                                <option value="google-workspace"
                                    {{ isset($update) && $update->category == 'google-workspace' ? 'selected' : '' }}>Google Workspace</option>
                                <option value="microsoft-365"
                                    {{ isset($update) && $update->category == 'microsoft-365' ? 'selected' : '' }}>Microsoft 365</option>
                                <option value="cloud"
                                    {{ isset($update) && $update->category == 'cloud' ? 'selected' : '' }}>Cloud & Hosting</option>
                                <option value="guides"
                                    {{ isset($update) && $update->category == 'guides' ? 'selected' : '' }}>Guides & Tutorials</option>
                            </select>
                            <div class="text-danger" id="error-category"></div>
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Author Name</label>
                            <input class="form-control" type="text" name="author_name" id="author_name"
                                value="{{ isset($update) ? $update->author_name : 'Tizzy Cloud Team' }}"
                                placeholder="e.g. Tizzy Cloud Team">
                            <div class="text-danger" id="error-author_name"></div>
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Status <span class="text-danger">*</span></label>
                            <select class="form-control" name="status2" id="status2">
                                <option value="active"
                                    {{ !isset($update) || $update->status == 'active' ? 'selected' : '' }}>Active</option>
                                <option value="inactive"
                                    {{ isset($update) && $update->status == 'inactive' ? 'selected' : '' }}>Inactive</option>
                            </select>
                            <div class="text-danger" id="error-status2"></div>
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="form-group">
                            <label>Featured Banner Image</label>
                            @if(isset($update) && $update->featured_image)
                                <div class="mb-2">
                                    <img src="{{ asset('storage/' . $update->featured_image) }}"
                                         alt="Banner"
                                         style="height: 48px; border-radius: 4px; border: 1px solid #ddd;">
                                    <div class="text-muted small mt-1">Upload a new file to replace.</div>
                                </div>
                            @endif
                            <input class="form-control" type="file" name="featured_image" id="featured_image" accept="image/*">
                            <div class="text-danger" id="error-featured_image"></div>
                        </div>
                    </div>

                    <div class="col-lg-12 mb-3">
                        <div class="form-group">
                            <label>Short Description / Summary</label>
                            <textarea class="form-control" name="short_description" id="short_description"
                                rows="2" placeholder="Brief summary shown on blog cards and top intro">{{ isset($update) ? $update->short_description : '' }}</textarea>
                            <div class="text-danger" id="error-short_description"></div>
                        </div>
                    </div>

                    <div class="col-lg-12 mb-3">
                        <div class="form-group">
                            <label>Description / Article Content <span class="text-danger">*</span></label>
                            <textarea class="form-control summernote" name="content" id="content"
                                rows="12"
                                placeholder="Write full article content...">{{ isset($update) ? $update->content : '' }}</textarea>
                            <div class="text-danger" id="error-content"></div>
                        </div>
                    </div>

                    <div class="col-lg-6 mb-3">
                        <div class="form-group">
                            <label>Meta Title (SEO)</label>
                            <input class="form-control" type="text" name="meta_title" id="meta_title"
                                value="{{ isset($update) ? $update->meta_title : '' }}"
                                placeholder="SEO page title">
                            <div class="text-danger" id="error-meta_title"></div>
                        </div>
                    </div>

                    <div class="col-lg-6 mb-3">
                        <div class="form-group">
                            <label>Meta Description (SEO)</label>
                            <input class="form-control" type="text" name="meta_description" id="meta_description"
                                value="{{ isset($update) ? $update->meta_description : '' }}"
                                placeholder="SEO meta description">
                            <div class="text-danger" id="error-meta_description"></div>
                        </div>
                    </div>

                    <div class="col-lg-12">
                        <div class="form-group text-center">
                            <button class="btn btn-success w-md" type="submit" id="submit">
                                <div class="spinner-border spinner-border-sm float-left mt-1"
                                     id="spinner" style="display:none" role="status">
                                    <span class="sr-only">Loading...</span>
                                </div>
                                {{ isset($update) ? 'Update' : 'Submit' }}
                            </button>
                            <a href="{{ route('superadmin.blogs.index') }}" class="btn btn-primary w-md">Back</a>
                        </div>
                    </div>

                </div>
            </form>
        </div>
    </div>

</div>
@endsection

@push('scripts')

<script type="text/javascript">
    $(function () {
      

      

        // Sync editor HTML into textarea before AJAX FormData submit
        $('#form').on('submit', function () {
            if ($('#content').data('summernote')) {
                $('#content').val($('#content').summernote('code'));
            }
        });

        formSubmit('{{ route('superadmin.blogs.save') }}', '{{ route('superadmin.blogs.index') }}', 'form');

        @if(!isset($update))
        var slugManual = false;
        $('#title').on('input', function () {
            if (!slugManual) {
                $('#slug').val($(this).val().toLowerCase().trim()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/\s+/g, '-')
                    .replace(/-+/g, '-'));
            }
        });
        $('#slug').on('input', function () {
            slugManual = $(this).val().length > 0;
        });
        @endif

        if (typeof select2NoSearch === 'function') {
            select2NoSearch('category', '-- Select Category --');
            select2NoSearch('status2', 'Status');
        }
    });
</script>
@endpush