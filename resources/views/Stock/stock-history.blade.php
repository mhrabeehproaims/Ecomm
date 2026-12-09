@extends('layouts.app')
@section('title', 'Stock History | Vanthara')
@section('page_title', 'Stock Movement Ledger')
@section('topbar_kicker', 'Commerce · Inventory')

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">

                <x-admin.page-header
                    eyebrow="Inventory Ledger"
                    :title="$product->product_name"
                    subtitle="Recorded inventory movements and variant-level adjustments."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Inventory', 'url' => route('stocks.index')],
                        ['label' => $product->product_name],
                    ]">
                    <x-slot:actions>
                        <a href="{{ route('stocks.index') }}" class="btn btn-light">
                            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i> Back to inventory
                        </a>
                        @can('manage-catalogue')
                            <a href="{{ route('products.edit', $product) }}" class="btn btn-primary">Adjust variants</a>
                        @endcan
                    </x-slot:actions>
                </x-admin.page-header>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="datatable" class="table table-bordered align-middle w-100">
                                <thead>
                                    <tr>
                                        <th class="text-center">#</th>
                                        <th>Date</th>
                                        <th class="text-center">Quantity</th>
                                        <th class="text-center">Direction</th>
                                        <th class="text-center">Running Total</th>
                                        <th>Variant &amp; Notes</th>
                                    </tr>
                                </thead>
                                @php $totalQuantity = 0; @endphp
                                <tbody>
                                    @forelse ($history as $stock)
                                        @php
                                            if ($stock->formatted_status == 'In') {
                                                $totalQuantity += $stock->quantity;
                                            } else {
                                                $totalQuantity -= $stock->quantity;
                                            }
                                        @endphp
                                        <tr>
                                            <td class="text-center text-muted">{{ $loop->index + $history->firstItem() }}</td>
                                            <td>{{ $stock->formatted_date }}</td>
                                            <td class="text-center fw-semibold va-tabular">{{ $stock->quantity ?? '' }}</td>
                                            <td class="text-center">
                                                <x-admin.status-badge
                                                    :label="$stock->formatted_status ?? 'Out'"
                                                    :tone="$stock->formatted_status == 'In' ? 'sage' : 'gold'" />
                                            </td>
                                            <td class="text-center fw-semibold va-tabular">{{ $totalQuantity }}</td>
                                            <td>
                                                @if ($stock->variant)
                                                    <code>{{ $stock->variant->sku }}</code>
                                                    <span class="text-muted ms-1">
                                                        {{ trim(($stock->variant->colour?->name ?? '') . ' / ' . ($stock->variant->size?->size_name ?? ''), ' /') }}
                                                    </span> ·
                                                @endif
                                                <span>{{ $stock->notes ?? '' }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="p-0">
                                                <x-admin.empty-state
                                                    icon="bx bx-history"
                                                    title="No inventory movements recorded"
                                                    description="Stock additions, reservations, releases, and restocks appear here once triggered." />
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3">
                            {{ $history->links() }}
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <x-delete-modal id="DeleteStockModal" form_id="delete-brand" />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script>
        $('#datatable').DataTable({
            paging: false,
            info: false,
            searching: false,
            ordering: false
        });
    </script>
@endpush
