@extends('layouts.app')
@section('title', 'Customers | Vanthara')
@section('page_title', 'Customers')
@section('topbar_kicker', 'Commerce')
@section('content')

    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <x-admin.page-header
                    eyebrow="Commerce · CRM"
                    title="Customer Directory"
                    subtitle="Review customer accounts, purchase history, and account status."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Customers'],
                    ]" />

                <div class="row flex justify-content-center">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                    <form action="{{ route('customers.index') }}" method="get" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1" style="max-width: 520px;">
                                        <div class="flex-grow-1" style="min-width: 220px;">
                                            <label for="customer-search-input" class="visually-hidden">Search customers</label>
                                            <input type="text" id="customer-search-input" class="form-control" name="user_name_phone"
                                                placeholder="Search name, email or phone..."
                                                value="{{ request('user_name_phone') }}">
                                        </div>
                                        <button type="submit" class="btn btn-primary">Search</button>
                                        @if (request('user_name_phone'))
                                            <a href="{{ route('customers.index') }}" class="btn btn-light">Clear</a>
                                        @endif
                                    </form>
                                    <div class="va-cell-secondary fw-medium" id="customer-directory-count">
                                        {{ number_format($customers->total()) }} {{ \Illuminate\Support\Str::plural('customer', $customers->total()) }}
                                    </div>
                                </div>
                                <div class="table-responsive"><table class="table align-middle w-100">
                                    <thead>
                                        <tr>
                                            <th>Customer</th>
                                            <th>Phone</th>
                                            <th>Orders</th>
                                            @if ($canViewSpend ?? false)
                                                <th class="text-end">Total Spent</th>
                                            @endif
                                            <th>Joined</th>
                                            <th class="text-center">Status</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($customers as $customer)
                                            @php
                                                $fullName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: 'Customer #' . $customer->customer_id;
                                                $initials = collect(preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY))
                                                    ->take(2)
                                                    ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
                                                    ->implode('') ?: 'C';
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-3">
                                                        @if ($customer->profile_pic)
                                                            <img src="{{ asset('storage/CustomerImage/' . $customer->profile_pic) }}"
                                                                alt="{{ $fullName }}" width="38" height="38" class="rounded-circle object-fit-cover flex-shrink-0">
                                                        @else
                                                            <span class="va-avatar-initials" aria-hidden="true">{{ $initials }}</span>
                                                        @endif
                                                        <div class="min-w-0">
                                                            <div class="va-cell-primary">{{ $fullName }}</div>
                                                            <div class="va-cell-secondary">{{ $customer->email ?: 'No email recorded' }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="text-nowrap">{{ $customer->phone ?: '—' }}</td>
                                                <td class="va-tabular">{{ (int) ($customer->orders_count ?? 0) }}</td>
                                                @if ($canViewSpend ?? false)
                                                    <td class="text-end va-cell-amount">₹{{ number_format((float) ($customer->total_spent_amount ?? 0), 2) }}</td>
                                                @endif
                                                <td class="va-cell-secondary text-nowrap">{{ $customer->created_at ? $customer->created_at->format('d M Y') : '—' }}</td>
                                                <td class="text-center">
                                                    <div class="form-check form-switch d-flex justify-content-center mb-0">
                                                        <input class="form-check-input switchStatus"
                                                            type="checkbox" role="switch"
                                                            aria-label="Toggle status for {{ $fullName }}"
                                                            data-id="{{ $customer->customer_id }}"
                                                            data-url="{{ route('customer.update.status', $customer->customer_id) }}"
                                                            name="switchStatus" style="font-size: 1.1rem"
                                                            {{ $customer->status == 1 ? 'checked' : '' }}>
                                                    </div>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <a href="{{ route('customers.purchaseHistory', encrypt($customer->customer_id)) }}"
                                                        class="btn btn-sm btn-light me-1" data-name="{{ $customer->first_name }}"
                                                        title="Purchase history">
                                                        <i class="bx bx-history" aria-hidden="true"></i>
                                                    </a>

                                                    <a href="{{ route('customers.show', $customer->customer_id) }}"
                                                        class="btn btn-sm btn-light editBtn me-1"
                                                        data-id="{{ $customer->customer_id }}"
                                                        title="View or edit customer">
                                                        View
                                                    </a>
                                                    <button class="btn btn-sm BtnDelete m-0"
                                                        data-name="{{ $customer->first_name }}"
                                                        data-id="{{ $customer->customer_id }}"
                                                        title="Delete customer">
                                                        <i class="bx bx-trash" aria-hidden="true"></i></button>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ ($canViewSpend ?? false) ? 7 : 6 }}" class="p-0">
                                                    <x-admin.empty-state
                                                        icon="bx bx-group"
                                                        title="No customers found"
                                                        description="Try clearing your search filter or wait for customer sign-ups." />
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table></div>
                                <div class="mt-3">
                                    {{ $customers->links() }}
                                </div>
                            </div>
                        </div>
                    </div> <!-- end col -->
                </div> <!-- end row -->

            </div> <!-- container-fluid -->
        </div>
        <!-- End Page-content -->

        {{-- Create size modal start --}}
        <div class="modal fade modal-md" id="SizeModal" tabindex="-1" aria-labelledby="exampleModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="SizeModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form id="create-size">
                            <input type="hidden" name="hidden_id" id="hidden_id">
                            <div class="mb-3">
                                <label for="recipient-name" class="col-form-label">Type Size Name</label>
                                <input type="text" name= "size_name" class="form-control" id="size_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="recipient-name" class="col-form-label">Status</label>
                                <select name="size_status" id="size_status" class="form-select">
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
        <x-delete-modal id="DeleteCustomerModal" form_id="deleteCustomerForm" />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/js/toggleStatus.js') }}"></script>
    <script src="{{ asset('assets/js/customer.js') }}"></script>
@endpush
