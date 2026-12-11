/* Administrator pages */
const roleName = r => r === 'shop_owner' ? 'Laundry shop' : r === 'rider' ? 'Rider' : 'Customer';

function accountDetails(a) {
  return `<strong>${esc(a.full_name)}</strong><div class="small muted">${esc(a.email)}<br>${esc(a.phone)}</div>`;
}

async function approve(id, after) {
  await run(null, async () => { const r = await post('admin/approve-account.php', { user_id: id }); toast(r.message); after(); });
}
function rejectDialog(id, name, after) {
  modal('Reject ' + name, `<div class="field"><label for="rr">Reason (the applicant will see this)</label><textarea id="rr" name="reason" required maxlength="255" placeholder="For example: the shop address could not be verified."></textarea></div>`,
    { submit: 'Reject account', onSubmit: async d => { const r = await post('admin/reject-account.php', { user_id: id, reason: d.reason }); toast(r.message); after(); } });
}
function suspendDialog(id, name, after) {
  modal('Suspend ' + name, `<div class="field"><label for="sr">Reason</label><textarea id="sr" name="reason" required maxlength="255"></textarea></div><p class="small muted">They are logged out of protected pages immediately.</p>`,
    { submit: 'Suspend', onSubmit: async d => { const r = await put('admin/manage-users.php', { user_id: id, status: 'Suspended', reason: d.reason }); toast(r.message); after(); } });
}
async function reactivate(id, after) { await run(null, async () => { const r = await put('admin/manage-users.php', { user_id: id, status: 'Approved' }); toast(r.message); after(); }); }
function deleteDialog(id, name, after) {
  confirmBox('Delete ' + name + '?', 'This permanently removes the account and its data. This cannot be undone.', async () => { const r = await del('admin/manage-users.php', { user_id: id }); toast(r.message); after(); }, 'Delete account');
}
function bindActions(el, afterDraw) {
  const after = () => Promise.resolve(afterDraw()).then(refreshNavCounts);
  el.onclick = e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = +b.dataset.id, name = b.dataset.name;
    ({ approve: () => approve(id, after), reject: () => rejectDialog(id, name, after), suspend: () => suspendDialog(id, name, after),
       reactivate: () => reactivate(id, after), delete: () => deleteDialog(id, name, after) })[b.dataset.act]();
  };
}
const btn = (act, a, label, cls = 'ghost') => `<button class="btn sm ${cls}" data-act="${act}" data-id="${a.id}" data-name="${esc(a.full_name)}">${label}</button>`;

pages['admin-dashboard'] = async function () {
  const draw = async () => {
    const d = (await get('admin/dashboard.php')).data, s = d.stats;
    $('#stats').innerHTML = stats([[s.pending_accounts, 'Accounts waiting for approval'], [s.customers, 'Active customers'], [s.shops, 'Active laundry shops'], [s.orders_active, 'Orders in progress'], [s.orders_total, 'Orders all time'], [peso(s.revenue), 'Payments collected']]);
    $('#pending').innerHTML = table([
      { h: 'Applicant', f: a => accountDetails(a) },
      { h: 'Type', f: a => roleName(a.role) + (a.shop_name ? `<div class="small muted">${esc(a.shop_name)}</div>` : '') },
      { h: '', cls: 'right', f: a => `<div class="actions">${btn('approve', a, 'Approve', '')}${btn('reject', a, 'Reject', 'danger')}</div>` },
    ], d.pending, 'No accounts are waiting for approval.');
    $('#recent').innerHTML = table([
      { h: 'Order', f: o => `<strong>${esc(o.order_no)}</strong><div class="small muted">${esc(fmtDateTime(o.created_at))}</div>` },
      { h: 'Customer / shop', f: o => `${esc(o.customer)}<div class="small muted">${esc(o.shop_name)}</div>` },
      { h: 'Status', f: o => badge(o.status) }, { h: 'Total', cls: 'right', f: o => peso(o.total) },
    ], d.recent_orders, 'No orders have been placed yet.');
  };
  bindActions($('#pending'), draw);
  await draw();
};

pages['admin-approvals'] = async function () {
  let status = 'Pending';
  const draw = async () => {
    const rows = (await get('admin/pending-accounts.php', { status })).data;
    $('#list').innerHTML = table([
      { h: 'Applicant', f: a => accountDetails(a) },
      { h: 'Type', f: a => roleName(a.role) },
      { h: 'Details', f: a => a.role === 'shop_owner'? `<strong>${esc(a.shop_name)}</strong><div class="small muted">${esc(a.shop_address)}</div>`: a.role === 'rider'? `<strong>${esc(a.vehicle_type || 'Rider')}${a.plate_number ? ' (' + esc(a.plate_number) + ')' : ''}</strong><div class="small muted">${esc(a.service_area || '')}</div>`: `<span class="small muted">${esc(a.address)}</span>` },
      { h: 'Applied', f: a => esc(fmtDate(a.created_at)) },
      { h: status === 'Pending' ? '' : 'Note', cls: status === 'Pending' ? 'right' : '', f: a => status === 'Pending' ? `<div class="actions">${btn('approve', a, 'Approve', '')}${btn('reject', a, 'Reject', 'danger')}</div>` : esc(a.status_reason || '') },
    ], rows, `No ${status.toLowerCase()} accounts.`);
  };
  bindActions($('#list'), draw);
  tabs($('#tabs'), [['Pending', 'Pending'], ['Approved', 'Approved'], ['Rejected', 'Rejected'], ['Suspended', 'Suspended']], v => { status = v; draw().catch(fail_); });
};

