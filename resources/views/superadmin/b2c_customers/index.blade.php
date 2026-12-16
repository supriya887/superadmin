@extends('superadmin.layouts.app')

@section('content')
    <div class="page-header">
        <div class="">
            <div class="breadcrumb welcome-text">
                <p><a href="{{ route('superadmin.dashboard') }}">Dashboard</a> <span>/</span> <a href="{{ route('superadmin.b2c_customers.list') }}">B2C</a></p>
            </div>
            <h2>Customers</h2>
        </div>
        <a href="{{ route('superadmin.dashboard') }}" class="back-btn">
            <i data-lucide="arrow-left"></i>
            <span>Back</span>
        </a>
    </div>

    <!--========================== Summary Cards ===========================-->
    <div class="summary-section">
        <div class="summary-grid">

            <!-- Card 1 -->
            <div class="summary-card green">
                <div class="card-icon">
                    <i data-lucide="user-check"></i>
                </div>

                <p>Active Customer</p>
                <h3>{{ number_format((int) ($activeCustomersCount ?? 0)) }}</h3>
            </div>

            <!-- Card 2 -->
            <div class="summary-card red">
                <div class="card-icon">
                    <i data-lucide="user-x"></i>
                </div>

                <p>Inactive Customer</p>
                <h3>{{ number_format((int) ($inactiveCustomersCount ?? 0)) }}</h3>
            </div>

            <!-- Card 3 -->
            <div class="summary-card yellow">
                <div class="card-icon">
                    <i data-lucide="user-minus"></i>
                </div>

                <p>Closed Customer</p>
                <h3>{{ number_format((int) ($closedCustomersCount ?? 0)) }}</h3>
            </div>

            <!-- Card 4: Add New Customer Card -->
            <div class="summary-card partner-card">
                <a href="{{ url('superadmin/b2c-customers-add') }}">
                    <div class="partner-pattern"></div>

                    <div class="partner-icon">
                        <svg xmlns="http://www.w3.org/2000/svg"
                            width="28"
                            height="28"
                            viewBox="0 0 28 28"
                            fill="none">
                            <g clip-path="url(#clip0_764_21484)">
                                <path d="M11.813 3.99609C13.3202 3.99616 14.7864 4.48705 15.9897 5.39453C17.1932 6.3021 18.0685 7.57713 18.4829 9.02637C18.8973 10.4755 18.8283 12.0202 18.2866 13.4268C17.7449 14.8334 16.7594 16.0254 15.48 16.8223L14.5708 17.3887L15.5894 17.7217C17.7552 18.4307 19.7097 19.7573 21.2876 21.6338C21.3517 21.7101 21.3831 21.8089 21.3745 21.9082C21.3658 22.0074 21.3179 22.099 21.2417 22.1631C21.1654 22.2271 21.0665 22.2586 20.9673 22.25C20.8929 22.2435 20.8226 22.2149 20.7651 22.1689L20.7124 22.1172C18.4211 19.3887 15.2582 17.8751 11.813 17.875C8.4753 17.875 5.40235 19.2957 3.13037 21.8652L2.9126 22.1172C2.84856 22.1932 2.75673 22.2405 2.65771 22.249C2.55877 22.2575 2.46034 22.2269 2.38428 22.1631C2.3082 22.0991 2.26012 22.0072 2.25146 21.9082C2.24289 21.809 2.27433 21.71 2.33838 21.6338C3.91523 19.7572 5.87058 18.4308 8.03662 17.7217L9.0542 17.3887L8.14502 16.8223C6.86557 16.0254 5.8801 14.8334 5.33838 13.4268C4.79676 12.0203 4.72777 10.4755 5.14209 9.02637C5.55648 7.5772 6.43188 6.3021 7.63525 5.39453C8.83873 4.48696 10.3057 3.99609 11.813 3.99609ZM24.5005 11.875C24.5998 11.8751 24.6949 11.9152 24.7651 11.9854C24.8354 12.0556 24.8754 12.1507 24.8755 12.25V14.5H27.1255C27.2248 14.5001 27.3199 14.5402 27.3901 14.6104C27.4604 14.6806 27.5004 14.7757 27.5005 14.875C27.5005 14.9745 27.4605 15.0703 27.3901 15.1406C27.3199 15.2108 27.2248 15.2499 27.1255 15.25H24.8755V17.5C24.8755 17.5995 24.8355 17.6953 24.7651 17.7656C24.6949 17.8358 24.5998 17.8749 24.5005 17.875C24.401 17.875 24.3052 17.836 24.2349 17.7656C24.1646 17.6953 24.1255 17.5994 24.1255 17.5V15.25H21.8755C21.776 15.25 21.6802 15.211 21.6099 15.1406C21.5396 15.0703 21.5005 14.9744 21.5005 14.875C21.5006 14.7758 21.5397 14.6806 21.6099 14.6104C21.6802 14.54 21.776 14.5 21.8755 14.5H24.1255V12.25C24.1256 12.1508 24.1647 12.0556 24.2349 11.9854C24.3052 11.915 24.401 11.875 24.5005 11.875ZM13.02 4.86914C11.8198 4.63039 10.5754 4.75336 9.44482 5.22168C8.31443 5.68993 7.34831 6.48273 6.66846 7.5C5.98865 8.5174 5.62558 9.71389 5.62549 10.9375V10.9385C5.62738 12.5787 6.27916 14.1517 7.43896 15.3115C8.5988 16.4714 10.1718 17.1231 11.812 17.125H11.813C13.0367 17.1249 14.233 16.7628 15.2505 16.083C16.268 15.4031 17.0605 14.4363 17.5288 13.3057C17.9971 12.175 18.1201 10.9307 17.8813 9.73047C17.6426 8.53035 17.0532 7.42775 16.188 6.5625C15.3227 5.69725 14.2202 5.1079 13.02 4.86914Z"
                                    fill="#0355AC"
                                    stroke="#0355AC" />
                            </g>
                            <defs>
                                <clipPath id="clip0_764_21484">
                                    <rect width="28" height="28" fill="white" />
                                </clipPath>
                            </defs>
                        </svg>
                    </div>

                    <h3>Add New Customer</h3>
                    <p>
                        Add and manage customer accounts to grow
                        your business effortlessly
                    </p>
                </a>
            </div>

        </div>
    </div>

    <!--========================== Partners ===========================-->
    <section class="common-table-section">
        <div class="common-table-card">

            <div class="common-table-header">
                <div>
                    <h3>Customers</h3>
                    <p id="b2cCustomersShowingText">Showing 0 - 0 from <strong>{{ number_format((int) ($totalCustomersCount ?? 0)) }}</strong> Customers</p>
                </div>

                <div class="table-search">
                    <input type="text" id="partnerSearch" placeholder="Search Customers">
                    <i data-lucide="search"></i>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="table-filter-wrap" id="filterPanel">
                <div class="filter-grid">
                    <div class="filter-group">
                        <h6>Status :</h6>
                        <div class="filter-options" id="b2cCustomerStatusChips">
                            <button type="button" class="chip" data-value="1">Active</button>
                            <button type="button" class="chip" data-value="0">Inactive</button>
                            <button type="button" class="chip" data-value="2">Closed</button>
                        </div>
                    </div>

                    @if(($customerServiceChips ?? collect())->isNotEmpty())
                        <div class="filter-group">
                            <h6>Services :</h6>
                            <div class="filter-options" id="b2cCustomerServiceChips">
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
                        <path d="M0.75 0.75H10.75M2.75 4.25H8.75M4.25 7.75H7.25" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Filters</span>
                </button>
            </div>

            <!-- Table Start -->
            <div class="customer-history-table">
                <table id="customerUsersTable">
                    <thead>
                        <tr class="table-head">
                            <td>Customer Name</td>
                            <td>Contact Information</td>
                            <td class="amount">Plan</td>
                            <td class="amount">Status</td>
                            <td class="amount">Action</td>
                        </tr>
                    </thead>

                    <tbody class="table-body"></tbody>
                </table>

                <div class="table-pagination" id="b2cCustomersPagination"></div>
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

        if (typeof $ === 'undefined' || !$.fn.DataTable) {
            return;
        }

        var listTableUrl = @json(route('superadmin.b2c_customers.list_table'));
        var filters = {
            status: '',
            provider_id: ''
        };
        var searchTimer = null;

        function setChipGroupValue($group, value) {
            $group.find('.chip').removeClass('active');
            if (value !== '' && value !== null && value !== undefined) {
                $group.find('.chip[data-value="' + value + '"]').addClass('active');
            }
        }

        function renderPagination(pageInfo, tableInstance) {
            var $pager = $('#b2cCustomersPagination').empty();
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
                        tableInstance.page(page).draw('page');
                    });
                }
                $pager.append($a);
            }

            addBtn('<i data-lucide="chevron-left"></i>', Math.max(0, current - 1), false, current <= 0);

            var startPage = Math.max(0, current - 2);
            var endPage = Math.min(pages - 1, startPage + 4);
            startPage = Math.max(0, endPage - 4);

            for (var i = startPage; i <= endPage; i++) {
                addBtn(String(i + 1), i, i === current, false);
            }

            addBtn('<i data-lucide="chevron-right"></i>', Math.min(pages - 1, current + 1), false, current >= pages - 1);

            if (window.lucide) {
                lucide.createIcons();
            }
        }

        var customersTable = $('#customerUsersTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            ordering: false,
            searching: true,
            info: false,
            lengthChange: false,
            autoWidth: false,
            dom: 'rt',
            ajax: {
                url: listTableUrl,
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
                { data: 'action', className: 'actions', orderable: false, searchable: false }
            ],
            columnDefs: [
                { targets: '_all', defaultContent: '-' }
            ],
            createdRow: function (row) {
                $(row).addClass('customer-row table-row');
            },
            drawCallback: function () {
                var api = this.api();
                var pageInfo = api.page.info();
                $('#customerUsersTable tbody').addClass('table-body');

                var from = pageInfo.recordsDisplay === 0 ? 0 : pageInfo.start + 1;
                var to = Math.min(pageInfo.start + pageInfo.length, pageInfo.recordsDisplay);

                $('#b2cCustomersShowingText').html(
                    'Showing ' + from + ' - ' + to + ' from <strong>' + pageInfo.recordsDisplay + '</strong> Customers'
                );

                renderPagination(pageInfo, api);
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

        $('#partnerSearch').on('input keyup', function () {
            var val = this.value;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                customersTable.search(val).draw();
            }, 250);
        });

        $('#b2cCustomerStatusChips .chip').on('click', function () {
            var val = ($(this).data('value') ?? '').toString();
            var isActive = $(this).hasClass('active');
            if (isActive) {
                filters.status = '';
                setChipGroupValue($('#b2cCustomerStatusChips'), '');
            } else {
                filters.status = val;
                setChipGroupValue($('#b2cCustomerStatusChips'), val);
            }
            customersTable.page('first').ajax.reload(null, true);
        });

        $('#b2cCustomerServiceChips .chip').on('click', function () {
            var val = ($(this).data('value') || '').toString();
            var isActive = $(this).hasClass('active');
            if (isActive) {
                filters.provider_id = '';
                setChipGroupValue($('#b2cCustomerServiceChips'), '');
            } else {
                filters.provider_id = val;
                setChipGroupValue($('#b2cCustomerServiceChips'), val);
            }
            customersTable.page('first').ajax.reload(null, true);
        });
    });
</script>
@endpush
