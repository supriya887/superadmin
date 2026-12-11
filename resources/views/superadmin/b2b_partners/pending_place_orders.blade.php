@extends('superadmin.layouts.app')

@section('content')
<div class="container-fluid mt-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h3 class="mb-0">{{ $title }}</h3>
            <div class="text-muted small">Partner #{{ $partner->id }} · {{ $partner->email }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('superadmin.b2b_partners.credit_history', $partner->id) }}" class="btn btn-outline-secondary btn-sm">Back to credit management</a>
            <a href="{{ url('superadmin/b2b-partners-list') }}" class="btn btn-outline-secondary btn-sm">Back to partners</a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Orders to place / not completed</strong>
            <span class="text-muted small">{{ ($pendingPlaceOrders ?? collect())->count() }} record(s)</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 align-middle w-100" id="pendingPlaceOrdersTable">
                    <thead class="table-light">
                        <tr>
                            <th>Ref</th>
                            <th>Customer</th>
                            <th>Domain</th>
                            <th>Plan</th>
                            <th>Type</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end">Credit Used</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingPlaceOrders ?? [] as $row)
                            @php
                                $statusVal = strtolower(trim((string) ($row['status'] ?? '')));
                                $statusLabel = match ($statusVal) {
                                    'draft' => 'Draft',
                                    'pending', 'pending_place' => 'Pending place',
                                    'processing' => 'Processing',
                                    'unpaid', 'due' => 'Unpaid',
                                    'not_placed' => 'Not placed',
                                    default => ucfirst(str_replace('_', ' ', $statusVal ?: '—')),
                                };
                                $statusCls = match ($statusVal) {
                                    'draft', 'not_placed' => 'bg-secondary',
                                    'pending', 'pending_place', 'unpaid', 'due' => 'bg-warning text-dark',
                                    'processing' => 'bg-info text-dark',
                                    default => 'bg-secondary',
                                };
                                $amount = (float) ($row['amount'] ?? 0);
                                $creditUsed = (float) ($row['credit_used'] ?? 0);
                                $dateTs = !empty($row['date']) ? \Carbon\Carbon::parse($row['date'])->timestamp : 0;
                            @endphp
                            <tr>
                                <td class="text-nowrap">{{ $row['ref'] ?? '—' }}</td>
                                <td>{{ $row['customer_name'] ?? '—' }}</td>
                                <td class="text-truncate" style="max-width: 12rem;" title="{{ $row['domain_name'] ?? '' }}">{{ $row['domain_name'] ?? '—' }}</td>
                                <td>{{ $row['plan_name'] ?? '—' }}</td>
                                <td class="text-capitalize">{{ str_replace('_', ' ', (string) ($row['type'] ?? '—')) }}</td>
                                <td class="text-end text-nowrap" data-order="{{ $amount }}">₹{{ number_format($amount, 2) }}</td>
                                <td class="text-end text-nowrap" data-order="{{ $creditUsed }}">₹{{ number_format($creditUsed, 2) }}</td>
                                <td data-order="{{ $statusLabel }}"><span class="badge {{ $statusCls }}">{{ $statusLabel }}</span></td>
                                <td class="text-nowrap" data-order="{{ $dateTs }}">
                                    {{ $dateTs > 0 ? \Carbon\Carbon::parse($row['date'])->format('d M Y, H:i') : '—' }}
                                </td>
                                <td class="text-nowrap">
                                    @if(!empty($row['details_url']) && ($row['source'] ?? '') === 'order')
                                        <a href="{{ $row['details_url'] }}" class="btn btn-sm btn-outline-primary">View order</a>
                                    @else
                                        <span class="text-muted small">Cart only</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        if (typeof $ === 'undefined' || !$.fn.DataTable) {
            return;
        }

        $('#pendingPlaceOrdersTable').DataTable({
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            ordering: true,
            searching: true,
            order: [[8, 'desc']],
            autoWidth: false,
            language: {
                emptyTable: 'No draft or incomplete orders found.',
                zeroRecords: 'No matching records found.'
            },
            columnDefs: [
                { targets: 5, className: 'text-end text-nowrap' },
                { targets: 6, className: 'text-end text-nowrap' },
                { targets: 9, orderable: false, searchable: false }
            ]
        });
    })();
</script>
@endpush
