@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
    @include('superadmin.crm.crmsetting.partials.sidebar')

    <script>
        function openAddModal() {}
        function closeAddModal() {}
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>
</main>
@endsection
