/* Laundry shop owner pages */
const NEXT = {
  'Pending': [['Accepted', 'Accept order', ''], ['Rejected', 'Decline', 'danger']],
  'Accepted': [['Picked Up', 'Mark picked up', ''], ['Cancelled', 'Cancel', 'danger']],
  'Picked Up': [['Processing', 'Start washing', '']],
  'Processing': [['Ready for Delivery', 'Mark ready', '']],
  'Ready for Delivery': [['Out for Delivery', 'Send out for delivery', '']],
  'Out for Delivery': [['Delivered', 'Mark delivered', '']],
};

async function changeStatus(o, status, after) {
  if (['Rejected', 'Cancelled'].includes(status)) {
    modal((status === 'Rejected' ? 'Decline ' : 'Cancel ') + o.order_no, `<div class="field"><label for="nr">Reason (the customer will see this)</label><textarea id="nr" name="note" required maxlength="255"></textarea></div>`,
      { submit: status === 'Rejected' ? 'Decline order' : 'Cancel order', onSubmit: async d => { await post('laundry-shop/update-order-status.php', { order_id: o.id, status, note: d.note }); toast('Order ' + o.order_no + ' ' + status.toLowerCase() + '.'); after(); } });
    return;
  }
  await run(null, async () => { await post('laundry-shop/update-order-status.php', { order_id: o.id, status }); toast(o.order_no + ' is now ' + status + '.'); after(); });
}
function paymentDialog(o, after) {
  modal('Payment for ' + o.order_no, `<p>Amount due: <strong>${peso(o.total)}</strong> via ${esc(o.method)}</p>
    <div class="field"><label for="ps">Payment status</label><select id="ps" name="payment_status">${['Unpaid', 'Paid', 'Refunded'].map(s => `<option ${s === o.payment_status ? 'selected' : ''}>${s}</option>`).join('')}</select></div>
    <div class="field"><label for="rf">Reference number (optional)</label><input id="rf" name="reference_no" maxlength="60" value="${esc(o.reference_no || '')}"></div>`,
    { onSubmit: async d => { await post('laundry-shop/update-order-status.php', { order_id: o.id, payment_status: d.payment_status, reference_no: d.reference_no }); toast('Payment updated.'); after(); } });
}

pages['shop-dashboard'] = async function () {
  const d = (await get('laundry-shop/dashboard.php')).data, s = d.stats;
  $('#shopName').textContent = d.shop_name;
  $('#openState').innerHTML = +d.is_open ? 'Accepting orders' : 'Closed to new orders. Change this in <a href="profile.html">Shop profile</a>.';
  $('#stats').innerHTML = stats([[s.pending, 'New orders to review'], [s.in_progress, 'Orders in progress'], [s.pickups_today, 'Pickups today'], [s.deliveries_today, 'Deliveries today'], [peso(s.revenue_month), 'Collected this month'], [s.rating ? s.rating + ' / 5' : 'None', 'Average rating']]);
  if (!+s.services) $('#notice').innerHTML = '<div class="notice">Customers cannot order yet because you have no active services. <a href="manage-services.html">Add your first service</a>.</div>';
  $('#recent').innerHTML = table([
    { h: 'Order', f: o => `<strong>${esc(o.order_no)}</strong><div class="small muted">${esc(fmtDateTime(o.created_at))}</div>` }, { h: 'Customer', f: o => esc(o.customer) },
    { h: 'Status', f: o => badge(o.status) }, { h: 'Total', cls: 'right', f: o => peso(o.total) },
  ], d.recent_orders, 'No active orders right now.');
};

