import L from 'leaflet';

const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const JAKARTA = [-6.2, 106.85];
const PALETTE = ['#2e7d32', '#1f3a75', '#f28a1e', '#8e24aa', '#00838f', '#c62828', '#6d4c41', '#5c6bc0', '#7cb342', '#d81b60'];

const baseMap = (el, center = JAKARTA, zoom = 11) => {
    const m = L.map(el, { zoomControl: true, scrollWheelZoom: true }).setView(center, zoom);
    L.tileLayer(TILES, { attribution: ATTR, maxZoom: 19 }).addTo(m);
    return m;
};

const pin = (color, label = '') =>
    L.divIcon({
        className: '',
        html: `<div style="background:${color};color:#fff;width:26px;height:26px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);display:grid;place-items:center;box-shadow:0 1px 4px rgba(0,0,0,.35);border:2px solid #fff"><span style="transform:rotate(45deg);font:600 11px Inter,sans-serif">${label}</span></div>`,
        iconSize: [26, 26],
        iconAnchor: [13, 26],
    });

// ---- coordinate picker: click the map or type lat/lon
function initPickers() {
    document.querySelectorAll('[data-map-picker]').forEach((el) => {
        const lat = document.querySelector(el.dataset.latInput);
        const lon = document.querySelector(el.dataset.lonInput);
        const has = lat.value && lon.value;
        const map = baseMap(el, has ? [+lat.value, +lon.value] : JAKARTA, has ? 15 : 11);
        let marker = null;
        const put = (la, lo, pan = false) => {
            if (marker) marker.setLatLng([la, lo]);
            else marker = L.marker([la, lo], { icon: pin('#f28a1e', '●') }).addTo(map);
            if (pan) map.setView([la, lo], Math.max(map.getZoom(), 14));
        };
        if (has) put(+lat.value, +lon.value);
        map.on('click', (e) => {
            lat.value = e.latlng.lat.toFixed(7);
            lon.value = e.latlng.lng.toFixed(7);
            put(e.latlng.lat, e.latlng.lng);
        });
        [lat, lon].forEach((i) => i.addEventListener('change', () => lat.value && lon.value && put(+lat.value, +lon.value, true)));
        if (el.dataset.context) {
            JSON.parse(el.dataset.context).forEach((p) =>
                L.circleMarker([p.lat, p.lon], { radius: 4, color: '#1f3a75', weight: 1, fillOpacity: 0.6 }).bindTooltip(p.name).addTo(map));
        }
    });
}

// ---- static overview map (depot / endpoint / tps lists)
function initPoints() {
    document.querySelectorAll('[data-map-points]').forEach((el) => {
        const pts = JSON.parse(el.dataset.mapPoints);
        const map = baseMap(el);
        const b = [];
        pts.forEach((p) => {
            const c = p.kind === 'depot' ? '#2e7d32' : p.kind === 'endpoint' ? '#f28a1e' : '#1f3a75';
            const mk = p.kind === 'tps'
                ? L.circleMarker([p.lat, p.lon], { radius: 4, color: c, weight: 1, fillOpacity: 0.7 })
                : L.marker([p.lat, p.lon], { icon: pin(c, p.kind === 'depot' ? 'D' : 'F') });
            mk.bindTooltip(p.name).addTo(map);
            b.push([p.lat, p.lon]);
        });
        if (b.length) map.fitBounds(b, { padding: [30, 30], maxZoom: 15 });
    });
}

// ---- run map: show one route (road geometry) on demand
function initRouteMap() {
    const el = document.getElementById('route-map');
    if (!el) return;
    const map = baseMap(el);
    const layer = L.layerGroup().addTo(map);
    const rows = document.querySelectorAll('[data-route]');
    const select = async (row) => {
        rows.forEach((r) => r.classList.remove('bg-brand-50'));
        row.classList.add('bg-brand-50');
        const r = JSON.parse(row.dataset.route);
        const color = PALETTE[r.idx % PALETTE.length];
        layer.clearLayers();
        const pts = [[r.depot.lat, r.depot.lon], ...r.stops.map((s) => [s.lat, s.lon]), [r.endpoint.lat, r.endpoint.lon], [r.depot.lat, r.depot.lon]];
        L.marker(pts[0], { icon: pin('#2e7d32', 'D') }).bindTooltip(`Depot: ${r.depot.name}`).addTo(layer);
        L.marker(pts[pts.length - 2], { icon: pin('#f28a1e', 'F') }).bindTooltip(`End point: ${r.endpoint.name}`).addTo(layer);
        r.stops.forEach((s, i) =>
            L.marker([s.lat, s.lon], { icon: pin(color, i + 1) }).bindTooltip(`${i + 1}. ${s.name} — ${s.demand_ton} t`).addTo(layer));
        map.fitBounds(pts, { padding: [40, 40] });
        try {
            const res = await fetch(el.dataset.geometryUrl.replace('__ID__', r.id), { headers: { Accept: 'application/json' } });
            const j = await res.json();
            if (j.path) L.polyline(j.path, { color, weight: 5, opacity: 0.85 }).addTo(layer);
            else throw new Error(j.error || 'no geometry');
        } catch (e) {
            L.polyline(pts, { color, weight: 3, dashArray: '6 6', opacity: 0.7 }).addTo(layer);
            document.getElementById('geometry-note')?.classList.remove('hidden');
        }
    };
    rows.forEach((row) => row.addEventListener('click', () => select(row)));
    if (rows[0]) select(rows[0]);
}

