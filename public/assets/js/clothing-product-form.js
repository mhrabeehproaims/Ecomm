(() => {
    'use strict';
    const data = window.clothingProductForm;
    const form = document.getElementById('clothing-product-form');
    if (!data || !form) return;
    const body = document.getElementById('variant-rows');
    const emptyState = document.getElementById('variant-empty');
    const rows = data.variants.map(row => ({ ...row }));
    const colours = data.colours;
    const sizes = data.sizes;
    const selected = id => Array.from(document.getElementById(id)?.selectedOptions || [], option => option.value);
    const input = (name, value, type = 'text') => {
        const el = document.createElement('input'); el.className = 'form-control form-control-sm'; el.name = name; el.type = type; el.value = value ?? '';
        if (type === 'number') { el.min = '0'; el.step = /stock/.test(name) ? '1' : '0.01'; }
        return el;
    };
    function total() {
        if (!body) return;
        const value = rows.reduce((sum, row) => sum + Number(row.variant_id ? row.stock || 0 : row.opening_stock || 0), 0);
        document.getElementById('variant-total').textContent = String(value);
        const available = document.getElementById('status').value === '1' ? rows.reduce((sum, row) => sum + (Number(row.status ?? 1) ? Number(row.variant_id ? row.stock || 0 : row.opening_stock || 0) : 0), 0) : 0;
        document.getElementById('variant-available').textContent = String(available);
    }
    function render() {
        if (!body) return;
        body.replaceChildren();
        if (emptyState) emptyState.hidden = rows.length > 0;
        rows.forEach((row, index) => {
            const tr = document.createElement('tr'); const cell = document.createElement('td');
            const colour = colours.find(c => String(c.id) === String(row.colour_id)) || (data.savedColours || []).find(c => String(c.id) === String(row.colour_id));
            const size = sizes.find(s => String(s.id) === String(row.size_id)) || (data.savedSizes || []).find(s => String(s.id) === String(row.size_id));
            if (colour?.hex) { const dot = document.createElement('span'); dot.className = 'colour-dot'; dot.style.backgroundColor = colour.hex; cell.append(dot); }
            cell.append(document.createTextNode(`${colour?.name || 'Default colour'} / ${size?.name || 'Default size'}`));
            for (const key of ['variant_id', 'colour_id', 'size_id']) if (row[key]) { const hidden = input(`variants[${index}][${key}]`, row[key]); hidden.type = 'hidden'; cell.append(hidden); }
            tr.append(cell);
            for (const field of ['sku', 'barcode', 'opening_stock', 'minimum_stock', 'mrp', 'retail', 'wholesale', 'special_price', 'status']) {
                const td = document.createElement('td');
                if (field === 'opening_stock' && row.variant_id) { td.textContent = String(row.stock ?? 0); tr.append(td); continue; }
                let el;
                if (field === 'status') {
                    el = document.createElement('select'); el.className = 'form-select form-select-sm'; el.name = `variants[${index}][status]`;
                    for (const [value, label] of [[1, 'Active'], [0, 'Inactive']]) { const option = new Option(label, String(value)); el.add(option); }
                    el.value = String(Number(row.status ?? 1));
                } else {
                    el = input(`variants[${index}][${field}]`, row[field], ['sku','barcode'].includes(field) ? 'text' : 'number');
                    if (field === 'sku') el.required = true;
                    if (field === 'minimum_stock') { el.required = true; if (row[field] == null) el.value = '0'; }
                    if (['mrp','retail','wholesale','special_price'].includes(field)) el.placeholder = 'Inherit';
                }
                el.setAttribute('aria-label', `${field.replaceAll('_',' ')} for ${colour?.name || 'default'} ${size?.name || ''}`);
                el.addEventListener('input', () => { row[field] = el.value; total(); }); td.append(el); tr.append(td);
            }
            const td = document.createElement('td');
            if (!row.variant_id) { const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-sm btn-outline-danger'; remove.textContent = 'Remove'; remove.onclick = () => { rows.splice(index, 1); render(); }; td.append(remove); }
            else td.textContent = 'Saved';
            tr.append(td); body.append(tr);
        }); total();
    }
    document.getElementById('generate-variants')?.addEventListener('click', () => {
        const cs = selected('variant-colours'), ss = selected('variant-sizes');
        const style = (document.getElementById('style_code').value || document.getElementById('product_name').value || 'VAN').toUpperCase().replace(/[^A-Z0-9_-]/g, '-').slice(0,65);
        for (const colour of cs.length ? cs : [null]) for (const size of ss.length ? ss : [null]) {
            if (!rows.some(r => String(r.colour_id || '') === String(colour || '') && String(r.size_id || '') === String(size || ''))) rows.push({ colour_id: colour, size_id: size, sku: `${style}-${colour || 'D'}-${size || 'D'}`, opening_stock: 0, minimum_stock: 0, status: 1 });
        } render();
    });
    document.querySelectorAll('[data-bulk]').forEach(button => button.addEventListener('click', () => {
        const field = button.dataset.bulk; const value = document.getElementById(field === 'opening_stock' ? 'bulk-stock' : 'bulk-minimum').value;
        if (value === '' || !Number.isInteger(Number(value)) || Number(value) < 0) return;
        rows.forEach(row => { if (field !== 'opening_stock' || !row.variant_id) row[field] = value; }); render();
    }));
    document.getElementById('bulk-price-apply')?.addEventListener('click', () => { const field = document.getElementById('bulk-price-field').value; const value = document.getElementById('bulk-price').value; rows.forEach(row => row[field] = value); render(); });
    function categoryChanged() {
        const category = document.getElementById('category').value; const sub = document.getElementById('subcategory'); const current = sub.value;
        sub.replaceChildren(new Option('Select subcategory',''));
        data.subcategories.filter(s => String(s.cat_id) === category).forEach(s => sub.add(new Option(s.subCat_name,String(s.subCat_id)))); sub.value = current;
        const profile = data.categories.find(c => String(c.id) === category)?.fields;
        document.querySelectorAll('[data-clothing-field]').forEach(el => { el.hidden = Boolean(profile?.visible && !profile.visible.includes(el.dataset.clothingField)); });
    }
    document.getElementById('category').addEventListener('change',categoryChanged); categoryChanged();
    document.getElementById('status').addEventListener('change', total);
    function filterSizes() {
        const group = document.getElementById('size_group_id').value;
        document.querySelectorAll('#variant-sizes option').forEach(option => { option.disabled = Boolean(group && option.dataset.group !== group); if (option.disabled) option.selected = false; });
        document.querySelectorAll('#size_chart_id option').forEach(option => { const chart = data.charts.find(c => String(c.id) === option.value); option.disabled = Boolean(chart && group && String(chart.size_group_id) !== group); });
        if (document.getElementById('size_chart_id').selectedOptions[0]?.disabled) document.getElementById('size_chart_id').value = '';
    }
    document.getElementById('size_group_id').addEventListener('change', filterSizes);
    filterSizes();
    function previews(id, target, metadata) {
        const fileInput = document.getElementById(id);
        if (!fileInput) return;
        const dropzone = fileInput.closest('.cf-dropzone');
        if (dropzone) {
            ['dragenter', 'dragover'].forEach(evt => dropzone.addEventListener(evt, () => dropzone.classList.add('is-dragover')));
            ['dragleave', 'drop'].forEach(evt => dropzone.addEventListener(evt, () => dropzone.classList.remove('is-dragover')));
        }
        fileInput.addEventListener('change', event => {
            const container = document.getElementById(target); container.replaceChildren();
            Array.from(event.target.files).forEach((file,index) => {
                const box = document.createElement('div'); box.className = 'col-md-4 col-sm-6';
                const card = document.createElement('div'); card.className = 'cf-media-card';
                const thumbWrap = document.createElement('div'); thumbWrap.className = 'cf-media-thumb-wrap';
                const image = document.createElement('img'); image.className = 'catalogue-image'; image.alt = file.name; const url = URL.createObjectURL(file); image.src = url; image.onload = () => URL.revokeObjectURL(url);
                const meta = document.createElement('div'); meta.className = 'min-w-0';
                const badge = document.createElement('span'); badge.className = 'badge bg-primary-subtle text-primary mb-1'; badge.textContent = 'Pending upload';
                const fileName = document.createElement('div'); fileName.className = 'small text-muted text-truncate'; fileName.textContent = file.name;
                meta.append(badge, fileName); thumbWrap.append(image, meta); card.append(thumbWrap);
                if (metadata) {
                    const alt = input(`new_images_meta[${index}][alt_text]`,file.name); alt.setAttribute('aria-label','New image alt text'); alt.className = 'form-control'; card.append(alt);
                    const select = document.createElement('select'); select.name = `new_images_meta[${index}][colour_id]`; select.className = 'form-select'; select.setAttribute('aria-label','New image colour'); select.add(new Option('Parent gallery','')); colours.forEach(c => select.add(new Option(c.name,String(c.id)))); card.append(select);
                }
                box.append(card); container.append(box);
            });
        });
    }
    const navLinks = Array.from(document.querySelectorAll('.cf-nav-link'));
    if (navLinks.length && 'IntersectionObserver' in window) {
        const setActiveNav = id => navLinks.forEach(link => link.classList.toggle('is-active', link.getAttribute('href') === `#${id}`));
        navLinks.forEach(link => link.addEventListener('click', () => setActiveNav(link.getAttribute('href').slice(1))));
        const observer = new IntersectionObserver(entries => {
            const visible = entries.find(entry => entry.isIntersecting);
            if (visible) setActiveNav(visible.target.id);
        }, { rootMargin: '-22% 0px -68% 0px' });
        document.querySelectorAll('.cf-section[id]').forEach(section => observer.observe(section));
    }
    previews('product_images','new-image-previews',true); previews('desc_images','description-previews',false);
    form.addEventListener('submit', event => {
        if (form.dataset.saving) { event.preventDefault(); return; }
        if (!form.reportValidity()) { event.preventDefault(); return; }
        form.dataset.saving = '1'; const button = document.getElementById('save-product'); button.disabled = true; button.textContent = 'Saving…'; button.setAttribute('aria-busy','true');
    });
    if (window.jQuery?.fn.select2) {
        window.jQuery('.master-select, #variant-sizes, #variant-colours').select2({ width:'100%' });
        window.jQuery('#category').on('change',categoryChanged);
        window.jQuery('#size_group_id').on('change', filterSizes);
        window.jQuery('#status').on('change', total);
    }
    render();
})();