pages['shop-incoming-orders'] = async function () {
  let filter = 'Pending';
  const draw = async () => {
    const rows = (await get('laundry-shop/incoming-orders.php', { status: filter === 'all' ? '' : filter })).data;
    window._orders = rows;
    $('#list').innerHTML = rows.length ? `<div class="cards">${rows.map(o => `<article class="order-card"><header><div><h3>${esc(o.order_no)}</h3><span class="small muted">${esc(fmtDateTime(o.created_at))}</span></div>${badge(o.status)}</header>
      <dl><dt>Customer</dt><dd>${esc(o.customer)}<br><span class="small muted">${esc(o.customer_phone)}</span></dd>
      <dt>Pickup</dt><dd>${esc(fmtDate(o.pickup_date))}, ${esc(fmtTime(o.pickup_time))}<br><span class="small muted">${esc(o.pickup_address)}</span></dd>
      <dt>Delivery</dt><dd>${esc(fmtDate(o.delivery_date))}, ${esc(fmtTime(o.delivery_time))}</dd>
      <dt>Payment</dt><dd>${esc(o.method)} ${badge(o.payment_status)}</dd></dl>
      <ul>${o.items.map(i => `<li>${esc(i.service_name)} x ${+i.quantity} ${esc(i.unit)}</li>`).join('')}</ul>
      ${o.notes ? `<p class="small"><strong>Note:</strong> ${esc(o.notes)}</p>` : ''}
      <p style="margin:0"><strong>${peso(o.total)}</strong> <span class="small muted">incl. ${peso(o.delivery_fee)} delivery</span></p>
      <footer>${(NEXT[o.status] || []).map(([s, l, c]) => `<button class="btn sm ${c}" data-id="${o.id}" data-s="${esc(s)}">${esc(l)}</button>`).join('')}
      ${!['Cancelled', 'Rejected'].includes(o.status) ? `<button class="btn sm ghost" data-pay="${o.id}">Payment</button>` : ''}</footer></article>`).join('')}</div>` : '<div class="empty">No orders in this view.</div>';
  };
  $('#list').onclick = e => {
    const b = e.target.closest('button'); if (!b) return;
    const o = window._orders.find(x => x.id == (b.dataset.id || b.dataset.pay));
    if (b.dataset.pay) paymentDialog(o, draw); else changeStatus(o, b.dataset.s, () => draw().then(refreshNavCounts));
  };
  tabs($('#tabs'), [['Pending', 'New'], ['active', 'In progress'], ['closed', 'Finished'], ['all', 'All']], v => { filter = v; draw().catch(fail_); });
};

const SCHED_FILE = { pickup: 'laundry-shop/manage-pickups.php', delivery: 'laundry-shop/manage-deliveries.php' };

async function scheduleDialog(kind, r, after) {
  const k = kind === 'pickup' ? 'pickup' : 'delivery';
  let riders = [];
  try { riders = (await get('laundry-shop/riders.php')).data; } catch (e) {}
  modal('Reschedule ' + k + ' for ' + r.order_no, `<div class="grid-2"><div class="field"><label for="sd">Date</label><input id="sd" type="date" name="${k}_date" min="${today()}" value="${esc(r[k + '_date'])}" required></div>
    <div class="field"><label for="st">Time</label><input id="st" type="time" name="${k}_time" value="${esc(r[k + '_time'].slice(0, 5))}" required></div></div>
    <div class="field"><label for="rd">Assign rider</label><select id="rd" name="rider_id"><option value="">Unassigned (Open pool)</option>${riders.map(x => `<option value="${x.id}" ${r.rider_name === x.full_name ? 'selected' : ''}>${esc(x.full_name)} - ${esc(x.vehicle_type)} (${+x.is_available ? 'Online' : 'Offline'})</option>`).join('')}</select></div>`,
    { onSubmit: async d => { await put(SCHED_FILE[k], { order_id: r.order_id, ...d }); toast('Schedule updated.'); after(); } });
}

