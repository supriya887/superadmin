@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('superadmin.support.index') }}">Support</a>
                    <span>/</span>
                    <span>Edit Ticket</span>
                </p>
            </div>
            <h2>Edit Ticket</h2>
        </div>

        <div class="back">
            <a href="{{ route('superadmin.support.details', $ticket->id) }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <section class="common-form">
        <h3>Ticket Information</h3>

        <form action="{{ route('superadmin.support.update', $ticket->id) }}" method="POST" autocomplete="off">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div class="refund-info" style="color: #dc2626; margin-bottom: 16px;">
                    <ul style="margin: 0; padding-left: 18px;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="form-grid">
                <div class="form-group">
                    <label for="requester">Requester Name <span>*</span></label>
                    <input type="text" name="requester" id="requester"
                        class="form-control @error('requester') is-invalid @enderror"
                        value="{{ old('requester', $ticket->requester) }}" required>
                    @error('requester')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="email">Email Address <span>*</span></label>
                    <input type="email" name="email" id="email"
                        class="form-control @error('email') is-invalid @enderror"
                        value="{{ old('email', $ticket->email) }}" required>
                    @error('email')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="subject">Ticket Subject <span>*</span></label>
                    <input type="text" name="subject" id="subject"
                        class="form-control @error('subject') is-invalid @enderror"
                        value="{{ old('subject', $ticket->subject) }}" required>
                    @error('subject')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="tags">Tags (comma-separated)</label>
                    <input type="text" name="tags" id="tags"
                        class="form-control @error('tags') is-invalid @enderror"
                        value="{{ old('tags', $ticket->tags) }}">
                    @error('tags')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="priority">Priority <span>*</span></label>
                    <div class="priority-wrapper" style="position: relative;">
                        <select name="priority" id="priority" class="form-control" required style="display: block !important; width: 100% !important;">
                            <option value="Low" {{ ($ticket->priority == 'Low') ? 'selected' : '' }}>Low</option>
                            <option value="Medium" {{ ($ticket->priority == 'Medium') ? 'selected' : '' }}>Medium</option>
                            <option value="High" {{ ($ticket->priority == 'High') ? 'selected' : '' }}>High</option>
                            <option value="Urgent" {{ ($ticket->priority == 'Urgent') ? 'selected' : '' }}>Urgent</option>
                        </select>
                    </div>
                    @error('priority')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="status">Status <span>*</span></label>
                    <div class="status-wrapper" style="position: relative;">
                        <select name="status" id="status" class="form-control" required style="display: block !important; width: 100% !important;">
                            <option value="Pending" {{ ($ticket->status == 'Pending') ? 'selected' : '' }}>Pending</option>
                            <option value="In Progress" {{ ($ticket->status == 'In Progress') ? 'selected' : '' }}>In Progress</option>
                            <option value="Resolved" {{ ($ticket->status == 'Resolved') ? 'selected' : '' }}>Resolved</option>
                            <option value="Closed" {{ ($ticket->status == 'Closed') ? 'selected' : '' }}>Closed</option>
                        </select>
                    </div>
                    @error('status')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>

                @if(isset($ticket->partner_id) && $ticket->partner_id)
                    <div class="form-group">
                        <label>Partner</label>
                        <input type="text" class="form-control" value="{{ $ticket->partner->name ?? 'N/A' }}" disabled>
                        <small style="color: #64748b; font-size: 12px; margin-top: 4px; display: block;">Partner cannot be changed after ticket creation</small>
                    </div>
                @endif

                <div class="form-group refund-reason">
                    <label for="description">Description <span>*</span></label>
                    @php
                        $descriptionText = '';
                        if ($ticket->activities) {
                            $createdActivity = $ticket->activities->firstWhere('type', 'created');
                            if ($createdActivity && !empty($createdActivity->message)) {
                                $descriptionText = $createdActivity->message;
                            }
                        }
                    @endphp
                    <textarea name="description" id="description"
                        class="form-control @error('description') is-invalid @enderror"
                        rows="5" required>{{ old('description', $descriptionText) }}</textarea>
                    @error('description')
                        <div class="invalid-feedback" style="color: #dc2626; font-size: 12px; margin-top: 4px;">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="submit-wrap">
                <button type="submit" class="submit-btn">Update Ticket</button>
            </div>
        </form>
    </section>
@endsection

@push('scripts')
<script>
// Aggressive fix - runs continuously to keep dropdowns visible
(function() {
    function fixDropdowns() {
        var selects = document.querySelectorAll('select');
        selects.forEach(function(select) {
            // Skip if already fixed
            if (select.hasAttribute('data-fixed')) return;
            
            // Check if hidden by Select2
            if (select.classList.contains('select2-hidden-accessible') || 
                select.style.display === 'none' ||
                select.offsetParent === null) {
                
                // Restore the select
                select.classList.remove('select2-hidden-accessible');
                select.style.display = 'block';
                select.style.visibility = 'visible';
                select.style.opacity = '1';
                select.style.position = 'relative';
                select.style.zIndex = 'auto';
                
                // Remove any Select2 container
                var nextSibling = select.nextElementSibling;
                if (nextSibling && nextSibling.classList && nextSibling.classList.contains('select2-container')) {
                    nextSibling.remove();
                }
                
                // Mark as fixed
                select.setAttribute('data-fixed', 'true');
                console.log('Fixed dropdown:', select.id || select.name, 'Value:', select.value);
            }
        });
    }
    
    // Run immediately
    fixDropdowns();
    
    // Run after a short delay
    setTimeout(fixDropdowns, 100);
    setTimeout(fixDropdowns, 500);
    setTimeout(fixDropdowns, 1000);
    
    // Watch for DOM changes
    var observer = new MutationObserver(function(mutations) {
        fixDropdowns();
    });
    
    observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['class', 'style']
    });
    
    // Also run on window load
    window.addEventListener('load', function() {
        setTimeout(fixDropdowns, 100);
    });
})();
</script>
@endpush
