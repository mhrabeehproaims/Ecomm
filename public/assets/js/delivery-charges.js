(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const modalEl = document.getElementById('delivery-rate-modal');
    const modal = modalEl && window.bootstrap ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('delivery-rate-form');
    const errorBox = document.getElementById('rate-form-error');
    const titleEl = document.getElementById('delivery-rate-modal-title');
    const nameInput = document.getElementById('rate_name');
    const minInput = document.getElementById('rate_min_km');
    const maxInput = document.getElementById('rate_max_km');
    const chargeInput = document.getElementById('rate_charge_inr');
    const activeInput = document.getElementById('rate_is_active');
    const submitBtn = document.getElementById('save-rate-submit-btn');

    let editUrl = null;

    function showError(message) {
        if (!errorBox) return;
        errorBox.textContent = message;
        errorBox.classList.remove('d-none');
    }

    function clearError() {
        if (!errorBox) return;
        errorBox.textContent = '';
        errorBox.classList.add('d-none');
    }

    document.getElementById('add-delivery-rate-btn')?.addEventListener('click', () => {
        editUrl = null;
        clearError();
        if (titleEl) titleEl.textContent = 'Add Delivery Charge Rule';
        form?.reset();
        if (activeInput) activeInput.checked = true;
        modal?.show();
    });

    document.querySelectorAll('.edit-rate-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            editUrl = btn.dataset.url || null;
            clearError();
            if (titleEl) titleEl.textContent = 'Edit Delivery Charge Rule';
            if (nameInput) nameInput.value = btn.dataset.name || '';
            if (minInput) minInput.value = btn.dataset.minKm || '';
            if (maxInput) maxInput.value = btn.dataset.maxKm || '';
            if (chargeInput) chargeInput.value = btn.dataset.chargeInr || '';
            if (activeInput) activeInput.checked = btn.dataset.active === '1';
            modal?.show();
        });
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearError();
        if (submitBtn) submitBtn.disabled = true;
        try {
            const url = editUrl || form.dataset.storeUrl;
            const method = editUrl ? 'PUT' : 'POST';
            const response = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    name: nameInput?.value || '',
                    min_distance_km: minInput?.value || '',
                    max_distance_km: maxInput?.value || '',
                    charge_inr: chargeInput?.value || '',
                    is_active: activeInput?.checked ? 1 : 0,
                }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                showError(firstError || data.message || 'Unable to save delivery charge rule.');
                return;
            }
            window.location.reload();
        } catch {
            showError('A network error interrupted saving the delivery charge rule.');
        } finally {
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    document.querySelectorAll('.toggle-rate-status').forEach(toggle => {
        toggle.addEventListener('change', async () => {
            const url = toggle.dataset.url;
            if (!url) return;
            toggle.disabled = true;
            try {
                const response = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    toggle.checked = !toggle.checked;
                    const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                    alert(firstError || data.message || 'Could not update delivery rate status.');
                    return;
                }
                window.location.reload();
            } catch {
                toggle.checked = !toggle.checked;
                alert('A network error interrupted updating the status.');
            } finally {
                toggle.disabled = false;
            }
        });
    });

    document.querySelectorAll('.delete-rate-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            const url = btn.dataset.url;
            const rateName = btn.dataset.name || 'this rate';
            if (!url || !window.confirm(`Delete "${rateName}"? Existing historical orders will not be affected.`)) {
                return;
            }
            btn.disabled = true;
            try {
                const response = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                });
                if (!response.ok) {
                    alert('Unable to delete this delivery charge rule.');
                    return;
                }
                window.location.reload();
            } finally {
                btn.disabled = false;
            }
        });
    });

    const searchInput = document.getElementById('rate-search-input');
    searchInput?.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        document.querySelectorAll('#delivery-rates-table tbody tr[data-rate-row]').forEach(row => {
            const hay = row.dataset.search || '';
            row.style.display = !q || hay.includes(q) ? '' : 'none';
        });
    });

    const latInput = document.getElementById('dispatch_latitude');
    const lngInput = document.getElementById('dispatch_longitude');
    const picker = document.getElementById('dispatch-coordinate-picker');
    const readout = document.getElementById('dispatch-pin-readout');
    const dot = document.getElementById('dispatch-pin-dot');
    const feedback = document.getElementById('dispatch-picker-feedback');

    function syncPin(lat, lng) {
        if (!readout || !dot || Number.isNaN(lat) || Number.isNaN(lng)) return;
        readout.textContent = `Pinned: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
        const xPct = Math.max(4, Math.min(96, ((lng - 68) / (97 - 68)) * 100));
        const yPct = Math.max(6, Math.min(94, ((37 - lat) / (37 - 6)) * 100));
        dot.style.left = `${xPct}%`;
        dot.style.top = `${yPct}%`;
        dot.style.display = 'block';
    }

    picker?.addEventListener('click', (event) => {
        const rect = picker.getBoundingClientRect();
        const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
        const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
        const lat = Number((37 - y * (37 - 6)).toFixed(6));
        const lng = Number((68 + x * (97 - 68)).toFixed(6));
        if (latInput) latInput.value = String(lat);
        if (lngInput) lngInput.value = String(lng);
        syncPin(lat, lng);
        if (feedback) feedback.textContent = 'Coordinates updated from map grid. Review and save settings.';
    });

    [latInput, lngInput].forEach(el => el?.addEventListener('input', () => {
        const lat = parseFloat(latInput?.value || '');
        const lng = parseFloat(lngInput?.value || '');
        if (!Number.isNaN(lat) && !Number.isNaN(lng)) syncPin(lat, lng);
    }));

    document.getElementById('use-browser-dispatch-location')?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            if (feedback) feedback.textContent = 'Browser geolocation is unavailable. Enter latitude and longitude manually.';
            return;
        }
        if (feedback) feedback.textContent = 'Requesting current device location...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = Number(pos.coords.latitude.toFixed(6));
                const lng = Number(pos.coords.longitude.toFixed(6));
                if (latInput) latInput.value = String(lat);
                if (lngInput) lngInput.value = String(lng);
                syncPin(lat, lng);
                if (feedback) feedback.textContent = 'Device coordinates loaded. Confirm they match your dispatch location before saving.';
            },
            () => {
                if (feedback) feedback.textContent = 'Location access was declined or unavailable. Enter coordinates manually.';
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    });
})();