function scheduleBoard(kind) {
  return async function () {
    const k = kind, dateKey = k + '_date', timeKey = k + '_time', file = SCHED_FILE[k];
    let when = 'open', rows = [];
    const act = (r) => {
      const a = [];
      if (r.status === 'Scheduled' || (k === 'delivery' && r.status === 'Failed')) a.push(`<button class="btn sm ghost" data-r="${r.order_id}">Reschedule</button>`);
      if (k === 'pickup') {
        if (r.status === 'Scheduled') a.push(r.order_status === 'Accepted' ? `<button class="btn sm" data-s="Picked Up" data-id="${r.order_id}">Mark picked up</button>` : '<span class="small muted">Accept the order first</span>', `<button class="btn sm danger" data-s="Missed" data-id="${r.order_id}">Missed</button>`);
        if (r.status === 'Missed') a.push(`<button class="btn sm ghost" data-s="Scheduled" data-id="${r.order_id}">Retry</button>`);
      } else {
        if (r.status === 'Scheduled' || r.status === 'Failed') a.push(r.order_status === 'Ready for Delivery' ? `<button class="btn sm" data-s="Out for Delivery" data-id="${r.order_id}">Out for delivery</button>` : '<span class="small muted">Not ready yet</span>');
        if (r.status === 'Out for Delivery') a.push(`<button class="btn sm" data-s="Delivered" data-id="${r.order_id}">Delivered</button>`, `<button class="btn sm danger" data-s="Failed" data-id="${r.order_id}">Failed</button>`);
      }
      return `<div class="actions">${a.join('')}</div>`;
    };
    const draw = async () => {
      rows = (await get(file, { when })).data;
      $('#list').innerHTML = table([
        { h: 'When', f: r => `<strong>${esc(fmtDate(r[dateKey]))}</strong><div class="small muted">${esc(fmtTime(r[timeKey]))}</div>` },
        { h: 'Order', f: r => `${esc(r.order_no)}<div class="small muted">${badge(r.order_status)}</div>` },
        { h: 'Customer', f: r => `${esc(r.customer)}<div class="small muted">${esc(r.customer_phone)}</div>` },
        { h: 'Address', f: r => `<span class="small">${esc(r[k + '_address'])}</span>` },
        ...(k === 'delivery' ? [{ h: 'To collect', f: r => r.method === 'Cash on Delivery' && r.payment_status === 'Unpaid' ? peso(r.total) : '<span class="muted">Paid or prepaid</span>' }] : []),
        { h: 'Rider', f: r => esc(r.rider_name || '-') }, { h: 'Status', f: r => badge(r.status) }, { h: '', cls: 'right', f: act },
      ], rows, 'Nothing scheduled in this view.');
    };
    $('#list').onclick = async e => {
      const b = e.target.closest('button'); if (!b) return;
      const r = rows.find(x => x.order_id == (b.dataset.id || b.dataset.r));
      if (b.dataset.r) return scheduleDialog(k, r, draw);
      await run(b, async () => { await put(file, { order_id: r.order_id, status: b.dataset.s }); toast(r.order_no + ': ' + b.dataset.s); draw(); });
    };
    tabs($('#tabs'), [['open', 'To do'], ['today', 'Today'], ['upcoming', 'Upcoming'], ['all', 'All']], v => { when = v === 'all' ? '' : v; draw().catch(fail_); });
  };
}
pages['shop-pickup-management'] = scheduleBoard('pickup');
pages['shop-delivery-management'] = scheduleBoard('delivery');

