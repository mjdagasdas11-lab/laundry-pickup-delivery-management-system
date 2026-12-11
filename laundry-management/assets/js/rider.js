/* Rider pages */
pages['rider-dashboard'] = async function () {
  const draw = async () => {
    const d = (await get('rider/dashboard.php')).data, s = d.stats, r = d.rider;
    $('#hello').textContent = 'Welcome, ' + r.full_name.split(' ')[0];
    $('#vehicleInfo').textContent = r.vehicle_type + (r.plate_number ? ' (' + r.plate_number + ')' : '') + ' · Area: ' + r.service_area;
    const ab = $('#availBtn');
    ab.textContent = r.is_available ? 'Online · Accepting trips' : 'Offline · Paused';
    ab.className = r.is_available ? 'btn' : 'btn ghost';
    ab.onclick = () => run(ab, async () => {
      const res = await put('rider/dashboard.php', { is_available: !r.is_available });
      toast(res.message); draw();
    });
    $('#stats').innerHTML = stats([
      [s.pickups_today, 'Pickups today'],
      [s.deliveries_today, 'Deliveries today'],
      [s.out_for_delivery, 'Out for delivery'],
      [s.completed_trips, 'Completed trips'],
      [peso(s.cod_collected_today), 'COD collected today'],
    ]);
    $('#pickups').innerHTML = d.upcoming_pickups.length ? table([
      { h: 'Order', f: x => `<strong>${esc(x.order_no)}</strong><div class="small muted">${esc(x.shop_name)}</div>` },
      { h: 'When', f: x => `${esc(fmtDate(x.sched_date))}<div class="small muted">${esc(fmtTime(x.sched_time))}</div>` },
      { h: 'Address', f: x => `<span class="small">${esc(x.address)}</span>` },
    ], d.upcoming_pickups) : '<div class="empty">No assigned pickups right now.</div>';
    $('#deliveries').innerHTML = d.upcoming_deliveries.length ? table([
      { h: 'Order', f: x => `<strong>${esc(x.order_no)}</strong><div class="small muted">${esc(x.shop_name)}</div>` },
      { h: 'COD', f: x => x.method === 'Cash on Delivery' && x.payment_status === 'Unpaid' ? peso(x.total) : '<span class="muted">Paid</span>' },
      { h: 'Status', f: x => badge(x.status) },
    ], d.upcoming_deliveries) : '<div class="empty">No assigned deliveries right now.</div>';
  };
  await draw();
};

pages['rider-pickups'] = async function () {
  let tab = 'assigned', rows = [];
  const draw = async () => {
    rows = (await get('rider/pickups.php', { tab })).data;
    $('#list').innerHTML = rows.length ? `<div class="cards">${rows.map(r => `
      <article class="order-card"><header><div><h3>${esc(r.order_no)}</h3><span class="small muted">${esc(r.shop_name)}</span></div>${badge(r.status)}</header>
      <dl><dt>Customer</dt><dd>${esc(r.customer)}<br><span class="small muted">${esc(r.customer_phone)}</span></dd>
      <dt>Pickup</dt><dd>${esc(fmtDate(r.pickup_date))}, ${esc(fmtTime(r.pickup_time))}<br><span class="small muted">${esc(r.pickup_address)}</span></dd>
      <dt>Shop</dt><dd><span class="small muted">${esc(r.shop_address)}</span></dd></dl>
      ${r.notes ? `<p class="small"><strong>Note:</strong> ${esc(r.notes)}</p>` : ''}
      <footer>
        ${tab === 'open' ? `<button class="btn sm" data-act="claim" data-id="${r.order_id}">Claim pickup</button>` : ''}
        ${tab !== 'open' && r.status === 'Scheduled' && r.order_status === 'Accepted' ? `<button class="btn sm" data-act="Picked Up" data-id="${r.order_id}">Mark picked up</button><button class="btn sm danger" data-act="Missed" data-id="${r.order_id}">Missed</button>` : ''}
      </footer></article>`).join('')}</div>` : '<div class="empty">No pickups in this view.</div>';
  };
  $('#list').onclick = async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = +b.dataset.id, act = b.dataset.act;
    if (act === 'Missed') {
      modal('Report missed pickup', '<div class="field"><label for="mn">Reason</label><textarea id="mn" name="note" required maxlength="255"></textarea></div>',
        { submit: 'Submit', onSubmit: async d => { await put('rider/pickups.php', { order_id: id, action: 'Missed', note: d.note }); toast('Pickup marked missed.'); draw().then(refreshNavCounts); } });
      return;
    }
    await run(b, async () => { await put('rider/pickups.php', { order_id: id, action: act }); toast('Pickup updated.'); draw().then(refreshNavCounts); });
  };
  tabs($('#tabs'), [['assigned', 'Assigned to me'], ['today', 'Today'], ['open', 'Open pool'], ['done', 'Completed']], v => { tab = v; draw().catch(fail_); });
};

