(function () {
    'use strict';

    var root = document.getElementById('va-analytics-workspace');
    if (!root) {
        return;
    }

    if (window.Chart && window.Chart.defaults && window.Chart.defaults.font) {
        window.Chart.defaults.font.family = "'Poppins', system-ui, sans-serif";
        window.Chart.defaults.font.size = 12;
        window.Chart.defaults.font.weight = '400';
    }
    var chartInstances = [];
    var liveTimer = null;
    var liveRetryDelay = 15000;
    var tabController = null;

    function destroyCharts() {
        while (chartInstances.length > 0) {
            var inst = chartInstances.pop();
            try {
                inst.destroy();
            } catch (err) {}
        }
    }

    function formatInr(val) {
        var num = Number(val || 0);
        return '₹' + num.toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    function initCharts(container) {
        if (typeof window.Chart === 'undefined') {
            return;
        }
        destroyCharts();

        container.querySelectorAll('script[type="application/json"][data-va-chart]').forEach(function (scriptEl) {
            var canvasId = scriptEl.getAttribute('data-va-chart');
            var canvas = document.getElementById(canvasId);
            if (!canvas || !scriptEl.textContent) {
                return;
            }
            var spec;
            try {
                spec = JSON.parse(scriptEl.textContent);
            } catch (e) {
                return;
            }
            var ctx = canvas.getContext('2d');
            if (!ctx) {
                return;
            }

            var chartType = spec.type || 'line';
            var labels = spec.labels || [];
            var datasets = (spec.datasets || []).map(function (ds) {
                if (chartType === 'line' && ds.fillGradient) {
                    var grad = ctx.createLinearGradient(0, 0, 0, canvas.height || 240);
                    grad.addColorStop(0, 'rgba(128, 11, 69, 0.16)');
                    grad.addColorStop(1, 'rgba(128, 11, 69, 0.01)');
                    ds.backgroundColor = grad;
                }
                return ds;
            });

            var isDoughnut = chartType === 'doughnut';
            var isHorizontal = spec.horizontal === true;

            var chart = new window.Chart(ctx, {
                type: chartType,
                data: { labels: labels, datasets: datasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: isHorizontal ? 'y' : 'x',
                    cutout: isDoughnut ? '72%' : undefined,
                    plugins: {
                        legend: {
                            display: Boolean(spec.legend),
                            position: 'bottom',
                            labels: {
                                usePointStyle: true,
                                padding: 14,
                                font: { family: "'Poppins', system-ui, sans-serif", size: 12 },
                                color: '#25232b',
                            },
                        },
                        tooltip: {
                            backgroundColor: '#281c28',
                            titlefont: { family: "'Poppins', system-ui, sans-serif", size: 12, weight: '600' },
                            bodyFont: { family: "'Poppins', system-ui, sans-serif", size: 12 },
                            padding: 10,
                            cornerRadius: 8,
                            callbacks: spec.currency ? {
                                label: function (context) {
                                    var label = context.dataset.label ? context.dataset.label + ': ' : '';
                                    var val = isHorizontal ? context.parsed.x : context.parsed.y;
                                    return label + formatInr(val);
                                },
                            } : undefined,
                        },
                    },
                    scales: isDoughnut ? undefined : (isHorizontal ? {
                        x: {
                            beginAtZero: true,
                            grid: { color: 'rgba(37, 35, 43, 0.06)' },
                            border: { display: false },
                            ticks: {
                                precision: 0,
                                color: '#81767c',
                                font: { family: "'Poppins', system-ui, sans-serif", size: 12 },
                            },
                        },
                        y: {
                            type: 'category',
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                color: '#25232b',
                                font: { family: "'Poppins', system-ui, sans-serif", size: 12, weight: '600' },
                            },
                        },
                    } : {
                        x: {
                            grid: { display: false, color: 'rgba(37, 35, 43, 0.06)' },
                            border: { display: false },
                            ticks: {
                                color: '#81767c',
                                font: { family: "'Poppins', system-ui, sans-serif", size: 12 },
                            },
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(37, 35, 43, 0.06)' },
                            border: { display: false },
                            ticks: {
                                color: '#81767c',
                                font: { family: "'Poppins', system-ui, sans-serif", size: 12 },
                                callback: spec.currency ? function (value) {
                                    if (value >= 1000) {
                                        return '₹' + Math.round(value / 1000) + 'k';
                                    }
                                    return '₹' + value;
                                } : undefined,
                            },
                        },
                    }),
                },
            });

            chartInstances.push(chart);
        });
    }

    function stopLivePolling() {
        if (liveTimer) {
            window.clearTimeout(liveTimer);
            liveTimer = null;
        }
    }

    function updateLiveStatus(statusText, isStale) {
        document.querySelectorAll('[data-va-live-status]').forEach(function (el) {
            el.textContent = statusText;
            el.classList.toggle('is-stale', Boolean(isStale));
        });
        document.querySelectorAll('[data-va-live-dot]').forEach(function (dot) {
            dot.classList.toggle('is-stale', Boolean(isStale));
        });
    }

    function applyLiveJson(payload) {
        if (!payload || typeof payload !== 'object') {
            return;
        }
        var map = {
            active_visitors: payload.active_visitors,
            active_authenticated_customers: payload.active_authenticated_customers,
            visitors_today: payload.visitors_today,
            active_shopping_sessions: payload.active_shopping_sessions,
            active_carts: payload.active_carts,
            checking_out: payload.checking_out,
            purchases_today: payload.purchases_today !== null && payload.purchases_today !== undefined ? payload.purchases_today : '—',
        };
        Object.keys(map).forEach(function (key) {
            document.querySelectorAll('[data-va-live-metric="' + key + '"]').forEach(function (el) {
                el.textContent = String(map[key]);
            });
        });
        if (payload.refreshed_at) {
            document.querySelectorAll('[data-va-live-timestamp]').forEach(function (el) {
                el.textContent = payload.refreshed_at;
            });
        }
    }

    function pollLive() {
        stopLivePolling();
        var liveUrl = root.getAttribute('data-live-url');
        if (!liveUrl) {
            return;
        }
        if (document.visibilityState === 'hidden') {
            liveTimer = window.setTimeout(pollLive, 15000);
            return;
        }

        fetch(liveUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.json();
            })
            .then(function (data) {
                applyLiveJson(data);
                updateLiveStatus('Updated · ' + (data.refreshed_at || 'Just now'), false);
                liveRetryDelay = 15000;
                liveTimer = window.setTimeout(pollLive, liveRetryDelay);
            })
            .catch(function () {
                updateLiveStatus('Stale / disconnected — retrying automatically', true);
                liveRetryDelay = Math.min(60000, liveRetryDelay * 2);
                liveTimer = window.setTimeout(pollLive, liveRetryDelay);
            });
    }

    function setupPresetControls() {
        var presetSelect = document.getElementById('va-filter-preset');
        var customInputs = document.getElementById('va-custom-dates');
        if (presetSelect && customInputs) {
            var toggleCustom = function () {
                var isCustom = presetSelect.value === 'custom';
                customInputs.classList.toggle('d-none', !isCustom);
            };
            presetSelect.addEventListener('change', toggleCustom);
            toggleCustom();
        }
    }

    function bindTabEvents() {
        var panel = document.getElementById('va-analytics-tab-panel');
        var filterForm = document.getElementById('va-analytics-filter-form');
        var tabInput = document.getElementById('va-filter-tab-input');

        document.querySelectorAll('[data-va-tab]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var targetTab = btn.getAttribute('data-va-tab');
                if (!targetTab || !panel) {
                    return;
                }
                if (tabInput) {
                    tabInput.value = targetTab;
                }

                document.querySelectorAll('[data-va-tab]').forEach(function (other) {
                    var active = other.getAttribute('data-va-tab') === targetTab;
                    other.classList.toggle('is-active', active);
                    other.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                var params = filterForm ? new URLSearchParams(new FormData(filterForm)) : new URLSearchParams(window.location.search);
                params.set('tab', targetTab);
                var tabUrl = btn.getAttribute('data-tab-url') + '?' + params.toString();

                panel.innerHTML = '<div class="va-analytics-skeleton card"><div class="card-body"><div class="va-skel-line is-lg"></div><div class="va-skel-line"></div><div class="va-skel-line is-sm"></div></div></div>';
                destroyCharts();

                if (tabController) {
                    tabController.abort();
                }
                tabController = new AbortController();

                fetch(tabUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store', signal: tabController.signal })
                    .then(function (res) {
                        if (!res.ok) {
                            throw new Error('Status ' + res.status);
                        }
                        return res.text();
                    })
                    .then(function (html) {
                        panel.innerHTML = html;
                        initCharts(panel);
                        var nextUrl = window.location.pathname + '?' + params.toString();
                        window.history.replaceState(null, '', nextUrl);
                        root.setAttribute('data-active-tab', targetTab);
                        if (targetTab === 'live' || targetTab === 'overview') {
                            liveRetryDelay = 15000;
                            pollLive();
                        } else {
                            stopLivePolling();
                        }
                        bindInlineTriggers(panel);
                    })
                    .catch(function (err) {
                        if (err && err.name === 'AbortError') {
                            return;
                        }
                        panel.innerHTML = '<div class="card"><div class="card-body text-center py-5"><i class="bx bx-error-circle fs-1 text-danger mb-2"></i><h5>Unable to load this report section</h5><p class="text-muted small mb-3">' + String(err.message || 'Network interruption') + '</p><button type="button" class="btn btn-primary btn-sm" id="va-retry-tab-btn">Retry</button></div></div>';
                        var retry = document.getElementById('va-retry-tab-btn');
                        if (retry) {
                            retry.addEventListener('click', function () { btn.click(); });
                        }
                    });
            });
        });
    }

    function bindInlineTriggers(scope) {
        scope.querySelectorAll('[data-va-switch-tab]').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                var dest = link.getAttribute('data-va-switch-tab');
                var btn = document.querySelector('[data-va-tab="' + dest + '"]');
                if (btn) {
                    btn.click();
                }
            });
        });

        var manualLiveBtn = scope.querySelector('#va-live-manual-refresh');
        if (manualLiveBtn) {
            manualLiveBtn.addEventListener('click', function () {
                pollLive();
            });
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            var active = root.getAttribute('data-active-tab');
            if (active === 'live' || active === 'overview') {
                pollLive();
            }
        }
    });

    setupPresetControls();
    bindTabEvents();
    var initialPanel = document.getElementById('va-analytics-tab-panel');
    if (initialPanel) {
        initCharts(initialPanel);
        bindInlineTriggers(initialPanel);
    }

    var startTab = root.getAttribute('data-active-tab');
    if (startTab === 'live' || startTab === 'overview') {
        liveTimer = window.setTimeout(pollLive, 15000);
    }
})();


