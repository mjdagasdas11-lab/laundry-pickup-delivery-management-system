<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
$in = input();
require_fields($in, ['email']);
$email = strtolower(str_in($in, 'email', 160));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.', 422);
require_mail_ready();

// Same answer whether or not the account exists, so this form cannot be used to find out who is registered.
$u = q('SELECT full_name, email_verified_at FROM users WHERE email = ?', [$email])->fetch();
if ($u && $u['email_verified_at'] !== null) {
    $r = issue_code($email, 'reset', $u['full_name']);
    if (!$r['ok'] && $r['status'] !== 429) fail($r['message'], $r['status']);
}
ok('If that email is registered, we sent a 6-digit code to it.', ['email' => $email, 'cooldown' => CODE_RESEND_SECONDS]);
