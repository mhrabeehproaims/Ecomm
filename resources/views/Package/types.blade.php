@extends('layouts.app')
@section('title', 'Package Types | Vanthara')
@section('page_title', 'Package Types')
@section('topbar_kicker', 'Catalogue')
@section('content')

    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <x-admin.page-header
                    eyebrow="Catalogue · Packaging"
                    title="Package Types"
                    subtitle="Manage garment packaging and presentation options."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Packages'],
                    ]">
                    <x-slot:actions>
                        <button type="button" class="btn btn-primary" id="create_package">
                            <i class="bx bx-plus me-1" aria-hidden="true"></i> Create Package Type
                        </button>
                    </x-slot:actions>
                </x-admin.page-header>

                <div class="row flex justify-content-center">
                    <div class="col-9">
                        <div class="card">
                            <div class="card-body">

                                <table id="datatable" class="table table-bordered dt-responsive  nowrap w-100">
                                    <thead>
                                        <tr class="text-center">
                                            <th class="text-center">#</th>
                                            <th class="text-center">Package Type</th>
                                            <th class="text-center">Status</th>
                                            <th class="text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($package_types as $package_type)
                                            <tr class="text-center align-middle">
                                                <td>{{ $loop->iteration }}</td>
                                                <td>{{ $package_type->package_type }}</td>
                                                <td>{{ $package_type->StatusText }}</td>
                                                <td class="text-center">
                                                    <button class="btn editBtn m-0" data-id={{ $package_type->package_id }}
                                                        data-packagename="{{ $package_type->package_type }}"
                                                        data-status="{{ $package_type->status }}"><i
                                                            class="fas fa-pencil-alt"></i></button>
                                                    <button class="btn BtnDelete m-0" data-id="{{ $package_type->package_id }}"
                                                        data-name="{{ $package_type->package_type }}">
                                                        <i class="fa fa-trash" aria-hidden="true"></i></button>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div> <!-- end col -->
                </div> <!-- end row -->

            </div> <!-- container-fluid -->
        </div>
        <!-- End Page-content -->

        {{-- Create Package Type modal start --}}
        <div class="modal fade modal-md" id="packageModal" tabindex="-1" aria-labelledby="exampleModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="packageModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form id="create-package_type">
                            <input type="hidden" name="hidden_id" id="hidden_id">
                            <div class="mb-3">
                                <label for="recipient-name" class="col-form-label">Type Package Type Name</label>
                                <input type="text" name= "package_name" class="form-control" id="package_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="recipient-name" class="col-form-label">Status</label>
                                <select name="package_status" id="package_status" class="form-select">
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
                                </select>
                            </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary"></button>
                    </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- end modal -->
        <x-delete-modal id="DeletepackageModal" form_id="deletepackageForm" />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/js/package_type.js') }}"></script>
@endpush
