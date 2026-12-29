/* Shared UI helpers: API calls, icons, toasts, dialogs, tables, charts, formatting. */
'use strict';

const $ = (sel, el = document) => el.querySelector(sel);
const $$ = (sel, el = document) => [...el.querySelectorAll(sel)];

/* ---------- API ---------- */
/* The PHP server sends every text through htmlspecialchars() (so "&" arrives as "&amp;").
   Here it is turned back into plain text ONCE; every page then escapes it again with esc() when it is
   put into HTML, so text is never shown double-escaped and never runs as HTML. */
const ENT = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&#039;': "'" };
const unesc = s => s.replace(/&(amp|lt|gt|quot|#039);/g, m => ENT[m]);
const unescDeep = v => typeof v === 'string' ? unesc(v) : Array.isArray(v) ? v.map(unescDeep)
  : (v && typeof v === 'object') ? Object.fromEntries(Object.entries(v).map(([k, x]) => [k, unescDeep(x)])) : v;
class ApiErr extends Error { constructor(msg, status, errors) { super(msg); this.status = status; this.errors = errors || {}; } }
async function api(url, { method = 'GET', body, form } = {}) {
  const opt = { method, headers: { 'X-Requested-With': 'hms' }, credentials: 'same-origin' };
  if (form) opt.body = form;
  else if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
  let r;
  try { r = await fetch(url, opt); } catch (e) { throw new ApiErr('Cannot reach the server. Check your connection and try again.', 0); }
  let j = {}; try { j = unescDeep(await r.json()); } catch (e) { /* not JSON */ }
  if (r.status === 401 && !url.startsWith('api/login') && !url.startsWith('api/me') && window.App?.user) App.expired();
  if (!r.ok) throw new ApiErr(j.error || `Request failed (${r.status}).`, r.status, j.errors);
  return j;
}
const post = (url, body, method = 'POST') => api(url, { method, body: body || {} });

/* ---------- formatting ---------- */
const money = p => 'Rs. ' + (Number(p || 0) / 100).toLocaleString('en-PK', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
const rupees = v => 'Rs. ' + Number(v || 0).toLocaleString('en-PK', { maximumFractionDigits: 2 });
const fmtDate = s => { if (!s) return '—'; const d = new Date(String(s).length <= 10 ? s + 'T00:00:00' : s.replace(' ', 'T') + 'Z'); return isNaN(d) ? esc(s) : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }); };
const fmtTime = s => { if (!s) return '—'; const d = new Date(s.replace(' ', 'T') + 'Z'); return isNaN(d) ? esc(s) : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Karachi' }); };
const todayPK = () => new Date(Date.now() + 5 * 36e5).toISOString().slice(0, 10);
const initials = n => String(n || '?').split(/\s+/).filter(Boolean).map(x => x[0]).slice(0, 2).join('').toUpperCase();
/* Round avatar: the student's photo when there is one, otherwise the initials. The initials stay underneath, so if the
   photo cannot load the image simply removes itself (see the 'error' listener below) and the initials show. */
let photoStamp = Date.now();
const avatar = (name, sid, hasPhoto, cls = 'avatar-sm') =>
  `<span class="${cls} av"><span class="av-txt">${esc(initials(name))}</span>${hasPhoto && sid ? `<img class="av-img" src="api/photo/${encodeURIComponent(sid)}?t=${photoStamp}" alt="" loading="lazy">` : ''}</span>`;
document.addEventListener('error', e => { if (e.target instanceof HTMLImageElement && e.target.classList.contains('av-img')) e.target.remove(); }, true);
const title = s => String(s || '').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

/* ---------- icons (inline SVG paths, no external files) ---------- */
const ICONS = {
  home: 'M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z', grid: 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
  users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
  cap: 'M22 10 12 5 2 10l10 5zM6 12v5c3 2.5 9 2.5 12 0v-5', bed: 'M2 20V8M2 14h20v6M22 20v-8a3 3 0 0 0-3-3h-8v5M6 11a2 2 0 1 0 0-.01',
  check: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11', flag: 'M4 22V4M4 4h13l-2 4 2 4H4',
  card: 'M2 5h20v14H2zM2 10h20M6 15h4', chart: 'M3 3v18h18M7 14l4-4 4 4 5-6', chat: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
  doc: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8', lock: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8', bot: 'M12 3v3M5 9h14v10H5zM9 14h.01M15 14h.01M2 13h3M19 13h3',
  bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0', logout: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
  menu: 'M3 6h18M3 12h18M3 18h18', moon: 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8', sun: 'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4',
  plus: 'M12 5v14M5 12h14', search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3', download: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
  upload: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12', x: 'M18 6 6 18M6 6l12 12', meal: 'M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2M7 2v20M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zM21 15v7',
  alert: 'M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01', key: 'M21 2l-2 2m-7.6 7.6a5.5 5.5 0 1 1-7.8 7.8 5.5 5.5 0 0 1 7.8-7.8zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4',
  mail: 'M4 4h16v16H4zM22 6l-10 7L2 6', play: 'M7 4v16l13-8z', pause: 'M7 4h3v16H7zM14 4h3v16h-3z', print: 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
};
const icon = (n, cls = 'ico') => `<svg class="${cls}" viewBox="0 0 24 24" aria-hidden="true"><path d="${ICONS[n] || ICONS.grid}"/></svg>`;

/* ---------- badges ---------- */
const TONE = {
  active: 'green', available: 'green', paid: 'green', present: 'green', resolved: 'green', closed: 'grey', accepted: 'green', real: 'green', confirmed: 'green',
  invited: 'amber', partial: 'amber', 'partially occupied': 'amber', excused: 'amber', 'in progress': 'amber', acknowledged: 'amber', 'waiting for student': 'amber', normal: 'amber', open: 'amber', demo: 'gold', issued: 'green',
  inactive: 'red', checked_out: 'grey', overdue: 'red', full: 'red', absent: 'red', urgent: 'red', reopened: 'red', rejected: 'red', maintenance: 'grey', low: 'grey',
  due: '', submitted: '',
};
const badge = (t, tone) => `<span class="badge ${tone ?? TONE[String(t).toLowerCase()] ?? ''}">${esc(title(t))}</span>`;

/* ---------- toasts ---------- */
function toast(msg, type = 'ok', head) {
  const t = document.createElement('div'); t.className = 'toast ' + type; t.setAttribute('role', type === 'err' ? 'alert' : 'status');
  t.innerHTML = `<div>${head ? `<b>${esc(head)}</b>` : ''}${esc(msg)}</div>`;
  $('#toasts').append(t); setTimeout(() => t.remove(), type === 'err' ? 7000 : 4000);
}

/* ---------- dialogs ---------- */
let dlgOpener = null;
function modal({ title: ttl, sub = '', body = '', submitLabel = 'Save', cancelLabel = 'Cancel', wide = false, submit, check, danger = false, noFooter = false, onOpen }) {
  dlgOpener = document.activeElement;
  const d = document.createElement('dialog'); if (wide) d.classList.add('wide');
  d.setAttribute('aria-labelledby', 'dlg-t');
  d.innerHTML = `<form method="dialog" novalidate><div class="dlg-head"><div><h2 id="dlg-t">${esc(ttl)}</h2>${sub ? `<p>${sub}</p>` : ''}</div>
    <button type="button" class="btn ghost icon" data-close aria-label="Close">${icon('x')}</button></div>
    <div class="dlg-body">${body}</div>
    ${noFooter ? '' : `<div class="dlg-foot"><div class="form-alert" hidden></div><button type="button" class="btn" data-close>${esc(cancelLabel)}</button>${submit ? `<button type="submit" class="btn ${danger ? 'danger' : 'primary'}">${esc(submitLabel)}</button>` : ''}</div>`}</form>`;
  document.body.append(d);
  const form = d.querySelector('form');
  d.addEventListener('click', e => { if (e.target.closest('[data-close]') || e.target === d) d.close(); });
  d.addEventListener('close', () => { d.remove(); dlgOpener?.focus?.(); });
  if (submit) Form.attach(form, { check, submit: async (v, f) => { const r = await submit(v, f, d); if (r !== false) d.close(); } });
  else form.addEventListener('submit', e => { e.preventDefault(); d.close(); });
  d.showModal(); onOpen?.(d, form);
  (form.querySelector('.dlg-body [data-rule]:not([disabled]), .dlg-body input, .dlg-body select, .dlg-body textarea') || form.querySelector('[type=submit]'))?.focus();
  return d;
}
function confirmBox(ttl, text, { ok = 'Confirm', danger = false } = {}) {
  return new Promise(res => {
    let done = false;
    const d = modal({ title: ttl, body: `<p style="margin:0">${text}</p>`, submitLabel: ok, danger, submit: () => { done = true; res(true); } });
    d.addEventListener('close', () => { if (!done) res(false); });
  });
}

/* ---------- data table with sort, search and pagination ---------- */
function table(el, { cols, rows, search = true, page = 10, empty = 'Nothing to show yet.', emptyHint = '', tools = '', id, filter }) {
  /* filter = { label, options: [[value, text]...], test: (row, value) => bool } adds a dropdown filter */
  const st = { q: '', sort: null, dir: 1, page: 1, f: '' };
  if (filter) tools = `<select data-tf aria-label="${esc(filter.label)}"><option value="">${esc(filter.all || 'All')}</option>${filter.options.map(o => { const [v, t] = Array.isArray(o) ? o : [o, o]; return `<option value="${esc(v)}">${esc(title(t))}</option>`; }).join('')}</select>` + tools;
  const txt = (r, c) => String(c.sortVal ? c.sortVal(r) : c.text ? c.text(r) : r[c.key] ?? '').toLowerCase();
  el.innerHTML = `<div class="table-tools">${search && (rows.length > 5 || filter) ? `<label class="grow search"><span class="sr-only">Search</span>${icon('search')}<input type="search" placeholder="Search…" data-tq maxlength="100"></label>` : ''}${tools}</div>
    <div class="table-wrap"><table ${id ? `id="${id}"` : ''}><thead><tr>${cols.map((c, i) => `<th scope="col" class="${c.num ? 'num' : ''}" ${c.nosort ? '' : `data-sort="${i}" tabindex="0"`}>${esc(c.label)}</th>`).join('')}</tr></thead><tbody></tbody></table></div><div class="pager"></div>`;
  const tb = $('tbody', el), pager = $('.pager', el);
  function draw() {
    let list = rows.filter(r => (!st.f || filter.test(r, st.f)) && (!st.q || cols.some(c => txt(r, c).includes(st.q))));
    if (st.sort !== null) {
      const c = cols[st.sort];
      list = [...list].sort((a, b) => {
        const x = c.sortVal ? c.sortVal(a) : a[c.key], y = c.sortVal ? c.sortVal(b) : b[c.key];
        return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true })) * st.dir;
      });
    }
    const pages = Math.max(1, Math.ceil(list.length / page)); st.page = Math.min(st.page, pages);
    const slice = list.slice((st.page - 1) * page, st.page * page);
    tb.innerHTML = slice.length ? slice.map(r => `<tr>${cols.map(c => `<td class="${c.num ? 'num' : ''} ${c.cls || ''}">${c.render ? c.render(r) : esc(r[c.key] ?? '—')}</td>`).join('')}</tr>`).join('')
      : `<tr><td colspan="${cols.length}"><div class="empty"><img src="static/assets/images/empty_list.svg" alt=""><b>${esc(st.q || st.f ? 'No matches' : empty)}</b>${esc(st.q || st.f ? 'Try a different search or filter.' : emptyHint)}</div></td></tr>`;
    pager.innerHTML = list.length > page || st.q || st.f ? `<span>Showing ${list.length ? (st.page - 1) * page + 1 : 0}–${Math.min(st.page * page, list.length)} of ${list.length}${st.q || st.f ? ` (filtered from ${rows.length})` : ''}</span>
      <span class="btns"><button type="button" class="btn sm" data-pg="-1" ${st.page < 2 ? 'disabled' : ''}>Previous</button><button type="button" class="btn sm" data-pg="1" ${st.page >= pages ? 'disabled' : ''}>Next</button></span>` : `<span>${rows.length} ${rows.length === 1 ? 'record' : 'records'}</span>`;
  }
  el.addEventListener('input', e => { if (e.target.matches('[data-tq]')) { st.q = e.target.value.trim().toLowerCase(); st.page = 1; draw(); } });
  el.addEventListener('change', e => { if (e.target.matches('[data-tf]')) { st.f = e.target.value; st.page = 1; draw(); } });
  el.addEventListener('click', e => {
    const pg = e.target.closest('[data-pg]'); if (pg) { st.page += +pg.dataset.pg; draw(); return; }
    const th = e.target.closest('th[data-sort]'); if (th) sortBy(th);
  });
  el.addEventListener('keydown', e => { const th = e.target.closest('th[data-sort]'); if (th && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); sortBy(th); } });
  function sortBy(th) {
    const i = +th.dataset.sort; st.dir = st.sort === i ? -st.dir : 1; st.sort = i;
    $$('th', el).forEach(x => x.removeAttribute('aria-sort')); th.setAttribute('aria-sort', st.dir > 0 ? 'ascending' : 'descending'); draw();
  }
  draw();
  return { redraw: draw, el };
}

