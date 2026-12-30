@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <span>Master</span>
                    <span>/</span>
                    <a href="{{ route('superadmin.providers.index') }}">Provider</a>
                    @if($provider->has_variant == 'yes')
                        <span>/</span>
                        <a href="{{ url('superadmin/providers-variants/' . $provider_id) }}">{{ $provider->name }} Variants</a>
                    @endif
                </p>
            </div>

            <h2>{{ $provider->name }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/plans/add-plan/' . $provider_id . '/' . $variant_id) . '?source=provider' }}" class="add-credit-btn">
                <i data-lucide="plus"></i>
                Add Plan
            </a>

            @if($provider->has_variant == 'no')
                <a href="{{ route('superadmin.providers.index') }}" class="back-btn">
                    <i data-lucide="arrow-left"></i>
                    Back
                </a>
            @else
                <a href="{{ url('superadmin/providers-variants/' . $provider_id) }}" class="back-btn">
                    <i data-lucide="arrow-left"></i>
                    Back
                </a>
            @endif
        </div>
    </div>

    <!--========================
        Plan Details
    =========================-->
    <section class="plan-section">

        <div class="plan-heading">
            <h2>{{ $provider->name }}</h2>
            <h3>
                @if(isset($variant) && $variant)
                    {{ $variant->name }}
                @else
                    {{ $pageTitle }}
                @endif
            </h3>
            @if(!empty($variant->description ?? $provider->description))
                <p>{{ $variant->description ?? $provider->description }}</p>
            @endif
            <span id="plans-time-updated-badge" class="badge approved" style="display:none;">
                Order updated: <span id="plans-time-updated"></span>
            </span>
        </div>

        @if(empty($plans) || $plans->isEmpty())
            <div class="common-table-card text-center">
                <p class="mb-0">No plans found for this variant.</p>
            </div>
        @else
            <div class="plan-grid" id="plans-sortable">
                @foreach($plans as $plan)
                    @php
                        $priceVal = (float) ($plan->price ?? 0);
                        $formattedPrice = fmod($priceVal, 1.0) == 0.0
                            ? number_format($priceVal, 0)
                            : number_format($priceVal, 2);
                        $infoText = (($plan->billing_cycle ?? '') === 'monthly')
                            ? 'Per User / Per Month'
                            : 'Per User / Per Year';
                        $isHighlighted = (($plan->limited_offer ?? '') === 'yes');
                    @endphp

                    <div class="plan-card plan-card-item {{ $isHighlighted ? 'active-plan' : '' }}" data-id="{{ $plan->id }}">
                        <div class="plan-card-header">
                            <h3>{{ $plan->name }}</h3>
                        </div>

                        <div class="plan-card-body">
                            <div class="plan-price">
                                <strong>₹ {{ $formattedPrice }}</strong>
                                <span>{{ $infoText }}</span>
                                <small>GST 18% Additional</small>
                            </div>

                            <a href="{{ url('superadmin/plans/edit-plan/' . $provider_id . '/' . $variant_id . '/' . $plan->id) . '?source=provider' }}"
                               class="plan-edit-btn">
                                Edit
                            </a>

                            <ul class="plan-features">
                                @if(!empty($plan->features))
                                    @foreach(explode('|', $plan->features) as $feature)
                                        @php $feature = trim($feature); @endphp
                                        @if($feature !== '')
                                            <li>{{ $feature }}</li>
                                        @endif
                                    @endforeach
                                @else
                                    <li>No features listed.</li>
                                @endif
                            </ul>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

    </section>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
<script>
    function showPlansTimeUpdated() {
        var now = new Date();
        var hh = String(now.getHours()).padStart(2, '0');
        var mm = String(now.getMinutes()).padStart(2, '0');
        var ss = String(now.getSeconds()).padStart(2, '0');
        $('#plans-time-updated').text(hh + ':' + mm + ':' + ss);
        $('#plans-time-updated-badge').fadeIn().delay(3500).fadeOut();
    }

    $(document).ready(function() {
        $('.delete-plan').on('click', function () {
            var btn = $(this);
            var planId = btn.data('id');

            alertify.confirm('Confirm Deletion', 'Are you sure you want to delete this plan?',
                function() {
                    $.ajax({
                        url: '{{ url('superadmin/plans/delete-plan/'.$provider_id.'/'.$variant_id) }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            id: planId
                        },
                        dataType: 'json',
                        success: function (response) {
                            if (response.success) {
                                alertify.success('Plan deleted successfully.');
                                location.reload();
                            } else {
                                alertify.error('Error deleting plan.');
                            }
                        },
                        error: function () {
                            alertify.error('An error occurred.');
                        }
                    });
                },
                function() {}
            ).set('labels', {ok: 'Yes', cancel: 'No'});
        });

        var plansSortable = document.getElementById('plans-sortable');
        if (plansSortable && typeof Sortable !== 'undefined') {
            new Sortable(plansSortable, {
                animation: 200,
                draggable: '.plan-card-item',
                onEnd: function () {
                    var planIds = [];
                    $('#plans-sortable .plan-card-item').each(function () {
                        planIds.push($(this).data('id'));
                    });
                    $.ajax({
                        url: '{{ url('superadmin/plans/update-order') }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            plans: planIds
                        },
                        dataType: 'json',
                        success: function (response) {
                            if (response.success) {
                                alertify.success('Plan order updated!');
                                showPlansTimeUpdated();
                            } else {
                                alertify.error('Failed to update order.');
                            }
                        },
                        error: function () {
                            alertify.error('Error updating order.');
                        }
                    });
                }
            });
        }
    });
</script>
@endpush