pages['admin-customers'] = async function () {
  const draw = async () => {
    const rows = (await get('admin/manage-users.php', { role: $('#role').value, status: $('#status').value, q: $('#q').value.trim() })).data;
    $('#list').innerHTML = table([
      { h: 'Name', f: a => accountDetails(a) },
      { h: 'Type', f: a => roleName(a.role) },
      { h: 'Address', f: a => `<span class="small">${esc(a.address || '')}</span>` },
      { h: 'Orders', f: a => a.role === 'customer' ? a.orders_count : '' },
      { h: 'Status', f: a => badge(a.account_status) + (a.status_reason ? `<div class="small muted">${esc(a.status_reason)}</div>` : '') },
      { h: '', cls: 'right', f: a => `<div class="actions">${a.account_status === 'Suspended' ? btn('reactivate', a, 'Reactivate') : a.account_status === 'Approved' ? btn('suspend', a, 'Suspend') : a.account_status === 'Pending' ? btn('approve', a, 'Approve', '') : ''}${btn('delete', a, 'Delete', 'danger')}</div>` },
    ], rows, 'No accounts match these filters.');
  };
  bindActions($('#list'), draw);
  $('#q').oninput = debounce(() => draw().catch(fail_));
  $('#role').onchange = $('#status').onchange = () => draw().catch(fail_);
  await draw();
};

pages['admin-laundry-shops'] = async function () {
  const draw = async () => {
    const rows = (await get('admin/manage-shops.php')).data;
    $('#list').innerHTML = table([
      { h: 'Shop', f: s => `<strong>${esc(s.shop_name)}</strong><div class="small muted">${esc(s.address)}</div>` },
      { h: 'Owner', f: s => `${esc(s.owner_name)}<div class="small muted">${esc(s.email)}</div>` },
      { h: 'Services', f: s => s.services_count }, { h: 'Orders', f: s => s.orders_count },
      { h: 'Rating', f: s => s.rating ? `${s.rating} / 5` : '<span class="muted">None yet</span>' },
      { h: 'Account', f: s => badge(s.account_status) + (+s.is_open ? '' : '<div class="small muted">Closed</div>') },
      { h: 'Featured', f: s => `<label style="margin:0;font-weight:500"><input type="checkbox" data-feat="${s.id}" ${+s.is_featured ? 'checked' : ''}> Show on home</label>` },
      { h: '', cls: 'right', f: s => { const a = { id: s.owner_id, full_name: s.owner_name }; return `<div class="actions">${s.account_status === 'Suspended' ? btn('reactivate', a, 'Reactivate') : s.account_status === 'Approved' ? btn('suspend', a, 'Suspend') : s.account_status === 'Pending' ? btn('approve', a, 'Approve', '') : ''}</div>`; } },
    ], rows, 'No laundry shops have registered yet.');
  };
  bindActions($('#list'), draw);
  $('#list').addEventListener('change', async e => {
    const c = e.target.closest('[data-feat]'); if (!c) return;
    try { toast((await put('admin/manage-shops.php', { shop_id: +c.dataset.feat, is_featured: c.checked })).message); } catch (ex) { c.checked = !c.checked; fail_(ex); }
  });
  await draw();
};