/* ---------- small building blocks ---------- */
const stat = (label, value, ic = 'grid', tone = '', sub = '', go = '') =>
  `<${go ? `button type="button" data-go="${go}"` : 'div'} class="stat"><span class="ic ${tone}">${icon(ic)}</span><span><small>${esc(label)}</small><b>${value}</b>${sub ? `<em>${esc(sub)}</em>` : ''}</span></${go ? 'button' : 'div'}>`;
const pageHead = (h, p = '', actions = '') => `<div class="page-head"><div><h2>${esc(h)}</h2>${p ? `<p>${p}</p>` : ''}</div>${actions ? `<div class="actions">${actions}</div>` : ''}</div>`;
const skeleton = () => `<div class="stats">${'<div class="skel" style="height:84px"></div>'.repeat(4)}</div><div class="skel" style="height:280px"></div>`;
const emptyState = (head, text, img = 'empty_list') => `<div class="empty"><img src="static/assets/images/${img}.svg" alt=""><b>${esc(head)}</b>${esc(text)}</div>`;

/* ---------- bar chart (inline SVG, with an accessible data table) ---------- */
function barChart(ttl, data, fmt = v => v) {
  if (!data || !data.length) return `<div class="card chart"><h3>${esc(ttl)}</h3>${emptyState('No data', 'Nothing recorded for the selected dates.')}</div>`;
  const W = 380, Hh = 200, max = Math.max(1, ...data.map(d => d.value)), w = (W - 20) / data.length, step = Math.ceil(data.length / 8);
  const bars = data.map((d, i) => {
    const h = Math.max(2, 140 * d.value / max), x = 10 + i * w;
    return `<rect class="b" x="${x + w * .15}" y="${160 - h}" width="${Math.max(w * .7, 3)}" height="${h}" rx="4" style="animation-delay:${i * 30}ms"><title>${esc(d.label)}: ${esc(fmt(d.value))}</title></rect>` +
      (data.length <= 12 ? `<text class="val" x="${x + w / 2}" y="${154 - h}" text-anchor="middle">${esc(fmt(d.value))}</text>` : '') +
      (i % step === 0 ? `<text x="${x + w / 2}" y="180" text-anchor="middle">${esc(String(d.label).slice(0, data.length <= 5 ? 14 : 7))}</text>` : '');
  }).join('');
  return `<div class="card chart"><h3>${esc(ttl)}</h3><svg viewBox="0 0 ${W} ${Hh}" role="img" aria-label="${esc(ttl)}"><line x1="10" y1="160" x2="${W - 10}" y2="160" stroke="currentColor" opacity=".15"/>${bars}</svg>
    <details><summary>View as table</summary><div class="table-wrap" style="margin-top:8px"><table><thead><tr><th>Label</th><th class="num">Value</th></tr></thead><tbody>${data.map(d => `<tr><td>${esc(d.label)}</td><td class="num">${esc(fmt(d.value))}</td></tr>`).join('')}</tbody></table></div></details></div>`;
}
