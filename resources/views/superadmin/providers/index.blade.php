@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('superadmin.dashboard') }}">Dashboard</a><span>/</span> <span>Master</span></p>
            </div>
            <h2>Provider</h2>
        </div>
        <a href="{{ route('superadmin.providers.form') }}" class="add-credit-btn">
            <i data-lucide="plus"></i>
            Add New Provider
        </a>
    </div>

    <section class="provider-section">
        <div class="provider-grid">
            @foreach ($providers as $provider)
                @php
                    $viewPlanUrl =
                        $provider->has_variant == 'yes'
                            ? url('superadmin/providers-variants', $provider->id)
                            : url('superadmin/plans/' . $provider->id . '/0');

                    $editProviderUrl = url('superadmin/providers', $provider->id);

                    $logoFile = basename(str_replace('\\', '/', trim((string) ($provider->logo ?? ''))));
                    if ($logoFile !== '') {
                        $logoUrl = route('superadmin.providers.logo', ['filename' => $logoFile]);
                    } else {
                        $slug = strtolower(trim((string) ($provider->slug ?? '')));
                        $logoUrl = match (true) {
                            str_contains($slug, 'google') => asset('superadmin/images/new/google.png'),
                            str_contains($slug, 'microsoft') => asset('superadmin/images/new/microsoft-solutions.png'),
                            default => asset('superadmin/images/new/tizzy-mail.png'),
                        };
                    }

                    $statusRaw = $provider->status;
                    $isActive = in_array($statusRaw, [1, '1', 'active', 'Active', 'enabled', 'Enabled'], true);
                @endphp

                <div class="provider-card" data-provider-id="{{ $provider->id }}">
                    <span class="provider-status {{ $isActive ? '' : 'inactive' }}">
                        {{ $isActive ? 'Active' : 'Inactive' }}
                    </span>

                    <div class="provider-logo">
                        <img src="{{ $logoUrl }}" alt="{{ $provider->name }}">
                    </div>

                    <h3>{{ $provider->name }}</h3>

                    <p>
                        {{ \Illuminate\Support\Str::limit((string) ($provider->description ?? '-'), 90) }}
                    </p>

                    <div class="provider-actions">
                        <a href="{{ $editProviderUrl }}" class="edit-provider-btn">
                            Edit Provider
                        </a>

                        <a href="{{ $viewPlanUrl }}" class="view-plan-btn">
                            View Plan
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endsection
