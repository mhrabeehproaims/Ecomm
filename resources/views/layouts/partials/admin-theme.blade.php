{{-- Shared presentation layer. Keep admin assets and behavior in their existing files. --}}
<style>
    :root {
        --admin-primary: #753d58;
        --admin-primary-dark: #592b42;
        --admin-soft: #f6e9ed;
        --admin-ink: #342631;
        --admin-muted: #7c6d76;
        --admin-border: #eadfe2;
        --admin-canvas: #faf7f4;
        --admin-sidebar: #2b1e28;
        --bs-primary: #753d58;
        --bs-primary-rgb: 117, 61, 88;
        --bs-link-color: #753d58;
        --bs-link-hover-color: #592b42;
    }

    body.admin-ui, body.admin-auth {
        --bs-body-font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, sans-serif;
        --bs-body-color: var(--admin-ink);
        --bs-body-bg: var(--admin-canvas);
        --bs-border-color: var(--admin-border);
        --bs-heading-color: var(--admin-ink);
        --bs-secondary-color: var(--admin-muted);
        background: var(--admin-canvas);
        color: var(--admin-ink);
        font-family: var(--bs-body-font-family);
        font-size: 14px;
        line-height: 1.6;
        -webkit-font-smoothing: antialiased;
    }

    .admin-ui h1, .admin-ui h2, .admin-ui h3, .admin-ui h4, .admin-ui h5, .admin-ui h6,
    .admin-auth h1, .admin-auth h2 { color: var(--admin-ink); letter-spacing: -.025em; }
    .admin-ui a, .admin-auth a { color: var(--admin-primary); }
    .admin-ui a:hover, .admin-auth a:hover { color: var(--admin-primary-dark); }
    .admin-ui .text-muted, .admin-auth .text-muted { color: var(--admin-muted) !important; }
    .admin-ui .text-primary, .admin-auth .text-primary { color: var(--admin-primary) !important; }
    .admin-ui .bg-primary-subtle, .admin-auth .bg-primary-subtle { background: var(--admin-soft) !important; }
    .admin-ui .bg-light { background-color: #fcf7f8 !important; }
    .admin-ui :is(a, button, input, select, textarea):focus-visible,
    .admin-auth :is(a, button, input):focus-visible { outline: 3px solid #bb8299; outline-offset: 3px; }

    /* Workspace chrome: preserve the template's existing collapse and mobile behavior. */
    .admin-ui #page-topbar { background: #fff; box-shadow: none; border-bottom: 1px solid var(--admin-border); }
    .admin-ui .navbar-header { padding-right: 24px; }
    .admin-ui .navbar-brand-box { background: #fff; border-right: 1px solid var(--admin-border); }
    .admin-ui .logo img { max-width: 185px; object-fit: contain; }
    .admin-ui .header-item { color: var(--admin-ink); }
    .admin-ui .header-item:hover { color: var(--admin-primary); background: #fcf7f8; }
    .admin-ui .header-profile-user { height: 34px; width: 34px; padding: 2px; border: 1px solid var(--admin-border); }
    .admin-ui .workspace-label { display: flex; flex-direction: column; justify-content: center; line-height: 1.4; padding-left: 4px; }
    .admin-ui .workspace-label strong { font-size: 14px; font-weight: 650; }
    .admin-ui .workspace-label span { color: var(--admin-muted); font-size: 11px; }
    .admin-ui .noti-icon .badge { border: 2px solid white; font-size: 10px; }
    .admin-ui .noti-icon .bx-tada { animation: none; }
    .admin-ui .vertical-menu { background: var(--admin-sidebar); border-right: none; box-shadow: none; }
    .admin-ui #sidebar-menu { padding: 20px 12px 28px; }
    .admin-ui #sidebar-menu .menu-title { padding: 18px 14px 9px; font-size: 10px; font-weight: 650; letter-spacing: .14em; color: #bca6b2; }
    .admin-ui #sidebar-menu ul li a { color: #e6d9e0; border-radius: 9px; font-weight: 500; transition: background .15s, color .15s; }
    .admin-ui #sidebar-menu > ul > li > a { margin: 3px 0; padding: 12px 14px; font-size: 13px; }
    .admin-ui #sidebar-menu ul li a i { color: #c3a6b7; font-size: 20px; min-width: 1.8rem; }
    .admin-ui #sidebar-menu ul li a:hover { background: #402c3b; color: #fff; }
    .admin-ui #sidebar-menu ul li a:hover i { color: #f4e2e8; }
    .admin-ui #sidebar-menu ul li a.active,
    .admin-ui #sidebar-menu ul li.mm-active > a { background: #55354a; color: #fbe8e5 !important; }
    .admin-ui #sidebar-menu ul li.mm-active > a i { color: #efc5cc !important; }
    .admin-ui #sidebar-menu ul li ul.sub-menu { padding: 5px 0 7px; }
    .admin-ui #sidebar-menu ul li ul.sub-menu li a { padding: 8px 12px 8px 43px; font-size: 12px; color: #e6d9e0; }
    .admin-ui #sidebar-menu ul li ul.sub-menu li a.active { box-shadow: inset 3px 0 #d9a3b4; }
    .admin-ui.vertical-collpsed #sidebar-menu { padding: 10px 0; }
    .admin-ui.vertical-collpsed #sidebar-menu > ul > li > a { border-radius: 0; }
    .admin-ui.vertical-collpsed .vertical-menu #sidebar-menu > ul > li:hover > a,
    .admin-ui.vertical-collpsed .vertical-menu #sidebar-menu > ul > li:hover > ul { background: #402c3b; }
    .admin-ui.vertical-collpsed .vertical-menu #sidebar-menu > ul > li:hover > a,
    .admin-ui.vertical-collpsed .vertical-menu #sidebar-menu > ul > li:hover > ul a { color: #e6d9e0; }
    .admin-ui.vertical-collpsed .vertical-menu #sidebar-menu > ul > li:hover > a i { color: #efc5cc; }

    /* Page hierarchy and surfaces. */
    .admin-ui .main-content { min-height: 100vh; }
    .admin-ui .page-content { padding: 100px 24px 90px; background: var(--admin-canvas) !important; }
    .admin-ui .page-title-box { padding-bottom: 26px; gap: 16px; }
    .admin-ui .page-title-box h4 { color: var(--admin-ink); font-size: 25px !important; font-weight: 650; letter-spacing: -.035em; text-transform: none; }
    .admin-ui .breadcrumb { background: transparent; font-size: 12px; padding: 0; gap: 2px; }
    .admin-ui .breadcrumb a, .admin-ui .breadcrumb-item.active { color: var(--admin-muted); }
    .admin-ui .breadcrumb-item + .breadcrumb-item::before { color: #b3a0a9; }
    .admin-ui .card, .admin-ui .card-custom { border: 1px solid var(--admin-border); border-radius: 14px; box-shadow: 0 3px 14px #34263104; margin-bottom: 24px; }
    .admin-ui .card:hover { transform: none; }
    .admin-ui .card-body { padding: 24px; }
    .admin-ui .card-header { background: #fff; border-color: var(--admin-border); }
    .admin-ui .card-title { font-size: 16px; font-weight: 650; color: var(--admin-ink); }
    .admin-ui .create-btn { display: flex; justify-content: flex-end; margin-bottom: 12px; }
    .admin-ui .border-dark-subtle.rounded-3 { border-color: var(--admin-border) !important; border-radius: 14px !important; background: white; overflow: hidden; }
    .admin-ui .border-dark-subtle.rounded-3 > .bg-light { border-bottom: 1px solid var(--admin-border); }
    .admin-ui .border-dark-subtle h6.fs-5 { font-size: 16px !important; }
    .admin-ui .footer { background: var(--admin-canvas); color: var(--admin-muted); border-top: 1px solid var(--admin-border); font-size: 11px; padding: 20px 24px; height: auto; }

    /* Buttons retain all original classes, IDs, events, and disabled states. */
    .admin-ui .btn, .admin-auth .btn { border-radius: 8px; padding: 9px 15px; font-size: 13px; font-weight: 600; box-shadow: none; transition: background .15s, border-color .15s, box-shadow .15s; }
    .admin-ui .btn-sm { padding: 6px 11px; font-size: 12px; }
    .admin-ui .btn-primary, .admin-auth .btn-primary {
        --bs-btn-bg: var(--admin-primary); --bs-btn-border-color: var(--admin-primary);
        --bs-btn-hover-bg: var(--admin-primary-dark); --bs-btn-hover-border-color: var(--admin-primary-dark);
        --bs-btn-active-bg: var(--admin-primary-dark); --bs-btn-active-border-color: var(--admin-primary-dark);
        --bs-btn-disabled-bg: var(--admin-primary); --bs-btn-disabled-border-color: var(--admin-primary);
        --bs-btn-focus-shadow-rgb: 117, 61, 88;
        color: #fff;
    }
    .admin-ui .btn-secondary { --bs-btn-bg: #f5edf0; --bs-btn-color: #6d4359; --bs-btn-border-color: #ead9e0; --bs-btn-hover-bg: #ecdae2; --bs-btn-hover-color: #342631; --bs-btn-hover-border-color: #d9bdca; --bs-btn-active-bg: #e6cfda; --bs-btn-active-color: #342631; }
    .admin-ui .create-btn .btn-secondary, .admin-ui .create-btn .btn-light { --bs-btn-bg: var(--admin-primary); --bs-btn-color: #fff; --bs-btn-border-color: var(--admin-primary); --bs-btn-hover-bg: var(--admin-primary-dark); --bs-btn-hover-color: #fff; --bs-btn-active-color: #fff; --bs-btn-disabled-color: #fff; color: #fff; }
    .admin-ui .btn-light { --bs-btn-bg: #faf7f4; --bs-btn-color: #6b4258; --bs-btn-border-color: var(--admin-border); }
    .admin-ui .btn-outline-primary { --bs-btn-color: var(--admin-primary); --bs-btn-border-color: #cda8ba; --bs-btn-hover-bg: var(--admin-primary); --bs-btn-hover-border-color: var(--admin-primary); --bs-btn-active-bg: var(--admin-primary); --bs-btn-active-border-color: var(--admin-primary); }
    .admin-ui .btn-outline-secondary { --bs-btn-color: #7e6675; --bs-btn-border-color: #e7d8e0; --bs-btn-hover-bg: #f5e8ee; --bs-btn-hover-color: #753d58; --bs-btn-hover-border-color: #cda8ba; }
    .admin-ui .table .btn.editBtn, .admin-ui .table .btn.BtnDelete { padding: 6px 9px; border-radius: 7px; }
    .admin-ui .table .btn.editBtn { color: var(--admin-primary); background: #f9edf2; border-color: #edd8e1; }
    .admin-ui .table .btn.BtnDelete { color: #b44d49; background: #fcf1ef; border-color: #f0dad5; }
    .admin-ui .table .btn.BtnDelete:hover { color: #fff; background: #b44d49; }

    /* Form controls, including existing Select2 widgets. */
    .admin-ui .form-label, .admin-ui .col-form-label, .admin-auth .form-label { color: #5f4656; font-size: 12px; font-weight: 600; margin-bottom: 7px; }
    .admin-ui .form-control, .admin-ui .form-select, .admin-auth .form-control { border: 1px solid #e5d7df; border-radius: 8px; min-height: 42px; padding: 9px 12px; background-color: #fff; color: var(--admin-ink); font-size: 13px; }
    .admin-ui .form-control::placeholder, .admin-auth .form-control::placeholder { color: #a08d98; }
    .admin-ui .form-select { padding-right: 34px; }
    .admin-ui .form-control:focus, .admin-ui .form-select:focus, .admin-auth .form-control:focus { border-color: #b77e98; box-shadow: 0 0 0 3px #753d5812; }
    .admin-ui .form-control:disabled, .admin-ui .form-select:disabled { background-color: #f3edf0; color: #8c7c86; }
    .admin-ui .form-control.is-invalid { border-color: #c55d56; }
    .admin-ui .form-control.is-valid { border-color: #358464; }
    .admin-ui .input-group > .form-control:not(:last-child), .admin-auth .input-group > .form-control:not(:last-child) { border-top-right-radius: 0; border-bottom-right-radius: 0; }
    .admin-ui .input-group > .btn:last-child, .admin-auth .input-group > .btn:last-child { border-top-left-radius: 0; border-bottom-left-radius: 0; }
    .admin-ui .input-group-text { background: #faf7f4; border-color: #e5d7df; color: #7c6d76; border-radius: 8px; }
    .admin-ui .form-check-input:checked, .admin-auth .form-check-input:checked { background-color: var(--admin-primary); border-color: var(--admin-primary); }
    .admin-ui .form-check-input:focus, .admin-auth .form-check-input:focus { border-color: #b77e98; box-shadow: 0 0 0 3px #753d5812; }
    .admin-ui .select2-container .select2-selection--single, .admin-ui .select2-container--default .select2-selection--multiple { min-height: 42px; border: 1px solid #e5d7df; border-radius: 8px; background: white; }
    .admin-ui .select2-container .select2-selection--single .select2-selection__rendered { color: var(--admin-ink); line-height: 40px; padding-left: 12px; }
    .admin-ui .select2-container .select2-selection--single .select2-selection__arrow { height: 40px; right: 7px; }
    .admin-ui .select2-container--default .select2-selection--multiple .select2-selection__choice { background: var(--admin-soft); border-color: #e4c7d4; color: #773f5a; border-radius: 5px; }
    .admin-ui .select2-dropdown { border-color: var(--admin-border); box-shadow: 0 12px 28px #2b1e2812; }
    .admin-ui .select2-container--default .select2-results__option--highlighted[aria-selected] { background: var(--admin-primary) !important; color: #fff !important; }
    .admin-ui .form-section-title { color: var(--admin-ink); border-left-color: var(--admin-primary); }

    /* Quiet table surfaces, clear row boundaries, and compact utilities. */
    .admin-ui .table { --bs-table-color: #594451; --bs-table-bg: transparent; --bs-table-border-color: #f0e6eb; --bs-table-hover-bg: #fdf7f9; --bs-table-striped-bg: #fdfaf9; font-size: 12px; margin-bottom: 0; }
    .admin-ui .table > thead > tr > th, .admin-ui .table > thead > tr > td { background: #f8f0f2; color: #826c7a; font-size: 10px; text-transform: uppercase; letter-spacing: .065em; font-weight: 650; padding: 14px 13px; border-bottom: 1px solid var(--admin-border); vertical-align: middle; }
    .admin-ui .table-dark { --bs-table-bg: #422b3b; --bs-table-color: #fff; }
    .admin-ui .table > thead.table-dark > tr > th { background: #422b3b; color: #fff; }
    .admin-ui .table > tbody > tr > td, .admin-ui .table > tbody > tr > th { padding: 14px 13px; vertical-align: middle; }
    .admin-ui .table-bordered > :not(caption) > * > * { border-left-width: 0; border-right-width: 0; }
    .admin-ui .table-bordered > :not(caption) > * { border-width: 0 0 1px; }
    .admin-ui .table tbody tr:hover { background-color: #fdf7f9; }
    .admin-ui .table td.row { display: table-cell; }
    .admin-ui .table td.row > .btn { display: inline-flex !important; margin: 2px !important; vertical-align: middle; }
    .admin-ui .table td.row > .d-none { display: none !important; }
    .admin-ui .table img { border-radius: 8px; }
    .admin-ui .table-responsive, .admin-ui .dataTables_wrapper { scrollbar-width: thin; scrollbar-color: #d9c1cd transparent; }
    .admin-ui div.dataTables_wrapper div.dataTables_length label, .admin-ui div.dataTables_wrapper div.dataTables_filter label { color: var(--admin-muted); font-size: 12px; }
    .admin-ui div.dataTables_wrapper div.dataTables_filter { margin-bottom: 18px; }
    .admin-ui div.dataTables_wrapper div.dataTables_info { color: var(--admin-muted); font-size: 11px; padding-top: 20px; }
    .admin-ui div.dataTables_wrapper div.dataTables_paginate { padding-top: 16px; }
    .admin-ui div.dataTables_wrapper .dt-buttons { margin-bottom: 14px; }
    .admin-ui .page-link { color: #7e6272; border-color: var(--admin-border); border-radius: 7px; margin: 0 2px; font-size: 12px; }
    .admin-ui .page-item.active .page-link { background: var(--admin-primary); border-color: var(--admin-primary); color: #fff; }
    .admin-ui .badge { font-weight: 600; letter-spacing: .015em; padding: 5px 8px; border-radius: 6px; }
    .admin-ui .nav-pills .nav-link.active { background: var(--admin-primary); color: #fff; }
    .admin-ui .nav-tabs .nav-link.active { color: var(--admin-primary); border-bottom-color: var(--admin-primary); }

    /* Dialogs and notifications share the same surface language. */
    .admin-ui .modal-content { border: 1px solid var(--admin-border); border-radius: 16px; box-shadow: 0 24px 80px #2b1e2826; overflow: hidden; }
    .admin-ui .modal-header { background: #f8f0f2; color: var(--admin-ink); border-bottom: 1px solid var(--admin-border); padding: 20px 24px; }
    .admin-ui .modal-title { color: var(--admin-ink); font-size: 18px; font-weight: 650; }
    .admin-ui .modal-header .btn-close { filter: none; }
    .admin-ui .modal-body { background: white; padding: 24px; }
    .admin-ui .modal-footer { background: #fffbfa; border-top: 1px solid var(--admin-border); padding: 16px 24px; }
    .admin-ui .dropdown-menu { border: 1px solid var(--admin-border); border-radius: 12px; padding: 7px; box-shadow: 0 12px 36px #2b1e2814; }
    .admin-ui .dropdown-item { color: #594451; border-radius: 6px; padding: 9px 12px; font-size: 13px; }
    .admin-ui .dropdown-item:hover { background: var(--admin-soft); }
    .admin-ui .notification-item:hover { background: #faf0f3; }
    .admin-ui .notification-feed { background: #fffbf9 !important; }
    .admin-ui .toast { border: 1px solid var(--admin-border); border-radius: 12px; box-shadow: 0 12px 32px #2b1e281a; overflow: hidden; }
    .admin-ui .toast-header { background: #f5e6ec !important; color: #6d4359; padding: 12px 16px; }
    .admin-ui .toast-body { background: white !important; padding: 16px; }
    .admin-ui .alert { border-radius: 10px; }
    .admin-ui .delete-modal-icon { display: inline-flex; align-items: center; justify-content: center; height: 52px; width: 52px; border-radius: 14px; color: #b44d49; background: #fcf1ef; font-size: 26px; }
    .admin-ui .delete-confirm { --bs-btn-bg: #b44d49; --bs-btn-border-color: #b44d49; --bs-btn-hover-bg: #963a37; --bs-btn-hover-border-color: #963a37; --bs-btn-active-bg: #963a37; --bs-btn-active-border-color: #963a37; }

    /* Dashboard. All metrics continue to use their existing bindings. */
    .admin-ui .dashboard-welcome { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 28px 30px; margin-bottom: 24px; border: 1px solid #ead4dc; border-radius: 16px; background: linear-gradient(110deg, #f5e4eb, #fcf5ef); }
    .admin-ui .dashboard-welcome .eyebrow { color: #8a5b71; text-transform: uppercase; letter-spacing: .14em; font-size: 10px; font-weight: 700; margin-bottom: 7px; }
    .admin-ui .dashboard-welcome h2 { font-size: 26px; font-weight: 650; margin-bottom: 7px; }
    .admin-ui .dashboard-welcome p { color: #896f7e; font-size: 13px; margin: 0; }
    .admin-ui .dashboard-welcome .welcome-actions { display: flex; flex-shrink: 0; gap: 10px; }
    .admin-ui .dashboard-stat-carousel { overflow: visible; }
    .admin-ui .dashboard-stat-carousel-track { flex-wrap: wrap; overflow: visible; margin-inline: -12px; padding-inline: 0; }
    .admin-ui .dashboard-stat-carousel-track > [class*="col-"] { flex: 0 0 25%; max-width: 25%; }
    .admin-ui .mini-stats-wid { border-color: var(--admin-border); }
    .admin-ui .mini-stats-wid .card-body { padding: 24px 20px; }
    .admin-ui .mini-stats-wid h4 { font-size: 27px; letter-spacing: -.04em; font-variant-numeric: tabular-nums; }
    .admin-ui .mini-stats-wid p { font-size: 12px; margin-bottom: 12px; }
    .admin-ui .mini-stats-wid .mini-stat-icon, .admin-ui .mini-stats-wid .avatar-title { background: #f5e6ed !important; color: #95566f; border-radius: 12px !important; }
    .admin-ui .mini-stats-wid .mini-stat-icon::before, .admin-ui .mini-stats-wid .mini-stat-icon::after { display: none; }
    .admin-ui .mini-stats-wid .avatar-sm { width: 42px; height: 42px; }
    .admin-ui .mini-stats-wid .avatar-title i { font-size: 21px !important; }

    /* Detail and analytics views have their own markup but use the same palette. */
    .admin-ui .grid-container > .card { padding: 24px; box-shadow: 0 3px 14px #34263104; }
    .admin-ui .grid-container .card-header { background: transparent; }
    .admin-ui .card-icon { background: var(--admin-soft); color: var(--admin-primary); }
    .admin-ui .item-card { background: #fcf7f5; border: 1px solid var(--admin-border); }
    .admin-ui .item-card:hover { background: #f8eaf0; }
    .admin-ui .detail-label i { color: var(--admin-primary); }
    .admin-ui .product-qty { background: var(--admin-primary); }
    .admin-ui .product-item { border-left-color: #b77e98; background: #fbf1f4; }
    .admin-ui .product-modal-dialog { width: calc(100% - 32px); max-width: 1100px; }
    .admin-ui .product-modal-header { background: #f8f0f2; color: var(--admin-ink); }
    .admin-ui .product-modal-title { font-size: 20px; }
    .admin-ui .product-section-header { background: #f5e7ed; color: #7b4c65; }
    .admin-ui .product-detail-row:hover { background: #fcf3f6; }
    .admin-ui .product-details-section.basic-info { border-right: 1px solid var(--admin-border); }
    .admin-ui .product-modal-body { padding: 0; }
    .admin-ui .product-modal-footer { background: #fffbfa; border-top: 1px solid var(--admin-border); }
    .admin-ui .product-modal-btn.primary { background: var(--admin-primary); color: white; }
    .admin-ui .product-modal-btn.secondary { background: #f5edf0; color: #6d4359; }
    .admin-ui .analytics-page { background: transparent; font-family: inherit; }
    .admin-ui .analytics-page .dashboard-container { background: #f5e9ed; border: 1px solid var(--admin-border); border-radius: 16px; box-shadow: none; }
    .admin-ui .analytics-page .dashboard-container::after { opacity: .45; }
    .admin-ui .analytics-page .dashboard-container::before { background: linear-gradient(90deg, #f5e9ed 0%, #f5e9edcc 54%, #f5e9ed00 100%); }
    .admin-ui .analytics-page .card { border: 1px solid var(--admin-border); border-radius: 12px; box-shadow: 0 3px 14px #34263104; margin-bottom: 0; }
    .admin-ui .analytics-page .left-panel { max-width: 100%; }
    .admin-ui .analytics-page .metric-value { color: var(--admin-ink); font-size: 28px; }
    .admin-ui .analytics-page .status-dot { background: var(--admin-primary); box-shadow: 0 0 0 3px #753d5812; }

    /* Sign-in shares the admin controls without loading the workspace shell. */
    .admin-auth .auth-shell { min-height: 100vh; display: grid; grid-template-columns: 1.05fr 1fr; padding: 20px; gap: 20px; }
    .admin-auth .auth-story { position: relative; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; background: #40243a; color: #efdae3; border-radius: 22px; padding: 42px 48px; }
    .admin-auth .auth-brand { background: #fff; border-radius: 10px; padding: 12px 18px; width: fit-content; position: relative; z-index: 1; }
    .admin-auth .auth-brand img { width: 155px; height: auto; }
    .admin-auth .auth-story-content { position: relative; z-index: 1; padding: 80px 0; max-width: 440px; }
    .admin-auth .auth-story .eyebrow { font-size: 11px; letter-spacing: .18em; text-transform: uppercase; color: #e4bcad; }
    .admin-auth .auth-story h1 { color: #fff5ef; font-size: clamp(34px, 4vw, 56px); font-weight: 600; letter-spacing: -.045em; line-height: 1.12; margin: 20px 0; }
    .admin-auth .auth-story p { color: #d8becd; font-size: 15px; max-width: 350px; }
    .admin-auth .auth-story::after { content: ""; width: 520px; height: 520px; position: absolute; right: -290px; bottom: -150px; border: 80px solid #d4a29f17; border-radius: 50%; box-shadow: 0 0 0 70px #d4a29f09; }
    .admin-auth .auth-story-footer { position: relative; z-index: 1; display: flex; align-items: center; gap: 10px; color: #e4bcad; font-size: 12px; }
    .admin-auth .auth-story-footer i { font-size: 20px; }
    .admin-auth .auth-form-side { display: flex; align-items: center; justify-content: center; padding: 48px 32px; }
    .admin-auth .auth-form-wrap { width: 100%; max-width: 380px; }
    .admin-auth .auth-form-wrap .auth-kicker { display: inline-flex; align-items: center; gap: 7px; padding: 6px 10px; border: 1px solid var(--admin-border); border-radius: 6px; color: #8b6579; font-size: 11px; margin-bottom: 24px; background: #fff; }
    .admin-auth .auth-form-wrap h2 { font-size: 30px; font-weight: 650; margin-bottom: 8px; }
    .admin-auth .auth-form-wrap .auth-intro { color: var(--admin-muted); margin-bottom: 30px; font-size: 13px; }
    .admin-auth .form-control { min-height: 48px; }
    .admin-auth .auth-pass-inputgroup .btn { border: 1px solid #e5d7df; background: white; color: #7c6d76; border-left: none; }
    .admin-auth .auth-submit { min-height: 46px; display: flex; align-items: center; justify-content: center; gap: 10px; }
    .admin-auth .auth-copyright { margin-top: 36px; color: #95808d; font-size: 11px; text-align: center; }
    .admin-auth .auth-mobile-brand { display: none; margin-bottom: 32px; width: 150px; }

    @media (max-width: 1199.98px) {
        .admin-ui .page-content { padding-inline: 16px; }
        .admin-ui .dashboard-stat-carousel-track > [class*="col-"] { flex-basis: 50%; max-width: 50%; }
        .admin-ui .dashboard-welcome { flex-wrap: wrap; }
        .admin-ui .analytics-page .dashboard-container { flex-wrap: wrap; padding: 24px; }
        .admin-ui .analytics-page .right-panel-controls { padding: 20px 0 0; }
    }
    @media (max-width: 767.98px) {
        .admin-ui .navbar-header { padding-right: 10px; }
        .admin-ui .workspace-label { display: none; }
        .admin-ui .page-content { padding: 90px 8px 90px; }
        .admin-ui .page-title-box { padding-bottom: 20px; }
        .admin-ui .page-title-box h4 { font-size: 22px !important; }
        .admin-ui .page-title-right { margin-top: 6px; }
        .admin-ui .card-body { padding: 18px; }
        .admin-ui .dashboard-welcome { padding: 22px; gap: 18px; }
        .admin-ui .dashboard-welcome h2 { font-size: 23px; }
        .admin-ui .dashboard-welcome .welcome-actions { flex-wrap: wrap; }
        .admin-ui .mini-stats-wid .card-body { padding: 18px 14px; }
        .admin-ui .mini-stats-wid h4 { font-size: 23px; }
        .admin-ui .mini-stats-wid .flex-shrink-0 { display: none; }
        .admin-ui .grid-container { grid-template-columns: minmax(0, 1fr); gap: 16px; }
        .admin-ui .grid-container > .card { padding: 18px; min-width: 0; }
        .admin-ui .info-row { gap: 14px; flex-wrap: wrap; }
        .admin-ui .info-value { overflow-wrap: anywhere; }
        .admin-ui .analytics-page .dashboard-container { padding: 18px; }
        .admin-ui .analytics-page .metrics-grid { gap: 12px; }
        .admin-ui .analytics-page .card { padding: 16px; }
        .admin-ui .analytics-page .behavior-grid { grid-template-columns: 1fr; gap: 14px; }
        .admin-ui .analytics-page .header-title { flex-wrap: wrap; }
        .admin-ui .modal-body, .admin-ui .modal-header { padding: 18px; }
        .admin-ui .product-modal-body { padding: 0; }
        .admin-ui .product-details-grid { grid-template-columns: minmax(0, 1fr); }
        .admin-ui .product-details-section { padding: 20px; min-width: 0; }
        .admin-ui .product-section-header { margin: -20px -20px 20px; padding: 16px 20px; }
        .admin-ui .product-detail-row { gap: 12px; flex-wrap: wrap; }
        .admin-auth .auth-shell { display: block; padding: 0; }
        .admin-auth .auth-story { display: none; }
        .admin-auth .auth-form-side { min-height: 100vh; padding: 36px 24px; }
        .admin-auth .auth-mobile-brand { display: block; }
    }
    @media (prefers-reduced-motion: reduce) {
        .admin-ui *, .admin-ui *::before, .admin-ui *::after, .admin-auth * { scroll-behavior: auto !important; animation: none !important; transition: none !important; }
    }
    @media print {
        .admin-ui .page-content { padding: 0 !important; background: #fff !important; }
        .admin-ui .dashboard-welcome .welcome-actions { display: none; }
    }
</style>