pages['shop-manage-services'] = async function () {
  let data;
  const form = s => `<div class="field"><label for="sn">Service name</label><input id="sn" name="name" required maxlength="120" value="${esc(s?.name || '')}" placeholder="Regular wash, dry and fold"></div>
    <div class="grid-2"><div class="field"><label for="sc">Category</label><select id="sc" name="category_id">${data.categories.map(c => `<option value="${c.id}" ${s?.category_id == c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></div>
    <div class="field"><label for="su">Priced per</label><select id="su" name="unit">${['kg', 'piece', 'set'].map(u => `<option ${s?.unit === u ? 'selected' : ''}>${u}</option>`).join('')}</select></div></div>
    <div class="grid-2"><div class="field"><label for="sp">Price (PHP)</label><input id="sp" name="price" type="number" min="1" step="0.01" required value="${esc(s?.price || '')}"></div>
    <div class="field"><label for="sh">Turnaround (hours)</label><input id="sh" name="turnaround_hours" type="number" min="1" max="720" required value="${esc(s?.turnaround_hours || 48)}"></div></div>
    <div class="field"><label for="sd">Description</label><input id="sd" name="description" maxlength="255" value="${esc(s?.description || '')}"></div>
    <label style="font-weight:500"><input type="checkbox" name="is_active" value="1" ${!s || +s.is_active ? 'checked' : ''}> Customers can order this service</label>`;
  const draw = async () => {
    data = (await get('laundry-shop/manage-services.php')).data;
    $('#list').innerHTML = table([
      { h: 'Service', f: s => `<strong>${esc(s.name)}</strong><div class="small muted">${esc(s.category)}${s.description ? ' - ' + esc(s.description) : ''}</div>` },
      { h: 'Price', f: s => peso(s.price) + ' / ' + esc(s.unit) }, { h: 'Turnaround', f: s => s.turnaround_hours + ' h' },
      { h: 'Status', f: s => +s.is_active ? badge('Approved').replace('Approved', 'Active') : badge('Pending').replace('Pending', 'Hidden') },
      { h: '', cls: 'right', f: s => `<div class="actions"><button class="btn sm ghost" data-e="${s.id}">Edit</button><button class="btn sm danger" data-d="${s.id}">Delete</button></div>` },
    ], data.services, 'You have not added any services. Use "Add service" to list your first one.');
  };
  const payload = d => ({ ...d, is_active: d.is_active ? 1 : 0 });
  $('#add').onclick = () => modal('Add service', form(), { submit: 'Add service', onSubmit: async d => { await post('laundry-shop/manage-services.php', payload(d)); toast('Service added.'); draw(); } });
  $('#list').onclick = e => {
    const ed = e.target.closest('[data-e]'), rm = e.target.closest('[data-d]');
    if (ed) { const s = data.services.find(x => x.id == ed.dataset.e); modal('Edit service', form(s), { onSubmit: async d => { await put('laundry-shop/manage-services.php', { ...payload(d), service_id: s.id }); toast('Service updated.'); draw(); } }); }
    if (rm) { const s = data.services.find(x => x.id == rm.dataset.d); confirmBox('Delete ' + s.name + '?', 'Past orders keep their details. Hide the service instead if you only want to pause it.', async () => { await del('laundry-shop/manage-services.php', { service_id: s.id }); toast('Service deleted.'); draw(); }, 'Delete'); }
  };
  await draw();
};

pages['shop-reports'] = async function () {
  const f = $('#range');
  const draw = async () => {
    const d = (await get('laundry-shop/sales-reports.php', { from: f.from.value, to: f.to.value })).data, s = d.summary;
    f.from.value = d.from; f.to.value = d.to;
    $('#stats').innerHTML = stats([[s.orders, 'Orders received'], [s.delivered, 'Delivered'], [peso(s.collected), 'Payments collected'], [peso(s.outstanding), 'Still unpaid'], [d.rating.avg ? d.rating.avg + ' / 5' : 'None', `Rating (${d.rating.total} reviews)`]]);
    $('#daily').innerHTML = spark(d.daily, 'revenue', peso);
    $('#services').innerHTML = barList(d.byService, 'service_name', 'sales', peso);
    $('#reviews').innerHTML = d.reviews.length ? d.reviews.map(r => `<div class="notif"><div><span class="stars">${stars(r.rating)}</span> <strong>${esc(r.full_name)}</strong><div>${esc(r.comment || '')}</div></div><span class="small muted">${esc(fmtDate(r.created_at))}</span></div>`).join('') : '<div class="empty">No reviews yet.</div>';
  };
  f.onsubmit = e => { e.preventDefault(); draw().catch(fail_); };
  $('#printBtn').onclick = () => window.print();
  await draw();
};

pages['shop-profile'] = async function () {
  const f = $('#shopForm'), s = (await get('laundry-shop/profile.php')).data;
  ['shop_name', 'address', 'phone', 'description', 'delivery_fee'].forEach(k => f[k].value = s[k] ?? '');
  f.opening_time.value = s.opening_time.slice(0, 5); f.closing_time.value = s.closing_time.slice(0, 5);
  f.is_open.checked = +s.is_open === 1;
  $('#owner').textContent = s.owner_name + ' (' + s.email + ')';
  const prev = $('#logoPrev');
  const showLogo = url => prev.innerHTML = url ? `<img src="${ROOT}${esc(url)}" alt="Shop logo" style="width:100%;height:100%;object-fit:contain;background:#fff">` : 'No logo';
  showLogo(s.logo);
  f.logo.onchange = () => { const file = f.logo.files[0]; if (!file) return; if (file.size > 2 * 1024 * 1024) { toast('The image must be 2 MB or smaller.', true); f.logo.value = ''; return; } prev.innerHTML = `<img src="${URL.createObjectURL(file)}" alt="" style="width:100%;height:100%;object-fit:contain;background:#fff">`; };
  f.onsubmit = async e => {
    e.preventDefault();
    const b = $('[type=submit]', f), err = $('.form-error', f); err.textContent = ''; b.disabled = true;
    const fd = new FormData(f); fd.set('is_open', f.is_open.checked ? '1' : '0');
    try { const r = await post('laundry-shop/profile.php', fd); toast(r.message); if (r.data.logo) showLogo(r.data.logo); f.logo.value = ''; } catch (ex) { err.textContent = ex.message; } finally { b.disabled = false; }
  };
};
