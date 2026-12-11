/* Customer pages */
const logoOf = s => s.logo ? `<img src="${ROOT}${esc(s.logo)}" alt="">` : esc((s.shop_name || '?').trim()[0].toUpperCase());

function shopCard(s, actions = true) {
  return `<article class="shop-card"><div class="thumb">${logoOf(s)}</div><div class="body">
    <h3>${esc(s.shop_name)}</h3><p class="small muted">${esc(s.address)}</p>
    <p class="small">${s.rating ? `<span class="stars" aria-hidden="true">${stars(s.rating)}</span> ${s.rating} (${s.reviews_count})` : 'No reviews yet'}</p>
    <div class="meta"><span>${s.from_price ? 'From ' + peso(s.from_price) : 'No services yet'}</span><span>${+s.is_open ? 'Open' : 'Closed'} ${esc(fmtTime(s.opening_time))} to ${esc(fmtTime(s.closing_time))}</span></div>
    ${actions ? `<div class="row" style="margin-top:.7rem"><button class="btn sm ghost" data-view="${s.id}">View services</button>${+s.is_open && s.services_count > 0 ? `<a class="btn sm" href="create-order.html?shop=${s.id}">Order here</a>` : ''}</div>` : ''}
  </div></article>`;
}

pages['customer-dashboard'] = async function () {
  const d = (await get('customer/dashboard.php')).data;
  $('#hello').textContent = 'Welcome, ' + d.name.split(' ')[0];
  $('#stats').innerHTML = stats([[d.stats.active, 'Orders in progress'], [d.stats.delivered, 'Orders delivered'], [d.stats.total, 'Orders placed'], [peso(d.unpaid), 'Still to pay']]);
  $('#active').innerHTML = d.active_orders.length ? `<div class="cards">${d.active_orders.map(o => `<article class="order-card"><header><div><h3>${esc(o.order_no)}</h3><span class="small muted">${esc(o.shop_name)}</span></div>${badge(o.status)}</header>
    <dl><dt>Pickup</dt><dd>${esc(fmtDate(o.pickup_date))}</dd><dt>Delivery</dt><dd>${esc(fmtDate(o.delivery_date))}</dd><dt>Total</dt><dd>${peso(o.total)}</dd></dl>
    <footer><a class="btn sm ghost" href="order-tracking.html?order=${o.id}">Track</a></footer></article>`).join('')}</div>`
    : '<div class="empty">No orders in progress. <a href="create-order.html">Book a pickup</a> when you are ready.</div>';
  if (d.to_review.length) {
    $('#review').classList.remove('hidden');
    $('#reviewList').innerHTML = d.to_review.map(o => `<div class="row between" style="padding:.4rem 0"><span>${esc(o.order_no)} from ${esc(o.shop_name)}</span><a class="btn sm ghost" href="order-tracking.html?order=${o.id}">Leave a review</a></div>`).join('');
  }
};

pages['customer-shops'] = async function () {
  const draw = async () => {
    const rows = (await get('customer/get-shops.php', { q: $('#q').value.trim() })).data;
    $('#list').innerHTML = rows.length ? `<div class="shop-grid">${rows.map(s => shopCard(s)).join('')}</div>` : '<div class="empty">No shops match your search.</div>';
  };
  $('#q').oninput = debounce(() => draw().catch(fail_));
  $('#list').onclick = async e => {
    const b = e.target.closest('[data-view]'); if (!b) return;
    await run(b, async () => {
      const s = (await get('customer/get-shops.php', { id: b.dataset.view })).data;
      modal(s.shop_name, `<p class="muted small">${esc(s.address)}${s.phone ? ' | ' + esc(s.phone) : ''}</p>${s.description ? `<p>${esc(s.description)}</p>` : ''}
        <h4>Services</h4>${s.services.length ? s.services.map(x => `<div class="row between" style="padding:.35rem 0;border-bottom:1px solid var(--line)"><span>${esc(x.name)}<span class="small muted"> ${esc(x.category)}, ready in ${x.turnaround_hours}h</span></span><strong>${peso(x.price)}/${esc(x.unit)}</strong></div>`).join('') : '<p class="muted">No services listed yet.</p>'}
        <p class="small muted" style="margin-top:.8rem">Delivery fee ${peso(s.delivery_fee)}</p>
        <h4>Reviews</h4>${s.reviews.length ? s.reviews.map(r => `<p><span class="stars">${stars(r.rating)}</span> ${esc(r.full_name)}<br>${esc(r.comment || '')}</p>`).join('') : '<p class="muted">No reviews yet.</p>'}`, { wide: true, cancel: 'Close' });
    });
  };
  $('#q').oninput = debounce(() => draw().catch(fail_));
  await draw();
};

