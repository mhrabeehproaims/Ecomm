@extends('layouts.app')
@section('title', 'Select Offer Type | Vanthara Admin')
@section('topbar_kicker', 'Marketing')
@section('page_title', 'Select Offer Type')

@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <x-admin.page-header
                eyebrow="Promotions"
                title="Select Offer Type"
                subtitle="Choose how this promotional rule will apply to your fashion catalogue."
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => route('home')],
                    ['label' => 'Offers', 'url' => route('offers.index')],
                    ['label' => 'Select Type'],
                ]"
            />
            <div class="card">
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item d-flex align-items-center px-0 py-3">
                            <i class='bx bx-purchase-tag fs-3 me-3 text-primary'></i>
                            <div class="flex-grow-1">
                                <strong>Amount off products</strong><br>
                                <small class="text-muted">Discount specific products or categories.</small>
                            </div>
                            <a href="{{ route('offers.create', ['type' => 'amount_off_products']) }}" class="btn btn-sm btn-outline-primary">
                                Configure <i class='bx bx-chevron-right'></i>
                            </a>
                        </li>

                        <li class="list-group-item d-flex align-items-center px-0 py-3">
                            <i class='bx bx-gift fs-3 me-3 text-primary'></i>
                            <div class="flex-grow-1">
                                <strong>Buy X Get Y</strong><br>
                                <small class="text-muted">Discount specific products or collections of products.</small>
                            </div>
                            <a href="{{ route('offers.create', ['type' => 'buy_x_get_y']) }}" class="btn btn-sm btn-outline-primary">
                                Configure <i class='bx bx-chevron-right'></i>
                            </a>
                        </li>

                        <li class="list-group-item d-flex align-items-center px-0 py-3">
                            <i class='bx bx-truck fs-3 me-3 text-primary'></i>
                            <div class="flex-grow-1">
                                <strong>Free shipping</strong><br>
                                <small class="text-muted">Offer free shipping for products or for entire cart.</small>
                            </div>
                            <a href="{{ route('offers.create', ['type' => 'free_shipping']) }}" class="btn btn-sm btn-outline-primary">
                                Configure <i class='bx bx-chevron-right'></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