pages['rider-deliveries'] = async function () {
  let tab = 'assigned', rows = [];
  const draw = async () => {
    rows = (await get('rider/deliveries.php', { tab })).data;
    $('#list').innerHTML = rows.length ? `<div class="cards">${rows.map(r => {
      const needCod = r.method === 'Cash on Delivery' && r.payment_status === 'Unpaid';
      return `<article class="order-card"><header><div><h3>${esc(r.order_no)}</h3><span class="small muted">${esc(r.shop_name)}</span></div>${badge(r.status)}</header>
      <dl><dt>Customer</dt><dd>${esc(r.customer)}<br><span class="small muted">${esc(r.customer_phone)}</span></dd>
      <dt>Deliver</dt><dd>${esc(fmtDate(r.delivery_date))}, ${esc(fmtTime(r.delivery_time))}<br><span class="small muted">${esc(r.delivery_address)}</span></dd>
      <dt>Payment</dt><dd>${esc(r.method)} ${needCod ? `<strong>(${peso(r.total)} to collect)</strong>` : badge(r.payment_status)}</dd></dl>
      <footer>
        ${tab === 'open' ? `<button class="btn sm" data-act="claim" data-id="${r.order_id}">Claim delivery</button>` : ''}
        ${tab !== 'open' && r.status === 'Scheduled' && r.order_status === 'Ready for Delivery' ? `<button class="btn sm" data-act="Out for Delivery" data-id="${r.order_id}">Start delivery</button>` : ''}
        ${tab !== 'open' && r.status === 'Out for Delivery' ? `<button class="btn sm" data-act="Delivered" data-id="${r.order_id}">Mark delivered</button><button class="btn sm danger" data-act="Failed" data-id="${r.order_id}">Failed</button>` : ''}
      </footer></article>`;
    }).join('')}</div>` : '<div class="empty">No deliveries in this view.</div>';
  };
  $('#list').onclick = async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = +b.dataset.id, act = b.dataset.act, r = rows.find(x => x.order_id == id);
    if (act === 'Delivered' && r.method === 'Cash on Delivery' && r.payment_status === 'Unpaid') {
      modal('Complete delivery ' + r.order_no, `<p>Total COD to collect: <strong>${peso(r.total)}</strong></p><label style="font-weight:500"><input type="checkbox" name="cod_collected" value="1" checked> Cash collected from customer</label>`,
        { submit: 'Confirm delivered', onSubmit: async d => { await put('rider/deliveries.php', { order_id: id, action: 'Delivered', cod_collected: d.cod_collected ? 1 : 0 }); toast('Delivery completed.'); draw().then(refreshNavCounts); } });
      return;
    }
    if (act === 'Failed') {
      modal('Report failed delivery', '<div class="field"><label for="fn">Reason</label><textarea id="fn" name="note" required maxlength="255"></textarea></div>',
        { submit: 'Submit', onSubmit: async d => { await put('rider/deliveries.php', { order_id: id, action: 'Failed', note: d.note }); toast('Delivery marked failed.'); draw().then(refreshNavCounts); } });
      return;
    }
    await run(b, async () => { await put('rider/deliveries.php', { order_id: id, action: act }); toast('Delivery updated.'); draw().then(refreshNavCounts); });
  };
  tabs($('#tabs'), [['assigned', 'Assigned to me'], ['today', 'Today'], ['open', 'Open pool'], ['done', 'Finished']], v => { tab = v; draw().catch(fail_); });
};

pages['rider-history'] = async function () {
  const d = (await get('rider/history.php')).data;
  $('#stats').innerHTML = stats([
    [d.trips.length, 'Completed / logged trips'],
    [peso(d.cod.collected), 'COD collected'],
    [peso(d.cod.pending), 'COD pending collection'],
  ]);
  $('#list').innerHTML = table([
    { h: 'Date', f: t => esc(fmtDate(t.sched_date)) },
    { h: 'Type', f: t => esc(t.type) },
    { h: 'Order', f: t => `<strong>${esc(t.order_no)}</strong><div class="small muted">${esc(t.shop_name)}</div>` },
    { h: 'Customer', f: t => `${esc(t.customer)}<div class="small muted">${esc(t.address)}</div>` },
    { h: 'COD', f: t => t.cod_amount ? `${peso(t.cod_amount)} (${esc(t.payment_status)})` : '-' },
    { h: 'Status', f: t => badge(t.status) },
  ], d.trips, 'No completed trips yet.');
};

pages['rider-profile'] = async function () {
  const f = $('#riderForm'), d = (await get('rider/profile.php')).data;
  f.full_name.value = d.full_name; f.email.value = d.email; f.phone.value = d.phone; f.address.value = d.address || '';
  f.vehicle_type.value = d.vehicle_type; f.plate_number.value = d.plate_number || ''; f.service_area.value = d.service_area || '';
  f.is_available.checked = +d.is_available === 1;
  f.onsubmit = async e => {
    e.preventDefault(); const b = $('[type=submit]', f), err = $('.form-error', f); err.textContent = ''; b.disabled = true;
    try { toast((await put('rider/profile.php', { full_name: f.full_name.value, phone: f.phone.value, address: f.address.value, vehicle_type: f.vehicle_type.value, plate_number: f.plate_number.value, service_area: f.service_area.value, is_available: f.is_available.checked ? 1 : 0 })).message); }
    catch (ex) { err.textContent = ex.message; } finally { b.disabled = false; }
  };
};