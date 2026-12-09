@extends('layouts.app')
@push('styles')
    {{-- image view lib --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/viewerjs/1.11.3/viewer.min.css" />

    {{-- to adjust image viwer bg color --}}
    <style>
        .viewer-backdrop {
            background-color: rgba(0, 0, 0, 0.7) !important;
        }

        .info-value {
            color: #2d3748;
            font-size: 15px;
            font-weight: 600;
        }

        .info-label {
            color: #718096;
            font-size: 14px;
            font-weight: 500;
        }
    </style>
@endpush
@section('title', 'Sales Returns & Exchanges | Vanthara')
@section('page_title', 'Returns & Exchanges')
@section('topbar_kicker', 'Commerce')
@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <x-admin.page-header
                    eyebrow="Commerce · Post-Purchase"
                    title="Returns & Exchanges"
                    subtitle="Manage return requests, physical receipt, quality inspection, sellable restocking, and variant exchanges."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Returns & Exchanges'],
                    ]">
                    <x-slot:actions>
                        @can('manage-policies')
                            <a href="{{ route('policies.index') }}" class="btn btn-light">
                                <i class="bx bx-file me-1" aria-hidden="true"></i> Return policies
                            </a>
                        @endcan
                    </x-slot:actions>
                </x-admin.page-header>
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <table id="" class="table table-bordered dt-responsive w-100">
                                    <thead>
                                        <tr class="text-center">
                                            <th class="text-start" style="width: 5%">#</th>
                                            <th class="text-start" style="width: 10%">Date</th>
                                            <th class="text-start" style="width: 10%">Ref. Order</th>
                                            <th class="text-start" style="width: 15%">Customer Name</th>
                                            <th class="text-start" style="width: 15%">Customer Contact</th>
                                            <th class="text-start" style="width: 15%">Demand</th>
                                            {{-- <th class="text-start" style="width: 12%">Item Count</th> --}}
                                            <th class="text-start" style="width: 12%">Status</th>
                                            <th class="text-start" style="width: 13%">Action</th>

                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($returns as $return)
                                            <tr>
                                                <td class="text-center text-muted">
                                                    {{ $loop->index + $returns->firstItem() }}
                                                </td>
                                                <td class="text-start">{{ $return->created_at?->format('d-m-Y') }}</td>
                                                <td class="text-start">
                                                    @if ($return->order)
                                                        <x-admin.status-badge :label="'#VAN' . str_pad($return->order->order_id, 7, '0', STR_PAD_LEFT)" tone="neutral" />
                                                    @else
                                                        <x-admin.status-badge label="None" tone="neutral" />
                                                    @endif
                                                </td>
                                                <td class="text-start fw-medium">
                                                    {{ trim(($return->customer?->first_name ?? '') . ' ' . ($return->customer?->last_name ?? '')) }}
                                                </td>
                                                <td class="text-start">{{ $return->customer->phone ?? '' }}</td>
                                                <td class="text-start">
                                                    <span class="fw-medium">{{ ucwords($return->return_type ?? '') }}</span>
                                                    @if($return->is_variant_exchange)<x-admin.status-badge label="Variant Exchange" tone="burgundy" class="ms-1" />@endif
                                                    <br>
                                                    <small class="text-muted">Inspection: {{ \Illuminate\Support\Str::headline($return->inspection_status ?? 'pending_inspection') }}</small>
                                                    @if($return->exchange_status)
                                                        <br><small class="text-muted">Exchange: {{ \Illuminate\Support\Str::headline($return->exchange_status) }}</small>
                                                    @endif
                                                </td>
                                                <td class="text-start">
                                                    <button class="btn btn-light btn-sm statusBtn"
                                                        data-curstatus="{{ $return->status ?? '' }}"
                                                        data-id="{{ $return->return_id ?? '' }}"
                                                        data-return_type="{{ $return->return_type ?? '' }}"
                                                        type="button"><strong>{{ \Illuminate\Support\Str::headline($return->status ?? '') }}</strong></button>
                                                </td>
                                                <td class="text-start">
                                                    <a href="{{ route('sales-return.show', encrypt($return->return_id)) }}"
                                                        class="btn btn-light btn-sm">
                                                        Return details
                                                    </a>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="p-0">
                                                    <x-admin.empty-state
                                                        icon="bx bx-revision"
                                                        title="No return or exchange requests"
                                                        description="Customer return and size/colour exchange requests will appear here once submitted." />
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                                {{ $returns->links() }}
                            </div>
                        </div>
                    </div> <!-- end col -->
                </div> <!-- end row -->

            </div> <!-- container-fluid -->
        </div>
        <!-- End Page-content -->
        <x-change_return_status_component />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/js/return.js') }}"></script>
@endpush
