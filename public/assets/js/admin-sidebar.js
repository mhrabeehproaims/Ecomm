(function () {
    'use strict';

    var STORAGE_KEY = 'va_admin_sidebar_collapsed';
    var DESKTOP_BP = 992;

    var sidebar = document.getElementById('va-sidebar');
    if (!sidebar) {
        return;
    }

    var body = document.body;
    var backdrop = document.getElementById('va-sidebar-backdrop');
    var collapseBtn = document.getElementById('va-sidebar-collapse-btn');
    var closeBtn = document.getElementById('va-sidebar-close-btn');
    var topbarToggleBtn = document.getElementById('vertical-menu-btn');
    var searchInput = document.getElementById('va-sidebar-search');
    var searchTrigger = document.getElementById('va-sidebar-search-trigger');
    var topbarSearchTrigger = document.getElementById('va-topbar-search-trigger');
    var searchClearBtn = document.getElementById('va-sidebar-search-clear');
    var searchKbd = document.getElementById('va-sidebar-search-kbd');
    var searchResults = document.getElementById('va-sidebar-search-results');
    var searchDataNode = document.getElementById('va-sidebar-search-data');
    var accountBtn = document.getElementById('va-sidebar-account-btn');
    var accountMenu = document.getElementById('va-sidebar-account-menu');
    var tooltipEl = document.getElementById('va-sidebar-tooltip');
    var flyoutEl = document.getElementById('va-sidebar-flyout');

    var searchItems = [];
    if (searchDataNode && searchDataNode.textContent) {
        try {
            var parsed = JSON.parse(searchDataNode.textContent);
            if (Array.isArray(parsed)) {
                searchItems = parsed;
            }
        } catch (err) {
            searchItems = [];
        }
    }

    var flyoutOwner = null;
    var flyoutCloseTimer = null;
    var flyoutPinned = false;
    var activeSearchIdx = -1;

    function isDesktop() {
        return window.innerWidth >= DESKTOP_BP;
    }

    function isCollapsed() {
        return isDesktop() && body.classList.contains('va-sidebar-collapsed');
    }

    function readCollapsedPref() {
        try {
            return window.localStorage.getItem(STORAGE_KEY) === '1';
        } catch (err) {
            return false;
        }
    }

    function writeCollapsedPref(collapsed) {
        try {
            window.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
        } catch (err) {
            // Ignore storage errors in restricted contexts.
        }
    }

    function syncCollapseUi() {
        var collapsed = body.classList.contains('va-sidebar-collapsed') && isDesktop();
        if (collapseBtn) {
            collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            var label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            collapseBtn.setAttribute('aria-label', label);
            collapseBtn.setAttribute('title', label);
        }
    }

    function setCollapsed(collapsed, persist) {
        hideTooltip();
        hideFlyout();
        closeSearchResults();
        body.classList.toggle('va-sidebar-collapsed', Boolean(collapsed) && isDesktop());
        syncCollapseUi();
        if (persist) {
            writeCollapsedPref(Boolean(collapsed));
        }
    }

    function openDrawer() {
        if (isDesktop()) {
            return;
        }
        body.classList.add('va-drawer-open');
        if (backdrop) {
            backdrop.classList.add('is-visible');
            backdrop.setAttribute('aria-hidden', 'false');
        }
        if (topbarToggleBtn) {
            topbarToggleBtn.setAttribute('aria-expanded', 'true');
        }
        window.setTimeout(function () {
            if (closeBtn) {
                closeBtn.focus();
            }
        }, 50);
    }

    function closeDrawer(restoreFocus) {
        if (!body.classList.contains('va-drawer-open')) {
            return;
        }
        body.classList.remove('va-drawer-open');
        if (backdrop) {
            backdrop.classList.remove('is-visible');
            backdrop.setAttribute('aria-hidden', 'true');
        }
        if (topbarToggleBtn) {
            topbarToggleBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                topbarToggleBtn.focus();
            }
        }
        closeSearchResults();
        closeAccountMenu();
    }

    function hideTooltip() {
        if (tooltipEl) {
            tooltipEl.hidden = true;
            tooltipEl.textContent = '';
        }
    }

    function showTooltip(target, text) {
        if (!tooltipEl || !isCollapsed() || !text) {
            return;
        }
        if (flyoutEl && !flyoutEl.hidden && flyoutOwner === target) {
            return;
        }
        var rect = target.getBoundingClientRect();
        tooltipEl.textContent = text;
        tooltipEl.hidden = false;

        var top = Math.max(8, Math.min(window.innerHeight - tooltipEl.offsetHeight - 8, rect.top + (rect.height - tooltipEl.offsetHeight) / 2));
        tooltipEl.style.left = (rect.right + 10) + 'px';
        tooltipEl.style.top = top + 'px';
    }

    function clearFlyoutTimer() {
        if (flyoutCloseTimer !== null) {
            window.clearTimeout(flyoutCloseTimer);
            flyoutCloseTimer = null;
        }
    }

    function scheduleFlyoutClose() {
        clearFlyoutTimer();
        if (flyoutPinned) {
            return;
        }
        flyoutCloseTimer = window.setTimeout(function () {
            hideFlyout();
        }, 160);
    }

    function hideFlyout() {
        clearFlyoutTimer();
        flyoutPinned = false;
        if (flyoutEl) {
            flyoutEl.hidden = true;
            flyoutEl.innerHTML = '';
        }
        if (flyoutOwner) {
            flyoutOwner.setAttribute('aria-expanded', flyoutOwner.closest('.va-sb-group')?.classList.contains('is-open') ? 'true' : 'false');
            flyoutOwner = null;
        }
    }

    function showFlyout(toggleBtn) {
        if (!flyoutEl || !isCollapsed()) {
            return;
        }
        clearFlyoutTimer();
        hideTooltip();

        var group = toggleBtn.closest('.va-sb-group');
        var subList = group ? group.querySelector('.va-sb-sub') : null;
        if (!subList) {
            return;
        }

        flyoutOwner = toggleBtn;
        toggleBtn.setAttribute('aria-expanded', 'true');

        flyoutEl.innerHTML = '';
        var title = document.createElement('div');
        title.className = 'va-sb-flyout-title';
        title.textContent = toggleBtn.getAttribute('data-va-flyout-title') || toggleBtn.textContent.trim();
        flyoutEl.appendChild(title);

        var clonedList = subList.cloneNode(true);
        flyoutEl.appendChild(clonedList);
        flyoutEl.hidden = false;

        var rect = toggleBtn.getBoundingClientRect();
        var flyHeight = flyoutEl.offsetHeight;
        var top = Math.max(10, Math.min(window.innerHeight - flyHeight - 10, rect.top - 4));
        flyoutEl.style.left = (rect.right + 8) + 'px';
        flyoutEl.style.top = top + 'px';
    }

    function toggleGroup(group, toggleBtn) {
        var willOpen = !group.classList.contains('is-open');
        if (willOpen) {
            sidebar.querySelectorAll('.va-sb-group.is-open').forEach(function (other) {
                if (other === group) {
                    return;
                }
                // Preserve active parent visibility while keeping inactive siblings tidy.
                if (other.classList.contains('is-parent-active')) {
                    return;
                }
                other.classList.remove('is-open');
                var otherBtn = other.querySelector('.va-sb-toggle');
                if (otherBtn) {
                    otherBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }
        group.classList.toggle('is-open', willOpen);
        toggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    }

    function closeAccountMenu() {
        if (!accountMenu || !accountBtn) {
            return;
        }
        accountMenu.hidden = true;
        accountBtn.setAttribute('aria-expanded', 'false');
    }

    function toggleAccountMenu() {
        if (!accountMenu || !accountBtn) {
            return;
        }
        var open = accountMenu.hidden;
        accountMenu.hidden = !open;
        accountBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        hideTooltip();
        hideFlyout();
    }

    function closeSearchResults() {
        if (!searchResults || !searchInput) {
            return;
        }
        searchResults.hidden = true;
        searchResults.innerHTML = '';
        searchInput.setAttribute('aria-expanded', 'false');
        activeSearchIdx = -1;
    }

    function updateSearchHighlight() {
        if (!searchResults) {
            return;
        }
        var options = searchResults.querySelectorAll('.va-sb-search-result');
        options.forEach(function (opt, idx) {
            var isCurrent = idx === activeSearchIdx;
            opt.classList.toggle('is-highlighted', isCurrent);
            opt.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
            if (isCurrent) {
                opt.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function renderSearchResults(query) {
        if (!searchResults || !searchInput) {
            return;
        }
        var trimmed = query.trim();
        if (searchClearBtn) {
            searchClearBtn.hidden = trimmed.length === 0;
        }
        if (searchKbd) {
            searchKbd.hidden = trimmed.length > 0;
        }
        if (!trimmed) {
            closeSearchResults();
            return;
        }

        var tokens = trimmed.toLowerCase().split(/\s+/).filter(Boolean);
        var matches = searchItems
            .map(function (item) {
                var hay = (item.keywords + ' ' + item.label + ' ' + item.context).toLowerCase();
                for (var i = 0; i < tokens.length; i += 1) {
                    if (hay.indexOf(tokens[i]) === -1) {
                        return null;
                    }
                }
                var labelLower = item.label.toLowerCase();
                var fullQuery = tokens.join(' ');
                var score = labelLower.indexOf(fullQuery) === 0 ? 3 : (labelLower.indexOf(fullQuery) !== -1 ? 2 : 1);
                return { item: item, score: score };
            })
            .filter(Boolean)
            .sort(function (a, b) {
                return b.score - a.score;
            })
            .slice(0, 14);

        searchResults.innerHTML = '';
        if (matches.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'va-sb-search-empty';
            empty.textContent = 'No matching destinations for "' + trimmed + '"';
            searchResults.appendChild(empty);
            activeSearchIdx = -1;
        } else {
            matches.forEach(function (entry, index) {
                var item = entry.item;
                var link = document.createElement('a');
                link.href = item.url;
                link.className = 'va-sb-search-result' + (index === 0 ? ' is-highlighted' : '');
                link.setAttribute('role', 'option');
                link.setAttribute('aria-selected', index === 0 ? 'true' : 'false');
                if (item.external === '1') {
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                }

                var icon = document.createElement('i');
                icon.className = item.icon || 'bx bx-right-arrow-alt';
                icon.setAttribute('aria-hidden', 'true');
                link.appendChild(icon);

                var textWrap = document.createElement('span');
                textWrap.className = 'va-sb-search-result-text';

                var labelEl = document.createElement('span');
                labelEl.className = 'va-sb-search-result-label';
                labelEl.textContent = item.label;
                textWrap.appendChild(labelEl);

                var ctxEl = document.createElement('span');
                ctxEl.className = 'va-sb-search-result-context';
                ctxEl.textContent = item.context;
                textWrap.appendChild(ctxEl);

                link.appendChild(textWrap);
                link.addEventListener('click', function () {
                    if (!isDesktop()) {
                        closeDrawer(false);
                    }
                });
                searchResults.appendChild(link);
            });
            activeSearchIdx = 0;
        }

        searchResults.hidden = false;
        searchInput.setAttribute('aria-expanded', 'true');
    }

    function openQuickSearch() {
        if (!isDesktop()) {
            openDrawer();
        } else if (isCollapsed()) {
            setCollapsed(false, true);
        }
        window.setTimeout(function () {
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }, 40);
    }

    // Initialize platform keycap hint and neutralise Skote's vertical-menu-btn double handler.
    if (searchKbd && /Mac|iPhone|iPad/i.test(navigator.platform || '')) {
        searchKbd.textContent = '⌘K';
    }
    if (window.jQuery && topbarToggleBtn) {
        window.jQuery(topbarToggleBtn).off('click');
    }
    body.classList.remove('sidebar-enable', 'vertical-collpsed');
    if (isDesktop()) {
        body.classList.toggle('va-sidebar-collapsed', readCollapsedPref());
    } else {
        body.classList.remove('va-sidebar-collapsed');
    }
    syncCollapseUi();

    if (collapseBtn) {
        collapseBtn.addEventListener('click', function () {
            setCollapsed(!body.classList.contains('va-sidebar-collapsed'), true);
        });
    }
    if (topbarToggleBtn) {
        topbarToggleBtn.setAttribute('aria-expanded', 'false');
        topbarToggleBtn.setAttribute('aria-controls', 'va-sidebar');
        topbarToggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (isDesktop()) {
                setCollapsed(!body.classList.contains('va-sidebar-collapsed'), true);
            } else if (body.classList.contains('va-drawer-open')) {
                closeDrawer(true);
            } else {
                openDrawer();
            }
        });
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            closeDrawer(true);
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', function () {
            closeDrawer(true);
        });
    }

    // Parent submenu accordion triggers & collapsed flyouts
    sidebar.querySelectorAll('.va-sb-toggle').forEach(function (toggleBtn) {
        toggleBtn.addEventListener('click', function (e) {
            if (isCollapsed()) {
                var sameOpen = flyoutEl && !flyoutEl.hidden && flyoutOwner === toggleBtn;
                if (sameOpen && (e.detail === 0 || flyoutPinned)) {
                    hideFlyout();
                } else {
                    if (!sameOpen) {
                        showFlyout(toggleBtn);
                    }
                    flyoutPinned = true;
                    if (e.detail === 0 && flyoutEl) {
                        var firstFlyLink = flyoutEl.querySelector('a');
                        if (firstFlyLink) {
                            firstFlyLink.focus();
                        }
                    }
                }
                return;
            }
            var group = toggleBtn.closest('.va-sb-group');
            if (group) {
                toggleGroup(group, toggleBtn);
            }
        });

        toggleBtn.addEventListener('mouseenter', function () {
            if (isCollapsed()) {
                if (flyoutOwner !== toggleBtn || (flyoutEl && flyoutEl.hidden)) {
                    flyoutPinned = false;
                    showFlyout(toggleBtn);
                } else {
                    clearFlyoutTimer();
                }
            }
        });
        toggleBtn.addEventListener('mouseleave', function () {
            if (isCollapsed()) {
                scheduleFlyoutClose();
            }
        });
    });

    if (flyoutEl) {
        flyoutEl.addEventListener('mouseenter', clearFlyoutTimer);
        flyoutEl.addEventListener('mouseleave', scheduleFlyoutClose);
    }

    // Accessible tooltips for icon-only rail buttons & links
    sidebar.querySelectorAll('[data-va-tooltip]').forEach(function (el) {
        if (el.classList.contains('va-sb-toggle')) {
            return;
        }
        el.addEventListener('mouseenter', function () {
            showTooltip(el, el.getAttribute('data-va-tooltip'));
        });
        el.addEventListener('mouseleave', hideTooltip);
        el.addEventListener('focus', function () {
            showTooltip(el, el.getAttribute('data-va-tooltip'));
        });
        el.addEventListener('blur', hideTooltip);
    });

    if (searchTrigger) {
        searchTrigger.addEventListener('mouseenter', function () {
            showTooltip(searchTrigger, 'Search menu (Ctrl+K)');
        });
        searchTrigger.addEventListener('mouseleave', hideTooltip);
        searchTrigger.addEventListener('click', function () {
            openQuickSearch();
        });
    }
    if (topbarSearchTrigger) {
        topbarSearchTrigger.addEventListener('click', function () {
            openQuickSearch();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            renderSearchResults(searchInput.value);
        });
        searchInput.addEventListener('focus', function () {
            if (searchInput.value.trim()) {
                renderSearchResults(searchInput.value);
            }
        });
        searchInput.addEventListener('keydown', function (e) {
            if (!searchResults || searchResults.hidden) {
                if (e.key === 'Escape' && searchInput.value) {
                    searchInput.value = '';
                    renderSearchResults('');
                    e.preventDefault();
                }
                return;
            }
            var options = searchResults.querySelectorAll('.va-sb-search-result');
            if (e.key === 'ArrowDown' && options.length > 0) {
                e.preventDefault();
                activeSearchIdx = (activeSearchIdx + 1) % options.length;
                updateSearchHighlight();
            } else if (e.key === 'ArrowUp' && options.length > 0) {
                e.preventDefault();
                activeSearchIdx = (activeSearchIdx - 1 + options.length) % options.length;
                updateSearchHighlight();
            } else if (e.key === 'Enter' && options.length > 0) {
                e.preventDefault();
                var target = options[Math.max(0, activeSearchIdx)];
                if (target) {
                    target.click();
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                searchInput.value = '';
                renderSearchResults('');
            }
        });
    }

    if (searchClearBtn && searchInput) {
        searchClearBtn.addEventListener('click', function () {
            searchInput.value = '';
            renderSearchResults('');
            searchInput.focus();
        });
    }

    if (accountBtn) {
        accountBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            toggleAccountMenu();
        });
    }

    // Close mobile drawer automatically when a destination link is selected
    sidebar.querySelectorAll('.va-sb-scroll a, .va-sb-footer a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (!isDesktop()) {
                closeDrawer(false);
            }
        });
    });

    // Global keyboard shortcuts (Ctrl+K / Cmd+K and Escape) & outside-click dismissal
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            openQuickSearch();
            return;
        }
        if (e.key === 'Escape') {
            if (accountMenu && !accountMenu.hidden) {
                closeAccountMenu();
                if (accountBtn) {
                    accountBtn.focus();
                }
                return;
            }
            if (flyoutEl && !flyoutEl.hidden) {
                var owner = flyoutOwner;
                hideFlyout();
                if (owner) {
                    owner.focus();
                }
                return;
            }
            if (searchResults && !searchResults.hidden) {
                searchInput.value = '';
                renderSearchResults('');
                return;
            }
            if (!isDesktop() && body.classList.contains('va-drawer-open')) {
                closeDrawer(true);
            }
        }
    });

    document.addEventListener('click', function (e) {
        if (accountMenu && !accountMenu.hidden && !e.target.closest('[data-va-account]')) {
            closeAccountMenu();
        }
        if (searchResults && !searchResults.hidden && !e.target.closest('.va-sb-search-wrap')) {
            closeSearchResults();
        }
        if (flyoutEl && !flyoutEl.hidden && !e.target.closest('#va-sidebar-flyout') && !e.target.closest('.va-sb-toggle')) {
            hideFlyout();
        }
    });

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(function () {
            hideTooltip();
            hideFlyout();
            if (isDesktop()) {
                body.classList.remove('va-drawer-open');
                if (backdrop) {
                    backdrop.classList.remove('is-visible');
                    backdrop.setAttribute('aria-hidden', 'true');
                }
                body.classList.toggle('va-sidebar-collapsed', readCollapsedPref());
            } else {
                body.classList.remove('va-sidebar-collapsed');
            }
            syncCollapseUi();
        }, 80);
    });

    // Ensure the active navigation link is scrolled into view inside the sidebar container
    var activeItem = sidebar.querySelector('.va-sb-scroll .va-sb-sub-link.is-active, .va-sb-scroll .va-sb-link.is-active');
    if (activeItem && typeof activeItem.scrollIntoView === 'function') {
        activeItem.scrollIntoView({ block: 'nearest' });
    }
})();
