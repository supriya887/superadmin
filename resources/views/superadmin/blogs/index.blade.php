@extends('superadmin.layouts.app')

@section('content')
<style>
    .mobile-plan-badge {
        position: absolute;
        right: 44%;
        z-index: 6;
        height: 24px;
        border-radius: 24px;
        padding: 0 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 600;
        color: #fff;
        background: #0b56b6;
    }
</style>

<div class="providers-page mt-4">
    <div class="card providers-card">
        <div class="card-header providers-card__header">
            <h3 class="providers-card__title mb-0">{{ $pageTitle }}</h3>
            <a href="{{ route('superadmin.blogs.form') }}" class="btn btn-primary providers-card__add-btn">
                Add New Blog
            </a>
        </div>
    </div>

    <div class="row g-3 providers-grid mt-1">
        @forelse ($blogs as $blog)
            <div class="col-12 col-sm-6 col-lg-4" id="blog-card-{{ $blog->id }}">
                <div class="provider-card" data-blog-id="{{ $blog->id }}"
                    onclick="window.location.href='{{ route('superadmin.blogs.edit', $blog->id) }}'">
                    
                    <div class="action-dropdown dropdown" onclick="event.stopPropagation();">
                        <button class="btn dropdown-toggle" type="button"
                            id="dropdownMenuButton{{ $blog->id }}" data-bs-toggle="dropdown"
                            aria-expanded="false">
                            <i class="ti ti-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end"
                            aria-labelledby="dropdownMenuButton{{ $blog->id }}">
                            <li>
                                <a class="dropdown-item" href="{{ route('superadmin.blogs.edit', $blog->id) }}">
                                    Edit Blog
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item text-danger" href="javascript:void(0);"
                                    onclick="deleteBlog({{ $blog->id }})">
                                    Delete Blog
                                </a>
                            </li>
                        </ul>
                    </div>

                    @if(!empty($blog->featured_image))
                        <img src="{{ asset('storage/' . $blog->featured_image) }}"
                             alt="{{ $blog->title }}"
                             style="max-height: 120px; object-fit: cover; border-radius: 6px;">
                    @endif

                    <h3 class="mt-2">{{ \Illuminate\Support\Str::limit($blog->title, 55) }}</h3>

                    @if($blog->category)
                        <span class="badge bg-light text-dark border mt-1">{{ strtoupper($blog->category) }}</span>
                    @endif

                    @php
                        $isActive = in_array($blog->status, [1, '1', 'active', 'Active'], true);
                    @endphp

                    <p class="provider-card__description text-muted mb-0 mt-3">
                        {{ \Illuminate\Support\Str::limit((string) ($blog->short_description ?? strip_tags($blog->content)), 90) }}
                    </p>

                    <div class="mt-3">
                        <span class="mobile-plan-badge" style="background: {{ $isActive ? '#0b56b6' : '#6c757d' }};">
                            {{ $isActive ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center text-muted py-5">
                        No blogs found. Click <strong>Add New Blog</strong> to create your first article.
                    </div>
                </div>
            </div>
        @endforelse
    </div>
</div>

<div class="loading-overlay" id="loadingOverlay">
    <div class="spinner"></div>
</div>
@endsection

@push('scripts')
<script>
    function deleteBlog(id) {
        if (!confirm('Are you sure you want to delete this blog?')) return;

        $.ajax({
            url: "{{ url('superadmin/blogs') }}/" + id,
            type: 'DELETE',
            data: { _token: '{{ csrf_token() }}' },
            success: function (res) {
                if (res.status) {
                    $('#blog-card-' + id).fadeOut(300, function () { $(this).remove(); });
                }
            },
            error: function () {
                alert('Failed to delete blog.');
            }
        });
    }
</script>
@endpush