pages['customer-services'] = async function () {
  const sel = $('#cat');
  const draw = async () => {
    const d = (await get('customer/get-services.php', { category_id: sel.value })).data;
    if (sel.options.length === 1) d.categories.forEach(c => sel.add(new Option(c.name, c.id)));
    $('#list').innerHTML = table([
      { h: 'Service', f: s => `<strong>${esc(s.name)}</strong><div class="small muted">${esc(s.category)}${s.description ? ' - ' + esc(s.description) : ''}</div>` },
      { h: 'Shop', f: s => esc(s.shop_name) }, { h: 'Price', f: s => peso(s.price) + ' / ' + esc(s.unit) }, { h: 'Turnaround', f: s => s.turnaround_hours + ' hours' },
      { h: '', cls: 'right', f: s => +s.is_open ? `<a class="btn sm ghost" href="create-order.html?shop=${s.shop_id}&service=${s.id}">Order</a>` : '<span class="small muted">Closed</span>' },
    ], d.services, 'No services are listed yet.');
  };
  sel.onchange = () => draw().catch(fail_);
  await draw();
};

pages['customer-create-order'] = async function () {
  const form = $('#orderForm'), params = new URLSearchParams(location.search);
  const shops = (await get('customer/get-shops.php')).data.filter(s => +s.is_open && s.services_count > 0);
  const prof = (await get('customer/profile.php')).data.profile;
  if (!shops.length) { $('#orderBody').innerHTML = '<div class="empty">No shops are accepting orders right now. Please check back soon.</div>'; return; }
  const sel = $('#shop');
  sel.innerHTML = shops.map(s => `<option value="${s.id}">${esc(s.shop_name)}</option>`).join('');
  if (params.get('shop') && shops.some(s => s.id == params.get('shop'))) sel.value = params.get('shop');
  form.pickup_address.value = prof.address || '';
  form.pickup_date.min = form.delivery_date.min = today();
  form.pickup_date.value = today();
  let services = [], fee = 0;

  const total = () => {
    let sub = 0; const lines = [];
    $$('.svc-row', form).forEach(r => { const q = parseFloat($('input', r).value) || 0; if (q > 0) { const s = services.find(x => x.id == r.dataset.id); sub += q * s.price; lines.push(`<tr><td>${esc(s.name)} x ${q} ${esc(s.unit)}</td><td class="right">${peso(q * s.price)}</td></tr>`); } });
    $('#bill').innerHTML = lines.length ? `${lines.join('')}<tr><td>Delivery fee</td><td class="right">${peso(fee)}</td></tr><tr class="total"><td>Total</td><td class="right">${peso(sub + fee)}</td></tr>` : '<tr><td class="muted">Enter a quantity for at least one service.</td></tr>';
  };
  const load = async () => {
    const s = (await get('customer/get-shops.php', { id: sel.value })).data;
    services = s.services.map(x => ({ ...x, price: +x.price })); fee = +s.delivery_fee;
    $('#svcList').innerHTML = services.map(x => `<div class="svc-row" data-id="${x.id}"><div><strong>${esc(x.name)}</strong><div class="small muted">${esc(x.category)}, ready in ${x.turnaround_hours}h</div></div>
      <div><label class="small" for="q${x.id}" style="margin:0">${esc(x.unit === 'kg' ? 'Kilograms' : x.unit === 'set' ? 'Sets' : 'Pieces')}</label><input id="q${x.id}" type="number" min="0" max="100" step="${x.unit === 'kg' ? '0.5' : '1'}" value="${params.get('service') == x.id ? 1 : ''}"></div>
      <div class="line right">${peso(x.price)}/${esc(x.unit)}</div></div>`).join('');
    total();
  };
  sel.onchange = () => { params.delete('service'); load().catch(fail_); };
  form.oninput = total;
  await load();

  form.onsubmit = async e => {
    e.preventDefault();
    const items = $$('.svc-row', form).map(r => ({ service_id: +r.dataset.id, quantity: parseFloat($('input', r).value) || 0 })).filter(i => i.quantity > 0);
    const err = $('.form-error', form); err.textContent = '';
    const b = $('[type=submit]', form); b.disabled = true;
    try {
      const r = await post('customer/create-order.php', { shop_id: +sel.value, items, pickup_address: form.pickup_address.value, delivery_address: form.delivery_address.value,
        pickup_date: form.pickup_date.value, pickup_time: form.pickup_time.value, delivery_date: form.delivery_date.value, delivery_time: form.delivery_time.value,
        payment_method: form.payment_method.value, notes: form.notes.value });
      toast(r.message); setTimeout(() => location.href = 'order-tracking.html?order=' + r.data.order_id, 900);
    } catch (ex) { err.textContent = ex.message; b.disabled = false; }
  };
};

