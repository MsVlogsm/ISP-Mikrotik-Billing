(function () {
    'use strict';

    const shell = document.querySelector('.dashboard-shell[data-layout-endpoint]');
    if (!shell) return;

    const editor = document.getElementById('dashboardLayoutEditor');
    const toggle = document.getElementById('dashboardLayoutToggle');
    const controls = document.getElementById('dashboardLayoutControls');
    const status = document.getElementById('dashboardLayoutStatus');
    const preview = document.getElementById('dashboardLayoutPreview');
    const apply = document.getElementById('dashboardLayoutApply');
    const reset = document.getElementById('dashboardLayoutReset');
    const grid = document.getElementById('dashboardMasonryPanels');
    if (!editor || !toggle || !controls || !grid) return;

    const tones = ['default', 'blue', 'cyan', 'green', 'amber', 'purple', 'red'];
    const spans = [1, 2];
    let saved = null;
    let previewing = false;
    let dragging = null;

    const dashboardType = shell.classList.contains('dashboard-view-business') ? 'business'
        : (shell.classList.contains('dashboard-view-network') ? 'network' : 'main');
    const allowedSections = dashboardType === 'business' ? ['business', 'finance']
        : (dashboardType === 'network' ? ['network'] : ['operations', 'business', 'finance', 'network']);
    const widgets = () => Array.from(grid.querySelectorAll('[data-dashboard-widget]'))
        .filter(node => allowedSections.includes(node.dataset.dashboardSection));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const say = message => { if (status) status.textContent = message; };
    const keyOf = node => node.dataset.dashboardWidget;

    function snapshot() {
        const data = {};
        widgets().forEach((node, order) => {
            data[keyOf(node)] = {
                visible: !node.hidden,
                order,
                span: Number(node.dataset.layoutSpan || 1),
                tone: node.dataset.layoutTone || 'default'
            };
        });
        return { widgets: data };
    }

    function applyLayout(layout) {
        const values = layout?.widgets || {};
        widgets().forEach((node, fallbackOrder) => {
            const item = values[keyOf(node)] || {};
            node.hidden = item.visible === false;
            const span = spans.includes(Number(item.span)) ? Number(item.span) : 1;
            const tone = tones.includes(item.tone) ? item.tone : 'default';
            node.dataset.layoutSpan = String(span);
            node.dataset.layoutTone = tone;
            if (span > 1) node.style.setProperty('--dashboard-layout-span', String(span));
            else node.style.removeProperty('--dashboard-layout-span');
            node.style.setProperty('--dashboard-widget-tone', tone === 'default' ? 'var(--brand-accent)' : 'var(--dashboard-tone-' + tone + ')');
        });

        const ordered = widgets().sort((a, b) => {
            const ao = Number(values[keyOf(a)]?.order ?? widgets().indexOf(a));
            const bo = Number(values[keyOf(b)]?.order ?? widgets().indexOf(b));
            return ao - bo;
        });
        ordered.forEach(node => grid.appendChild(node));
        buildControls();
        window.dispatchEvent(new Event('resize'));
    }

    function buildControls() {
        controls.replaceChildren();
        widgets().forEach((node, order) => {
            const row = document.createElement('div');
            row.className = 'dashboard-layout-control';
            row.dataset.widgetKey = keyOf(node);

            const title = document.createElement('strong');
            title.textContent = node.querySelector('header h3')?.textContent?.trim() || keyOf(node);
            const visibleLabel = document.createElement('label');
            const visible = document.createElement('input');
            visible.type = 'checkbox';
            visible.checked = !node.hidden;
            visible.addEventListener('change', () => { node.hidden = !visible.checked; });
            visibleLabel.append(visible, document.createTextNode(' Show'));

            const size = document.createElement('select');
            size.setAttribute('aria-label', 'Widget width');
            spans.forEach(value => {
                const option = document.createElement('option');
                option.value = String(value);
                option.textContent = value === 1 ? '1 column' : value + ' columns';
                size.appendChild(option);
            });
            size.value = node.dataset.layoutSpan || '1';
            size.addEventListener('change', () => {
                node.dataset.layoutSpan = size.value;
                if (Number(size.value) > 1) node.style.setProperty('--dashboard-layout-span', size.value);
                else node.style.removeProperty('--dashboard-layout-span');
                window.dispatchEvent(new Event('resize'));
            });

            const tone = document.createElement('select');
            tone.setAttribute('aria-label', 'Widget accent colour');
            tones.forEach(value => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = value[0].toUpperCase() + value.slice(1);
                tone.appendChild(option);
            });
            tone.value = node.dataset.layoutTone || 'default';
            tone.addEventListener('change', () => {
                node.dataset.layoutTone = tone.value;
                node.style.setProperty('--dashboard-widget-tone', tone.value === 'default' ? 'var(--brand-accent)' : 'var(--dashboard-tone-' + tone.value + ')');
            });

            const move = document.createElement('div');
            move.className = 'dashboard-layout-drag-hint';
            const up = document.createElement('button');
            up.type = 'button';
            up.className = 'btn btn-sm btn-outline-secondary';
            up.textContent = '↑';
            up.setAttribute('aria-label', 'Move ' + title.textContent + ' up');
            up.addEventListener('click', () => {
                const previous = node.previousElementSibling;
                if (previous && widgets().includes(previous)) grid.insertBefore(node, previous);
                buildControls();
            });
            const down = document.createElement('button');
            down.type = 'button';
            down.className = 'btn btn-sm btn-outline-secondary';
            down.textContent = '↓';
            down.setAttribute('aria-label', 'Move ' + title.textContent + ' down');
            down.addEventListener('click', () => {
                const next = node.nextElementSibling;
                if (next && widgets().includes(next)) grid.insertBefore(next, node);
                buildControls();
            });
            move.append(up, down, document.createTextNode(' Move section'));
            row.append(title, visibleLabel, size, tone, move);
            controls.appendChild(row);
        });
    }

    async function request(url, method, body) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body ? JSON.stringify(body) : undefined
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'Dashboard layout request failed.');
        return data;
    }

    async function load() {
        try {
            const data = await request(shell.dataset.layoutEndpoint, 'GET');
            saved = data.layout;
            if (saved) applyLayout(saved);
            else buildControls();
        } catch (error) {
            buildControls();
            say('Saved layout could not be loaded. You can still preview changes.');
        }
    }

    toggle.addEventListener('click', () => {
        editor.hidden = !editor.hidden;
        toggle.setAttribute('aria-expanded', String(!editor.hidden));
        if (!editor.hidden) buildControls();
    });

    preview.addEventListener('click', () => {
        previewing = !previewing;
        editor.classList.toggle('is-previewing', previewing);
        controls.hidden = previewing;
        reset.hidden = previewing;
        apply.hidden = previewing;
        preview.textContent = previewing ? 'Exit Preview' : 'Preview';
        say(previewing ? 'Preview mode: review the live dashboard arrangement. Changes are not saved yet.' : 'Preview ended. Apply to save your layout.');
    });

    apply.addEventListener('click', async () => {
        try {
            const data = await request(shell.dataset.layoutSaveEndpoint, 'PUT', { layout: snapshot() });
            saved = data.layout;
            previewing = false;
            preview.textContent = 'Preview';
            say('Dashboard layout saved to your account.');
        } catch (error) {
            say(error.message);
        }
    });

    reset.addEventListener('click', async () => {
        try {
            await request(shell.dataset.layoutResetEndpoint, 'DELETE');
            saved = null;
            widgets().forEach(node => {
                node.hidden = false;
                node.dataset.layoutSpan = '1';
                node.dataset.layoutTone = 'default';
                node.style.removeProperty('--dashboard-layout-span');
                node.style.removeProperty('--dashboard-widget-tone');
            });
            const originalOrder = widgets().sort((a, b) => Number(a.dataset.defaultOrder) - Number(b.dataset.defaultOrder));
            originalOrder.forEach(node => grid.appendChild(node));
            buildControls();
            say('Your saved layout has been reset to the X-Link default.');
        } catch (error) {
            say(error.message);
        }
    });

    widgets().forEach((node, order) => {
        node.dataset.defaultOrder = String(order);
        const handle = node.querySelector('header');
        if (!handle) return;
        handle.draggable = true;
        handle.classList.add('dashboard-layout-drag-handle');
        handle.addEventListener('dragstart', event => {
            if (editor.hidden) { event.preventDefault(); return; }
            dragging = node;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', keyOf(node));
            node.classList.add('is-layout-dragging');
        });
        handle.addEventListener('dragend', () => {
            node.classList.remove('is-layout-dragging');
            widgets().forEach(item => item.classList.remove('is-layout-drop-target'));
            dragging = null;
            buildControls();
        });
        node.addEventListener('dragover', event => {
            if (!dragging || dragging === node || editor.hidden) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            node.classList.add('is-layout-drop-target');
        });
        node.addEventListener('dragleave', () => node.classList.remove('is-layout-drop-target'));
        node.addEventListener('drop', event => {
            if (!dragging || dragging === node || editor.hidden) return;
            event.preventDefault();
            node.classList.remove('is-layout-drop-target');
            const rect = node.getBoundingClientRect();
            grid.insertBefore(dragging, event.clientY > rect.top + rect.height / 2 ? node.nextSibling : node);
            buildControls();
        });
    });

    load();
})();
