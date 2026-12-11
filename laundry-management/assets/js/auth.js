/* Login and registration forms */
const ROOT_ = document.body.dataset.root || '';
const AUTH_API = ROOT_ + 'api/auth/';

async function authCall(file, body) {
  let res, json;
  try { res = await fetch(AUTH_API + file, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); json = await res.json(); }
  catch (e) { throw new Error('Cannot reach the server. Check that Apache and MySQL are running in XAMPP.'); }
  if (!json.success) { const err = new Error(json.message); err.data = json.data; throw err; }
  return json;
}

const loginForm = document.getElementById('loginForm');
if (loginForm) {
  // If already signed in, skip the form.
  fetch(AUTH_API + 'check-session.php', { credentials: 'same-origin' }).then(r => r.json()).then(j => { if (j.success) location.href = ROOT_ + j.data.home; }).catch(() => {});
  const params = new URLSearchParams(location.search);
  if (params.get('verified')) document.getElementById('flash').innerHTML = '<div class="notice ok">Email confirmed. You can log in once an administrator approves your account.</div>';
  if (params.get('reset')) document.getElementById('flash').innerHTML = '<div class="notice ok">Password updated. Log in with your new password.</div>';

  loginForm.addEventListener('submit', async e => {
    e.preventDefault();
    const err = document.getElementById('formError'), btn = loginForm.querySelector('button[type=submit]');
    err.textContent = ''; btn.disabled = true; btn.textContent = 'Logging in...';
    try {
      const r = await authCall('login.php', { email: loginForm.email.value.trim(), password: loginForm.password.value });
      sessionStorage.setItem('csrf', r.data.csrf_token);
      location.href = ROOT_ + r.data.redirect;
    } catch (ex) {
      if (ex.data && ex.data.needs_verification) { location.href = 'verify-email.html?sent=1&email=' + encodeURIComponent(ex.data.email); return; }
      err.textContent = ex.message; btn.disabled = false; btn.textContent = 'Log in';
    }
  });
}

const regForm = document.getElementById('registerForm');
if (regForm) {
  let role = 'customer';
  const shopFields = document.getElementById('shopFields');
  const riderFields = document.getElementById('riderFields');
  const setRole = r => {
    role = r;
    document.querySelectorAll('.role-switch button').forEach(b => b.setAttribute('aria-pressed', b.dataset.role === r));
    shopFields.classList.toggle('hidden', r !== 'shop_owner');
    shopFields.querySelectorAll('input').forEach(i => i.required = r === 'shop_owner');
    if (riderFields) {
      riderFields.classList.toggle('hidden', r !== 'rider');
      const area = riderFields.querySelector('[name="service_area"]');
      if (area) area.required = r === 'rider';
    }
    document.getElementById('addrLabel').textContent = r === 'customer' ? 'Home address' : 'Your home address';
  };
  document.querySelectorAll('.role-switch button').forEach(b => b.onclick = () => setRole(b.dataset.role));
  setRole('customer');

  regForm.addEventListener('submit', async e => {
    e.preventDefault();
    const err = document.getElementById('formError'), btn = regForm.querySelector('button[type=submit]');
    err.textContent = '';
    const d = Object.fromEntries(new FormData(regForm));
    if (d.password !== d.confirm_password) { err.textContent = 'The two passwords do not match.'; return; }
    d.role = role;
    btn.disabled = true; btn.textContent = 'Submitting...';
    try { await authCall('register.php', d); location.href = 'verify-email.html?sent=1&email=' + encodeURIComponent(d.email.trim().toLowerCase()); }
    catch (ex) { err.textContent = ex.message; btn.disabled = false; btn.textContent = 'Create account'; }
  });
}

/* ---- Shared helpers for the code screens ---- */
// Disables a "resend" button and counts down; calls nothing else.
function startCountdown(btn, key, seconds, label) {
  if (seconds) sessionStorage.setItem(key, String(Date.now() + seconds * 1000));
  clearInterval(btn._t);
  const tick = () => {
    const left = Math.ceil((Number(sessionStorage.getItem(key) || 0) - Date.now()) / 1000);
    if (left > 0) { btn.disabled = true; btn.textContent = label + ' (' + left + 's)'; }
    else { btn.disabled = false; btn.textContent = label; clearInterval(btn._t); }
  };
  tick(); btn._t = setInterval(tick, 500);
}
const onlyDigits = el => el && el.addEventListener('input', () => { el.value = el.value.replace(/\D/g, '').slice(0, 6); });

