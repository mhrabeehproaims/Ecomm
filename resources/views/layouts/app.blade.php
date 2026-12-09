<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8" />
    <title> @yield('title', 'Vantara E-Commerce') </title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- App favicon -->

    <link rel="shortcut icon" href="{{ asset('assets/logo/vantara_favicon.png') }}">
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-X6ECTXQ74P"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        gtag('js', new Date());

        gtag('config', 'G-X6ECTXQ74P');
    </script>
    @stack('styles')
    <link href="{{ asset('assets/libs/datatables.net-bs4/css/dataTables.bootstrap4.min.css') }}" rel="stylesheet"
        type="text/css" />
    <link href="{{ asset('assets/libs/datatables.net-buttons-bs4/css/buttons.bootstrap4.min.css') }}" rel="stylesheet"
        type="text/css" />
    <!-- Responsive datatable examples -->
    <link href="{{ asset('assets/libs/datatables.net-responsive-bs4/css/responsive.bootstrap4.min.css') }}"
        rel="stylesheet" type="text/css" />

    <!-- Bootstrap Css -->
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css" />
    {{-- id="bootstrap-style" //bootstrap.min.css. its id was the problem for slashed routeing issue --}}
    <!-- Icons Css -->
    <link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" type="text/css" />
    <!-- App Css-->
    <link href="{{ asset('assets/css/app.min.css') }}" rel="stylesheet" type="text/css" />
    @include('layouts.partials.admin-theme')
    <!-- App js -->
    <script src="{{ asset('assets/js/plugin.js') }}"></script>

    {{-- Pusher --}}
    <script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
    <audio id="notifSound" src="{{ asset('assets/audio/notification_sound_1.wav') }}" preload="auto"></audio>
</head>

<body class="admin-ui" data-sidebar="dark1122" data-topbar="dark1122">
    <script>
        (function () {
            try {
                if (window.innerWidth >= 992 && window.localStorage.getItem('va_admin_sidebar_collapsed') === '1') {
                    document.body.classList.add('va-sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Begin page -->
    <div id="layout-wrapper">


        @php
            $topbarBrandRoute = auth()->user()?->can('view-dashboard') ? route('home') : route('admin.profile');
            $topbarPageTitle = html_entity_decode(trim((string) View::yieldContent('page_title', View::yieldContent('title', 'Dashboard'))), ENT_QUOTES, 'UTF-8');
            $topbarPageTitle = preg_replace('/^(Vanthara|Vantara)\s*\|\s*|\s*\|\s*(Vanthara|Vantara)$/i', '', $topbarPageTitle) ?: 'Overview';
            $topbarKicker = html_entity_decode(trim((string) View::yieldContent('topbar_kicker', 'Vanthara Storefront Admin')), ENT_QUOTES, 'UTF-8');
        @endphp

        <header id="page-topbar">
            <div class="navbar-header">
                <div class="d-flex align-items-center min-w-0">
                    <!-- MOBILE LOGO -->
                    <div class="navbar-brand-box">
                        <a href="{{ $topbarBrandRoute }}" class="logo logo-dark">
                            <span class="logo-sm">
                                <img src="{{ asset('assets/logo/vantara_favicon.png') }}" alt="Vanthara" height="22">
                            </span>
                            <span class="logo-lg">
                                <img src="{{ asset('assets/logo/vantara_logo.png') }}" alt="Vanthara" height="26">
                            </span>
                        </a>

                        <a href="{{ $topbarBrandRoute }}" class="logo logo-light">
                            <span class="logo-sm">
                                <img src="{{ asset('assets/logo/vantara_favicon.png') }}" alt="Vanthara" height="22">
                            </span>
                            <span class="logo-lg">
                                <img src="{{ asset('assets/logo/vantara_logo.png') }}" alt="Vanthara" height="26">
                            </span>
                        </a>
                    </div>

                    <div class="va-topbar-left">
                        <button type="button" class="btn btn-sm px-2 header-item waves-effect"
                            id="vertical-menu-btn" aria-label="Toggle navigation">
                            <i class="bx bx-menu font-size-20" aria-hidden="true"></i>
                        </button>

                        <div class="va-topbar-context">
                            <span class="va-topbar-kicker">{{ $topbarKicker }}</span>
                            <span class="va-topbar-title">{{ $topbarPageTitle }}</span>
                        </div>
                    </div>
                </div>

                <div class="va-topbar-actions">
                    <button type="button" id="va-topbar-search-trigger" class="va-topbar-search-pill" aria-label="Quick navigation search (Ctrl+K)">
                        <i class="bx bx-search" aria-hidden="true"></i>
                        <span>Jump to module...</span>
                        <kbd>Ctrl K</kbd>
                    </button>

                    <div class="dropdown d-inline-block">
                        @can('manage-notifications')
                        <button type="button" class="btn header-item noti-icon waves-effect"
                            id="page-header-notifications-dropdown" data-bs-toggle="dropdown" aria-haspopup="true"
                            aria-expanded="false" aria-label="Notifications">
                            <i class="bx bx-bell bx-tada"></i>
                            <span class="badge bg-danger rounded-pill">{{ $notificationCount }}</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0"
                            aria-labelledby="page-header-notifications-dropdown">
                            <div class="p-3">
                                <div class="row align-items-center">
                                    <div class="col">
                                        <h6 class="m-0"> Notifications </h6>
                                    </div>
                                    <div class="col-auto">
                                        <a href="#!" class="small text-reset text-decoration-underline">
                                            Unread
                                            ( {{ $notificationCount }} )</a>
                                    </div>
                                </div>
                            </div>
                            <div data-simplebar class="notification-feed" style="max-height: 230px; background-color: #fcf8e3">
                                @foreach ($unread_nofications as $notifs)
                                    <a href="{{ route('notification.index') }}" class="text-reset notification-item">
                                        <div class="d-flex">
                                            <div class="flex-shrink-0 me-3">
                                                {{-- <img src="{{ asset('assets/images/users/avatar-3.jpg') }}"
                                                    class="rounded-circle avatar-sm" alt="user-pic"> --}}
                                                <i class='bx  bx-bell-check'></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h6 class="mb-1">{{ $notifs->title }}</h6>
                                                <div class="font-size-13 text-muted">
                                                    {{-- <p class="mb-1">{{ $notifs->body }}.</p> --}}
                                                    <p class="mb-0"><i class="mdi mdi-clock-outline"></i>
                                                        <span>{{ $notifs->created_at->diffForHumans() }}</span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                            <div class="p-2 border-top d-grid">
                                <a class="btn btn-sm btn-link font-size-14 text-center"
                                    href="{{ route('notification.index') }}">
                                    <i class="mdi mdi-arrow-right-circle me-1"></i> <span>View More..</span>
                                </a>
                            </div>
                        </div>
                        @endcan
                        <button type="button" class="btn header-item waves-effect" id="page-header-user-dropdown"
                            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <img class="rounded-circle header-profile-user"
                                src="{{ asset('assets/images/users/user-dummy-img.jpg') }}" alt="Header Avatar">
                            <span class="d-none d-xl-inline-block ms-1" key="t-henry">{{ auth()->user()->name }}</span>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <!-- item-->
                            <a class="dropdown-item" href="{{ route('admin.profile') }}"><i
                                    class="bx bx-user font-size-16 align-middle me-1"></i> <span
                                    key="t-profile">Profile</span></a>
                            <form method="POST" action="{{ route('logout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger"><i
                                        class="bx bx-power-off font-size-16 align-middle me-1 text-danger"></i> <span
                                        key="t-logout">Logout</span></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <div class="toast-container top-0 end-0 p-3 rounded-4">
                <div id="orderToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="toast-header" style="background-color:#e2f1b6">
                        {{-- <img src="..." class=me-2" alt="..."> --}}
                        <i class="fa fa-fw fa fa-bell"></i>
                        <strong class="me-auto"> New Order</strong>
                        <small class="text-body-secondary">just now</small>
                        <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                    <a href="{{ route('orders.index') }}" style="text-decoration:none; color: inherit;">
                        <div class="toast-body" style="background-color:#f5f5e5">
                            <p class="mb-1 fw-semibold text-success">🛒 YOU HAVE A NEW ORDER!</p>
                            <p class="mb-2 text-muted">
                                New order from <strong id="customer_name" class="text-dark"></strong>
                                with a total of <strong id="order_amount" class="text-dark"></strong>.
                            </p>
                            <a href="{{ route('orders.index') }}"
                                class="text-decoration-none text-success fw-medium">View
                                Order →</a>
                        </div>

                    </a>
                </div>
            </div>
            <div class="toast-container top-0 end-0 p-3 rounded-4">
                <div id="returnToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="toast-header" style="background-color:#e2f1b6">
                        {{-- <img src="..." class=me-2" alt="..."> --}}
                        <i class="fa fa-fw fa fa-bell"></i>
                        <strong class="me-auto"> New Sales Return!</strong>
                        <small class="text-body-secondary">just now</small>
                        <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                    <a href="{{ route('sales-return.index') }}" style="text-decoration:none; color: inherit;">
                        <div class="toast-body" style="background-color:#f5f5e5">
                            <p class="mb-1 fw-semibold text-success">🛒 YOU HAVE NEW SALES RETURN!</p>
                            <p class="mb-2 text-muted">
                                New return from <strong id="return_customer_name" class="text-dark"></strong>
                                with a amount of <strong id="return_order_amount" class="text-dark"></strong>.
                            </p>
                            <a href="{{ route('sales-return.index') }}"
                                class="text-decoration-none text-success fw-medium">View
                                Order →</a>
                        </div>
                    </a>
                </div>
            </div>
        </header>

        <!-- ========== Left Sidebar Start ========== -->
        @include('layouts.partials.admin-sidebar')
        <!-- Left Sidebar End -->

        <!-- main content start-->

        @yield('content')

        <!-- end main content-->

    </div>
    <!-- END layout-wrapper -->

    <!-- Right bar overlay-->
    <div class="rightbar-overlay"></div>

    <!-- JAVASCRIPT -->

    <script src="{{ asset('assets/libs/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/libs/metismenu/metisMenu.min.js') }}"></script>
    <script src="{{ asset('assets/libs/simplebar/simplebar.min.js') }}"></script>
    <script src="{{ asset('assets/libs/node-waves/waves.min.js') }}"></script>

    <!-- apexcharts -->
    <script src="{{ asset('assets/libs/apexcharts/apexcharts.min.js') }}"></script>

    <!-- dashboard init -->
    <script src="{{ asset('assets/js/pages/dashboard.init.js') }}"></script>

    <!-- App js -->
    <script src="{{ asset('assets/js/app.js') }}"></script>
    <script src="{{ asset('assets/js/admin-sidebar.js') }}"></script>

    {{-- @stack('datatable-scripts') --}}
    <!-- Required datatable js -->
    <script src="{{ asset('assets/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
    <!-- Buttons examples -->
    <script src="{{ asset('assets/libs/datatables.net-buttons/js/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-buttons-bs4/js/buttons.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('assets/libs/jszip/jszip.min.js') }}"></script>
    <script src="{{ asset('assets/libs/pdfmake/build/pdfmake.min.js') }}"></script>
    <script src="{{ asset('assets/libs/pdfmake/build/vfs_fonts.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-buttons/js/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-buttons/js/buttons.print.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-buttons/js/buttons.colVis.min.js') }}"></script>

    <!-- Responsive examples -->
    <script src="{{ asset('assets/libs/datatables.net-responsive/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-responsive-bs4/js/responsive.bootstrap4.min.js') }}"></script>

    <!-- Datatable init js -->
    <script src="{{ asset('assets/js/pages/datatables.init.js') }}"></script>

    {{-- // Enable pusher --}}
    <script>
        const adminPusherKey = @json(config('broadcasting.connections.pusher.key'));
        if (adminPusherKey) {
        var pusher = new Pusher(adminPusherKey, {
            cluster: @json(config('broadcasting.connections.pusher.options.cluster')),
            forceTLS: true,
            channelAuthorization: {
                endpoint: @json(url('/broadcasting/auth')),
                transport: 'ajax',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
            }
        });

        //Sales Order Notification
        var salesChannel = pusher.subscribe('private-my-channel');
        salesChannel.bind('my-event', function (data) {
            // alert(JSON.stringify(data));
            // console.log(data);

            var audio = document.getElementById('notifSound');
            if (audio) {
                audio.play().catch(function (error) {
                    console.log('Audio play was prevented:', error);
                });
            }
            $('#customer_name').text(data.cus_name);
            $('#order_amount').text(data.total_amount);
            $('#orderToast').toast({
                autohide: false
            }).toast('show');

        });

        // /Sales Return Notification
        var returnChannel = pusher.subscribe('private-sales-return');
        returnChannel.bind('sales-return-event', function (data) {
            // alert(JSON.stringify(data));
            // console.log(data);

            var audio = document.getElementById('notifSound');
            if (audio) {
                audio.play().catch(function (error) {
                    console.log('Audio play was prevented:', error);
                });
            }
            $('#return_customer_name').text(data.cus_name);
            $('#return_order_amount').text(data.return.total_amount);
            $('#returnToast').toast({
                autohide: false
            }).toast('show');
        });
        }
    </script>
    @stack('page-scripts')
</body>

</html>
