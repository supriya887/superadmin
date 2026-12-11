@extends('superadmin.layouts.app')

@section('content')
@php
    $partnerDisplayName = format_display_name($partner->name ?? '', 'Partner');
    $companyDisplayName = format_display_name($partner->company_name ?? '', $partnerDisplayName);
    $partnerInitial = strtoupper(substr(trim((string) $companyDisplayName), 0, 1)) ?: 'P';
@endphp

<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.list') }}">B2B</a>
                <span>/</span>
                <a href="{{ route('superadmin.b2b_partners.list') }}">Partners</a>
            </p>
        </div>
        <h2>Customer of Partners</h2>
    </div>
    <a href="{{ route('superadmin.b2b_partners.list') }}" class="back-btn">
        <i data-lucide="arrow-left"></i>
        <span>Back</span>
    </a>
</div>

<!-- Partner Top Strip -->
<div class="customer-partner">
    <div class="customer">
        <div class="avatar purple">{{ $partnerInitial }}</div>

        <div class="partner-info">
            <div class="partner-head">
                <h5>{{ $companyDisplayName }}</h5>
                <span class="admin-badge">{{ ucfirst((string) ($partner->status ?? 'Partner')) }}</span>
            </div>

            <div class="partner-meta">
                <span class="partner-id">Partner ID : #{{ $partner->id }}</span>
                <span class="partner-user">
                    <i data-lucide="user"></i>
                    {{ $partnerDisplayName }}
                </span>
            </div>
        </div>
    </div>

    <div class="partner-contact">
        <div class="contact-item">
            <label>Email</label>
            <p>{{ $partner->email ?? '—' }}</p>
        </div>

        <div class="contact-item">
            <label>Contact No.</label>
            <p>{{ $partner->mobile ?? '—' }}</p>
        </div>
    </div>
</div>

<!--==========================
    Summary Cards
===========================-->
<div class="summary-section">
    <div class="summary-grid">

        <!-- Card 1 -->
        <div class="summary-card green">
            <span class="card-badge down">
                <i data-lucide="chevron-down" class="arrow"></i> 3.28%
            </span>

            <div class="card-icon">
                <i data-lucide="user-check"></i>
            </div>

            <p>Active Customers</p>
            <h3>{{ $activeCustomersCount ?? '0' }}</h3>
        </div>

        <!-- Card 2 -->
        <div class="summary-card red">
            <span class="card-badge down">
                <i data-lucide="chevron-down" class="arrow"></i> 3.28%
            </span>

            <div class="card-icon">
                <i data-lucide="user-x"></i>
            </div>

            <p>Inactive Customers</p>
            <h3>{{ $inactiveCustomersCount ?? '0' }}</h3>
        </div>

        <!-- Card 3 -->
        <div class="summary-card yellow">
            <span class="card-badge up">
                <i data-lucide="chevron-up"></i> 24%
            </span>

            <div class="card-icon">
                <i data-lucide="user-minus"></i>
            </div>

            <p>Total Customers</p>
            <h3>{{ $totalCustomersCount ?? '0' }}</h3>
        </div>

        <!-- Card 4: Add New Customer Card -->
        <div class="summary-card partner-card">
            <a href="{{ ($partner->status ?? '') === 'approved' ? route('superadmin.b2b_partners.customers.add', ['partner_id' => $encryptedPartnerId]) : 'javascript:void(0)' }}">
                <div class="partner-pattern"></div>

                <div class="partner-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 28 28" fill="none">
                        <g clip-path="url(#clip0_764_21484)">
                            <path d="M11.813 3.99609C13.3202 3.99616 14.7864 4.48705 15.9897 5.39453C17.1932 6.3021 18.0685 7.57713 18.4829 9.02637C18.8973 10.4755 18.8283 12.0202 18.2866 13.4268C17.7449 14.8334 16.7594 16.0254 15.48 16.8223L14.5708 17.3887L15.5894 17.7217C17.7552 18.4307 19.7097 19.7573 21.2876 21.6338C21.3517 21.7101 21.3831 21.8089 21.3745 21.9082C21.3658 22.0074 21.3179 22.099 21.2417 22.1631C21.1654 22.2271 21.0665 22.2586 20.9673 22.25C20.8929 22.2435 20.8226 22.2149 20.7651 22.1689L20.7124 22.1172C18.4211 19.3887 15.2582 17.8751 11.813 17.875C8.4753 17.875 5.40235 19.2957 3.13037 21.8652L2.9126 22.1172C2.84856 22.1932 2.75673 22.2405 2.65771 22.249C2.55877 22.2575 2.46034 22.2269 2.38428 22.1631C2.3082 22.0991 2.26012 22.0072 2.25146 21.9082C2.24289 21.809 2.27433 21.71 2.33838 21.6338C3.91523 19.7572 5.87058 18.4308 8.03662 17.7217L9.0542 17.3887L8.14502 16.8223C6.86557 16.0254 5.8801 14.8334 5.33838 13.4268C4.79676 12.0203 4.72777 10.4755 5.14209 9.02637C5.55648 7.5772 6.43188 6.3021 7.63525 5.39453C8.83873 4.48696 10.3057 3.99609 11.813 3.99609ZM24.5005 11.875C24.5998 11.8751 24.6949 11.9152 24.7651 11.9854C24.8354 12.0556 24.8754 12.1507 24.8755 12.25V14.5H27.1255C27.2248 14.5001 27.3199 14.5402 27.3901 14.6104C27.4604 14.6806 27.5004 14.7757 27.5005 14.875C27.5005 14.9745 27.4605 15.0703 27.3901 15.1406C27.3199 15.2108 27.2248 15.2499 27.1255 15.25H24.8755V17.5C24.8755 17.5995 24.8355 17.6953 24.7651 17.7656C24.6949 17.8358 24.5998 17.8749 24.5005 17.875C24.401 17.875 24.3052 17.836 24.2349 17.7656C24.1646 17.6953 24.1255 17.5994 24.1255 17.5V15.25H21.8755C21.776 15.25 21.6802 15.211 21.6099 15.1406C21.5396 15.0703 21.5005 14.9744 21.5005 14.875C21.5006 14.7758 21.5397 14.6806 21.6099 14.6104C21.6802 14.54 21.776 14.5 21.8755 14.5H24.1255V12.25C24.1256 12.1508 24.1647 12.0556 24.2349 11.9854C24.3052 11.915 24.401 11.875 24.5005 11.875ZM13.02 4.86914C11.8198 4.63039 10.5754 4.75336 9.44482 5.22168C8.31443 5.68993 7.34831 6.48273 6.66846 7.5C5.98865 8.5174 5.62558 9.71389 5.62549 10.9375V10.9385C5.62738 12.5787 6.27916 14.1517 7.43896 15.3115C8.5988 16.4714 10.1718 17.1231 11.812 17.125H11.813C13.0367 17.1249 14.233 16.7628 15.2505 16.083C16.268 15.4031 17.0605 14.4363 17.5288 13.3057C17.9971 12.175 18.1201 10.9307 17.8813 9.73047C17.6426 8.53035 17.0532 7.42775 16.188 6.5625C15.3227 5.69725 14.2202 5.1079 13.02 4.86914Z" fill="#0355AC" stroke="#0355AC"/>
                        </g>
                        <defs>
                            <clipPath id="clip0_764_21484">
                                <rect width="28" height="28" fill="white"/>
                            </clipPath>
                        </defs>
                    </svg>
                </div>

                <h3>Add New Customer</h3>
                <p>Add and manage customer accounts to grow your business effortlessly</p>
            </a>
        </div>

    </div>