pages['customer-order-tracking'] = async function () {
  const orders = (await get('customer/order-history.php')).data, sel = $('#pick');
  if (!orders.length) { $('#detail').innerHTML = '<div class="empty">You have no orders yet. <a href="create-order.html">Place your first order</a>.</div>'; sel.parentElement.classList.add('hidden'); return; }
  sel.innerHTML = orders.map(o => `<option value="${o.id}">${esc(o.order_no)} - ${esc(o.shop_name)} (${esc(o.status)})</option>`).join('');
  const wanted = new URLSearchParams(location.search).get('order');
  if (wanted && orders.some(o => o.id == wanted)) sel.value = wanted;

  const load = async () => {
    const o = (await get('customer/track-order.php', { order_id: sel.value })).data;
    $('#detail').innerHTML = `<div class="tracker">
      <div class="tag hole"><h2 style="margin-bottom:.2rem">${esc(o.order_no)}</h2><p class="muted small">${esc(o.shop_name)}${o.shop_phone ? ' | ' + esc(o.shop_phone) : ''}</p>${timeline(o)}</div>
      <div class="stack">
        <div class="panel"><h2>Schedule</h2>
          <p><strong>Pickup</strong> ${badge(o.pickup.status)}<br>${esc(fmtDate(o.pickup.pickup_date))} at ${esc(fmtTime(o.pickup.pickup_time))}<br><span class="small muted">${esc(o.pickup.pickup_address)}</span></p>
          <p style="margin:0"><strong>Delivery</strong> ${badge(o.delivery.status)}<br>${esc(fmtDate(o.delivery.delivery_date))} at ${esc(fmtTime(o.delivery.delivery_time))}<br><span class="small muted">${esc(o.delivery.delivery_address)}</span>${o.delivery.rider_name ? `<br><span class="small">Rider: ${esc(o.delivery.rider_name)}</span>` : ''}</p></div>
        <div class="panel"><h2>Bill</h2><table class="bill">${o.items.map(i => `<tr><td>${esc(i.service_name)} x ${+i.quantity} ${esc(i.unit)}</td><td class="right">${peso(i.line_total)}</td></tr>`).join('')}
          <tr><td>Delivery fee</td><td class="right">${peso(o.delivery_fee)}</td></tr><tr class="total"><td>Total</td><td class="right">${peso(o.total)}</td></tr></table>
          <p class="small" style="margin:.8rem 0 0">${esc(o.payment.method)}: ${badge(o.payment.status)}${o.payment.reference_no ? ' Ref ' + esc(o.payment.reference_no) : ''}</p></div>
        ${o.status === 'Delivered' ? `<div class="panel" id="rev"><h2>Your review</h2>${o.review ? `<p><span class="stars">${stars(o.review.rating)}</span><br>${esc(o.review.comment || '')}</p>` : `<form id="revForm"><div class="star-input" role="radiogroup" aria-label="Rating">${[1, 2, 3, 4, 5].map(n => `<button type="button" data-n="${n}" aria-label="${n} stars">\u2605</button>`).join('')}</div>
          <div class="field" style="margin-top:.7rem"><label for="rc">Comment (optional)</label><textarea id="rc" maxlength="500"></textarea></div><div class="form-error"></div><button class="btn" type="submit">Send review</button></form>`}</div>` : ''}
        ${o.status === 'Pending' ? '<button class="btn danger" id="cancelBtn">Cancel this order</button>' : ''}
      </div></div>`;
    const cb = $('#cancelBtn');
    if (cb) cb.onclick = () => confirmBox('Cancel order ' + o.order_no + '?', 'The shop has not accepted it yet, so you can cancel for free.', async () => { await put('customer/order-history.php', { order_id: o.id }); toast('Order cancelled.'); load(); }, 'Cancel order');
    const rf = $('#revForm');
    if (rf) { let rating = 0; rf.onclick = e => { const b = e.target.closest('[data-n]'); if (!b) return; rating = +b.dataset.n; $$('[data-n]', rf).forEach(x => x.classList.toggle('on', +x.dataset.n <= rating)); };
      rf.onsubmit = async e => { e.preventDefault(); try { await post('customer/submit-review.php', { order_id: o.id, rating, comment: $('#rc').value }); toast('Thanks for your feedback.'); load(); } catch (ex) { $('.form-error', rf).textContent = ex.message; } }; }
  };
  sel.onchange = () => load().catch(fail_);
  await load();
};

