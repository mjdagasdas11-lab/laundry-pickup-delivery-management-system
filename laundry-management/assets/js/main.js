/* Shared helpers, API client and the signed-in app shell (sidebar, top bar, notifications). */
const ROOT = document.body.dataset.root || '';
const pages = {};
let CSRF = sessionStorage.getItem('csrf') || '';
let ME = null;

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const peso = n => '\u20B1' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtDate = d => d ? new Date(String(d).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '';
const fmtDateTime = d => d ? new Date(String(d).replace(' ', 'T')).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
const fmtTime = t => { if (!t) return ''; const [h, m] = t.split(':'); const hr = +h; return ((hr % 12) || 12) + ':' + m + (hr < 12 ? ' AM' : ' PM'); };
const today = () => new Date().toISOString().slice(0, 10);
const stars = n => '\u2605'.repeat(Math.round(n || 0)) + '\u2606'.repeat(5 - Math.round(n || 0));
const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

function badge(status) {
  const s = String(status);
  let cls = 'soft';
  if (['Approved', 'Delivered', 'Paid', 'Picked Up'].includes(s)) cls = 'solid';
  else if (['Pending', 'Unpaid', 'Scheduled'].includes(s)) cls = 'dashed';
  else if (['Rejected', 'Cancelled', 'Suspended', 'Missed', 'Failed'].includes(s)) cls = 'bad';
  return `<span class="badge ${cls}">${esc(s)}</span>`;
}

/* ---- API client: every call goes through here ---- */
async function api(path, method = 'GET', data = null) {
  const opts = { method, credentials: 'same-origin', headers: { 'X-CSRF-Token': CSRF } };
  let url = ROOT + 'api/' + path;
  if (data instanceof FormData) opts.body = data;
  else if (data && method === 'GET') url += '?' + new URLSearchParams(Object.fromEntries(Object.entries(data).filter(([, v]) => v !== '' && v != null)));
  else if (data) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(data); }
  let res, json;
  try { res = await fetch(url, opts); json = await res.json(); }
  catch (e) { throw new Error('Cannot reach the server. Check that Apache and MySQL are running in XAMPP.'); }
  if (res.status === 401 && document.body.dataset.role) { sessionStorage.removeItem('csrf'); location.href = ROOT + 'login.html'; throw new Error(json.message); }
  if (res.status === 403 && document.body.dataset.role) { toast(json.message, true); setTimeout(() => location.href = ROOT + 'login.html', 1800); }
  if (!json.success) { const err = new Error(json.message || 'Request failed.'); err.status = res.status; throw err; }
  return json;
}
const get = (p, d) => api(p, 'GET', d), post = (p, d) => api(p, 'POST', d), put = (p, d) => api(p, 'PUT', d), del = (p, d) => api(p, 'DELETE', d);

/* ---- Feedback ---- */
function toast(msg, isError = false) {
  let box = $('#toasts');
  if (!box) { box = document.createElement('div'); box.id = 'toasts'; box.setAttribute('aria-live', 'polite'); document.body.append(box); }
  const t = document.createElement('div');
  t.className = 'toast' + (isError ? ' error' : '');
  t.textContent = msg;
  box.append(t);
  setTimeout(() => t.remove(), isError ? 6000 : 3500);
}
const fail_ = e => toast(e.message || 'Something went wrong.', true);

async function run(btn, fn) {
  if (btn) { btn.disabled = true; }
  try { return await fn(); } catch (e) { fail_(e); } finally { if (btn) btn.disabled = false; }
}

/* ---- Modal with a form ---- */
function modal(title, bodyHtml, { submit = 'Save', wide = false, onSubmit = null, cancel = 'Cancel' } = {}) {
  const back = document.createElement('div');
  back.className = 'modal-back';
  back.innerHTML = `<form class="modal ${wide ? 'wide' : ''}" role="dialog" aria-modal="true" aria-label="${esc(title)}">
    <h3>${esc(title)}</h3><div class="body">${bodyHtml}</div><div class="form-error" role="alert"></div>
    <div class="foot"><button type="button" class="btn ghost" data-close>${esc(cancel)}</button>${onSubmit ? `<button class="btn" type="submit">${esc(submit)}</button>` : ''}</div></form>`;
  document.body.append(back);
  const form = $('form', back);
  const close = () => back.remove();
  $('[data-close]', back).onclick = close;
  back.addEventListener('mousedown', e => { if (e.target === back) close(); });
  back.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
  const first = $('input, select, textarea, button', form); first && first.focus();
  form.onsubmit = async e => {
    e.preventDefault();
    if (!onSubmit) return;
    const btn = $('[type=submit]', form), err = $('.form-error', form);
    err.textContent = ''; btn.disabled = true;
    try { await onSubmit(Object.fromEntries(new FormData(form)), form); close(); }
    catch (ex) { err.textContent = ex.message; }
    finally { btn.disabled = false; }
  };
  return { close, form };
}

