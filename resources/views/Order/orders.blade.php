@extends('layouts.app')
@push('styles')
<link href="{{ asset('assets/libs/select2/css/select2.min.css') }}" rel="stylesheet" type="text/css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/viewerjs/1.11.3/viewer.min.css" />
<style>
    .viewer-backdrop { background-color: rgba(24, 15, 24, 0.72) !important; }
</style>
@endpush
@section('title', 'Order Management | Vanthara')
@section('page_title', 'Orders')
@section('topbar_kicker', 'Commerce')
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <x-admin.page-header
                eyebrow="Commerce · Fulfillment"
                title="Order Management"
                subtitle="Filter customer orders, verify payment status, and inspect fulfillment progress."
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                    ['label' => 'Orders'],
                ]">
                <x-slot:actions>
                    <a href="{{ route('orders.today_deliveries') }}" class="btn btn-light">
                        <i class="bx bx-car me-1" aria-hidden="true"></i> Today's deliveries
                    </a>
                </x-slot:actions>
            </x-admin.page-header>

            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <x-admin.stat-card label="Today's Orders" :value="number_format($today_order_count)" icon="bx bx-shopping-bag" tone="burgundy" />
                </div>
                <div class="col-12 col-md-4">
                    <x-admin.stat-card label="Today's Order Amount" :value="'₹' . number_format($today_order_total, 2)" icon="bx bx-rupee" tone="gold" />
                </div>
                <div class="col-12 col-md-4">
                    <x-admin.stat-card label="Today Delivered Orders" :value="number_format($today_delivered_count)" icon="bx bx-check-circle" tone="sage" />
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4 col-lg-3">
                            <label for="statusFilter" class="form-label">Order Status</label>
                            <select name="search_status" id="statusFilter" class="form-select select2">
                                <option value="">All Orders</option>
                                <option value="ordered" {{ ($search_status ?? '') == 'ordered' ? 'selected' : '' }}>Ordered</option>
                                <option value="rejected" {{ ($search_status ?? '') == 'rejected' ? 'selected' : '' }}>Rejected</option>
                                <option value="confirmed" {{ ($search_status ?? '') == 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                                <option value="processing" {{ ($search_status ?? '') == 'processing' ? 'selected' : '' }}>Processing</option>
                                <option value="despatched" {{ ($search_status ?? '') == 'despatched' ? 'selected' : '' }}>Despatched</option>
                                <option value="ontransist" {{ ($search_status ?? '') == 'ontransist' ? 'selected' : '' }}>On-Transit</option>
                                <option value="delivered" {{ ($search_status ?? '') == 'delivered' ? 'selected' : '' }}>Delivered</option>
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label for="dateFrom" class="form-label">From Date</label>
                            <input type="date" id="dateFrom" class="form-control" value="{{ $date_from ?? '' }}" max="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label for="dateTo" class="form-label">To Date</label>
                            <input type="date" id="dateTo" class="form-control" value="{{ $date_to ?? '' }}" max="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-12 col-lg-5 d-flex gap-2">
                            <button type="button" id="filterBtn" class="btn btn-primary waves-effect waves-light">
                                <i class="bx bx-filter-alt me-1" aria-hidden="true"></i> Filter
                            </button>
                            <button type="button" id="resetBtn" class="btn btn-light waves-effect waves-light">
                                <i class="bx bx-reset me-1" aria-hidden="true"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- end page title -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <table id="" class="table table-bordered rounded dt-responsive w-100 data-tables">
                                <thead>
                                    <tr class="text-center">
                                        <th class="text-start" style="width: 5%">#</th>
                                        <th class="text-start" style="width: 10%">Order ID</th>
                                        <th class="text-start" style="width: 8%">Order Ref.</th>
                                        <th class="text-start" style="width: 10%">Date and Time</th>
                                        <th class="text-start" style="width: 13%">Customer Name</th>
                                        <th class="text-start" style="width: 8%">Delivery Location</th>
                                        <th class="text-start" style="width: 10%">Contact</th>
                                        <th class="text-start" style="width: 8%">Total Amount</th>
                                        <th class="text-start" style="width: 8%">Payment Status</th>
                                        <th class="text-start" style="width: 9%">Order Status</th>
                                        <th class="text-start" style="width: 15%">Action</th>
                                    </tr>
                                </thead>
                                <tbody>

                                </tbody>
                            </table>
                        </div>
                    </div>
                </div> <!-- end col -->
            </div> <!-- end row -->

        </div> <!-- container-fluid -->
    </div>
    <!-- End Page-content -->


    {{-- <x-assignDeliveryAgent-modal :deliveryAgents="$delivery_agents" /> --}}
    <x-change-order-status-component :delivery_agents="$delivery_agents" />
    <x-footer />
</div>
@endsection

@push('page-scripts')
<script src="{{ asset('assets/libs/select2/js/select2.min.js') }}"></script>
<script>
    $(document).ready(function() {
        // Initialize Select2
        $('.select2').select2();

        let table = $('.data-tables').DataTable({
            processing: true,
            serverSide: true,
            order: [
                [3, 'desc']
            ], // sort by date column
            ajax: {
                url: "{{ route('orders.index') }}",
                data: function(d) {
                    // Send the status filter to the server
                    d.status_filter = $('#statusFilter').val();
                    d.date_from = $('#dateFrom').val();
                    d.date_to = $('#dateTo').val();
                }
            },
            columns: [{
                    data: 'DT_RowIndex',
                    name: 'DT_RowIndex',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'order_id',
                    name: 'orders.order_id'
                },
                {
                    data: 'ref_order',
                    name: 'ref_order',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'date',
                    name: 'orders.created_at'
                },
                {
                    data: 'customer_name',
                    name: 'customers.first_name'
                },
                {
                    data: 'delivery_loc',
                    name: 'customers.delivery_loc',
                    searchable: false
                },
                {
                    data: 'customer_contact',
                    name: 'customers.phone'
                },
                {
                    data: 'total_amount',
                    name: 'orders.total_amount',
                    render: function(data, type, row) {
                        return '₹ ' + parseFloat(data).toFixed(2);
                    }
                },
                {
                    data: 'payment_status',
                    name: 'orders.payment_status'
                },
                {
                    data: 'order_status',
                    name: 'orders.order_status',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false
                }
            ]
        });

        // Filter button click
        $('#filterBtn').on('click', function() {
            table.draw(); // Reload table with filter
        });

        // Reset button click
        $('#resetBtn').on('click', function() {
            $('#dateFrom').val('').trigger('change');
            $('#dateTo').val('').trigger('change');
            $('#statusFilter').val('').trigger('change');
            table.draw(); // Reload table without filter
        });

        // Optional: Auto-filter on select change (without clicking Filter button)
        $('#statusFilter').on('change', function() {
            table.draw();
        });

        // --- Debounced search ---
        let searchDelay;
        let $searchInput = $('.dataTables_filter input');

        $searchInput
            .unbind() // remove default DataTables keyup
            .on('input', function(e) {
                // "input" catches typing, pasting, AND clear button click
                clearTimeout(searchDelay);
                let query = this.value;

                searchDelay = setTimeout(() => {
                    table.search(query).draw();
                }, 800);
            });
    });
</script>

<script src="{{ asset('assets/js/order.js') }}"></script>
@endpush