/* ---- Confirm email (verify-email.html) ---- */
const verifyForm = document.getElementById('verifyForm');
if (verifyForm) {
  const params = new URLSearchParams(location.search);
  const email = (params.get('email') || '').trim().toLowerCase();
  const err = document.getElementById('formError'), info = document.getElementById('info'), btn = verifyForm.querySelector('button[type=submit]');
  const resend = document.getElementById('resendBtn'), codeEl = document.getElementById('code');
  onlyDigits(codeEl);
  if (!email) {
    verifyForm.classList.add('hidden');
    document.getElementById('noEmail').classList.remove('hidden');
  } else {
    document.getElementById('emailShown').textContent = email;
    const key = 'resendUntil:verify:' + email;
    if (params.get('sent') && !sessionStorage.getItem(key)) sessionStorage.setItem(key, String(Date.now() + 60000));
    startCountdown(resend, key, 0, 'Resend code');

    verifyForm.addEventListener('submit', async e => {
      e.preventDefault(); err.textContent = '';
      if (!/^\d{6}$/.test(codeEl.value)) { err.textContent = 'Enter the 6-digit code from your email.'; return; }
      btn.disabled = true; btn.textContent = 'Checking...';
      try { await authCall('verify-email.php', { email, code: codeEl.value }); location.href = 'login.html?verified=1'; }
      catch (ex) { err.textContent = ex.message; btn.disabled = false; btn.textContent = 'Confirm email'; }
    });
    resend.addEventListener('click', async () => {
      err.textContent = ''; info.textContent = ''; resend.disabled = true;
      try { await authCall('resend-verification.php', { email }); info.textContent = 'A new code was sent. Check your inbox and spam folder.'; startCountdown(resend, 'resendUntil:verify:' + email, 60, 'Resend code'); }
      catch (ex) { err.textContent = ex.message; startCountdown(resend, 'resendUntil:verify:' + email, (ex.data && ex.data.retry_after) || 5, 'Resend code'); }
    });
  }
}

/* ---- Forgot password (forgot-password.html) ---- */
const forgotForm = document.getElementById('forgotForm'), resetForm = document.getElementById('resetForm');
if (forgotForm && resetForm) {
  let email = '';
  const err1 = document.getElementById('formError'), err2 = document.getElementById('resetError'), info = document.getElementById('info');
  const resend = document.getElementById('resendBtn'), codeEl = document.getElementById('code');
  onlyDigits(codeEl);
  const showStep2 = () => {
    forgotForm.classList.add('hidden'); resetForm.classList.remove('hidden');
    document.getElementById('emailShown').textContent = email;
    document.getElementById('lead').textContent = 'Enter the code we emailed you and choose a new password.';
    codeEl.focus();
  };

  forgotForm.addEventListener('submit', async e => {
    e.preventDefault(); err1.textContent = '';
    const btn = forgotForm.querySelector('button[type=submit]');
    email = forgotForm.email.value.trim().toLowerCase();
    btn.disabled = true; btn.textContent = 'Sending...';
    try {
      await authCall('forgot-password.php', { email });
      showStep2(); startCountdown(resend, 'resendUntil:reset:' + email, 60, 'Resend code');
    } catch (ex) { err1.textContent = ex.message; }
    btn.disabled = false; btn.textContent = 'Send code';
  });

  resend.addEventListener('click', async () => {
    err2.textContent = ''; info.textContent = ''; resend.disabled = true;
    try { await authCall('forgot-password.php', { email }); info.textContent = 'If that email is registered, a new code was sent.'; startCountdown(resend, 'resendUntil:reset:' + email, 60, 'Resend code'); }
    catch (ex) { err2.textContent = ex.message; startCountdown(resend, 'resendUntil:reset:' + email, 5, 'Resend code'); }
  });

  resetForm.addEventListener('submit', async e => {
    e.preventDefault(); err2.textContent = '';
    const btn = resetForm.querySelector('button[type=submit]');
    if (!/^\d{6}$/.test(codeEl.value)) { err2.textContent = 'Enter the 6-digit code from your email.'; return; }
    if (resetForm.new_password.value !== resetForm.confirm_password.value) { err2.textContent = 'The two passwords do not match.'; return; }
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
      await authCall('reset-password.php', { email, code: codeEl.value, new_password: resetForm.new_password.value, confirm_password: resetForm.confirm_password.value });
      location.href = 'login.html?reset=1';
    } catch (ex) { err2.textContent = ex.message; btn.disabled = false; btn.textContent = 'Change password'; }
  });
}