pages['admin-services'] = async function () {
  const catForm = c => `<div class="field"><label for="cn">Category name</label><input id="cn" name="name" required maxlength="80" value="${esc(c?.name || '')}"></div>
    <div class="field"><label for="cd">Description</label><input id="cd" name="description" maxlength="255" value="${esc(c?.description || '')}"></div>
    ${c ? `<label style="font-weight:500"><input type="checkbox" name="is_active" value="1" ${+c.is_active ? 'checked' : ''}> Available for shops to use</label>` : ''}`;
  let cache;
  const draw = async () => {
    cache = (await get('admin/manage-services.php')).data;
    $('#cats').innerHTML = table([
      { h: 'Category', f: c => `<strong>${esc(c.name)}</strong><div class="small muted">${esc(c.description || '')}</div>` },
      { h: 'Services', f: c => c.services_count }, { h: 'Status', f: c => badge(+c.is_active ? 'Approved' : 'Suspended').replace(/Approved|Suspended/, +c.is_active ? 'Active' : 'Hidden') },
      { h: '', cls: 'right', f: c => `<div class="actions"><button class="btn sm ghost" data-edit="${c.id}">Edit</button><button class="btn sm danger" data-rm="${c.id}">Delete</button></div>` },
    ], cache.categories, 'No categories yet.');
    $('#svcs').innerHTML = table([
      { h: 'Service', f: s => `<strong>${esc(s.name)}</strong><div class="small muted">${esc(s.category)}</div>` },
      { h: 'Shop', f: s => esc(s.shop_name) }, { h: 'Price', f: s => peso(s.price) + ' / ' + esc(s.unit) },
      { h: 'Listed', f: s => `<input type="checkbox" data-svc="${s.id}" ${+s.is_active ? 'checked' : ''} aria-label="Listed">` },
    ], cache.services, 'Shops have not added services yet.');
  };
  $('#cats').onclick = e => {
    const ed = e.target.closest('[data-edit]'), rm = e.target.closest('[data-rm]');
    if (ed) { const c = cache.categories.find(x => x.id == ed.dataset.edit); modal('Edit category', catForm(c), { onSubmit: async d => { await put('admin/manage-services.php', { category_id: c.id, name: d.name, description: d.description, is_active: d.is_active ? 1 : 0 }); toast('Category updated.'); draw(); } }); }
    if (rm) { const c = cache.categories.find(x => x.id == rm.dataset.rm); confirmBox('Delete ' + c.name + '?', 'Categories that shops still use cannot be deleted.', async () => { await del('admin/manage-services.php', { category_id: c.id }); toast('Category deleted.'); draw(); }, 'Delete'); }
  };
  $('#svcs').addEventListener('change', async e => {
    const c = e.target.closest('[data-svc]'); if (!c) return;
    try { await put('admin/manage-services.php', { service_id: +c.dataset.svc, is_active: c.checked ? 1 : 0 }); toast('Service updated.'); } catch (ex) { c.checked = !c.checked; fail_(ex); }
  });
  $('#addCat').onclick = () => modal('Add category', catForm(), { submit: 'Add category', onSubmit: async d => { await post('admin/manage-services.php', d); toast('Category added.'); draw(); } });
  await draw();
};

pages['admin-orders'] = async function () {
  const draw = async () => {
    const rows = (await get('admin/orders.php', { status: $('#status').value })).data;
    $('#list').innerHTML = table([
      { h: 'Order', f: o => `<strong>${esc(o.order_no)}</strong><div class="small muted">${esc(fmtDateTime(o.created_at))}</div>` },
      { h: 'Customer', f: o => esc(o.customer) }, { h: 'Shop', f: o => esc(o.shop_name) },
      { h: 'Status', f: o => badge(o.status) },
      { h: 'Payment', f: o => `${badge(o.payment_status || 'Unpaid')}<div class="small muted">${esc(o.method || '')}</div>` },
      { h: 'Total', cls: 'right', f: o => peso(o.total) },
    ], rows, 'No orders match this filter.');
  };
  $('#status').onchange = () => draw().catch(fail_);
  await draw();
};

pages['admin-reports'] = async function () {
  const f = $('#range');
  const draw = async () => {
    const d = (await get('admin/reports.php', { from: f.from.value, to: f.to.value })).data, s = d.summary;
    f.from.value = d.from; f.to.value = d.to;
    $('#stats').innerHTML = stats([[s.orders, 'Orders placed'], [peso(s.booked), 'Order value (excluding cancelled)'], [peso(s.collected), 'Payments collected']]);
    $('#daily').innerHTML = spark(d.daily, 'revenue', peso);
    $('#status').innerHTML = barList(d.byStatus, 'status', 'total');
    $('#top').innerHTML = table([
      { h: 'Shop', f: x => esc(x.shop_name) }, { h: 'Orders', f: x => x.orders }, { h: 'Collected', f: x => peso(x.revenue) }, { h: 'Rating', f: x => x.rating ? x.rating + ' / 5' : '' },
    ], d.topShops, 'No orders in this period.');
    const rows = {}; d.signups.forEach(x => { (rows[x.role] ||= { role: x.role })[x.account_status] = x.total; });
    $('#signups').innerHTML = table([{ h: 'Account type', f: x => roleName(x.role) }, ...['Pending', 'Approved', 'Rejected', 'Suspended'].map(k => ({ h: k, f: x => x[k] || 0 }))], Object.values(rows), 'No accounts yet.');
    $('#logs').innerHTML = table([{ h: 'When', f: l => esc(fmtDateTime(l.created_at)) }, { h: 'Admin', f: l => esc(l.admin || '') }, { h: 'Action', f: l => esc(l.action.replace(/_/g, ' ')) }, { h: 'Details', f: l => esc(l.details || '') }], d.logs, 'No admin activity yet.');
  };
  f.onsubmit = e => { e.preventDefault(); draw().catch(fail_); };
  await draw();
};