function confirmBox(title, message, action, label = 'Confirm') {
  modal(title, `<p>${esc(message)}</p>`, { submit: label, onSubmit: action });
}

/* ---- Rendering helpers ---- */
function table(cols, rows, empty = 'Nothing here yet.') {
  if (!rows.length) return `<div class="empty">${esc(empty)}</div>`;
  return `<div class="table-wrap"><table><thead><tr>${cols.map(c => `<th class="${c.cls || ''}">${esc(c.h)}</th>`).join('')}</tr></thead><tbody>${
    rows.map(r => `<tr>${cols.map(c => `<td class="${c.cls || ''}">${c.f(r)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
}
function stats(items) {
  return `<div class="stats">${items.map(([n, l]) => `<div class="stat"><div class="n">${n}</div><div class="l">${esc(l)}</div></div>`).join('')}</div>`;
}
function tabs(el, items, onChange, active = 0) {
  el.setAttribute('role', 'tablist');
  el.innerHTML = items.map(([v, l], i) => `<button role="tab" data-v="${esc(v)}" aria-selected="${i === active}">${esc(l)}</button>`).join('');
  el.onclick = e => { const b = e.target.closest('button'); if (!b) return; $$('button', el).forEach(x => x.setAttribute('aria-selected', x === b)); onChange(b.dataset.v); };
  onChange(items[active][0]);
}
function barList(items, labelKey, valueKey, fmt = v => v) {
  if (!items.length) return '<div class="empty">No data for this period.</div>';
  const max = Math.max(...items.map(i => +i[valueKey]), 1);
  return `<div class="bars">${items.map(i => `<div class="bar"><span>${esc(i[labelKey])}</span><div class="track"><div class="fill" style="width:${(+i[valueKey] / max) * 100}%"></div></div><span class="right">${fmt(+i[valueKey])}</span></div>`).join('')}</div>`;
}
function spark(days, key, fmt = v => v) {
  if (!days.length) return '<div class="empty">No data for this period.</div>';
  const max = Math.max(...days.map(d => +d[key]), 1);
  return `<div class="spark" role="img" aria-label="Daily ${esc(key)}">${days.map(d => `<span style="height:${Math.max(2, (+d[key] / max) * 100)}%" title="${esc(fmtDate(d.day))}: ${esc(fmt(+d[key]))}"></span>`).join('')}</div>
  <div class="row between small muted" style="margin-top:.4rem"><span>${esc(fmtDate(days[0].day))}</span><span>${esc(fmtDate(days[days.length - 1].day))}</span></div>`;
}

/* ---- App shell ---- */
const NAV = {
  admin: [['dashboard', 'Dashboard'], ['approvals', 'Account approvals'], ['customers', 'Customers'], ['laundry-shops', 'Laundry shops'], ['services', 'Service categories'], ['orders', 'Orders'], ['reports', 'Reports']],
  customer: [['dashboard', 'Dashboard'], ['shops', 'Find a shop'], ['services', 'Services'], ['create-order', 'New order'], ['order-tracking', 'Track order'], ['order-history', 'Order history'], ['profile', 'My profile']],
  shop_owner: [['dashboard', 'Dashboard'], ['incoming-orders', 'Incoming orders'], ['pickup-management', 'Pickups'], ['delivery-management', 'Deliveries'], ['manage-services', 'My services'], ['reports', 'Sales reports'], ['profile', 'Shop profile']],
  rider: [['dashboard', 'Dashboard'], ['pickups', 'My pickups'], ['deliveries', 'My deliveries'], ['history', 'Trips & COD'], ['profile', 'My profile']],
};
const FOLDER = { admin: 'admin', customer: 'customer', shop_owner: 'laundry-shop', rider: 'rider' };
const ROLE_LABEL = { admin: 'Administrator', customer: 'Customer', shop_owner: 'Shop owner', rider: 'Rider' };

async function startShell() {
  const want = document.body.dataset.role;
  let s;
  try { s = (await get('auth/check-session.php')).data; }
  catch (e) { location.href = ROOT + 'login.html'; return; }
  CSRF = s.csrf_token; sessionStorage.setItem('csrf', CSRF); ME = s.user;
  if (ME.role !== want) { location.href = ROOT + s.home; return; }

  const here = document.body.dataset.page.split('-').slice(1).join('-');
  $('#sidebar').innerHTML = `<a class="brand" href="${ROOT}index.html"><i></i>Washify</a>
    <div class="who"><b>${esc(ME.full_name)}</b>${ROLE_LABEL[ME.role]}</div>
    <nav aria-label="Main">${NAV[want].map(([p, l]) => `<a href="${ROOT}${FOLDER[want]}/${p}.html" ${p === here ? 'aria-current="page"' : ''}>${esc(l)}<span class="count hidden" data-nav="${p}"></span></a>`).join('')}</nav>
    <div class="foot"><button class="btn ghost sm" id="pwBtn">Change password</button><button class="btn ghost sm" id="logoutBtn">Log out</button></div>`;
  $('#topbar').innerHTML = `<button class="btn ghost sm menu-btn" id="menuBtn" aria-label="Open menu">Menu</button><strong>${esc(document.title.split(' | ')[0])}</strong>
    <button class="btn ghost sm bell" id="bellBtn">Notifications<span class="dot ${s.unread_notifications ? '' : 'hidden'}">${s.unread_notifications}</span></button>`;

  $('#menuBtn').onclick = () => $('#sidebar').classList.toggle('open');
  $('#sidebar').addEventListener('click', e => { if (e.target.closest('a')) $('#sidebar').classList.remove('open'); });
  $('#logoutBtn').onclick = () => run($('#logoutBtn'), async () => { await post('auth/logout.php'); sessionStorage.removeItem('csrf'); location.href = ROOT + 'login.html'; });
  $('#bellBtn').onclick = openNotifications;
  $('#pwBtn').onclick = () => modal('Change password', `
    <div class="field"><label for="cp">Current password</label><input id="cp" name="current_password" type="password" autocomplete="current-password" required></div>
    <div class="field"><label for="np">New password</label><input id="np" name="new_password" type="password" autocomplete="new-password" minlength="8" required><div class="hint">At least 8 characters with a letter and a number.</div></div>`,
    { submit: 'Change password', onSubmit: async d => { await post('auth/change-password.php', d); toast('Password changed.'); } });

  refreshNavCounts();

  const init = pages[document.body.dataset.page];
  if (init) { try { await init(); } catch (e) { fail_(e); } }
}
function navCount(p, n) { const el = $(`[data-nav="${p}"]`); if (!el) return; el.textContent = n; el.classList.toggle('hidden', !n); }
function refreshNavCounts() {
  const want = document.body.dataset.role;
  if (want === 'admin') return get('admin/pending-accounts.php').then(r => navCount('approvals', r.data.length)).catch(() => {});
  if (want === 'shop_owner') return get('laundry-shop/incoming-orders.php', { status: 'Pending' }).then(r => navCount('incoming-orders', r.data.length)).catch(() => {});
  if (want === 'rider') return get('rider/dashboard.php').then(r => {
    navCount('pickups', r.data.stats.pickups_today);
    navCount('deliveries', r.data.stats.deliveries_today);
  }).catch(() => {});
}

async function openNotifications() {
  const r = (await get('shared/notifications.php')).data;
  const draw = items => items.length ? items.map(n => `<div class="notif ${n.is_read == 0 ? 'unread' : ''}"><div><b>${esc(n.title)}</b><div>${esc(n.message)}</div><div class="small muted">${esc(fmtDateTime(n.created_at))}</div></div>
      <button type="button" class="btn ghost sm" data-del="${n.id}" aria-label="Remove">Remove</button></div>`).join('') : '<div class="empty">You have no notifications.</div>';
  const m = modal('Notifications', `<div class="drawer-notifs" id="nList">${draw(r.items)}</div>`, { cancel: 'Close' });
  $('#nList', m.form).onclick = async e => {
    const b = e.target.closest('[data-del]'); if (!b) return;
    await run(b, async () => { await del('shared/notifications.php', { id: +b.dataset.del }); b.closest('.notif').remove(); });
  };
  if (r.unread) { await put('shared/notifications.php', { all: true }); const d = $('#bellBtn .dot'); if (d) d.classList.add('hidden'); }
}

/* Reusable: order detail with timeline, used by tracking page (customer) */
const FLOW = ['Pending', 'Accepted', 'Picked Up', 'Processing', 'Ready for Delivery', 'Out for Delivery', 'Delivered'];
function timeline(o) {
  const reached = new Set(o.history.map(h => h.status));
  const when = Object.fromEntries(o.history.map(h => [h.status, h]));
  const closed = ['Cancelled', 'Rejected'].includes(o.status);
  const steps = closed ? [...FLOW.filter(s => reached.has(s)), o.status] : FLOW;
  return `<ol class="timeline">${steps.map(s => {
    const done = reached.has(s);
    return `<li class="${done ? 'done' : 'todo'}"><span class="pt"></span><div><b>${esc(s)}</b>${done ? `<span class="small muted">${esc(fmtDateTime(when[s].created_at))}${when[s].note ? ' - ' + esc(when[s].note) : ''}</span>` : ''}</div></li>`;
  }).join('')}</ol>`;
}

if (document.body.dataset.role) document.addEventListener('DOMContentLoaded', startShell);