// ---- convergence chart (inline SVG, no chart library)
function initCharts() {
    document.querySelectorAll('[data-trace]').forEach((el) => {
        const t = JSON.parse(el.dataset.trace);
        if (t.length < 2) return;
        const W = 560, H = 200, P = { l: 56, r: 12, t: 12, b: 28 };
        const xs = t.map((p) => p[0]), ys = t.map((p) => p[1]);
        const x1 = Math.max(...xs) || 1, y0 = Math.min(...ys), y1 = Math.max(...ys);
        const sx = (v) => P.l + (v / x1) * (W - P.l - P.r);
        const sy = (v) => P.t + (1 - (v - y0) / (y1 - y0 || 1)) * (H - P.t - P.b);
        let d = `M${sx(xs[0])},${sy(ys[0])}`;
        t.slice(1).forEach((p, i) => (d += ` H${sx(p[0])} V${sy(p[1])}`));
        const fmt = (v) => Math.round(v).toLocaleString('en-US');
        el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" class="w-full"><g stroke="#e2e8e2"><line x1="${P.l}" x2="${W - P.r}" y1="${sy(y0)}" y2="${sy(y0)}"/><line x1="${P.l}" x2="${W - P.r}" y1="${sy(y1)}" y2="${sy(y1)}"/></g>
        <path d="${d}" fill="none" stroke="#2e7d32" stroke-width="2.5"/>
        <g fill="#64748b" font-size="11"><text x="${P.l - 6}" y="${sy(y1) + 4}" text-anchor="end">${fmt(y1)}</text><text x="${P.l - 6}" y="${sy(y0) + 4}" text-anchor="end">${fmt(y0)}</text>
        <text x="${P.l}" y="${H - 8}">0 s</text><text x="${W - P.r}" y="${H - 8}" text-anchor="end">${x1.toFixed(0)} s</text><text x="${P.l + 6}" y="${P.t + 10}">km</text></g></svg>`;
    });
}

// ---- live status polling for queued/running runs
function initPolling() {
    document.querySelectorAll('[data-poll]').forEach((el) => {
        const tick = async () => {
            try {
                const j = await (await fetch(el.dataset.poll, { headers: { Accept: 'application/json' } })).json();
                if (j.finished) return location.reload();
                el.querySelector('[data-status]').textContent = j.label;
            } catch (e) { /* keep polling */ }
            setTimeout(tick, 2500);
        };
        setTimeout(tick, 2500);
    });
}

// ---- small helpers: show/hide by radio, confirm
function initToggles() {
    document.querySelectorAll('[data-toggle-group]').forEach((g) => {
        const apply = () => {
            const v = g.querySelector('input[type=radio]:checked')?.value;
            document.querySelectorAll(`[data-show-when="${g.dataset.toggleGroup}"]`).forEach((p) => {
                p.hidden = p.dataset.value !== v;
                p.querySelectorAll('input,select,textarea').forEach((el) => { el.disabled = p.hidden; }); // hidden panels must not submit
            });
        };
        g.addEventListener('change', apply);
        apply();
    });
    // checkbox → reveal its panel; hidden panels are disabled so they do not submit
    document.querySelectorAll('[data-reveal]').forEach((cb) => {
        const panel = document.querySelector(cb.dataset.reveal);
        const apply = () => {
            panel.hidden = !cb.checked;
            panel.querySelectorAll('input,select,textarea').forEach((el) => { el.disabled = !cb.checked; });
        };
        cb.addEventListener('change', apply);
        apply();
    });
    document.querySelectorAll('form[data-confirm]').forEach((f) =>
        f.addEventListener('submit', (e) => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
}

// ---- all routes of a run (or one map per method), canvas-rendered, filtered and synchronised
const KOTA_COLORS = { Utara: '#1f77b4', Selatan: '#2e7d32', Timur: '#d95f02', Pusat: '#7b1fa2', Barat: '#c2185b' };
const kotaKey = (k) => (k || '').replace('Kota Adm. Jakarta ', '');
const hashColor = (s) => { let h = 0; for (const c of s) h = (h * 31 + c.charCodeAt(0)) | 0; return `hsl(${Math.abs(h) % 360} 65% 42%)`; };
const ENDPOINT_COLORS = ['#d95f02', '#1f3a75', '#2e7d32', '#7b1fa2'];

function initRoutesMaps() {
    const els = [...document.querySelectorAll('[data-routes-map]')];
    if (!els.length) return;
    const bar = document.querySelector('[data-map-filters]');
    const f = (k) => bar?.querySelector(`[data-f="${k}"]`);
    const maps = [];
    let syncing = false;

    const colorOf = (r, mode, epIndex) =>
        mode === 'vehicle' ? hashColor(r.v) : mode === 'endpoint' ? ENDPOINT_COLORS[epIndex[r.e] % ENDPOINT_COLORS.length] : KOTA_COLORS[kotaKey(r.k)] || '#475569';

    const legend = () => {
        const el = bar?.querySelector('[data-legend]');
        if (!el) return;
        const mode = f('color').value;
        if (mode === 'kota') el.innerHTML = Object.entries(KOTA_COLORS).map(([k, c]) => `<span class="mr-3 inline-flex items-center gap-1"><span style="background:${c}" class="inline-block h-1.5 w-4 rounded"></span>${k}</span>`).join('');
        else if (mode === 'endpoint') el.innerHTML = (maps.find((m) => m.data)?.data.endpoints || []).map((e, i) => `<span class="mr-3 inline-flex items-center gap-1"><span style="background:${ENDPOINT_COLORS[i % 4]}" class="inline-block h-1.5 w-4 rounded"></span>${e.name}</span>`).join('');
        else el.textContent = 'color = vehicle code';
    };

    const apply = () => {
        const kota = f('kota')?.value || '', depot = f('depot')?.value || '', veh = (f('vehicle')?.value || '').trim().toUpperCase();
        const mode = f('color')?.value || 'kota', showTps = f('tps')?.checked, showPts = f('depots')?.checked;
        for (const m of maps) {
            if (!m.data) continue;
            let n = 0, km = 0;
            for (const it of m.items) {
                const r = it.r;
                const on = (!kota || r.k === kota) && (!depot || r.d === depot) && (!veh || r.v.toUpperCase().includes(veh));
                it.line.setStyle({ color: colorOf(r, mode, m.epIndex), weight: veh && on ? 4 : 2, opacity: on ? (veh ? 0.95 : 0.6) : 0 });
                it.line.options.interactive = on;
                if (on) { n++; km += r.km; }
                it.on = on;
            }
            m.tps.clearLayers();
            if (showTps) for (const it of m.items) if (it.on) for (const s of it.r.s)
                L.circleMarker([s[0], s[1]], { radius: 3, weight: 1, color: '#10214a', fillOpacity: 0.7, renderer: m.renderer }).bindTooltip(`${s[2]} — ${s[3]} t`).addTo(m.tps);
            showPts ? m.points.addTo(m.map) : m.points.remove();
            const total = m.items.length;
            document.querySelector(`[data-map-stats="${m.run}"]`).innerHTML =
                `${n.toLocaleString('en-US')}${n !== total ? ' / ' + total.toLocaleString('en-US') : ''} routes · ${Math.round(km).toLocaleString('en-US')} km` +
                (m.data.missing_geometry ? `<br><span class="text-orange-700">${m.data.missing_geometry} without road geometry</span>` : '');
        }
        legend();
    };

    const sync = (src) => {
        if (syncing) return;
        syncing = true;
        for (const m of maps) if (m.map !== src) m.map.setView(src.getCenter(), src.getZoom(), { animate: false });
        syncing = false;
    };

    const fmtSec = (v) => (v == null ? '—' : `${Number(v).toLocaleString('en-US', { maximumFractionDigits: 1 })} s`);
    const clock = (s) => { s = Math.floor(s || 0); const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
        return (h ? `${h}:${String(m).padStart(2, '0')}` : `${m}`) + `:${String(x).padStart(2, '0')}`; };

    // (re)draw one map's routes from its map-data JSON
    const draw = (m, data) => {
        m.lines.clearLayers(); m.points.clearLayers(); m.tps.clearLayers();
        m.data = data;
        m.epIndex = Object.fromEntries(data.endpoints.map((e, i) => [e.name, i]));
        m.items = [];
        const bounds = L.latLngBounds([]);
        for (const r of data.routes) {
            const line = L.polyline(r.g, { renderer: m.renderer, weight: 2, opacity: 0.6, dashArray: r.road ? null : '5 5' });
            line.on('click', (e) => {
                const stops = r.s.slice(0, 10).map((s, i) => `<li>${i + 1}. ${s[2]} <span style="color:#64748b">${s[3]} t</span></li>`).join('');
                L.popup({ maxWidth: 320 }).setLatLng(e.latlng).setContent(
                    `<div style="font:13px Inter,sans-serif"><strong>${r.v}</strong> · trip ${r.t}<br>${r.d} → ${r.e} → back<br>` +
                    `${r.km} km · load ${r.load}/${r.cap} t<ol style="margin:6px 0 0 0;padding:0;list-style:none">${stops}${r.s.length > 10 ? `<li>… +${r.s.length - 10} more</li>` : ''}</ol>` +
                    `<a href="${m.el.dataset.itinerary}&q=${encodeURIComponent(r.v)}">Open in itinerary →</a></div>`).openOn(m.map);
            });
            line.addTo(m.lines);
            r.g.forEach((p) => bounds.extend(p));
            m.items.push({ r, line, on: true });
        }
        data.depots.forEach((d) => L.marker([d.lat, d.lon], { icon: pin('#2e7d32', 'D') }).bindTooltip(d.name).addTo(m.points));
        data.endpoints.forEach((e) => L.marker([e.lat, e.lon], { icon: pin('#f28a1e', 'F') }).bindTooltip(e.name).addTo(m.points));
        if (data.routes.length < 300) bar?.querySelector('[data-f="tps"]')?.setAttribute('checked', '');
        // the first map to finish frames the view; later ones join the shared (synced) view
        const lead = maps.find((o) => o !== m && o.fitted);
        if (lead) m.map.setView(lead.map.getCenter(), lead.map.getZoom(), { animate: false });
        else if (!m.fitted && bounds.isValid()) m.map.fitBounds(bounds, { padding: [20, 20] });
        m.fitted = m.fitted || bounds.isValid();
        const t = document.querySelector(`[data-map-time="${m.run}"]`);
        if (t) t.textContent = fmtSec(data.run.runtime);
        document.querySelector(`[data-map-overlay="${m.run}"]`)?.setAttribute('hidden', '');
        apply();
    };

    const load = async (m, tries = 0) => {
        const data = await (await fetch(m.el.dataset.routesMap, { headers: { Accept: 'application/json' } })).json();
        draw(m, data);
        // road geometry is fetched right after the solve; refresh until it has arrived
        if (data.geometry_pending && tries < 120) setTimeout(() => load(m, tries + 1), 4000);
    };

    // a method that is still queued/running: show its elapsed time, draw it as soon as it is done
    const wait = (m) => {
        const tick = async () => {
            let j;
            try { j = await (await fetch(m.el.dataset.statusUrl, { headers: { Accept: 'application/json' } })).json(); }
            catch (e) { return setTimeout(tick, 3000); }
            const msg = document.querySelector(`[data-map-wait="${m.run}"]`);
            if (!j.finished) {
                if (msg) msg.textContent = j.status === 'running' ? `Running… ${clock(j.elapsed_seconds)}` : 'Waiting in queue…';
                const t = document.querySelector(`[data-map-time="${m.run}"]`);
                if (t && j.status === 'running') t.textContent = `${clock(j.elapsed_seconds)} (running)`;
                return setTimeout(tick, 2000);
            }
            if (j.has_routes) return load(m);
            const t = document.querySelector(`[data-map-time="${m.run}"]`);
            if (t) t.textContent = fmtSec(j.runtime_seconds);
            if (msg) msg.textContent = j.status === 'failed' ? `Failed: ${j.error || ''}` : j.status === 'cancelled' ? 'Cancelled.' : `Finished without routes (${j.solver_status || j.status}).`;
        };
        tick();
    };

    els.forEach((el) => {
        const map = baseMap(el);
        const m = { el, map, renderer: L.canvas({ padding: 0.5, tolerance: 4 }), data: null, epIndex: {}, run: el.dataset.run, items: [],
            lines: L.layerGroup().addTo(map), tps: L.layerGroup().addTo(map), points: L.layerGroup(), fitted: false };
        map.on('move', () => sync(map));
        maps.push(m);
        if (el.dataset.state === 'done') load(m);
        else if (el.dataset.state === 'pending') wait(m);
    });

    bar?.querySelectorAll('[data-f]').forEach((i) => i.addEventListener(i.tagName === 'INPUT' && i.type !== 'checkbox' ? 'input' : 'change', apply));
}

document.addEventListener('DOMContentLoaded', () => {
    initRoutesMaps();
    initPickers(); initPoints(); initRouteMap(); initCharts(); initPolling(); initToggles();
});
