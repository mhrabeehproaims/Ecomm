@php
    $navUser = auth()->user();
    $unreadCount = (int) ($notificationCount ?? 0);
    $sidebarNav = \App\Support\AdminNavigation::forUser($navUser, request(), $unreadCount);
    $utilities = $sidebarNav['utilities'];
    $brandHref = $navUser && \Illuminate\Support\Facades\Gate::forUser($navUser)->allows('view-dashboard')
        ? route('home')
        : route('admin.profile');
    $userName = $navUser?->name ?? 'Administrator';
    $userInitials = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($userName), 0, 2) ?: 'AD');
@endphp

<div id="va-sidebar-backdrop" class="va-sidebar-backdrop" aria-hidden="true"></div>

<aside id="va-sidebar" class="va-sidebar" aria-label="Admin Navigation">
    {{-- Header: Integrated Brand Identity + Collapse / Mobile Close Controls --}}
    <div class="va-sb-header">
        <a href="{{ $brandHref }}" class="va-sb-brand" title="Vanthara Commerce Admin">
            <span class="va-sb-brand-expanded">
                <img src="{{ asset('assets/logo/vantara_logo.png') }}" alt="Vanthara" class="va-sb-logo-img">
                <span class="va-sb-brand-sub">Atelier &amp; Commerce</span>
            </span>
            <span class="va-sb-brand-collapsed" aria-hidden="true">
                <img src="{{ asset('assets/logo/vantara_favicon.png') }}" alt="Vanthara" class="va-sb-favicon-img">
            </span>
        </a>

        <button type="button"
                id="va-sidebar-collapse-btn"
                class="va-sb-icon-btn va-sb-collapse-btn"
                aria-label="Collapse sidebar"
                aria-expanded="true"
                aria-controls="va-sidebar"
                title="Collapse sidebar">
            <i class="bx bx-dock-left" aria-hidden="true"></i>
        </button>

        <button type="button"
                id="va-sidebar-close-btn"
                class="va-sb-icon-btn va-sb-close-btn"
                aria-label="Close navigation menu"
                title="Close navigation">
            <i class="bx bx-x" aria-hidden="true"></i>
        </button>
    </div>

    {{-- Quick Navigation Search --}}
    <div class="va-sb-search-wrap">
        <div class="va-sb-search-field">
            <button type="button"
                    id="va-sidebar-search-trigger"
                    class="va-sb-search-icon-btn"
                    aria-label="Search navigation menu"
                    title="Search menu (Ctrl+K)">
                <i class="bx bx-search" aria-hidden="true"></i>
            </button>
            <input type="search"
                   id="va-sidebar-search"
                   class="va-sb-search-input"
                   placeholder="Search menu..."
                   aria-label="Search navigation menu"
                   aria-autocomplete="list"
                   aria-controls="va-sidebar-search-results"
                   aria-expanded="false"
                   autocomplete="off"
                   spellcheck="false">
            <button type="button"
                    id="va-sidebar-search-clear"
                    class="va-sb-search-clear"
                    aria-label="Clear search"
                    hidden>
                <i class="bx bx-x" aria-hidden="true"></i>
            </button>
            <kbd id="va-sidebar-search-kbd" class="va-sb-kbd" aria-hidden="true">Ctrl K</kbd>
        </div>
        <div id="va-sidebar-search-results"
             class="va-sb-search-results"
             role="listbox"
             aria-label="Matching navigation destinations"
             hidden></div>
    </div>

    {{-- Independently Scrollable Navigation Tree --}}
    <nav class="va-sb-scroll" aria-label="Primary sections">
        @foreach ($sidebarNav['sections'] as $sectionIndex => $section)
            <div class="va-sb-section {{ $sectionIndex > 0 ? 'has-divider' : '' }}">
                <div class="va-sb-section-title" aria-hidden="true">{{ $section['label'] }}</div>
                <ul class="va-sb-list" role="list">
                    @foreach ($section['items'] as $item)
                        @if ($item['type'] === 'link')
                            <li class="va-sb-item">
                                <a href="{{ $item['url'] }}"
                                   class="va-sb-link {{ $item['active'] ? 'is-active' : '' }}"
                                   @if ($item['active']) aria-current="page" @endif
                                   data-va-tooltip="{{ $item['label'] }}">
                                    <i class="{{ $item['icon'] }} va-sb-link-icon" aria-hidden="true"></i>
                                    <span class="va-sb-link-label">{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @else
                            @php
                                $subId = 'va-sub-' . $item['id'];
                                $hasSubgroups = collect($item['children'])->contains(fn ($c) => ! empty($c['subgroup']));
                                $lastSubgroup = null;
                            @endphp
                            <li class="va-sb-item va-sb-group {{ $item['active'] ? 'is-open is-parent-active' : '' }}"
                                data-va-group="{{ $item['id'] }}">
                                <button type="button"
                                        class="va-sb-link va-sb-toggle {{ $item['active'] ? 'is-parent-active' : '' }}"
                                        aria-expanded="{{ $item['active'] ? 'true' : 'false' }}"
                                        aria-controls="{{ $subId }}"
                                        data-va-tooltip="{{ $item['label'] }}"
                                        data-va-flyout-title="{{ $item['label'] }}">
                                    <i class="{{ $item['icon'] }} va-sb-link-icon" aria-hidden="true"></i>
                                    <span class="va-sb-link-label">{{ $item['label'] }}</span>
                                    <i class="bx bx-chevron-right va-sb-chevron" aria-hidden="true"></i>
                                </button>

                                <div class="va-sb-sub-wrap" id="{{ $subId }}">
                                    <div class="va-sb-sub-inner">
                                        <ul class="va-sb-sub {{ $hasSubgroups ? 'has-subgroups' : '' }}" role="list">
                                            @foreach ($item['children'] as $child)
                                                @if (! empty($child['subgroup']) && $child['subgroup'] !== $lastSubgroup)
                                                    @php $lastSubgroup = $child['subgroup']; @endphp
                                                    <li class="va-sb-subgroup-heading" role="presentation">{{ $child['subgroup'] }}</li>
                                                @endif
                                                <li class="va-sb-sub-item">
                                                    <a href="{{ $child['url'] }}"
                                                       class="va-sb-sub-link {{ $child['active'] ? 'is-active' : '' }}"
                                                       @if ($child['active']) aria-current="page" @endif>
                                                        <span class="va-sb-sub-dot" aria-hidden="true"></span>
                                                        <span class="va-sb-sub-label">{{ $child['label'] }}</span>
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    {{-- Visually Separated Utility Footer --}}
    <div class="va-sb-footer">
        <div class="va-sb-utility-links">
            @if (! empty($utilities['notifications']))
                @php $notif = $utilities['notifications']; @endphp
                <a href="{{ $notif['url'] }}"
                   class="va-sb-link va-sb-utility-link {{ $notif['active'] ? 'is-active' : '' }}"
                   @if ($notif['active']) aria-current="page" @endif
                   data-va-tooltip="Notifications{{ ! empty($notif['badge']) ? ' (' . $notif['badge'] . ')' : '' }}">
                    <i class="{{ $notif['icon'] }} va-sb-link-icon" aria-hidden="true"></i>
                    <span class="va-sb-link-label">Notifications</span>
                    @if (! empty($notif['badge']))
                        <span class="va-sb-badge" aria-label="{{ $notif['badge'] }} unread notifications">{{ $notif['badge'] }}</span>
                    @endif
                </a>
            @endif

            @if (! empty($utilities['storefront']))
                @php $storefront = $utilities['storefront']; @endphp
                <a href="{{ $storefront['url'] }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="va-sb-link va-sb-utility-link va-sb-storefront-link"
                   data-va-tooltip="Visit Storefront (opens new tab)">
                    <i class="{{ $storefront['icon'] }} va-sb-link-icon" aria-hidden="true"></i>
                    <span class="va-sb-link-label">{{ $storefront['label'] }}</span>
                    <i class="bx bx-link-external va-sb-ext-icon" aria-hidden="true"></i>
                </a>
            @endif
        </div>

        @if ($navUser)
            <div class="va-sb-account" data-va-account>
                <div id="va-sidebar-account-menu"
                     class="va-sb-account-menu"
                     role="menu"
                     aria-label="Administrator account menu"
                     hidden>
                    <a href="{{ route('admin.profile') }}"
                       class="va-sb-account-item {{ $utilities['profile']['active'] ?? false ? 'is-active' : '' }}"
                       role="menuitem">
                        <i class="bx bx-user" aria-hidden="true"></i>
                        <span>Administrator Profile</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="va-sb-logout-form">
                        @csrf
                        <button type="submit" class="va-sb-account-item is-danger" role="menuitem">
                            <i class="bx bx-log-out" aria-hidden="true"></i>
                            <span>Logout</span>
                        </button>
                    </form>
                </div>

                <button type="button"
                        id="va-sidebar-account-btn"
                        class="va-sb-account-trigger"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-controls="va-sidebar-account-menu"
                        data-va-tooltip="{{ $userName }} · Account settings">
                    <span class="va-sb-avatar" aria-hidden="true">{{ $userInitials }}</span>
                    <span class="va-sb-account-meta">
                        <span class="va-sb-account-name">{{ $userName }}</span>
                        <span class="va-sb-account-role">Account settings</span>
                    </span>
                    <i class="bx bx-chevron-up va-sb-account-caret" aria-hidden="true"></i>
                </button>
            </div>
        @endif
    </div>

    {{-- Floating Tooltips & Submenu Flyouts for Collapsed Desktop Rail --}}
    <div id="va-sidebar-tooltip" class="va-sb-tooltip" role="tooltip" hidden></div>
    <div id="va-sidebar-flyout" class="va-sb-flyout" role="region" aria-label="Collapsed menu group" hidden></div>

    <script type="application/json" id="va-sidebar-search-data">@json($sidebarNav['search'])</script>
</aside>
