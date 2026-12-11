// SPDX-License-Identifier: MIT
function bindWheel(root) {
    const picker = root.querySelector('[data-wheel-picker]');
    const svg = root.querySelector('svg');
    if (!svg) return;
    const layers = root.querySelector('[data-wheel-layers]');
    const aspectLayer = svg.querySelector('[data-layer-id="wheel-aspects"]');
    const onLayersChanged = () => root.dispatchEvent(new Event('astro:wheel-layers'));
    if (layers) {
        for (const control of layers.querySelectorAll('[data-wheel-layer]')) {
            const id = control.dataset.wheelLayer;
            const groups = [svg.querySelector('[data-layer-id="wheel-' + id + '"]')];
            if (id === 'signs') groups.push(svg.querySelector('[data-layer-id="wheel-sign-bands"]'));
            if (groups.some(group => !group)) {
                control.disabled = true;
                continue;
            }
            const apply = () => {
                for (const group of groups) group.setAttribute('display', control.checked ? 'inline' : 'none');
                onLayersChanged();
            };
            control.addEventListener('change', apply);
            apply();
        }
        layers.hidden = false;
    }
    if (!picker) return;
    const select = picker.querySelector('[data-wheel-select]');
    const reading = picker.querySelector('[data-wheel-reading]');
    const headers = Array.from(picker.querySelectorAll('thead th'), cell => cell.textContent.trim());
    const objects = new Map(Array.from(svg.querySelectorAll('[data-object-id]'), el => [el.dataset.objectId, el]));
    const orbLayer = svg.querySelector('[data-layer-id="wheel-orbs"]');
    const guide = picker.querySelector('[data-wheel-orb-guide]');
    const meter = picker.querySelector('[data-wheel-meter]');
    const aspects = new Map();
    for (const row of picker.querySelectorAll('tr[data-wheel-key]')) {
        const key = row.dataset.wheelKey;
        const line = objects.get(key);
        if (!line) continue;
        const values = Array.from(row.cells, cell => cell.textContent.trim());
        const option = new Option(values[0] + ' · ' + values[1], key);
        select.add(option);
        const members = [row.dataset.first, row.dataset.second].flatMap(number =>
            ['marker', 'label', 'leader', 'tick'].map(part => objects.get('body-' + number + '-' + part)));
        const marks = ['arc', 'actual', 'target'].map(part => objects.get(key + '-' + part));
        aspects.set(key, {line, row, members, marks, values});
        if (row.hasAttribute('data-preferred')) select.value = key;
    }
    const groups = new Map();
    for (const row of root.querySelectorAll('[data-wheel-group]')) {
        if (!row.dataset.wheelMembers) continue;
        const bodies = row.dataset.wheelMembers.split(' ').flatMap(number =>
            ['marker', 'label', 'leader', 'tick'].map(part => objects.get('body-' + number + '-' + part)));
        const houses = row.dataset.wheelHouses.split(' ').flatMap(number =>
            ['label', 'edge'].map(part => objects.get('house-' + number + '-' + part)));
        const label = row.querySelector('[data-wheel-group-title]').textContent.trim();
        select.add(new Option(label, row.dataset.wheelGroup));
        groups.set(row.dataset.wheelGroup, {row, marks: [...bodies, ...houses], label});
    }
    const points = new Map();
    for (const row of picker.querySelectorAll('[data-wheel-point]')) {
        const number = row.dataset.wheelPoint;
        const key = 'body-' + number;
        const marks = ['marker','tick','leader','label'].map(part => objects.get(key + '-' + part));
        if (!marks.every(Boolean)) continue;
        const span = row.querySelector('span');
        const label = span.textContent.trim();
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        span.replaceWith(button);
        select.add(new Option(number + ' · ' + label, key));
        points.set(key, {row, marks, label, button});
        button.addEventListener('click', () => { select.value = key; update(); });
    }
    if (!aspects.size && !groups.size && !points.size) return;
    const configs = new Map();
    for (const item of root.querySelectorAll('[data-wheel-config]')) {
        const edges = item.dataset.wheelEdges.split(' ').map(key => aspects.get(key));
        if (!edges.length || !edges.every(Boolean)) continue;
        const label = (item.querySelector('[data-wheel-config-title]') ?? item).textContent.trim();
        const focal = objects.get('body-' + item.dataset.wheelFocal + '-marker');
        configs.set(item.dataset.wheelConfig, {item, edges, label, focal});
        select.add(new Option(label, item.dataset.wheelConfig));
    }
    const preferred = picker.querySelector('tr[data-preferred]')?.dataset.wheelKey;
    const links = new Map();
    for (const link of root.querySelectorAll('[data-wheel-group-link], [data-wheel-config-link], [data-wheel-preferred-link]')) {
        const key = link.dataset.wheelGroupLink ?? link.dataset.wheelConfigLink ?? preferred;
        if (!groups.has(key) && !configs.has(key) && !aspects.has(key)) continue;
        links.set(link, key);
        link.hidden = false;
        link.addEventListener('click', () => {
            select.value = key;
            update();
            select.focus({preventScroll:true});
            svg.scrollIntoView({block:'center'});
        });
    }
    const cells = root.querySelectorAll('[data-wheel-choice]');
    for (const cell of cells) {
        if (!aspects.has(cell.dataset.wheelChoice)) continue;
        cell.disabled = false;
        cell.addEventListener('click', () => {
            select.value = cell.dataset.wheelChoice;
            update();
        });
    }
    function update() {
        for (const el of root.querySelectorAll('.wheel-picked')) el.classList.remove('wheel-picked');
        svg.querySelector('.wheel-focal')?.classList.remove('wheel-focal');
        const aspect = aspects.get(select.value);
        const config = configs.get(select.value);
        const group = groups.get(select.value);
        const point = points.get(select.value);
        const selected = aspect ? [aspect] : (config?.edges ?? []);
        root.classList.toggle('wheel-has-selection', selected.length > 0 || Boolean(group || point));
        root.classList.toggle('wheel-house-selection', Boolean(group || point));
        for (const [link, key] of links) link.setAttribute('aria-pressed', String(key === select.value));
        for (const data of points.values()) data.button.setAttribute('aria-pressed', String(data === point));
        if (point) {
            point.row.classList.add('wheel-picked');
            for (const mark of point.marks) mark.classList.add('wheel-picked');
        }
        if (group) {
            group.row.classList.add('wheel-picked');
            for (const mark of group.marks) mark?.classList.add('wheel-picked');
        }
        for (const edge of selected) {
            for (const el of [edge.line, edge.row, ...edge.members]) el?.classList.add('wheel-picked');
        }
        for (const cell of cells) cell.classList.toggle('wheel-picked', selected.includes(aspects.get(cell.dataset.wheelChoice)));
        const showOrb = Boolean(aspect && aspectLayer?.getAttribute('display') !== 'none' && orbLayer && guide && aspect.marks.every(Boolean));
        if (orbLayer) orbLayer.setAttribute('display', showOrb ? 'inline' : 'none');
        if (guide) guide.hidden = !showOrb;
        if (showOrb) {
            meter.max = Number(aspect.row.dataset.limit);
            meter.value = Number(aspect.row.dataset.orb);
            picker.querySelector('[data-wheel-limit]').textContent = '0° – ' + meter.max + '°';
        }
        if (aspect) {
            for (const el of aspect.marks) el?.classList.add('wheel-picked');
            reading.textContent = aspect.values.map((value, i) => i ? headers[i] + ' ' + value : value).join(' · ');
        } else if (point) {
            reading.textContent = point.label;
        } else if (config) {
            config.item.classList.add('wheel-picked');
            config.focal?.classList.add('wheel-focal');
            reading.textContent = config.label;
        } else if (group) {
            reading.textContent = group.label + ' · ' + group.row.cells[1].textContent.trim() + ' · ' +
                group.row.querySelector('[data-wheel-group-bodies]').textContent.trim();
        } else {
            reading.textContent = '';
        }
    }
    root.addEventListener('astro:wheel-layers', update);
    select.addEventListener('change', update);
    // Compare finite chords in screen pixels so short conjunctions can be
    // selected by touch as well. The native picker disambiguates intersections.
    svg.addEventListener('click', event => {
        const target = event.target.closest('[data-object-id]')?.dataset.objectId ?? '';
        const match = /^(body-[0-9]+)-(?:marker|label|tick|leader)$/.exec(target);
        if (match && points.has(match[1])) {
            select.value = match[1];
            update();
            return;
        }
        if (aspectLayer?.getAttribute('display') === 'none') return;
        const matrix = svg.getScreenCTM();
        if (!matrix) return;
        let nearest = null;
        let distance = 10;
        for (const [key, {line}] of aspects) {
            const a = new DOMPoint(line.x1.baseVal.value, line.y1.baseVal.value).matrixTransform(matrix);
            const b = new DOMPoint(line.x2.baseVal.value, line.y2.baseVal.value).matrixTransform(matrix);
            const dx = b.x - a.x, dy = b.y - a.y;
            const length2 = dx * dx + dy * dy;
            const projection = length2 ? ((event.clientX - a.x) * dx + (event.clientY - a.y) * dy) / length2 : 0;
            const t = Math.max(0, Math.min(1, projection));
            const delta = Math.hypot(event.clientX - a.x - t * dx, event.clientY - a.y - t * dy);
            if (delta < distance) {
                distance = delta;
                nearest = key;
            }
        }
        if (nearest !== null) {
            select.value = nearest;
            update();
        }
    });
    picker.querySelector('[data-wheel-control]').hidden = false;
    update();
}

for (const root of document.querySelectorAll('[data-astro-wheel]')) bindWheel(root);