pages['customer-order-history'] = async function () {
  let all = [];
  const draw = v => {
    const rows = all.filter(o => v === 'all' || (v === 'active' ? !['Delivered', 'Cancelled', 'Rejected'].includes(o.status) : ['Delivered', 'Cancelled', 'Rejected'].includes(o.status)));
    $('#list').innerHTML = table([
      { h: 'Order', f: o => `<strong>${esc(o.order_no)}</strong><div class="small muted">${esc(fmtDateTime(o.created_at))}</div>` },
      { h: 'Shop', f: o => esc(o.shop_name) }, { h: 'Status', f: o => badge(o.status) },
      { h: 'Payment', f: o => badge(o.payment_status) + `<div class="small muted">${esc(o.method)}</div>` }, { h: 'Total', cls: 'right', f: o => peso(o.total) },
      { h: '', cls: 'right', f: o => `<div class="actions"><a class="btn sm ghost" href="order-tracking.html?order=${o.id}">${o.status === 'Delivered' && !+o.reviewed ? 'Track / review' : 'Track'}</a>${o.status === 'Pending' ? `<button class="btn sm danger" data-cancel="${o.id}" data-no="${esc(o.order_no)}">Cancel</button>` : ''}</div>` },
    ], rows, 'No orders in this view.');
  };
  const reload = async (v = 'all') => { all = (await get('customer/order-history.php')).data; draw(v); };
  $('#list').onclick = e => { const b = e.target.closest('[data-cancel]'); if (!b) return;
    confirmBox('Cancel order ' + b.dataset.no + '?', 'This cannot be undone.', async () => { await put('customer/order-history.php', { order_id: +b.dataset.cancel }); toast('Order cancelled.'); reload($('#tabs [aria-selected=true]').dataset.v); }, 'Cancel order'); };
  all = (await get('customer/order-history.php')).data;
  tabs($('#tabs'), [['all', 'All'], ['active', 'In progress'], ['closed', 'Finished']], draw);
};

pages['customer-profile'] = async function () {
  const f = $('#profileForm'), d = (await get('customer/profile.php')).data;
  f.full_name.value = d.profile.full_name; f.email.value = d.profile.email; f.phone.value = d.profile.phone; f.address.value = d.profile.address || '';
  $('#stats').innerHTML = stats([[d.stats.orders, 'Orders placed'], [peso(d.stats.spent), 'Spent on delivered orders']]);
  f.onsubmit = async e => { e.preventDefault(); const b = $('[type=submit]', f), err = $('.form-error', f); err.textContent = ''; b.disabled = true;
    try { toast((await put('customer/profile.php', { full_name: f.full_name.value, phone: f.phone.value, address: f.address.value })).message); } catch (ex) { err.textContent = ex.message; } finally { b.disabled = false; } };
};