</div>

<!--==========================
    Customers Table Section
===========================-->
<section class="common-table-section">
    <div class="common-table-card">
        <div class="common-table-header">
            <div>
                <h3>Customers</h3>
                <p id="partnerCustomersShowingText">Showing 0 - 0 from <strong>{{ (int) ($totalCustomersCount ?? 0) }}</strong> Customers</p>
            </div>
            @if(($partner->status ?? '') === 'approved')
                <a href="{{ route('superadmin.b2b_partners.customers.add', ['partner_id' => $encryptedPartnerId]) }}" class="view-all">Add Customer</a>
            @endif
        </div>

        <!-- Filter Panel -->
        <div class="table-filter-wrap" id="filterPanel">
            <div class="filter-grid" id="partnerCustomerFilters">
                @if(!empty($customerStatusChips))
                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="partnerCustomerStatusChips">
                            @foreach($customerStatusChips as $chip)
                                <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(($customerServiceChips ?? collect())->isNotEmpty())
                    <div class="filter-group">
                        <h6>Services :</h6>
                        <div class="filter-options" id="partnerCustomerServiceChips">
                            @foreach($customerServiceChips as $chip)
                                <button type="button" class="chip" data-value="{{ $chip['value'] }}">{{ $chip['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Same Filter Button -->
        <div class="table-filter">
            <div class="border-line"></div>
            <button type="button" class="filter-btn" id="toggleFilter">
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="9" viewBox="0 0 12 9" fill="none">
                    <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                <span>Filters</span>
            </button>
        </div>

        <!-- Table Start -->
        <div class="customer-history-table">
            <table id="partnerCustomersTable">
                <thead>
                    <tr class="table-head">
                        <td>Customer Name</td>
                        <td>Contact Information</td>
                        <td class="amount">Plan</td>
                        <td class="amount">Status</td>
                        <td class="amount">Add Date</td>
                    </tr>
                </thead>
                <tbody class="table-body"></tbody>
            </table>

            <div class="table-pagination" id="partnerCustomersPagination"></div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function () {
        if (window.lucide) {
            lucide.createIcons();
        }

        var toggleFilterBtn = document.getElementById('toggleFilter');
        var filterPanel = document.getElementById('filterPanel');
        if (toggleFilterBtn && filterPanel && !toggleFilterBtn.dataset.bound) {
            toggleFilterBtn.dataset.bound = '1';
            toggleFilterBtn.addEventListener('click', function () {
                filterPanel.classList.toggle('active');
            });
        }

        if (typeof $ === 'undefined' || !$.fn.DataTable) {
            return;
        }

        var customersListTableUrl = @json(route('superadmin.b2b_partners.customers.list_table', ['partner_id' => $encryptedPartnerId]));
        var filters = {
            status: '',
            provider_id: ''
        };

        function setChipGroupValue($group, value) {
            $group.find('.chip').removeClass('active');
            if (value !== '' && value !== null && value !== undefined) {
                $group.find('.chip[data-value="' + value + '"]').addClass('active');
            }
        }

        function renderCustomersPagination(pageInfo) {
            var $pager = $('#partnerCustomersPagination').empty();
            if (!pageInfo || pageInfo.pages <= 1) {
                return;
            }

            var current = pageInfo.page;
            var pages = pageInfo.pages;

            function addBtn(label, page, active, disabled) {
                var $a = $('<a href="#" class="page-btn"></a>');
                if (typeof label === 'string' && label.indexOf('<') === 0) {
                    $a.html(label);
                } else {
                    $a.text(label);
                }
                if (active) $a.addClass('active');
                if (disabled) {
                    $a.addClass('disabled').css('pointer-events', 'none');
                } else {
                    $a.on('click', function (e) {
                        e.preventDefault();
                        customersTable.page(page).draw('page');
                    });
                }
                $pager.append($a);
            }

            addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);
            for (var i = 0; i < pages; i++) {
                if (pages > 7 && Math.abs(i - current) > 2 && i !== 0 && i !== pages - 1) {
                    if (i === 1 || i === pages - 2) {
                        $pager.append('<span class="page-btn disabled">…</span>');
                    }
                    continue;
                }
                addBtn(String(i + 1), i, i === current, false);
            }
            addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);
        }

        var customersTable = $('#partnerCustomersTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            ordering: false,
            searching: false,
            info: false,
            lengthChange: false,
            autoWidth: false,
            dom: 'rt',
            ajax: {
                url: customersListTableUrl,
                type: 'POST',
                data: function (d) {
                    d._token = $('meta[name="csrf-token"]').attr('content');
                    d.filter_status = filters.status || '';
                    d.provider_id = filters.provider_id || '';
                }
            },
            columns: [
                { data: 'customer_html', className: 'customer' },
                { data: 'contact_html', className: 'balo-text' },
                { data: 'plan_icons_html', className: 'plan-icons' },
                { data: 'status', className: 'status-col' },
                { data: 'created_at_html', className: 'date-added balo-text' }
            ],
            columnDefs: [
                { targets: '_all', defaultContent: '-' }
            ],
            createdRow: function (row, data) {
                var viewUrl = (data && data.view_url) || '';
                $(row)
                    .addClass('customer-row table-row')
                    .attr('data-view-url', viewUrl);
            },
            drawCallback: function () {
                var api = this.api();
                var pageInfo = api.page.info();
                var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                var to = pageInfo.start + pageInfo.length;
                if (to > pageInfo.recordsDisplay) {
                    to = pageInfo.recordsDisplay;
                }
                $('#partnerCustomersShowingText').html(
                    'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Customers'
                );
                renderCustomersPagination(pageInfo);
                if (window.lucide) {
                    lucide.createIcons();
                }
            },
            language: {
                emptyTable: 'No customers found',
                zeroRecords: 'No matching customers',
                processing: 'Loading customers...'
            }
        });

        $('#partnerCustomerStatusChips .chip').on('click', function () {
            var val = ($(this).data('value') ?? '').toString();
            var isActive = $(this).hasClass('active');
            if (isActive) {
                filters.status = '';
                setChipGroupValue($('#partnerCustomerStatusChips'), '');
            } else {
                filters.status = val;
                setChipGroupValue($('#partnerCustomerStatusChips'), val);
            }
            customersTable.page('first').ajax.reload(null, true);
        });

        $('#partnerCustomerServiceChips .chip').on('click', function () {
            var val = ($(this).data('value') || '').toString();
            var isActive = $(this).hasClass('active');
            if (isActive) {
                filters.provider_id = '';
                setChipGroupValue($('#partnerCustomerServiceChips'), '');
            } else {
                filters.provider_id = val;
                setChipGroupValue($('#partnerCustomerServiceChips'), val);
            }
            customersTable.page('first').ajax.reload(null, true);
        });
    });
</script>
@endpush