<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
$in = input();
require_fields($in, ['email', 'password']);

// Simple brute-force throttle: 5 failures locks this session for 5 minutes.
$lock = $_SESSION['login_lock'] ?? ['n' => 0, 'until' => 0];
if ($lock['until'] > time()) fail('Too many failed attempts. Wait a few minutes and try again.', 429);

$email = strtolower(str_in($in, 'email', 160));
$u = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();

if (!$u || !password_verify((string)$in['password'], $u['password_hash'])) {
    $lock['n']++;
    if ($lock['n'] >= 5) { $lock = ['n' => 0, 'until' => time() + 300]; }
    $_SESSION['login_lock'] = $lock;
    fail('Incorrect email or password.', 401);
}

// Must confirm the email address (6-digit code) before anything else.
if (($u['email_verified_at'] ?? null) === null) {
    if (Mailer::configured()) issue_code($u['email'], 'verify', $u['full_name']); // throttled; failures are ignored here
    fail('Please confirm your email first. We sent a 6-digit code to ' . $u['email'] . '.', 403, ['needs_verification' => true, 'email' => $u['email']]);
}

$messages = [
    'Pending' => 'Your account is still waiting for administrator approval.',
    'Rejected' => 'Your registration was rejected.' . ($u['status_reason'] ? ' Reason: ' . $u['status_reason'] : ''),
    'Suspended' => 'Your account has been suspended.' . ($u['status_reason'] ? ' Reason: ' . $u['status_reason'] : ''),
];
if ($u['account_status'] !== 'Approved') fail($messages[$u['account_status']] ?? 'Your account cannot log in.', 403, ['account_status' => $u['account_status']]);

if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string)$in['password'], PASSWORD_DEFAULT), $u['id']]);
}

session_regenerate_id(true);
$_SESSION = ['user_id' => (int)$u['id']];
csrf_token();

ok('Welcome back, ' . $u['full_name'] . '.', [
    'role' => $u['role'],
    'redirect' => role_home($u['role']),
    'csrf_token' => $_SESSION['csrf'],
    'user' => ['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role']],
]);
